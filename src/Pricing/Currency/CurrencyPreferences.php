<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Pricing\Currency;

use Exception;
use KenedoDatabase;
use KenedoPlatform;
use KenedoValidationException;
use KLog;
use Rovexo\CbxCore\Customer\Companies\Companies;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Data\Row;
use Rovexo\CbxCore\Framework\Database\Database;

/**
 * Who prefers which currency.
 *
 * A company (sales partner or direct customer), a sales partner's end customer (a party) and a personal account
 * (#__cbx_users) can name the currency they want to see: `preferred_currency_id`. NULL is the store's default
 * currency; a preferred currency the store has disabled since counts as NULL (and the setup checklist says so:
 * disabled()).
 *
 * The storefront shows a signed-in account its preferred currency (CurrencyContext), and a new document is made in
 * the preferred currency of whom it is for (DocumentCurrencyRules::forNewDocument()).
 */
class CurrencyPreferences
{
    public function __construct(protected EnabledCurrencies $enabled, protected Companies $companies, protected Database $database)
    {
    }

    /**
     * A party's preferred currency, if it is enabled: what the party itself says (a sales partner's end customer),
     * else its company's, else its personal account's.
     *
     * @param int $partyId #__cbx_party id
     */
    #[LegacyName('ConfigboxDocumentCurrency::getPreferredForParty')]
    public function forParty(int $partyId): ?Currency
    {
        if ($partyId === 0) {
            return null;
        }

        $party = Row::of($this->database->getRow('SELECT `preferred_currency_id`, `platform_user_id` FROM `#__cbx_party` WHERE `id` = :id', ['id' => $partyId]));

        if ($party === null) {
            return null;
        }

        $currency = $this->enabledOrNull($party->int('preferred_currency_id'))
            ?? $this->ofCompany($this->companies->getOfPerson($partyId));

        if ($currency !== null) {
            return $currency;
        }

        if ($party->int('platform_user_id') !== 0) {
            return $this->enabledOrNull((int) $this->database->getValue(
                'SELECT `preferred_currency_id` FROM `#__cbx_users` WHERE `platform_user_id` = :p AND `is_temporary` = 0'
                . ' AND `preferred_currency_id` IS NOT NULL ORDER BY `id` LIMIT 1',
                ['p' => $party->int('platform_user_id')]
            ));
        }

        return null;
    }

    /**
     * A shop account's preferred currency, if enabled: its company's, else its own.
     *
     * @param int $cbUserId #__cbx_users id
     */
    #[LegacyName('ConfigboxDocumentCurrency::getPreferredForCbUser')]
    public function forUser(int $cbUserId): ?Currency
    {
        if ($cbUserId === 0) {
            return null;
        }

        $currency = $this->ofCompany($this->companies->getOfCustomer($cbUserId));

        if ($currency !== null) {
            return $currency;
        }

        return $this->enabledOrNull((int) $this->database->getValue(
            'SELECT `preferred_currency_id` FROM `#__cbx_users` WHERE `id` = :id',
            ['id' => $cbUserId]
        ));
    }

    /**
     * A preferred currency from a form or an API call: an enabled currency's id, or null for the store's default.
     * The ISO code is taken too.
     *
     * @param int|float|string|null $value An id (a number in a JSON body may come as 2.0), an ISO code, or nothing
     * @throws KenedoValidationException For a currency that is not enabled
     */
    #[LegacyName('ConfigboxDocumentCurrency::normalizePreference')]
    public function normalize(int|float|string|null $value): ?int
    {
        if ($value === null || $value === '' || $value === 0 || $value === '0') {
            return null;
        }

        return $this->enabled->need(is_numeric($value) ? (int) $value : (string) $value)->id;
    }

    /**
     * normalize() for a form that shows a stored preference: a currency disabled since may stay what it is, it
     * cannot be chosen anew.
     *
     * @param int|float|string|null $value As normalize()
     * @param string $table #__cbx_company | #__cbx_party | #__cbx_users
     * @param int $id The record's id (0 for a new one)
     * @throws KenedoValidationException
     */
    #[LegacyName('ConfigboxDocumentCurrency::normalizeKeptPreference')]
    public function normalizeKept(int|float|string|null $value, string $table, int $id): ?int
    {
        if ($id !== 0 && $value !== null && $value !== '' && is_numeric($value)) {
            // With the database class from before the interfaces: the table's name is the caller's, and for one
            // that is not there the caller gets that class's own exception and wording
            $db = $this->getLegacyDatabase();
            $db->setPreparedQuery('SELECT `preferred_currency_id` FROM `' . $table . '` WHERE `id` = :id', ['id' => $id]);

            if ((int) $db->loadResult() === (int) $value) {
                return (int) $value;
            }
        }

        return $this->normalize($value);
    }

    /**
     * The database class from before the interfaces, for normalizeKept(): what it throws for a table that is not
     * there is what the callers of that method have always got.
     *
     * @return KenedoDatabase
     */
    protected function getLegacyDatabase()
    {
        return KenedoPlatform::getDb();
    }

    /**
     * Preferences that name a currency the store has disabled since (they count as the store's default).
     *
     * @return list<DisabledCurrencyPreference>
     */
    #[LegacyName('ConfigboxDocumentCurrency::getDisabledPreferences')]
    public function disabled(): array
    {
        $out = [];

        $join = ' JOIN `#__cbx_currencies` AS c ON c.`id` = x.`preferred_currency_id` WHERE c.`published` <> 1';
        $queries = [
            DisabledCurrencyPreference::COMPANY => 'SELECT x.`id`, x.`company_name` AS `name`, c.`code` FROM `#__cbx_company` AS x' . $join,
            DisabledCurrencyPreference::CUSTOMER => 'SELECT x.`id`, x.`display_name` AS `name`, c.`code` FROM `#__cbx_party` AS x' . $join,
            DisabledCurrencyPreference::ACCOUNT => "SELECT x.`id`, TRIM(CONCAT(x.`billing_first_name`, ' ', x.`billing_last_name`)) AS `name`, c.`code`"
                . ' FROM `#__cbx_users` AS x' . $join,
        ];

        foreach ($queries as $kind => $sql) {
            try {
                foreach (Row::listOf($this->database->getRows($sql)) as $row) {
                    $out[] = new DisabledCurrencyPreference($kind, $row->int('id'), $row->string('name'), $row->string('code'));
                }
            } catch (Exception $e) {
                // A table from before the preferred currencies (an update still to run): nobody there prefers one
                KLog::log('Preferred currency check skipped ' . $kind . ': ' . $e->getMessage(), 'warning');
            }
        }

        return $out;
    }

    /**
     * @param int $currencyId 0 for no preference
     * @return Currency|null The preferred currency, where there is one and the store still has it enabled
     */
    protected function enabledOrNull(int $currencyId): ?Currency
    {
        return ($currencyId !== 0) ? $this->enabled->find($currencyId) : null;
    }

    /**
     * @param object|null $company The #__cbx_company row, null for nobody's company
     */
    protected function ofCompany(?object $company): ?Currency
    {
        return ($company !== null) ? $this->enabledOrNull((new Row(get_object_vars($company)))->int('preferred_currency_id')) : null;
    }
}
