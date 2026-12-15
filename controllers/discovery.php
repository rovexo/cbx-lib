<?php
defined('CB_VALID_ENTRY') or die();

/**
 * What a machine reads BEFORE it connects: the MCP server card and llms.txt.
 *
 * Both are public and carry no credentials - they say that a storefront MCP server is here, how to
 * authenticate with it and, where the store opened its catalogue, what is in it. The host routes
 * the fixed paths here (/llms.txt, /.well-known/mcp.json, /cbx-api/mcp/server-card); the content is
 * ConfigboxStorefrontCatalogHelper's.
 *
 * A store that is closed to customers' assistants answers 404 on both: there is nothing to discover.
 *
 * @see ConfigboxStorefrontCatalogHelper
 */
class ConfigboxControllerDiscovery extends KenedoController {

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

	/** The MCP server card, as JSON. */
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
