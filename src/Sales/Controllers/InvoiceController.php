<?php

namespace Rovexo\CbxCore\Sales\Controllers;

use ConfigboxPermissionHelper;
use ConfigboxUserHelper;
use KenedoPlatform;
use KRequest;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Errors\NotFoundException as KenedoNotFoundException;
use Rovexo\CbxCore\Framework\Logging\Log as KLog;
use Rovexo\CbxCore\Framework\Mvc\Controller as KenedoController;
use Rovexo\CbxCore\Framework\Mvc\Model as KenedoModel;
use Rovexo\CbxCore\Framework\Texts\Text as KText;
use Rovexo\CbxCore\Sales\Controllers\InvoiceController as ConfigboxControllerInvoice;

use function is_file;

#[LegacyName('ConfigboxControllerInvoice')]
class InvoiceController extends KenedoController {

	/** The short name: in addresses, permissions, template folders. It does not change with the name of the class. */
	public const SLUG = 'invoice';

	/**
	 * @return NULL
	 */
	protected function getDefaultModel() {
		return NULL;
	}

	/**
	 * @return NULL The download sends the stored file; the PDF is made by ConfigboxInvoiceDocument
	 */
	protected function getDefaultView() {
		return NULL;
	}

	/**
	 * @return NULL
	 */
	protected function getDefaultViewList() {
		return NULL;
	}

	/**
	 * @return NULL
	 */
	protected function getDefaultViewForm() {
		return NULL;
	}

	function display() {
		
		$orderId = KRequest::getInt('order_id');

		if (KenedoModel::getModel('ConfigboxModelOrderrecord')->orderBelongsToUser($orderId) == false) {
			$platformUserId = KenedoPlatform::p()->getUserId();
			if (ConfigboxPermissionHelper::canDownloadInvoices($platformUserId) !== true) {
				KLog::log('Customer with ID "'.ConfigboxUserHelper::getUserId().'" asked for the invoice of order ID "'.$orderId.'", which is not theirs.', 'permissions');
				throw new KenedoNotFoundException(KText::_('Invoice not found.'), 404);
			}
		}

		$model = KenedoModel::getModel('ConfigboxModelInvoice');
		$invoiceData = $model->getInvoiceData($orderId);

		if (!$invoiceData) {
			throw new KenedoNotFoundException(KText::_('Invoice not found.'), 404);
		}

		$file = KenedoPlatform::p()->getDirDataCustomer().'/private/invoices/'.$invoiceData->file;
		
		$filename = KText::sprintf('Invoice_%s',$invoiceData->invoice_number). '.pdf';
		
		// The host sends the file alone: whatever was buffered until then - a stray notice would corrupt the PDF - is
		// dropped, and nothing is appended.
		if (is_file($file)) {
			return $this->getResponses()->file($file, $filename, 'application/pdf')->setHeader('Cache-Control', 'private');
		}

		KLog::log('The invoice file of order ID "'.$orderId.'" is not where it should be: "'.$file.'".', 'error');
		throw new KenedoNotFoundException(KText::_('Invoice not found.'), 404);
	}
	
}
