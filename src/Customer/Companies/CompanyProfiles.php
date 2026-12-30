<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Customer\Companies;

use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Data\Row;
use Rovexo\CbxCore\Framework\Database\Database;

/**
 * What a customer record says about the customer's company: the starting point for a company record made from
 * it. The billing address becomes the company's address, the billing contact its contact person.
 */
class CompanyProfiles
{
    public function __construct(protected Database $database)
    {
    }

    /**
     * @param int $customerId The id of the customer record (#__cbx_users)
     * @return \stdClass|null Company columns by name (a text cut to the column's length, null for an empty
     *                        one), plus platform_user_id and is_temporary as numbers; null when there is no
     *                        such customer
     */
    #[LegacyName('ConfigboxCommerce2Company::getProfileFromCbUser')]
    public function getOfCustomer(int $customerId): ?\stdClass
    {
        $found = $this->database->getRow(
            'SELECT u.*, co.`country_2_code` AS `country_code`
            FROM `#__cbx_users` AS u
            LEFT JOIN `#__cbx_countries` AS co ON co.`id` = u.`billing_country_id`
            WHERE u.`id` = :id',
            ['id' => $customerId]
        );

        if ($found === null) {
            return null;
        }

        $customer = new Row($found);
        $personName = trim($customer->string('billing_first_name') . ' ' . $customer->string('billing_last_name'));
        $companyName = trim($customer->string('billing_company_name'));
        $countryCode = $customer->string('country_code');
        $groupId = $customer->int('group_id');

        $profile = new \stdClass();
        // A private person's "company" is the person: the store can still keep conditions for it
        $profile->company_name = ($companyName !== '') ? $companyName : $personName;
        $profile->company_email = self::textOrNull($customer->string('billing_email'), 255);
        $profile->company_phone = self::textOrNull($customer->string('billing_phone'), 60);
        $profile->tax_id = self::textOrNull($customer->string('vat_number'), 60);
        $profile->address_line1 = self::textOrNull($customer->string('billing_address_line_1'), 255);
        $profile->address_line2 = self::textOrNull($customer->string('billing_address_line_2'), 255);
        $profile->postal_code = self::textOrNull($customer->string('billing_postal_code'), 20);
        $profile->city = self::textOrNull($customer->string('billing_city'), 120);
        $profile->country_code = (\strlen($countryCode) === 2) ? strtoupper($countryCode) : null;
        $profile->contact_first_name = self::textOrNull($customer->string('billing_first_name'), 120);
        $profile->contact_last_name = self::textOrNull($customer->string('billing_last_name'), 120);
        $profile->customer_group_id = ($groupId > 0) ? $groupId : null;
        $profile->platform_user_id = $customer->int('platform_user_id');
        $profile->is_temporary = $customer->int('is_temporary');

        return $profile;
    }

    /**
     * @return string|null The text without spaces around it, cut to the length; null for an empty one
     */
    protected static function textOrNull(string $text, int $length): ?string
    {
        $text = trim($text);

        return ($text !== '') ? mb_substr($text, 0, $length) : null;
    }
}
