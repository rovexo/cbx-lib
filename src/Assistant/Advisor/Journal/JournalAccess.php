<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Assistant\Advisor\Journal;

use Rovexo\CbxCore\Access\AccessCheck;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Platform\BackOfficeUsers;
use Rovexo\CbxCore\Framework\Platform\HostUsers;
use Rovexo\CbxCore\Framework\Platform\StaffRights;

/**
 * Who may read the journal. It shows visitors' conversations word for word, so it is stricter than the back
 * office in general: on Joomla only Super Users, on WordPress only administrators. On Magento (and standalone)
 * the back office's own access rules, which every screen enforces already, are the whole gate.
 *
 * One policy for the screens' controllers and for the menu (no link for someone the controller would refuse).
 *
 * A store replaces this class with `CbxCustom\Assistant\Advisor\Journal\JournalAccess`.
 */
class JournalAccess
{
    public const PERMISSION = 'conversations:view';

    public function __construct(
        protected HostUsers $hostUsers,
        protected BackOfficeUsers $backOfficeUsers,
        protected AccessCheck $access,
        protected StaffRights $staffRights,
    ) {
    }

    /**
     * @return bool Whether the user of this request may read the journal
     */
    #[LegacyName('ConfigboxChatAdvisorHelper::currentUserMayViewJournal')]
    public function currentUserMayView(): bool
    {
        return $this->staffRights->hasRoles() ? $this->access->may(self::PERMISSION) : $this->userMayView($this->hostUsers->getUserId());
    }

    /**
     * @param int $platformUserId An account of the host
     */
    #[LegacyName('ConfigboxChatAdvisorHelper::userMayViewJournal')]
    public function userMayView(int $platformUserId): bool
    {
        if ($this->staffRights->hasRoles()) {
            return $this->access->mayAccount($platformUserId, self::PERMISSION);
        }

        // A host whose roles CBX does not keep the rights of. Where its back office has users of its own, whoever is
        // in there may; where everybody has one kind of account, its administrators
        return !$this->backOfficeUsers->backOfficeUsersAreStorefrontAccounts()
            || $this->backOfficeUsers->platformUserIsSuperUser($platformUserId);
    }
}
