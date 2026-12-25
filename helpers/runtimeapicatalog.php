<?php
defined('CB_VALID_ENTRY') or die();

/**
 * The task-style runtime endpoints, described for the API documentation.
 *
 * WHY THIS IS A TABLE AND NOT GENERATED
 * -------------------------------------
 * The `/v1` entity API can be generated end to end, because a model's property definitions already
 * say what every field is. These endpoints have no such source: they are controller METHODS, and
 * what `previewSelection` returns is a shape assembled in PHP, not a table. A generator would have
 * nothing to read.
 *
 * So this is written down, once, next to nothing else - and its being hand-written is exactly why it
 * must be kept honest. **If you add or change a runtime task, change this table in the same commit.**
 * A missing entry is invisible; a wrong one is worse than absent, because a client will believe it.
 *
 * WHAT IS NOT HERE, AND WHY
 * -------------------------
 * The four cart LINK tasks (`addProductToCart`, `removeCartPosition`, `editCartPosition`,
 * `copyCartPosition`) belong to the storefront's pages: forms with the page's form token (Change is a
 * link) that mutate and lead to a page, which is not an API contract and cannot be documented as one. The tasks below do the same
 * mutations through the same model methods and answer with data. Likewise `makeSelection`, whose
 * payload is a set of instructions for the configurator's own DOM: `setSelection` runs the same
 * engine and reports the OUTCOME.
 *
 * @see ConfigboxOpenApiHelper                       renders these into the OpenAPI document
 * @see docs/technical/com_configbox_runtime_api.md  the same flow, worked through call by call
 */
class ConfigboxRuntimeApiCatalog {

	/**
	 * Every documented runtime endpoint.
	 *
	 * @return array[] Each: controller, task, method, tag, summary, description, params, returns (the
	 *                 shape in one line), response (the success schema's component name - see
	 *                 getSchemas()), errors (status => what it means there), status
	 */
	public static function getEndpoints() {

		$endpoints = self::getEndpointTable();

		// The configurator tasks and getCart answer in the language asked for
		// (ConfigboxControllerConfiguratorpage::applyRequestedLanguage()).
		$languageTag = array(
			'required' => false, 'type' => 'string',
			'description' => 'The language to answer in, e.g. de-DE. Omit for the store default. An inactive one answers 400 UNKNOWN_LANGUAGE.',
		);

		foreach ($endpoints as &$endpoint) {
			if ($endpoint['controller'] === 'configuratorpage' || $endpoint['task'] === 'getCart') {
				$endpoint['params']['languageTag'] = $languageTag;
			}
		}
		unset($endpoint);

		return $endpoints;
	}

	/**
	 * @return array[]
	 */
	protected static function getEndpointTable() {

		$cartPositionId = array(
			'required' => true, 'type' => 'integer',
			'description' => 'The configuration being worked on, from `startConfiguration`.',
		);

		$productId = array(
			'required' => true, 'type' => 'integer',
			'description' => 'The product id.',
		);

		return array(

			// ----------------------------------------------------------------------------------
			// Configurator - starting and reading
			// ----------------------------------------------------------------------------------
			array(
				'controller' => 'configuratorpage', 'task' => 'startConfiguration',
				'method' => 'POST', 'tag' => 'Configurator', 'status' => 201,
				'summary' => 'Start a configuration',
				'description' => 'Creates a cart position to hold the configuration and returns everything needed '
					.'to render the first screen. **Every other call in this group needs the `cartPositionId` this '
					.'returns.** The session cookie matters from here on - the configuration belongs to it.',
				'params' => array('prod_id' => $productId),
				'returns' => 'cartPositionId, productId, cartId, firstPageId, product, pages[], openQuestions[], complete',
				'response' => 'RuntimeStart',
				'errors' => self::errors(array(400 => '`NO_PRODUCT` when no `prod_id` is sent', 404 => '`PRODUCT_NOT_FOUND` for an unknown product'), false, 'START_FAILED'),
			),
			array(
				'controller' => 'configuratorpage', 'task' => 'getStructure',
				'method' => 'GET', 'tag' => 'Configurator', 'status' => 200,
				'summary' => 'Get the product structure',
				'description' => 'The static shape of the product: pages, their questions, and each question\'s '
					.'answers. What EXISTS, not what currently applies - use `getQuestions` for that.',
				'params' => array('prod_id' => $productId),
				'returns' => 'product, pages[{id, title, questions[{…, answers[]}]}]',
				'response' => 'RuntimeStructure',
				'errors' => self::errors(array(400 => '`NO_PRODUCT` when no `prod_id` is sent; `PRODUCT_POSITION_MISMATCH` when a `cartPositionId` sent along belongs to another product', 404 => '`PRODUCT_NOT_FOUND` for an unknown product'), false, 'STRUCTURE_FAILED'),
			),
			array(
				'controller' => 'configuratorpage', 'task' => 'getQuestions',
				'method' => 'GET', 'tag' => 'Configurator', 'status' => 200,
				'summary' => 'List the current questions',
				'description' => 'The questions as they stand right now, each with `applies`, the current '
					.'`selection` and its `outputValue`. An answer carries `selectable` as well as `applies`: '
					.'availability is a separate axis, and a client reading only `applies` will offer something the '
					.'store refuses.',
				'params' => array('cartPositionId' => $cartPositionId),
				'returns' => 'questions[], count',
				'response' => 'RuntimeQuestions',
				'errors' => self::errors(array(), true, 'QUESTIONS_FAILED'),
			),
			array(
				'controller' => 'configuratorpage', 'task' => 'getConfiguration',
				'method' => 'GET', 'tag' => 'Configurator', 'status' => 200,
				'summary' => 'Get the configuration state',
				'description' => 'Everything chosen so far, what is still open, the price and the quantity. The '
					.'call to make after any change you did not initiate.',
				'params' => array(
					'cartPositionId' => $cartPositionId,
					'includeAvailability' => array('required' => false, 'type' => 'integer', 'description' => 'Send `1` to fold in `availability`: what can still be picked per applying question.'),
				),
				'returns' => 'selections[], openQuestions[], complete, price{}, quantity, finished',
				'response' => 'RuntimeConfiguration',
				'errors' => self::errors(array(), true, 'CONFIGURATION_FAILED'),
			),
			array(
				'controller' => 'configuratorpage', 'task' => 'getVisualization',
				'method' => 'GET', 'tag' => 'Configurator', 'status' => 200,
				'summary' => 'Get the picture of the configuration',
				'description' => 'The generated image or 3D model of the selections as they are now (products with the '
					.'visualization type `generated`), or the merged layers of a `composite` one. An image that is '
					.'not there yet is made during the call, so give it as long as the store\'s image endpoint may take '
					.'(10 seconds by default). Ask again after each change of a selection; the same selections '
					.'answer at once. When there is no picture the answer is still 200: `state` says why, and '
					.'`productImageUrl` is what the shop itself shows then.',
				'params' => array('cartPositionId' => $cartPositionId),
				'returns' => 'type, state, imageUrl, modelUrl, productImageUrl, alt',
				'response' => 'RuntimeVisualization',
				'errors' => self::errors(array(), true, 'VISUALIZATION_FAILED'),
			),
			array(
				'controller' => 'configuratorpage', 'task' => 'getOpenQuestions',
				'method' => 'GET', 'tag' => 'Configurator', 'status' => 200,
				'summary' => 'List the open questions',
				'description' => 'The questions blocking completion, each with WHY it is open rather than just '
					.'that it is.',
				'params' => array('cartPositionId' => $cartPositionId),
				'returns' => 'openQuestions[], count, complete',
				'response' => 'RuntimeOpenQuestions',
				'errors' => self::errors(array(), true, 'OPEN_QUESTIONS_FAILED'),
			),

			// ----------------------------------------------------------------------------------
			// Configurator - understanding, not just reading
			// ----------------------------------------------------------------------------------
			array(
				'controller' => 'configuratorpage', 'task' => 'explainQuestion',
				'method' => 'GET', 'tag' => 'Configurator', 'status' => 200,
				'summary' => 'Explain question availability',
				'description' => 'Takes the governing rule apart: every condition with its subject question, '
					.'operator, expected value, current value and whether it holds - and the failing ones flattened '
					.'into `blockedBy`. **This is what turns "unavailable" into "select Steel for Frame".** Answers '
					.'are explained too, because a question can apply while the answer you want does not. The '
					.'per-condition verdicts come from each condition type, but the OVERALL verdict comes from the '
					.'engine, so the explanation can never disagree with the store about precedence.',
				'params' => array(
					'cartPositionId' => $cartPositionId,
					'questionId' => array('required' => true, 'type' => 'integer',
						'description' => 'The question to explain.'),
				),
				'returns' => 'applies, rule{conditions[], blockers[]}, answers[], blockedBy[]',
				'response' => 'RuntimeExplanation',
				'errors' => self::errors(array(400 => '`NO_QUESTION` when no `questionId` is sent', 404 => '`QUESTION_NOT_FOUND` for an unknown question', 422 => 'Refused: `QUESTION_NOT_IN_PRODUCT` for a question of another product.'), true, 'EXPLAIN_FAILED'),
			),
			array(
				'controller' => 'configuratorpage', 'task' => 'previewSelection',
				'method' => 'POST', 'tag' => 'Configurator', 'status' => 200,
				'summary' => 'Preview a selection',
				'description' => '**Changes nothing.** Reports which questions would appear or disappear, which '
					.'selections the rules would clear or swap, what would still be open and what it would cost - '
					.'`before` and `after`, side by side. Built on the engine\'s own simulated selections, which are '
					.'memory-only and cleared in a `finally`, so a preview cannot poison later reads even on the way '
					.'out of an exception. A value the store would refuse comes back `wouldBeAccepted:false` as a '
					.'**200**: "that would not be accepted" is the correct answer to "what would happen", not a failure.',
				'params' => array(
					'cartPositionId' => $cartPositionId,
					'questionId' => array('required' => true, 'type' => 'integer', 'description' => 'The question.'),
					'selection' => array('required' => true, 'type' => 'string',
						'description' => 'The value you are considering - an answer id, or the input value.'),
				),
				'returns' => 'committed:false, wouldBeAccepted, effects{}, openQuestions{before,after}, price{before,after}',
				'response' => 'RuntimePreview',
				'errors' => self::errors(array(400 => '`NO_QUESTION` when no `questionId` is sent', 404 => '`QUESTION_NOT_FOUND` for an unknown question', 422 => 'Refused: `QUESTION_NOT_IN_PRODUCT` for a question of another product; `UNKNOWN_ANSWER` for an answer id that is not one of the question\'s. A value the store would merely refuse is NOT an error here - it is a 200 with `wouldBeAccepted: false`.'), true, 'PREVIEW_FAILED'),
			),
			array(
				'controller' => 'configuratorpage', 'task' => 'getDependencies',
				'method' => 'GET', 'tag' => 'Configurator', 'status' => 200,
				'summary' => 'Get the dependency graph',
				'description' => 'The influence graph, so a client need not rediscover it by trial and error. '
					.'`decisionOrder` is a topological sort: decide in that order and nothing you choose is '
					.'invalidated by something you choose later. Rules that reference each other cannot be ordered '
					.'and are reported in `cycles` rather than jammed into the sequence.',
				'params' => array('prod_id' => $productId),
				'returns' => 'questions[{dependsOn[], affects[]}], roots[], decisionOrder[], cycles[]',
				'response' => 'RuntimeDependencies',
				'errors' => self::errors(array(400 => '`NO_PRODUCT` when no `prod_id` is sent'), false, 'DEPENDENCIES_FAILED'),
			),

			// ----------------------------------------------------------------------------------
			// Configurator - changing
			// ----------------------------------------------------------------------------------
			array(
				'controller' => 'configuratorpage', 'task' => 'setSelection',
				'method' => 'POST', 'tag' => 'Configurator', 'status' => 200,
				'summary' => 'Set a selection',
				'description' => "Runs the engine and reports the outcome.\n\n"
					."**`autoChanges` is not optional reading.** Choosing one thing can clear or replace another; a "
					."client that assumes only the question it named changed will report a configuration the store "
					."does not have.\n\n"
					."**Confirmation is a 200, not an error.** When a change would undo selections already made, the "
					."answer is `{accepted:false, needsConfirmation:true, confirmationText, affects[]}` and **nothing "
					."has changed**. Repeat with `confirmed=1`.\n\n"
					."Refuses `422 UNKNOWN_ANSWER` for an answer that is not this question's, and "
					."`422 QUESTION_NOT_IN_PRODUCT` for a question from a different product - both of which the "
					."engine itself would otherwise accept and silently drop.",
				'params' => array(
					'cartPositionId' => $cartPositionId,
					'questionId' => array('required' => true, 'type' => 'integer', 'description' => 'The question.'),
					'selection' => array('required' => true, 'type' => 'string',
						'description' => 'An answer id, or the input value for a text/number/date question.'),
					'confirmed' => array('required' => false, 'type' => 'integer',
						'description' => 'Send `1` to go ahead with a change that needs confirmation.'),
				),
				'returns' => 'accepted, question{}, previous{}, autoChanges{}, openQuestions[], price{}',
				'response' => 'RuntimeSelectionResult',
				'errors' => self::errors(array(400 => '`NO_QUESTION` when no `questionId` is sent', 404 => '`QUESTION_NOT_FOUND` for an unknown question', 422 => 'Refused, nothing stored: `QUESTION_NOT_IN_PRODUCT`, `UNKNOWN_ANSWER` (not one of the question\'s answers), `ANSWER_NOT_SELECTABLE` (the rules or availability exclude it now), `VALUE_OUT_OF_BOUNDS`, `VALUE_NOT_A_NUMBER`, or `SELECTION_REJECTED` (the question type refused the value; `detail` says why).'), true, 'SELECTION_FAILED'),
			),
			array(
				'controller' => 'configuratorpage', 'task' => 'finishConfiguration',
				'method' => 'POST', 'tag' => 'Configurator', 'status' => 200,
				'summary' => 'Finish the configuration',
				'description' => 'Marks the configuration complete and returns the cart it now belongs to. Refused '
					.'while questions are still open.',
				'params' => array('cartPositionId' => $cartPositionId),
				'returns' => 'cartPositionId, cartId, finished, cart{}, cartUrl',
				'response' => 'RuntimeFinished',
				'errors' => self::errors(array(409 => 'Conflict: `CONFIGURATION_INCOMPLETE` while required questions are open - `errors[]` holds one `REQUIRED_UNANSWERED` entry per question, with `meta.questionId` and `meta.pageId`; `ALREADY_FINISHED` when it is in the cart already.'), true, 'FINISH_FAILED'),
			),
			array(
				'controller' => 'configuratorpage', 'task' => 'createConfigurationLink',
				'method' => 'POST', 'tag' => 'Configurator', 'status' => 201,
				'summary' => 'Make a link to the configuration',
				'description' => 'Two addresses that open the configurator with the selections as they are now, for '
					.'anybody who has them. `url` holds the selections itself and never expires. `shortUrl` works for the '
					.'number of days in the settings, and is null where the store has switched short links off. The same '
					.'configuration gets the same short link again, valid anew.',
				'params' => array('cartPositionId' => $cartPositionId),
				'returns' => 'cartPositionId, url, shortUrl, shortUrlExpiresAt, message',
				'response' => 'RuntimeConfigurationLink',
				'errors' => self::errors(array(429 => 'Too many requests: `TOO_MANY_LINKS`.'), true, 'LINK_FAILED'),
			),
			array(
				'controller' => 'configuratorpage', 'task' => 'openConfigurationLink',
				'method' => 'POST', 'tag' => 'Configurator', 'status' => 200,
				'summary' => 'Open the configuration of a link',
				'description' => 'Starts a new configuration with the selections of a link; the one the session had stays as it '
					.'is. Every selection is checked as if the customer made it now: what no longer exists or applies is left '
					.'out and named in `leftOut`.',
				'params' => array(
					'prod_id' => $productId,
					'code' => array('required' => true, 'type' => 'string', 'description' => 'What stands after `#cfg-` in the link. For a short link: `s` and the last part of its address.'),
				),
				'returns' => 'status, cartPositionId, leftOut[], leftOutCount, leftOutQuestions[], message, html',
				'response' => 'RuntimeOpenedLink',
				'errors' => self::errors(array(400 => '`NO_PRODUCT` when no `prod_id` is sent', 404 => '`PRODUCT_NOT_FOUND` for an unknown product', 429 => 'Too many requests: `TOO_MANY_LINKS`.'), false, 'LINK_FAILED'),
			),

			// ----------------------------------------------------------------------------------
			// Cart
			// ----------------------------------------------------------------------------------
			array(
				'controller' => 'cart', 'task' => 'getCart',
				'method' => 'GET', 'tag' => 'Cart', 'status' => 200,
				'summary' => 'Get the cart',
				'description' => "The cart for the current session.\n\n"
					."**A line lists only the selections marked \"show in overview\"** - that mirrors the cart page "
					."and is what the setting is for, but it means this is a SUMMARY. For a line's complete "
					."configuration, call `getConfiguration` with its `cartPositionId`.\n\n"
					."**The total is the items total, deliberately.** Delivery and payment are only priced once the "
					."customer picks them in checkout, and a \"total\" that silently excludes shipping is worse than "
					."none.",
				'params' => array('cartId' => array('required' => false, 'type' => 'integer', 'description' => 'A cart of the signed-in customer to read; omit for the session\'s cart.')),
				'returns' => 'cartId, positions[], itemCount, url, totals{}',
				'response' => 'RuntimeCart',
				'errors' => self::errors(array(403 => 'Forbidden: `CART_NOT_YOURS` for a `cartId` of another customer.', 404 => '`CART_NOT_FOUND` for an unknown `cartId`'), false, 'CART_READ_FAILED'),
			),
			array(
				'controller' => 'cart', 'task' => 'setCartPositionQuantity',
				'method' => 'POST', 'tag' => 'Cart', 'status' => 200,
				'summary' => 'Set a cart line quantity',
				'description' => 'Sets the quantity of one cart line and returns the line and the cart as they now '
					.'stand.',
				'params' => array(
					'cartPositionId' => $cartPositionId,
					'quantity' => array('required' => true, 'type' => 'integer', 'description' => 'The new quantity.'),
				),
				'returns' => 'cartPositionId, quantity, cart{}, position{}',
				'response' => 'RuntimeQuantityChanged',
				'errors' => self::errors(array(400 => '`INVALID_QUANTITY` that is no whole number from 1 to the line\'s maximum - the product\'s own limit, else 99,999 (with a `validationIssues` entry on quantity)', 409 => 'Conflict: `CART_NOT_EDITABLE` once the order is placed; `QUANTITY_NOT_CART_EDITABLE` when a question of the configuration drives the quantity - change that question instead.', 422 => 'Refused: `INVALID_QUANTITY` when the product\'s own quantity rules refuse the value.'), true, 'QUANTITY_UPDATE_FAILED', false),
			),
			array(
				'controller' => 'cart', 'task' => 'removePosition',
				'method' => 'POST', 'tag' => 'Cart', 'status' => 200,
				'summary' => 'Remove a cart line',
				'description' => 'Takes one configured product out of the cart.',
				'params' => array('cartPositionId' => $cartPositionId),
				'returns' => 'cartPositionId, removed, cart{}',
				'response' => 'RuntimeLineRemoved',
				'errors' => self::errors(array(409 => 'Conflict: `CART_NOT_EDITABLE` once the order is placed.'), true, 'REMOVE_FAILED', false),
			),
			array(
				'controller' => 'cart', 'task' => 'copyPosition',
				'method' => 'POST', 'tag' => 'Cart', 'status' => 201,
				'summary' => 'Duplicate a cart line',
				'description' => 'Copies a configured line, so a customer can vary one detail without starting over.',
				'params' => array('cartPositionId' => $cartPositionId),
				'returns' => 'cartPositionId (the copy), sourceCartPositionId, productId, pageId, configuratorUrl, configuration{}',
				'response' => 'RuntimeLineCopied',
				'errors' => self::errors(array(409 => 'Conflict: `CART_NOT_EDITABLE` once the order is placed.'), true, 'COPY_FAILED', false),
			),
			array(
				'controller' => 'cart', 'task' => 'editPosition',
				'method' => 'POST', 'tag' => 'Cart', 'status' => 200,
				'summary' => 'Reopen a cart line for editing',
				'description' => 'Puts a finished cart line back into configuration, so the customer can change '
					.'their answers.',
				'params' => array('cartPositionId' => $cartPositionId),
				'returns' => 'cartPositionId, productId, pageId, configuratorUrl, configuration{}',
				'response' => 'RuntimeLineReopened',
				'errors' => self::errors(array(409 => 'Conflict: `CART_NOT_EDITABLE` once the order is placed.'), true, 'EDIT_FAILED', false),
			),

			// ----------------------------------------------------------------------------------
			// Storefront authentication
			// ----------------------------------------------------------------------------------
			array(
				'controller' => 'user', 'task' => 'loginUser',
				'method' => 'POST', 'tag' => 'Authentication', 'status' => 200,
				'summary' => 'Log a customer in',
				'description' => 'Authenticates a SHOPPER into the storefront session and the host platform\'s '
					.'session - unrelated to the bearer token that guards `/v1`. A missing field answers 422 with '
					.'validationIssues on email/password; a wrong password answers 401 LOGIN_FAILED with an issue '
					.'on password.',
				'params' => array(
					'username' => array('required' => true, 'type' => 'string', 'description' => 'E-mail address.'),
					'password' => array('required' => true, 'type' => 'string', 'description' => 'The password.'),
					'remember' => array('required' => false, 'type' => 'string', 'description' => '1 keeps the customer signed in, where the platform supports it.'),
					'return_success' => array('required' => false, 'type' => 'string', 'description' => 'Where to go after signing in; only an address of this site is used.'),
				),
				'returns' => 'loggedIn, userId, name, redirect, areas[], csrfToken{}, refreshUrl',
				'response' => 'RuntimeLogin',
				'errors' => array(401 => 'Not signed in: `LOGIN_FAILED` for a wrong e-mail address or password, with a `validationIssues` entry on password.', 422 => 'Refused: `VALIDATION_FAILED` when the e-mail address or the password is missing, with a `REQUIRED` `validationIssues` entry per missing field.'),
			),
			array(
				'controller' => 'user', 'task' => 'logoutUser',
				'method' => 'POST', 'tag' => 'Authentication', 'status' => 200,
				'summary' => 'Log the customer out',
				'description' => 'Ends the storefront session. The cart belongs to the session, so this abandons it.',
				'params' => array(),
				'returns' => 'loggedOut',
				'response' => 'RuntimeLogout',
				'errors' => array(),
			),
		);
	}

	/**
	 * The error answers of one endpoint: status => what it means there, with the codes it carries.
	 *
	 * Every runtime failure is an RFC 9457 problem+json body (ConfigboxApiResponse), the same shape
	 * as /v1's - so the codes below are the `code` member, and a client branches on that.
	 *
	 * @param array $specific status => sentence, for the failures this endpoint adds
	 * @param bool $withPosition the endpoint reads `cartPositionId`
	 * @param string $serverCode the `code` of its 500
	 * @param bool $withLanguage the endpoint takes `languageTag`
	 * @return string[] status => description
	 */
	protected static function errors(array $specific, $withPosition, $serverCode, $withLanguage = true) {

		$errors = array();

		$bad = array();
		if ($withPosition) {
			$bad[] = '`NO_CART_POSITION` when no `cartPositionId` is sent';
		}
		if ($withLanguage) {
			$bad[] = '`UNKNOWN_LANGUAGE` for a `languageTag` the store does not have active';
		}
		if (isset($specific[400])) {
			$bad[] = $specific[400];
		}
		if ($bad) {
			$errors[400] = 'Bad request: '.implode('; ', $bad).'.';
		}

		$missing = array();
		if ($withPosition) {
			$missing[] = '`CART_POSITION_NOT_FOUND` when the position does not exist or belongs to another session or customer';
		}
		if (isset($specific[404])) {
			$missing[] = $specific[404];
		}
		if ($missing) {
			$errors[404] = 'Not found: '.implode('; ', $missing).'.';
		}

		foreach ($specific as $status => $text) {
			if ($status != 400 && $status != 404) {
				$errors[$status] = $text;
			}
		}

		if ($serverCode !== '') {
			$errors[500] = '`'.$serverCode.'`: something broke on the way. The detail is in the store\'s log, never in the answer.';
		}

		ksort($errors);

		return $errors;
	}

	/**
	 * The response shapes of the runtime endpoints, as OpenAPI components (JSON Schema 2020-12).
	 *
	 * Written from the projections in ConfigboxConfiguratorApiHelper and the controllers that send
	 * them, and checked against real answers by tests/specs/api/openapi-response-schemas.spec.ts.
	 * A key the code emits only sometimes is a property but not `required` - the comment at the
	 * emitting line says when. Change the projection, change this, in the same commit.
	 *
	 * @return array<string, array> component name => schema
	 */
	public static function getSchemas() {

		$ref = function ($name, $description = '') {
			$schema = array('$ref' => '#/components/schemas/'.$name);
			if ($description !== '') {
				$schema['description'] = $description;
			}
			return $schema;
		};

		$int = function ($description) {
			return array('type' => 'integer', 'description' => $description);
		};
		$str = function ($description) {
			return array('type' => 'string', 'description' => $description);
		};
		$bool = function ($description) {
			return array('type' => 'boolean', 'description' => $description);
		};
		$listOf = function ($items, $description) {
			return array('type' => 'array', 'items' => $items, 'description' => $description);
		};
		$object = function (array $properties, array $required, $description) {
			$schema = array('type' => 'object', 'description' => $description, 'properties' => $properties);
			if ($required) {
				$schema['required'] = $required;
			}
			return $schema;
		};

		$selectionValue = array(
			'type' => array('string', 'integer', 'number', 'null'),
			'description' => 'A stored selection: the answer id for a question with answers, otherwise the value '
				.'itself. Normally a string (send it back as it is); null when there is none. Engine-reported '
				.'values (`previous`, `autoChanges`) can arrive as a number.',
		);

		$scalar = array(
			'type' => array('string', 'number', 'integer', 'boolean', 'null'),
			'description' => 'A value as the rule holds it: an answer id, a number, a text, a flag.',
		);

		$questionRef = $object(array(
			'questionId' => $int('The question.'),
			'title' => $str('Its title.'),
		), array('questionId', 'title'), 'A question, named.');

		$schemas = array();

		$schemas['RuntimeMoney'] = $object(array(
			'net' => array('type' => array('string', 'null'), 'pattern' => '^-?[0-9]+\\.[0-9]{2}$',
				'description' => 'The net amount as a decimal string ("1040.00"); null when there is no figure.'),
			'gross' => array('type' => array('string', 'null'), 'pattern' => '^-?[0-9]+\\.[0-9]{2}$',
				'description' => 'The gross amount, tax included; null when there is no figure.'),
			'tax' => array('type' => array('string', 'null'), 'pattern' => '^-?[0-9]+\\.[0-9]{2}$',
				'description' => 'gross - net; null unless both exist.'),
			'currency' => $str('ISO 4217 code of the customer\'s currency, e.g. EUR.'),
			'formatted' => array('type' => array('string', 'null'),
				'description' => 'The figure this customer is shown - net in B2B mode, gross in B2C - formatted for display. Null when there is no figure.'),
		), array('net', 'gross', 'tax', 'currency', 'formatted'), 'An amount of money. Amounts are strings so no float rounding touches them.');

		$schemas['RuntimePricing'] = $object(array(
			'quantity' => $int('How many of the configured product.'),
			'perItem' => $ref('RuntimeMoney', 'One item.'),
			'total' => $ref('RuntimeMoney', 'perItem x quantity.'),
			'recurring' => $ref('RuntimeMoney', 'The recurring price, e.g. per month. Only for products that have one and show it.'),
		), array('quantity', 'perItem', 'total'), 'What the configuration costs. Present only for a customer who may see this product\'s prices.');

		$schemas['RuntimeVisualization'] = $object(array(
			'cartPositionId' => $int('The configuration.'),
			'productId' => $int('Its product.'),
			'type' => $str('The product\'s visualization type: `none`, `composite` or `generated`.'),
			'state' => array('type' => 'string', 'enum' => array('ready', 'none', 'failed'),
				'description' => '`ready`: `imageUrl`, `modelUrl` or both are set. `none`: there is no picture of this configuration. `failed`: it could not be made now; asking again after half a minute can work.'),
			'imageUrl' => array('type' => array('string', 'null'), 'description' => 'Address of the picture (PNG, JPEG or WebP). It changes with the selections and may be cached.'),
			'modelUrl' => array('type' => array('string', 'null'), 'description' => 'Address of the 3D model, a GLB file (binary glTF 2.0).'),
			'productImageUrl' => array('type' => array('string', 'null'), 'description' => 'The product\'s own image, to show when there is no picture.'),
			'alt' => $str('The product\'s title, as the text alternative.'),
		), array('cartPositionId', 'productId', 'type', 'state', 'imageUrl', 'modelUrl', 'productImageUrl', 'alt'), 'The picture of a configuration.');

		$schemas['RuntimeProduct'] = $object(array(
			'id' => $int('The product id.'),
			'title' => $str('Its title, in the requested language.'),
			'sku' => $str('Its SKU; empty when it has none.'),
			'isConfigurable' => $bool('Whether it has questions to answer.'),
			'isPublished' => $bool('False for a product the store has not published or has taken off the shop. It is answered without its questions.'),
			'firstPageId' => $int('The configurator page to show first; 0 when there is none.'),
			'priceDependsOnConfiguration' => $bool('True when the product has no price of its own - then `basePrice` carries no figure and `fromPrice` says what the starting configuration costs. Absent when prices are hidden.'),
			'basePrice' => $ref('RuntimeMoney', 'The product\'s own price, before any answer. Absent when prices are hidden.'),
			'fromPrice' => $ref('RuntimeMoney', 'What the starting configuration (the preset answers) costs. Only when `priceDependsOnConfiguration` is true and that configuration has a price.'),
			'aiAdvice' => $str('What the store wants an AI assistant to know about this product. Addressed to the machine, never to show. Only when the store wrote some.'),
		), array('id', 'title', 'sku', 'isConfigurable', 'isPublished', 'firstPageId'), 'The product as a runtime client reads it.');

		$schemas['RuntimeAnswer'] = $object(array(
			'id' => $int('The answer id - what you send as `selection`.'),
			'title' => $str('Its title.'),
			'sku' => $str('Its SKU; empty when it has none.'),
			'ordering' => $int('Its position among the question\'s answers.'),
			'isDefault' => $bool('Preselected when the configuration starts.'),
			'description' => $str('Its description. Only when it has one.'),
			'available' => $bool('In stock / obtainable. False with `selectable` true means "can be ordered, shows a note".'),
			'availableFrom' => array('type' => 'string', 'format' => 'date', 'description' => 'When an unavailable answer becomes available. Only when known.'),
			'applies' => $bool('Whether the rules currently allow it. Only with a configuration (not in getStructure).'),
			'isSelected' => $bool('Whether it is the current selection. Only with a configuration.'),
			'selectable' => $bool('**The one to read**: the rules allow it AND availability does not block it.'),
			'price' => $ref('RuntimeMoney', 'What picking it adds. Absent when question prices are hidden.'),
		), array('id', 'title', 'sku', 'ordering', 'isDefault', 'available', 'selectable'), 'One answer of a question.');

		$schemas['RuntimeQuestion'] = $object(array(
			'id' => $int('The question id.'),
			'type' => $str('The question type, e.g. radiobuttons, checkbox, textbox, slider, calendar, upload, choices - or a custom one.'),
			'title' => $str('Its title.'),
			'description' => $str('Its description; may be empty or HTML.'),
			'pageId' => $int('The page it is on.'),
			'ordering' => $int('Its position on the page.'),
			'required' => $bool('Must be answered before the configuration can be finished (when it applies).'),
			'unit' => $str('The unit of a typed value, e.g. mm; empty when none.'),
			'showInOverview' => $bool('Listed in the cart and order overviews.'),
			'constraints' => array('type' => 'object', 'description' => 'Validation bounds in force. Absent when there are none. A question type may add keys of its own (the slider\'s `steps`, the upload\'s `extensions`, `maxSizeMb`).',
				'properties' => array(
					'inputRestriction' => $str('What a typed value may be: plaintext, integer, decimal.'),
					'min' => array('type' => array('number', 'string'), 'description' => 'The lowest value accepted - for a calendar question the earliest date, YYYY-MM-DD. Only when one is set.'),
					'max' => array('type' => array('number', 'string'), 'description' => 'The highest value accepted - for a calendar question the latest date, YYYY-MM-DD. Only when one is set.'),
				),
				'additionalProperties' => true),
			'selectionFormat' => $str('The exact value format of a structured selection, in words. Only for types that have one.'),
			'selectionSchema' => array('type' => 'object', 'additionalProperties' => true,
				'description' => 'A JSON Schema of the stored selection value. Only for types that declare one.'),
			'takesSelection' => array('type' => 'boolean', 'const' => false,
				'description' => 'The question only shows something and cannot be answered: read `displayText`. Only when false.'),
			'displayValues' => array('type' => 'object', 'additionalProperties' => array('type' => 'string'),
				'description' => 'Figures the question shows for the configuration as it stands, by name, formatted for the customer. Only with a configuration, and only for types that show some (`calculatedinfo`).'),
			'displayUnits' => array('type' => 'object', 'additionalProperties' => array('type' => 'string'),
				'description' => 'The unit of each of those figures that has one, by the same names. `displayText` already has them in it.'),
			'displayText' => $str('What the question tells the customer, with those figures in it, as plain text. Only with a configuration, and only for types that show something.'),
			'drivesCartQuantity' => array('type' => 'boolean', 'const' => true,
				'description' => 'This question\'s selection is the cart line\'s quantity - change it here, not on the cart. Only when true.'),
			'choices' => $listOf(array('type' => 'string'), 'The values a type with an enumerable list (not answer records) accepts. Only for such types.'),
			'applies' => $bool('Whether the rules currently show it. Only with a configuration.'),
			'answered' => $bool('Whether it has a selection. Only with a configuration.'),
			'selection' => $selectionValue,
			'outputValue' => $str('The selection as a human reads it (an answer title, a formatted date). Only with a configuration.'),
			'answers' => $listOf($ref('RuntimeAnswer'), 'Its published answers. Only for questions with answer records.'),
		), array('id', 'type', 'title', 'description', 'pageId', 'ordering', 'required', 'unit', 'showInOverview'), 'One question.');

		$schemas['RuntimePage'] = $object(array(
			'id' => $int('The page id.'),
			'title' => $str('Its title.'),
			'ordering' => $int('Its position in the product.'),
			'questions' => $listOf($ref('RuntimeQuestion'), 'Its published questions, in order.'),
		), array('id', 'title', 'ordering', 'questions'), 'One configurator page.');

		$schemas['RuntimeOpenQuestion'] = $object(array(
			'questionId' => $int('The question.'),
			'title' => $str('Its title.'),
			'pageId' => $int('The page it is on.'),
			'productId' => $int('The product.'),
			'reason' => array('type' => 'string', 'enum' => array('REQUIRED_UNANSWERED'), 'description' => 'Why it is open.'),
			'message' => $str('The same, in words for the customer.'),
		), array('questionId', 'title', 'pageId', 'productId', 'reason', 'message'), 'A question that blocks finishing: required, applying and unanswered.');

		$schemas['RuntimeStructure'] = $object(array(
			'product' => $ref('RuntimeProduct'),
			'pages' => $listOf($ref('RuntimePage'), 'The pages, in order.'),
		), array('product', 'pages'), 'The static shape of a product: what exists, not what applies.');

		$start = $schemas['RuntimeStructure'];
		$start['description'] = 'The structure with the live state of the new configuration folded in, and the handle for every later call.';
		$start['properties'] += array(
			'cartPositionId' => $int('**The handle** for every other configurator call.'),
			'productId' => $int('The product.'),
			'cartId' => $int('The cart the configuration belongs to.'),
			'firstPageId' => $int('The page to show first.'),
			'openQuestions' => $listOf($ref('RuntimeOpenQuestion'), 'What still has to be answered.'),
			'complete' => $bool('True when nothing is open.'),
		);
		$start['required'] = array_merge($start['required'], array('cartPositionId', 'productId', 'cartId', 'firstPageId', 'openQuestions', 'complete'));
		$schemas['RuntimeStart'] = $start;

		$schemas['RuntimeQuestions'] = $object(array(
			'cartPositionId' => $int('The configuration.'),
			'productId' => $int('Its product.'),
			'questions' => $listOf($ref('RuntimeQuestion'), 'The questions with their live state, in page and ordering order.'),
			'count' => $int('How many.'),
		), array('cartPositionId', 'productId', 'questions', 'count'), 'The questions as they stand.');

		$schemas['RuntimeSelectionEntry'] = $object(array(
			'questionId' => $int('The question.'),
			'questionTitle' => $str('Its title.'),
			'type' => $str('Its type.'),
			'pageId' => $int('Its page.'),
			'selection' => $selectionValue,
			'outputValue' => $str('The selection in words.'),
			'price' => $ref('RuntimeMoney', 'What this selection adds. Absent when question prices are hidden.'),
		), array('questionId', 'questionTitle', 'type', 'pageId', 'selection', 'outputValue'), 'One answered question.');

		$idTitleMap = array('type' => 'object', 'additionalProperties' => array('type' => 'string'),
			'description' => 'Answer id => title.');

		$schemas['RuntimeAvailability'] = $object(array(
			'id' => $int('The question.'),
			'title' => $str('Its title.'),
			'type' => $str('Its type.'),
			'required' => $bool('Required.'),
			'answered' => $bool('Has a selection.'),
			'selectable' => array('description' => 'Answers that can be picked now: answer id => title. Absent when there are none.') + $idTitleMap,
			'unselectable' => array('description' => 'Answers that cannot be picked now. Absent when there are none.') + $idTitleMap,
		), array('id', 'title', 'type', 'required', 'answered'), 'What can still be picked for one applying question. A question with neither list has no answer records.');

		$schemas['RuntimeConfiguration'] = $object(array(
			'cartPositionId' => $int('The configuration.'),
			'productId' => $int('Its product.'),
			'cartId' => $int('Its cart.'),
			'quantity' => $int('How many of the configured product.'),
			'finished' => $bool('Finished and in the cart.'),
			'selections' => $listOf($ref('RuntimeSelectionEntry'), 'The answered questions, in page and ordering order.'),
			'openQuestions' => $listOf($ref('RuntimeOpenQuestion'), 'What still has to be answered.'),
			'complete' => $bool('True when nothing is open.'),
			'availability' => $listOf($ref('RuntimeAvailability'), 'Only with `includeAvailability=1`.'),
			'price' => $ref('RuntimePricing', 'Absent when prices are hidden.'),
		), array('cartPositionId', 'productId', 'cartId', 'quantity', 'finished', 'selections', 'openQuestions', 'complete'), 'Where one configuration stands.');

		$schemas['RuntimeConfigurationLink'] = $object(array(
			'cartPositionId' => $int('The configuration.'),
			'url' => $str('The full link. It holds the selections and never expires.'),
			'shortUrl' => array('type' => array('string', 'null'), 'description' => 'The short link; null where the store has switched short links off.'),
			'shortUrlExpiresAt' => array('type' => array('string', 'null'), 'description' => 'Until when the short link works, ISO 8601 in UTC.'),
			'message' => $str('How long the short link works, in words.'),
		), array('cartPositionId', 'url', 'shortUrl', 'shortUrlExpiresAt', 'message'), 'Links to one configuration.');

		$schemas['RuntimeOpenedLink'] = $object(array(
			'status' => array('type' => 'string', 'enum' => array('opened', 'unchanged', 'expired', 'invalid'), 'description' => '`opened`: a new configuration. `unchanged`: the session\'s configuration is the same already. `expired`: a short link past its date. `invalid`: no link of this product.'),
			'cartPositionId' => $int('The configuration; 0 for `expired` and `invalid`.'),
			'leftOut' => $listOf(array('type' => 'string'), 'Titles of the questions whose selection was left out.'),
			'leftOutCount' => $int('How many were left out, questions that no longer exist included.'),
			'leftOutQuestions' => $listOf($object(array(
				'questionId' => $int('The question.'),
				'title' => $str('Its title.'),
				'selection' => $str('The title of the answer that was left out; empty when the store does not offer it any more, and for questions without answers.'),
				'pageId' => $int('The page it is on.'),
				'applies' => $bool('Whether the customer can answer it now.'),
				'isFile' => $bool('Whether it asks for a file.'),
			), array('questionId', 'title', 'selection', 'pageId', 'applies', 'isFile'), 'A question whose selection was left out.'), 'The questions of `leftOut` in detail.'),
			'message' => $str('What to tell the customer, as plain text; empty when there is nothing to say.'),
			'html' => $str('The same as the store\'s own note, for its configurator page.'),
		), array('status', 'cartPositionId', 'leftOut', 'leftOutCount', 'leftOutQuestions', 'message', 'html'), 'What became of a link.');

		$schemas['RuntimeOpenQuestions'] = $object(array(
			'cartPositionId' => $int('The configuration.'),
			'openQuestions' => $listOf($ref('RuntimeOpenQuestion'), 'What still has to be answered.'),
			'count' => $int('How many.'),
			'complete' => $bool('True when nothing is open.'),
		), array('cartPositionId', 'openQuestions', 'count', 'complete'), 'The questions that block finishing.');

		$schemas['RuntimeBlocker'] = $object(array(
			'questionId' => $int('The question to change.'),
			'title' => $str('Its title.'),
			'needs' => $object(array(
				'field' => $str('What of it the rule reads, e.g. selected.'),
				'operator' => $str('The comparison.'),
				'operatorText' => $str('The comparison in words.'),
				'value' => $scalar,
				'valueLabel' => $str('The value in words (an answer title).'),
			), array('field', 'operator', 'operatorText', 'value', 'valueLabel'), 'What the rule wants.'),
			'currently' => $str('What it holds now, in words.'),
			'forAnswerId' => $int('In `blockedBy`: the answer this blocker is about; absent when it is the question\'s own rule.'),
		), array('questionId', 'title', 'needs', 'currently'), 'A failing condition, as something to do: "select X for question Y".');

		$schemas['RuntimeRuleItem'] = $object(array(
			'kind' => array('type' => 'string', 'enum' => array('condition', 'combinator', 'group'), 'description' => 'condition, combinator (and/or between its neighbours) or group (brackets).'),
			'conditions' => $listOf($ref('RuntimeRuleItem'), 'A group\'s items.'),
			'operator' => $str('A combinator\'s and/or; a condition\'s comparison.'),
			'type' => $str('The condition type, e.g. questionProperty, calculation, dateDifference, customerGroup.'),
			'satisfied' => $bool('Whether the condition holds now.'),
			'unknownType' => $bool('The condition type is not installed. Only then.'),
			'operatorText' => $str('The comparison in words.'),
			'value' => $scalar,
			'field' => $str('What the condition reads.'),
			'fieldTitle' => $str('That, in words.'),
			'answerId' => $int('The answer a per-answer field is about.'),
			'question' => $object(array('id' => $int('The question.'), 'title' => $str('Its title.')), array('id', 'title'), 'The question a question condition reads.'),
			'valueLabel' => $str('The value in words.'),
			'currentValue' => $scalar,
			'currentValueLabel' => $str('What the configuration holds, in words.'),
			'calculationId' => $int('The calculation a calculation condition reads.'),
			'fromQuestionId' => array('type' => array('integer', 'string'), 'description' => 'A date difference: the question the days are counted from, or "today".'),
			'toQuestionId' => array('type' => array('integer', 'string'), 'description' => 'A date difference: the question the days are counted to, or "today".'),
		), array('kind'), 'One item of a rule. Which members are present depends on `kind` and the condition type.');

		$schemas['RuntimeRule'] = $object(array(
			'hasRule' => $bool('False when there is no rule - then it always holds.'),
			'satisfied' => $bool('The engine\'s verdict on the whole rule.'),
			'negated' => $bool('The rule is negated as a whole.'),
			'conditions' => $listOf($ref('RuntimeRuleItem'), 'The rule taken apart.'),
			'blockers' => $listOf($ref('RuntimeBlocker'), 'The failing conditions, when the rule does not hold.'),
			'malformed' => $bool('The stored rule could not be read. Only then.'),
		), array('hasRule', 'satisfied', 'negated', 'conditions', 'blockers'), 'A rule and its verdict.');

		$schemas['RuntimeExplanation'] = $object(array(
			'cartPositionId' => $int('The configuration.'),
			'questionId' => $int('The question.'),
			'title' => $str('Its title.'),
			'type' => $str('Its type.'),
			'pageId' => $int('Its page.'),
			'required' => $bool('Required.'),
			'applies' => $bool('Whether it applies now.'),
			'answered' => $bool('Has a selection.'),
			'selection' => $selectionValue,
			'rule' => $ref('RuntimeRule', 'The question\'s own rule.'),
			'answers' => $listOf($object(array(
				'id' => $int('The answer.'),
				'title' => $str('Its title.'),
				'applies' => $bool('Its rule holds.'),
				'available' => $bool('Obtainable.'),
				'selectable' => $bool('Can be picked now.'),
				'isSelected' => $bool('The current selection.'),
				'rule' => $ref('RuntimeRule', 'The answer\'s rule.'),
			), array('id', 'title', 'applies', 'available', 'selectable', 'isSelected', 'rule'), 'One answer, explained.'), 'Only for questions with answer records.'),
			'blockedBy' => $listOf($ref('RuntimeBlocker'), '**The summary to act on**: every failing condition of the question and its non-applying answers.'),
		), array('cartPositionId', 'questionId', 'title', 'type', 'pageId', 'required', 'applies', 'answered', 'selection', 'rule', 'blockedBy'), 'Why a question (and each answer) is or is not available.');

		$change = $object(array(
			'questionId' => $int('The question.'),
			'title' => $str('Its title.'),
			'pageId' => $int('Its page.'),
			'required' => $bool('Required.'),
		), array('questionId', 'title', 'pageId', 'required'), 'A question that would appear or disappear.');

		$inconsistency = $object(array(
			'questionId' => $int('The question.'),
			'questionTitle' => $str('Its title.'),
			'currentValue' => $str('What it holds now, in words.'),
			'newSelection' => $selectionValue,
			'newValue' => $str('The replacement in words. Only in `wouldReplace`.'),
		), array('questionId', 'questionTitle', 'currentValue'), 'A selection the rules would clear or replace.');

		$schemas['RuntimePreview'] = $object(array(
			'cartPositionId' => $int('The configuration.'),
			'questionId' => $int('The question.'),
			'selection' => $selectionValue,
			'outputValue' => $str('The previewed selection in words.'),
			'committed' => array('type' => 'boolean', 'const' => false, 'description' => 'Always false: nothing was changed.'),
			'wouldBeAccepted' => $bool('Whether setSelection would take this value.'),
			'rejection' => $object(array(
				'code' => array('type' => 'string', 'enum' => array('SELECTION_REJECTED'), 'description' => 'Why not.'),
				'message' => $str('Why not, in words.'),
			), array('code', 'message'), 'Only when `wouldBeAccepted` is false.'),
			'effects' => $object(array(
				'appear' => $listOf($change, 'Questions the rules would show.'),
				'disappear' => $listOf($change, 'Questions the rules would hide.'),
				'wouldClear' => $listOf($inconsistency, 'Selections the rules would clear.'),
				'wouldReplace' => $listOf($inconsistency, 'Selections the rules would swap.'),
			), array('appear', 'disappear', 'wouldClear', 'wouldReplace'), 'What else would move.'),
			'openQuestions' => $object(array(
				'before' => $listOf($ref('RuntimeOpenQuestion'), 'Open now.'),
				'after' => $listOf($ref('RuntimeOpenQuestion'), 'Open after the change.'),
			), array('before', 'after'), 'Open questions, before and after.'),
			'price' => $object(array(
				'before' => $ref('RuntimePricing'),
				'after' => $ref('RuntimePricing'),
			), array('before', 'after'), 'The price, before and after. Absent when prices are hidden.'),
		), array('cartPositionId', 'questionId', 'selection', 'outputValue', 'committed', 'wouldBeAccepted', 'effects', 'openQuestions'), 'What a selection would do, without doing it.');

		$schemas['RuntimeDependencies'] = $object(array(
			'productId' => $int('The product.'),
			'questions' => $listOf($object(array(
				'questionId' => $int('The question.'),
				'title' => $str('Its title.'),
				'hasRule' => $bool('It has a rule of its own.'),
				'dependsOn' => $listOf($questionRef, 'Questions its rule or its answers\' rules read.'),
				'affects' => $listOf($questionRef, 'Questions whose rules read it.'),
			), array('questionId', 'title', 'hasRule', 'dependsOn', 'affects'), 'One question in the graph.'), 'Every question of the product.'),
			'roots' => $listOf($questionRef, 'Questions that depend on nothing.'),
			'decisionOrder' => $listOf($questionRef, 'A topological order: decide in this order and nothing is invalidated later.'),
			'cycles' => $listOf($questionRef, 'Questions whose rules reference each other and cannot be ordered.'),
		), array('productId', 'questions', 'roots', 'decisionOrder', 'cycles'), 'The influence graph of a product\'s rules.');

		$schemas['RuntimeSelectionAccepted'] = $object(array(
			'cartPositionId' => $int('The configuration.'),
			'accepted' => array('type' => 'boolean', 'const' => true, 'description' => 'The selection was stored.'),
			'question' => $object(array(
				'id' => $int('The question.'),
				'selection' => $selectionValue,
				'outputValue' => $str('In words.'),
			), array('id', 'selection', 'outputValue'), 'The selection as stored.'),
			'previous' => $object(array(
				'selection' => $selectionValue,
				'outputValue' => $str('In words.'),
			), array('selection', 'outputValue'), 'What it was before.'),
			'autoChanges' => $object(array(
				'applied' => $listOf($object(array(
					'questionId' => $int('The question.'),
					'selection' => $selectionValue,
					'outputValue' => $str('In words.'),
				), array('questionId', 'selection', 'outputValue'), 'A selection the rules set.'), 'Selections the rules set or swapped as a consequence.'),
				'cleared' => $listOf($object(array(
					'questionId' => $int('The question.'),
					'previousSelection' => $selectionValue,
				), array('questionId', 'previousSelection'), 'A selection the rules removed.'), 'Selections the rules removed.'),
			), array('applied', 'cleared'), '**Read this**: what else changed.'),
			'openQuestions' => $listOf($ref('RuntimeOpenQuestion'), 'What still has to be answered.'),
			'complete' => $bool('True when nothing is open.'),
			'price' => $ref('RuntimePricing', 'Absent when prices are hidden.'),
		), array('cartPositionId', 'accepted', 'question', 'previous', 'autoChanges', 'openQuestions', 'complete'), 'The selection was taken.');

		$schemas['RuntimeSelectionNeedsConfirmation'] = $object(array(
			'cartPositionId' => $int('The configuration.'),
			'accepted' => array('type' => 'boolean', 'const' => false, 'description' => 'Nothing was changed.'),
			'needsConfirmation' => array('type' => 'boolean', 'const' => true, 'description' => 'Repeat with `confirmed=1` to go ahead.'),
			'confirmationText' => $str('What would happen, in words for the customer.'),
			'affects' => $listOf($object(array(
				'questionId' => $int('The question.'),
				'questionTitle' => $str('Its title.'),
				'currentValue' => $str('What it holds now, in words.'),
				'action' => array('type' => 'string', 'enum' => array('CLEAR', 'REPLACE'), 'description' => 'What would happen to it.'),
				'reason' => $str('Why, as the engine\'s reason code.'),
				'message' => $str('A message for the customer. Only for some reasons.'),
				'replacement' => $object(array(
					'selection' => $selectionValue,
					'outputValue' => $str('In words.'),
				), array('selection', 'outputValue'), 'The replacement. Only for REPLACE.'),
			), array('questionId', 'questionTitle', 'currentValue', 'action', 'reason'), 'A selection the change would undo.'), 'The selections the change would undo.'),
		), array('cartPositionId', 'accepted', 'needsConfirmation', 'confirmationText', 'affects'), 'The change would undo other selections and needs confirmation.');

		$schemas['RuntimeSelectionResult'] = array(
			'description' => 'Either the selection was taken (`accepted: true`), or it needs confirmation first (`accepted: false`) - both are a 200.',
			'oneOf' => array($ref('RuntimeSelectionAccepted'), $ref('RuntimeSelectionNeedsConfirmation')),
		);

		$schemas['RuntimeCartLine'] = $object(array(
			'cartPositionId' => $int('The line - the handle for quantity, edit, copy, remove.'),
			'productId' => $int('The product.'),
			'title' => $str('The product title.'),
			'quantity' => $int('How many.'),
			'isConfigurable' => $bool('Whether it has a configuration.'),
			'selections' => $listOf($object(array(
				'questionId' => $int('The question.'),
				'questionTitle' => $str('Its title.'),
				'selection' => $selectionValue,
				'outputValue' => $str('In words.'),
			), array('questionId', 'questionTitle', 'selection', 'outputValue'), 'One selection.'), 'The selections marked "show in overview" only - a summary. getConfiguration has them all.'),
			'configurationCode' => array('type' => array('string', 'null'), 'description' => 'The configuration code of the line. NULL when the product has none, or it is made only with the quote or order.'),
			'lineTotal' => $ref('RuntimeMoney', 'quantity x unit price after the customer group\'s discount. Absent when prices are hidden.'),
			'taxRate' => array('type' => array('string', 'null'), 'description' => 'The rate of the tax in lineTotal.tax, as a percentage ("19.00"). Absent when prices are hidden.'),
		), array('cartPositionId', 'productId', 'title', 'quantity', 'isConfigurable', 'selections', 'configurationCode'), 'One cart line.');

		$schemas['RuntimeCart'] = $object(array(
			'cartId' => $int('The cart; 0 when the session has none yet.'),
			'positions' => $listOf($ref('RuntimeCartLine'), 'The finished lines.'),
			'itemCount' => $int('How many lines.'),
			'url' => array('type' => 'string', 'description' => 'The absolute address of the cart page, to hand to the customer. Absent when there is no cart yet.'),
			'totals' => $object(array(
				'items' => $ref('RuntimeMoney', 'The lines after discounts. NOT a grand total: delivery and payment are priced in checkout.'),
				'taxes' => $listOf($object(array(
					'rate' => $str('The rate, as a percentage ("19.00").'),
					'amount' => $str('The tax at that rate, as a decimal string.'),
					'currency' => $str('ISO 4217 code.'),
					'formatted' => $str('The amount for display.'),
				), array('rate', 'amount', 'currency', 'formatted'), 'Tax at one rate.'), 'The tax in `items`, per rate.'),
				'discount' => array('oneOf' => array($ref('RuntimeMoney', ''), array('type' => 'null')), 'description' => 'With Commerce on: the customer group\'s discount on the whole cart, as the quote or order will carry it (already taken off `items`); null without one. Absent with Commerce off.'),
				'taxBasis' => $object(array(
					'addressId' => $int('The delivery address the tax is worked out for; 0 when none is known (the customer account\'s country is used).'),
					'place' => $str('That address as "City, Country", empty when none is known.'),
					'countryCode' => $str('Its ISO 3166 country code, empty when none is known.'),
					'assumed' => array('type' => 'boolean', 'description' => 'True: no address was chosen yet, this is the customer\'s default one - checkout works the tax out again for the address chosen there.'),
					'treatment' => $str('How the order would be taxed: domestic, intra_eu_exempt, export_exempt, standard or exempt.'),
					'exempt' => array('type' => 'boolean', 'description' => 'True when no VAT is charged (export, intra-Community supply).'),
					'note' => $str('The note a VAT-free document carries (Article 138 or 146), empty when VAT is charged.'),
					'text' => $str('The same in one sentence for the customer.'),
				), array('addressId', 'place', 'countryCode', 'assumed', 'treatment', 'exempt', 'note', 'text'), 'With Commerce on: which address the tax in `items` is worked out for. Absent with Commerce off.'),
			), array('items', 'taxes'), 'Absent when any line hides its prices, or the customer may not see prices.'),
		), array('cartId', 'positions', 'itemCount'), 'The session\'s cart.');

		$schemas['RuntimeFinished'] = $object(array(
			'cartPositionId' => $int('The configuration, now a cart line.'),
			'cartId' => $int('Its cart.'),
			'finished' => array('type' => 'boolean', 'const' => true, 'description' => 'Always true.'),
			'cart' => $ref('RuntimeCart'),
			'cartUrl' => $str('The cart page, site-relative.'),
		), array('cartPositionId', 'cartId', 'finished', 'cart', 'cartUrl'), 'The configuration is in the cart.');

		$schemas['RuntimeQuantityChanged'] = $object(array(
			'cartPositionId' => $int('The line.'),
			'quantity' => $int('Its new quantity.'),
			'cart' => $ref('RuntimeCart'),
			'position' => $ref('RuntimeCartLine', 'The line as it now stands. Absent when the line is not a finished cart line.'),
		), array('cartPositionId', 'quantity', 'cart'), 'The quantity was changed.');

		$schemas['RuntimeLineRemoved'] = $object(array(
			'cartPositionId' => $int('The line that was removed.'),
			'removed' => array('type' => 'boolean', 'const' => true, 'description' => 'Always true.'),
			'cart' => $ref('RuntimeCart', 'The cart as it now stands.'),
		), array('cartPositionId', 'removed', 'cart'), 'The line was removed.');

		$schemas['RuntimeLineCopied'] = $object(array(
			'cartPositionId' => $int('**The new line** - a configuration in progress.'),
			'sourceCartPositionId' => $int('The line it was copied from.'),
			'productId' => $int('The product.'),
			'pageId' => $int('The page to show first.'),
			'configuratorUrl' => $str('The configurator page for it, site-relative.'),
			'configuration' => $ref('RuntimeConfiguration', 'The copy\'s configuration.'),
		), array('cartPositionId', 'sourceCartPositionId', 'productId', 'pageId', 'configuratorUrl', 'configuration'), 'The copy, open for configuration.');

		$schemas['RuntimeLineReopened'] = $object(array(
			'cartPositionId' => $int('The line, open for configuration again.'),
			'productId' => $int('The product.'),
			'pageId' => $int('The page to show (`page_id` if sent, else the first).'),
			'configuratorUrl' => $str('The configurator page for it, site-relative.'),
			'configuration' => $ref('RuntimeConfiguration'),
		), array('cartPositionId', 'productId', 'pageId', 'configuratorUrl', 'configuration'), 'The line is open for editing.');

		$schemas['RuntimeLogin'] = $object(array(
			'loggedIn' => array('type' => 'boolean', 'const' => true, 'description' => 'Always true.'),
			'userId' => array('type' => array('integer', 'string'), 'description' => 'The customer\'s ConfigBox user id.'),
			'name' => $str('The name to greet them with.'),
			'redirect' => $str('Where to send them: `return_success` when it is an address of this site, else their first area.'),
			'areas' => $listOf($object(array(
				'key' => $str('partner, customer or account.'),
				'title' => $str('The link text.'),
				'url' => $str('The address.'),
			), array('key', 'title', 'url'), 'One area.'), 'The account areas open to them.'),
			'csrfToken' => $object(array(
				'name' => $str('The form field name.'),
				'value' => $str('Its value.'),
			), array('name', 'value'), 'The new session\'s form token - the old one is void after signing in.'),
			'refreshUrl' => $str('A light page of this site in the new session.'),
		), array('loggedIn', 'userId', 'name', 'redirect', 'areas', 'csrfToken'), 'Signed in. `meta.feedback` carries the message to show.');

		$schemas['RuntimeLogout'] = $object(array(
			'loggedOut' => array('type' => 'boolean', 'const' => true, 'description' => 'Always true.'),
		), array('loggedOut'), 'Signed out.');

		return $schemas;
	}

}
