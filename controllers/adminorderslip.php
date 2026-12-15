<?php
defined('CB_VALID_ENTRY') or die();

class ConfigboxControllerAdminorderslip extends KenedoController {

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