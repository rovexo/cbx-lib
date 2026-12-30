<?php

namespace Rovexo\CbxCore\Customer\Controllers;

use ConfigboxBackOfficeAccounts;
use ConfigboxInvitationHelper;
use Exception;
use KenedoPlatform;
use KRequest;
use Rovexo\CbxCore\Customer\Controllers\InvitationsController as ConfigboxControllerInvitations;
use Rovexo\CbxCore\Customer\Views\InvitationsView as ConfigboxViewInvitations;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Errors\ValidationException as KenedoValidationException;
use Rovexo\CbxCore\Framework\Logging\Log as KLog;
use Rovexo\CbxCore\Framework\Mvc\Controller as KenedoController;
use Rovexo\CbxCore\Framework\Mvc\View as KenedoView;
use Rovexo\CbxCore\Framework\Texts\Text as KText;

use function sprintf;

/**
 * ConfigboxControllerInvitations — the back office's invitations: who was invited to an account,
 * what became of it, and the three things staff do with one - invite somebody, send an invitation
 * again, withdraw it.
 *
 * Not a metadata-driven list: an invitation is made and changed only through
 * ConfigboxInvitationHelper (it sends mail, makes tokens, puts people into companies), so there is no
 * record form and nothing to edit field by field.
 *
 * Tasks answer in the background with JSON (`success`, `message`, and `html`, the list as it is
 * now). The dialog's form (task `form`) is HTML, asked for by assets/javascript/invitations.js - from
 * this screen, and from a company's record ("Invite a person").
 */
#[LegacyName('ConfigboxControllerInvitations')]
class InvitationsController extends KenedoController {

	/** The short name: in addresses, permissions, template folders. It does not change with the name of the class. */
	public const SLUG = 'invitations';

	protected function getDefaultModel() {
		return NULL;
	}

	/**
	 * @return ConfigboxViewInvitations
	 */
	protected function getDefaultView() {
		return KenedoView::getView('ConfigboxViewInvitations');
	}

	protected function getDefaultViewList() {
		return NULL;
	}

	protected function getDefaultViewForm() {
		return NULL;
	}

	/**
	 * Back office, every task: the name carries no `admin` prefix.
	 *
	 * @param string $task
	 * @return bool
	 */
	protected function requiresBackOfficeAccess($task) {
		return true;
	}

	function display() {
		$this->wrapViewAndDisplay($this->getDefaultView());
	}

	/**
	 * The list alone, for the filters: HTML.
	 */
	function listing() {
		$view = $this->getDefaultView();
		$view->prepareTemplateVars();
		$view->renderView('list');
	}

	/**
	 * The dialog's form: HTML. `company_id` chooses the company (and with it the kind) beforehand.
	 */
	function form() {
		$view = $this->getDefaultView();
		$view->presetCompanyId = KRequest::getInt('company_id');
		$view->prepareTemplateVars();
		$view->renderView('form');
	}

	/**
	 * Invite somebody - or add them right away when they have an account.
	 */
	function invite() {

		try {

			$platform = KenedoPlatform::p();

			$result = ConfigboxInvitationHelper::invite(array(
				'email'        => KRequest::getString('email', ''),
				'first_name'   => KRequest::getString('first_name', ''),
				'last_name'    => KRequest::getString('last_name', ''),
				'language_tag' => KRequest::getString('language_tag', ''),
				'kind'         => KRequest::getKeyword('kind', ''),
				'company_id'   => KRequest::getInt('company_id'),
				'role'         => KRequest::getKeyword('role', ''),
				'note'         => KRequest::getVar('note', '', 'METHOD', 'string'),
			), ConfigboxBackOfficeAccounts::getCurrentUserId(), ConfigboxBackOfficeAccounts::getFullName(ConfigboxBackOfficeAccounts::getCurrentUserId()));

			$this->answer(true, $result['message'], array('outcome' => $result['outcome'], 'invitationId' => (int) $result['invitation']->id));
		}
		catch (KenedoValidationException $e) {
			// `issues`: each problem by its field, for the dialog to mark them all where they stand
			// (configbox/formissues); `message` is the first, for whoever reads only that.
			$this->answer(false, $e->getMessage(), array('issues' => (object) $e->getMessagesByField()));
		}
		catch (Exception $e) {
			KLog::log('Inviting somebody failed: '.$e->getMessage(), 'error');
			$this->answer(false, KText::_('INVITATION_ERROR_UNEXPECTED', 'That did not work. Please try again; if it keeps happening, look into the error log.'));
		}
	}

	function resend() {

		try {
			$invitation = ConfigboxInvitationHelper::resend(KRequest::getInt('id'));
			$this->answer(true, sprintf(KText::_('INVITATION_DONE_RESENT', 'The invitation went to %s again, with a new link. The earlier link no longer works.'), $invitation->email));
		}
		catch (KenedoValidationException $e) {
			$this->answer(false, $e->getMessage());
		}
	}

	function withdraw() {

		try {
			$invitation = ConfigboxInvitationHelper::withdraw(KRequest::getInt('id'));
			$this->answer(true, sprintf(KText::_('INVITATION_DONE_WITHDRAWN', 'The invitation of %s is withdrawn. Its link no longer works.'), $invitation->email));
		}
		catch (KenedoValidationException $e) {
			$this->answer(false, $e->getMessage());
		}
	}

	/**
	 * @param bool   $success
	 * @param string $message
	 * @param array  $more Further values for the answer
	 */
	protected function answer($success, $message, array $more = array()) {

		$view = $this->getDefaultView();
		$view->prepareTemplateVars();

		$this->sendJsonResponse(array(
			'success' => (bool) $success,
			'message' => (string) $message,
			'html'    => $view->getViewOutput('list'),
		) + $more);
	}

}
