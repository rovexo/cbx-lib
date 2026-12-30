<?php

namespace Rovexo\CbxCore\Sales\Controllers\Admin;

use ConfigboxDomPdfHelper;
use KRequest;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Mvc\Controller as KenedoController;
use Rovexo\CbxCore\Framework\Mvc\View as KenedoView;
use Rovexo\CbxCore\Sales\Controllers\Admin\OrderSlipController as ConfigboxControllerAdminorderslip;
use Rovexo\CbxCore\Sales\Views\Admin\OrderSlipView as ConfigboxViewAdminorderslip;

use function ob_get_clean;
use function ob_start;

#[LegacyName('ConfigboxControllerAdminorderslip')]
class OrderSlipController extends KenedoController {

	/** The short name: in addresses, permissions, template folders. It does not change with the name of the class. */
	public const SLUG = 'adminorderslip';

	/**
	 * @return NULL
	 */
	protected function getDefaultModel() {
		return NULL;
	}

	/**
	 * @return ConfigboxViewAdminorderslip
	 */
	protected function getDefaultView() {
		return KenedoView::getView('ConfigboxViewAdminorderslip');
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
		
		$slipView = KenedoView::getView('ConfigboxViewAdminorderslip');
		$slipView->orderId = $orderId;
		
		// Generate the PDF
		ob_start();
		$slipView->display();
		$html = ob_get_clean();

		$filename = 'manufacturing-slip-'.$orderId;

		$domPdf = ConfigboxDomPdfHelper::render($html, $slipView);
		$domPdf->stream($filename, array('Attachment'=>1));

		// The PDF is the complete response and its own Content-Type is already out, so the request
		// has to end here - dompdf's stream() does not do it for us, and this endpoint's URL carries
		// no output_mode=view_only, so the host would otherwise render the admin page around the PDF.
		$this->finishResponse();

	}
	
}