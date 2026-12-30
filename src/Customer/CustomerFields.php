<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Customer;

use KenedoPlatform;
use KText;
use Rovexo\CbxCore\Framework\Compat\LegacyName;

/**
 * The fields of a customer's address form: which of them the store shows and asks for
 * (#__cbx_user_field_definitions), what the form says under a field that is empty or wrong, and the fields'
 * names in words.
 */
class CustomerFields
{
    /** @var array<array-key, object>|null The definitions by field name, once this request has read them */
    protected ?array $definitions = null;

    /**
     * The definitions by field name, as the database gives them. The city picked from a list (billing_city_id,
     * shipping_city_id) has no row of its own: it gets a copy of the typed city's.
     *
     * @return array<array-key, object>
     */
    #[LegacyName('ConfigboxUserHelper::getUserFields')]
    public function getDefinitions(): array
    {
        if ($this->definitions === null) {
            $db = KenedoPlatform::getDb();
            $db->setQuery('SELECT * FROM `#__cbx_user_field_definitions`');
            $definitions = $db->loadObjectList('field_name');

            foreach (['billing_city' => 'billing_city_id', 'shipping_city' => 'shipping_city_id'] as $typed => $picked) {
                $copy = isset($definitions[$typed]) ? \get_object_vars($definitions[$typed]) : [];
                $copy['field_name'] = $picked;
                $definitions[$picked] = (object) $copy;
            }

            $this->definitions = $definitions;
        }

        return $this->definitions;
    }

    /**
     * What a customer form says under a field that is empty though the store asks for it, or that is wrong: what
     * to do, in the words of the Commerce checkout's address fields. The form shows it before anything is sent
     * (views/customerform), the model when it refuses the data (ConfigboxModelCustomers::validateData()).
     *
     * @param string $fieldName A customer field, billing or shipping
     * @param string $errorCode empty_field or invalid_value
     */
    #[LegacyName('ConfigboxUserHelper::getUserFieldMessage')]
    public function getMessage(string $fieldName, string $errorCode): string
    {
        $field = (string) \preg_replace('/^(billing|shipping)_/', '', $fieldName);

        if ($errorCode == 'invalid_value') {
            switch ($field) {
                case 'email':
                    return (string) KText::_('COMMERCE2_FIELD_EMAIL_INVALID', 'Enter a valid e-mail address, like name@example.com.');
                case 'state_id':
                    return (string) KText::_('CUSTOMER_FIELD_STATE_INVALID', 'Choose a state or province of the country above.');
                case 'vat_number':
                    return (string) KText::_('CUSTOMER_FIELD_VAT_INVALID', 'Check the VAT number. It is not registered in the billing country.');
            }

            return (string) KText::_('CUSTOMER_FIELD_INVALID', 'Please check this field.');
        }

        switch ($field) {
            case 'company_name':
                return (string) KText::_('CUSTOMER_FIELD_COMPANY_MISSING', 'Enter the company name.');
            case 'salutation_id':
                return (string) KText::_('CUSTOMER_FIELD_SALUTATION_MISSING', 'Choose the salutation.');
            case 'first_name':
                return (string) KText::_('CUSTOMER_FIELD_FIRST_NAME_MISSING', 'Enter the first name.');
            case 'last_name':
                return (string) KText::_('CUSTOMER_FIELD_LAST_NAME_MISSING', 'Enter the last name.');
            case 'address_line_1':
                return (string) KText::_('COMMERCE2_FIELD_LINE1_MISSING', 'Enter the street and house number.');
            case 'postal_code':
                return (string) KText::_('COMMERCE2_FIELD_POSTAL_MISSING', 'Enter the postal code.');
            case 'city':
                return (string) KText::_('COMMERCE2_FIELD_CITY_MISSING', 'Enter the city.');
            case 'city_id':
                return (string) KText::_('CUSTOMER_FIELD_CITY_CHOICE_MISSING', 'Choose the city.');
            case 'country_id':
                return (string) KText::_('COMMERCE2_FIELD_COUNTRY_MISSING', 'Choose the country.');
            case 'state_id':
                return (string) KText::_('CUSTOMER_FIELD_STATE_MISSING', 'Choose the state or province.');
            case 'county_id':
                return (string) KText::_('CUSTOMER_FIELD_COUNTY_MISSING', 'Choose the county.');
            case 'email':
                return (string) KText::_('COMMERCE2_FIELD_EMAIL_MISSING', 'Enter your e-mail address.');
            case 'phone':
                return (string) KText::_('CUSTOMER_FIELD_PHONE_MISSING', 'Enter the phone number.');
            case 'vat_number':
                return (string) KText::_('CUSTOMER_FIELD_VAT_MISSING', 'Enter the VAT number.');
        }

        return (string) KText::_('COMMERCE2_FIELD_ISSUE_REQUIRED', 'Fill in this field.');
    }

    /**
     * @return array<string, string> Field name => what the field is called
     */
    #[LegacyName('ConfigboxUserHelper::getUserFieldTranslations')]
    public function getLabels(): array
    {
        return [
            'shipping_company_name' => (string) KText::_('Shipping Company Name'),
            'shipping_salutation_id' => (string) KText::_('Shipping Salutation'),
            'shipping_first_name' => (string) KText::_('Shipping First Name'),
            'shipping_last_name' => (string) KText::_('Shipping Last Name'),
            'shipping_address_line_1' => (string) KText::_('Shipping Address 1'),
            'shipping_address_line_2' => (string) KText::_('Shipping Address 2'),
            'shipping_postal_code' => (string) KText::_('Shipping Postal Code'),
            'shipping_city' => (string) KText::_('Shipping City'),
            'shipping_city_id' => (string) KText::_('Shipping City'),
            'shipping_country_id' => (string) KText::_('Shipping Country'),
            'shipping_state_id' => (string) KText::_('Shipping State'),
            'shipping_email' => (string) KText::_('Shipping Email'),
            'shipping_phone' => (string) KText::_('Shipping Phone'),
            'language_tag' => (string) KText::_('Preferred Language'),
            'timezone' => (string) KText::_('TIMEZONE_FIELD_LABEL', 'Time zone'),

            'vat_number' => (string) KText::_('VAT Number'),

            'billing_company_name' => (string) KText::_('Billing Company Name'),
            'billing_salutation_id' => (string) KText::_('Billing Salutation'),
            'billing_first_name' => (string) KText::_('Billing First Name'),
            'billing_last_name' => (string) KText::_('Billing Last Name'),
            'billing_address_line_1' => (string) KText::_('Billing Address'),
            'billing_address_line_2' => (string) KText::_('Billing Address 2'),
            'billing_postal_code' => (string) KText::_('Billing Postal Code'),
            'billing_city' => (string) KText::_('Billing City'),
            'billing_city_id' => (string) KText::_('Billing City'),
            'billing_country_id' => (string) KText::_('Billing Country'),
            'billing_state_id' => (string) KText::_('Billing State'),
            'billing_email' => (string) KText::_('Billing Email'),
            'billing_phone' => (string) KText::_('Billing Phone'),

            'shipping_same_as_billing' => (string) KText::_('Use billing address for shipping'),
            'newsletter' => (string) KText::_('Newsletter'),

            'billing_county_id' => (string) KText::_('Billing County'),
            'shipping_county_id' => (string) KText::_('Shipping County'),
        ];
    }

    /**
     * The next getDefinitions() reads the definitions again.
     */
    public function forget(): void
    {
        $this->definitions = null;
    }
}
