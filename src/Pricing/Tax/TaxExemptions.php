<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Pricing\Tax;

use KenedoObject;
use KenedoObserver;
use KText;
use Rovexo\CbxCore\Cbx;
use Rovexo\CbxCore\Customer\BuyingCompanies\Memberships;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Data\Row;
use Rovexo\CbxCore\Framework\Database\Database;
use Rovexo\CbxCore\Framework\Database\Schema\SchemaReader;
use Rovexo\CbxCore\Store\Compliance\FeatureSwitches;
use Rovexo\CbxCore\Store\TimeZones\StoreDays;

/**
 * Customers who do not pay tax: a resale certificate, a government or charity exemption, a diplomatic mission ...
 *
 * An exemption (#__cbx_tax_exemption, model ConfigboxModelTaxExemptions) belongs to one customer or to a customer
 * group, and is set by the store only. It names the certificate (number, type, reason, issuing state or province),
 * when it is valid (from / until) and its scope:
 *   scope_taxes      all       - no tax at all: treatment kind `customer_exempt`
 *                    secondary - only the second tax of a rate (PST, QST ...): the first is charged
 *   scope_countries  ISO codes, comma-separated - empty for every country
 *   scope_states     state / province codes (US-CA, CA-BC) - empty for every state of those countries
 *
 * A customer's own exemption comes before their group's. An exemption that is not published, not valid yet or expired
 * does nothing; the dashboard lists those that expire within EXPIRY_WARN_DAYS days and those that expired lately.
 *
 * Applied in ConfigboxTaxTreatment (forCustomer(); Commerce documents through Commerce2FreezeService::
 * documentTreatment()); a document keeps the exemption it was made with (tax_exemption_id, tax_exemption_ref) and
 * prints the certificate number in its note.
 *
 * Event: onConfigboxFindTaxExemption(&$exemption, $customerId, $groupId, $place) - a store decides otherwise
 * ($exemption the plain record of a TaxExemption, or null).
 */
class TaxExemptions
{
    public const SCOPE_ALL = 'all';
    public const SCOPE_SECONDARY = 'secondary';

    public const EXPIRY_WARN_DAYS = 30;

    /** @var array<string, TaxExemption|null> What find() found, by customer, group, place and day */
    protected array $found = [];

    public function __construct(protected SchemaReader $schema, protected Memberships $memberships, protected Database $database, protected FeatureSwitches $featureSwitches, protected StoreDays $days)
    {
    }

    /**
     * @return bool Whether exemptions apply (the switch "Tax-exempt customers", Settings, Legal and tax). Off: tax is
     *              charged to everybody, the records are kept, the screen and the fields are hidden.
     */
    #[LegacyName('ConfigboxTaxExemption::isEnabled')]
    public function isEnabled(): bool
    {
        return $this->featureSwitches->isFeatureOn('tax_exemptions');
    }

    /**
     * @return array<string, string> The types with their labels
     */
    #[LegacyName('ConfigboxTaxExemption::getTypeChoices')]
    public function getTypeChoices(): array
    {
        $choices = [
            'resale' => KText::_('TAX_EXEMPTION_TYPE_RESALE', 'Resale'),
            'government' => KText::_('TAX_EXEMPTION_TYPE_GOVERNMENT', 'Government'),
            'nonprofit' => KText::_('TAX_EXEMPTION_TYPE_NONPROFIT', 'Charity or non-profit organisation'),
            'diplomatic' => KText::_('TAX_EXEMPTION_TYPE_DIPLOMATIC', 'Diplomatic mission or international organisation'),
            'manufacturing' => KText::_('TAX_EXEMPTION_TYPE_MANUFACTURING', 'Manufacturing or production use'),
            'agricultural' => KText::_('TAX_EXEMPTION_TYPE_AGRICULTURAL', 'Agricultural use'),
            'other' => KText::_('TAX_EXEMPTION_TYPE_OTHER', 'Other'),
        ];
        KenedoObserver::triggerEvent('onConfigboxGetTaxExemptionTypes', [&$choices]);

        return $choices;
    }

    /**
     * @return array<string, string> The scopes with their labels
     */
    #[LegacyName('ConfigboxTaxExemption::getScopeChoices')]
    public function getScopeChoices(): array
    {
        return [
            self::SCOPE_ALL => KText::_('TAX_EXEMPTION_SCOPE_ALL', 'All taxes'),
            self::SCOPE_SECONDARY => KText::_('TAX_EXEMPTION_SCOPE_SECONDARY', 'Only the second tax (e.g. PST, QST)'),
        ];
    }

    /**
     * The exemption that applies to a customer for a delivery place on a day.
     *
     * @param int $customerId #__cbx_users id, 0 for none
     * @param int $groupId #__cbx_groups id, 0 for none
     * @param string $countryCode Delivery country (ISO)
     * @param int $stateId Delivery state (#__cbx_states), 0 if not known
     * @param string|null $date Y-m-d (what follows the day is cut off), null for today
     */
    #[LegacyName('ConfigboxTaxExemption::find')]
    public function find(int $customerId, int $groupId, string $countryCode, int $stateId = 0, ?string $date = null): ?TaxExemption
    {
        if (($customerId === 0 && $groupId === 0) || !$this->schema->hasTable('#__cbx_tax_exemption')) {
            return null;
        }

        // Switched off (Settings, Legal and tax: "Tax-exempt customers"): no exemption applies - they stay on file
        if (!$this->isEnabled()) {
            return null;
        }

        $date = ($date === null) ? $this->days->today() : substr($date, 0, 10);
        $countryCode = strtoupper($countryCode);
        $stateCode = ($stateId !== 0) ? $this->stateCode($stateId) : '';
        $key = implode('|', [$customerId, $groupId, $countryCode, $stateCode, $date]);

        if (array_key_exists($key, $this->found)) {
            return $this->found[$key];
        }

        $rows = $this->database->getRows(
            'SELECT * FROM `#__cbx_tax_exemption`
            WHERE `published` = 1 AND (`customer_id` = :customer OR `group_id` = :grp)
            AND (`valid_from` IS NULL OR `valid_from` <= :fromDate) AND (`expires_on` IS NULL OR `expires_on` >= :untilDate)
            ORDER BY (`customer_id` IS NULL) ASC, `id` ASC',
            ['customer' => $customerId ?: -1, 'grp' => $groupId ?: -1, 'fromDate' => $date, 'untilDate' => $date]
        );

        $found = null;
        foreach (Row::listOf($rows) as $row) {
            if ($this->coversPlace($row, $countryCode, $stateCode)) {
                $found = $this->toRecord($row);
                break;
            }
        }

        $place = (object) ['countryCode' => $countryCode, 'stateCode' => $stateCode, 'date' => $date];
        KenedoObserver::triggerEvent('onConfigboxFindTaxExemption', [&$found, $customerId, $groupId, $place]);

        return $this->found[$key] = is_object($found) ? TaxExemption::fromRecord($found) : null;
    }

    /**
     * The customer record (#__cbx_users) and group of a Commerce party: its own login's, else - for a person who
     * buys for a company - the company's.
     *
     * @return array{customerId: int, groupId: int} Both 0 when the party has no customer record
     */
    #[LegacyName('ConfigboxTaxExemption::customerOfParty')]
    public function customerOfParty(int $partyId): array
    {
        if ($partyId === 0) {
            return ['customerId' => 0, 'groupId' => 0];
        }

        $membership = Row::of($this->memberships->getOf($partyId));

        foreach (array_filter([$partyId, ($membership !== null) ? $membership->int('to_party_id') : 0]) as $id) {
            $row = Row::of($this->database->getRow(
                'SELECT u.`id`, u.`group_id` FROM `#__cbx_party` AS p
                JOIN `#__cbx_users` AS u ON u.`platform_user_id` = p.`platform_user_id` AND u.`is_temporary` = 0
                WHERE p.`id` = :id AND p.`platform_user_id` IS NOT NULL AND p.`platform_user_id` <> 0 ORDER BY u.`id` LIMIT 1',
                ['id' => $id]
            ));

            if ($row !== null) {
                return ['customerId' => $row->int('id'), 'groupId' => $row->int('group_id')];
            }
        }

        return ['customerId' => 0, 'groupId' => 0];
    }

    /**
     * An exemption by id (for a document that names one).
     */
    #[LegacyName('ConfigboxTaxExemption::get')]
    public function get(int $id): ?TaxExemption
    {
        if ($id === 0 || !$this->schema->hasTable('#__cbx_tax_exemption')) {
            return null;
        }

        $row = Row::of($this->database->getRow('SELECT * FROM `#__cbx_tax_exemption` WHERE `id` = :id', ['id' => $id]));

        return ($row === null) ? null : TaxExemption::fromRecord($this->toRecord($row));
    }

    /**
     * @param object $row A #__cbx_tax_exemption row
     */
    #[LegacyName('ConfigboxTaxExemption::describe')]
    public function describe(object $row): TaxExemption
    {
        return TaxExemption::fromRecord($this->toRecord(new Row(get_object_vars($row))));
    }

    /**
     * The line a document prints for an exempt sale.
     *
     * @param string $scope One of the SCOPE constants
     */
    #[LegacyName('ConfigboxTaxExemption::noteFor')]
    public function noteFor(string $certificate, string $typeLabel, string $region, string $scope = self::SCOPE_ALL): string
    {
        $details = trim($typeLabel . (($region !== '') ? ', ' . $region : ''));

        if ($scope === self::SCOPE_SECONDARY) {
            $text = KText::_('TAX_EXEMPTION_NOTE_SECONDARY', 'Exempt from the second tax - exemption certificate %s (%s).');
        } else {
            $text = KText::_('TAX_EXEMPTION_NOTE_ALL', 'Tax-exempt sale - exemption certificate %s (%s).');
        }

        return sprintf($text, $certificate, $details);
    }

    /**
     * Exemptions that expire within EXPIRY_WARN_DAYS days, or expired in the last 30 (published ones only).
     *
     * @return list<ExpiringTaxExemption> Those that expire first come first
     */
    #[LegacyName('ConfigboxTaxExemption::getExpiring')]
    public function getExpiring(): array
    {
        if (!$this->schema->hasTable('#__cbx_tax_exemption') || !$this->isEnabled()) {
            return [];
        }

        $rows = $this->database->getRows(
            "SELECT e.`id`, e.`certificate_number`, e.`expires_on`, e.`customer_id`, e.`group_id`,
                TRIM(CONCAT(IFNULL(u.`billing_company_name`, ''), ' ', IFNULL(u.`billing_first_name`, ''), ' ', IFNULL(u.`billing_last_name`, ''))) AS `customer_name`, g.`title` AS `group_name`
            FROM `#__cbx_tax_exemption` AS e
            LEFT JOIN `#__cbx_users` AS u ON u.`id` = e.`customer_id`
            LEFT JOIN `#__cbx_groups` AS g ON g.`id` = e.`group_id`
            WHERE e.`published` = 1 AND e.`expires_on` IS NOT NULL AND e.`expires_on` <= :until AND e.`expires_on` >= :since
            ORDER BY e.`expires_on`",
            [
                'until' => $this->days->todayPlus(self::EXPIRY_WARN_DAYS),
                'since' => $this->days->todayPlus(-30),
            ]
        );

        $expiring = [];

        foreach ($rows as $row) {
            $values = new Row($row);
            // The row as the database class from before the interfaces gave it, and as the code from before the
            // namespaces reads it: a KenedoObject whose three ids are whole numbers (or null), the rest text
            $record = new KenedoObject(array_replace($row, [
                'id' => $values->int('id'),
                'customer_id' => $values->intOrNull('customer_id'),
                'group_id' => $values->intOrNull('group_id'),
            ]));
            // The row says itself whether it expired: the dashboard reads it there
            $record->expired = ($values->string('expires_on') < $this->days->today());
            $expiring[] = ExpiringTaxExemption::fromRecord($record);
        }

        return $expiring;
    }

    /**
     * Forgets what find() remembered (after an exemption changed in this request).
     */
    #[LegacyName('ConfigboxTaxExemption::forget')]
    public function forget(): void
    {
        $this->found = [];
        // Asked for here and not in the constructor: the customer's taxes are worked out with this service
        Cbx::get(CustomerTaxes::class)->forget();
    }

    /**
     * @param string $list "US, CA" or "US-CA;CA-BC"
     * @return list<string> The codes in capitals
     */
    #[LegacyName('ConfigboxTaxExemption::codeList')]
    public function codeList(string $list): array
    {
        $codes = preg_split('/[\s,;]+/', strtoupper(trim($list)));

        if ($codes === false) {
            return [];
        }

        return array_values(array_filter($codes, static fn (string $code): bool => $code !== ''));
    }

    /**
     * @param Row $row A #__cbx_tax_exemption row
     * @param string $stateCode With its country (US-CA), '' if the state is not known
     * @return bool Whether the exemption counts in the country and state
     */
    protected function coversPlace(Row $row, string $countryCode, string $stateCode): bool
    {
        $countries = $this->codeList($row->string('scope_countries'));

        if ($countries && !in_array($countryCode, $countries, true)) {
            return false;
        }

        $states = $this->codeList($row->string('scope_states'));

        if (!$states) {
            return true;
        }

        if ($stateCode === '') {
            return false;
        }

        $dash = strpos($stateCode, '-');
        $bare = ($dash !== false) ? substr($stateCode, $dash + 1) : $stateCode;

        foreach ($states as $state) {
            if ($state === $stateCode || $state === $countryCode . '-' . $bare) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param Row $row A #__cbx_tax_exemption row
     * @return \stdClass {id, certificateNumber, type, typeLabel, reason, region, validFrom, expiresOn, scopeTaxes, note
     *                   (the line documents print)}: what a TaxExemption is made from and keeps
     */
    protected function toRecord(Row $row): \stdClass
    {
        $types = $this->getTypeChoices();

        $record = new \stdClass();
        $record->id = $row->int('id');
        $record->certificateNumber = $row->string('certificate_number');
        $record->type = $row->string('exemption_type');
        $record->typeLabel = $types[$record->type] ?? $record->type;
        $record->reason = $row->string('reason');
        $record->region = $row->string('issuing_region');
        $record->validFrom = $row->raw('valid_from') ? $row->string('valid_from') : null;
        $record->expiresOn = $row->raw('expires_on') ? $row->string('expires_on') : null;
        $record->scopeTaxes = ($row->raw('scope_taxes') === self::SCOPE_SECONDARY) ? self::SCOPE_SECONDARY : self::SCOPE_ALL;
        $record->note = $this->noteFor($record->certificateNumber, $record->typeLabel, $record->region, $record->scopeTaxes);

        return $record;
    }

    /**
     * @return string The state's code with its country (US-CA), '' for a state without a code
     */
    protected function stateCode(int $stateId): string
    {
        $row = Row::of($this->database->getRow(
            'SELECT s.`iso_code`, c.`country_2_code` FROM `#__cbx_states` AS s JOIN `#__cbx_countries` AS c ON c.`id` = s.`country_id` WHERE s.`id` = :id',
            ['id' => $stateId]
        ));

        if ($row === null || $row->string('iso_code') === '') {
            return '';
        }

        $code = strtoupper($row->string('iso_code'));

        return str_contains($code, '-') ? $code : strtoupper($row->string('country_2_code')) . '-' . $code;
    }
}
