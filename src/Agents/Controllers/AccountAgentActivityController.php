<?php

namespace Rovexo\CbxCore\Agents\Controllers;

use ConfigboxAgentLogHelper;
use ConfigboxApiResponse;
use ConfigboxUserHelper;
use KenedoPlatform;
use Rovexo\CbxCore\Agents\Controllers\AccountAgentActivityController as ConfigboxControllerAccountagentactivity;
use Rovexo\CbxCore\Agents\Views\AccountAgentActivityView as ConfigboxViewAccountagentactivity;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Http\Link as KLink;
use Rovexo\CbxCore\Framework\Mvc\Controller as KenedoController;
use Rovexo\CbxCore\Framework\Mvc\View as KenedoView;
use Rovexo\CbxCore\Framework\Texts\Text as KText;

use function count;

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
#[LegacyName('ConfigboxControllerAccountagentactivity')]
class AccountAgentActivityController extends KenedoController {

	/** The short name: in addresses, permissions, template folders. It does not change with the name of the class. */
	public const SLUG = 'accountagentactivity';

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
