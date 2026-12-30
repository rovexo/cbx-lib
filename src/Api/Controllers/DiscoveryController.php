<?php

namespace Rovexo\CbxCore\Api\Controllers;

use ConfigboxRateLimitHelper;
use ConfigboxStorefrontCatalogHelper;
use ConfigboxStorefrontMcpHelper;
use KenedoPlatform;
use KSession;
use Rovexo\CbxCore\Agents\Discovery\AiCatalog;
use Rovexo\CbxCore\Agents\Discovery\ServerCard;
use Rovexo\CbxCore\Api\Controllers\DiscoveryController as ConfigboxControllerDiscovery;
use Rovexo\CbxCore\Cbx;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Mvc\Controller as KenedoController;

use function json_encode;

/**
 * What a machine reads BEFORE it connects: the catalogue for assistants, the MCP server cards and llms.txt.
 *
 * Both are public and carry no credentials - they say that a storefront MCP server is here, how to
 * authenticate with it and, where the store opened its catalogue, what is in it. The host routes
 * the fixed paths here (EndpointAddresses). The content is ConfigboxStorefrontCatalogHelper's (/llms.txt,
 * /.well-known/mcp.json) and Agents\Discovery's (/.well-known/ai-catalog.json, /cbx-api/mcp/server-card).
 *
 * A store that is closed to customers' assistants answers 404 on all of them: there is nothing to discover.
 *
 * @see ConfigboxStorefrontCatalogHelper
 */
#[LegacyName('ConfigboxControllerDiscovery')]
class DiscoveryController extends KenedoController {

	/** The short name: in addresses, permissions, template folders. It does not change with the name of the class. */
	public const SLUG = 'discovery';

	/**
	 * Not guarded: it only describes the store to clients (server card, llms.txt).
	 * (KenedoController::getRequestGuard())
	 *
	 * @param string $task
	 * @return string
	 */
	public function getRequestGuard($task) {
		return KenedoController::GUARD_NONE;
	}

	protected function getDefaultModel() { return null; }
	protected function getDefaultView() { return null; }
	protected function getDefaultViewList() { return null; }
	protected function getDefaultViewForm() { return null; }

	/**
	 * Public by nature - a client reads these before it holds anything.
	 *
	 * @param string $task
	 * @return bool
	 */
	public function isAuthorized($task = '') {
		return true;
	}

	/**
	 * Counts the request and says whether it may be answered. Sends the refusal itself.
	 *
	 * @return bool
	 */
	protected function mayAnswer() {

		// The same for everybody, and caches may keep it: nobody's session, no cookie
		KSession::beginForThisRequestOnly();

		if (!ConfigboxStorefrontMcpHelper::isEnabled()) {
			KenedoPlatform::p()->setResponseStatus(404);
			KenedoPlatform::p()->setDocumentMimeType('text/plain');
			echo 'Not found.';
			return false;
		}

		$limit = ConfigboxRateLimitHelper::hit('catalog_feed');

		if (!$limit['allowed']) {
			KenedoPlatform::p()->setResponseStatus(429);
			KenedoPlatform::p()->setResponseHeader('Retry-After', (string) $limit['retryAfter']);
			KenedoPlatform::p()->setDocumentMimeType('text/plain');
			echo 'Too many requests.';
			return false;
		}

		// Public, read-only metadata: any origin may read it, and a few minutes of caching is welcome.
		KenedoPlatform::p()->setResponseHeader('Access-Control-Allow-Origin', '*');
		KenedoPlatform::p()->setResponseHeader('Cache-Control', 'public, max-age=300');

		return true;
	}

	/** /.well-known/ai-catalog.json: what the website offers to assistants (Agentic Resource Discovery). */
	public function aiCatalog() {
		if ($this->mayAnswer()) {
			$this->sendDocument(Cbx::get(AiCatalog::class)->build(), AiCatalog::MEDIA_TYPE);
		}
	}

	/** /cbx-api/mcp/server-card: the MCP server card in the format of the MCP extension. */
	public function mcpServerCard() {
		if ($this->mayAnswer()) {
			$this->sendDocument(Cbx::get(ServerCard::class)->build(), ServerCard::MEDIA_TYPE);
		}
	}

	/**
	 * Sends a document with a tag of its content, so that a program that has it already need not take it again.
	 *
	 * @param array $document
	 * @param string $mediaType
	 */
	protected function sendDocument(array $document, $mediaType) {

		$platform = KenedoPlatform::p();
		$json = json_encode($document, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR);
		$tag = '"'.md5($json).'"';

		$platform->setResponseHeader('Access-Control-Allow-Methods', 'GET');
		$platform->setResponseHeader('Access-Control-Allow-Headers', 'Content-Type, If-None-Match');
		$platform->setResponseHeader('Access-Control-Expose-Headers', 'ETag');
		$platform->setResponseHeader('ETag', $tag);
		$platform->setDocumentMimeType($mediaType);

		// A server that packs the answer makes the tag a weak one (W/"..."), and WordPress puts backslashes before the
		// quotes of every header: only what stands between the quotes is compared
		preg_match_all('#"([0-9a-f]{32})\\\\?"#', (string) ($_SERVER['HTTP_IF_NONE_MATCH'] ?? ''), $known);

		if (in_array(trim($tag, '"'), $known[1], true)) {
			$platform->setResponseStatus(304);
			return;
		}

		$platform->setResponseStatus(200);
		echo $json;
	}

	/** /.well-known/mcp.json: CBX's own card from before there was a format for it, as JSON. It stays as it is: programs read it. */
	public function serverCard() {

		if (!$this->mayAnswer()) {
			return;
		}

		KenedoPlatform::p()->setResponseStatus(200);
		KenedoPlatform::p()->setDocumentMimeType('application/json');
		echo json_encode(ConfigboxStorefrontCatalogHelper::getServerCard(), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
	}

	/** llms.txt, as Markdown in plain text. */
	public function llmsTxt() {

		if (!$this->mayAnswer()) {
			return;
		}

		KenedoPlatform::p()->setResponseStatus(200);
		KenedoPlatform::p()->setDocumentMimeType('text/plain');
		echo ConfigboxStorefrontCatalogHelper::getLlmsTxt();
	}

}
