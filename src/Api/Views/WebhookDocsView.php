<?php

namespace Rovexo\CbxCore\Api\Views;

use ConfigboxCustomerWebhookDocs;
use ConfigboxStoreHelper;
use ConfigboxViewHelper;
use KenedoPlatform;
use Rovexo\CbxCore\Api\Views\WebhookDocsView as ConfigboxViewWebhookdocs;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Mvc\View as KenedoView;

use function array_keys;
use function json_encode;
use function preg_replace;
use function rawurlencode;

/**
 * The developer reference of customer webhooks - a page of its own, no host theme, served by the API
 * at /cbx-api/v1/docs/webhooks (ConfigboxCustomerWebhookDocs::renderPage()). English, like the store's
 * API reference.
 *
 * Every part is a template of its own, loaded with renderView(), so a store overrides one part in
 * customization/templates/webhookdocs/<part>.php and keeps the rest:
 *
 *   default    the HTML document: head, then the parts below in this order
 *   header     the store's name or logo, the title, the links (OpenAPI file, guide, API reference)
 *   toc        "On this page"
 *   answering  what the receiver answers, retries, the pause, repeated ids, order, delay
 *   headers    the headers of a delivery
 *   signature  checking the signature, with the PHP and Node.js samples
 *   payload    the body every delivery has (the envelope)
 *   events     the event index, then `event` once per event ($this->event)
 *   event      one event: when, what it carries, changes, context, an example body
 *   resources  the quote, the order and the shapes they share, each through `fields` ($this->fieldTable)
 *   fields     one field table
 *   api        reading the current state, managing webhooks with a key, the error answers
 *
 * The data is plain arrays, all set in prepareTemplateVars(); the document they come from can be
 * amended by a store through onConfigboxGetCustomerWebhookDocument (see the helper).
 */
#[LegacyName('ConfigboxViewWebhookdocs')]
class WebhookDocsView extends KenedoView {

	/** The short name: in addresses, permissions, template folders. It does not change with the name of the class. */
	public const SLUG = 'webhookdocs';

	public $component = 'com_configbox';

	/** @var string The store's name, '' without one */
	public $storeName = '';
	/** @var string The store's logo, '' without one */
	public $logoUrl = '';
	/** @var string The page title */
	public $pageTitle = '';
	/** @var string The document's info.title */
	public $title = '';

	/** @var string This page, the OpenAPI file, the API reference, the API's base, the customer guide */
	public $pageUrl = '';
	public $documentUrl = '';
	public $apiDocsUrl = '';
	public $apiBaseUrl = '';
	public $guideUrl = '';
	/** @var string[] The stylesheets of the page */
	public $stylesheets = array();

	/** @var array ConfigboxCustomerWebhookDocs::getDeliveryFacts() */
	public $facts = array();
	/** @var array<string, string> header name => what it holds */
	public $headers = array();
	/** @var array<string, string> php|node => the sample's code */
	public $samples = array();

	/** @var array<string, array> The events, ConfigboxCustomerWebhookDocs::getEvents() */
	public $events = array();
	/** @var array|null The event the `event` part renders */
	public $event = null;
	/** @var array<string, string> event key => the anchor of its section */
	public $eventAnchors = array();

	/** @var array<string, array{title: string, anchor: string, intro: string, rows: array[]}> The tables of `resources`, by component name */
	public $fieldTables = array();
	/** @var array|null The table the `fields` part renders */
	public $fieldTable = null;
	/** @var array<string, string> component name => anchor of its table */
	public $tableAnchors = array();

	/** @var array[] The endpoints of /v1/my a receiver uses: method, path, needs, answer */
	public $endpoints = array();
	/** @var array[] The error answers: status, code, when */
	public $errors = array();

	/** @var array The OpenAPI document the page shows */
	public $document = array();

	/**
	 * Standalone: the page brings its own stylesheets and no script loader.
	 */
	function addAssets() {
	}

	function prepareTemplateVars() {

		$this->document = ConfigboxCustomerWebhookDocs::buildWebhookDocument();
		$components = isset($this->document['components']['schemas']) ? $this->document['components']['schemas'] : array();

		$store = ConfigboxStoreHelper::getStoreRecord();
		$this->storeName = ConfigboxCustomerWebhookDocs::getStoreName();
		$this->logoUrl = ($store && !empty($store->shoplogo_href)) ? (string) $store->shoplogo_href : '';
		$this->title = (string) $this->document['info']['title'];
		$this->pageTitle = $this->title.' - developer reference';

		$this->pageUrl = ConfigboxCustomerWebhookDocs::getPageUrl();
		$this->documentUrl = ConfigboxCustomerWebhookDocs::getDocumentUrl();
		$this->apiBaseUrl = ConfigboxCustomerWebhookDocs::getApiBaseUrl();
		$this->apiDocsUrl = $this->apiBaseUrl.'/docs';
		$this->guideUrl = ConfigboxCustomerWebhookDocs::GUIDE_URL;

		$version = rawurlencode(ConfigboxViewHelper::getCacheBusterValue());
		$this->stylesheets = array(
			KenedoPlatform::p()->getUrlAssets().'/css/api-docs.css?version='.$version,
			KenedoPlatform::p()->getUrlAssets().'/css/webhook-docs.css?version='.$version,
		);

		$this->facts = ConfigboxCustomerWebhookDocs::getDeliveryFacts();
		$this->headers = ConfigboxCustomerWebhookDocs::getHeaders();
		$this->samples = array('php' => ConfigboxCustomerWebhookDocs::getSample('php'), 'node' => ConfigboxCustomerWebhookDocs::getSample('node'));

		$this->events = ConfigboxCustomerWebhookDocs::getEvents();
		foreach (array_keys($this->events) as $key) {
			$this->eventAnchors[$key] = 'event-'.preg_replace('/[^a-z0-9]+/', '-', $key);
		}

		$this->tableAnchors = array(
			ConfigboxCustomerWebhookDocs::SCHEMA_QUOTE => 'resource-quote',
			ConfigboxCustomerWebhookDocs::SCHEMA_ORDER => 'resource-order',
			'Money' => 'shape-money',
			'PartyRef' => 'shape-party',
			'AddressSnapshot' => 'shape-address',
		);

		$intros = array(
			ConfigboxCustomerWebhookDocs::SCHEMA_QUOTE => 'What `resource` holds on the quote events - the same as GET /v1/my/quotes/{id} returns for you under `data`.',
			ConfigboxCustomerWebhookDocs::SCHEMA_ORDER => 'What `resource` holds on the order events - the same as GET /v1/my/orders/{id} returns for you under `data`.',
			'Money' => 'Every amount. Decimal strings, never JSON numbers, in the document\'s currency.',
			'PartyRef' => 'A person or company as a document names it.',
			'AddressSnapshot' => 'An address as it was copied onto the document. Changing the address later does not change it.',
		);
		$titles = array(
			ConfigboxCustomerWebhookDocs::SCHEMA_QUOTE => 'The quote',
			ConfigboxCustomerWebhookDocs::SCHEMA_ORDER => 'The order',
			'Money' => 'Money',
			'PartyRef' => 'A person or company',
			'AddressSnapshot' => 'An address',
		);

		foreach ($this->tableAnchors as $name => $anchor) {
			if (!isset($components[$name])) {
				continue;
			}
			$this->fieldTables[$name] = array(
				'title' => $titles[$name],
				'anchor' => $anchor,
				'intro' => $intros[$name],
				'rows' => ConfigboxCustomerWebhookDocs::getFieldRows($components[$name], $components),
			);
		}

		$this->endpoints = array(
			array('GET', '/my/quotes/{id}', 'account:view', 'The quote as it is now - 404 when you may no longer see it.'),
			array('GET', '/my/orders/{id}', 'account:view', 'The order as it is now.'),
			array('GET', '/my/webhooks', 'account:view', 'Your webhooks, the events you may choose (`events`) and how many webhooks you may have (`max`).'),
			array('POST', '/my/webhooks', 'account:manage', '201 with the webhook and its `secret` - the only time the secret is shown. Body: `url` (https), `events` (at least one), `name` (optional, up to 100 characters).'),
			array('GET', '/my/webhooks/{id}', 'account:view', 'One webhook with its newest '.$this->facts['logSize'].' deliveries (`deliveries`: id, event, status - pending, ok, failed, dead or expired - attempts, responseStatus, times).'),
			array('PATCH', '/my/webhooks/{id}', 'account:manage', 'Changes `events`, `name` or `status` (active or paused; while paused its events are kept for '.$this->facts['holdDays'].' days). The address cannot change: make a new webhook.'),
			array('DELETE', '/my/webhooks/{id}', 'account:manage', 'Deletes it with its delivery log.'),
			array('POST', '/my/webhooks/{id}/test', 'account:manage', 'Sends `webhook.test` now: `delivered` (true when your receiver answered 2xx) and the `delivery`.'),
		);

		$this->errors = array(
			array(401, 'AUTHENTICATION_REQUIRED', 'No key was sent.'),
			array(401, 'AUTHENTICATION_FAILED', 'The key is mistyped, revoked or expired.'),
			array(403, 'INSUFFICIENT_SCOPE', 'The key may not do this - e.g. a read-only key setting up a webhook. A new key with another preset helps, retrying does not.'),
			array(403, 'WEBHOOKS_NOT_ALLOWED', 'The shop does not let your account have webhooks at the moment. Listing and deleting still work.'),
			array(403, 'NOT_A_PERSONAL_TOKEN', 'The key does not act as one person (the /my endpoints are for keys from an account).'),
			array(404, 'NOT_FOUND', 'No such webhook among yours (or quote, or order you may see).'),
			array(405, 'METHOD_NOT_ALLOWED', 'Another method than the endpoint takes; the `Allow` header names them.'),
			array(409, 'PAUSED_BY_STORE', 'You tried to switch on a webhook the shop paused. Only the shop can.'),
			array(422, 'VALIDATION_FAILED', 'The data was refused: not https, not on the public internet, an event you cannot choose, no event, a name over 100 characters, an unknown field, already the most webhooks you may have. `validationIssues` names the field (`url`, `events`, `title` for the name) where there is one.'),
			array(429, 'RATE_LIMITED', 'Too many requests; `detail` says when to try again.'),
		);
	}

	/**
	 * Text of the reference with `code` marked up, everything else escaped.
	 *
	 * @param string $text
	 * @return string HTML
	 */
	public function formatText($text) {
		return preg_replace('/`([^`]+)`/', '<code>$1</code>', hsc((string) $text));
	}

	/**
	 * @param mixed $value
	 * @return string The value as pretty JSON, escaped for a <pre>
	 */
	public function formatJson($value) {
		return hsc((string) json_encode($value, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
	}

}
