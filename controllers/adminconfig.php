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
	
}
