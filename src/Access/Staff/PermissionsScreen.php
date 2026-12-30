<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Access\Staff;

use Rovexo\CbxCore\Access\AccessCheck;
use Rovexo\CbxCore\Framework\Platform\StaffRights;

/**
 * Who may do what on the Permissions screen. The host decides who changes roles and people, because that is where
 * they are kept; who handles what follows the rights themselves (NamingRights).
 */
class PermissionsScreen
{
    public function __construct(
        protected AccessCheck $access,
        protected StaffRights $staffRights,
        protected NamingRights $naming,
        protected RequestHandlers $handlers,
    ) {
    }

    public function mayOpen(): bool
    {
        return $this->maySeeRoles() || $this->mayHandle();
    }

    public function maySeeRoles(): bool
    {
        return $this->staffRights->hasRoles() && ($this->mayEditRoles() || $this->mayEditPeople() || $this->access->isUnlimited());
    }

    public function mayEditRoles(): bool
    {
        return $this->staffRights->hasRoles() && $this->access->mayOpen() && $this->staffRights->mayEditRoles();
    }

    public function mayEditPeople(): bool
    {
        return $this->staffRights->hasRoles() && $this->access->mayOpen() && $this->staffRights->mayEditPeople();
    }

    /**
     * Whether the person may say if the staff can sign in on the website: a setting of the store.
     */
    public function maySwitchWebsiteSignIn(): bool
    {
        return $this->access->may('settings:manage');
    }

    public function mayHandle(): bool
    {
        return $this->access->mayOpen() && $this->handlers->mayChangeAny();
    }
}
