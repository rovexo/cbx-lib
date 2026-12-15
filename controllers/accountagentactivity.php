<?php
defined('CB_VALID_ENTRY') or die();

/**
 * ConfigboxControllerAccountagentactivity — a customer's own agent activity on the storefront: the
 * list as a page of its own, and the list again (as JSON) when the customer changes a filter or
 * asks for earlier entries.
 *
 * Whose entries is never asked of the request: the view reads the signed-in customer from the
 * session, and a visitor gets nothing.
 *
 * @see ConfigboxViewAccountagentactivity
 * @see ConfigboxAgentLogHelper::findForUser()
 */
class ConfigboxControllerAccountagentactivity extends KenedoController {

	protected function getDefaultModel() {
		return NULL;
	}

	/**
	 * @return ConfigboxViewAccountagentactivity
	 */
	protected function getDefaultView() {
		return KenedoView::getView('ConfigboxViewAccountagentactivity');
	}

	protected function getDefaultViewList() {
		return NULL;
	}

	protected function getDefaultViewForm() {
		return NULL;
	}

	/** @return bool Whether a customer is signed in. */
	protected function isSignedIn() {
		$user = ConfigboxUserHelper::getUser();
		return ($user && (int) $user->is_temporary === 0);
	}

	function display() {

		if (!$this->isSignedIn()) {
			KenedoPlatform::p()->sendSystemMessage(KText::_('Please sign in first.'), 'error');
			$this->setRedirect(KLink::getRoute('index.php?option=com_configbox&view=user', false));
			$this->redirect();
			return;
		}

		$this->wrapViewAndDisplay($this->getDefaultView());
	}

	/**
	 * The signed-in customer's entries alone. Answers JSON: html, total, shown, lastDay, summary.
	 */
	function entries() {

		if (!$this->isSignedIn()) {
			ConfigboxApiResponse::forbidden('NOT_SIGNED_IN', KText::_('Please sign in first.'))->send();
			return;
		}

		$view = $this->getDefaultView();
		$view->prepareTemplateVars();

		$this->sendJsonResponse(array(
			'html'    => $view->entriesHtml,
			'total'   => $view->total,
			'shown'   => $view->offset + count($view->rows),
			'lastDay' => $view->lastDay,
			'summary' => $view->getCountText(),
		));
	}

}
