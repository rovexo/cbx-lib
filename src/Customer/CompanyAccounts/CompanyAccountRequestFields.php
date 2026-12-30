<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Customer\CompanyAccounts;

use ConfigboxStorefrontCommerceHelper;
use KenedoValidationException;
use KText;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Pricing\Currency\CurrencyChoices;
use Rovexo\CbxCore\Pricing\Currency\EnabledCurrencies;

/**
 * The fields of the application for a company account, and the check of what somebody filled in.
 */
class CompanyAccountRequestFields
{
    /**
     * Which customer field (Settings, Customer fields, "Account" column) each application field follows.
     * Company name, city, country, contact name and the two texts are always asked. The state follows only
     * "hidden": it stays optional, because the agent tool cannot name a state.
     */
    public const FIELD_MODES = [
        'tax_id' => 'tax_id',
        'address_line1' => 'line1',
        'address_line2' => 'line2',
        'postal_code' => 'postal_code',
        'state_id' => 'state',
        'company_phone' => 'phone',
    ];

    public function __construct(protected CurrencyChoices $currencyChoices, protected EnabledCurrencies $enabledCurrencies)
    {
    }

    /**
     * The fields of the application.
     *
     * By default as the store set its customer fields: a field the "Account" column hides is left out, and it
     * is needed or optional as that column says (FIELD_MODES). Whoever shows what was once asked (the back
     * office, the store's e-mail) passes false and gets every field.
     *
     * @return array<string, array{name: string, label: string, section: string, input: string, width: int, required: bool}>
     */
    #[LegacyName('ConfigboxCommerce2CustomerArea::getRequestFields')]
    public function get(bool $followStoreFields = true): array
    {
        $fields = [
            ['company_name', KText::_('COMMERCE2_PARTNER_FIELD_COMPANY', 'Company name'), 'company', 'text', 8, true],
            ['tax_id', KText::_('COMMERCE2_PARTNER_FIELD_TAX_ID', 'VAT ID'), 'company', 'text', 4, false],
            ['address_line1', KText::_('COMMERCE2_ADDRESS_LABEL_LINE1', 'Address line 1'), 'address', 'text', 12, true],
            ['address_line2', KText::_('COMMERCE2_ADDRESS_LABEL_LINE2', 'Address line 2'), 'address', 'text', 12, false],
            ['postal_code', KText::_('ZIP Code'), 'address', 'text', 4, true],
            ['city', KText::_('City'), 'address', 'text', 8, true],
            ['country_id', KText::_('Country'), 'address', 'country', 6, true],
            ['state_id', KText::_('State'), 'address', 'state', 6, false],
            ['contact_first_name', KText::_('COMMERCE2_LABEL_FIRST_NAME', 'First name'), 'contact', 'text', 6, true],
            ['contact_last_name', KText::_('COMMERCE2_LABEL_LAST_NAME', 'Last name'), 'contact', 'text', 6, true],
            ['company_phone', KText::_('Phone'), 'contact', 'tel', 6, false],
            ['purchase_intent', KText::_('COMMERCE2_CUSTOMER_FIELD_INTENT', 'What you plan to buy, and roughly how much'), 'about', 'textarea', 12, true],
            ['application_note', KText::_('COMMERCE2_CUSTOMER_FIELD_MESSAGE', 'Anything else we should know'), 'about', 'textarea', 12, false],
        ];

        // The currency the company wants to see prices in - where the store has more than one
        if ($this->currencyChoices->storeHasChoice() || !$followStoreFields) {
            array_splice($fields, 2, 0, [['preferred_currency_id', KText::_('CURRENCY_PREFERRED_LABEL', 'Preferred currency'), 'company', 'currency', 6, false]]);
        }

        $modes = $followStoreFields ? $this->getAccountFieldModes() : [];
        $out = [];

        foreach ($fields as $field) {
            $required = $field[5];
            $setting = static::FIELD_MODES[$field[0]] ?? '';

            if ($setting !== '' && isset($modes[$setting])) {
                if ($modes[$setting] === 'hidden') {
                    continue;
                }

                // The state can be left out but is never needed here: the agent tool for this form
                // (cbx_shop_request_company_account) has no way to name one
                $required = ($modes[$setting] === 'required' && $field[0] !== 'state_id');
            }

            $out[$field[0]] = ['name' => $field[0], 'label' => $field[1], 'section' => $field[2], 'input' => $field[3], 'width' => $field[4], 'required' => $required];
        }

        return $out;
    }

    /**
     * @return array<string, string> The form's sections, in order, with their headings
     */
    #[LegacyName('ConfigboxCommerce2CustomerArea::getRequestSections')]
    public function getSections(): array
    {
        return [
            'company' => KText::_('COMMERCE2_PARTNER_SECTION_COMPANY', 'Your company'),
            'address' => KText::_('COMMERCE2_PARTNER_SECTION_ADDRESS', 'Address'),
            'contact' => KText::_('COMMERCE2_PARTNER_SECTION_CONTACT', 'Who we talk to'),
            'about' => KText::_('COMMERCE2_CUSTOMER_SECTION_ABOUT', 'What you need'),
        ];
    }

    /**
     * Checks an application and returns what is kept of it.
     *
     * @param array<array-key, mixed> $input Field name => value
     * @return array<string, string|null> Field name => trimmed text or null; `country_code` is added from the
     *                                    country chosen
     * @throws KenedoValidationException Naming every field that is missing or wrong (getIssues())
     */
    #[LegacyName('ConfigboxCommerce2CustomerArea::validateRequest')]
    public function validate(array $input): array
    {
        $values = [];
        $problems = [];

        foreach ($this->get() as $name => $field) {
            $given = $input[$name] ?? null;
            $value = \is_scalar($given) ? trim((string) $given) : '';

            if ($field['input'] === 'country' || $field['input'] === 'state') {
                $value = ((int) $value > 0) ? (string) (int) $value : '';
            }

            if ($field['input'] === 'currency' && $value !== '') {
                $currency = $this->enabledCurrencies->find(is_numeric($value) ? (int) $value : strtoupper($value));

                if ($currency === null) {
                    $problems[] = ['field' => $name, 'label' => $field['label'], 'message' => sprintf(KText::_('CURRENCY_NOT_ENABLED', 'The currency %s is not one of the store\'s enabled currencies.'), $value)];
                }

                $value = ($currency !== null) ? (string) $currency->id : '';
            }

            if ($value === '' && $field['required']) {
                $problems[] = ['field' => $name, 'label' => $field['label'], 'message' => sprintf(KText::_('COMMERCE2_PARTNER_FIELD_MISSING', 'Please fill in: %s.'), $field['label'])];
            }

            $values[$name] = ($value !== '') ? mb_substr($value, 0, ($field['input'] === 'textarea') ? 5000 : 255) : null;
        }

        // The address keeps the country's code, and a state only when it is one of that country's
        $values['country_code'] = null;

        if (($values['country_id'] ?? null) !== null) {
            $place = $this->resolvePlace((int) $values['country_id'], (int) ($values['state_id'] ?? 0));

            if ($place['country_code'] === '') {
                $problems[] = ['field' => 'country_id', 'label' => KText::_('Country'), 'message' => sprintf(KText::_('COMMERCE2_PARTNER_FIELD_MISSING', 'Please fill in: %s.'), KText::_('Country'))];
                $values['country_id'] = null;
            } else {
                $values['country_code'] = $place['country_code'];
            }

            $values['state_id'] = ($place['state_id'] !== 0) ? (string) $place['state_id'] : null;
        }

        if ($problems !== []) {
            $messages = [];

            foreach ($problems as $problem) {
                $messages[] = $problem['message'];
            }

            throw new KenedoValidationException(implode(' ', array_unique($messages)), $problems);
        }

        return $values;
    }

    /**
     * @return array<array-key, mixed> Customer field => hidden | optional | required, as the store set the
     *                                 "Account" column of its customer fields
     */
    protected function getAccountFieldModes(): array
    {
        return (array) ConfigboxStorefrontCommerceHelper::getAccountFieldModes();
    }

    /**
     * @return array{country_code: string, state_id: int} The country's code ('' when there is no such
     *                                                    country), and the state when it is one of that country's
     */
    protected function resolvePlace(int $countryId, int $stateId): array
    {
        $place = (array) ConfigboxStorefrontCommerceHelper::resolveAddressPlace($countryId, $stateId, 0);

        return [
            'country_code' => \is_scalar($place['country_code'] ?? null) ? (string) $place['country_code'] : '',
            'state_id' => \is_scalar($place['state_id'] ?? null) ? (int) $place['state_id'] : 0,
        ];
    }
}
