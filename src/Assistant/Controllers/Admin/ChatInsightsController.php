<?php

namespace Rovexo\CbxCore\Assistant\Controllers\Admin;

use ConfigboxChatAdvisorHelper;
use KRequest;
use Rovexo\CbxCore\Assistant\Controllers\Admin\ChatInsightsController as ConfigboxControllerAdminchatinsights;
use Rovexo\CbxCore\Assistant\Controllers\Admin\ChatRecommendationsController as ConfigboxControllerAdminchatrecommendations;
use Rovexo\CbxCore\Assistant\Views\Admin\ChatRecommendationsView as ConfigboxViewAdminchatrecommendations;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Http\Link as KLink;
use Rovexo\CbxCore\Framework\Mvc\Controller as KenedoController;
use Rovexo\CbxCore\Framework\Mvc\Model as KenedoModel;
use Rovexo\CbxCore\Framework\Mvc\View as KenedoView;

/**
 * Where the Conversation Insights screen was.
 *
 * The screen is gone: its figures are the band on top of the Recommendations screen, and what else
 * it showed - how the assistant is doing, the raw requests of visitors, what is shared with the
 * software vendor - sits on that screen too. This controller stays for the addresses that are out
 * there (bookmarks, links in e-mails and notes): every one of them lands on Recommendations, with
 * the section it pointed at open.
 *
 * Same access gate as the journal itself (Super Users on Joomla, administrators on WordPress).
 *
 * @see ConfigboxControllerAdminchatrecommendations
 * @see ConfigboxViewAdminchatrecommendations
 */
#[LegacyName('ConfigboxControllerAdminchatinsights')]
class ChatInsightsController extends KenedoController {

	/** The short name: in addresses, permissions, template folders. It does not change with the name of the class. */
	public const SLUG = 'adminchatinsights';

	/**
	 * @param string $task
	 * @return bool
	 * @see ConfigboxChatAdvisorHelper::currentUserMayViewJournal()
	 */
	public function isAuthorized($task = '') {

		if (parent::isAuthorized($task) == false) {
			return false;
		}

		return ConfigboxChatAdvisorHelper::currentUserMayViewJournal();

	}

	protected function getDefaultModel() {
		return KenedoModel::getModel('ConfigboxModelChatRecommendations');
	}

	protected function getDefaultView() {
		return KenedoView::getView('ConfigboxViewAdminchatrecommendations');
	}

	protected function getDefaultViewList() {
		return $this->getDefaultView();
	}

	protected function getDefaultViewForm() {
		return $this->getDefaultView();
	}

	/**
	 * To the Recommendations screen. A link that chose a period of the demand ledger (&days=)
	 * lands on that ledger, open, with the period kept.
	 */
	function display() {

		$this->isAuthorized() or $this->abortUnauthorized();

		$url = 'index.php?option=com_configbox&controller=adminchatrecommendations';
		$fragment = '';

		if (KRequest::getVar('days', null) !== null) {
			$url .= '&section=demand&days='.KRequest::getInt('days', 30);
			$fragment = '#cadv-section-demand';
		}

		$this->setRedirect(KLink::getRoute($url, false).$fragment);

	}

}
