<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Sales\Views\Admin;

use KenedoPlatform;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Mvc\Model as KenedoModel;
use Rovexo\CbxCore\Framework\Mvc\View as KenedoView;
use Rovexo\CbxCore\Framework\Texts\Text as KText;

/**
 * One account with a carrier. "Try it" is the property template `carriertry` (configbox/adminCarriers).
 */
#[LegacyName('ConfigboxViewAdmincarrieraccount')]
class CarrierAccountView extends KenedoView
{
    /** The short name: in addresses, permissions, template folders. It does not change with the name of the class. */
    public const SLUG = 'admincarrieraccount';

    /** @var string */
    public $component = 'com_configbox';

    /** @var string */
    public $controllerName = 'admincarrieraccounts';

    /** @return KenedoModel */
    public function getDefaultModel()
    {
        return KenedoModel::getModel('ConfigboxModelCarrierAccounts');
    }

    /** @return array<string> */
    public function getStyleSheetUrls()
    {
        $urls = parent::getStyleSheetUrls();
        $urls[] = KenedoPlatform::p()->getUrlAssets() . '/css/carriers.css';

        return $urls;
    }

    /** @return array<string> */
    public function getJsInitCallsOnce()
    {
        $calls = parent::getJsInitCallsOnce();
        $calls[] = 'configbox/adminCarriers::initOnce';

        return $calls;
    }

    /** @return string */
    public function getPageTitle()
    {
        return KText::_('CBX_CARRIER', 'Carrier');
    }
}
