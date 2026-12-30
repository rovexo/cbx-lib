<?php

namespace Rovexo\CbxCore\Store\Controllers\Admin;

use ConfigboxApiResponse;
use ConfigboxGoogleSetup;
use ConfigboxGoogleSetupException;
use KenedoPlatform;
use KRequest;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Errors\ValidationException as KenedoValidationException;
use Rovexo\CbxCore\Framework\Mvc\Controller as KenedoController;
use Rovexo\CbxCore\Framework\Mvc\View as KenedoView;
use Rovexo\CbxCore\Framework\Texts\Text as KText;
use Rovexo\CbxCore\Store\Controllers\Admin\GoogleSetupController as ConfigboxControllerAdmingooglesetup;
use Rovexo\CbxCore\Store\Views\Admin\GoogleSetupView as ConfigboxViewAdmingooglesetup;

use function array_fill_keys;
use function json_encode;
use function rtrim;
use function strpos;

/**
 * Conversion tracking > Google set-up.
 *
 * @see ConfigboxGoogleSetup
 */
#[LegacyName('ConfigboxControllerAdmingooglesetup')]
class GoogleSetupController extends KenedoController {

	/** The short name: in addresses, permissions, template folders. It does not change with the name of the class. */
	public const SLUG = 'admingooglesetup';

	/** All of these talk to Google with the store's access; none is for other websites' pages. */
	protected function getTaskGuards() {
		return array_fill_keys(array('startSignIn', 'disconnect', 'getTargets', 'chooseTargets', 'check', 'create', 'publishWorkspace'), KenedoController::GUARD_FORM);
	}

	protected function getDefaultModel() { return null; }
	protected function getDefaultViewList() { return null; }
	protected function getDefaultViewForm() { return null; }

	/** @return ConfigboxViewAdmingooglesetup */
	protected function getDefaultView() {
		return KenedoView::getView('ConfigboxViewAdmingooglesetup');
	}

	/**
	 * Runs one step and answers with its data. Google's refusals come out in words.
	 *
	 * @param callable $step returns the data
	 */
	protected function answer($step) {
		$this->isAuthorized() or $this->abortUnauthorized();
		try {
			ConfigboxApiResponse::ok((array) $step())->send();
		}
		catch (KenedoValidationException $e) {
			ConfigboxApiResponse::problem(422, 'VALIDATION_FAILED', $e->getMessage())->send();
		}
		catch (ConfigboxGoogleSetupException $e) {
			// 401 and 403 would read as "signed out of the store"
			if (ConfigboxGoogleSetup::hasConnectionEnded()) {
				ConfigboxApiResponse::problem(422, 'GOOGLE_CONNECTION_ENDED', $e->getMessage())->send();
				return;
			}
			ConfigboxApiResponse::problem(($e->getCode() === 429) ? 429 : 422, ($e->getCode() === 429) ? 'GOOGLE_BUSY' : 'GOOGLE_REFUSED', $e->getMessage())->send();
		}
	}

	function startSignIn() {
		$this->answer(function() {
			$returnUrl = KRequest::getString('return_url', '');
			// Only a page of this store
			if (strpos($returnUrl, rtrim(KenedoPlatform::p()->getUrlBase(), '/').'/') !== 0) {
				throw new KenedoValidationException(KText::_('GOOGLE_SETUP_WRONG_ADDRESS', 'Please open the back office at the address of your store and try again.'));
			}
			return array('url' => ConfigboxGoogleSetup::startSignIn(KRequest::getString('client_id', ''), KRequest::getString('client_secret', ''), $returnUrl));
		});
	}

	function disconnect() {
		$this->answer(function() { ConfigboxGoogleSetup::disconnect(); return array(); });
	}

	function getTargets() {
		$this->answer(function() { return array('properties' => ConfigboxGoogleSetup::getProperties(), 'containers' => ConfigboxGoogleSetup::getContainers()); });
	}

	function chooseTargets() {
		$this->answer(function() { ConfigboxGoogleSetup::chooseTargets(KRequest::getString('property', ''), KRequest::getString('container', '')); return array(); });
	}

	function check() {
		$this->answer(function() { return ConfigboxGoogleSetup::check() + array('url' => ConfigboxGoogleSetup::getTagManagerUrl()); });
	}

	function create() {
		$this->answer(function() { ConfigboxGoogleSetup::create(KRequest::getString('entry', '')); return array('url' => ConfigboxGoogleSetup::getTagManagerUrl()); });
	}

	function publishWorkspace() {
		$this->answer(function() { ConfigboxGoogleSetup::publish(); return array(); });
	}

	/** The container file for Tag Manager's "Import Container". */
	function downloadContainer() {

		$this->isAuthorized() or $this->abortUnauthorized();

		$json = json_encode(ConfigboxGoogleSetup::getContainerFile(), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);

		return $this->getResponses()->download($json, 'configbox-tag-manager-container.json', 'application/json; charset=utf-8')
			->setHeader('Cache-Control', 'no-cache, must-revalidate');
	}

}
