<?php

namespace Rovexo\CbxCore\Store\Controllers\Admin;

use Rovexo\CbxCore\Cbx;
use Rovexo\CbxCore\Access\AccessCheck;
use Rovexo\CbxCore\Access\Permissions;
use ConfigboxApiResponse;
use ConfigboxBomHelper;
use ConfigboxFormTokenHelper;
use ConfigboxLicense;
use ConfigboxLicenseExport;
use KenedoPlatform;
use KRequest;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Mvc\Controller as KenedoController;
use Rovexo\CbxCore\Framework\Mvc\View as KenedoView;
use Rovexo\CbxCore\Framework\Texts\Text as KText;
use Rovexo\CbxCore\Store\Controllers\Admin\LicenseController as ConfigboxControllerAdminlicense;
use Rovexo\CbxCore\Store\Views\Admin\LicenseView as ConfigboxViewAdminLicense;

use function array_map;
use function filesize;
use function gmdate;
use function implode;
use function in_array;
use function preg_replace;
use function sprintf;
use function str_ireplace;
use function str_replace;
use function strtoupper;

#[LegacyName('ConfigboxControllerAdminlicense')]
class LicenseController extends KenedoController {

	/** The short name: in addresses, permissions, template folders. It does not change with the name of the class. */
	public const SLUG = 'adminlicense';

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
		
		if (Cbx::get(AccessCheck::class)->may('settings:manage') == false) {

			ConfigboxApiResponse::forbidden('NOT_PERMITTED', KText::_('LICENSE_KEY_NOT_PERMITTED', 'You are not permitted to set the licence key. That needs “Settings” with “Manage”.'))->send();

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
		
		$query = 'SELECT `id` FROM `#__cbx_config` LIMIT 1';
		$db->setQuery($query);
		$row = $db->loadResult();
		
		if (!$row) {
			$query = "INSERT INTO `#__cbx_config` (`id`) VALUES (1);";
			$db->setQuery($query);
			$db->query();
		}
		
		$query = 'UPDATE `#__cbx_config` SET `product_key` = "'.$db->getEscaped($key).'" WHERE `id` = 1 LIMIT 1';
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

		if (!ConfigboxLicenseExport::mayDownload($addon)) {
			$labels = array_map(Cbx::get(Permissions::class)->getLabel(...), ConfigboxLicenseExport::getPermissions($addon));
			ConfigboxApiResponse::forbidden('NOT_PERMITTED', sprintf(KText::_('PERMISSION_REFUSED', 'This needs the permission %s. Ask an administrator of this site if you need it.'), implode(' + ', $labels)))->send();
			return;
		}

		$file = ConfigboxLicenseExport::buildZip($addon);

		if ($file === '') {
			ConfigboxApiResponse::serverError('EXPORT_FAILED', KText::_('LICENCE_EXPORT_FAILED', 'The download could not be prepared. Please try again.'))->send();
			return;
		}

		// The ZIP was made for this download: it is removed once it was sent
		return $this->getResponses()->file($file, 'cbx-'.$addon.'-data-'.gmdate('Y-m-d').'.zip', 'application/zip')
			->setHeader('Content-Length', (string) filesize($file))
			->setHeader('Cache-Control', 'no-cache, must-revalidate')
			->setTemporary(true);
	}

}
