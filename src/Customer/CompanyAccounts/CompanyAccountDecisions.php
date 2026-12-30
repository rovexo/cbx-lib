<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Customer\CompanyAccounts;

use ConfigboxCommerce2CustomerMail;
use ConfigboxCompanyFromRequest;
use KenedoNotFoundException;
use KenedoObject;
use KenedoTimeHelper;
use KenedoValidationException;
use KLog;
use KText;
use Rovexo\CbxCore\Api\Webhooks\WebhookEmitter;
use Rovexo\CbxCore\Api\Webhooks\WebhookEvents;
use Rovexo\CbxCore\Customer\BuyingCompanies\Memberships;
use Rovexo\CbxCore\Customer\Companies\Companies;
use Rovexo\CbxCore\Customer\Companies\CompanyTypes;
use Rovexo\CbxCore\Customer\Companies\NewCompanies;
use Rovexo\CbxCore\Customer\Partners\PartnerEmployees;
use Rovexo\CbxCore\Customer\Partners\PartnerMemory;
use Rovexo\CbxCore\Customer\Partners\PartnerPeople;
use Rovexo\CbxCore\Customer\Partners\Partners;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Data\Row;
use Rovexo\CbxCore\Framework\Database\Database;
use Rovexo\CbxCore\Sales\Approvals\ApprovalTypes;

/**
 * The store decides a request for a company account, and makes the company a request is about.
 *
 * Only the back office and the store's own tools come here: who may decide is asked by them (the permission
 * of the Account requests screen), not in here.
 */
class CompanyAccountDecisions
{
    public function __construct(
        protected Database $database,
        protected CompanyAccountRequests $requests,
        protected Companies $companies,
        protected NewCompanies $newCompanies,
        protected Partners $partners,
        protected PartnerEmployees $employees,
        protected PartnerPeople $people,
        protected PartnerMemory $partnerMemory,
        protected Memberships $memberships,
        protected WebhookEmitter $webhooks
    ) {
    }

    /**
     * The store decides a request for a company account.
     *
     * Approving puts the person into the company: the first person of a company administers it, anybody after
     * that is a buyer (the company's administrator changes roles and limits in the area). Declining leaves
     * nothing behind but the note. Either way the applicant is told by e-mail and `account_request.decided`
     * fires. A request that is approved is not approved again - not for the same company and not for another
     * (the person would move): that is refused. Declining twice stores the note and tells nobody again.
     *
     * @param string $status approved | rejected
     * @param string $note Shown to the person, and part of the e-mail
     * @param int $decidedByUserId The host user deciding (0 from the CLI)
     * @param int $companyId Approving: the company (`cbx_company.id`) the person belongs to
     * @return KenedoObject|null The request
     * @throws KenedoValidationException When the decision is none, the request is approved already, the
     *                                   company is none that buys for itself, or the person belongs to a
     *                                   sales partner
     * @throws KenedoNotFoundException When there is no such request for a company account
     */
    #[LegacyName('ConfigboxCommerce2CustomerArea::decide')]
    public function decide(int $requestId, string $status, string $note = '', int $decidedByUserId = 0, int $companyId = 0): ?KenedoObject
    {
        $request = Row::of($this->requests->need($requestId));

        if ($status !== Partners::STATUS_APPROVED && $status !== Partners::STATUS_REJECTED) {
            throw new KenedoValidationException('"' . $status . '" is not a decision. Use one of: approved, rejected.');
        }

        $requestId = ($request === null) ? 0 : $request->int('id');
        $partyId = ($request === null) ? 0 : $request->int('party_id');
        $company = null;

        if ($status === Partners::STATUS_APPROVED) {
            if ($request !== null && $request->raw('status') === Partners::STATUS_APPROVED) {
                throw new KenedoValidationException(KText::_('APPROVALS_ALREADY_DECIDED', 'This was already decided.'));
            }

            $company = Row::of($this->companies->get($companyId));

            if ($company === null || $company->raw('company_type') !== CompanyTypes::DIRECT_CUSTOMER) {
                throw new KenedoValidationException(KText::_('COMMERCE2_CUSTOMER_DECIDE_CHOOSE', 'Choose the company the applicant belongs to.'));
            }

            if ($this->partners->getOfParty($partyId) !== null) {
                throw new KenedoValidationException(KText::_('COMMERCE2_COMPANY_MEMBER_IS_PARTNER', 'That person belongs to a sales partner and cannot join a company account.'));
            }
        }

        $decidedCompanyId = ($company === null) ? 0 : $company->int('id');
        $now = KenedoTimeHelper::getFormattedOnly('now', 'datetime');

        $this->database->transaction(function () use ($decidedCompanyId, $partyId, $status, $note, $now, $decidedByUserId, $requestId): void {
            if ($decidedCompanyId !== 0) {
                // Ties the person to the company with a role, and marks the row approved
                $this->people->add($decidedCompanyId, $partyId);
            }

            $this->database->run(
                'UPDATE `#__cbx_company_user`
                    SET `status` = :status, `request_type` = :type, `company_id` = :company, `decision_note` = :note, `decided_at` = :now, `decided_by_user_id` = :user, `updated_at` = :now2
                    WHERE `id` = :id',
                [
                    'status' => $status,
                    'type' => CompanyAccountRequests::TYPE,
                    'company' => ($decidedCompanyId !== 0) ? $decidedCompanyId : null,
                    'note' => (trim($note) !== '') ? trim($note) : null,
                    'now' => $now,
                    'user' => ($decidedByUserId !== 0) ? $decidedByUserId : null,
                    'now2' => $now,
                    'id' => $requestId,
                ]
            );
        });

        $this->partnerMemory->forget();
        $this->forgetMemberships();

        KLog::log('Company account request ' . $requestId . ' (party ' . $partyId . ') set to "' . $status . '"' . (($company !== null) ? ' for company ' . $decidedCompanyId . ' ("' . $company->string('company_name') . '")' : '') . ' by user ' . $decidedByUserId . '.', 'debug');

        $statusBefore = ($request === null) ? '' : $request->string('status');
        $changed = ($status !== $statusBefore || ($request !== null && $request->int('company_id') !== $decidedCompanyId));

        if ($changed) {
            $this->tellApplicant($requestId);
            $this->tellOfDecision($requestId, $statusBefore, $status, $status . ':' . $now);
        }

        return $this->employees->get($requestId);
    }

    /**
     * Makes the company a request is about, from what the person said: name, VAT ID, address, contact. What
     * it holds from here on is the store's record.
     *
     * @param string $companyName The name the store wants it to have ('' = as typed)
     * @param int $customerGroupId The customer group its people get; 0 = none, each keeps their own
     * @return KenedoObject The cbx_company row
     * @throws KenedoValidationException When the customer group is gone, or the company cannot be made
     * @throws KenedoNotFoundException When there is no such request for a company account
     */
    #[LegacyName('ConfigboxCommerce2CustomerArea::createCompanyForRequest')]
    public function createCompany(int $requestId, string $companyName = '', int $customerGroupId = 0): KenedoObject
    {
        $request = $this->requests->need($requestId);

        $profile = (object) $this->getRequestValues($request);

        if (trim($companyName) !== '') {
            $profile->company_name = trim($companyName);
        }

        if ($customerGroupId !== 0) {
            $found = (int) $this->database->getValue('SELECT `id` FROM `#__cbx_groups` WHERE `id` = :id', ['id' => $customerGroupId]);

            if ($found === 0) {
                $message = KText::_('COMMERCE2_CUSTOMER_GROUP_UNKNOWN', 'That customer group does not exist any more. Choose another one.');

                throw new KenedoValidationException($message, [['field' => 'customer_group_id', 'label' => KText::_('COMMERCE2_CUSTOMER_GROUP_LABEL', 'Customer group'), 'message' => $message]]);
            }

            $profile->customer_group_id = $customerGroupId;
        }

        return $this->newCompanies->create(CompanyTypes::DIRECT_CUSTOMER, $profile);
    }

    /**
     * @return array<array-key, mixed> What a request says about the company, as the columns of a company
     *                                 record; what they left empty is not in it
     */
    protected function getRequestValues(object $request): array
    {
        return (array) ConfigboxCompanyFromRequest::getRequestValues(ApprovalTypes::DIRECT_CUSTOMER, $request);
    }

    /**
     * Makes the request forget who belongs to which company that buys for itself.
     */
    protected function forgetMemberships(): void
    {
        $this->memberships->forget();
    }

    /**
     * Tells the applicant by e-mail what the store decided.
     */
    protected function tellApplicant(int $requestId): void
    {
        ConfigboxCommerce2CustomerMail::sendDecision($requestId);
    }

    /**
     * Tells the webhooks that a request was decided (account_request.decided).
     *
     * @param string $key Tells one decision from the next for the receivers
     */
    protected function tellOfDecision(int $requestId, string $statusBefore, string $status, string $key): void
    {
        $this->webhooks->emit(WebhookEvents::ACCOUNT_REQUEST_DECIDED, $requestId, ['status' => [$statusBefore, $status]], [], $key);
    }
}
