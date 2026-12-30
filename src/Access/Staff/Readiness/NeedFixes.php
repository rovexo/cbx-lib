<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Access\Staff\Readiness;

use Rovexo\CbxCore\Access\Permissions;
use Rovexo\CbxCore\Access\Staff\PermissionsScreen;
use Rovexo\CbxCore\Access\Staff\PersonRights;
use Rovexo\CbxCore\Access\Staff\RoleChanges;
use Rovexo\CbxCore\Access\Staff\RoleForm;
use Rovexo\CbxCore\Framework\Errors\ValidationException;
use Rovexo\CbxCore\Framework\Platform\StaffPerson;
use Rovexo\CbxCore\Framework\Platform\StaffRole;
use Rovexo\CbxCore\Framework\Texts\Text as KText;

/**
 * Puts in place with one click what somebody needs. A right is given to the person's role, so everybody with that role
 * gets it: saving a role gives it the way in that its rights need.
 */
class NeedFixes
{
    public const BACK_OFFICE = 'back_office';

    public const WEBSITE = 'website';

    public const CATALOG = 'catalog';

    public const MENU = 'menu';

    protected const CATALOG_MANAGE = 'catalog:manage';

    public function __construct(
        protected PermissionsScreen $screen,
        protected PersonRights $rights,
        protected RoleForm $form,
        protected RoleChanges $changes,
        protected ApprovalsPage $approvalsPage,
        protected ReadyCheck $check,
    ) {
    }

    public function mayFix(string $fix): bool
    {
        return match ($fix) {
            self::MENU => $this->screen->mayEditRoles() || $this->screen->mayEditPeople(),
            self::BACK_OFFICE, self::WEBSITE, self::CATALOG => $this->screen->mayEditRoles(),
            default => false,
        };
    }

    /**
     * The role a right is given to: the first of the person's that has the rights which need it.
     */
    public function getRole(StaffPerson $person, string $fix): ?StaffRole
    {
        foreach ($this->rights->getRoles($person) as $role) {
            $permissions = $this->form->getPermissionsOf($role);
            $fits = match ($fix) {
                self::BACK_OFFICE => \array_filter($permissions, $this->isOfArea(...)) !== [],
                self::CATALOG => \in_array('code:manage', $permissions, true),
                default => true,
            };

            if ($fits && !$role->isFull) {
                return $role;
            }
        }

        return null;
    }

    /**
     * @throws ValidationException When it could not be put in place
     */
    public function fix(StaffPerson $person, string $fix): void
    {
        if ($fix === self::MENU) {
            $this->approvalsPage->addToMenu();
            $this->check->forget();

            return;
        }

        $role = $this->getRole($person, $fix);

        if ($role === null) {
            throw new ValidationException(KText::_('READY_NO_ROLE', 'This person has no role that could get the right. Give them one first.'));
        }

        $permissions = $this->form->getPermissionsOf($role);

        if ($fix === self::CATALOG) {
            $permissions[] = self::CATALOG_MANAGE;
        }

        if (!$this->changes->store($role, $role->title, \array_values(\array_unique($permissions)), $role->fingerprint)) {
            throw new ValidationException(KText::_('READY_ROLE_CHANGED', 'The role was changed elsewhere in the meantime. Open the page again.'));
        }

        $this->check->forget();
    }

    protected function isOfArea(string $permission): bool
    {
        return \in_array(Permissions::parse($permission)[1] ?? '', [Permissions::LEVEL_VIEW, Permissions::LEVEL_MANAGE], true);
    }
}
