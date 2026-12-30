<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Sales\Views\Admin;

use ConfigboxScheduledJobsHelper;
use Rovexo\CbxCore\Cbx;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Http\Link as KLink;
use Rovexo\CbxCore\Framework\Mvc\Model as KenedoModel;
use Rovexo\CbxCore\Framework\Mvc\View as KenedoView;
use Rovexo\CbxCore\Framework\Texts\Text as KText;
use Rovexo\CbxCore\Sales\Delivery\DeliveryCheckLine;
use Rovexo\CbxCore\Sales\Shipping\Carriers\CarrierAccounts;
use Rovexo\CbxCore\Sales\Shipping\Carriers\CarrierReadiness;
use Rovexo\CbxCore\Store\ScheduledJobs\ScheduledJobs;

/**
 * The list of the store's accounts with carriers. Parts to override alone: `listempty` (no carrier yet) and
 * `listfooter` ("Before carriers can give a price").
 */
#[LegacyName('ConfigboxViewAdmincarrieraccounts')]
class CarrierAccountsView extends KenedoView
{
    /** The short name: in addresses, permissions, template folders. It does not change with the name of the class. */
    public const SLUG = 'admincarrieraccounts';

    /** @var string */
    public $component = 'com_configbox';

    /** @var string */
    public $controllerName = 'admincarrieraccounts';

    /** @var string Where "Add a carrier" of the empty list leads */
    public $urlAdd = '';

    /** @var list<DeliveryCheckLine> For the part `listfooter`; none without a carrier */
    public $checkLines = [];

    /** @return KenedoModel */
    public function getDefaultModel()
    {
        return KenedoModel::getModel('ConfigboxModelCarrierAccounts');
    }

    /** @return array<string> */
    public function getJsInitCallsOnce()
    {
        $calls = parent::getJsInitCallsOnce();
        $calls[] = 'configbox/adminDeliveryCheck::initOnce';

        return $calls;
    }

    /** @return string */
    public function getPageTitle()
    {
        return KText::_('CBX_CARRIERS', 'Carriers');
    }

    /**
     * @param bool $isFiltered
     *
     * @return bool
     */
    public function hideListTableWhenEmpty($isFiltered)
    {
        return !$isFiltered;
    }

    protected function prepareTemplateVarsList(): void
    {
        parent::prepareTemplateVarsList();
        $this->urlAdd = KLink::getRoute('index.php?option=com_configbox&controller=admincarrieraccounts&task=edit&id=0', false);
        $hasAccounts = Cbx::get(CarrierAccounts::class)->countAll() > 0;
        $this->checkLines = $hasAccounts ? Cbx::get(CarrierReadiness::class)->getLines() : [];
        if ($hasAccounts) {
            $this->contentAfterTitle = '<p class="cb-carriers-intro">' . hsc(KText::_('CBX_CARRIERS_INTRO', 'Your accounts with carriers. The checkout and your quotes show their prices, and your orders show where the parcels are.')) . '</p>'
                . ConfigboxScheduledJobsHelper::renderNotice(ScheduledJobs::SHIPMENTS_UPDATE);
        }
    }
}
