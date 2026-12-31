<?php
defined('CB_VALID_ENTRY') or die();

use Rovexo\CbxCore\Cbx;
use Rovexo\CbxCore\Framework\Http\JsonResponse;
use Rovexo\CbxCore\Framework\Http\Responses;
use Rovexo\CbxCore\Framework\Kernel;
use Rovexo\CbxCore\Framework\Security\RequestGuard;

/**
 * The response type for ConfigBox's external API.
 *
 * NOT a replacement for ConfigboxJsonResponse. That class stays exactly as it is — it is in heavy use
 * in customizations and custom tasks, and its `{success, feedback, errors, validationIssues, …}`
 * contract is frozen. This is a second, separate type for endpoints that have been migrated to the
 * API contract; the two coexist for as long as they need to.
 *
 * See docs/technical/com_configbox_api_contract.md.
 *
 * WHAT IT EMITS
 * -------------
 * Two shapes, chosen by the HTTP status, which is how every HTTP client already works:
 *
 *   2xx  {"data": {...}, "meta": {...}}                      Content-Type: application/json
 *   4xx  {"type","title","status","code","detail",           Content-Type: application/problem+json
 *         "errors":[…], "validationIssues":[…]}
 *   5xx  same as 4xx
 *
 * The error shape is RFC 9457 (Problem Details for HTTP APIs, which obsoleted RFC 7807), plus two
 * extension members RFC 9457 explicitly allows: `code` and `errors`/`validationIssues`.
 *
 * WHY THE OUTCOME IS NOT A FIELD
 * ------------------------------
 * There is deliberately no `success` key. The status code carries the outcome, and a second copy of
 * the same fact is a bug waiting to happen — the day a 200 carries success:false, which is right?
 * More practically: load balancers, APM, log aggregators, retry middleware and MCP clients all
 * understand status codes and none of them understands `success`. An API that answers 200 to
 * everything reports a 0% error rate while customers cannot check out.
 *
 * STABLE ERROR CODES
 * ------------------
 * Every error carries a `code` — SCREAMING_SNAKE, never translated, part of the contract. `detail`
 * and `message` are translated prose that may change freely; the code may not. This is what lets a
 * caller branch ("was it RECORD_IN_USE?") instead of matching on a sentence that differs per language.
 *
 * @see ConfigboxJsonResponse  the legacy response type, unchanged and still supported
 * @see InterfaceKenedoPlatform::setResponseStatus()
 */
class ConfigboxApiResponse {

	/** Namespace for the `type` URI. Dereferenceable documentation, per RFC 9457's advice. */
	const TYPE_BASE = 'https://www.cbx-configurator.com/api/errors/';

	/** RFC 9457 says use "about:blank" when there is no specific type. */
	const TYPE_BLANK = 'about:blank';

	protected $status = 200;

	/** @var mixed Payload for a 2xx. Always serialised as an object, never a bare array. */
	protected $data = null;

	protected $meta = array();

	protected $code = '';
	protected $title = '';
	protected $detail = '';

	/** @var array<int, array{code:string, message:string, meta?:array}> */
	protected $errors = array();

	/** @var array<int, array{field:string, code:string, message:string}> */
	protected $validationIssues = array();

	/**
	 * Default titles per status. `title` is the human-readable summary of the PROBLEM TYPE — per
	 * RFC 9457 it should not change from occurrence to occurrence, which is exactly what a
	 * status-derived default gives you. Override with setTitle() when a type deserves its own.
	 *
	 * @return array<int, string>
	 */
	protected static function getDefaultTitles() {
		return array(
			400 => 'Bad request',
			401 => 'Authentication required',
			403 => 'Not permitted',
			404 => 'Not found',
			409 => 'Conflict',
			410 => 'Gone',
			422 => 'Validation failed',
			429 => 'Too many requests',
			500 => 'Server error',
		);
	}

	// ---------------------------------------------------------------------------------------------
	// Success
	// ---------------------------------------------------------------------------------------------

	/**
	 * 200. The normal answer for a read, or for a mutation that has something to report.
	 *
	 * @param array|object|null $data
	 * @return self
	 */
	public static function ok($data = array()) {
		$response = new self();
		$response->status = 200;
		$response->data = $data;
		return $response;
	}

	/**
	 * 201, for a task that brought a record into existence.
	 *
	 * @param array|object|null $data
	 * @return self
	 */
	public static function created($data = array()) {
		$response = new self();
		$response->status = 201;
		$response->data = $data;
		return $response;
	}

	/**
	 * 202, for a request taken on that is acted upon after the answer (the licence nudge).
	 *
	 * @param array|object|null $data
	 * @return self
	 */
	public static function accepted($data = array()) {
		$response = new self();
		$response->status = 202;
		$response->data = $data;
		return $response;
	}

	/**
	 * 403 ADDON_REQUIRED - the store's licence does not include the add-on the request needs
	 * (ConfigboxLicense). Store-side callers only: customers never hear about the licence.
	 *
	 * @param string $addon portal | ai | bom
	 * @return self
	 */
	public static function addonRequired($addon) {
		$reason = 'addon_required: '.$addon;
		$response = self::problem(403, 'ADDON_REQUIRED', ConfigboxLicense::getAddonName($addon).' is not part of this CBX licence. ('.$reason.')');
		$response->setTitle('Add-on required');
		$response->setExtension('addon', (string) $addon);
		$response->setExtension('reason', $reason);
		return $response;
	}

	/** @var array RFC 9457 extension members of a problem, top level */
	protected $extensions = array();

	/**
	 * An extension member of a problem document (RFC 9457 §3.2), e.g. `addon` of ADDON_REQUIRED.
	 *
	 * @param string $key
	 * @param mixed $value
	 * @return self
	 */
	public function setExtension($key, $value) {
		$this->extensions[(string) $key] = $value;
		return $this;
	}

	// ---------------------------------------------------------------------------------------------
	// Failure
	// ---------------------------------------------------------------------------------------------

	/**
	 * 400 — the request itself is wrong: a missing or unusable parameter. Not "your data failed
	 * validation" (422) and not "the state forbids it" (409).
	 *
	 * @param string $code   Stable machine code, e.g. 'NO_RECORDS_SELECTED'.
	 * @param string $detail Translated explanation.
	 * @return self
	 */
	public static function badRequest($code, $detail) {
		return self::problem(400, $code, $detail);
	}

	/** 401 — we do not know who you are. */
	public static function unauthenticated($code = 'AUTHENTICATION_REQUIRED', $detail = '') {
		return self::problem(401, $code, $detail);
	}

	/** 403 — we know who you are and you may not do this. */
	public static function forbidden($code = 'NOT_PERMITTED', $detail = '') {
		return self::problem(403, $code, $detail);
	}

	/** 404 — no such controller, task or record. */
	public static function notFound($code = 'NOT_FOUND', $detail = '') {
		return self::problem(404, $code, $detail);
	}

	/**
	 * 409 — understood, well-formed, and refused because of the current state of things. The
	 * "cannot delete, other records reference it" case: nothing is wrong with the request, and
	 * retrying it unchanged will fail again until the state changes.
	 */
	public static function conflict($code, $detail) {
		return self::problem(409, $code, $detail);
	}

	/**
	 * 422 — the request was well-formed but the data in it is not acceptable. Pair with addIssue()
	 * so the caller learns which fields, not just that something was wrong.
	 */
	public static function validationFailed($code = 'VALIDATION_FAILED', $detail = '') {
		return self::problem(422, $code, $detail);
	}

	/** 500 — we broke. Never include a stack trace; pass the log identifier as the detail. */
	public static function serverError($code = 'INTERNAL_ERROR', $detail = '') {
		return self::problem(500, $code, $detail);
	}

	/**
	 * The general failure constructor, for a status the named helpers do not cover.
	 *
	 * @param int    $status
	 * @param string $code
	 * @param string $detail
	 * @return self
	 */
	public static function problem($status, $code, $detail = '') {

		$response = new self();

		$response->status = (int) $status;
		$response->code = (string) $code;
		$response->detail = (string) $detail;

		$titles = self::getDefaultTitles();
		$response->title = isset($titles[$response->status]) ? $titles[$response->status] : 'Error';

		// The first error entry mirrors the top-level code/detail, so a caller that only ever reads
		// `errors` still sees the primary problem and does not have to special-case the first one.
		if ($code !== '') {
			$response->errors[] = array('code' => (string) $code, 'message' => (string) $detail);
		}

		return $response;
	}

	// ---------------------------------------------------------------------------------------------
	// Building
	// ---------------------------------------------------------------------------------------------

	/**
	 * @param array|object|null $data
	 * @return self
	 */
	public function setData($data) {
		$this->data = $data;
		return $this;
	}

	/**
	 * Cross-cutting information about the response rather than about the resource — paging counts, a
	 * deprecation notice, timings.
	 *
	 * @param string $key
	 * @param mixed  $value
	 * @return self
	 */
	public function addMeta($key, $value) {
		$this->meta[$key] = $value;
		return $this;
	}

	/** @return self */
	public function setTitle($title) {
		$this->title = (string) $title;
		return $this;
	}

	/**
	 * Adds a further problem beyond the primary one.
	 *
	 * @param string $code    Stable machine code.
	 * @param string $message Translated explanation.
	 * @param array  $meta    Structured detail a caller can act on, e.g. what references the record.
	 * @return self
	 */
	public function addError($code, $message, array $meta = array()) {

		$error = array('code' => (string) $code, 'message' => (string) $message);

		if (count($meta)) {
			$error['meta'] = $meta;
		}

		$this->errors[] = $error;

		return $this;
	}

	/**
	 * Adds a field-level problem, for a form to highlight.
	 *
	 * @param string $field   The field name as the API names it (e.g. 'title-en-GB').
	 * @param string $code    Stable machine code, e.g. 'REQUIRED'.
	 * @param string $message Translated explanation.
	 * @param string $label   The field's name as people read it. Optional; without one the issue has no `label`.
	 * @return self
	 */
	public function addIssue($field, $code, $message, $label = '') {

		$issue = array(
			'field'   => (string) $field,
			'code'    => (string) $code,
			'message' => (string) $message,
		);

		if ((string) $label !== '') {
			$issue['label'] = (string) $label;
		}

		$this->validationIssues[] = $issue;

		return $this;
	}

	/**
	 * Turns a model's collected error strings into errors under one code.
	 *
	 * A bridge, not a destination: KenedoModel reports translated sentences and no codes, so this is
	 * the best that can be done until models carry codes of their own. The caller supplies the code so
	 * at least the CLASS of failure is machine-readable.
	 *
	 * @param string   $code
	 * @param string[] $messages
	 * @return self
	 */
	public function addErrorsFromMessages($code, $messages) {

		foreach ((array) $messages as $message) {
			if ((string) $message !== '') {
				$this->addError($code, (string) $message);
			}
		}

		return $this;
	}

	// ---------------------------------------------------------------------------------------------
	// Emitting
	// ---------------------------------------------------------------------------------------------

	/** @return bool Whether this is a problem response. */
	public function isError() {
		return $this->status >= 400;
	}

	/** @return int */
	public function getStatus() {
		return $this->status;
	}

	/**
	 * The body as a PHP structure, in the shape the status implies.
	 *
	 * @return array
	 */
	public function toArray() {

		if (!$this->isError()) {

			$body = array(
				// json_encode turns an empty PHP array into [], and `data` must always be an object.
				'data' => ($this->data === null || $this->data === array()) ? new stdClass() : $this->data,
			);

			if (count($this->meta)) {
				$body['meta'] = $this->meta;
			}

			return $body;
		}

		$body = array(
			'type'             => ($this->code !== '') ? self::TYPE_BASE . self::codeToSlug($this->code) : self::TYPE_BLANK,
			'title'            => $this->title,
			'status'           => $this->status,
			'code'             => $this->code,
			'detail'           => $this->detail,
			'errors'           => $this->errors,
			'validationIssues' => $this->validationIssues,
		);

		foreach ($this->extensions as $key => $value) {
			if (!isset($body[$key])) {
				$body[$key] = $value;
			}
		}

		// Failures carry meta too. RFC 9457 allows extension members, and a problem has cross-cutting
		// information worth having - above all `logIdentifier`, which is the only thing tying the
		// apology a 500 shows to the log entry holding the detail it deliberately does not show. This
		// used to be emitted for success responses only, so anything a failure attached was built and
		// then silently dropped on the way out.
		if (count($this->meta)) {
			$body['meta'] = $this->meta;
		}

		return $body;
	}

	/** @return string */
	public function toJson() {
		return json_encode($this->toArray());
	}

	/**
	 * Sets the status and content type on the host response, then writes the body.
	 *
	 * The status goes through the platform because a bare http_response_code() does not survive — the
	 * host emits its own headers afterwards and overwrites it.
	 *
	 * @return void
	 */
	public function send() {

		KenedoPlatform::p()->setResponseStatus($this->status);
		KenedoPlatform::p()->setDocumentMimeType($this->isError() ? 'application/problem+json' : 'application/json');

		// For the kernel that runs the task: the status and the type of what is echoed below. Echoing stays,
		// so that a dispatch that collects a task's output (another host's, a store's own) gets what it got.
		$pending = Cbx::get(Kernel::class)->getPendingResponse();
		if ($pending !== NULL) {
			$pending->setStatus((int) $this->status);
			$pending->setContentType($this->isError() ? JsonResponse::TYPE_PROBLEM : JsonResponse::TYPE_JSON);
		}

		echo $this->toJson();

	}

	/**
	 * The answer as a response a task returns, in place of send():
	 *
	 *     return ConfigboxApiResponse::ok($data)->toResponse();
	 *
	 * @return JsonResponse The same status, content type and body send() gives
	 */
	public function toResponse() {
		return Cbx::get(Responses::class)->jsonText(
			(string) $this->toJson(),
			(int) $this->status,
			$this->isError() ? JsonResponse::TYPE_PROBLEM : JsonResponse::TYPE_JSON
		);
	}

	/**
	 * Whether the request is a browser's plain form post - a page load, not a script asking for data:
	 * a POST without X-Requested-With (configbox/server's sendForm and jQuery set it) that a browser
	 * makes as a navigation (Sec-Fetch-Mode: navigate, or, from a browser that does not send that
	 * header, an Accept that asks for HTML). An API client sends neither and keeps getting JSON.
	 *
	 * Asked of the request that is being answered (Rovexo\CbxCore\Framework\Http\Request), not of PHP's
	 * superglobals.
	 *
	 * @return bool
	 * @see RequestGuard::isPlainFormPost()
	 */
	public static function isPlainFormPost() {
		return Cbx::get(RequestGuard::class)->isPlainFormPost();
	}

	/**
	 * Sends the answer - or, for a browser's plain form post (isPlainFormPost(): the form was sent
	 * without JavaScript), says it the way a page does: what happened as a message on the next page,
	 * and a redirect to the page the form names for success or failure. A visitor without JavaScript
	 * otherwise saw the raw JSON. Every other caller gets exactly what send() gives.
	 *
	 * @param string $successUrl Where to go when it worked (an address of this site; anything else is ignored)
	 * @param string $failureUrl Where to go when it did not - normally back to the form
	 * @return void
	 */
	public function sendOrRedirect($successUrl, $failureUrl) {

		if (self::isPlainFormPost() == false) {
			$this->send();
			return;
		}

		$platform = KenedoPlatform::p();

		if ($this->isError()) {
			$messages = array();
			if ($this->detail !== '') {
				$messages[] = $this->detail;
			}
			foreach ($this->validationIssues as $issue) {
				$messages[] = $issue['message'];
			}
			foreach (array_unique($messages) as $message) {
				$platform->sendSystemMessage($message, 'error');
			}
			$target = ConfigboxLoginHelper::toSafeReturnUrl($failureUrl);
		}
		else {
			if (!empty($this->meta['feedback'])) {
				$platform->sendSystemMessage((string) $this->meta['feedback'], 'notice');
			}
			$target = ConfigboxLoginHelper::toSafeReturnUrl($successUrl);
		}

		if ($target === '') {
			$target = ConfigboxLoginHelper::toSafeReturnUrl(KLink::getRoute('index.php?option=com_configbox&view=user', false));
		}

		$platform->redirect($target);
	}

	/**
	 * 'RECORD_IN_USE' => 'record-in-use', for the `type` URI.
	 *
	 * @param string $code
	 * @return string
	 */
	protected static function codeToSlug($code) {
		return strtolower(str_replace('_', '-', $code));
	}

	// ---------------------------------------------------------------------------------------------
	// Self-description
	// ---------------------------------------------------------------------------------------------

	/**
	 * The JSON Schema of what this class emits — both shapes, as a `oneOf`.
	 *
	 * Deliberately hand-written rather than generated: it is the CONTRACT, and a contract derived from
	 * the implementation cannot catch the implementation drifting from it. The suite asserts real
	 * responses against this, which is the check that has value.
	 *
	 * Draft 2020-12.
	 *
	 * @param array|null $dataSchema Schema for the endpoint's own `data` payload. Omit for "any object".
	 * @return array
	 */
	public static function getEnvelopeSchema($dataSchema = null) {

		$errorEntry = array(
			'type'                 => 'object',
			'required'             => array('code', 'message'),
			'properties'           => array(
				'code'    => array('type' => 'string', 'pattern' => '^[A-Z][A-Z0-9_]*$'),
				'message' => array('type' => 'string'),
				'meta'    => array('type' => 'object'),
			),
			'additionalProperties' => false,
		);

		$issueEntry = array(
			'type'                 => 'object',
			'required'             => array('field', 'code', 'message'),
			'properties'           => array(
				'field'   => array('type' => 'string'),
				'code'    => array('type' => 'string', 'pattern' => '^[A-Z][A-Z0-9_]*$'),
				'message' => array('type' => 'string'),
			),
			'additionalProperties' => false,
		);

		return array(
			'$schema'     => 'https://json-schema.org/draft/2020-12/schema',
			'title'       => 'ConfigBox API response',
			'description' => 'A 2xx carries {data, meta?}; a 4xx/5xx carries RFC 9457 problem details. The HTTP status says which.',
			'oneOf'       => array(

				array(
					'title'                => 'Success',
					'type'                 => 'object',
					'required'             => array('data'),
					'properties'           => array(
						'data' => ($dataSchema !== null) ? $dataSchema : array('type' => 'object'),
						'meta' => array('type' => 'object'),
					),
					'additionalProperties' => false,
				),

				array(
					'title'                => 'Problem (RFC 9457)',
					'type'                 => 'object',
					'required'             => array('type', 'title', 'status', 'code', 'detail', 'errors', 'validationIssues'),
					'properties'           => array(
						'type'             => array('type' => 'string', 'format' => 'uri'),
						'title'            => array('type' => 'string'),
						'status'           => array('type' => 'integer', 'minimum' => 400, 'maximum' => 599),
						'code'             => array('type' => 'string', 'pattern' => '^[A-Z][A-Z0-9_]*$'),
						'detail'           => array('type' => 'string'),
						'errors'           => array('type' => 'array', 'items' => $errorEntry),
						'validationIssues' => array('type' => 'array', 'items' => $issueEntry),
						// ADDON_REQUIRED: the add-on the store's licence lacks, and the literal reason.
						'addon'            => array('type' => 'string', 'enum' => array('portal', 'ai', 'bom')),
						'reason'           => array('type' => 'string', 'pattern' => '^addon_required: (portal|ai|bom)$'),
					),
					'additionalProperties' => false,
				),

			),
		);
	}

}
