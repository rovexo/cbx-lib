<?php

namespace Rovexo\CbxCore\Sales\Views\Admin;

use ConfigboxBomHelper;
use KenedoPlatform;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Mvc\View as KenedoView;
use Rovexo\CbxCore\Sales\Views\Admin\OrderMaterialsPdfView as ConfigboxViewAdminordermaterialspdf;
use Rovexo\CbxCore\Sales\Views\Admin\OrderSlipView as ConfigboxViewAdminorderslip;

/**
 * The production sheet of an order: the materials frozen with it, per position with the
 * configuration code, the attributes and the cuts, then the purchasing list over the order - as
 * HTML that ConfigboxControllerAdminorders::materialsPdf() hands to dompdf.
 *
 * Extends the order slip's view for the store, logo and CSS it prepares; the page is its own.
 */
#[LegacyName('ConfigboxViewAdminordermaterialspdf')]
class OrderMaterialsPdfView extends ConfigboxViewAdminorderslip {

	/** The short name: in addresses, permissions, template folders. It does not change with the name of the class. */
	public const SLUG = 'adminordermaterialspdf';

	/** @var array The frozen materials, see ConfigboxBomHelper::getFrozenMaterialsOfOrder */
	public $materials;

	/** @var bool Whether costs and the margin go on the sheet - never for a sheet handed to production */
	public $showCosts = false;

	/**
	 * @var ConfigboxViewAdminorderslip The order slip's view, prepared with this sheet's store data: its
	 * 'header_footer' template draws the sheet's header and footer (a customization's override of it
	 * applies here too). Hand it to ConfigboxDomPdfHelper::render().
	 */
	public $pageDecorationView;

	function prepareTemplateVars() {

		parent::prepareTemplateVars();

		$this->materials = ConfigboxBomHelper::getFrozenMaterialsOfOrder((int) $this->orderId);
		$this->hrefCssSystem = KenedoPlatform::p()->getDirAssets().'/css/pdf-materials.css';

		$this->pageDecorationView = KenedoView::getView('ConfigboxViewAdminorderslip');
		foreach (array('orderRecord', 'shopData', 'shopCountryName', 'useShopLogo', 'shopLogoUrl', 'shopLogoWidth', 'shopLogoHeight') as $key) {
			$this->pageDecorationView->{$key} = $this->{$key};
		}

	}

}
