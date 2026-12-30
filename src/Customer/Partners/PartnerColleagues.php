<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Customer\Partners;

use ConfigboxCommerce2Provisional;
use KenedoObject;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Data\Row;
use Rovexo\CbxCore\Framework\Database\Database;
use Rovexo\CbxCore\Framework\Platform\HostUsers;

/**
 * The colleagues of a sales partner, as its Company tab and the back office list them.
 */
class PartnerColleagues
{
    /** The columns of a colleague that are numbers */
    protected const NUMBERS = ['relation_id', 'party_id', 'platform_user_id', 'cb_user_id', 'quotes', 'orders'];

    public function __construct(protected Database $database, protected Partners $partners, protected HostUsers $hostUsers)
    {
    }

    /**
     * Everybody who works for a sales partner now, supervisors first, then by name.
     *
     * @return list<KenedoObject> relation_id, partner_role, suspended_at, party_id, display_name, platform_user_id,
     *                            email, cb_user_id, quotes, orders, role (employee|supervisor) and last_sign_in
     *                            ('' where the host does not say)
     */
    #[LegacyName('ConfigboxCommerce2PartnerTeam::getColleagues')]
    public function getOf(int $partnerId): array
    {
        $partner = Row::of($this->partners->get($partnerId));

        if ($partner === null) {
            return [];
        }

        $rows = $this->database->getRows(
            "SELECT r.`id` AS `relation_id`, r.`partner_role`, r.`suspended_at`, p.`id` AS `party_id`, p.`display_name`, p.`platform_user_id`,
                COALESCE(NULLIF(p.`email`, ''), (SELECT u.`billing_email` FROM `#__cbx_users` AS u WHERE u.`platform_user_id` = p.`platform_user_id` AND u.`is_temporary` = 0 ORDER BY u.`id` LIMIT 1)) AS `email`,
                (SELECT u.`id` FROM `#__cbx_users` AS u WHERE u.`platform_user_id` = p.`platform_user_id` AND p.`platform_user_id` > 0 AND u.`is_temporary` = 0 ORDER BY u.`id` LIMIT 1) AS `cb_user_id`,
                (SELECT COUNT(*) FROM `#__cbx_quote` AS q WHERE q.`author_party_id` = p.`id`) AS `quotes`,
                (SELECT COUNT(*) FROM `#__cbx_order` AS o WHERE o.`author_party_id` = p.`id` AND " . $this->getVisibleOrdersCondition('o.') . ") AS `orders`
            FROM `#__cbx_party_relationship` AS r
            JOIN `#__cbx_party` AS p ON p.`id` = r.`from_party_id`
            WHERE r.`to_party_id` = :company AND r.`relation` = 'works_at' AND (r.`valid_to` IS NULL OR r.`valid_to` > UTC_TIMESTAMP())
            ORDER BY (r.`partner_role` = 'supervisor') DESC, p.`display_name`, r.`id`",
            ['company' => $partner->int('party_id')]
        );

        $colleagues = [];

        foreach ($rows as $row) {
            $colleague = new KenedoObject();

            foreach ($row as $column => $value) {
                $colleague->{$column} = ($value !== null && \in_array($column, static::NUMBERS, true)) ? (int) $value : $value;
            }

            $colleague->role = ((string) $row['partner_role'] === PartnerTeamRoles::SUPERVISOR) ? PartnerTeamRoles::SUPERVISOR : PartnerTeamRoles::EMPLOYEE;
            $colleague->quotes = (int) $row['quotes'];
            $colleague->orders = (int) $row['orders'];
            // Not every host keeps the last sign-in; without it, a dash
            $colleague->last_sign_in = ((int) $row['platform_user_id'] > 0) ? $this->hostUsers->getUserLastSignIn((int) $row['platform_user_id']) : '';

            $colleagues[] = $colleague;
        }

        return $colleagues;
    }

    /**
     * @return string The SQL condition that leaves out the orders that wait for their online payment
     */
    protected function getVisibleOrdersCondition(string $alias): string
    {
        $condition = ConfigboxCommerce2Provisional::sqlVisible($alias);

        return \is_string($condition) ? $condition : '1';
    }
}
