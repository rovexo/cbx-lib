<?php
defined('CB_VALID_ENTRY') or die();

class ConfigboxControllerAdminlicense extends KenedoController {

	/**
	 * Request guards that differ from what the task names say (KenedoController::getRequestGuard()).
	 * Checking the licence now asks the licence server and stores its answer.
	 *
	 * @return string[]
	 */
	protected function getTaskGuards() {
		return array(
			'checkNow' => KenedoController::GUARD_FORM,
		);
	}

	/**
	 * @return NULL
	 */
	protected function getDefaultModel() {
		return NULL;
	}

	/**
	 * @return ConfigboxViewAdminlicense
	 */
	protected function getDefaultView() {
		return KenedoView::getView('ConfigboxViewAdminlicense');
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

	function storeLicenseKey() {
		
		if (KenedoPlatform::p()->isAuthorized('com_configbox.core.manage', NULL, 20) == false) {

			ConfigboxApiResponse::forbidden('NOT_PERMITTED', KText::_('Only users that have permission to manage the component can set the license key.'))->send();

			return;
		}
		
		$db = KenedoPlatform::getDb();
		$key = KRequest::getString('license_key','');
		$key = str_ireplace(' ', '', $key);
		$key = strtoupper($key);

		// The form is never prefilled with the stored key: nothing entered keeps it.
		if ($key === '') {
			ConfigboxApiResponse::ok(array('licenseKeyStored' => false))
				->addMeta('feedback', KText::_('KENEDO_SECRET_KEPT', 'Nothing entered - the stored value is kept.'))
				->send();
			return;
		}
		
		$query = 'SELECT `id` FROM `#__configbox_config` LIMIT 1';
		$db->setQuery($query);
		$row = $db->loadResult();
		
		if (!$row) {
			$query = "INSERT INTO `#__configbox_config` (`id`) VALUES (1);";
			$db->setQuery($query);
			$db->query();
		}
		
		$query = 'UPDATE `#__configbox_config` SET `product_key` = "'.$db->getEscaped($key).'" WHERE `id` = 1 LIMIT 1';
		$db->setQuery($query);
		$db->query();

		// A new key is a new licence: pull its entitlement at once (decision D13 - no nudge needed).
		ConfigboxLicense::flushCache();
		if (ConfigboxLicense::getServerUrl() !== '') {
			ConfigboxLicense::checkNow('key_changed');
		}

		// Stores the key and says so. Where to go next is the client's call - it used to redirect to the
		// dashboard, which meant the caller could not tell a stored key from a rejected one.
		ConfigboxApiResponse::ok(array('licenseKeyStored' => true))
			->addMeta('feedback', KText::_('License key saved.'))
			->send();

	}

	/**
	 * Check now (spec §7.5, decision D17): asks the licence server for this site's entitlement at
	 * once. One a minute. Answers {ok, code, message, state} - the page reloads to show the result.
	 */
	function checkNow() {

		if (!isset($_SERVER['REQUEST_METHOD']) || strtoupper((string) $_SERVER['REQUEST_METHOD']) !== 'POST' || ConfigboxFormTokenHelper::requestHasValidToken() == false) {
			ConfigboxApiResponse::forbidden('POST_REQUIRED', KText::_('LICENCE_CHECK_NOT_PERMITTED', 'Please reload the page and try again.'))->send();
			return;
		}

		$result = ConfigboxLicense::checkNow('manual');

		$response = $result['ok']
			? ConfigboxApiResponse::ok(array('state' => ConfigboxLicense::getState()))
			: ConfigboxApiResponse::problem(($result['code'] === 'RATE_LIMITED') ? 429 : (($result['code'] === 'NOT_READY') ? 409 : 502), preg_replace('/[^A-Z0-9_]/', '_', strtoupper($result['code'])), $result['message']);

		$response->addMeta('feedback', $result['message'])->send();
	}

	/**
	 * The bill of materials is back (decision D7): adds the materials of the orders placed while it
	 * was off - or, with `dismiss=1`, does not, and does not offer it again.
	 */
	function backfillMaterials() {

		if (!isset($_SERVER['REQUEST_METHOD']) || strtoupper((string) $_SERVER['REQUEST_METHOD']) !== 'POST' || ConfigboxFormTokenHelper::requestHasValidToken() == false) {
			ConfigboxApiResponse::forbidden('POST_REQUIRED', KText::_('LICENCE_CHECK_NOT_PERMITTED', 'Please reload the page and try again.'))->send();
			return;
		}

		$since = (int) ConfigboxLicense::getVar(ConfigboxLicense::VAR_BOM_BACKFILL);

		if (KRequest::getInt('dismiss', 0) === 1 || $since <= 0 || !ConfigboxBomHelper::isAvailable()) {
			ConfigboxLicense::setVar(ConfigboxLicense::VAR_BOM_BACKFILL, '0');
			ConfigboxApiResponse::ok(array('orders' => 0, 'lines' => 0))->send();
			return;
		}

		$result = ConfigboxBomHelper::backfillOrders(ConfigboxBomHelper::getOrdersMissingMaterials($since));
		ConfigboxLicense::setVar(ConfigboxLicense::VAR_BOM_BACKFILL, '0');

		ConfigboxApiResponse::ok($result)
			->addMeta('feedback', str_replace('{count}', (string) $result['orders'], KText::_('LICENCE_BOM_BACKFILL_DONE', 'Materials added to {count} orders.')))
			->send();
	}

	/**
	 * Downloads the data of an add-on as a ZIP (spec §6.1, decision D5): while it is licensed and for
	 * 90 days after it ended.
	 */
	function exportAddonData() {

		$addon = KRequest::getKeyword('addon', '');

		if (!in_array($addon, ConfigboxLicense::ADDONS, true) || !ConfigboxLicense::mayExport($addon)) {
			ConfigboxApiResponse::forbidden('EXPORT_NOT_AVAILABLE', KText::_('LICENCE_EXPORT_NOT_AVAILABLE', 'The data of this add-on can no longer be downloaded here.'))->send();
			return;
		}

		$file = ConfigboxLicenseExport::buildZip($addon);

		if ($file === '') {
			ConfigboxApiResponse::serverError('EXPORT_FAILED', KText::_('LICENCE_EXPORT_FAILED', 'The download could not be prepared. Please try again.'))->send();
			return;
		}

		while (ob_get_level() > 0) {
			ob_end_clean();
		}

		header('Content-Type: application/zip');
		header('Content-Disposition: attachment; filename="cbx-'.$addon.'-data-'.gmdate('Y-m-d').'.zip"');
		header('Content-Length: '.filesize($file));
		header('Cache-Control: no-cache, must-revalidate');

		readfile($file);
		@unlink($file);

		exit;
	}

}
