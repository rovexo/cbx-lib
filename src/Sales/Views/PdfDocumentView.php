<?php

namespace Rovexo\CbxCore\Sales\Views;

use ConfigboxCountryHelper;
use ConfigboxStoreHelper;
use KenedoPlatform;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Mvc\View as KenedoView;
use Rovexo\CbxCore\Sales\Views\PdfDocumentView as ConfigboxViewPdfdocument;

use function is_file;

/**
 * What every store PDF shares - the page, the type scale, the letterhead and the address/details
 * blocks - so the quotation, invoice, order slip, production sheet and the Commerce 2 quotes and
 * orders look like one set. Not a page of its own: a document's view makes one with setStore() and
 * prints its templates.
 *
 * Templates (override them in the customization like any other):
 * - `styles`     the shared CSS (`<style>`): @page, body, h1, .letterhead, .parties, .party-block,
 *                .data-block, .block-label, .meta
 * - `letterhead` the store's letterhead: logo left, name, address and contact right
 *
 * The footer and the page numbers are drawn per page by ConfigboxPdfPage::drawStoreDecoration().
 */
#[LegacyName('ConfigboxViewPdfdocument')]
class PdfDocumentView extends KenedoView {

	/** The short name: in addresses, permissions, template folders. It does not change with the name of the class. */
	public const SLUG = 'pdfdocument';

	public $component = 'com_configbox';
	public $controllerName = '';

	/**
	 * @var object Store information (ConfigboxStoreHelper::getStoreRecord())
	 */
	public $shopData;

	/**
	 * @var string The store's country
	 */
	public $shopCountryName = '';

	/**
	 * @var string The logo file on disk, '' for none
	 */
	public $shopLogoPath = '';

	/**
	 * @return NULL
	 */
	function getDefaultModel() {
		return NULL;
	}

	/**
	 * Sets the view up for the documents of a store:
	 * `KenedoView::getView('ConfigboxViewPdfdocument')->setStore($storeId)`
	 *
	 * @param int|null $storeId The store, NULL for the current one
	 * @return ConfigboxViewPdfdocument
	 */
	function setStore($storeId = null) {
		$view = $this;
		$view->shopData = $storeId ? ConfigboxStoreHelper::getStoreRecord($storeId) : ConfigboxStoreHelper::getStoreRecord();
		$view->shopCountryName = !empty($view->shopData->country_id) ? (string) ConfigboxCountryHelper::getCountryName($view->shopData->country_id) : '';
		$logo = !empty($view->shopData->shoplogo) ? KenedoPlatform::p()->getDirDataStore().'/public/shoplogos/'.$view->shopData->shoplogo : '';
		$view->shopLogoPath = ($logo !== '' && is_file($logo)) ? $logo : '';
		return $view;
	}

}
