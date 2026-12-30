<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Customer\Companies;

use CbSettings;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Database\Database;
use Rovexo\CbxCore\Framework\Database\DatabaseException;

/**
 * The customer group a company gives its people, and the group a company gets when nobody chose one.
 *
 * What the store agrees with a company reaches all of its people, and the customer group is the first such
 * thing: a person in a company has the company's group. The group on their own customer record only counts
 * while they belong to no company, or the company names none.
 *
 * The group of an account is remembered for the request (CompanyMemory::forget() makes it ask again).
 */
class CompanyCustomerGroups
{
    /** @var array<int, int|null> Website account => the group its company names; null for none */
    protected array $ofAccounts = [];

    public function __construct(protected Database $database)
    {
    }

    /**
     * The customer group an account that is signed in gets from its company: the one place "group by company"
     * is decided. The customers ask this for every record they read.
     *
     * A company that is suspended, or names no group (or one that is gone), decides nothing: the account's own
     * group counts then.
     *
     * @param int $accountId The host's id of the website account
     */
    #[LegacyName('ConfigboxCommerce2Company::getCustomerGroupIdForPlatformUser')]
    public function getOfAccount(int $accountId): ?int
    {
        if ($accountId === 0) {
            return null;
        }

        if (!\array_key_exists($accountId, $this->ofAccounts)) {
            try {
                $found = $this->database->getValue(
                    "SELECT c.`customer_group_id`
                    FROM `#__cbx_party` AS p
                    JOIN `#__cbx_party_relationship` AS r ON r.`from_party_id` = p.`id` AND r.`relation` = 'works_at'
                        AND (r.`valid_to` IS NULL OR r.`valid_to` > UTC_TIMESTAMP())
                    JOIN `#__cbx_company` AS c ON c.`party_id` = r.`to_party_id`
                    JOIN `#__cbx_groups` AS g ON g.`id` = c.`customer_group_id`
                    WHERE p.`platform_user_id` = :account AND p.`kind` = 'person' AND c.`status` = 'approved'
                    ORDER BY r.`is_primary` DESC, r.`id`
                    LIMIT 1",
                    ['account' => $accountId]
                );
            } catch (DatabaseException) {
                // A site in the middle of an upgrade has no company table yet. Its accounts keep their own group.
                $found = null;
            }

            $this->ofAccounts[$accountId] = $found ? (int) $found : null;
        }

        return $this->ofAccounts[$accountId];
    }

    /**
     * The store's default customer group: the setting, else the group with the lowest id (the one the
     * installation creates).
     *
     * @return int|null Null on a store without any group
     */
    #[LegacyName('ConfigboxCommerce2Company::getStoreDefaultGroupId')]
    public function getStoreDefault(): ?int
    {
        $setting = CbSettings::getInstance()->get('default_customer_group_id');
        $groupId = \is_scalar($setting) ? (int) $setting : 0;

        if ($groupId) {
            // A group that was deleted since is none
            $groupId = (int) $this->database->getValue('SELECT `id` FROM `#__cbx_groups` WHERE `id` = :id', ['id' => $groupId]);
        }

        if (!$groupId) {
            $groupId = (int) $this->database->getValue('SELECT MIN(`id`) FROM `#__cbx_groups`');
        }

        return $groupId ?: null;
    }

    /**
     * The customer group a sales partner gets when nobody chose one (a company added by approving an account
     * request, a fixture, an import): the group most of the given people's customer records are in - so their
     * prices stay what they were - else the store's default group.
     *
     * @param array<array-key, mixed> $personPartyIds The parties of the people who sign in for the company, if
     *                                                any are known yet
     */
    #[LegacyName('ConfigboxCommerce2Company::getDefaultPartnerGroupId')]
    public function getDefaultOfPartner(array $personPartyIds = []): ?int
    {
        $personPartyIds = array_values(array_filter(array_map(static fn (mixed $id): int => \is_scalar($id) ? (int) $id : 0, $personPartyIds)));

        if ($personPartyIds) {
            $groupId = (int) $this->database->getValue(
                'SELECT u.`group_id`
                FROM `#__cbx_party` AS p
                JOIN `#__cbx_users` AS u ON u.`platform_user_id` = p.`platform_user_id`
                JOIN `#__cbx_groups` AS g ON g.`id` = u.`group_id`
                WHERE p.`id` IN (:people) AND p.`platform_user_id` > 0
                GROUP BY u.`group_id`
                ORDER BY COUNT(*) DESC, u.`group_id`
                LIMIT 1',
                ['people' => $personPartyIds]
            );

            if ($groupId) {
                return $groupId;
            }
        }

        return $this->getStoreDefault();
    }

    /**
     * Makes the next question read the tables again. CompanyMemory::forget() calls this, and makes the
     * customers' records forget the group they got from here as well: call that one.
     */
    public function forget(): void
    {
        $this->ofAccounts = [];
    }
}
