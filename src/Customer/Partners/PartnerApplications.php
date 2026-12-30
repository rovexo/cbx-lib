<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Customer\Partners;

use KenedoObject;
use KenedoTimeHelper;
use KenedoValidationException;
use KLog;
use KText;
use Rovexo\CbxCore\Api\Webhooks\WebhookEmitter;
use Rovexo\CbxCore\Api\Webhooks\WebhookEvents;
use Rovexo\CbxCore\Customer\Parties\PersonNames;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Data\Row;
use Rovexo\CbxCore\Framework\Database\Database;

/**
 * A person asks for a sales partner account.
 *
 * What they say about their company is kept with the request as they typed it - it tells the store who is
 * asking and is not the company's record. The store approves the person and names the company
 * (PartnerRequestDecisions). Asking twice gives the same request back; somebody who was declined may ask again,
 * which reopens their request rather than leaving a trail of them.
 *
 * Afterwards the people who decide these requests are told by e-mail, the person hears that it arrived, and the
 * webhooks are told (account_request.created).
 */
class PartnerApplications
{
    /** Names older callers use for a field => the field */
    public const FORMER_FIELD_NAMES = ['email' => 'company_email', 'phone' => 'company_phone', 'note' => 'application_note'];

    public function __construct(
        protected Database $database,
        protected Partners $partners,
        protected PartnerEmployees $employees,
        protected PartnerApplicationFields $fields,
        protected PersonNames $names,
        protected PartnerMemory $memory,
        protected PartnerRequestMails $mails,
        protected WebhookEmitter $webhooks
    ) {
    }

    /**
     * @param int $personPartyId The person asking (a party with a login)
     * @param array<array-key, mixed> $fields What they say about their company, by field name
     *                                        (PartnerApplicationFields). Accepted for older callers: email,
     *                                        phone, note, contact_name.
     * @return KenedoObject|null The person's record (PartnerEmployees)
     * @throws KenedoValidationException For nobody, for somebody whose request for a company account waits, and
     *                                   for what the store asks for and is missing or wrong
     */
    #[LegacyName('ConfigboxCommerce2Partner::apply')]
    public function apply(int $personPartyId, array $fields): ?KenedoObject
    {
        if ($personPartyId === 0) {
            throw new KenedoValidationException('Sign in to ask for a sales partner account.');
        }

        foreach (static::FORMER_FIELD_NAMES as $former => $name) {
            if (isset($fields[$former]) && !isset($fields[$name])) {
                $fields[$name] = $fields[$former];
            }
        }

        // The contact person used to be one field
        if (isset($fields['contact_name']) && !isset($fields['contact_first_name']) && !isset($fields['contact_last_name'])) {
            [$fields['contact_first_name'], $fields['contact_last_name']] = $this->names->split(\is_scalar($fields['contact_name']) ? (string) $fields['contact_name'] : '');
        }

        // Somebody the store already put in a company has nothing to ask for
        $partner = Row::of($this->partners->getOfParty($personPartyId));

        if ($partner !== null) {
            $this->employees->markApproved($partner->int('id'), $personPartyId);

            return $this->employees->getOfPerson($personPartyId);
        }

        $existing = $this->employees->getOfPerson($personPartyId);
        $status = ($existing !== null) ? ($existing->status ?? null) : null;

        // One request per person: a request for a company account that still waits is decided first
        if ($existing !== null && $status === Partners::STATUS_PENDING && $this->employees->isCompanyRequest($existing)) {
            throw new KenedoValidationException(KText::_('COMMERCE2_PARTNER_REQUEST_COMPANY_PENDING', 'You have asked for a company account. We get back to you on that first.'));
        }

        if ($existing !== null && $status !== Partners::STATUS_REJECTED) {
            return $existing;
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
                (`party_id`, `company_id`, `status`, `company_name`, `company_info`, `decision_note`, `requested_at`, `decided_at`, `decided_by_user_id`, `created_at`, `updated_at`)
            VALUES (:party, NULL, 'pending', :name, :info, NULL, :now, NULL, NULL, :now2, :now3)
            ON DUPLICATE KEY UPDATE `status` = 'pending', `request_type` = 'sales_partner', `company_name` = VALUES(`company_name`), `company_info` = VALUES(`company_info`),
                `decision_note` = NULL, `requested_at` = VALUES(`requested_at`), `decided_at` = NULL, `decided_by_user_id` = NULL, `updated_at` = VALUES(`updated_at`)",
            [
                'party' => $personPartyId,
                'name' => $companyName,
                'info' => ($info !== []) ? (string) json_encode($info, JSON_UNESCAPED_UNICODE) : null,
                'now' => $now,
                'now2' => $now,
                'now3' => $now,
            ]
        );

        $this->memory->forget();

        $employee = $this->employees->getOfPerson($personPartyId);
        $employeeId = (int) Row::of($employee)?->int('id');

        KLog::log('Sales partner account request ' . $employeeId . ' (company as typed: "' . $companyName . '") filed by party ' . $personPartyId . '.', 'debug');

        $this->mails->tellStore($employeeId);

        // And the person who asked hears that it arrived
        $this->mails->confirmToApplicant($employeeId);

        $this->emitCreated($employeeId, $now);

        return $employee;
    }

    /**
     * Tells the webhooks that somebody asked for an account (account_request.created).
     *
     * @param string $key Tells one request from the next for the receivers: when it was filed
     */
    protected function emitCreated(int $employeeId, string $key): void
    {
        $this->webhooks->emit(WebhookEvents::ACCOUNT_REQUEST_CREATED, $employeeId, [], [], $key);
    }
}
