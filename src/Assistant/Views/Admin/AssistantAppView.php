<?php

namespace Rovexo\CbxCore\Assistant\Views\Admin;

use Rovexo\CbxCore\Cbx;
use Rovexo\CbxCore\Access\AccessCheck;
use ConfigboxAssistantApp;
use ConfigboxBackOfficeAccounts;
use ConfigboxBackOfficePermissions;
use ConfigboxCommerce2ManagerScope;
use ConfigboxStoreHelper;
use KenedoPlatform;
use KRequest;
use Rovexo\CbxCore\Assistant\Views\Admin\AssistantAppView as ConfigboxViewAdminassistantapp;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Mvc\View as KenedoView;
use Rovexo\CbxCore\Framework\Texts\Text as KText;
use Rovexo\CbxCore\Framework\Time\Times as KenedoTimeHelper;

use function array_filter;
use function array_values;
use function implode;
use function parse_url;
use function trim;

/**
 * Asks an administrator whether their Claude app may work in this back office (ConfigboxAssistantApp). The app opened
 * the browser here; the platform's own sign-in was before it.
 *
 * Template parts: default (the page), consent (the question), refused (why there is none); and, used elsewhere, list
 * (everybody's connected apps, in the settings) and controls (an app's state and buttons, there and in the panel).
 */
#[LegacyName('ConfigboxViewAdminassistantapp')]
class AssistantAppView extends KenedoView {

	/** The short name: in addresses, permissions, template folders. It does not change with the name of the class. */
	public const SLUG = 'adminassistantapp';

	public $component = 'com_configbox';
	public $controllerName = 'adminassistantapp';

	/** @var string The secret naming the sign-in request */
	public $request = '';

	/** @var string What the app calls itself. Its own claim: anybody can register under any name */
	public $appName = '';

	/** @var string Where the code goes: '' for this computer, else the website's host */
	public $returnHost = '';

	/** @var string */
	public $userName = '';

	/** @var string */
	public $storeName = '';

	/** @var bool Whether the account may change the store's settings */
	public $mayEditSettings = false;

	/** @var string Why the app cannot be connected, '' when it can */
	public $refusal = '';

	/** @var object[] Part list: ConfigboxAssistantApp::getAllConnections() with state and info */
	public $connections = array();

	/** @var string Part controls: state or buttons */
	public $controls = 'state';

	/** @var string */
	public $buttonClass = 'btn btn-outline-secondary btn-sm';

	/** @var string */
	public $dangerClass = 'btn btn-outline-danger btn-sm';

	function getStyleSheetUrls() {
		$urls = parent::getStyleSheetUrls();
		$urls[] = KenedoPlatform::p()->getUrlAssets().'/css/assistantapp.css';
		return $urls;
	}

	/**
	 * Connected apps for the part list.
	 *
	 * @param int $userId Only this administrator's; 0 for everybody's
	 * @return $this
	 */
	function prepareList($userId = 0) {

		$this->connections = array_values(array_filter(ConfigboxAssistantApp::getAllConnections(), function ($connection) use ($userId) {
			return $userId === 0 || (int) $connection->user_id === (int) $userId;
		}));

		foreach ($this->connections as $connection) {

			$connection->state = !empty($connection->paused_at) ? 'paused' : ($connection->is_working ? 'working' : 'connected');

			$info = array($connection->user_name, KText::sprintf(KText::_('ASSISTANT_APP_SINCE', 'connected %s'), KenedoTimeHelper::getFormattedOnly($connection->created_at, 'date')));

			if (!empty($connection->last_used_at)) {
				$info[] = KText::sprintf(KText::_('ASSISTANT_APP_LAST_USED', 'last used %s'), KenedoTimeHelper::getFormattedOnly($connection->last_used_at, 'date'));
			}

			if (Cbx::get(AccessCheck::class)->mayAccount((int) $connection->user_id, 'settings:view') == false) {
				$info[] = KText::_('ASSISTANT_APP_NO_SETTINGS', 'may not open the settings');
			}

			$connection->info = implode(' · ', array_filter($info));
		}

		return $this;
	}

	function getDefaultModel() {
		return NULL;
	}

	function getPageTitle() {
		return KText::_('ASSISTANT_APP_CONNECT_TITLE', 'Connect your Claude app');
	}

	function prepareTemplateVars() {

		$this->request = KRequest::getString('request', '');
		$userId = ConfigboxBackOfficeAccounts::getCurrentUserId();
		$request = ConfigboxAssistantApp::getRequest($this->request);

		if ($request === null || ConfigboxAssistantApp::mayReturnTo($request['redirect_uri']) == false) {
			$this->refusal = KText::_('ASSISTANT_APP_REQUEST_GONE', 'This sign-in has expired. Start it again in your app.');
			return;
		}

		if (ConfigboxAssistantApp::mayConnect($userId) == false || ConfigboxCommerce2ManagerScope::isRestricted()) {
			$this->refusal = KText::_('ASSISTANT_APP_NOT_ALLOWED', 'Your account cannot connect an app to this back office.');
			return;
		}

		$this->appName = (string) $request['client_name'];
		$this->returnHost = ConfigboxAssistantApp::isOnThisComputer($request['redirect_uri']) ? '' : (string) parse_url($request['redirect_uri'], PHP_URL_HOST);
		// The back-office account: where accounts are separate (Magento's admin users) the platform's user is a customer
		$account = ConfigboxBackOfficeAccounts::getAccount($userId);
		$this->userName = trim((string) ($account->name ?? ''));
		$this->mayEditSettings = ConfigboxBackOfficePermissions::can(ConfigboxBackOfficePermissions::SETTINGS);

		$store = ConfigboxStoreHelper::getStoreRecord();
		$this->storeName = $store ? trim((string) $store->shopname) : '';
	}

}
