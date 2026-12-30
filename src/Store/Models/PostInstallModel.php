<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Store\Models;

use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Mvc\Model as KenedoModel;

#[LegacyName('ConfigboxModelPostInstall')]
class PostInstallModel extends KenedoModel
{
    /** The short name: in addresses, permissions, template folders. It does not change with the name of the class. */
    public const SLUG = 'postinstall';

}
