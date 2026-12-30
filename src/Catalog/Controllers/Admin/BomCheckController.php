<?php

namespace Rovexo\CbxCore\Catalog\Controllers\Admin;

use ConfigboxBomHelper;
use ConfigboxBomSpreadsheetHelper;
use KenedoPlatform;
use KRequest;
use Rovexo\CbxCore\Catalog\Controllers\Admin\BomCheckController as ConfigboxControllerAdminbomcheck;
use Rovexo\CbxCore\Catalog\Models\BomReferenceConfigsModel as ConfigboxModelBomReferenceConfigs;
use Rovexo\CbxCore\Catalog\Views\Admin\BomCheckView as ConfigboxViewAdminbomcheck;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Errors\ValidationException as KenedoValidationException;
use Rovexo\CbxCore\Framework\Http\Link as KLink;
use Rovexo\CbxCore\Framework\Mvc\Controller as KenedoController;
use Rovexo\CbxCore\Framework\Mvc\View as KenedoView;
use Rovexo\CbxCore\Framework\Texts\Text as KText;

use function count;
use function file_get_contents;
use function is_uploaded_file;
use function trim;

/**
 * The materials check: what each product's list forgets, where a part is used, and replacing a part
 * everywhere in one step.
 *
 * @see ConfigboxViewAdminbomcheck
 * @see ConfigboxBomHelper::checkProduct
 */
#[LegacyName('ConfigboxControllerAdminbomcheck')]
class BomCheckController extends KenedoController {

	/** The short name: in addresses, permissions, template folders. It does not change with the name of the class. */
	public const SLUG = 'adminbomcheck';

	protected function getDefaultModel() {
		return NULL;
	}

	protected function getDefaultView() {
		return KenedoView::getView('ConfigboxViewAdminbomcheck');
	}

	protected function getDefaultViewList() {
		return NULL;
	}

	protected function getDefaultViewForm() {
		return NULL;
	}

	/**
	 * Points every row, grid cell and kit item at another part.
	 */
	function replacePart() {

		$this->isAuthorized() or $this->abortUnauthorized();

		$fromId = KRequest::getInt('from_part_id', 0);
		$toId = KRequest::getInt('to_part_id', 0);
		$back = KLink::getRoute('index.php?option=com_configbox&controller=adminbomcheck&part_id='.$toId, false);

		try {
			$done = ConfigboxBomHelper::replacePart($fromId, $toId);
		}
		catch (KenedoValidationException $e) {
			$this->setRedirect($back, $e->getMessage(), 'error');
			return;
		}

		$this->setRedirect($back, KText::sprintf('Replaced on %s rows, %s grid cells and %s kit items.', $done['rows'], $done['cells'], $done['kitItems']));

	}

	/**
	 * Seeds a product's list from its answers' SKUs: a provisional part per unknown SKU, a row per
	 * answer. Idempotent.
	 */
	function seedFromSkus() {

		$this->isAuthorized() or $this->abortUnauthorized();

		$productId = KRequest::getInt('product_id', 0);
		$back = KLink::getRoute('index.php?option=com_configbox&controller=adminbomcheck&product_id='.$productId, false);

		try {
			$done = ConfigboxBomHelper::seedFromSkus($productId);
		}
		catch (KenedoValidationException $e) {
			$this->setRedirect($back, $e->getMessage(), 'error');
			return;
		}

		if (!$done['answers']) {
			$this->setRedirect($back, KText::_('No answer of this product carries a SKU - nothing to seed from.'), 'notice');
			return;
		}

		$this->setRedirect($back, KText::sprintf('%s answers carry a SKU - %s parts created as provisional, %s rows added, %s already there.', $done['answers'], $done['partsCreated'], $done['rowsCreated'], $done['skipped']));

	}

	/**
	 * Downloads a product's rows and grid cells as CSV, for a spreadsheet.
	 */
	function exportRows() {

		$this->isAuthorized() or $this->abortUnauthorized();

		$productId = KRequest::getInt('product_id', 0);
		$csv = ConfigboxBomSpreadsheetHelper::export($productId);

		return $this->getResponses()->download($csv, 'product-'.$productId.'-materials-rows.csv', 'text/csv; charset=utf-8')
			->setHeader('Cache-Control', 'no-store');

	}

	/**
	 * Reads an edited CSV and shows what applying it would change (preview), or applies it (apply=1
	 * with the same content). The content comes as an upload the first time and as a hidden field
	 * the second, so the operator confirms exactly what was shown.
	 */
	function importRows() {

		$this->isAuthorized() or $this->abortUnauthorized();

		$productId = KRequest::getInt('product_id', 0);
		$apply = KRequest::getInt('apply', 0) === 1;
		$back = KLink::getRoute('index.php?option=com_configbox&controller=adminbomcheck&product_id='.$productId, false);

		$csv = (string) KRequest::getVar('csv_content', '', 'METHOD', 'raw');

		if ($csv === '' && !empty($_FILES['csv_file']['tmp_name']) && is_uploaded_file($_FILES['csv_file']['tmp_name'])) {
			$csv = (string) file_get_contents($_FILES['csv_file']['tmp_name']);
		}

		if (trim($csv) === '') {
			$this->setRedirect($back, KText::_('Pick the CSV file to import.'), 'error');
			return;
		}

		try {
			$result = ConfigboxBomSpreadsheetHelper::import($productId, $csv, $apply);
		}
		catch (KenedoValidationException $e) {
			$this->setRedirect($back, $e->getMessage(), 'error');
			return;
		}

		if ($result['applied']) {
			$this->setRedirect($back, KText::sprintf('%s changes applied.', count($result['changes'])));
			return;
		}

		// The preview: the check screen with the diff, and the content carried along for the apply.
		$view = $this->getDefaultViewList();
		$view->importPreview = $result;
		$view->importCsv = $csv;
		$view->display();

	}

	/**
	 * Re-runs the references of every product with a list.
	 */
	function runAll() {

		$this->isAuthorized() or $this->abortUnauthorized();

		$db = KenedoPlatform::getDb();
		$db->setQuery("SELECT DISTINCT `product_id` FROM `#__cbx_bom_reference_configs`");

		$total = 0;
		$passed = 0;

		foreach ($db->loadResultList() ?: array() as $productId) {
			foreach (ConfigboxBomHelper::runReferencesOfProduct((int) $productId) as $result) {
				$total++;
				if ($result === ConfigboxModelBomReferenceConfigs::RESULT_PASS) {
					$passed++;
				}
			}
		}

		$this->setRedirect(KLink::getRoute('index.php?option=com_configbox&controller=adminbomcheck', false), KText::sprintf('%s of %s references pass.', $passed, $total), ($passed === $total) ? 'message' : 'notice');

	}

}
