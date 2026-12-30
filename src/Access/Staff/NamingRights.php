<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Access\Staff;

use Rovexo\CbxCore\Access\AccessCheck;
use Rovexo\CbxCore\Access\CurrentActor;
use Rovexo\CbxCore\Access\Permissions;
use Rovexo\CbxCore\Access\RegionalLimit;
use Rovexo\CbxCore\Framework\Errors\ValidationException;
use Rovexo\CbxCore\Framework\Texts\Text as KText;

/**
 * Who may name the people who decide something. Being named is a right, so only somebody who has that right gives
 * it: with any other permission, the one for the settings included, people could name themselves.
 *
 * Asked where the lists are written, so that every way there (the Permissions screen, the setup assistant, the API,
 * a store's own code) is covered.
 */
class NamingRights
{
    public function __construct(
        protected AccessCheck $access,
        protected Permissions $permissions,
        protected CurrentActor $currentActor,
        protected RegionalLimit $regionalLimit,
    ) {
    }

    /**
     * @param list<string> $permissions What the named people get; all of them are needed
     */
    public function mayName(array $permissions): bool
    {
        // A regional sales manager decides for their own sales partners; being named counts for the whole store
        if ($this->regionalLimit->appliesTo($this->currentActor->get()->accountId)) {
            return false;
        }

        foreach ($permissions as $permission) {
            if (!$this->access->may($permission)) {
                return false;
            }
        }

        return true;
    }

    /**
     * @param list<string> $permissions
     * @throws ValidationException
     */
    public function assertMayName(array $permissions): void
    {
        if (!$this->mayName($permissions)) {
            throw new ValidationException(\sprintf(
                KText::_('PERMISSIONS_NAMING_REFUSED', 'Only somebody with the right %s can choose who does this.'),
                \implode(' + ', \array_map($this->permissions->getLabel(...), $permissions))
            ));
        }
    }
}
