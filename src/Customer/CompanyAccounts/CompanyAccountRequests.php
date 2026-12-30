<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Customer\CompanyAccounts;

use ConfigboxCommerce2CustomerMail;
use KenedoNotFoundException;
use KenedoObject;
use KenedoTimeHelper;
use KenedoValidationException;
use KLog;
use KText;
use Rovexo\CbxCore\Api\Webhooks\WebhookEmitter;
use Rovexo\CbxCore\Api\Webhooks\WebhookEvents;
use Rovexo\CbxCore\Customer\BuyingCompanies\Memberships;
use Rovexo\CbxCore\Customer\Companies\CompanyTypes;
use Rovexo\CbxCore\Customer\Partners\PartnerEmployees;
use Rovexo\CbxCore\Customer\Partners\PartnerMemory;
use Rovexo\CbxCore\Customer\Partners\Partners;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Data\Row;
use Rovexo\CbxCore\Framework\Database\Database;
use Rovexo\CbxCore\Sales\Approvals\ApprovalTypes;
use Rovexo\CbxCore\Sales\Approvals\Recipients\KindRecipients;
use Rovexo\CbxCore\Sales\Commerce\CommerceMode;

/**
 * The requests for a company account: a person asks for one, and what waits for the store's decision.
 *
 * A request is a `cbx_company_user` row with `request_type` = direct_customer - in the same back-office queue
 * the sales partner requests wait in. A visitor can apply too: the request page takes a name, an e-mail
 * address and a password along with the application (ApplicantAccounts).
 *
 * Told about it: the store (the recipients named for company account requests, else those named for every
 * kind) and the applicant. Webhook: `account_request.created`.
 */
class CompanyAccountRequests
{
    /** The value of `cbx_company_user.request_type` for the requests filed here */
    public const TYPE = CompanyTypes::DIRECT_CUSTOMER;

    public function __construct(
        protected Database $database,
        protected CompanyAccountOffer $offer,
        protected CommerceMode $commerceMode,
        protected Partners $partners,
        protected PartnerEmployees $employees,
        protected PartnerMemory $partnerMemory,
        protected CompanyAccountRequestFields $fields,
        protected Memberships $memberships,
        protected KindRecipients $kindRecipients,
        protected WebhookEmitter $webhooks
    ) {
    }

    /**
     * A person's request for a company account - waiting, declined or approved.
     *
     * @return KenedoObject|null The `cbx_company_user` row as PartnerEmployees::getOfPerson() gives it (with
     *                           `info`, `display_name`, `email`); null when they never asked for one
     */
    #[LegacyName('ConfigboxCommerce2CustomerArea::getRequest')]
    public function getOfPerson(int $personPartyId): ?KenedoObject
    {
        $row = $this->employees->getOfPerson($personPartyId);

        return ($row !== null && $this->employees->isCompanyRequest($row)) ? $row : null;
    }

    /**
     * @return KenedoObject The request
     * @throws KenedoNotFoundException When there is no such request for a company account
     */
    public function need(int $requestId): KenedoObject
    {
        $request = $this->employees->get($requestId);

        if ($request === null || !$this->employees->isCompanyRequest($request)) {
            throw new KenedoNotFoundException('There is no company account request with ID ' . $requestId . '.');
        }

        return $request;
    }

    /**
     * @return int How many requests for a company account wait for the store's decision
     */
    #[LegacyName('ConfigboxCommerce2CustomerArea::countPendingRequests')]
    public function countPending(): int
    {
        return (int) $this->database->getValue("SELECT COUNT(*) FROM `#__cbx_company_user` WHERE `status` = 'pending' AND `request_type` = :type", ['type' => self::TYPE]);
    }

    /**
     * @return bool Whether the back office has company account requests to show: the store takes them, or
     *              some still wait from when it did
     */
    #[LegacyName('ConfigboxCommerce2CustomerArea::hasQueue')]
    public function hasQueue(): bool
    {
        if (!$this->commerceMode->isEnabled()) {
            return false;
        }

        // Requests are taken while the store sells to direct customers on request; one that waits from
        // before is decided all the same
        return ($this->offer->isOnRequest() && $this->offer->isEnabled()) || $this->countPending() > 0;
    }

    /**
     * @return list<string> Who is told about a new request for a company account: the addresses the store
     *                      named for it, else the ones named for every kind of request
     */
    #[LegacyName('ConfigboxCommerce2CustomerArea::getNotifyAddresses')]
    public function getNotifyAddresses(): array
    {
        return $this->getAddressesOfDeciders();
    }

    /**
     * A person asks for a company account.
     *
     * What they say about their company is kept with the request as they typed it. Asking twice gives the
     * same request back; somebody who was declined may ask again, which reopens their request.
     *
     * Afterwards: the store's recipients and the applicant are told by e-mail, and `account_request.created`
     * fires.
     *
     * @param int $personPartyId The person asking (a party with a login)
     * @param array<array-key, mixed> $fields See CompanyAccountRequestFields::get()
     * @return KenedoObject|null The request (see getOfPerson())
     * @throws KenedoValidationException For nobody, a member of a company, a sales partner's person, somebody
     *                                   whose sales partner request waits, and for what is missing or wrong
     */
    #[LegacyName('ConfigboxCommerce2CustomerArea::apply')]
    public function apply(int $personPartyId, array $fields): ?KenedoObject
    {
        if ($personPartyId === 0) {
            throw new KenedoValidationException(KText::_('COMMERCE2_COMPANY_SIGN_IN_FIRST', 'Sign in to set up or open your company account.'));
        }

        if ($this->isMember($personPartyId)) {
            throw new KenedoValidationException(KText::_('COMMERCE2_COMPANY_ALREADY_MEMBER', 'You already belong to a company account.'));
        }

        if ($this->partners->getOfParty($personPartyId) !== null) {
            throw new KenedoValidationException(KText::_('COMMERCE2_COMPANY_IS_PARTNER', 'Your account belongs to a sales partner. A company account is for companies that buy for themselves.'));
        }

        $existing = $this->employees->getOfPerson($personPartyId);

        if ($existing !== null && ($existing->status ?? null) === Partners::STATUS_PENDING) {
            if ($this->employees->isCompanyRequest($existing)) {
                return $existing;
            }

            // One request per person: the one for a sales partner account is decided first
            throw new KenedoValidationException(KText::_('COMMERCE2_CUSTOMER_REQUEST_PARTNER_PENDING', 'You have asked for a sales partner account. We get back to you on that first.'));
        }

        $values = $this->fields->validate($fields);

        $companyName = (string) ($values['company_name'] ?? '');
        $info = [];

        foreach ($values as $name => $value) {
            if ($name !== 'company_name' && $value !== null) {
                $info[$name] = $value;
            }
        }

        $now = KenedoTimeHelper::getFormattedOnly('now', 'datetime');

        $this->database->run(
            "INSERT INTO `#__cbx_company_user`
                    (`party_id`, `company_id`, `status`, `request_type`, `company_name`, `company_info`, `decision_note`, `requested_at`, `decided_at`, `decided_by_user_id`, `created_at`, `updated_at`)
                VALUES (:party, NULL, 'pending', :type, :name, :info, NULL, :now, NULL, NULL, :now2, :now3)
                ON DUPLICATE KEY UPDATE `status` = 'pending', `request_type` = VALUES(`request_type`), `company_id` = NULL, `company_name` = VALUES(`company_name`), `company_info` = VALUES(`company_info`),
                    `decision_note` = NULL, `requested_at` = VALUES(`requested_at`), `decided_at` = NULL, `decided_by_user_id` = NULL, `updated_at` = VALUES(`updated_at`)",
            [
                'party' => $personPartyId,
                'type' => self::TYPE,
                'name' => $companyName,
                'info' => ($info !== []) ? json_encode($info, JSON_UNESCAPED_UNICODE) : null,
                'now' => $now,
                'now2' => $now,
                'now3' => $now,
            ]
        );

        $this->partnerMemory->forget();

        $request = $this->getOfPerson($personPartyId);
        $requestId = (int) Row::of($request)?->int('id');

        KLog::log('Company account request ' . $requestId . ' (company as typed: "' . $companyName . '") filed by party ' . $personPartyId . '.', 'debug');

        $this->tellStore($requestId);
        $this->tellApplicant($requestId);
        $this->tellOfRequest($requestId, $now);

        return $request;
    }

    /**
     * @return list<string> The addresses of the people the store named for company account requests, else of
     *                      those named for every kind
     */
    protected function getAddressesOfDeciders(): array
    {
        $addresses = [];

        foreach ($this->kindRecipients->getAddresses(ApprovalTypes::DIRECT_CUSTOMER) as $address) {
            if (\is_string($address)) {
                $addresses[] = $address;
            }
        }

        return $addresses;
    }

    /**
     * @return bool Whether the person belongs to a company that buys for itself
     */
    protected function isMember(int $personPartyId): bool
    {
        return $this->memberships->getOf($personPartyId) !== null;
    }

    /**
     * Tells the store's recipients by e-mail that a request waits.
     */
    protected function tellStore(int $requestId): void
    {
        ConfigboxCommerce2CustomerMail::notifyStoreOfRequest($requestId);
    }

    /**
     * Tells the applicant by e-mail that their request came in.
     */
    protected function tellApplicant(int $requestId): void
    {
        ConfigboxCommerce2CustomerMail::sendReceived($requestId);
    }

    /**
     * Tells the webhooks that a request waits (account_request.created).
     *
     * @param string $key Tells one request from the next for the receivers
     */
    protected function tellOfRequest(int $requestId, string $key): void
    {
        $this->webhooks->emit(WebhookEvents::ACCOUNT_REQUEST_CREATED, $requestId, [], [], $key);
    }
}
