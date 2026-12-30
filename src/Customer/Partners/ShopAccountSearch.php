<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Customer\Partners;

use Rovexo\CbxCore\Customer\Companies\CompanyTypes;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Data\Row;
use Rovexo\CbxCore\Framework\Database\Database;

/**
 * Finds registered customers - for choosing who signs in for a company.
 */
class ShopAccountSearch
{
    /** How many words of a search text count */
    public const MOST_WORDS = 5;

    /** The columns of the customer records a word is looked for in */
    public const COLUMNS = ['billing_first_name', 'billing_last_name', 'billing_email', 'billing_company_name', 'billing_city'];

    public function __construct(protected Database $database)
    {
    }

    /**
     * The registered customers matching a search text. Every word has to be somewhere in the customer's name,
     * e-mail address, company name or city. Without a text, the newest ones.
     *
     * @param string $search Part of a name, an e-mail address, a company name or a city
     * @return list<array{id: int, name: string, email: string, company: string, place: string, companyId: int, companyName: string, movable: bool}>
     *         companyId and companyName say which company they belong to now, if any; movable is false for
     *         somebody of another sales partner, who has to be taken off it there first
     */
    #[LegacyName('ConfigboxCommerce2Partner::searchShopAccounts')]
    public function search(string $search, int $limit = 25): array
    {
        $search = trim($search);
        $values = [];
        $where = 'u.`is_temporary` = 0 AND u.`platform_user_id` IS NOT NULL AND u.`platform_user_id` != 0';

        $words = \array_slice(array_filter(preg_split('/\s+/', $search) ?: []), 0, static::MOST_WORDS);

        foreach ($words as $index => $word) {
            $like = '%' . addcslashes($word, '%_\\') . '%';
            $conditions = [];

            foreach (static::COLUMNS as $column) {
                $name = 'w' . $index . $column;
                $conditions[] = 'u.`' . $column . '` LIKE :' . $name;
                $values[$name] = $like;
            }

            $where .= ' AND (' . implode(' OR ', $conditions) . ')';
        }

        $rows = $this->database->getRows(
            "SELECT u.`id`, u.`billing_first_name`, u.`billing_last_name`, u.`billing_email`, u.`billing_company_name`, u.`billing_city`,
                c.`id` AS `company_id`, c.`company_name`, c.`company_type`
            FROM `#__cbx_users` AS u
            LEFT JOIN `#__cbx_party` AS p ON p.`platform_user_id` = u.`platform_user_id`
            LEFT JOIN `#__cbx_party_relationship` AS r ON r.`from_party_id` = p.`id` AND r.`relation` = 'works_at' AND (r.`valid_to` IS NULL OR r.`valid_to` > UTC_TIMESTAMP())
            LEFT JOIN `#__cbx_company` AS c ON c.`party_id` = r.`to_party_id`
            WHERE " . $where . '
            ORDER BY ' . (($search === '') ? 'u.`id` DESC' : 'u.`billing_last_name`, u.`billing_first_name`, u.`id`') . '
            LIMIT ' . max(1, $limit),
            $values
        );

        $accounts = [];

        foreach (Row::listOf($rows) as $row) {
            $name = trim($row->string('billing_first_name') . ' ' . $row->string('billing_last_name'));

            $accounts[] = [
                'id' => $row->int('id'),
                'name' => ($name !== '') ? $name : $row->string('billing_email'),
                'email' => $row->string('billing_email'),
                'company' => trim($row->string('billing_company_name')),
                'place' => trim($row->string('billing_city')),
                'companyId' => $row->int('company_id'),
                'companyName' => $row->string('company_name'),
                'movable' => ($row->string('company_type') !== CompanyTypes::SALES_PARTNER),
            ];
        }

        return $accounts;
    }
}
