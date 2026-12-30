<?php

namespace Rovexo\CbxCore\Catalog\Views\Admin;

use ConfigboxBomHelper;
use KenedoPlatform;
use KRequest;
use Rovexo\CbxCore\Catalog\Controllers\Admin\BomCheckController as ConfigboxControllerAdminbomcheck;
use Rovexo\CbxCore\Catalog\Views\Admin\BomCheckView as ConfigboxViewAdminbomcheck;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Mvc\Model as KenedoModel;
use Rovexo\CbxCore\Framework\Mvc\View as KenedoView;
use Rovexo\CbxCore\Framework\Texts\Text as KText;

/**
 * The materials check screen.
 *
 * Three jobs on one screen, because an admin maintaining a materials list moves between them in one
 * sitting: which products' lists have gaps (and what they are), where a part is used, and swapping a
 * part everywhere in one step.
 *
 * @see ConfigboxControllerAdminbomcheck
 */
#[LegacyName('ConfigboxViewAdminbomcheck')]
class BomCheckView extends KenedoView {

	/** The short name: in addresses, permissions, template folders. It does not change with the name of the class. */
	public const SLUG = 'adminbomcheck';

	public $component = 'com_configbox';
	public $controllerName = 'adminbomcheck';

	/** @var array[] Every product with a list: id, title, status, rows, danger, warning, info */
	public $overview;

	/** @var int The product whose findings are shown, 0 for none */
	public $productId;

	/** @var string */
	public $productTitle;

	/** @var array[] The findings of that product */
	public $findings;

	/** @var array|null The diff a CSV import would apply, when previewing one (see ConfigboxBomSpreadsheetHelper::import) */
	public $importPreview = null;

	/** @var string The CSV content being previewed, carried into the apply step */
	public $importCsv = '';

	/** @var array<int, string> part id => "number - title", for the pickers */
	public $parts;

	/** @var int The part whose uses are shown, 0 for none */
	public $partId;

	/** @var string[] Where that part is used */
	public $uses;

	function getPageTitle() {
		return KText::_('Materials check');
	}

	function getStyleSheetUrls() {
		$urls = parent::getStyleSheetUrls();
		$urls[] = KenedoPlatform::p()->getUrlAssets().'/css/bom.css';
		return $urls;
	}

	function prepareTemplateVars() {

		$this->overview = ConfigboxBomHelper::checkAllProducts();

		$this->productId = KRequest::getInt('product_id', 0);
		$this->productTitle = '';
		$this->findings = array();

		if ($this->productId) {

			$product = KenedoModel::getModel('ConfigboxModelProducts')->getRecord($this->productId);

			if ($product) {
				$this->productTitle = $product->title;
				$this->findings = ConfigboxBomHelper::checkProduct($this->productId);
			}
			else {
				$this->productId = 0;
			}

		}

		$this->parts = array();
		foreach (KenedoModel::getModel('ConfigboxModelParts')->getRecords(array(), array(), array('propertyName' => 'part_number', 'direction' => 'ASC')) as $part) {
			$this->parts[(int) $part->id] = $part->part_number.' - '.$part->title;
		}

		$this->partId = KRequest::getInt('part_id', 0);
		$this->uses = array();

		if ($this->partId && isset($this->parts[$this->partId])) {
			$this->uses = ConfigboxBomHelper::describeUsesOfPart($this->partId);
		}
		else {
			$this->partId = 0;
		}

	}

}
