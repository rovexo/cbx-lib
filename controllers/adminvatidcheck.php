<?php
defined('CB_VALID_ENTRY') or die();

/**
 * The back office's "Check the VAT ID again" (ConfigboxVatIdValidation): on a Commerce order or quote, a classic order,
 * a Commerce address and a customer. Answers JSON with the refreshed panel (ConfigboxViewAdminvatidcheck), which the button in
 * the panel puts in place of the old one (admin.js, .trigger-vat-id-recheck).
 */
class ConfigboxControllerAdminvatidcheck extends KenedoController {

	/**
	 * Asks VIES: changes what is recorded on the document.
	 *
	 * @return string[]
	 */
	protected function getTaskGuards() {
		return array(
			'recheck' => KenedoController::GUARD_FORM,
		);
	}

	protected function getDefaultModel() {
		return NULL;
	}

	protected function getDefaultView() {
		return KenedoView::getView('ConfigboxViewAdminvatidcheck');
	}

	protected function getDefaultViewList() {
		return NULL;
	}

	protected function getDefaultViewForm() {
		return NULL;
	}

	/**
	 * Params: doc_type (quote | order | classic | address | customer), doc_id. Answers {ok, message, status, html}.
	 */
	function recheck() {

		$this->isAuthorized() or $this->abortUnauthorized();

		$docType = KRequest::getKeyword('doc_type', '');
		$docId = KRequest::getInt('doc_id', 0);

		if (!in_array($docType, array('quote', 'order', 'classic', 'address', 'customer'), true) || !$docId) {
			ConfigboxApiResponse::problem(400, 'BAD_REQUEST', 'doc_type (quote, order, classic, address, customer) and doc_id are needed.')->send();
			return;
		}

		// A regional sales manager sees only the documents of their region; the store-wide re-check is not theirs
		if (ConfigboxCommerce2ManagerScope::isRestricted()) {
			ConfigboxApiResponse::problem(403, 'NOT_PERMITTED', KText::_('You are not permitted to do this.'))->send();
			return;
		}

		try {
			if ($docType === 'address') {
				$result = ConfigboxVatIdValidation::refreshAddress($docId, true);
				$check = $result ? ConfigboxVatIdValidation::describe($result) : null;
			}
			elseif ($docType === 'customer') {
				$vatId = KenedoView::getView('ConfigboxViewAdminvatidcheck')->setDocument('customer', $docId)->vatId;
				$check = ($vatId !== '') ? ConfigboxVatIdValidation::describe(ConfigboxVatIdValidation::check($vatId, 'admin', true)) : null;
			}
			else {
				$check = ConfigboxVatIdValidation::recheckDocument($docType, $docId, 'admin');
			}
		}
		catch (Exception $e) {
			KLog::logException($e);
			ConfigboxApiResponse::problem(500, 'INTERNAL_ERROR', $e->getMessage())->send();
			return;
		}

		$view = KenedoView::getView('ConfigboxViewAdminvatidcheck');
		$view->setDocument($docType, $docId);

		ConfigboxApiResponse::ok(array(
			'ok' => ($check !== null),
			'status' => $check ? $check->status : '',
			'message' => $check
				? sprintf(KText::_('VAT_ID_RECHECK_DONE', 'Checked again: %s.'), ConfigboxVatIdValidation::getStatusLabel($check->status))
				: KText::_('VAT_ID_RECHECK_NONE', 'There is no VAT ID to check.'),
			'html' => $view->getViewOutput(),
		))->send();
	}

}
