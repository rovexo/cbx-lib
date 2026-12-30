<?php

namespace Rovexo\CbxCore\Api\Controllers;

use Rovexo\CbxCore\Framework\Data\Row;
use Rovexo\CbxCore\Api\Keys\KeyRights;
use Rovexo\CbxCore\Access\CurrentActor;
use ConfigboxAgentAccess;
use ConfigboxAgentPermission;
use ConfigboxApiMyHelper;
use ConfigboxApiRecord;
use ConfigboxApiRepresentation;
use ConfigboxApiResourceActions;
use ConfigboxApiResources;
use ConfigboxApiResponse;
use ConfigboxApiResponseSent;
use ConfigboxApiTokenHelper;
use ConfigboxApiViewer;
use ConfigboxBomHelper;
use ConfigboxBomPushHelper;
use ConfigboxCliHelper;
use ConfigboxCommerce2Company;
use ConfigboxCommerce2Mandate;
use ConfigboxCommerce2Partner;
use ConfigboxCommerce2Party;
use ConfigboxCustomerApiKeys;
use ConfigboxCustomerWebhookDocs;
use ConfigboxCustomerWebhooks;
use ConfigboxEntityApiHelper;
use ConfigboxLicense;
use ConfigboxMachineAccess;
use ConfigboxMcpHelper;
use ConfigboxOauthHelper;
use ConfigboxOpenApiHelper;
use ConfigboxPartData;
use ConfigboxPartSyncHelper;
use ConfigboxPostmanHelper;
use ConfigboxRateLimitHelper;
use ConfigboxStorefrontCatalogHelper;
use ConfigboxStorefrontMcpHelper;
use ConfigboxVisualization;
use ConfigboxVisualizationException;
use ConfigboxVisualizationRequest;
use ConfigboxVisualizationSchemas;
use ConfigboxWebhookHelper;
use Exception;
use KenedoPlatform;
use KRequest;
use Rovexo\CbxCore\Api\Controllers\ApiV1Controller as ConfigboxControllerApiv1;
use Rovexo\CbxCore\Api\Tokens\EntityAreas;
use Rovexo\CbxCore\Api\Tokens\TokenScopes;
use Rovexo\CbxCore\Cbx;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Errors\FrameworkException as KenedoException;
use Rovexo\CbxCore\Framework\Errors\NotFoundException as KenedoNotFoundException;
use Rovexo\CbxCore\Framework\Errors\SystemException as KenedoSystemException;
use Rovexo\CbxCore\Framework\Errors\ValidationException as KenedoValidationException;
use Rovexo\CbxCore\Framework\Kernel;
use Rovexo\CbxCore\Framework\Logging\Log as KLog;
use Rovexo\CbxCore\Framework\Mvc\Controller as KenedoController;
use Rovexo\CbxCore\Framework\Mvc\Model as KenedoModel;
use Rovexo\CbxCore\Framework\Texts\Languages as KenedoLanguageHelper;
use Rovexo\CbxCore\Framework\Texts\Text as KText;
use Throwable;

use function array_filter;
use function array_key_exists;
use function array_keys;
use function array_reverse;
use function array_search;
use function array_values;
use function count;
use function ctype_digit;
use function explode;
use function file_get_contents;
use function function_exists;
use function gzdecode;
use function gzencode;
use function gzinflate;
use function gzuncompress;
use function headers_list;
use function headers_sent;
use function implode;
use function in_array;
use function is_array;
use function is_file;
use function is_string;
use function json_decode;
use function json_encode;
use function json_last_error;
use function json_last_error_msg;
use function max;
use function ob_get_clean;
use function ob_get_level;
use function ob_start;
use function parse_str;
use function preg_match;
use function preg_replace;
use function range;
use function rtrim;
use function str_replace;
use function strcasecmp;
use function strip_tags;
use function stripos;
use function strlen;
use function strncmp;
use function strpos;
use function strtolower;
use function strtoupper;
use function substr;
use function trim;

/**
 * The REST resource API — /cbx-api/v1/.
 *
 * WHAT IT IS
 * ----------
 * Plain HTTP over the entities the models already describe:
 *
 *     GET    /cbx-api/v1/                        what this store exposes
 *     GET    /cbx-api/v1/openapi.json            the OpenAPI 3.1 description of all of it
 *     GET    /cbx-api/v1/postman.json            the same as a Postman collection (?for=account)
 *     GET    /cbx-api/v1/docs/webhooks           the reference of customer webhooks (+ /openapi.json)
 *     GET    /cbx-api/v1/schemas/read/product.json
 *     GET    /cbx-api/v1/products?limit=20       a page of records
 *     POST   /cbx-api/v1/products                create            -> 201
 *     GET    /cbx-api/v1/products/25             one record
 *     PATCH  /cbx-api/v1/products/25             change some fields
 *     DELETE /cbx-api/v1/products/25             delete
 *
 * WHY NOT JSON:API / HAL / OData
 * ------------------------------
 * Considered and rejected. Each would impose its own document shape - `{data:{type,id,attributes}}`
 * and friends - on records whose shape is already settled and already generated: a record goes out
 * as the model built it, the committed JSON Schemas describe exactly that, and the record stubs in
 * `generated/records/read/` type it for PHP. Wrapping all of that in a second envelope would mean
 * the schemas no longer describe the responses, which is a real loss for a made-up gain.
 *
 * What IS standards-driven here is the part that carries weight: REST resource semantics, JSON
 * Schema 2020-12 for the payloads, OpenAPI 3.1 for the description (3.1 precisely because it uses
 * JSON Schema 2020-12 natively, so the committed schemas drop in by `$ref` rather than being
 * converted), RFC 9457 problem+json for failures, and RFC 6750 bearer tokens for auth.
 *
 * THE STATUS CARRIES THE OUTCOME
 * ------------------------------
 * There is no `success` field, here or anywhere in `ConfigboxApiResponse`. See §2 of the API
 * contract for why. The three typed exceptions the service throws map straight onto it:
 * KenedoValidationException -> 422, KenedoNotFoundException -> 404, KenedoSystemException -> 500.
 *
 * ONE TASK, ONE PARSER
 * --------------------
 * `KenedoController::execute()` dispatches a task directly to the method of that name. So this
 * controller exposes exactly ONE task - `dispatch` - and the resource path arrives as a single
 * request variable that `route()` parses. If entity names were tasks, 39 of them would compete with
 * this class's real methods and any name a caller invented would reach `method_exists()`.
 *
 * @see ConfigboxEntityApiHelper  the CRUD pipeline, shared with the MCP server
 * @see ConfigboxApiTokenHelper   the bearer tokens
 * @see ConfigboxApiResponse      the envelope
 * @see docs/technical/com_configbox_entity_api.md
 */
#[LegacyName('ConfigboxControllerApiv1')]
class ApiV1Controller extends KenedoController {

	/** The short name: in addresses, permissions, template folders. It does not change with the name of the class. */
	public const SLUG = 'apiv1';

	/**
	 * Not guarded: the API authenticates every request with a key or token in the
	 * Authorization header, which a browser never adds on its own.
	 * (KenedoController::getRequestGuard())
	 *
	 * @param string $task
	 * @return string
	 */
	public function getRequestGuard($task) {
		return KenedoController::GUARD_NONE;
	}

	/** The request variable the router fills with everything after /cbx-api/v1/. */
	const PATH_VAR = 'cb_api_path';

	/**
	 * When set (only the MCP endpoint sets it), a 401 from refuse() carries the RFC 9728
	 * `resource_metadata="…"` hint so a client can discover the authorization server and start the
	 * OAuth flow from a single unauthenticated request. Null on every other endpoint, whose 401s stay
	 * the bare bearer challenge.
	 *
	 * @var string|null
	 */
	protected $resourceMetadataUrl = null;

	/**
	 * Whether the endpoint being served accepts a CUSTOMER key (ConfigboxCustomerApiKeys) - a key a
	 * customer or a sales partner's person issued themselves. DEFAULT DENY: false unless the route sets
	 * it, and authenticateAnyScope() - the one place every endpoint authenticates through - refuses a
	 * customer key with 403 when it is false. Only the index, /my/* and the MCP endpoint set it. So a
	 * customer key never reaches a back-office endpoint, also not one added after this was written,
	 * whatever scopes it holds.
	 *
	 * @var bool
	 */
	protected $customerKeyAllowed = false;

	protected function getDefaultModel() { return NULL; }
	protected function getDefaultView() { return NULL; }
	protected function getDefaultViewList() { return NULL; }
	protected function getDefaultViewForm() { return NULL; }

	/**
	 * Authorization is this controller's own business, not the framework's.
	 *
	 * The base implementation returns true for any controller whose name does not start with
	 * "admin", which would leave this one wide open. It is stated here rather than inherited so that
	 * nobody reads the absence of a check as an oversight: every request is authenticated in
	 * dispatch(), by bearer token, before anything is read or written.
	 *
	 * @param string $task
	 * @return bool
	 */
	public function isAuthorized($task = '') {
		return true;
	}

	/**
	 * The MCP endpoint's entry point: /cbx-api/mcp.
	 *
	 * A SEPARATE TASK from dispatch(), because MCP is a separate surface. It is a sibling of the
	 * versioned entity API rather than a resource inside it (the URL carries no version - MCP
	 * negotiates `protocolVersion` in-band, and this URL is the OAuth resource identifier that every
	 * token's audience names, so it must not move). Giving it its own task is what makes that real:
	 * `/cbx-api/v1/mcp` is now simply an unknown entity, and answers 404.
	 *
	 * It shares this controller - and therefore the whole authenticated front door: bearer
	 * verification, scope handover, audience validation, the problem+json refusals - because that
	 * machinery is the same for both surfaces and must not drift between them.
	 *
	 * ONE CANONICAL URL, NOT THE ONLY REACHABLE ONE. `/cbx-api/mcp` is what the metadata documents,
	 * the 401 challenge and every issued token's audience name, and it is the URL to publish. Being a
	 * public task on a controller, this method is ALSO reachable through the generic
	 * `/cbx-api/{controller}/{task}` route as `/cbx-api/apiv1/mcp` - that is how every Kenedo
	 * controller task has always been addressable and is not specific to MCP. It is harmless: the
	 * audience check compares the token's stored audience against getResourceUri(), never against the
	 * URL the request happened to arrive on, so a token is neither accepted nor refused differently
	 * there.
	 *
	 * @return void
	 */
	public function mcp() {

		// NOTHING MAY LEAVE THIS ENDPOINT THAT IS NOT JSON. An MCP client parses every response as
		// JSON-RPC; anything else is not an error it can report, it is a client-side parse failure with
		// no useful message. That is not hypothetical - the licence check inside the encoded engine
		// prints its complaint and terminates the request, so a store whose licence does not cover its
		// domain answered `200 text/html` with "License key is not valid for ..." and every MCP client
		// simply broke. A `try/catch` cannot help: the engine does not throw, it exits.
		//
		// So: buffer everything, and register a shutdown handler that runs even on exit/die/fatal. If
		// the request ends without a JSON response having been sent, whatever prose was printed becomes
		// the `message` of a proper JSON-RPC error instead of the body.
		ob_start();
		Cbx::get(Kernel::class)->atEndOfRequest(array($this, 'mcpShutdownGuard'), 'MCP guard');

		try {
			$this->handleMcp($this->getMethod());
		}
		catch (ConfigboxApiResponseSent $e) {
			// A complete response (with its headers) was already written - see dispatch().
			return;
		}
		catch (Throwable $e) {
			// handleMcp() answers JSON-RPC itself for anything it anticipates; this is the backstop for
			// what it does not, and it answers in the envelope rather than leaking a trace.
			$wrapped = KenedoSystemException::fromException($e, 'MCP request '.$this->getMethod());
			ConfigboxApiResponse::serverError('INTERNAL_ERROR', $wrapped->getMessage())->send();
		}
	}

	/**
	 * Last line of defence for the MCP endpoint: turn a non-JSON ending into a JSON-RPC error.
	 *
	 * Runs on every way out of mcp(), including the ones no `catch` can see - `exit`, `die`, a fatal.
	 * Registered rather than relied upon: in the normal case the response has already been sent and
	 * this hands the buffer over untouched.
	 *
	 * @return void
	 */
	public function mcpShutdownGuard() {

		$buffered = '';

		// Collect whatever is still buffered, however deep.
		while (ob_get_level() > 0) {
			$chunk = ob_get_clean();
			if ($chunk !== false) {
				$buffered = $chunk.$buffered;
			}
		}

		// The host may have compressed the response already: Joomla with "Gzip Page Compression" on
		// gzips the whole body and sends `Content-Encoding: gzip` before echoing it - into this buffer.
		// Judged as it stands, that is binary, not JSON, and the guard used to replace a perfectly good
		// response with an uncompressed error under a gzip header, which the client decoded to nothing.
		// So decode for the check only; what passes through is the host's bytes, untouched.
		$encoding = self::getSentContentEncoding();
		$plain = self::decodeBody($buffered, $encoding);

		$trimmed = trim($plain);

		// A response that already parses as JSON is the normal case - pass it through unchanged.
		if ($trimmed === '' || json_decode($trimmed, true) !== null) {
			echo $buffered;
			return;
		}

		// Something printed prose and ended the request. Strip tags so a client's error display gets the
		// sentence rather than markup, and keep it short - it is a message, not a page.
		$message = trim(preg_replace('/\s+/', ' ', strip_tags($trimmed)));

		if ($message === '') {
			$message = 'The server ended this request without a response.';
		}

		if (strlen($message) > 600) {
			$message = substr($message, 0, 600).'…';
		}

		KLog::log('MCP request ended with non-JSON output, converted to a JSON-RPC error: '.$message, 'error');

		if (!headers_sent()) {
			KenedoPlatform::p()->setResponseStatus(500);
			KenedoPlatform::p()->setDocumentMimeType('application/json');
		}

		$error = json_encode(array(
			'jsonrpc' => '2.0',
			'id'      => null,
			'error'   => array(
				'code'    => -32603,
				'message' => $message,
			),
		), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);

		// A Content-Encoding header that already went out cannot be taken back - so the error goes out
		// in that encoding too.
		echo headers_sent() ? self::encodeBody($error, $encoding) : $error;
	}

	/**
	 * The Content-Encoding this response declared, lower case: 'gzip', 'x-gzip', 'deflate' or ''.
	 *
	 * @return string
	 */
	protected static function getSentContentEncoding() {

		foreach (headers_list() as $header) {
			if (stripos($header, 'content-encoding:') === 0) {
				return strtolower(trim(substr($header, strlen('content-encoding:'))));
			}
		}

		return '';

	}

	/**
	 * @param string $body
	 * @param string $encoding As getSentContentEncoding() reports it
	 * @return string The body as text; unchanged when it is not encoded or does not decode
	 */
	protected static function decodeBody($body, $encoding) {

		if ($body === '' || !function_exists('gzdecode')) {
			return $body;
		}

		// gzip by its magic bytes too, for a host that compressed without announcing it in headers_list().
		if (in_array($encoding, array('gzip', 'x-gzip'), true) || strncmp($body, "\x1f\x8b", 2) === 0) {
			$decoded = @gzdecode($body);
			return ($decoded === false) ? $body : $decoded;
		}

		// HTTP's "deflate" is zlib-wrapped (RFC 9110), which is what Joomla's FORCE_DEFLATE writes; some
		// servers send raw deflate anyway.
		if ($encoding === 'deflate') {
			$decoded = @gzuncompress($body);
			if ($decoded === false) {
				$decoded = @gzinflate($body);
			}
			return ($decoded === false) ? $body : $decoded;
		}

		return $body;

	}

	/**
	 * @param string $body
	 * @param string $encoding As getSentContentEncoding() reports it
	 * @return string
	 */
	protected static function encodeBody($body, $encoding) {

		if (!function_exists('gzencode')) {
			return $body;
		}

		if (in_array($encoding, array('gzip', 'x-gzip'), true)) {
			return gzencode($body, 4, FORCE_GZIP);
		}

		if ($encoding === 'deflate') {
			return gzencode($body, 4, FORCE_DEFLATE);
		}

		return $body;

	}

	/**
	 * The single entry point. Everything is decided from the path and the HTTP method.
	 *
	 * @return void
	 */
	public function dispatch() {

		try {
			$response = $this->route();
		}
		catch (ConfigboxApiResponseSent $e) {
			// refuse() already wrote a complete response (it had headers to set that the exception
			// path cannot carry). Returning here rather than falling through is the whole point:
			// answering again would append a second JSON document to the first.
			return;
		}
		catch (KenedoValidationException $e) {

			$response = ConfigboxApiResponse::validationFailed('VALIDATION_FAILED', $e->getMessage());

			foreach ($e->getIssues() as $issue) {
				// An issue with no field is a whole-record refusal, not a field-level one; it goes in
				// `errors` where a client looks for those, rather than into `validationIssues` with an
				// empty `field` that no form can highlight.
				if (!empty($issue['field'])) {
					$response->addIssue($issue['field'], 'INVALID', $issue['message']);
				}
				else {
					$response->addError('VALIDATION_FAILED', $issue['message']);
				}
			}

			$this->addContextTrail($response, $e);
		}
		catch (KenedoNotFoundException $e) {
			$response = ConfigboxApiResponse::notFound('NOT_FOUND', $e->getMessage());
			$this->addContextTrail($response, $e);
		}
		catch (KenedoSystemException $e) {
			// Already logged where it was raised, with the detail. What travels is the identifier.
			$response = ConfigboxApiResponse::serverError('INTERNAL_ERROR', $e->getMessage());
			$this->addContextTrail($response, $e);
		}
		catch (Throwable $e) {
			// Anything untyped - including an Error, which is not an Exception. The detail goes to
			// the log and the caller gets the identifier: a stack trace in an HTTP response tells an
			// attacker about paths, versions and structure.
			$wrapped = KenedoSystemException::fromException($e, 'API request '.$this->getMethod().' '.$this->getPath());
			$response = ConfigboxApiResponse::serverError('INTERNAL_ERROR', $wrapped->getMessage());
		}

		$response->send();
	}

	// ---------------------------------------------------------------------------------------------
	// Routing
	// ---------------------------------------------------------------------------------------------

	/**
	 * Turns the path and method into a response.
	 *
	 * @return ConfigboxApiResponse
	 * @throws KenedoValidationException|KenedoNotFoundException|KenedoSystemException
	 */
	protected function route() {

		$segments = $this->getPathSegments();
		$method   = $this->getMethod();

		// The description of the API is public: the OpenAPI document, the JSON Schemas it shares its
		// shapes with, and the Swagger UI page that renders it. They describe fields and endpoints -
		// the same for every caller - never data. Everything else needs a token, and the index (/)
		// lists only what the token may read.

		// THE LICENCE NUDGE - never gated (spec §7.6): it must reach a store without the `ai` add-on,
		// or ordering `ai` could never switch this API on. A signed JWS from the licence server, no
		// token; it carries no entitlement, only a reason to pull, which happens after this answer.
		if (count($segments) === 2 && $segments[0] === 'licence' && $segments[1] === 'nudge') {
			$this->assertMethod($method, array('POST'));
			$result = ConfigboxLicense::acceptNudge($this->getRawBody());
			if (!$result['ok']) {
				$this->refuse(400, $result['code'], $result['message']);
			}
			if (ConfigboxLicense::isDue()) {
				// As last: after the session and whatever else this request left for its end
				Cbx::get(Kernel::class)->atEndOfRequest(function () {
					ConfigboxLicense::runAfterResponse('nudge');
				}, 'licence check after a nudge', true);
			}
			return ConfigboxApiResponse::accepted(array('accepted' => true));
		}

		// The rest of this API is the `ai` add-on (spec §3.4); the gate is in authenticateAnyScope()
		// for authenticated callers, and here for the public description endpoints.
		$this->assertDescriptionLicensed($segments);

		if (!$segments) {
			// Any token. What discovery LISTS is then filtered to what the token may read.
			$this->customerKeyAllowed = true;
			$this->authenticateAnyScope();
			// Asserted like every other read-only endpoint. Without it a DELETE to the root answered
			// 200 with the index - a mutating verb reporting success for something it did not do,
			// which is the worst kind of wrong answer.
			$this->assertMethod($method, array('GET'));
			return ConfigboxApiResponse::ok($this->buildIndex());
		}

		// The two DOCUMENT endpoints answer bare - no `data` envelope. An OpenAPI document and a
		// JSON Schema each have their own root-level contract (`openapi: "3.1"`, `$schema`/`$id`),
		// and their consumers are other people's tools: an importer pointed at this URL, a
		// validator dereferencing a `$ref`. None of them know our envelope, and a document they
		// cannot read unwrapped is a document these URLs might as well not serve. Failures still
		// answer problem+json like everywhere else - a problem document is not the resource, so the
		// envelope rules of the contract apply to it unchanged.

		if ($segments[0] === 'openapi.json' || $segments[0] === 'openapi') {
			// Public: the same document for every caller (it is built from the type system, not from
			// the token), so an importer or Swagger UI can read it without a key.
			$this->assertMethod($method, array('GET'));
			$this->sendDocument(ConfigboxOpenApiHelper::buildDocument());
		}

		if (($segments[0] === 'postman.json' || $segments[0] === 'postman') && count($segments) === 1) {
			// Both spellings, like openapi.json: a host's router may strip the suffix into a format.
			// Public like the document it is made from: a Postman collection of this store, with
			// `baseUrl` set to this site and the bearer token as an empty `cbxToken` variable, as a
			// download. `?for=account` keeps only what a key made in a customer account can reach.
			$this->assertMethod($method, array('GET'));
			$audience = (KRequest::getKeyword('for', '') === ConfigboxPostmanHelper::AUDIENCE_ACCOUNT)
				? ConfigboxPostmanHelper::AUDIENCE_ACCOUNT
				: ConfigboxPostmanHelper::AUDIENCE_ALL;
			$this->sendDocument(
				ConfigboxPostmanHelper::buildCollection(ConfigboxOpenApiHelper::buildDocument(), $audience),
				'application/json',
				ConfigboxPostmanHelper::getFileName($audience)
			);
		}

		if ($segments[0] === 'schemas') {
			// Public like the document: structure, not data. The document's shapes are these schemas,
			// so publishing one and not the other would only break a validator following a $ref.
			$this->assertMethod($method, array('GET'));
			$this->sendDocument($this->readSchema($segments), 'application/schema+json');
		}

		if ($segments[0] === 'docs' && count($segments) === 1) {
			// Public: Swagger UI over the document above. "Authorize" takes an API key for "Try it out".
			$this->assertMethod($method, array('GET'));
			$this->sendHtml(ConfigboxOpenApiHelper::renderSwaggerPage($this->getBaseUrl().'/openapi.json'));
		}

		if ($segments[0] === 'docs' && isset($segments[1]) && $segments[1] === 'webhooks') {
			// Public like the reference above: what the webhooks customers and sales partners set up
			// deliver, and how a receiver answers (ConfigboxCustomerWebhookDocs) - for their developers,
			// who have no sign-in at the store. The page, and the same as OpenAPI 3.1 (bare, like openapi.json).
			$this->assertMethod($method, array('GET'));
			if (!ConfigboxCustomerWebhooks::isEnabled()) {
				throw new KenedoNotFoundException('This shop does not offer webhooks to its customers.');
			}
			if (count($segments) === 2) {
				$this->sendHtml(ConfigboxCustomerWebhookDocs::renderPage());
			}
			if (count($segments) === 3 && ($segments[2] === 'openapi.json' || $segments[2] === 'openapi')) {
				$this->sendDocument(ConfigboxCustomerWebhookDocs::buildWebhookDocument());
			}
			throw new KenedoNotFoundException('No such endpoint: /cbx-api/v1/'.implode('/', $segments).'. The webhook reference is /cbx-api/v1/docs/webhooks, its OpenAPI file /cbx-api/v1/docs/webhooks/openapi.json.');
		}

		// NOTE: 'mcp' is NOT handled here. The MCP endpoint is a sibling surface at /cbx-api/mcp, with
		// its own task (see mcp()), deliberately not nested under this version - so /cbx-api/v1/mcp is
		// an unknown entity and answers 404, like any other name that is not an entity.

		// What one person sees of their own business - for the keys customers and sales partners issue
		// themselves, and any other token bound to a person with the party-side scopes.
		if ($segments[0] === 'my') {
			$this->customerKeyAllowed = true;
			return $this->handleMy($segments, $method);
		}

		// The materials of a configuration are computed, not stored, so they are not an entity: one
		// resource with its own sub-paths, under the materials area.
		if ($segments[0] === 'materials') {
			return $this->handleMaterials($segments, $method);
		}

		// Pictures and 3D models are computed as well: selections in, a file out.
		if ($segments[0] === 'visualizations') {
			return $this->handleVisualizations($segments, $method);
		}

		// The commerce resources: one canonical representation each, the same one webhooks carry.
		if ($segments[0] === ConfigboxApiResources::PATH_PREFIX) {
			return $this->handleCommerce($segments, $method);
		}

		// Everything else is an entity resource.
		$entity = $segments[0];
		$id     = isset($segments[1]) ? $segments[1] : null;

		if (isset($segments[2])) {
			throw new KenedoNotFoundException('No such endpoint: /cbx-api/v1/'.implode('/', $segments).'. An entity resource is /cbx-api/v1/{entity} or /cbx-api/v1/{entity}/{id}.');
		}

		if ($id === null) {
			return $this->handleCollection($entity, $method);
		}

		return $this->handleRecord($entity, $id, $method);
	}

	/**
	 * GET /cbx-api/v1/visualizations - the renderers of this store.
	 * POST /cbx-api/v1/visualizations/{renderer} - a picture or 3D model of a set of selections.
	 *
	 * The body and the answer are the ones CBX itself sends to an image endpoint and expects from it
	 * (ConfigboxVisualizationSchemas), so another CBX store can name this address as its image endpoint. The answer
	 * goes by `Accept`: the bare picture for image types, the bare GLB for model/gltf-binary, JSON with both else.
	 *
	 * @param string[] $segments The full path segments, starting with 'visualizations'
	 * @param string   $method
	 * @return ConfigboxApiResponse
	 * @throws KenedoException
	 */
	protected function handleVisualizations(array $segments, $method) {

		$this->authenticate(ConfigboxApiTokenHelper::scope(ConfigboxApiTokenHelper::AREA_CATALOG, ConfigboxApiTokenHelper::LEVEL_VIEW));

		if (count($segments) === 1) {
			$this->assertMethod($method, array('GET'));
			$renderers = array();
			foreach (ConfigboxVisualization::getApiRenderers() as $key => $renderer) {
				$renderers[] = array('key' => $key, 'label' => $renderer->getLabel(), 'url' => $this->getBaseUrl().'/visualizations/'.$key);
			}
			return ConfigboxApiResponse::ok(array('renderers' => $renderers));
		}

		if (count($segments) !== 2) {
			throw new KenedoNotFoundException('No such endpoint: /cbx-api/v1/'.implode('/', $segments).'. A picture is made at POST /cbx-api/v1/visualizations/{renderer}.');
		}

		$this->assertMethod($method, array('POST'));

		$body = json_decode($this->getRawBody(), true);

		if (!is_array($body)) {
			throw new KenedoValidationException('The body must be a JSON object, described by /cbx-api/v1/schemas/visualization/request.json.');
		}

		$request = ConfigboxVisualizationRequest::fromArray($body);

		try {
			$result = ConfigboxVisualization::renderOverApi($segments[1], $request);
		}
		catch (ConfigboxVisualizationException $e) {
			$this->refuse($e->isOutage() ? 503 : 422, 'VISUALIZATION_FAILED', $e->getMessage());
		}

		if (!$result) {
			KenedoPlatform::p()->setResponseStatus(204);
			throw new ConfigboxApiResponseSent();
		}

		$accept = strtolower((string) ($_SERVER['HTTP_ACCEPT'] ?? ''));

		if (strpos($accept, 'application/json') === false) {
			if (strpos($accept, 'model/gltf-binary') !== false && $result->hasModel()) {
				$this->sendFile($result->getModel(), 'model/gltf-binary');
			}
			if (strpos($accept, 'image/') !== false && $result->hasImage()) {
				$this->sendFile($result->getImage(), $result->getImageMimeType());
			}
		}

		$this->sendDocument($result->toArray());
	}

	/**
	 * Writes a file as the response body and ends the request.
	 *
	 * @param string $bytes
	 * @param string $mediaType
	 * @throws ConfigboxApiResponseSent Never returns; same control flow out of dispatch() as refuse()
	 */
	protected function sendFile($bytes, $mediaType) {

		KenedoPlatform::p()->setResponseStatus(200);
		KenedoPlatform::p()->setDocumentMimeType($mediaType);
		KenedoPlatform::p()->setResponseHeader('X-Content-Type-Options', 'nosniff');

		echo $bytes;

		throw new ConfigboxApiResponseSent();
	}

	/**
	 * /cbx-api/v1/materials/... - the resolved materials list of a configuration.
	 *
	 *   GET materials/resolve?product={id}&s[{questionId}]={selection}&quantity={n}
	 *       the list the product's rows give for these selections, with reasons
	 *   GET materials/position/{cartPositionId}
	 *       the same for a live cart position's real selections
	 *   GET materials/order/{orderId}
	 *       the list frozen with an order, per position, with the purchasing list and the cut list
	 *   GET materials/order/{orderId}/document
	 *       the canonical order-materials document - what a push hands to the ERP
	 *   POST materials/order/{orderId}/push  {source_id?}
	 *       hands the document to one source, or to every source that can take orders; records it
	 *
	 * Reads under `materials:view` - a resolved list names part numbers, which a `catalog:view`
	 * token was never promised; the push is the one write besides the parts, under `materials:manage`.
	 *
	 * @param string[] $segments
	 * @param string $method
	 * @return ConfigboxApiResponse
	 */
	protected function handleMaterials(array $segments, $method) {

		$action = isset($segments[1]) ? $segments[1] : '';

		// The one write: an outside system pushes its parts in.
		if ($action === 'parts' && !isset($segments[2])) {
			return $this->handlePushedParts($method);
		}

		// The other write: an order's materials handed to the ERP.
		if ($action === 'order' && isset($segments[2]) && isset($segments[3]) && $segments[3] === 'push' && !isset($segments[4])) {

			$this->authenticate(ConfigboxApiTokenHelper::scope(ConfigboxApiTokenHelper::AREA_MATERIALS, ConfigboxApiTokenHelper::LEVEL_MANAGE));
			$this->assertMethod($method, array('POST'));

			$body = json_decode($this->getRawBody(), true);
			$sourceId = (is_array($body) && isset($body['source_id'])) ? (int) $body['source_id'] : 0;

			try {
				$records = $sourceId
					? array(ConfigboxBomPushHelper::pushOrder((int) $segments[2], $sourceId, ConfigboxBomPushHelper::TRIGGER_API))
					: ConfigboxBomPushHelper::pushOrderToAllSources((int) $segments[2], ConfigboxBomPushHelper::TRIGGER_API);
			}
			catch (KenedoValidationException $e) {
				return ConfigboxApiResponse::validationFailed('PUSH_REFUSED', $e->getMessage());
			}

			return ConfigboxApiResponse::ok(array('pushes' => $records));

		}

		$this->authenticate(ConfigboxApiTokenHelper::scope(ConfigboxApiTokenHelper::AREA_MATERIALS, ConfigboxApiTokenHelper::LEVEL_VIEW));
		$this->assertMethod($method, array('GET'));

		if ($action === 'order' && isset($segments[2]) && isset($segments[3]) && $segments[3] === 'document' && !isset($segments[4])) {

			try {
				return ConfigboxApiResponse::ok(ConfigboxBomPushHelper::getOrderMaterialsDocument((int) $segments[2]));
			}
			catch (KenedoValidationException $e) {
				throw new KenedoNotFoundException($e->getMessage());
			}

		}

		if ($action === 'resolve' && !isset($segments[2])) {

			$productId = KRequest::getInt('product', 0);

			if (!$productId || !KenedoModel::getModel('ConfigboxModelProducts')->getRecord($productId)) {
				throw new KenedoNotFoundException('No product with id '.$productId.'. Pass ?product={id}.');
			}

			$selections = array();
			foreach ((array) KRequest::getVar('s', array()) as $questionId => $selection) {
				if ((int) $questionId > 0 && $selection !== '' && $selection !== null) {
					$selections[(int) $questionId] = (string) $selection;
				}
			}

			return ConfigboxApiResponse::ok(ConfigboxBomHelper::resolve($productId, $selections, max(1, KRequest::getInt('quantity', 1))));

		}

		if ($action === 'position' && isset($segments[2]) && !isset($segments[3])) {

			try {
				return ConfigboxApiResponse::ok(ConfigboxBomHelper::resolveForPosition((int) $segments[2]));
			}
			catch (Exception $e) {
				throw new KenedoNotFoundException($e->getMessage());
			}

		}

		// The list frozen with an order, as production received it - corrections included.
		if ($action === 'order' && isset($segments[2]) && !isset($segments[3])) {

			$orderId = (int) $segments[2];
			$db = KenedoPlatform::getDb();
			$db->setQuery("SELECT `id` FROM `#__cbx_classic_order_records` WHERE `id` = ".$orderId);

			if (!$db->loadResult()) {
				throw new KenedoNotFoundException('No order with id '.$orderId.'.');
			}

			return ConfigboxApiResponse::ok(ConfigboxBomHelper::getFrozenMaterialsOfOrder($orderId));

		}

		throw new KenedoNotFoundException('No such endpoint: /cbx-api/v1/'.implode('/', $segments).'. The materials resource offers materials/resolve?product={id}, materials/position/{cartPositionId}, materials/order/{orderId}, materials/order/{orderId}/document and POST materials/order/{orderId}/push.');

	}

	/**
	 * POST /cbx-api/v1/materials/parts - an outside system feeds the catalogue.
	 *
	 *   { "source": <part source id>, "complete": true|false,
	 *     "parts": [ { "partNumber", "title", "unit", "externalId", "description", "packSize",
	 *                  "weight", "unitCost", "revision", "active" }, … ] }
	 *
	 * For the ERPs a web shop cannot pull from. The source must be one whose adapter is `push`;
	 * batches land with the same adoption and obsoleting rules as a fetched import, and `complete`
	 * on the last batch of a full catalogue is what marks the parts not sent as obsolete.
	 *
	 * @param string $method
	 * @return ConfigboxApiResponse
	 */
	protected function handlePushedParts($method) {

		$this->authenticate(ConfigboxApiTokenHelper::scope(ConfigboxApiTokenHelper::AREA_MATERIALS, ConfigboxApiTokenHelper::LEVEL_MANAGE));
		$this->assertMethod($method, array('POST'));

		$body = json_decode($this->getRawBody(), true);

		if (!is_array($body) || !isset($body['parts']) || !is_array($body['parts'])) {
			throw new KenedoValidationException('The body must be a JSON object with a `source` id and a `parts` array.');
		}

		$sourceId = (int) ($body['source'] ?? 0);
		$complete = !empty($body['complete']);
		$parts = array();
		$refused = array();

		foreach ($body['parts'] as $index => $item) {

			if (!is_array($item) || trim((string) ($item['partNumber'] ?? '')) === '' || trim((string) ($item['title'] ?? '')) === '') {
				$refused[] = 'parts['.$index.'] needs partNumber and title';
				continue;
			}

			$parts[] = new ConfigboxPartData(array(
				'partNumber'  => (string) $item['partNumber'],
				'externalId'  => (string) ($item['externalId'] ?? ''),
				'title'       => (string) $item['title'],
				'description' => (string) ($item['description'] ?? ''),
				'unit'        => (string) ($item['unit'] ?? 'pc'),
				'packSize'    => isset($item['packSize']) && $item['packSize'] !== '' ? (float) $item['packSize'] : null,
				'weight'      => isset($item['weight']) && $item['weight'] !== '' ? (float) $item['weight'] : null,
				'unitCost'    => isset($item['unitCost']) && $item['unitCost'] !== '' ? (float) $item['unitCost'] : null,
				'revision'    => (string) ($item['revision'] ?? ''),
				'isActive'    => !array_key_exists('active', $item) || !empty($item['active']),
				'raw'         => $item,
			));

		}

		if (count($refused)) {
			throw new KenedoValidationException('Some parts could not be read: '.implode('; ', $refused));
		}

		$run = ConfigboxPartSyncHelper::landPushed($sourceId, $parts, $complete);

		return ConfigboxApiResponse::ok(array(
			'run'      => (int) $run['id'],
			'status'   => $run['status'],
			'batch'    => $run['batch'],
			'seen'     => (int) $run['seen_count'],
			'created'  => (int) $run['created_count'],
			'updated'  => (int) $run['updated_count'],
			'adopted'  => (int) $run['adopted_count'],
			'obsoleted'=> (int) $run['obsoleted_count'],
			'complete' => $complete,
		));

	}

	/**
	 * /cbx-api/v1/{entity} — list or create.
	 *
	 * @param string $entity
	 * @param string $method
	 * @return ConfigboxApiResponse
	 */
	protected function handleCollection($entity, $method) {

		if ($method === 'GET') {

			$this->authenticateForEntity($entity, ConfigboxApiTokenHelper::LEVEL_VIEW);

			$result = ConfigboxEntityApiHelper::getMany(
				$entity,
				$this->getFilters(),
				KRequest::getInt('limit', ConfigboxEntityApiHelper::DEFAULT_LIST_LIMIT),
				KRequest::getInt('offset', 0),
				$this->getLanguage()
			);

			$response = ConfigboxApiResponse::ok(array(
				'entity'  => $result['entity'],
				'records' => $result['records'],
				'fields'  => $result['fields'],
			));

			// Paging counts describe the RESPONSE, not the resource, so they belong in meta.
			$response->addMeta('total', $result['total']);
			$response->addMeta('offset', $result['offset']);
			$response->addMeta('limit', $result['limit']);
			$response->addMeta('returned', $result['returned']);

			return $response;
		}

		if ($method === 'POST') {

			$token = $this->authenticateForEntity($entity, ConfigboxApiTokenHelper::LEVEL_MANAGE);

			$model  = ConfigboxEntityApiHelper::getModelForEntity($entity);
			$fields = $this->getWriteFields($model);
			$this->authorizeCalculationBody($entity, $fields);
			$record = ConfigboxEntityApiHelper::create($entity, $fields);

			return ConfigboxApiResponse::created(array(
				'entity' => $entity,
				'id'     => (int) $record[$model->getTableKey()],
				'record' => $record,
			));
		}

		return $this->methodNotAllowed($method, array('GET', 'POST'));
	}

	/**
	 * /cbx-api/v1/commerce/... - the commerce resources (ConfigboxApiResources).
	 *
	 *   GET    commerce                          what there is, with each resource's filters and actions
	 *   GET    commerce/{resources}              list: ?filter[name]=value, limit, offset
	 *   POST   commerce/{resources}              create (where the resource takes one)
	 *   GET    commerce/{resources}/{id}         the representation
	 *   PATCH  commerce/{resources}/{id}         change the fields the resource lets you write
	 *   DELETE commerce/{resources}/{id}         remove (where the resource allows it)
	 *   POST   commerce/{resources}/{id}/{action} run an action (release, decision, status ...)
	 *
	 * Reads need `<area>:view`, changes `<area>:manage` or the permission the action names
	 * (ConfigboxApiResources::getPermissionsFor()): releasing prices is `quotes:price`. Every
	 * write answers with the resource's representation after it.
	 *
	 * @param string[] $segments
	 * @param string   $method
	 * @return ConfigboxApiResponse
	 */
	protected function handleCommerce(array $segments, $method) {

		if (!isset($segments[1])) {
			$this->authenticateAnyScope();
			$this->assertMethod($method, array('GET'));
			return ConfigboxApiResponse::ok($this->buildCommerceIndex());
		}

		$type = ConfigboxApiResources::getTypeForPath($segments[1]);

		if ($type === null) {
			throw new KenedoNotFoundException('There is no commerce resource "'.$segments[1].'". GET /cbx-api/v1/commerce lists them.');
		}

		$resource = ConfigboxApiResources::getResource($type);
		$area = $resource['area'];

		if (isset($segments[4])) {
			throw new KenedoNotFoundException('No such endpoint: /cbx-api/v1/'.implode('/', $segments).'.');
		}

		$id = null;

		if (isset($segments[2])) {
			if (!ctype_digit((string) $segments[2])) {
				throw new KenedoValidationException('The id in the path must be a positive integer, not "'.$segments[2].'".');
			}
			$id = (int) $segments[2];
		}

		// --- An action ------------------------------------------------------------------------------
		if (isset($segments[3])) {
			$this->assertMethod($method, array('POST'));
			$this->authenticateForChange($type, (string) $segments[3], array());
			$result = ConfigboxApiResourceActions::run($type, (string) $segments[3], $id, $this->getCommerceArguments(), 0);
			return ConfigboxApiResponse::ok(ConfigboxApiRepresentation::get($result[0], (int) $result[1]));
		}

		// --- The collection -------------------------------------------------------------------------
		if ($id === null) {

			if ($method === 'GET') {

				$this->authenticate(ConfigboxApiTokenHelper::scope($area, ConfigboxApiTokenHelper::LEVEL_VIEW));

				$list = ConfigboxApiResources::listIds($type, $this->getFilters(), KRequest::getInt('limit', ConfigboxApiResources::DEFAULT_LIMIT), KRequest::getInt('offset', 0));

				$items = array();
				foreach ($list['ids'] as $itemId) {
					$items[] = ConfigboxApiRepresentation::get($type, $itemId);
				}

				$response = ConfigboxApiResponse::ok(array('type' => $type, 'items' => $items));
				$response->addMeta('total', $list['total']);
				$response->addMeta('offset', $list['offset']);
				$response->addMeta('limit', $list['limit']);
				$response->addMeta('returned', count($items));

				return $response;
			}

			if ($method === 'POST') {
				$this->authenticateForChange($type, 'create', array());
				$result = ConfigboxApiResourceActions::run($type, 'create', 0, $this->getCommerceArguments(), 0);
				return ConfigboxApiResponse::created(ConfigboxApiRepresentation::get($result[0], (int) $result[1]));
			}

			return $this->methodNotAllowed($method, array('GET', 'POST'));
		}

		// --- One resource ---------------------------------------------------------------------------
		if ($method === 'GET') {

			$this->authenticate(ConfigboxApiTokenHelper::scope($area, ConfigboxApiTokenHelper::LEVEL_VIEW));

			$representation = ConfigboxApiResources::exists($type, $id) ? ConfigboxApiRepresentation::get($type, $id) : null;

			if ($representation === null) {
				throw new KenedoNotFoundException('There is no '.strtolower($resource['label']).' with ID '.$id.'.');
			}

			return ConfigboxApiResponse::ok($representation);
		}

		if ($method === 'PATCH') {
			$this->authenticateForChange($type, 'update', $this->getCommerceArguments());
			$result = ConfigboxApiResourceActions::run($type, 'update', $id, $this->getCommerceArguments(), 0);
			return ConfigboxApiResponse::ok(ConfigboxApiRepresentation::get($result[0], (int) $result[1]));
		}

		if ($method === 'DELETE') {
			$this->authenticateForChange($type, 'delete', array());
			$result = ConfigboxApiResourceActions::run($type, 'delete', $id, array(), 0);
			return ConfigboxApiResponse::ok(array('type' => $type, 'id' => $id, 'deleted' => true, 'before' => isset($result[2]) ? $result[2] : null));
		}

		return $this->methodNotAllowed($method, array('GET', 'PATCH', 'DELETE'));
	}

	/**
	 * /cbx-api/v1/my/... - one person's own business. See ConfigboxApiMyHelper for the paths.
	 *
	 * Needs a token BOUND to a person and holding party-side scopes; each path then needs its scope.
	 * A record the person may not see answers 404, exactly like one that does not exist.
	 *
	 * @param string[] $segments
	 * @param string   $method
	 * @return ConfigboxApiResponse
	 * @throws ConfigboxApiResponseSent
	 */
	protected function handleMy(array $segments, $method) {

		$token = $this->authenticateAnyScope();

		$cbUserId = ConfigboxApiTokenHelper::getBoundUserId($token);

		if ($cbUserId <= 0 || !ConfigboxApiTokenHelper::grantIsStorefront(ConfigboxApiTokenHelper::getScopes($token))) {
			$this->refuse(403, 'NOT_A_PERSONAL_TOKEN', 'The /my endpoints are for a key that acts as one person - a customer API key, or a token bound to a customer with account or partner scopes.');
		}

		$partyId = (int) ConfigboxCommerce2Party::getPartyIdForCbUser($cbUserId, false);
		$resource = isset($segments[1]) ? $segments[1] : '';
		$id = null;

		if (isset($segments[2])) {
			if (!preg_match('/^[1-9][0-9]*$/', (string) $segments[2])) {
				throw new KenedoValidationException('The id in the path must be a positive integer, not "'.$segments[2].'".');
			}
			$id = (int) $segments[2];
		}

		// One action below a record: POST my/webhooks/{id}/test.
		$action = '';
		if (isset($segments[3]) && $resource === 'webhooks' && $segments[3] === 'test' && !isset($segments[4]) && $id !== null) {
			$action = 'test';
		}
		elseif (isset($segments[3])) {
			throw new KenedoNotFoundException('No such endpoint: /cbx-api/v1/'.implode('/', $segments).'.');
		}

		$accountRead = ConfigboxApiTokenHelper::scope(ConfigboxApiTokenHelper::AREA_ACCOUNT, ConfigboxApiTokenHelper::LEVEL_VIEW);
		$partnerRead = ConfigboxApiTokenHelper::scope(ConfigboxApiTokenHelper::AREA_PARTNER, ConfigboxApiTokenHelper::LEVEL_VIEW);
		$partnerWrite = ConfigboxApiTokenHelper::scope(ConfigboxApiTokenHelper::AREA_PARTNER, ConfigboxApiTokenHelper::LEVEL_MANAGE);

		switch ($resource) {

			case '':
				$this->assertMethod($method, array('GET'));
				return ConfigboxApiResponse::ok(ConfigboxApiMyHelper::getAccount($token, $partyId, $this->getBaseUrl()));

			case 'quotes':
			case 'orders':

				$this->assertMethod($method, array('GET'));
				$this->authenticate($accountRead);

				$type = ($resource === 'quotes') ? 'quote' : 'order';
				$withPartner = ConfigboxApiTokenHelper::hasScope($token, $partnerRead);
				$viewer = $partyId ? ConfigboxApiViewer::party($partyId) : null;

				if ($id !== null) {

					$data = ($viewer && ConfigboxApiMyHelper::mayReadDocument($type, $id, $partyId, $withPartner, ConfigboxApiMyHelper::seesCompany($token)))
						? ConfigboxApiRepresentation::filter($type, ConfigboxApiRepresentation::get($type, $id), $viewer)
						: null;

					if ($data === null) {
						throw new KenedoNotFoundException('There is no '.$type.' with ID '.$id.' among yours.');
					}

					return ConfigboxApiResponse::ok($data);
				}

				$list = ConfigboxApiMyHelper::listDocumentIds($type, $partyId, $withPartner, KRequest::getInt('limit', ConfigboxApiMyHelper::DEFAULT_LIMIT), KRequest::getInt('offset', 0), ConfigboxApiMyHelper::seesCompany($token));
				$items = array();

				foreach ($list['ids'] as $documentId) {
					$data = ConfigboxApiRepresentation::filter($type, ConfigboxApiRepresentation::get($type, $documentId), $viewer);
					if ($data !== null) {
						$items[] = $data;
					}
				}

				$response = ConfigboxApiResponse::ok(array('type' => $type, 'items' => $items));
				$response->addMeta('total', $list['total']);
				$response->addMeta('offset', $list['offset']);
				$response->addMeta('limit', $list['limit']);
				$response->addMeta('returned', count($items));
				return $response;

			case 'company':

				$this->assertMethod($method, array('GET'));
				$this->authenticate(ConfigboxApiTokenHelper::scope(ConfigboxApiTokenHelper::AREA_COMPANY, ConfigboxApiTokenHelper::LEVEL_VIEW));

				if ($id !== null) {
					throw new KenedoNotFoundException('No such endpoint: /cbx-api/v1/my/company/'.$id.'. Your company is /cbx-api/v1/my/company.');
				}

				$company = $partyId ? ConfigboxCommerce2Company::getCompanyForParty($partyId) : null;
				$data = $company ? ConfigboxApiRepresentation::filter('company', ConfigboxApiRepresentation::get('company', (int) $company->id), ConfigboxApiViewer::party($partyId)) : null;

				if ($data === null) {
					throw new KenedoNotFoundException('Your account does not belong to a company.');
				}

				return ConfigboxApiResponse::ok($data);

			case 'customers':

				// The scope first, so a key without it learns nothing about the account.
				$this->authenticate(($method === 'GET') ? $partnerRead : $partnerWrite);

				if (!$partyId || !ConfigboxCommerce2Partner::getApprovedPartnerForParty($partyId)) {
					throw new KenedoNotFoundException('Your account is not one of a sales partner, so it keeps no customers.');
				}

				if ($id === null && $method === 'GET') {
					$items = ConfigboxApiMyHelper::listCustomers($partyId);
					$response = ConfigboxApiResponse::ok(array('type' => 'party', 'items' => $items));
					$response->addMeta('total', count($items));
					$response->addMeta('returned', count($items));
					return $response;
				}

				if ($id === null && $method === 'POST') {
					$newId = ConfigboxCommerce2Party::saveCustomerForAgent($partyId, ConfigboxApiMyHelper::mapCustomerFields($this->getCommerceArguments()));
					return ConfigboxApiResponse::created(ConfigboxApiRepresentation::filter('party', ConfigboxApiRepresentation::get('party', $newId), ConfigboxApiViewer::party($partyId)));
				}

				if ($id === null) {
					return $this->methodNotAllowed($method, array('GET', 'POST'));
				}

				// One customer: someone else's is not there.
				if (!ConfigboxCommerce2Party::agentOwnsCustomer($id, $partyId)) {
					throw new KenedoNotFoundException('There is no customer with ID '.$id.' among yours.');
				}

				if ($method === 'GET') {
					return ConfigboxApiResponse::ok(ConfigboxApiRepresentation::filter('party', ConfigboxApiRepresentation::get('party', $id), ConfigboxApiViewer::party($partyId)));
				}

				if ($method === 'PATCH') {
					ConfigboxCommerce2Party::saveCustomerForAgent($partyId, ConfigboxApiMyHelper::mapCustomerFields($this->getCommerceArguments()), $id);
					return ConfigboxApiResponse::ok(ConfigboxApiRepresentation::filter('party', ConfigboxApiRepresentation::get('party', $id), ConfigboxApiViewer::party($partyId)));
				}

				return $this->methodNotAllowed($method, array('GET', 'PATCH'));

			case 'webhooks':
				return $this->handleMyWebhooks($token, $cbUserId, $method, $id, $action);
		}

		throw new KenedoNotFoundException('There is no /cbx-api/v1/my/'.$resource.'. GET /cbx-api/v1/my lists what this key can reach.');
	}

	/**
	 * /cbx-api/v1/my/webhooks[/{id}[/test]] - the person's own webhooks (ConfigboxCustomerWebhooks).
	 *
	 * Reading needs `account:view`, making, changing, testing and deleting `account:manage`. A webhook
	 * made with a key never hears more than that key could GET: it sees the sales partner's customers'
	 * documents only when the key has `partner:view`. Someone else's webhook is not there (404).
	 *
	 * @param object   $token
	 * @param int      $cbUserId
	 * @param string   $method
	 * @param int|null $id
	 * @param string   $action '' or 'test'
	 * @return ConfigboxApiResponse
	 * @throws ConfigboxApiResponseSent
	 */
	protected function handleMyWebhooks($token, $cbUserId, $method, $id, $action) {

		$accountRead = ConfigboxApiTokenHelper::scope(ConfigboxApiTokenHelper::AREA_ACCOUNT, ConfigboxApiTokenHelper::LEVEL_VIEW);
		$accountWrite = ConfigboxApiTokenHelper::scope(ConfigboxApiTokenHelper::AREA_ACCOUNT, ConfigboxApiTokenHelper::LEVEL_MANAGE);
		$partnerRead = ConfigboxApiTokenHelper::scope(ConfigboxApiTokenHelper::AREA_PARTNER, ConfigboxApiTokenHelper::LEVEL_VIEW);

		$this->authenticate(($method === 'GET') ? $accountRead : $accountWrite);

		if (!ConfigboxCustomerWebhooks::mayUse($cbUserId) && $method !== 'GET' && $method !== 'DELETE') {
			$this->refuse(403, 'WEBHOOKS_NOT_ALLOWED', 'This store does not let this account have webhooks at the moment.');
		}

		if ($id === null) {

			if ($method === 'GET') {
				$items = array();
				foreach (ConfigboxCustomerWebhooks::getFor($cbUserId) as $row) {
					$items[] = ConfigboxCustomerWebhooks::represent($row);
				}
				$response = ConfigboxApiResponse::ok(array('type' => 'webhook', 'items' => $items, 'events' => array_keys(ConfigboxCustomerWebhooks::getEvents(ConfigboxCustomerApiKeys::isPartnerPerson($cbUserId))), 'max' => ConfigboxCustomerWebhooks::getMax()));
				$response->addMeta('total', count($items));
				$response->addMeta('returned', count($items));
				return $response;
			}

			if ($method === 'POST') {
				$body = $this->getCommerceArguments();
				foreach (array_keys($body) as $key) {
					if (!in_array($key, array('url', 'events', 'name'), true)) {
						throw new KenedoValidationException('Unknown field "'.$key.'". A webhook takes: url, events, name.');
					}
				}
				$events = isset($body['events']) ? $body['events'] : array();
				if (is_string($events)) {
					$events = explode(',', $events);
				}
				$made = ConfigboxCustomerWebhooks::create($cbUserId, isset($body['url']) ? (string) $body['url'] : '', (array) $events,
					ConfigboxApiTokenHelper::hasScope($token, $partnerRead) && ConfigboxCustomerApiKeys::isPartnerPerson($cbUserId), isset($body['name']) ? (string) $body['name'] : '');
				// The secret, once: it is never returned again.
				return ConfigboxApiResponse::created(ConfigboxCustomerWebhooks::represent(ConfigboxCustomerWebhooks::getOne($made['id'], $cbUserId)) + array('secret' => $made['secret']));
			}

			return $this->methodNotAllowed($method, array('GET', 'POST'));
		}

		if (ConfigboxCustomerWebhooks::getOne($id, $cbUserId) === null) {
			throw new KenedoNotFoundException('There is no webhook with ID '.$id.' among yours.');
		}

		if ($action === 'test') {
			$this->assertMethod($method, array('POST'));
			$delivery = ConfigboxCustomerWebhooks::sendTest($id, $cbUserId);
			$deliveries = ConfigboxCustomerWebhooks::getLog($id);
			return ConfigboxApiResponse::ok(array('delivered' => ((string) $delivery['status'] === ConfigboxWebhookHelper::STATUS_OK), 'delivery' => $deliveries ? ConfigboxCustomerWebhooks::representDelivery($deliveries[0]) : null));
		}

		if ($method === 'GET') {
			return ConfigboxApiResponse::ok(ConfigboxCustomerWebhooks::represent(ConfigboxCustomerWebhooks::getOne($id, $cbUserId), true));
		}

		if ($method === 'PATCH') {
			$body = $this->getCommerceArguments();
			foreach (array_keys($body) as $key) {
				if (!in_array($key, array('events', 'name', 'status'), true)) {
					throw new KenedoValidationException('Unknown field "'.$key.'". A webhook can change: events, name, status (active or paused). The address cannot change - make a new webhook.');
				}
			}
			$events = isset($body['events']) ? (is_string($body['events']) ? explode(',', $body['events']) : (array) $body['events']) : null;
			ConfigboxCustomerWebhooks::updateFor($id, $cbUserId, $events, isset($body['name']) ? (string) $body['name'] : null);
			if (isset($body['status'])) {
				if (!in_array($body['status'], array('active', 'paused'), true)) {
					throw new KenedoValidationException('status is active or paused.');
				}
				if (!ConfigboxCustomerWebhooks::setActiveFor($id, $cbUserId, $body['status'] === 'active')) {
					$this->refuse(409, 'PAUSED_BY_STORE', 'The store paused this webhook; only the store can switch it on again.');
				}
			}
			return ConfigboxApiResponse::ok(ConfigboxCustomerWebhooks::represent(ConfigboxCustomerWebhooks::getOne($id, $cbUserId)));
		}

		if ($method === 'DELETE') {
			ConfigboxCustomerWebhooks::delete($id, $cbUserId);
			return ConfigboxApiResponse::ok(array('type' => 'webhook', 'id' => (int) $id, 'deleted' => true));
		}

		return $this->methodNotAllowed($method, array('GET', 'PATCH', 'DELETE'));
	}

	/**
	 * The JSON object a commerce write sends (camelCase, as the resource declares it).
	 *
	 * @return array
	 * @throws KenedoValidationException
	 */
	protected function getCommerceArguments() {

		$raw = $this->getRawBody();

		if (trim($raw) === '') {
			return array();
		}

		$decoded = json_decode($raw, true);

		if (json_last_error() !== JSON_ERROR_NONE || !is_array($decoded) || (count($decoded) && array_keys($decoded) === range(0, count($decoded) - 1))) {
			throw new KenedoValidationException('The request body must be a JSON object (application/json).');
		}

		return $decoded;
	}

	/**
	 * GET /cbx-api/v1/commerce - the resources this token may read, with what each offers.
	 *
	 * @return array
	 */
	protected function buildCommerceIndex() {

		$base = $this->getBaseUrl();
		$resources = array();

		foreach (ConfigboxApiResources::getResources() as $type => $resource) {

			$readScope = ConfigboxApiTokenHelper::scope($resource['area'], ConfigboxApiTokenHelper::LEVEL_VIEW);

			if ($this->token !== null && !ConfigboxApiTokenHelper::hasScope($this->token, $readScope)) {
				continue;
			}

			$resources[] = array(
				'type'          => $type,
				'label'         => $resource['label'],
				'description'   => $resource['description'],
				'collectionUrl' => $base.'/'.ConfigboxApiResources::PATH_PREFIX.'/'.$resource['path'],
				'schema'        => $base.'/schemas/resources/'.$type.'.json',
				'area'          => $resource['area'],
				'filters'       => array_keys(isset($resource['filters']) ? $resource['filters'] : array()),
				'writes'        => ConfigboxApiResourceActions::getWriteOperations($resource),
				'actions'       => array_keys(isset($resource['actions']) ? $resource['actions'] : array()),
			);
		}

		return array('resources' => $resources);
	}

	/**
	 * /cbx-api/v1/{entity}/{id} — read, change or delete one record.
	 *
	 * @param string $entity
	 * @param string $id
	 * @param string $method
	 * @return ConfigboxApiResponse
	 */
	protected function handleRecord($entity, $id, $method) {

		// A non-numeric id is refused here rather than being cast to 0 and reported as "no record
		// with id 0", which would be a confusing answer to a different question.
		if (!ctype_digit((string) $id)) {
			throw new KenedoValidationException('The id in the path must be a positive integer, not "'.$id.'".');
		}

		$id = (int) $id;

		if ($method === 'GET') {

			$this->authenticateForEntity($entity, ConfigboxApiTokenHelper::LEVEL_VIEW);

			$record = ConfigboxEntityApiHelper::getOne($entity, $id, $this->getLanguage());

			return ConfigboxApiResponse::ok(array(
				'entity' => $entity,
				'id'     => $id,
				'record' => $record,
			));
		}

		if ($method === 'PATCH') {

			$token = $this->authenticateForEntity($entity, ConfigboxApiTokenHelper::LEVEL_MANAGE);

			$model  = ConfigboxEntityApiHelper::getModelForEntity($entity);
			$fields = $this->getWriteFields($model);
			$this->authorizeCalculationBody($entity, $fields);
			$record = ConfigboxEntityApiHelper::update($entity, $id, $fields);

			return ConfigboxApiResponse::ok(array(
				'entity' => $entity,
				'id'     => $id,
				'record' => $record,
			));
		}

		if ($method === 'PUT') {
			// PUT means "replace the resource with this representation", and this API cannot honour
			// that: the storage pipeline fills unsupplied fields from the stored record, so a PUT
			// would behave exactly like a PATCH while promising something stronger. Saying so is
			// better than quietly doing the other thing.
			return $this->methodNotAllowed($method, array('GET', 'PATCH', 'DELETE'),
				'PUT is not supported because this API cannot replace a record wholesale. Use PATCH, which changes the fields you send and leaves the rest.');
		}

		if ($method === 'DELETE') {

			$this->authenticateForEntity($entity, ConfigboxApiTokenHelper::LEVEL_MANAGE);

			ConfigboxEntityApiHelper::delete($entity, $id);

			return ConfigboxApiResponse::ok(array(
				'entity'  => $entity,
				'id'      => $id,
				'deleted' => true,
			));
		}

		return $this->methodNotAllowed($method, array('GET', 'PATCH', 'DELETE'));
	}

	// ---------------------------------------------------------------------------------------------
	// Discovery
	// ---------------------------------------------------------------------------------------------

	/**
	 * What this store exposes: every entity, with the URLs that describe and address it.
	 *
	 * Generated from the live registry rather than written down, so it cannot claim an entity the
	 * API does not serve.
	 *
	 * @return array
	 */
	protected function buildIndex() {

		$base = $this->getBaseUrl();
		$entities = array();

		foreach (ConfigboxEntityApiHelper::getEntityModels() as $name => $entityModel) {

			// Only what this token may read. A discovery document that lists entities the caller will
			// be refused on is a map with roads that do not exist.
			$readScope = Cbx::get(EntityAreas::class)->getScope((string) $name, ConfigboxApiTokenHelper::LEVEL_VIEW, $entityModel);

			if ($this->token !== null && !ConfigboxApiTokenHelper::hasScope($this->token, $readScope)) {
				continue;
			}

			$entities[] = array(
				'entity'       => $name,
				'collectionUrl' => $base.'/'.$name,
				'readSchema'   => $base.'/schemas/read/'.$name.'.json',
				'listSchema'   => $base.'/schemas/list/'.$name.'.json',
				'writeSchema'  => $base.'/schemas/write/'.$name.'.json',
			);
		}

		return array(
			'api'       => 'ConfigBox REST API',
			'version'   => 'v1',
			'openapi'   => $base.'/openapi.json',
			'docs'      => $base.'/docs',
			'postman'   => $base.'/postman.json',
			'languages' => KenedoLanguageHelper::getActiveLanguageTags(),
			'entities'  => $entities,

			// The commerce resources - quotes, orders, companies, requests - in their canonical
			// representation (the one the webhooks carry). Listed at their own index.
			'commerce'  => $base.'/'.ConfigboxApiResources::PATH_PREFIX,

			// Pictures and 3D models of a configuration, made by the store's renderers.
			'visualizations' => $base.'/visualizations',

			// Advertised here because a client pointed at the API root is exactly the client that
			// needs to find it. It is not a REST resource and has no schema URLs - it is the Model
			// Context Protocol over the same authentication - so it travels as its own object rather
			// than being squeezed into the entity list.
			'mcp'       => array(
				'url'       => $base.'/mcp',
				'transport' => 'streamable-http',
				'protocol'  => 'JSON-RPC 2.0 (Model Context Protocol)',
				'method'    => 'POST',
				'auth'      => 'The same bearer token as the rest of this API. The token\'s scopes decide which tools it may call.',
				'note'      => 'Send one JSON-RPC message per request; batches are refused. Start with the "initialize" method, then "tools/list".',
			),
		);
	}

	/**
	 * Serves one committed JSON Schema, by the same path its `$id` implies.
	 *
	 * Read from disk rather than regenerated per request: the committed artifact IS the contract, and
	 * a schema rebuilt on the fly could differ from the one a client validated against at build time.
	 *
	 * @param string[] $segments The full path segments, starting with 'schemas'
	 * @return array
	 * @throws KenedoNotFoundException|KenedoValidationException
	 */
	protected function readSchema(array $segments) {

		$kind   = isset($segments[1]) ? $segments[1] : '';
		$entity = isset($segments[2]) ? $segments[2] : '';

		if (!in_array($kind, array('read', 'write', 'list', 'resources', 'visualization'), true)) {
			throw new KenedoNotFoundException('Schemas live at /cbx-api/v1/schemas/read/{entity}.json, /cbx-api/v1/schemas/list/{entity}.json, /cbx-api/v1/schemas/write/{entity}.json, /cbx-api/v1/schemas/resources/{type}.json and /cbx-api/v1/schemas/visualization/{request|response}.json.');
		}

		// The '.json' is optional in the request, because the site's SEF suffix handling and a
		// caller's habits both vary. It is part of the canonical URL because it is part of the $id.
		if (substr($entity, -5) === '.json') {
			$entity = substr($entity, 0, -5);
		}

		// A commerce resource's representation - its own registry, its own folder.
		if ($kind === 'resources') {
			if (!in_array($entity, ConfigboxApiResources::getTypes(), true)) {
				throw new KenedoNotFoundException('No schema for commerce resource "'.$entity.'". See /cbx-api/v1/commerce for the ones that exist.');
			}
			$entity = ConfigboxApiResources::getTypes()[array_search($entity, ConfigboxApiResources::getTypes(), true)];
		}
		elseif ($kind === 'visualization') {
			if (!isset(ConfigboxVisualizationSchemas::getDocuments()[$entity])) {
				throw new KenedoNotFoundException('No visualization schema "'.$entity.'". There are request and response.');
			}
		}
		elseif (!in_array($entity, ConfigboxEntityApiHelper::getEntityNames(), true)) {
			throw new KenedoNotFoundException('No schema for entity "'.$entity.'". See /cbx-api/v1/ for the ones that exist.');
		}

		// Resolved through the registries above, so a caller cannot reach a path of its own choosing:
		// the name is never concatenated into a filename before it has been matched.

		$file = KenedoPlatform::p()->getComponentDir('com_configbox').'/generated/schemas/'.$kind.'/'.$entity.'.json';

		if (!is_file($file)) {
			throw KenedoSystemException::logged('The committed schema file is missing: '.$file.'. Run "'.ConfigboxCliHelper::getCliInvocation('configbox:generate-types').'" and commit the result.');
		}

		$schema = json_decode(file_get_contents($file), true);

		if (!is_array($schema)) {
			throw KenedoSystemException::logged('The committed schema file is not readable JSON: '.$file);
		}

		return $schema;
	}

	// ---------------------------------------------------------------------------------------------
	// MCP over HTTP
	// ---------------------------------------------------------------------------------------------

	/**
	 * POST /cbx-api/mcp - the Model Context Protocol, over HTTP, for a remote AI client.
	 *
	 * THIS METHOD IS DELIBERATELY THIN, AND THAT IS THE WHOLE DESIGN. Everything an MCP client asks
	 * for - initialize, tools/list, tools/call, ping - is answered by ConfigboxMcpHelper::handleMessage(),
	 * the SAME call the stdio loop makes for the SAME message, dispatched through the SAME
	 * executeTool(). There is no second protocol implementation, no second tool registry and no second
	 * set of schemas, so the HTTP surface cannot drift from the CLI one: a tool added for one is
	 * present in the other before anybody writes a line of transport code.
	 *
	 * What is genuinely transport-specific, and therefore all that lives here:
	 *
	 *   1. WHO IS CALLING. On the server it is the key in CBX_KEY. Over HTTP the question has to be asked
	 *      and answered before any tool runs, so this authenticates a bearer token exactly as every
	 *      other endpoint on this controller does, and then hands the token's OWN scopes to the MCP
	 *      helper as the grant for this request. A token minted `read` gets a read-only tool list and
	 *      a refusal if it calls a write tool by name anyway.
	 *   2. THE ENVELOPE. JSON-RPC has its own response contract - `jsonrpc`, `id`, `result`/`error` at
	 *      the root - and a client that speaks it cannot read ours. So this answers BARE, like the
	 *      OpenAPI and JSON Schema endpoints and for the same reason: the document IS the resource.
	 *      Transport-level failures (no token, bad method) still answer problem+json, because those
	 *      happen before there is a JSON-RPC conversation to have.
	 *   3. NOTIFICATIONS. A JSON-RPC message with no `id` gets no reply, which over HTTP is 202 with
	 *      an empty body rather than a response object.
	 *
	 * GET is 405 rather than an SSE stream: this server sends nothing the client did not ask for, and
	 * MCP's streamable-HTTP transport allows exactly that answer for a server offering no stream.
	 *
	 * @param string $method The HTTP method.
	 * @return void  Always sends; never returns a ConfigboxApiResponse.
	 * @throws ConfigboxApiResponseSent
	 */
	protected function handleMcp($method) {

		$this->assertMethod($method, array('POST'));

		// This is the OAuth-protected resource. A 401 from here must point a client at its Protected
		// Resource Metadata (RFC 9728 §5.1) so it can find the authorization server and start the flow
		// without being told out of band. Set before authentication, because authenticateAnyScope()
		// is what answers 401 when no/!bad token is presented.
		$this->resourceMetadataUrl = ConfigboxOauthHelper::getPrMetadataUrl();

		// Any valid token may open an MCP conversation - initialize and tools/list have to work for a
		// client to discover what its token can do. WHAT it can then do is decided per tool, by the
		// scopes handed over below. Requiring a fixed scope here instead would mean an admin-only
		// token could not so much as introduce itself.
		// THE CATALOGUE WITHOUT A TOKEN. A store that opened its catalogue to everybody answers the
		// read tools for a caller that sends no Authorization header at all: the shared public user,
		// public prices, read-only, and counted per address. A caller that DOES send a header is
		// never downgraded to this - a bad token stays a 401, or a client would not learn its token
		// had stopped working.
		if ($this->getBearerToken() === ''
			&& ConfigboxStorefrontCatalogHelper::isPublicCatalogEnabled()
			&& ConfigboxStorefrontMcpHelper::isEnabled()
			&& ConfigboxStorefrontMcpHelper::allowsAnonymous()) {

			$this->limitMcp('mcp_public', '');

			ConfigboxMcpHelper::setGrantedScopes(array(ConfigboxApiTokenHelper::scope(ConfigboxApiTokenHelper::AREA_SHOP, ConfigboxApiTokenHelper::LEVEL_VIEW)));
			ConfigboxMcpHelper::setCaller('anonymous');
			ConfigboxMcpHelper::setStorefrontContext(ConfigboxApiTokenHelper::getPublicUserId(), false, 0);
			ConfigboxCommerce2Mandate::setConnectionLimit(null);
			ConfigboxMcpHelper::setLocalFilesystemTrust(false);

			$this->answerMcp();
		}

		// A customer key may use the storefront tools its scopes open - nothing else is offered to a
		// storefront grant (ConfigboxMcpHelper::hasGrant()).
		$this->customerKeyAllowed = true;
		$token = $this->authenticateAnyScope();

		// Counted per CONNECTION, not per access token. A machine client gets a new token whenever it
		// asks and a connected assistant every hour; counted per token id, fetching a new token was a
		// way to start a new count. The connection is the client and the customer it acts for - see
		// ConfigboxApiTokenHelper::getConnectionKey(). A hand-minted token is its own connection.
		$connectionKey = ConfigboxApiTokenHelper::getConnectionKey($token);

		$this->limitMcp('mcp_token', $connectionKey);

		$refusal = $this->openAgentConnection($token);

		if ($refusal !== null) {
			$this->refuse($refusal[0], $refusal[1], $refusal[2]);
		}

		$this->answerMcp();

	}

	/**
	 * THE FRONT DOOR OF EVERY AGENT CONNECTION: what a token may do, as whom it shops, whether that
	 * account may use an agent at all, and what the connection may order by itself. Shared by the MCP
	 * endpoint and the agent commerce protocols (ACP, UCP - ConfigboxControllerAgentcommerce), so an
	 * agent cannot reach a customer's account through one door with fewer checks than the other.
	 *
	 * @param object $token The verified token row
	 * @return array|null Null when the connection is open; else [status, code, message] to refuse with.
	 */
	protected function openAgentConnection($token) {

		$connectionKey = ConfigboxApiTokenHelper::getConnectionKey($token);

		// AUDIENCE BINDING (RFC 8707 / MCP security). An OAuth-minted token carries the resource it was
		// issued FOR; the resource server must refuse it if that is not itself, or a token phished for
		// another audience could be replayed here (the confused-deputy / token-passthrough attack). A
		// store-provisioned token (CLI/admin) has no audience and is a trusted local credential, so it
		// is accepted - it was never obtained through the delegated OAuth flow.
		$audience = ConfigboxApiTokenHelper::getAudience($token);
		if ($audience !== '' && !ConfigboxOauthHelper::validateResource($audience)) {
			return array(401, 'INVALID_TOKEN', 'This token was issued for a different resource and cannot be used here.');
		}

		// The grant for this request. This is the authorization handover: from here on the MCP helper
		// enforces the token's scopes on every tool, in the same table the CLI server uses.
		ConfigboxMcpHelper::setGrantedScopes(ConfigboxApiTokenHelper::getScopes($token));
		ConfigboxMcpHelper::setCaller('token #' . (int) $token->id . ' "' . $token->name . '"');

		// WHO THIS CONNECTION SHOPS AS. A storefront token names a customer (cb_user_id); every
		// storefront tool call then runs as that customer, so pricing follows their group. An unbound
		// storefront token is the anonymous public tier, which acts as the shared public user and is
		// read-only. A back-office token holds no storefront scope, so this context is never consulted.
		$boundUser = ConfigboxApiTokenHelper::getBoundUserId($token);
		ConfigboxMcpHelper::setStorefrontContext(
			$boundUser > 0 ? $boundUser : ConfigboxApiTokenHelper::getPublicUserId(),
			$boundUser > 0,
			// Which token is acting, so the customer's activity log can name the assistant.
			(int) $token->id,
			// And which connection - what an idempotency key belongs to.
			$connectionKey
		);

		// MAY THIS ACCOUNT USE AN AGENT AT ALL (ConfigboxAgentAccess - the store's mode and the account's
		// own field). Asked on every call, so taking the permission away stops the agent at once - and
		// the connection is NOT ended: the same token works again as soon as the account is enabled.
		// 403, not 401: the token is fine, so a client must not throw it away and start a new sign-in.
		// (Where the store switched assistants off altogether the storefront tools say so themselves.)
		if ($boundUser > 0 && ConfigboxAgentAccess::isSwitchedOn() && !ConfigboxAgentAccess::mayUseAgents($boundUser)) {
			return array(403, 'AGENT_USE_NOT_ENABLED', ConfigboxAgentAccess::getRefusal($boundUser));
		}

		// What this connection may order by itself. Above it an order is parked for a person to approve.
		// The figure on the token and what the customer set for the connection afterwards - the lower counts.
		if ($boundUser > 0) {
			ConfigboxAgentAccess::setActingAgent($token);

			// What the customer lets this agent do (ConfigboxAgentPermission): the call runs with the
			// token's scopes cut to that level - which also keeps tools/list to what it may call.
			$permission = ConfigboxAgentPermission::getActing();
			if ($permission !== null) {
				ConfigboxMcpHelper::setGrantedScopes(ConfigboxAgentPermission::narrowScopes(ConfigboxApiTokenHelper::getScopes($token), $permission['level']));
			}

			$limits = ConfigboxAgentAccess::getEffectiveLimits($token);
			ConfigboxCommerce2Mandate::setConnectionLimit($limits['perOrder']);
			ConfigboxCommerce2Mandate::setConnectionMonthLimit($limits['perMonth']);
		}
		else {
			ConfigboxCommerce2Mandate::setConnectionLimit(isset($token->order_limit_net) ? $token->order_limit_net : null);
		}

		// And the part scopes do NOT cover. The product-transfer tools take a filesystem path, which no
		// entity whitelist constrains because it never reaches a model. A bearer token is not a shell,
		// so an HTTP caller may name a file inside the transfer directory and nothing else - see
		// ConfigboxMcpHelper::resolveTransferPath(). stdio keeps its arbitrary paths, because there the
		// caller could write the file itself anyway.
		ConfigboxMcpHelper::setLocalFilesystemTrust(false);

		return null;
	}

	/**
	 * Counts one MCP request against a limit and ends it with 429 when the limit is used up.
	 *
	 * @param string $name    The limit, see ConfigboxRateLimitHelper::DEFAULTS.
	 * @param string $subject Who is counted. Empty = the caller's address.
	 * @return void
	 * @throws ConfigboxApiResponseSent
	 */
	protected function limitMcp($name, $subject) {

		$limit = ConfigboxRateLimitHelper::hit($name, $subject);

		if ($limit['limit'] > 0) {
			KenedoPlatform::p()->setResponseHeader('RateLimit-Limit', (string) $limit['limit']);
			KenedoPlatform::p()->setResponseHeader('RateLimit-Remaining', (string) $limit['remaining']);
		}

		if (!$limit['allowed']) {
			KenedoPlatform::p()->setResponseHeader('Retry-After', (string) $limit['retryAfter']);
			$this->refuse(429, 'RATE_LIMITED', 'Too many requests. Try again in '.$limit['retryAfter'].' seconds.');
		}
	}

	/**
	 * Reads the JSON-RPC message of an MCP request whose caller is established, and answers it.
	 *
	 * @return void
	 * @throws ConfigboxApiResponseSent Always - the response is written here.
	 */
	protected function answerMcp() {

		$raw = $this->getRawBody();

		$message = json_decode($raw, true);

		if (!is_array($message)) {
			$this->sendJsonRpc(array(
				'jsonrpc' => '2.0',
				'id'      => null,
				'error'   => array('code' => -32700, 'message' => 'Parse error: the request body is not a JSON object.'),
			));
		}

		// JSON-RPC batching. MCP removed it in revision 2025-06-18, and answering a batch here would
		// mean guessing which revision the caller thinks it is speaking. Refused by name instead, so
		// a client that sends one is told why rather than having its first message ignored.
		if (array_key_exists(0, $message)) {
			$this->sendJsonRpc(array(
				'jsonrpc' => '2.0',
				'id'      => null,
				'error'   => array('code' => -32600, 'message' => 'Batched requests are not supported. Send one JSON-RPC message per request.'),
			));
		}

		// The stateless revisions (2026-07-28 on) name the revision twice, in the body and in a
		// header, and the two have to agree.
		$headerVersion = isset($_SERVER['HTTP_MCP_PROTOCOL_VERSION']) ? trim((string) $_SERVER['HTTP_MCP_PROTOCOL_VERSION']) : '';
		$bodyVersion = isset($message['params']['_meta'][ConfigboxMcpHelper::META_PROTOCOL_VERSION]) ? (string) $message['params']['_meta'][ConfigboxMcpHelper::META_PROTOCOL_VERSION] : '';

		if ($headerVersion !== '' && $bodyVersion !== '' && $headerVersion !== $bodyVersion) {
			$this->sendJsonRpc(array(
				'jsonrpc' => '2.0',
				'id'      => isset($message['id']) ? $message['id'] : null,
				'error'   => array('code' => -32020, 'message' => 'Header mismatch: MCP-Protocol-Version says "'.$headerVersion.'", the request body says "'.$bodyVersion.'".'),
			), 400);
		}

		$response = ConfigboxMcpHelper::handleMessage($message, ConfigboxMcpHelper::dispatchInProcess());

		// A notification. Nothing to say, and saying nothing is the protocol's requirement, not an
		// omission.
		if ($response === null) {
			KenedoPlatform::p()->setResponseStatus(202);
			throw new ConfigboxApiResponseSent();
		}

		// A tool the token's scope does not cover: 403 with a challenge naming the scope (RFC 6750
		// §3.1, and the step-up rule of the MCP authorization section). The token is fine - a 401
		// would send the client off to authorize from scratch - and the body still carries the tool
		// error for whoever reads prose.
		if ((int) ConfigboxMcpHelper::$httpStatus === 403 && ConfigboxMcpHelper::$insufficientScope !== null) {
			KenedoPlatform::p()->setResponseHeader('WWW-Authenticate', $this->getInsufficientScopeChallenge(ConfigboxMcpHelper::$insufficientScope));
		}

		$this->sendJsonRpc($response, ConfigboxMcpHelper::$httpStatus);

	}

	/**
	 * The `WWW-Authenticate` value for a request whose token is valid but does not carry the scope.
	 *
	 * @param string $scope The scope that would have covered it; '' when there is no single one.
	 * @return string
	 */
	protected function getInsufficientScopeChallenge($scope) {

		$challenge = 'Bearer realm="ConfigBox API", error="insufficient_scope"';

		if ((string) $scope !== '') {
			$challenge .= ', scope="'.$scope.'"';
		}

		if ($this->resourceMetadataUrl !== null) {
			$challenge .= ', resource_metadata="'.$this->resourceMetadataUrl.'"';
		}

		return $challenge;
	}

	/**
	 * Sends one JSON-RPC message as the whole response body, bare.
	 *
	 * @param array $message
	 * @return void
	 * @throws ConfigboxApiResponseSent
	 */
	protected function sendJsonRpc(array $message, $status = 200) {

		// 200 even for a JSON-RPC error object: the HTTP request succeeded and its answer is a
		// well-formed JSON-RPC response. A client's transport layer must not retry a tool error as if
		// the connection had failed.
		// The exceptions are the stateless revisions' own: 400 for a revision this server does not
		// speak, 404 for a method it does not have. Both still carry a JSON-RPC error body.
		KenedoPlatform::p()->setResponseStatus((int) $status);
		KenedoPlatform::p()->setDocumentMimeType('application/json');

		echo json_encode($message, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);

		throw new ConfigboxApiResponseSent();
	}

	// ---------------------------------------------------------------------------------------------
	// Authentication
	// ---------------------------------------------------------------------------------------------

	/**
	 * Requires a valid bearer token carrying the given scope.
	 *
	 * Every endpoint but the API's own description is authenticated. The description (openapi.json,
	 * postman.json, the schemas and /docs) is public - see route(): it describes fields and endpoints,
	 * the same for every caller, never data. The discovery index (/) needs a token and lists only what
	 * that token may read.
	 *
	 * A missing token and a bad one both answer 401 with the same body. Distinguishing them tells a
	 * prober which half of a guess was right.
	 *
	 * @param string $scope ConfigboxApiTokenHelper::SCOPE_*
	 * @return object The token row, for anything that wants to know who called
	 * @throws ConfigboxApiResponseSent
	 */
	protected function authenticate($scope) {

		$token = $this->authenticateAnyScope();

		if (!ConfigboxApiTokenHelper::hasScope($token, $scope)) {
			// 403, not 401: the caller IS authenticated, and repeating the request with the same
			// credentials will never help. That distinction is what a client's retry logic reads.
			KenedoPlatform::p()->setResponseHeader('WWW-Authenticate', $this->getInsufficientScopeChallenge($scope));
			$this->refuse(403, 'INSUFFICIENT_SCOPE', 'This key does not hold the permission "'.$scope.'".');
		}

		$this->assertAreaLicensed($scope);

		return $token;
	}

	/**
	 * Requires the scope that reading or writing one entity needs: its AREA, at that level.
	 *
	 * The entity's area comes from the same map the MCP tools read
	 * (ConfigboxApiTokenHelper::getAreaForEntity()), so a token means the same thing on both
	 * surfaces. An unknown entity asks for a key of the store only and is answered 404 by the shared layer.
	 *
	 * @param string $entity
	 * @param string $level ConfigboxApiTokenHelper::LEVEL_VIEW or LEVEL_MANAGE
	 * @return object The token row
	 * @throws ConfigboxApiResponseSent
	 */
	protected function authenticateForEntity($entity, $level) {

		try {
			$model = ConfigboxEntityApiHelper::getModelForEntity($entity);
		}
		catch (Throwable $e) {
			return $this->authenticate(ConfigboxApiTokenHelper::scope(TokenScopes::AREA_LISTS, TokenScopes::LEVEL_VIEW));
		}

		if (Cbx::get(EntityAreas::class)->getOf((string) $entity, $model) === EntityAreas::UNDECLARED) {
			$this->authenticate(ConfigboxApiTokenHelper::scope(TokenScopes::AREA_LISTS, TokenScopes::LEVEL_VIEW));
			$this->refuse(403, 'INSUFFICIENT_SCOPE', 'No key opens "'.$entity.'", because its model does not say which area it belongs to. A model names its area with getApiArea().');
		}

		return $this->authenticate(Cbx::get(EntityAreas::class)->getScope((string) $entity, $level, $model));
	}

	/**
	 * Requires what a change of a Commerce resource needs, before anything about the record is looked at.
	 *
	 * @param string $type
	 * @param string $change    create, update, delete or an action
	 * @param array  $arguments What is sent with it
	 * @throws ConfigboxApiResponseSent
	 */
	protected function authenticateForChange($type, $change, array $arguments) {
		foreach (ConfigboxApiResources::getPermissionsFor($type, $change, $arguments) as $permission) {
			$this->authenticate($permission);
		}
	}

	/**
	 * Rule 4 of the scope vocabulary for the calculation entity's `body`: a CODE body is PHP the
	 * engine evaluates and needs `code:manage` on top of `catalog:manage` - 403 naming the scope, before
	 * anything is stored.
	 *
	 * @param string $entity
	 * @param array  $fields The write's fields
	 * @throws ConfigboxApiResponseSent
	 */
	protected function authorizeCalculationBody($entity, array $fields) {

		$codeScope = ConfigboxApiTokenHelper::scope(ConfigboxApiTokenHelper::AREA_CODE, ConfigboxApiTokenHelper::LEVEL_MANAGE);

		if ($entity !== 'calculation' || !isset($fields['body']) || !is_array($fields['body'])) {
			return;
		}

		if (array_key_exists('code', $fields['body'])) {
			$this->authenticate($codeScope);
		}
	}

	/**
	 * Requires a valid bearer token, without requiring any PARTICULAR scope.
	 *
	 * Split out of authenticate() for the MCP endpoint, which cannot name one scope up front: which
	 * scope a request needs depends on the tool it eventually calls, and a client must be able to
	 * initialize and list tools before it knows what it may do. It is the caller's job to enforce a
	 * scope after this returns - MCP does it per tool, in ConfigboxMcpHelper.
	 *
	 * A token still has to carry at least one scope to exist at all (mint() refuses otherwise), so
	 * this is never a way to hold a credential that grants nothing.
	 *
	 * @return object The token row
	 * @throws ConfigboxApiResponseSent
	 */
	protected function authenticateAnyScope() {

		$presented = $this->getBearerToken();

		if ($presented === '') {
			// TELL THE CALLER SOMETHING IT CAN ACT ON. On the OAuth-protected endpoint that is the
			// discovery URL, not a shell command: the caller is an AI agent or an MCP client, which can
			// register and authorize itself but cannot run anything on this server. This message used to
			// say only "mint one with <cli invocation>", and a real agent read it, concluded it needed a
			// human to run a CLI command, and stopped - with the OAuth pointer sitting unread in the
			// WWW-Authenticate header the whole time. The header stays (it is the machine-readable
			// contract); this is the same information for whoever reads prose.
			if ($this->resourceMetadataUrl !== null) {
				$this->refuse(401, 'AUTHENTICATION_REQUIRED',
					'This endpoint is protected by OAuth 2.1 and you can authorize yourself: fetch "'.$this->resourceMetadataUrl.'" '
					.'(also named in the WWW-Authenticate header) to find this store\'s authorization server, register as a client, '
					.'send the customer through the authorization flow, then call again with "Authorization: Bearer <access token>". '
					.'A store operator can alternatively issue a token directly with "'.ConfigboxCliHelper::getCliInvocation('cbx:key:create').'".');
			}

			$this->refuse(401, 'AUTHENTICATION_REQUIRED', 'This endpoint needs a bearer token. Send "Authorization: Bearer <token>". Mint one with "'.ConfigboxCliHelper::getCliInvocation('cbx:key:create').'".');
		}

		$token = ConfigboxApiTokenHelper::verify($presented);

		if ($token === null) {
			// Deliberately one message for malformed, unknown, wrong, revoked and expired - saying which
			// tells a prober things it should not learn. What it CAN say is what to do next, and on the
			// OAuth endpoint that is "authorize again" rather than "check your typing": the overwhelmingly
			// likely cause there is an access token that simply aged out, which a client fixes itself.
			if ($this->resourceMetadataUrl !== null) {
				$this->refuse(401, 'AUTHENTICATION_FAILED',
					'That token is not valid - it may have expired, been turned off by the customer, or been issued for another store. '
					.'Keys made before CBX 4.2 have ended. '
					.'Refresh it, or authorize again starting from "'.$this->resourceMetadataUrl.'".');
			}

			$this->refuse(401, 'AUTHENTICATION_FAILED', 'That key is not valid. It may be mistyped, revoked or expired. Keys made before CBX 4.2 have ended: whoever used one makes a new one in the back office under Keys, a customer in their account.');
		}

		// A system access that lists the addresses its system calls from (ConfigboxMachineAccess): every
		// call is checked, not only the one that fetched the token.
		if (!empty($token->client_id) && !ConfigboxMachineAccess::isAddressAllowed((string) $token->client_id)) {
			$this->refuse(403, 'ADDRESS_NOT_ALLOWED', 'This system is accepted only from the addresses its company listed for it.');
		}

		// A key a customer or a sales partner's person issued themselves: only where the route allows it,
		// only from its addresses, only while the account may use the API, and counted per key.
		if (ConfigboxCustomerApiKeys::isCustomerKey($token)) {

			if (!$this->customerKeyAllowed) {
				$this->refuse(403, 'CUSTOMER_KEY_NOT_ALLOWED', 'This is a customer API key. It works on /cbx-api/v1/my and the MCP endpoint only.');
			}

			$refusal = ConfigboxCustomerApiKeys::checkRequest($token, ConfigboxRateLimitHelper::getClientAddress());

			if ($refusal) {
				$this->refuse($refusal[0], $refusal[1], $refusal[2]);
			}

			$limit = ConfigboxRateLimitHelper::hit('customer_key', 'key:'.(int) $token->id);

			if ($limit['limit'] > 0) {
				KenedoPlatform::p()->setResponseHeader('RateLimit-Limit', (string) $limit['limit']);
				KenedoPlatform::p()->setResponseHeader('RateLimit-Remaining', (string) $limit['remaining']);
			}

			if (!$limit['allowed']) {
				KenedoPlatform::p()->setResponseHeader('Retry-After', (string) $limit['retryAfter']);
				$this->refuse(429, 'RATE_LIMITED', 'Too many requests. Try again in '.$limit['retryAfter'].' seconds.');
			}
		}

		// THE `ai` ADD-ON (spec §3.4, §5): the store's REST API and every MCP server are part of it.
		// After authentication, so the answer depends on who calls - see refuseUnlicensedCaller().
		if (!ConfigboxLicense::has(ConfigboxLicense::ADDON_AI)) {
			$this->refuseUnlicensedCaller($token);
		}

		ConfigboxApiTokenHelper::touch($token->id);

		// From here on the request acts as the key: what asks for a permission deeper down is answered for it
		$actor = Cbx::get(KeyRights::class)->getActor(new Row(get_object_vars($token)));
		if ($actor !== null) {
			Cbx::get(CurrentActor::class)->actAs($actor);
		}

		// Remembered for buildIndex(), which lists only what this token may read.
		$this->token = $token;

		return $token;
	}

	/**
	 * The answer to a caller while the store's licence lacks `ai`. Store-side callers (store keys,
	 * back-office tokens) get 403 ADDON_REQUIRED; customer-side callers (customer keys, customers'
	 * agents, purchasing systems) never hear about the store's licence - they get the answer they get
	 * when the store has switched the API or agents off. Keys are not revoked: they work again when
	 * the add-on returns.
	 *
	 * @param object $token
	 * @return void
	 * @throws ConfigboxApiResponseSent
	 */
	protected function refuseUnlicensedCaller($token) {

		if (self::isCustomerSideToken($token)) {
			if ($this->resourceMetadataUrl !== null) {
				$this->refuse(403, 'AGENT_USE_NOT_ENABLED', 'This store does not take connections from AI agents at the moment.');
			}
			$this->refuse(403, 'API_ACCESS_NOT_ENABLED', 'API access is off at this store.');
		}

		$this->refuseAddon(ConfigboxLicense::ADDON_AI);
	}

	/**
	 * @param object $token
	 * @return bool Whether the token acts for a customer, a sales partner's person or a company's system
	 */
	protected static function isCustomerSideToken($token) {
		return ConfigboxCustomerApiKeys::isCustomerKey($token)
			|| ConfigboxApiTokenHelper::getBoundUserId($token) > 0
			|| !empty($token->client_id)
			|| ConfigboxApiTokenHelper::grantIsStorefront(ConfigboxApiTokenHelper::getScopes($token));
	}

	/**
	 * 403 ADDON_REQUIRED, problem+json (spec §7.9).
	 *
	 * @param string $addon
	 * @return void
	 * @throws ConfigboxApiResponseSent
	 */
	protected function refuseAddon($addon) {
		ConfigboxApiResponse::addonRequired($addon)->send();
		throw new ConfigboxApiResponseSent();
	}

	/**
	 * The public description endpoints without `ai`: the documents answer ADDON_REQUIRED, the Swagger
	 * page a neutral note - anyone can open it, so it names no add-on.
	 *
	 * @param string[] $segments
	 * @return void
	 * @throws ConfigboxApiResponseSent
	 */
	protected function assertDescriptionLicensed(array $segments) {

		if (!$segments || ConfigboxLicense::has(ConfigboxLicense::ADDON_AI)) {
			return;
		}

		if ($segments[0] === 'docs' && (count($segments) === 1 || (count($segments) === 2 && $segments[1] === 'webhooks'))) {
			$title = KText::_('LICENCE_API_DOCS_OFF', 'The API of this shop is not switched on.');
			$this->sendHtml('<!DOCTYPE html><html><head><meta charset="utf-8"><title>'.hsc($title).'</title></head><body><p class="cbx-api-off">'.hsc($title).'</p></body></html>');
		}

		if (in_array($segments[0], array('openapi.json', 'openapi', 'postman.json', 'postman', 'schemas', 'docs'), true)) {
			$this->refuseAddon(ConfigboxLicense::ADDON_AI);
		}
	}

	/**
	 * An API area that needs a second add-on on top of `ai`: materials needs `bom`, partner `portal`.
	 *
	 * @param string $scope e.g. materials:view
	 * @return void
	 * @throws ConfigboxApiResponseSent
	 */
	protected function assertAreaLicensed($scope) {

		$parsed = ConfigboxApiTokenHelper::parseScope($scope);
		$addon = ($parsed !== null) ? ConfigboxApiTokenHelper::getAreaAddon($parsed[0]) : '';

		if ($addon !== '' && !ConfigboxLicense::has($addon)) {
			// For 90 days after the add-on ended its area may still be READ (spec §6.1, D5).
			if ($this->getMethod() === 'GET' && ConfigboxLicense::mayExport($addon)) {
				return;
			}
			$this->refuseAddon($addon);
		}
	}

	/**
	 * The token that authenticated this request, once one has. Set by authenticateAnyScope().
	 *
	 * @var object|null
	 */
	protected $token = null;

	/**
	 * The presented bearer token, or ''.
	 *
	 * Read from BOTH `HTTP_AUTHORIZATION` and `REDIRECT_HTTP_AUTHORIZATION`, and from
	 * apache_request_headers() as a last resort. This is not defensive padding: Apache does not pass
	 * the Authorization header to PHP unless `CGIPassAuth` is on or a rewrite copies it, and where a
	 * rewrite does it the value lands under the REDIRECT_ prefix instead. A surface that reads only
	 * the first name works on nginx and mysteriously refuses every token on a stock Apache.
	 *
	 * @return string
	 */
	protected function getBearerToken() {

		$header = '';

		foreach (array('HTTP_AUTHORIZATION', 'REDIRECT_HTTP_AUTHORIZATION') as $key) {
			if (!empty($_SERVER[$key])) {
				$header = (string) $_SERVER[$key];
				break;
			}
		}

		if ($header === '' && function_exists('apache_request_headers')) {
			foreach ((array) apache_request_headers() as $name => $value) {
				if (strcasecmp($name, 'Authorization') === 0) {
					$header = (string) $value;
					break;
				}
			}
		}

		if ($header === '') {
			// An access's API key (Power Automate and other connectors that cannot fetch a token):
			// the same kind of token, sent in a header of its own.
			return isset($_SERVER['HTTP_X_CBX_API_KEY']) ? trim((string) $_SERVER['HTTP_X_CBX_API_KEY']) : '';
		}

		// RFC 6750 §2.1: "Bearer" then one space then the token. The scheme is case-insensitive.
		if (strcasecmp(substr($header, 0, 7), 'Bearer ') !== 0) {
			return '';
		}

		return trim(substr($header, 7));
	}

	// ---------------------------------------------------------------------------------------------
	// Request reading
	// ---------------------------------------------------------------------------------------------

	/**
	 * The HTTP method, upper-cased.
	 *
	 * `X-HTTP-Method-Override` is honoured for the write verbs, because some corporate proxies and a
	 * few older clients cannot send PATCH or DELETE at all. It can only ever be read from a POST -
	 * allowing it to turn a GET into a DELETE would let a link, an image tag or a prefetch delete a
	 * record.
	 *
	 * @return string
	 */
	protected function getMethod() {

		$method = isset($_SERVER['REQUEST_METHOD']) ? strtoupper($_SERVER['REQUEST_METHOD']) : 'GET';

		if ($method === 'POST' && !empty($_SERVER['HTTP_X_HTTP_METHOD_OVERRIDE'])) {

			$override = strtoupper(trim((string) $_SERVER['HTTP_X_HTTP_METHOD_OVERRIDE']));

			if (in_array($override, array('PATCH', 'DELETE', 'PUT'), true)) {
				return $override;
			}
		}

		return $method;
	}

	/**
	 * The resource path, as given.
	 *
	 * @return string
	 */
	protected function getPath() {
		return trim((string) KRequest::getVar(self::PATH_VAR, ''), '/');
	}

	/**
	 * The resource path split into segments, with empties removed.
	 *
	 * @return string[]
	 */
	protected function getPathSegments() {

		$path = $this->getPath();

		if ($path === '') {
			return array();
		}

		return array_values(array_filter(explode('/', $path), function ($segment) {
			return $segment !== '';
		}));
	}

	/**
	 * The fields a write request carries, flattened into the flat keys the properties read.
	 *
	 * KRequest CANNOT BE USED FOR THIS. Its `$from='METHOD'` default reads `$_GET` or `$_POST` off
	 * REQUEST_METHOD, and PHP populates `$_POST` for neither PATCH nor DELETE - nor for a POST whose
	 * content type is application/json. So the body is read from php://input and decoded here.
	 *
	 * THE CONTENT TYPE DECIDES, not whether the body happens to be empty. An earlier version fell
	 * back to the request variables only when php://input was empty, which meant a form-encoded body
	 * was read as JSON and refused: PHP leaves `a=b&c=d` readable on php://input for
	 * application/x-www-form-urlencoded, so the body was never empty and never valid JSON. A
	 * documented "form posts still work" that answers 422 to every form post is worse than not
	 * offering it.
	 *
	 * Form-encoded is read from `$_POST` where PHP filled it, and parsed out of the raw body where it
	 * did not - which is every method except POST, since PHP only populates `$_POST` for that one.
	 *
	 * A translatable field is written through its per-language key - `title_en_GB` - which is what
	 * the admin forms post and what a read returns. The nested `{"title": {"en_GB": "..."}}` form
	 * that used to be accepted here is gone; @see ConfigboxApiRecord for why.
	 *
	 * @return array
	 * @throws KenedoValidationException
	 */
	protected function getWriteFields($model = null) {

		$raw = $this->getRawBody();

		if ($this->requestIsFormEncoded()) {
			return $this->getFormFields($raw, $model);
		}

		// No body and no form content type: an empty write. The model decides whether that is
		// acceptable (a PATCH changing nothing is; a create missing required fields is not).
		if (trim($raw) === '') {
			return $this->getFormFields($raw, $model);
		}

		$decoded = json_decode($raw, true);

		if (json_last_error() !== JSON_ERROR_NONE) {
			throw new KenedoValidationException('The request body is not valid JSON: '.json_last_error_msg().'. Send application/json, or use application/x-www-form-urlencoded for form fields.');
		}

		if (!is_array($decoded) || (count($decoded) && array_keys($decoded) === range(0, count($decoded) - 1))) {
			throw new KenedoValidationException('The request body must be a JSON object of field name => value.');
		}

		return $decoded;
	}

	/**
	 * The raw request body.
	 *
	 * @return string
	 */
	protected function getRawBody() {
		$raw = file_get_contents('php://input');
		return $raw === false ? '' : $raw;
	}

	/**
	 * Whether the caller sent form fields rather than a JSON document.
	 *
	 * @return bool
	 */
	protected function requestIsFormEncoded() {

		$contentType = '';

		foreach (array('CONTENT_TYPE', 'HTTP_CONTENT_TYPE') as $key) {
			if (!empty($_SERVER[$key])) {
				$contentType = strtolower((string) $_SERVER[$key]);
				break;
			}
		}

		if ($contentType === '') {
			return false;
		}

		return strpos($contentType, 'application/x-www-form-urlencoded') !== false
			|| strpos($contentType, 'multipart/form-data') !== false;
	}

	/**
	 * Write fields from a form-encoded request, minus the routing variables.
	 *
	 * The router's own variables ride in the same request as the caller's fields, and handing
	 * `option` or `cb_api_path` to a model as if the caller had sent them would be refused as an
	 * unknown field - correctly, but confusingly.
	 *
	 * A reserved name that is ALSO a real field of this entity is kept. Without that check the list
	 * below is a silent-drop waiting to happen: the day an entity gains a `limit` or a `language`
	 * column, a form-encoded write would report 200 and not have set it. Nothing collides today -
	 * that was measured, not assumed - which is exactly when to make it impossible rather than
	 * unlikely.
	 *
	 * @param string      $raw   The raw body, for the methods PHP does not populate $_POST for
	 * @param KenedoModel $model The entity being written, when one is known
	 * @return array
	 */
	protected function getFormFields($raw = '', $model = null) {

		$reserved = array(
			'option' => true, 'controller' => true, 'task' => true, 'view' => true,
			'format' => true, 'output_mode' => true, 'Itemid' => true, 'lang' => true,
			self::PATH_VAR => true, 'language' => true, 'languageTag' => true,
			'limit' => true, 'offset' => true,
		);

		$posted = (array) KRequest::getAll('POST');

		// PHP fills $_POST for POST only. A form-encoded PATCH or DELETE leaves it empty with the
		// fields still sitting in the body, so parse them out rather than silently reading nothing -
		// which would look exactly like "the caller sent no fields" and, on a PATCH, succeed while
		// changing nothing.
		if (!$posted && trim($raw) !== '') {
			parse_str($raw, $posted);
		}

		if ($model !== null) {
			foreach ($model->getProperties() as $name => $property) {
				unset($reserved[$name]);
			}
		}

		$fields = array();

		foreach ($posted as $key => $value) {
			if (!isset($reserved[$key])) {
				$fields[$key] = $value;
			}
		}

		return $fields;
	}

	/**
	 * List filters, from `filter[name]=value` query parameters.
	 *
	 * Namespaced under `filter` so a filter can never collide with `limit`, `offset` or `language`,
	 * and so adding a reserved parameter later cannot silently capture someone's filter name.
	 *
	 * @return array
	 */
	protected function getFilters() {

		$filters = KRequest::getVar('filter', array(), 'GET');

		return is_array($filters) ? $filters : array();
	}

	/**
	 * The requested language tag, or '' for the store default.
	 *
	 * `languageTag` is read before `language` for the reason the API contract records: on the SITE
	 * application Joomla's language filter consumes a request variable called `language` before the
	 * component ever sees it, so `language=de-DE` silently yielded the default language.
	 *
	 * @return string
	 */
	protected function getLanguage() {

		$tag = (string) KRequest::getVar('languageTag', '');

		if ($tag === '') {
			$tag = (string) KRequest::getVar('language', '');
		}

		return $tag;
	}

	// ---------------------------------------------------------------------------------------------
	// Refusals
	// ---------------------------------------------------------------------------------------------

	/**
	 * Answers and stops, for the statuses that are not one of the three typed exceptions.
	 *
	 * Sends directly rather than throwing, because 401/403/405 carry response HEADERS
	 * (`WWW-Authenticate`, `Allow`) that the exception path has nowhere to put.
	 *
	 * @param int    $status
	 * @param string $code
	 * @param string $detail
	 * @return never
	 * @throws ConfigboxApiResponseSent Never returns; that is the control flow out of dispatch()
	 */
	protected function refuse($status, $code, $detail) {

		if ($status === 401) {
			// RFC 6750 §3: a 401 from a bearer-protected resource must say so, so a client knows
			// WHICH scheme to retry with rather than guessing.
			$challenge = 'Bearer realm="ConfigBox API"';

			// A token that was presented but rejected (bad, revoked, expired, or issued for another
			// resource) gets error="invalid_token"; a request with NO token gets no error code, per
			// RFC 6750 §3 - "SHOULD NOT include an error code" when no credentials were sent.
			if ($code === 'AUTHENTICATION_FAILED' || $code === 'INVALID_TOKEN') {
				$challenge .= ', error="invalid_token"';
			}

			// RFC 9728 §5.1: point the client at this resource's metadata so it can discover the
			// authorization server. Only the OAuth-protected MCP endpoint sets this; other endpoints
			// leave the bare challenge.
			if ($this->resourceMetadataUrl !== null) {
				$challenge .= ', resource_metadata="'.$this->resourceMetadataUrl.'"';

				// And what to ask for: everything an agent may be given here. Clients (Claude among them)
				// ask for exactly what this names, and naming only read left every connected assistant
				// unable to configure or use the cart. The person still approves each permission on the
				// consent page, with an optional order limit, and the store's own switches still apply.
				$scopes = $this->getChallengeScopes();
				$challenge .= $scopes ? ', scope="'.implode(' ', $scopes).'"' : '';
			}

			KenedoPlatform::p()->setResponseHeader('WWW-Authenticate', $challenge);
		}

		ConfigboxApiResponse::problem($status, $code, $detail)->send();

		// Ends the request. dispatch() catches KenedoException, so this must not be one of the three
		// typed kinds - it would be turned into a second response body on top of the one just sent.
		throw new ConfigboxApiResponseSent();
	}

	/** @return string[] What a client may ask for at the authorization server */
	protected function getChallengeScopes() {
		return ConfigboxOauthHelper::supportedScopes();
	}

	/**
	 * Writes an HTML page as the response body - 200 - and ends the request (the Swagger UI page).
	 *
	 * @param string $html
	 * @return void
	 * @throws ConfigboxApiResponseSent Never returns; same control flow out of dispatch() as refuse()
	 */
	protected function sendHtml($html) {

		KenedoPlatform::p()->setResponseStatus(200);
		KenedoPlatform::p()->setDocumentMimeType('text/html');

		echo $html;

		throw new ConfigboxApiResponseSent();
	}

	/**
	 * Writes a document AS the response body - 200, no envelope - and ends the request.
	 *
	 * For the two endpoints whose payload is a standalone document with its own root-level contract
	 * (the OpenAPI description, the JSON Schemas). See the comment in route() for why these are the
	 * exception to the envelope.
	 *
	 * Pretty-printed: these documents are read by people too - opened in a browser tab, diffed after
	 * an update, pasted into a ticket - and the indentation costs nothing a parser notices.
	 *
	 * @param array  $document  The document, as the array json_encode will serialise
	 * @param string $mediaType Content type; JSON Schema has its own registered one
	 * @param string $fileName  When set, the document is sent as a download with this file name
	 * @return never
	 * @throws ConfigboxApiResponseSent Never returns; same control flow out of dispatch() as refuse()
	 */
	protected function sendDocument(array $document, $mediaType = 'application/json', $fileName = '') {

		KenedoPlatform::p()->setResponseStatus(200);
		KenedoPlatform::p()->setDocumentMimeType($mediaType);

		if ($fileName !== '') {
			KenedoPlatform::p()->setResponseHeader('Content-Disposition', 'attachment; filename="'.str_replace('"', '', $fileName).'"');
		}

		echo json_encode($document, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);

		throw new ConfigboxApiResponseSent();
	}

	/**
	 * 405 with the `Allow` header the status requires.
	 *
	 * @param string   $method
	 * @param string[] $allowed
	 * @param string   $detail Optional replacement for the default sentence
	 * @return never
	 * @throws ConfigboxApiResponseSent
	 */
	protected function methodNotAllowed($method, array $allowed, $detail = '') {

		KenedoPlatform::p()->setResponseHeader('Allow', implode(', ', $allowed));

		if ($detail === '') {
			$detail = $method.' is not allowed here. This endpoint accepts '.implode(', ', $allowed).'.';
		}

		$this->refuse(405, 'METHOD_NOT_ALLOWED', $detail);
	}

	/**
	 * Refuses a method that is not in the allowed set.
	 *
	 * @param string   $method
	 * @param string[] $allowed
	 * @return void
	 * @throws ConfigboxApiResponseSent
	 */
	protected function assertMethod($method, array $allowed) {

		if (!in_array($method, $allowed, true)) {
			$this->methodNotAllowed($method, $allowed);
		}
	}

	/**
	 * Attaches the exception's context trail as `meta.failedAt`, when it has one.
	 *
	 * The trail names the level a failure was raised at - "adminproducts -> adminpages ->
	 * adminquestions" - which is the difference between "the copy failed" and "the copy failed while
	 * copying question 12 of page 3".
	 *
	 * @param ConfigboxApiResponse $response
	 * @param KenedoException      $e
	 * @return void
	 */
	protected function addContextTrail($response, $e) {

		$trail = $e->getContextTrail();

		if ($trail) {
			$response->addMeta('failedAt', array_reverse($trail));
		}
	}

	/**
	 * The absolute base URL of this API, for the links discovery hands out.
	 *
	 * @return string
	 */
	protected function getBaseUrl() {
		return rtrim(KenedoPlatform::p()->getUrlBase(), '/').'/cbx-api/v1';
	}

}
