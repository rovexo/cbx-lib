<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Customer;

use Rovexo\CbxCore\Access\AccessCheck;
use Rovexo\CbxCore\Framework\Data\Row;
use Rovexo\CbxCore\Framework\Errors\ValidationException;
use Rovexo\CbxCore\Framework\Platform\HostGroups;
use Rovexo\CbxCore\Framework\Platform\StaffRights;
use Rovexo\CbxCore\Framework\Texts\Text as KText;

/**
 * Which website group a customer group may name. New customers get that group by themselves, so a group with rights in
 * the back office or in CBX is chosen by full administrators only.
 *
 * A host whose customer groups are no roles (Magento, WordPress) has nothing to refuse here.
 */
class WebsiteGroupRule
{
    public function __construct(protected AccessCheck $access, protected HostGroups $groups, protected StaffRights $staffRights)
    {
    }

    /**
     * @throws ValidationException
     */
    public function assertMayChoose(int $before, int $chosen): void
    {
        if ($chosen === 0 || $chosen === $before || $this->access->isUnlimited()) {
            return;
        }

        $title = $this->findTitleWithRights($chosen);

        if ($title !== null) {
            $text = \sprintf(KText::_('CUSTOMER_GROUP_WEBSITE_GROUP_HAS_RIGHTS', 'New customers would get the rights of the website group %s. Only a full administrator can choose it.'), $title);

            throw new ValidationException($text, [['field' => 'joomla_user_group_id', 'label' => KText::_('Platform Group'), 'message' => $text]]);
        }
    }

    /**
     * @return string|null The group's title when it has rights; null when it has none
     */
    protected function findTitleWithRights(int $groupId): ?string
    {
        foreach ($this->groups->listPlatformGroups() as $found) {
            $group = new Row(\get_object_vars($found));

            // Only what the website itself lists: on Magento a customer group and a role of its back office share numbers
            if ($group->string('id') === (string) $groupId) {
                return ($group->bool('backOffice') || $this->givesRights($groupId)) ? $group->string('title') : null;
            }
        }

        return null;
    }

    protected function givesRights(int $groupId): bool
    {
        foreach ($this->staffRights->listRoles() as $role) {
            if ((string) $role->id !== (string) $groupId) {
                continue;
            }

            $given = \array_filter($role->rights, static fn (array $right): bool => $right['state'] !== StaffRights::DENIED);

            return $role->isFull || $role->opensCbx || $role->onlyOwnPartners || $given !== [];
        }

        return false;
    }
}
