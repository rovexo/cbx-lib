<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Customer;

use CbSettings;
use KenedoPlatform;
use Rovexo\CbxCore\Framework\Compat\LegacyName;

/**
 * The store's customer groups (#__cbx_groups): a group's record, and the website's user group the accounts
 * of a customer group are put into.
 */
class CustomerGroups
{
    /** @var array<int, int|null> Customer group id => the id of its website group; null for a group that is not there or names none */
    protected array $hostGroupIds = [];

    public function __construct(protected CustomerGroupRecords $records)
    {
    }

    /**
     * @return object|null The group as the cache keeps it (a ConfigboxGroupData); null for a group that is not there
     */
    #[LegacyName('ConfigboxUserHelper::getGroupData')]
    public function get(int $groupId): ?object
    {
        return $this->records->get($groupId);
    }

    /**
     * The website's user group of a customer group (the column is called joomla_user_group_id on every host).
     *
     * Asked once per request and group, whatever the answer: after a change of the groups' table in the same
     * request, forget().
     *
     * @param int|null $customerGroupId Null or 0 for the store's default customer group
     * @return int|null Null for a group that is not there or names no website group
     */
    #[LegacyName('ConfigboxUserHelper::getPlatformGroupId')]
    public function getHostGroupId(?int $customerGroupId = null): ?int
    {
        if ($customerGroupId === null || $customerGroupId === 0) {
            $default = CbSettings::getInstance()->get('default_customer_group_id');
            $customerGroupId = \is_scalar($default) ? (int) $default : 0;
        }

        // "None" is an answer too (array_key_exists(), not isset()): it is not asked for again
        if (!\array_key_exists($customerGroupId, $this->hostGroupIds)) {
            $db = KenedoPlatform::getDb();
            $db->setQuery('SELECT `joomla_user_group_id` FROM `#__cbx_groups` WHERE `id` = ' . $customerGroupId);
            $hostGroupId = $db->loadResult();

            $this->hostGroupIds[$customerGroupId] = \is_scalar($hostGroupId) ? (int) $hostGroupId : null;
        }

        return $this->hostGroupIds[$customerGroupId];
    }

    /**
     * The next getHostGroupId() reads the groups again.
     */
    public function forget(): void
    {
        $this->hostGroupIds = [];
    }
}
