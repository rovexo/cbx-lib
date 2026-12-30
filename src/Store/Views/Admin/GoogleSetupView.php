<?php

namespace Rovexo\CbxCore\Store\Views\Admin;

use ConfigboxGoogleSetup;
use ConfigboxHelpHelper;
use ConfigboxTracking;
use ConfigboxTrackingIdentifiers;
use KenedoPlatform;
use KRequest;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Http\Link as KLink;
use Rovexo\CbxCore\Framework\Mvc\View as KenedoView;
use Rovexo\CbxCore\Framework\Texts\Text as KText;
use Rovexo\CbxCore\Framework\Time\Times as KenedoTimeHelper;
use Rovexo\CbxCore\Store\Views\Admin\GoogleSetupView as ConfigboxViewAdmingooglesetup;

use function sprintf;

/**
 * Conversion tracking > Google set-up: the store registers its fields, events and tags at Google, or says how to do it
 * by hand.
 * Parts: default, which shows one of three: finished (all is set up), ended (Google ended the connection), or the steps
 * connect, targets, entries, publish beside manual. connectform is the client's form, entrylist what has to be there.
 * JS: configbox/googleSetup.
 */
#[LegacyName('ConfigboxViewAdmingooglesetup')]
class GoogleSetupView extends KenedoView {

	/** The short name: in addresses, permissions, template folders. It does not change with the name of the class. */
	public const SLUG = 'admingooglesetup';

	public $component = 'com_configbox';
	public $controllerName = 'admingooglesetup';

	/** @var object ConfigboxGoogleSetup::getConnection(), secrets removed */
	public $connection;

	public $isConnected = false;
	public $hasTargets = false;
	/** @var bool Everything is there and live, and the reader did not ask to change it - part 'finished' */
	public $isFinished = false;

	/** @var bool Google ended a connection there was - part 'ended' */
	public $hasEnded = false;

	/** @var string What a visitor's page last said about Tag Manager, and whether that is a problem - part 'website' */
	public $websiteText = '';
	public $websiteIsProblem = false;

	/** @var bool Whether events are tracked at all */
	public $isTracking = false;

	/** @var string[] ConfigboxGoogleSetup::getCloudUrls() - part 'connect' */
	public $cloudUrls = array();

	/** @var string A product of the store to try it with, '' without one - part 'finished' */
	public $urlProduct = '';
	public $urlRealtime = '';
	public $urlChange = '';

	/** @var bool The reader chooses property and container again */
	public $isChanging = false;

	public $connectedSince = '';
	public $redirectUri = '';

	/** @var array[] system (ga4|gtm) => lines: title, parameter, kind, keys (of ConfigboxGoogleSetup::getDefinitions()) */
	public $lines = array('ga4' => array(), 'gtm' => array());

	/** @var array[] The definitions, for the manual part */
	public $definitions = array();

	/** @var string What came of the sign-in: text and Bootstrap colour */
	public $resultText = '';
	public $resultColor = '';

	public $urlSettings = '';
	public $urlContainer = '';
	public $urlGuide = '';
	public $urlTagManager = '';

	function getDefaultModel() {
		return null;
	}

	function getPageTitle() {
		return KText::_('TRACKING_SETTINGS_GROUP', 'Conversion tracking');
	}

	function getJsInitCallsOnce() {
		$calls = parent::getJsInitCallsOnce();
		$calls[] = 'configbox/googleSetup::initOnce';
		return $calls;
	}

	function getJsInitCallsEach() {
		$calls = parent::getJsInitCallsEach();
		$calls[] = 'configbox/googleSetup::initEach';
		return $calls;
	}

	function prepareTemplateVars() {

		$connection = clone ConfigboxGoogleSetup::getConnection();
		$this->hasSecret = ((string) $connection->client_secret !== '');
		foreach (array('client_secret', 'refresh_token', 'access_token', 'oauth_state', 'oauth_verifier') as $secret) {
			unset($connection->{$secret});
		}
		$this->connection = $connection;
		$this->isConnected = ConfigboxGoogleSetup::isConnected();
		$this->hasTargets = ConfigboxGoogleSetup::hasTargets();
		$this->isChanging = (KRequest::getInt('change', 0) === 1);
		$this->isFinished = (ConfigboxGoogleSetup::isFinished() && !$this->isChanging);
		$this->hasEnded = ConfigboxGoogleSetup::hasConnectionEnded();
		$this->isTracking = ConfigboxTracking::isEnabled();
		$this->prepareWebsite();
		$this->cloudUrls = ConfigboxGoogleSetup::getCloudUrls();
		$this->connectedSince = $connection->connected_at ? KenedoTimeHelper::getFormatted($connection->connected_at, 'date') : '';
		$this->redirectUri = ConfigboxGoogleSetup::getRedirectUri();

		$this->definitions = ConfigboxGoogleSetup::getDefinitions();
		foreach ($this->definitions as $key => $definition) {
			$group = isset($definition['group']) ? $definition['group'] : $key;
			if (!isset($this->lines[$definition['system']][$group])) {
				$this->lines[$definition['system']][$group] = array('title' => $definition['title'], 'parameter' => $definition['parameter'], 'kind' => $this->getKindLabel($definition), 'keys' => array());
			}
			else {
				$this->lines[$definition['system']][$group]['title'] = KText::_('GOOGLE_SETUP_LINE_VARIABLES', 'Variables');
				$this->lines[$definition['system']][$group]['kind'] = $this->getKindLabel($definition);
				$this->lines[$definition['system']][$group]['parameter'] .= ', '.$definition['parameter'];
			}
			$this->lines[$definition['system']][$group]['keys'][] = $key;
		}

		$results = array(
			'connected'  => array(KText::_('GOOGLE_SETUP_RESULT_CONNECTED', 'Your Google account is connected.'), 'success'),
			'refused'    => array(KText::_('GOOGLE_SETUP_RESULT_REFUSED', 'You did not give access. Nothing has changed.'), 'warning'),
			'incomplete' => array(KText::_('GOOGLE_SETUP_RESULT_INCOMPLETE', 'Please connect again and tick every box on Google\'s page: the store needs all of them.'), 'warning'),
			'failed'     => array(KText::_('GOOGLE_SETUP_RESULT_FAILED', 'Google did not accept the sign-in. Please check client ID, client secret and redirect address.'), 'danger'),
		);
		$results['published'] = array(KText::_('GOOGLE_SETUP_PUBLISHED', 'Published. The tags work on your website now.'), 'success');
		$this->result = KRequest::getKeyword('google_result', '');
		$result = $this->result;
		if (isset($results[$result])) {
			list($this->resultText, $this->resultColor) = $results[$result];
		}

		$this->urlSettings = KLink::getRoute('index.php?option=com_configbox&controller=adminconfig&open=tracking_start', false);
		$this->urlContainer = KLink::getRoute('index.php?option=com_configbox&controller=admingooglesetup&task=downloadContainer&output_mode=view_only', false);
		$this->urlGuide = ConfigboxHelpHelper::getHelpUrl('settings/follow-your-conversions.md', false);
		$this->urlTagManager = ConfigboxGoogleSetup::getTagManagerUrl();
		$this->urlRealtime = ConfigboxGoogleSetup::getRealtimeUrl();
		$this->urlChange = KLink::getRoute('index.php?option=com_configbox&controller=admingooglesetup&change=1', false);
		$this->urlProduct = $this->isFinished ? $this->getProductUrl() : '';
	}

	/** Whether the website has the container, whoever loads it */
	protected function prepareWebsite() {
		$seen = ConfigboxTracking::getTagManagerSighting();
		$this->websiteIsProblem = (!$seen || $seen->state !== 'here');
		if (!$seen) {
			$this->websiteText = KText::_('GOOGLE_SETUP_WEBSITE_NONE', 'Not seen yet. Open a product in your store, wait a few seconds, then reload this page.');
		}
		elseif ($seen->state === 'twice') {
			$this->websiteText = KText::_('GOOGLE_SETUP_WEBSITE_TWICE', 'Loaded twice, so every action counts twice. Either your website or the store may load it: see the settings.');
		}
		elseif ($seen->state === 'other') {
			$this->websiteText = sprintf(KText::_('GOOGLE_SETUP_WEBSITE_OTHER', 'Your website loads another container, %s. Choose that one, or let the store load yours in the settings.'), $seen->container);
		}
		else {
			$this->websiteText = sprintf(KText::_('GOOGLE_SETUP_WEBSITE_FOUND', 'Found, last checked %s'), KenedoTimeHelper::getFormatted($seen->at));
		}
	}

	/** @var string What the last action left in the address */
	public $result = '';

	/** @return string */
	protected function getProductUrl() {
		$db = KenedoPlatform::getDb();
		$db->setQuery("SELECT `id` FROM `#__cbx_products` WHERE `published` = '1' ORDER BY `id` LIMIT 1");
		$id = (int) $db->loadResult();
		if (!$id) {
			return '';
		}
		return ConfigboxTrackingIdentifiers::getProductPageUrl($id);
	}

	/** @var bool Whether a client secret is stored: the field then says so and may stay empty */
	public $hasSecret = false;

	protected function getKindLabel(array $definition) {
		$labels = array(
			'dimension' => (isset($definition['scope']) && $definition['scope'] === 'USER') ? KText::_('GOOGLE_SETUP_KIND_USER_DIMENSION', 'Dimension, per user') : KText::_('GOOGLE_SETUP_KIND_EVENT_DIMENSION', 'Dimension, per event'),
			'key_event' => KText::_('GOOGLE_SETUP_KIND_KEY_EVENT', 'Key event'),
			'variable'  => KText::_('GOOGLE_SETUP_KIND_VARIABLE', 'Variable'),
			'built_in'  => KText::_('GOOGLE_SETUP_KIND_VARIABLE', 'Variable'),
			'trigger'   => KText::_('GOOGLE_SETUP_KIND_TRIGGER', 'Trigger'),
			'tag'       => KText::_('GOOGLE_SETUP_KIND_TAG', 'Tag'),
		);
		return isset($labels[$definition['kind']]) ? $labels[$definition['kind']] : $definition['kind'];
	}

	/** @return string[] The texts configbox/googleSetup shows */
	public function getScriptTexts() {
		return array(
			'missingCount' => KText::_('GOOGLE_SETUP_MISSING_N', 'Missing: %s'),
			'exists' => KText::_('GOOGLE_SETUP_STATE_EXISTS', 'Exists'),
			'missing' => KText::_('GOOGLE_SETUP_STATE_MISSING', 'Missing'),
			'create' => KText::_('GOOGLE_SETUP_CREATE_N', 'Create the missing entries (%s)'),
			'progress' => KText::_('GOOGLE_SETUP_PROGRESS', '%1$s of %2$s created. Please keep this page open. If you leave it, start again here: it goes on where it stopped.'),
			'waiting' => KText::_('GOOGLE_SETUP_WAITING', 'Google allows only a few requests at a time. It goes on in a moment.'),
			'refused' => KText::_('GOOGLE_SETUP_REFUSED_ENTRY', 'Google refused "%s".'),
			'confirmDisconnect' => KText::_('GOOGLE_SETUP_CONFIRM_DISCONNECT', 'Disconnect your Google account? What was created there stays.'),
			'confirmPublish' => KText::_('GOOGLE_SETUP_CONFIRM_PUBLISH', 'Publish the workspace now? The tags work on your website right away.'),
			'nothingToPublish' => KText::_('GOOGLE_SETUP_NOTHING_TO_PUBLISH', 'There is nothing to publish.'),
		);
	}

}
