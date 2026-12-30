<?php

namespace Rovexo\CbxCore\Store\Controllers\Admin;

use CbSettings;
use ConfigboxAiGateway;
use ConfigboxApiResponse;
use ConfigboxCountryHelper;
use ConfigboxGeolocation;
use ConfigboxGeolocationDatabase;
use ConfigboxGeolocationException;
use ConfigboxSecretStore;
use ConfigboxVisualization;
use ConfigboxWordpressHelper;
use Exception;
use KRequest;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Logging\Log as KLog;
use Rovexo\CbxCore\Framework\Mvc\Controller as KenedoController;
use Rovexo\CbxCore\Framework\Mvc\Model as KenedoModel;
use Rovexo\CbxCore\Framework\Mvc\View as KenedoView;
use Rovexo\CbxCore\Framework\Texts\Text as KText;
use Rovexo\CbxCore\Store\Controllers\Admin\ConfigController as ConfigboxControllerAdminconfig;
use Rovexo\CbxCore\Store\Models\ConfigModel as ConfigboxModelConfig;
use Rovexo\CbxCore\Store\Views\Admin\ConfigView as ConfigboxViewAdminconfig;
use Throwable;

use function array_filter;
use function array_map;
use function implode;
use function is_array;
use function json_decode;
use function set_time_limit;
use function trim;

#[LegacyName('ConfigboxControllerAdminconfig')]
class ConfigController extends KenedoController {

	/** The short name: in addresses, permissions, template folders. It does not change with the name of the class. */
	public const SLUG = 'adminconfig';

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
			// Asks a geolocation service, with the store's key.
			'tryGeolocation' => KenedoController::GUARD_FORM,
			// Asks an image endpoint, with the store's key; the other has every generated image made again.
			'tryVisualization' => KenedoController::GUARD_FORM,
			'discardVisualizations' => KenedoController::GUARD_FORM,
			'uploadGeolocationDatabase' => KenedoController::GUARD_FORM,
			'downloadGeolocationDatabase' => KenedoController::GUARD_FORM,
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

	/**
	 * "Try it" at Generated product images, with a product that uses these settings (configbox/adminVisualization).
	 * Stores nothing.
	 *
	 * Request: renderer, settings (JSON: the renderer's settings as they are typed)
	 * Answer: ConfigboxVisualization::tryOutForForm()
	 */
	function tryVisualization() {

		$this->isAuthorized() or $this->abortUnauthorized();

		$renderer = (string) KRequest::getKeyword('renderer', '');
		$isStored = ($renderer === ConfigboxVisualization::getStoreRendererKey());

		ConfigboxVisualization::tryOutForForm(ConfigboxVisualization::getSampleProductId(), $renderer, (string) KRequest::getVar('settings', '', 'METHOD', 'raw'), $isStored ? (string) CbSettings::getInstance()->get('visualization_settings', '') : '')->send();
	}

	/**
	 * "Discard all kept images" at Generated product images: each is made again when somebody needs it.
	 */
	function discardVisualizations() {

		$this->isAuthorized() or $this->abortUnauthorized();

		ConfigboxVisualization::discardKept();
		ConfigboxApiResponse::ok(array('discarded' => true))->send();
	}

	/**
	 * "Try it" at IP Geolocation: one lookup with the settings as they are typed. Stores nothing.
	 *
	 * Request: service, ip, settings (JSON: the service's settings), maxmind_user_id, maxmind_license_key ('' for the
	 * stored one).
	 * Answer: {found: bool, message: string, place: {country, state, city, zipcode}}
	 *
	 * @see ConfigboxGeolocation::tryOut()
	 */
	function tryGeolocation() {

		$this->isAuthorized() or $this->abortUnauthorized();

		$typed = json_decode((string) KRequest::getVar('settings', '', 'METHOD', 'raw'), true);

		try {
			$location = ConfigboxGeolocation::tryOut(
				(string) KRequest::getKeyword('service', ''),
				trim(KRequest::getString('ip', '')),
				is_array($typed) ? array_map('strval', array_filter($typed, 'is_scalar')) : array(),
				trim(KRequest::getString('maxmind_user_id', '')),
				trim((string) KRequest::getVar('maxmind_license_key', '', 'METHOD', 'raw'))
			);
		}
		catch (ConfigboxGeolocationException $e) {
			ConfigboxApiResponse::badRequest('GEOLOCATION_FAILED', $e->getMessage())->send();
			return;
		}
		catch (Throwable $e) {
			$identifier = KLog::logException($e);
			ConfigboxApiResponse::serverError('GEOLOCATION_FAILED', 'See the ConfigBox error log, identifier '.$identifier.'.')->send();
			return;
		}

		$parts = array();

		if ($location) {
			$countryId = ConfigboxCountryHelper::getCountryIdByCountry2Code($location->countryCode);
			$country = $countryId ? ConfigboxCountryHelper::getCountry($countryId) : null;
			$stateId = ($countryId && $location->stateFips) ? ConfigboxCountryHelper::getStateIdByFipsNumber($countryId, $location->stateFips) : null;
			$parts = array_filter(array(
				'zipcode' => (string) $location->zipcode,
				'city'    => (string) $location->city,
				'state'   => $stateId ? (string) ConfigboxCountryHelper::getStateName($stateId) : '',
				'country' => $country ? (string) $country->country_name : (string) $location->countryCode,
			), 'strlen');
		}

		ConfigboxApiResponse::ok(array(
			'found' => (bool) $location,
			'message' => $location ? implode(', ', $parts) : KText::_('GEOLOCATION_NOT_KNOWN', 'The service works, but does not know where this address is.'),
			'place' => (object) $parts,
		))->send();
	}

	/**
	 * One piece of an uploaded geolocation database (configbox/adminGeolocation sends the file in pieces).
	 *
	 * Request: upload_id, offset, total, piece (a file).
	 * Answer: {done: bool, html: string} - html: the field's state once the database is in place
	 *
	 * @see ConfigboxGeolocationDatabase::addPiece()
	 */
	function uploadGeolocationDatabase() {

		$this->isAuthorized() or $this->abortUnauthorized();

		// Checking the last piece reads the whole file
		@set_time_limit(300);

		$this->sendDatabaseResult(function() {
			return ConfigboxGeolocationDatabase::addPiece(
				(string) KRequest::getKeyword('upload_id', ''),
				(int) KRequest::getInt('offset', 0),
				(int) KRequest::getInt('total', 0),
				(array) KRequest::getFile('piece')
			);
		});
	}

	/**
	 * Fetches the geolocation database from MaxMind, with the account data as they are typed.
	 *
	 * Request: edition, maxmind_user_id, maxmind_license_key ('' for the stored one).
	 * Answer: {done: bool, html: string}
	 *
	 * @see ConfigboxGeolocationDatabase::download()
	 */
	function downloadGeolocationDatabase() {

		$this->isAuthorized() or $this->abortUnauthorized();

		$key = trim((string) KRequest::getVar('maxmind_license_key', '', 'METHOD', 'raw'));

		if ($key === '') {
			$key = (string) ConfigboxSecretStore::decrypt((string) CbSettings::getInstance()->get('maxmind_license_key', ''));
		}

		$this->sendDatabaseResult(function() use ($key) {
			ConfigboxGeolocationDatabase::download(KRequest::getString('edition', ''), KRequest::getString('maxmind_user_id', ''), $key);
			return true;
		});
	}

	/**
	 * @param callable $work Returns whether a new database is in place; throws with a sentence for the admin
	 */
	protected function sendDatabaseResult(callable $work) {

		try {
			$done = (bool) $work();
		}
		catch (Throwable $e) {
			KLog::log('Geolocation database: '.$e->getMessage(), 'warning');
			ConfigboxApiResponse::badRequest('GEOLOCATION_DATABASE_FAILED', $e->getMessage())->send();
			return;
		}

		$html = '';

		if ($done) {
			$properties = $this->getDefaultModel()->getProperties();
			$html = isset($properties['maxmind_database']) ? $properties['maxmind_database']->renderState() : '';
		}

		ConfigboxApiResponse::ok(array('done' => $done, 'html' => $html))->send();
	}

}
