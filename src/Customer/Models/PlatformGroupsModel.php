<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Customer\Models;

use Rovexo\CbxCore\Cbx;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Mvc\Model as KenedoModel;
use Rovexo\CbxCore\Framework\Platform\AccountGroups;

#[LegacyName('ConfigboxModelPlatformGroups')]
class PlatformGroupsModel extends KenedoModel
{
    /** The short name: in addresses, permissions, template folders. It does not change with the name of the class. */
    public const SLUG = 'platformgroups';

    /**
     * @return object[] The host's groups a customer group can stand for: id and title
     */
    public function getGroups()
    {

        return Cbx::container()->has(AccountGroups::class) ? Cbx::get(AccountGroups::class)->getAccountGroups() : [];

    }

}
