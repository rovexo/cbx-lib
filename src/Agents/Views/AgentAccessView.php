<?php

namespace Rovexo\CbxCore\Agents\Views;

use ConfigboxAgentAccess;
use ConfigboxAgentJournalHelper;
use ConfigboxCommerce2CustomerArea;
use ConfigboxCommerce2Partner;
use ConfigboxCommerce2Party;
use ConfigboxCommerce2Settings;
use ConfigboxCurrencyHelper;
use ConfigboxCustomerApiKeys;
use ConfigboxCustomerWebhookDocs;
use ConfigboxCustomerWebhooks;
use ConfigboxStorefrontCommerceHelper;
use ConfigboxStoreHelper;
use ConfigboxUserHelper;
use KenedoPlatform;
use KSession;
use Rovexo\CbxCore\Agents\Views\AgentAccessView as ConfigboxViewAgentaccess;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Http\Link as KLink;
use Rovexo\CbxCore\Framework\Mvc\View as KenedoView;
use Rovexo\CbxCore\Framework\Texts\Text as KText;

use function count;
use function is_array;
use function rtrim;
use function strpos;

/**
 * ConfigboxViewAgentaccess — the storefront's "AI agents" page: what an assistant can do here, how
 * to connect one, where the account stands, the request form, the person's connections and limits.
 *
 * Two homes, one content template (tmpl/content.php):
 *   - the page of its own (tmpl/default.php) for customers who buy directly,
 *   - the section "AI agents" of the sales partner area, which renders `content` inside its own
 *     frame (ConfigboxViewCommerce2Partner sets $embedded).
 *
 * @see ConfigboxAgentAccess
 */
#[LegacyName('ConfigboxViewAgentaccess')]
class AgentAccessView extends KenedoView {

	/** The short name: in addresses, permissions, template folders. It does not change with the name of the class. */
	public const SLUG = 'agentaccess';

	/** The browser's title is the page's (KenedoView::display()). */
	public $setsDocumentTitle = true;

	/** Inside an area's tab the area's title stays. */
	function getDocumentTitleText() {
		return $this->embedded ? '' : (string) $this->getPageTitle();
	}

	/** The session key under which refused limits wait for their form (ConfigboxControllerAgentaccess::saveLimits()) */
	const LIMITS_REFUSAL_SESSION_KEY = 'agent_access_limits_refusal';

	public $component = 'com_configbox';
	public $controllerName = 'agentaccess';

	/** @var bool Shown inside the partner area: no page title of its own */
	public $embedded = false;

	/** @var string off | enabled | blocked | not_allowed | request | pending | rejected (ConfigboxAgentAccess::getState()) */
	public $state = 'off';

	/** @var object|null The account's newest request */
	public $request = null;

	/** @var string[] What was typed into the request form (after a refused send), or the defaults */
	public $values = array('agent_company' => '', 'agent_software' => '', 'agent_purpose' => '', 'agent_intent' => 'read');

	/** @var string[] intent => label */
	public $intents = array();

	/** @var object[] The person's connections with their limits (ConfigboxAgentAccess::getConnections()) */
	public $connections = array();

	/**
	 * @var array Limits the server refused, for the form of that connection: 'token_id', 'issues'
	 *            (field => message), 'values' (what was typed). Empty when there are none.
	 */
	public $limitsRefusal = array();

	/** @var string The address an assistant is connected to */
	public $mcpUrl = '';

	/** @var bool Whether assistants can raise quotes and place orders here (Commerce) */
	public $hasOrders = false;

	/** @var bool Whether the store looks at every agent order before it accepts it */
	public $storeHolds = false;

	/** @var string */
	public $currency = '';
	public $shopName = '';

	/** @var bool Whether the reader is somebody of a sales partner (the partner area) - the examples differ */
	public $isPartner = false;

	/** @var bool Whether this account's company may place orders at all (a quote-only sales partner may not) */
	public $mayOrder = false;


	/** @var bool Whether the store asks assistants for feedback before they add to the cart or a quote */
	public $asksFeedback = false;

	/** @var bool Whether AI agents are enabled per account on request for this account's kind (otherwise: always, or not at all) */
	public $onRequest = false;

	/** @var string direct | partner - which of the store's two settings applies to this account */
	public $kind = 'personal';

	/** @var string Why the customer may or may not use an agent, in one sentence (ConfigboxAgentAccess::getReason()) */
	public $reason = '';

	/** @var bool Whether at least one agent is (or was) connected - the management then comes before the guide */
	public $hasConnections = false;

	public $urlRename = '';

	/** @var string Where the form of what an agent may do is sent (ConfigboxAgentPermission) */
	public $urlSavePermission = '';

	public $urlRequest = '';
	public $urlSaveLimits = '';
	public $urlTurnOff = '';
	public $urlAccount = '';

	/**
	 * @var string The area's Agent activity tab (partner area, customer area) or the account's own activity page
	 */
	public $urlActivity = '';

	/** @var string This page's own address, for the links to its sections (getSectionLinkAttributes()) */
	public $urlPage = '';

	/** @var object[] The API keys this person manages (ConfigboxCustomerApiKeys::getKeysFor()) */
	public $apiKeys = array();
	/** @var array The presets the key form offers */
	public $apiKeyPresets = array();
	/** @var string[] scope => description, for the preset 'custom' */
	public $apiKeyCustomScopes = array();
	/** @var string[] cb user id => name: who a key can be issued for */
	public $apiKeyHolders = array();
	/** @var array|null The key just issued, shown once: id, token, name, expires */
	public $apiKeyIssued = null;
	/** @var array The refused key form: message, issues, values */
	public $apiKeyRefusal = array();
	public $apiBaseUrl = '';
	public $urlIssueKey = '';
	public $urlRevokeKey = '';

	/** @var bool Whether the Webhooks panel shows (ConfigboxCustomerWebhooks) */
	public $showWebhooks = false;
	/** @var bool Whether this person may add webhooks now (and their webhooks get deliveries) */
	public $mayWebhooks = false;
	/** @var object[] The person's webhooks (ConfigboxCustomerWebhooks::getFor()), each with ->log */
	public $webhooks = array();
	/** @var array The events the form offers: key => group, label, text */
	public $webhookEvents = array();
	/** @var int How many webhooks a person may have */
	public $webhookMax = 0;
	/** @var array|null The webhook just made, its secret shown once: id, secret */
	public $webhookCreated = null;
	/** @var array The refused webhook form: message, issues, values */
	public $webhookRefusal = array();
	/** @var array|null The outcome of the last test event: id, ok, message, excerpt */
	public $webhookTest = null;
	public $urlCreateWebhook = '';
	public $urlPauseWebhook = '';
	public $urlResumeWebhook = '';
	public $urlDeleteWebhook = '';
	public $urlTestWebhook = '';
	/** @var string The developer reference of customer webhooks (ConfigboxCustomerWebhookDocs), '' while the store has them off */
	public $webhookDocsUrl = '';

	function getDefaultModel() {
		return NULL;
	}

	function getPageTitle() {
		return KText::_('AGENT_PAGE_TITLE', 'AI agents');
	}

	function getStyleSheetUrls() {
		$urls = parent::getStyleSheetUrls();
		$urls[] = KenedoPlatform::p()->getUrlAssets().'/css/storefront.css';
		$urls[] = KenedoPlatform::p()->getUrlAssets().'/css/commerce2-partner.css';
		return $urls;
	}

	function getJsInitCallsOnce() {
		$calls = parent::getJsInitCallsOnce();
		// The request, the limits and "Turn off" save without a page load (ConfigboxXhrFormHelper).
		$calls[] = 'configbox/xhrforms::initXhrForms';
		return $calls;
	}

	function getJsInitCallsEach() {
		$calls = parent::getJsInitCallsEach();
		// The request form marks every missing field at once (helpers/formissues.php).
		$calls[] = 'configbox/formissues::initEach';
		$calls[] = 'configbox/storefrontarea::initSectionLinksEach';
		return $calls;
	}

	function getViewCssClasses() {
		$classes = parent::getViewCssClasses();
		// The partner area's look, so the page of its own and the section are one design.
		$classes[] = 'commerce2-partner-view';
		$classes[] = 'agent-access-view';
		return $classes;
	}

	function prepareTemplateVars() {

		$cbUserId = (int) ConfigboxUserHelper::getUserId();

		// Refused limits come back once, to the form they were typed into.
		$refusal = KSession::get(self::LIMITS_REFUSAL_SESSION_KEY, array());
		$this->limitsRefusal = (is_array($refusal) && isset($refusal['token_id'])) ? $refusal : array();
		KSession::delete(self::LIMITS_REFUSAL_SESSION_KEY);

		$this->state = ConfigboxAgentAccess::getState($cbUserId);
		$this->request = ConfigboxAgentAccess::getLatestRequest($cbUserId);
		$this->intents = ConfigboxAgentAccess::getIntents();
		$this->mcpUrl = ConfigboxAgentAccess::getMcpUrl();
		$this->hasOrders = ConfigboxStorefrontCommerceHelper::isAvailable();
		$this->storeHolds = ($this->hasOrders && ConfigboxAgentAccess::holdsAgentOrders());
		$this->currency = (string) ConfigboxCurrencyHelper::getBaseCurrency()->code;

		$shopData = ConfigboxStoreHelper::getStoreRecord();
		$this->shopName = ($shopData && !empty($shopData->shopname)) ? (string) $shopData->shopname : '';

		$this->isPartner = (ConfigboxCommerce2Settings::isEnabled() && ConfigboxCommerce2Partner::isCurrentUserInArea());
		$this->asksFeedback = ConfigboxAgentJournalHelper::isFeedbackRequired();
		$this->mayOrder = ($this->hasOrders && ConfigboxCommerce2Settings::isEnabled()
			&& ConfigboxCommerce2Partner::mayPlaceOrders((int) ConfigboxCommerce2Party::getCurrentPartyId()));
		$this->kind = ConfigboxAgentAccess::getKind($cbUserId);
		$resolved = ConfigboxAgentAccess::resolve($cbUserId);
		$this->onRequest = ($resolved['mode'] === ConfigboxAgentAccess::MODE_ON_REQUEST);
		$this->reason = ConfigboxAgentAccess::getReason($cbUserId);

		// The connections stay listed whatever the state: somebody whose permission was taken away
		// still sees what is connected, and can turn it off.
		$this->connections = ($this->state === 'off') ? array() : ConfigboxAgentAccess::getConnections($cbUserId);
		$this->hasConnections = (count($this->connections) > 0);

		// The request form: what was typed last time it was refused, else what the account knows.
		$user = ConfigboxUserHelper::getUser();
		$this->values['agent_company'] = ($user && !empty($user->billing_company_name)) ? (string) $user->billing_company_name : '';

		$typed = KSession::get('agent_access_request', array());

		if (is_array($typed)) {
			foreach (array('company_name' => 'agent_company', 'software' => 'agent_software', 'purpose' => 'agent_purpose', 'intent' => 'agent_intent') as $from => $to) {
				if (isset($typed[$from]) && (string) $typed[$from] !== '') {
					$this->values[$to] = (string) $typed[$from];
				}
			}
			KSession::delete('agent_access_request');
		}

		$this->urlRequest = KLink::getRoute('index.php?option=com_configbox&controller=agentaccess&task=request', false);
		$this->urlSaveLimits = KLink::getRoute('index.php?option=com_configbox&controller=agentaccess&task=saveLimits', false);
		$this->urlTurnOff = KLink::getRoute('index.php?option=com_configbox&controller=agentaccess&task=turnOff', false);
		$this->urlRename = KLink::getRoute('index.php?option=com_configbox&controller=agentaccess&task=rename', false);
		$this->urlSavePermission = KLink::getRoute('index.php?option=com_configbox&controller=agentaccess&task=savePermission', false);
		$this->urlAccount = KLink::getRoute('index.php?option=com_configbox&view=user', false);

		// API keys: for an account that may use the API at all (the same permission the assistants follow).
		if ($this->state === 'enabled') {
			$forPartner = ConfigboxCustomerApiKeys::isPartnerPerson($cbUserId);
			$this->apiKeys = ConfigboxCustomerApiKeys::getKeysFor($cbUserId);
			$this->apiKeyPresets = ConfigboxCustomerApiKeys::getPresets($forPartner);
			$this->apiKeyCustomScopes = ConfigboxCustomerApiKeys::getCustomScopes($forPartner);
			$this->apiKeyHolders = ConfigboxCustomerApiKeys::getHolderChoices($cbUserId);
			if (!$this->hasOrders) {
				unset($this->apiKeyPresets[ConfigboxCustomerApiKeys::LEVEL_ORDERS]);
			}
		}
		// The key just issued is in the session for exactly one page view: it is never shown again.
		$issued = KSession::get(ConfigboxCustomerApiKeys::SESSION_ISSUED, null);
		$this->apiKeyIssued = is_array($issued) ? $issued : null;
		KSession::delete(ConfigboxCustomerApiKeys::SESSION_ISSUED);
		$refusedKey = KSession::get(ConfigboxCustomerApiKeys::SESSION_REFUSAL, array());
		$this->apiKeyRefusal = is_array($refusedKey) ? $refusedKey : array();
		KSession::delete(ConfigboxCustomerApiKeys::SESSION_REFUSAL);
		$this->apiBaseUrl = rtrim(KenedoPlatform::p()->getUrlBase(), '/').'/cbx-api/v1';
		$this->urlIssueKey = KLink::getRoute('index.php?option=com_configbox&controller=agentaccess&task=issueKey', false);
		$this->urlRevokeKey = KLink::getRoute('index.php?option=com_configbox&controller=agentaccess&task=revokeKey', false);

		// Webhooks: for an account that may use the API (the same gate as the keys) and a store that
		// lets customers have them; listed whatever the state, so a webhook can still be deleted.
		$this->mayWebhooks = ($this->state === 'enabled' && ConfigboxCustomerWebhooks::mayUse($cbUserId));
		$this->webhooks = ($this->state === 'off') ? array() : ConfigboxCustomerWebhooks::getFor($cbUserId);
		foreach ($this->webhooks as $webhook) {
			$webhook->log = ConfigboxCustomerWebhooks::getLog((int) $webhook->id);
		}
		$this->showWebhooks = ($this->mayWebhooks || count($this->webhooks) > 0);
		$this->webhookEvents = ConfigboxCustomerWebhooks::getEvents(ConfigboxCustomerApiKeys::isPartnerPerson($cbUserId));
		$this->webhookMax = ConfigboxCustomerWebhooks::getMax();
		foreach (array('webhookCreated' => ConfigboxCustomerWebhooks::SESSION_CREATED, 'webhookRefusal' => ConfigboxCustomerWebhooks::SESSION_REFUSAL, 'webhookTest' => ConfigboxCustomerWebhooks::SESSION_TEST) as $var => $sessionKey) {
			$stored = KSession::get($sessionKey, null);
			$this->{$var} = is_array($stored) ? $stored : (($var === 'webhookRefusal') ? array() : null);
			KSession::delete($sessionKey);
		}
		$this->urlCreateWebhook = KLink::getRoute('index.php?option=com_configbox&controller=agentaccess&task=createWebhook', false);
		$this->urlPauseWebhook = KLink::getRoute('index.php?option=com_configbox&controller=agentaccess&task=pauseWebhook', false);
		$this->urlResumeWebhook = KLink::getRoute('index.php?option=com_configbox&controller=agentaccess&task=resumeWebhook', false);
		$this->urlDeleteWebhook = KLink::getRoute('index.php?option=com_configbox&controller=agentaccess&task=deleteWebhook', false);
		$this->urlTestWebhook = KLink::getRoute('index.php?option=com_configbox&controller=agentaccess&task=testWebhook', false);
		$this->webhookDocsUrl = ConfigboxCustomerWebhooks::isEnabled() ? ConfigboxCustomerWebhookDocs::getPageUrl() : '';

		// What the assistants did: the partner area has a tab for it, everybody else the account page.
		if (ConfigboxCommerce2Settings::isEnabled() && ConfigboxCommerce2Partner::isCurrentUserInArea()) {
			$this->urlActivity = KLink::getRoute(ConfigboxCommerce2Partner::getAreaLink('activity'), false);
		}
		elseif (ConfigboxCommerce2CustomerArea::isCurrentUserInArea()) {
			$this->urlActivity = KLink::getRoute(ConfigboxCommerce2CustomerArea::getAreaLink('activity'), false);
		}
		else {
			$this->urlActivity = KLink::getRoute('index.php?option=com_configbox&view=accountagentactivity', false);
		}

		$this->addViewCssClasses();
	}

	/**
	 * The attributes of a link to a section further down. With the page's whole address: where the host prints a
	 * <base> tag (Joomla does), a bare "#id" leads to the home page.
	 *
	 * @param string $id The section's id
	 * @return string HTML attributes, escaped; configbox/storefrontarea brings the section into view without loading the page
	 */
	function getSectionLinkAttributes($id) {
		if ($this->urlPage === '') {
			$this->urlPage = KLink::getRoute(ConfigboxAgentAccess::getPageLink(), false);
		}
		return 'href="'.hsc($this->urlPage.'#'.$id).'" data-jump-to-section="'.hsc($id).'"';
	}

	/**
	 * @param object $connection A row of $connections.
	 * @return string The agent activity list narrowed to this one agent (`agents[]=<id>`, which the
	 *                activity list reads).
	 */
	function getActivityUrl($connection) {

		if (empty($connection->connection_id)) {
			return $this->urlActivity;
		}

		return $this->urlActivity.((strpos($this->urlActivity, '?') === false) ? '?' : '&').'agents%5B%5D='.(int) $connection->connection_id;
	}

}
