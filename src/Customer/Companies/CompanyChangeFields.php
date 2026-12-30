<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Customer\Companies;

use KenedoValidationException;
use KText;
use Rovexo\CbxCore\Customer\Partners\PartnerApplicationFields;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Data\Row;
use Rovexo\CbxCore\Store\Places\Countries;
use Rovexo\CbxCore\Store\Places\CountryNames;

/**
 * The company details a company may ask the store to change, and the rules for what it proposes.
 *
 * They are the fields of the sales partner application - the company profile the partner area shows - without
 * the application's own note and without the preferred currency (the company's administrators change that
 * themselves, no request). A company that buys for itself has the same profile without what only a sales partner
 * has ("Where do you sell"), and only has to keep what the store never lets go of (its name): the rest may stay
 * empty, as its request for the account allowed.
 *
 * A field is what the application says about it: name, label, formLabel, section, input (text, email, url,
 * country, textarea ...), width, mode (required, optional, hidden), default and locked.
 */
class CompanyChangeFields
{
    /** The profile fields only a sales partner has: a company that buys for itself is not asked for them */
    public const PARTNER_ONLY = ['sales_region'];

    public function __construct(
        protected CompanyCountries $countries,
        protected Countries $storeCountries,
        protected CountryNames $countryNames,
        protected PartnerApplicationFields $applicationFields,
        protected CompanyTypes $types
    ) {
    }

    /**
     * The company fields a change may be asked for.
     *
     * @param string $companyType The fields of that kind of company (CompanyTypes); '' for every field there is -
     *                            to name a field whatever company it is of
     * @return array<array-key, array<array-key, mixed>> Field name => the field
     */
    #[LegacyName('ConfigboxCommerce2CompanyChange::getFields')]
    public function getFor(string $companyType = ''): array
    {
        $fields = $this->getApplicationFields();
        unset($fields['application_note'], $fields['preferred_currency_id']);

        if ($companyType === CompanyTypes::DIRECT_CUSTOMER) {
            foreach (static::PARTNER_ONLY as $name) {
                unset($fields[$name]);
            }

            // The application's settings say what a sales partner must fill in. They are not about this company
            foreach ($fields as $name => $field) {
                $fields[$name]['mode'] = !empty($field['locked']) ? 'required' : 'optional';
            }
        }

        return $fields;
    }

    /**
     * Every kind of company there is may ask (CompanyTypes): a kind a store added too. Such a company is asked for
     * the whole profile, as a sales partner is; a store that wants other fields for it overrides getFor().
     *
     * @return bool Whether a company of this kind may ask for a change
     */
    #[LegacyName('ConfigboxCommerce2CompanyChange::isPossibleFor')]
    public function isPossibleFor(string $companyType): bool
    {
        return $this->types->has($companyType);
    }

    /**
     * A company's values of the fields a change may be asked for.
     *
     * @param object $company The row of #__cbx_company
     * @return array<string, string> Field name => the value without spaces around it; '' for none
     */
    #[LegacyName('ConfigboxCommerce2CompanyChange::getCurrentValues')]
    public function getCurrentValues(object $company): array
    {
        $record = new Row(get_object_vars($company));
        $values = [];

        foreach (array_keys($this->getFor($record->string('company_type'))) as $name) {
            $values[$name] = trim($record->string($name));
        }

        return $values;
    }

    /**
     * Checks proposed values: what is needed stays filled in, an e-mail address and a country are what they say,
     * a website gets its https://. Only the fields that were sent are looked at; what is no field of this kind
     * of company, and what is no single value, is left out.
     *
     * @param array<array-key, mixed> $input Field name => value
     * @param string $companyType Whose fields are looked at (CompanyTypes)
     * @return array<string, string> Field name => the cleaned value (255 characters at most, 5000 in a text area)
     * @throws KenedoValidationException With every problem, each on its field
     */
    #[LegacyName('ConfigboxCommerce2CompanyChange::validate')]
    public function validate(array $input, string $companyType = CompanyTypes::SALES_PARTNER): array
    {
        $fields = $this->getFor($companyType);
        $values = [];
        $problems = [];

        foreach ($input as $name => $value) {
            if (!isset($fields[$name]) || (!\is_scalar($value) && $value !== null)) {
                continue;
            }

            $field = new Row($fields[$name]);
            $label = $field->string('label');
            $kind = $field->string('input');
            $value = trim((string) $value);

            if ($value === '' && ($field->string('mode') === 'required' || !empty($fields[$name]['locked']))) {
                $problems[] = ['field' => $name, 'label' => $label, 'message' => sprintf(KText::_('COMMERCE2_PARTNER_FIELD_MISSING', 'Please fill in: %s.'), $label)];
                continue;
            }

            if ($value !== '' && $kind === 'email' && filter_var($value, FILTER_VALIDATE_EMAIL) === false) {
                $problems[] = ['field' => $name, 'label' => $label, 'message' => KText::_('COMMERCE2_PARTNER_EMAIL_INVALID', 'That e-mail address is not valid.')];
                continue;
            }

            if ($kind === 'country') {
                $value = strtoupper($value);

                if ($value !== '' && (!preg_match('/^[A-Z]{2}$/', $value) || !$this->countries->getIdOfCode($value))) {
                    $problems[] = ['field' => $name, 'label' => $label, 'message' => KText::_('COMMERCE2_PARTNER_COUNTRY_INVALID', 'The country is a two-letter code, like AT or DE.')];
                    continue;
                }
            } elseif ($kind === 'url' && $value !== '' && !preg_match('#^https?://#i', $value)) {
                $value = 'https://' . $value;
            }

            $values[$name] = mb_substr($value, 0, ($kind === 'textarea') ? 5000 : 255);
        }

        if ($problems) {
            throw new KenedoValidationException($problems[0]['message'], $problems);
        }

        return $values;
    }

    /**
     * A field's value as a person reads it: a country by its name in the language of the request.
     *
     * @param string $name The field's name
     * @return string The value itself for every other field, and for a country the store does not have
     */
    #[LegacyName('ConfigboxCommerce2CompanyChange::displayValue')]
    public function getDisplayValue(string $name, string $value): string
    {
        $fields = $this->getFor();

        if ($value !== '' && isset($fields[$name]) && ($fields[$name]['input'] ?? null) === 'country') {
            $country = Row::of($this->storeCountries->get((int) $this->countries->getIdOfCode($value)));

            if ($country !== null && $country->string('country_name') !== '' && $country->string('country_name') !== '0') {
                return $this->countryNames->localize($value, $country->string('country_name'));
            }
        }

        return $value;
    }

    /**
     * The fields of the company profile as the sales partner application has them, the hidden ones too: the
     * properties of the companies' model that carry an `applicationField` entry - a store's own included.
     *
     * @return array<array-key, array<array-key, mixed>> Field name => the field
     */
    protected function getApplicationFields(): array
    {
        return $this->applicationFields->get(false);
    }
}
