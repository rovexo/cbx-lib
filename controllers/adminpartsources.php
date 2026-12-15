<?php
defined('CB_VALID_ENTRY') or die();

/**
 * Part sources: the stock CRUD, plus testing a source and importing from it.
 *
 * The two actions post the source's own form (see the `actions` row of the providersetting
 * template), so the record id arrives as `id`, and answer with a redirect back to the form and a
 * message. The import runs to the end within the request - the CSV adapter reads a file, which is
 * seconds even for a large one; a slow remote source gets a polled job when the REST adapter ships.
 *
 * @see ConfigboxPartSyncHelper
 */
class ConfigboxControllerAdminpartsources extends KenedoController {

	/**
	 * @return ConfigboxModelPartSources
	 */
	protected function getDefaultModel() {
		return KenedoModel::getModel('ConfigboxModelPartSources');
	}

	/**
	 * @return ConfigboxViewAdminpartsources
	 */
	protected function getDefaultView() {
		return $this->getDefaultViewList();
	}

	/**
	 * @return ConfigboxViewAdminpartsources
	 */
	protected function getDefaultViewList() {
		return KenedoView::getView('ConfigboxViewAdminpartsources');
	}

	/**
	 * @return ConfigboxViewAdminpartsource
	 */
	protected function getDefaultViewForm() {
		return KenedoView::getView('ConfigboxViewAdminpartsource');
	}

	/**
	 * Reaches the source without importing anything and says what it found. Answers JSON for the
	 * form task; a problem is a 409 with the sentence, success carries it in meta.feedback.
	 */
	function testConnection() {

		$this->isAuthorized() or $this->abortUnauthorized();

		$id = KRequest::getInt('id', 0);
		$source = $this->getDefaultModel()->getRecord($id);

		if (!$source) {
			ConfigboxApiResponse::notFound('NO_SUCH_SOURCE', KText::_('There is no such part source.'))->send();
			return;
		}

		try {
			$adapter = ConfigboxPartSourceRegistry::getSource((string) $source->source_key);
			$settings = ConfigboxProviderSettings::readBlob((string) $source->settings);
			$problem = $adapter->getConfigurationProblem($settings);

			if ($problem !== '') {
				ConfigboxApiResponse::conflict('SOURCE_NOT_CONFIGURED', $problem)->send();
				return;
			}

			$verdict = $adapter->testConnection($settings);
		}
		catch (Throwable $e) {
			ConfigboxApiResponse::conflict('SOURCE_UNREACHABLE', KText::sprintf('The source could not be reached - %s', $e->getMessage()))->send();
			return;
		}

		ConfigboxApiResponse::ok(array('id' => $id))->addMeta('feedback', KText::sprintf('The source answers. %s', $verdict))->send();

	}

	/**
	 * Imports from the source: everything (mode=full), or what changed (mode=incremental).
	 */
	function sync() {

		$this->isAuthorized() or $this->abortUnauthorized();

		$id = KRequest::getInt('id', 0);
		$mode = (KRequest::getString('mode', 'full') === 'incremental') ? ConfigboxPartSyncHelper::MODE_INCREMENTAL : ConfigboxPartSyncHelper::MODE_FULL;

		@set_time_limit(0);

		try {
			$run = ConfigboxPartSyncHelper::run($id, $mode);
		}
		catch (KenedoValidationException $e) {
			ConfigboxApiResponse::conflict('SYNC_REFUSED', $e->getMessage())->send();
			return;
		}

		// Nothing waiting (a drop folder between drops) is not a failure - and not an import either.
		if ($run['status'] === ConfigboxPartSyncHelper::STATUS_SKIPPED) {
			ConfigboxApiResponse::ok(array('run' => 0))->addMeta('feedback', (string) $run['message'])->send();
			return;
		}

		if ($run['status'] !== ConfigboxPartSyncHelper::STATUS_OK) {
			ConfigboxApiResponse::conflict('SYNC_FAILED', KText::sprintf('The import failed - %s', $run['message']))->send();
			return;
		}

		ConfigboxApiResponse::ok(array('run' => (int) $run['id']))->addMeta('feedback', KText::sprintf('Imported - %s', $run['message']))->send();

	}

}
