<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Store\SetupAssistant;

use ConfigboxSetupGroups;
use KenedoPlatform;
use Rovexo\CbxCore\Cbx;
use Rovexo\CbxCore\Sales\Approvals\Recipients\ListWebsiteGroups;

/**
 * The website groups the store's setup makes for its kinds of account, as the roles of the setup assistant read
 * them, and who is in one. It asks the class from before the namespaces (ConfigboxSetupGroups) and the platform
 * class from before the interfaces (every host has isUserInPlatformGroup(), also one without groups to set up);
 * when ConfigboxSetupGroups has moved, this one asks its service.
 *
 * A store replaces this class with `CbxCustom\Store\SetupAssistant\SetupWebsiteGroups`.
 */
class SetupWebsiteGroups
{
    /**
     * @return bool Whether the host can set up groups at all
     */
    public function isAvailable(): bool
    {
        return (bool) ConfigboxSetupGroups::isAvailable();
    }

    /**
     * @return int|string The host's group for the kind, remembered or found; 0 when there is none
     */
    public function getGroupId(string $groupRole): int|string
    {
        $groupId = ConfigboxSetupGroups::getGroupId($this->getKind($groupRole));

        return (\is_int($groupId) || \is_string($groupId)) ? $groupId : 0;
    }

    /**
     * @return int|string The group that takes the people a list names; 0 when there is none
     */
    public function getGroupIdForNamed(string $groupRole): int|string
    {
        return Cbx::get(ListWebsiteGroups::class)->getGroupIdForNamed($groupRole);
    }

    /**
     * Without a group of their own the people who price quotes join the store's approvers, as where they are put into
     * it (ListWebsiteGroups::getGroupId()).
     */
    protected function getKind(string $groupRole): string
    {
        return ($groupRole === ListWebsiteGroups::PRICERS_ROLE && !ConfigboxSetupGroups::getGroupId($groupRole)) ? ListWebsiteGroups::APPROVERS_ROLE : $groupRole;
    }

    /**
     * @return bool Whether the account is in the website group, as the host says it now
     */
    public function hasMember(int|string $groupId, int|string $accountId): bool
    {
        return (bool) KenedoPlatform::p()->isUserInPlatformGroup($accountId, $groupId);
    }

    /**
     * @return string The title a new group of that kind gets, or of the kind that takes its people
     */
    public function getTitle(string $groupRole): string
    {
        return StepValues::text(ConfigboxSetupGroups::getTitle(Cbx::get(ListWebsiteGroups::class)->getKindForNamed($this->getKind($groupRole))));
    }
}
