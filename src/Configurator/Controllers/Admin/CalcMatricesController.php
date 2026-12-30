<?php

namespace Rovexo\CbxCore\Configurator\Controllers\Admin;

use ConfigboxApiResponse;
use KRequest;
use Rovexo\CbxCore\Cbx;
use Rovexo\CbxCore\Configurator\Controllers\Admin\CalcMatricesController as ConfigboxControllerAdmincalcmatrices;
use Rovexo\CbxCore\Configurator\Models\CalcMatricesModel as ConfigboxModelCalcMatrices;
use Rovexo\CbxCore\Configurator\Views\Admin\CalcMatrixView as ConfigboxViewAdmincalcmatrix;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Events\Observers as KenedoObserver;
use Rovexo\CbxCore\Framework\Logging\Log as KLog;
use Rovexo\CbxCore\Framework\Mvc\Controller as KenedoController;
use Rovexo\CbxCore\Framework\Mvc\Model as KenedoModel;
use Rovexo\CbxCore\Framework\Mvc\View as KenedoView;
use Rovexo\CbxCore\Framework\Spreadsheet\SpreadsheetException;
use Rovexo\CbxCore\Framework\Spreadsheet\SpreadsheetReader;
use Rovexo\CbxCore\Framework\Texts\Text as KText;

use function array_values;
use function is_array;

#[LegacyName('ConfigboxControllerAdmincalcmatrices')]
class CalcMatricesController extends KenedoController {

	/** The short name: in addresses, permissions, template folders. It does not change with the name of the class. */
	public const SLUG = 'admincalcmatrices';

	/**
	 * @return ConfigboxModelCalcMatrices
	 */
	protected function getDefaultModel() {
		return KenedoModel::getModel('ConfigboxModelCalcMatrices');
	}

	/**
	 * @return ConfigboxViewAdmincalcmatrix
	 */
	protected function getDefaultView() {
		return $this->getDefaultViewForm();
	}

	/**
	 * @return NULL
	 */
	protected function getDefaultViewList() {
		return NULL;
	}

	/**
	 * @return ConfigboxViewAdmincalcmatrix
	 */
	protected function getDefaultViewForm() {
		return KenedoView::getView('ConfigboxViewAdmincalcmatrix');
	}

	/**
	 * Takes in an uploaded table (.xlsx, .xls or .csv) and answers with its rows: `rows`, a list of
	 * rows, each a list of cell values (numbers as numbers, null for an empty cell).
	 *
	 * The file is read by Rovexo\CbxCore\Framework\Spreadsheet\SpreadsheetReader, the component's own
	 * reader. A store adds a kind of file with a class of the same name under CbxCustom\ in its
	 * customization folder, or steps in with the event onConfigboxReadMatrixSpreadsheet
	 * (&$rows, $file, $fileName): fill $rows to read the file itself.
	 */
	public function getMatrixDataFromSpreadsheet() {
		// Check authorization, abort if negative
		$this->isAuthorized() or $this->abortUnauthorized();

		$file = KRequest::getFile('file');
		if(!$file){
			ConfigboxApiResponse::badRequest('NO_FILE_UPLOADED', KText::_('No file has been uploaded.'))->send();
			return;
		}

		$rows = NULL;
		KenedoObserver::triggerEvent('onConfigboxReadMatrixSpreadsheet', array(&$rows, $file['tmp_name'], $file['name']));

		if (!is_array($rows)) {
			try {
				$rows = Cbx::get(SpreadsheetReader::class)->read($file['tmp_name'], $file['name']);
			}
			catch (SpreadsheetException $e) {
				KLog::log('Matrix import: cannot read "'.$file['name'].'" ('.$e->getReason().'): '.$e->getMessage(), 'error');
				ConfigboxApiResponse::badRequest('SPREADSHEET_UNREADABLE', KText::sprintf('Error loading file %s', $file['name']))->send();
				return;
			}
		}

		if(empty($rows)) {
			ConfigboxApiResponse::badRequest('SPREADSHEET_EMPTY', KText::_('Could not read any data from the spreadsheet.'))->send();
			return;
		}

		// `rows`, not a bare `data` array: data is always an object, so adding a field later cannot
		// change the response's shape.
		ConfigboxApiResponse::ok(array('rows' => array_values($rows)))->send();

	}

	function edit() {

		// Check authorization, abort if negative
		$this->isAuthorized() or $this->abortUnauthorized();

		$productId = KRequest::getInt('productId');
		$matrixId = KRequest::getInt('id');

		$view = $this->getDefaultViewForm();
		$view->setProductId($productId);
		$view->setMatrixId($matrixId);
		$view->display();

	}

}
