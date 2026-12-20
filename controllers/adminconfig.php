<?php
defined('CB_VALID_ENTRY') or die();

class ConfigboxControllerAdminconfig extends KenedoController {

	/**
	 * Request guards that differ from what the task names say (KenedoController::getRequestGuard()).
	 * Renewing the WordPress pages creates and changes pages.
	 *
	 * @return string[]
	 */
	protected function getTaskGuards() {
		return array(
			'renewWordpressPages' => KenedoController::GUARD_FORM,
			// Changes nothing, but sends a key to a provider: never on a request from another site.
			'checkAiKey' => KenedoController::GUARD_FORM,
		);
	}

	/**
	 * @return ConfigboxModelConfig
	 */
	protected function getDefaultModel() {
		return KenedoModel::getModel('ConfigboxModelConfig');
	}

	/**
	 * @return ConfigboxViewAdminconfig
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
	 * @return ConfigboxViewAdminconfig
	 */
	protected function getDefaultViewForm() {
		return KenedoView::getView('ConfigboxViewAdminconfig');
	}
	
	function display() {
		$this->edit();
	}

	function renewWordpressPages() {

		// Was missing its authorization call - see the note in admindashboard::removeFileStructureWarning.
		$this->isAuthorized() or $this->abortUnauthorized();

		try {
			ConfigboxWordpressHelper::renewPages();
		}
		catch (Exception $e) {

			$identifier = KLog::logException($e);

			ConfigboxApiResponse::serverError('RENEW_PAGES_FAILED', $e->getMessage())
				->addError('RENEW_PAGES_FAILED', 'See the ConfigBox error log, identifier ' . $identifier . '.')
				->send();

			return;
		}

		ConfigboxApiResponse::ok(array('renewed' => true))
			->addMeta('feedback', KText::_('Pages renewed.'))
			->send();

	}

	/**
	 * The Check key button of an AI provider's key: tries the key with the provider and says whether
	 * it is accepted. The key typed into the form (not saved yet) when there is one, the stored key
	 * otherwise. The key itself never comes back.
	 *
	 * Request: provider (a ConfigboxAiModels provider id), key (optional).
	 * Answer: {ok: bool, message: string}
	 */
	function checkAiKey() {

		$this->isAuthorized() or $this->abortUnauthorized();

		$providerId = (string) KRequest::getKeyword('provider', '');
		$typed = trim((string) KRequest::getVar('key', '', 'METHOD', 'raw'));

		$key = ($typed !== '') ? $typed : ConfigboxAiGateway::getKey($providerId);

		ConfigboxApiResponse::ok(ConfigboxAiGateway::checkKey($providerId, $key))->send();

	}

}
