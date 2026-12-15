<?php
defined('CB_VALID_ENTRY') or die();

/**
 * Turns the OpenAPI document into a Postman Collection v2.1.
 *
 * WHY BOTH, WHEN POSTMAN IMPORTS OPENAPI
 * --------------------------------------
 * It does, and the OpenAPI file is the better thing to hand a client generator. But an imported
 * OpenAPI collection arrives generic: no auth filled in, no variables set, `{id}` left as literal
 * text in the URL, and folder names taken from tags without their descriptions. A collection built
 * on purpose arrives ready - bearer auth wired to a variable, `{{baseUrl}}` pointing at the store
 * that generated it, path parameters as real Postman `:id` variables with descriptions, and each
 * folder carrying the prose that explains the group.
 *
 * One source either way: this reads the OpenAPI document rather than the models, so the two
 * artifacts cannot describe different APIs. If a path is missing here, it was missing there.
 *
 * WHAT POSTMAN ACTUALLY USES
 * --------------------------
 * Researched rather than guessed, because most of the schema is optional and only some of it
 * changes what the app does:
 *
 *   - `info.schema` MUST be the v2.1 URL or the import is rejected outright.
 *   - `auth` at collection level cascades to every request; individual requests inherit unless they
 *     set their own. The runtime endpoints set `auth: noauth`, because they are session-based and a
 *     stray bearer header on them is confusing rather than harmless.
 *   - `variable` entries become the collection's Variables tab. This is what makes "point it at my
 *     store" one edit instead of a find-and-replace.
 *   - `url` must be given as the STRUCTURED form (host/path/query arrays). Postman will parse a raw
 *     string, but only the structured form makes query parameters editable in the UI with their
 *     descriptions attached - which is most of the value of a collection over a list of URLs.
 *   - `:name` in a path segment is a Postman path variable; `{name}` is literal text. Converting is
 *     the difference between a request you can run and one you must hand-edit first.
 *   - `response` entries become saved examples, which is what makes a collection browsable offline.
 *
 * @see ConfigboxOpenApiHelper  the source document
 * @see docs/technical/com_configbox_http_api.md
 */
class ConfigboxPostmanHelper {

	/** The only schema URL Postman accepts for v2.1. */
	const SCHEMA = 'https://schema.getpostman.com/json/collection/v2.1.0/collection.json';

	/** Every endpoint the API describes - for the store's own developers and integrators. */
	const AUDIENCE_ALL = 'all';

	/**
	 * Only what a key made in a customer or sales-partner account can reach: the index and /v1/my.
	 * Such a key is refused everywhere else (ConfigboxControllerApiv1::$customerKeyAllowed), so a
	 * collection listing the entity and commerce endpoints would hand a customer 90 requests that
	 * all answer 403.
	 */
	const AUDIENCE_ACCOUNT = 'account';

	/**
	 * Builds the collection.
	 *
	 * @param array|null $document An OpenAPI document; built fresh when omitted
	 * @param string     $audience AUDIENCE_ALL or AUDIENCE_ACCOUNT
	 * @return array
	 */
	public static function buildCollection($document = null, $audience = self::AUDIENCE_ALL) {

		if ($document === null) {
			$document = ConfigboxOpenApiHelper::buildDocument();
		}

		if ($audience === self::AUDIENCE_ACCOUNT) {
			$document['paths'] = array_filter($document['paths'], function ($path) {
				return $path === '/v1/' || $path === '/v1/my' || strpos($path, '/v1/my/') === 0;
			}, ARRAY_FILTER_USE_KEY);
		}

		$folders = array();

		// Tag order decides folder order, so the document's deliberate ordering (Discovery first,
		// then the runtime flow, then the entity groups) survives into the app.
		foreach ($document['tags'] as $tag) {
			$folders[$tag['name']] = array(
				'name' => $tag['name'],
				'description' => isset($tag['description']) ? $tag['description'] : '',
				'item' => array(),
			);
		}

		foreach ($document['paths'] as $path => $operations) {
			foreach ($operations as $method => $operation) {

				// An HTML page for browsers (the Swagger UI page), not a request worth running here.
				if (!empty($operation['x-configbox-browser-page'])) {
					continue;
				}

				$tagName = isset($operation['tags'][0]) ? $operation['tags'][0] : 'Other';

				if (!isset($folders[$tagName])) {
					$folders[$tagName] = array('name' => $tagName, 'description' => '', 'item' => array());
				}

				$folders[$tagName]['item'][] = self::buildRequest($path, $method, $operation, $document);
			}
		}

		// An empty folder is noise in the sidebar.
		$items = array();
		foreach ($folders as $folder) {
			if (count($folder['item'])) {
				$items[] = $folder;
			}
		}

		return array(
			'info' => array(
				// The title carries the version already ("CBX API v1"), so appending info.version
				// would name the collection "… v1 v1".
				'name' => self::buildName($document, $audience),
				'description' => self::buildCollectionDescription($document, $audience),
				'schema' => self::SCHEMA,
			),
			'auth' => array(
				'type' => 'bearer',
				'bearer' => array(array('key' => 'token', 'value' => '{{cbxToken}}', 'type' => 'string')),
			),
			'variable' => self::buildVariables($document, $audience),
			'item' => $items,
		);
	}

	/**
	 * A file name for the download, in Postman's own `*.postman_collection.json` convention and
	 * carrying the store's name - someone with keys for two stores ends up with two files.
	 *
	 * @param string $audience
	 * @return string
	 */
	public static function getFileName($audience = self::AUDIENCE_ALL) {

		$slug = self::getStoreSlug();
		$suffix = ($audience === self::AUDIENCE_ACCOUNT) ? 'my-account-api' : 'api';

		return ($slug !== '' ? $slug.'-' : '').$suffix.'.postman_collection.json';
	}

	/**
	 * The collection's name in Postman's sidebar. With the store's name, so collections of two stores
	 * can be told apart; "CBX API v1" alone when the store has no name yet.
	 *
	 * @param array  $document
	 * @param string $audience
	 * @return string
	 */
	protected static function buildName(array $document, $audience) {

		$name = $document['info']['title'];
		$storeName = self::getStoreName();

		if ($storeName !== '') {
			$name .= ' - '.$storeName;
		}

		if ($audience === self::AUDIENCE_ACCOUNT) {
			$name .= ' - my account';
		}

		return $name;
	}

	/**
	 * @return string The store's name, '' when there is none
	 */
	protected static function getStoreName() {
		$store = ConfigboxStoreHelper::getStoreRecord();
		return ($store && !empty($store->shopname)) ? trim((string) $store->shopname) : '';
	}

	/**
	 * @return string The store's name as a lower-case file-name segment, '' when there is none
	 */
	protected static function getStoreSlug() {
		$slug = strtolower(trim(preg_replace('/[^A-Za-z0-9]+/', '-', self::getStoreName()), '-'));
		return substr($slug, 0, 60);
	}

	/**
	 * The collection's own description - the first thing a user reads after importing.
	 *
	 * @param array  $document
	 * @param string $audience
	 * @return string
	 */
	protected static function buildCollectionDescription(array $document, $audience = self::AUDIENCE_ALL) {

		if ($audience === self::AUDIENCE_ACCOUNT) {
			return "The requests an API key made in your customer account can send: who the key acts as, "
				."your quotes and orders, your company - and, for a sales partner, your customers.\n\n"
				."### Before your first request\n\n"
				."1. Make a key in your account on the store, under **AI agents**, in the **API keys** panel. "
				."It is shown once.\n"
				."2. Open **Variables** and paste it into `cbxToken`.\n"
				."3. Send **Who this key acts as, and what it may do** first - it answers what the key may reach.\n\n"
				."Bearer auth is set on the collection, so every request inherits it. `baseUrl` already points "
				."at the store this file came from.";
		}

		return $document['info']['description']
			."\n\n---\n\n### Before your first request\n\n"
			."1. Open **Variables** and set `cbxToken` to an API key - made in the admin under **Automation > "
			."API Keys**, or with `".ConfigboxCliHelper::getCliInvocation('configbox:token:mint')
			." \"postman\" --scope=catalog:write --scope=orders:read`.\n"
			."2. Check `baseUrl` points at your store's root, e.g. `https://example.com` - no language "
			."segment needed, on a multilingual site too.\n\n"
			."Bearer auth is set on the collection, so every `/v1` request inherits it. The "
			."**Configurator**, **Cart** and **Authentication** folders are session-based and "
			."deliberately send no token - run them in order and let Postman keep the cookies.";
	}

	/**
	 * Collection variables, seeded from the OpenAPI server variables.
	 *
	 * @param array  $document
	 * @param string $audience
	 * @return array
	 */
	protected static function buildVariables(array $document, $audience = self::AUDIENCE_ALL) {

		$baseUrl = '';

		if (isset($document['servers'][0]['variables']['baseUrl']['default'])) {
			$baseUrl = $document['servers'][0]['variables']['baseUrl']['default'];
		}

		return array(
			array(
				'key' => 'baseUrl',
				'value' => $baseUrl,
				'type' => 'string',
				'description' => 'Your site root, e.g. https://example.com - no language segment needed, on a '
					.'multilingual site too. Include one (e.g. https://example.com/de) only if you want the '
					.'API to answer in that language.',
			),
			array(
				'key' => 'cbxToken',
				'value' => '',
				'type' => 'string',
				'description' => ($audience === self::AUDIENCE_ACCOUNT)
					? 'An API key made in your account on the store, under AI agents. It is shown once: paste it here.'
					: 'An API key - made under Automation > API Keys in the admin, or with '
						.'configbox:token:mint. It is shown once: paste it here.',
			),
		);
	}

	/**
	 * One request item.
	 *
	 * @param string $path
	 * @param string $method
	 * @param array  $operation
	 * @param array  $document
	 * @return array
	 */
	protected static function buildRequest($path, $method, array $operation, array $document) {

		$parameters = self::resolveParameters($operation, $document);

		$request = array(
			'method' => strtoupper($method),
			'header' => array(array('key' => 'Accept', 'value' => 'application/json')),
			'url' => self::buildUrl($path, $parameters),
			'description' => self::buildRequestDescription($operation, $document),
		);

		// The runtime endpoints declare `security: [{}]`, meaning "no auth". Saying so explicitly
		// stops Postman inheriting the collection's bearer token onto a session-based call, where a
		// stray Authorization header reads as though it were doing something.
		if (isset($operation['security']) && $operation['security'] === array(array())) {
			$request['auth'] = array('type' => 'noauth');
		}

		if (isset($operation['requestBody'])) {
			$request['header'][] = array('key' => 'Content-Type', 'value' => 'application/json');
			$request['body'] = self::buildBody($operation, $document);
		}

		return array(
			'name' => isset($operation['summary']) ? $operation['summary'] : $path,
			'request' => $request,
			'response' => self::buildResponseExamples($request, $operation, $document),
		);
	}

	/**
	 * Saved examples - one per documented status, with a materialised body.
	 *
	 * WHY THIS MATTERS MORE THAN IT LOOKS. A collection without saved examples answers "what do I
	 * send?" and stays silent on "what comes back?", which is the half a client author spends longer
	 * on. Postman shows these under the request without anyone running it, so the return shape is
	 * readable offline - and because the bodies are materialised from the same response schemas the
	 * OpenAPI document declares, an example cannot drift from the contract.
	 *
	 * The failure examples are worth as much as the success one: `422` carries the problem+json shape
	 * with `code` and `validationIssues`, which is what a caller has to branch on.
	 *
	 * @param array $request   The request this is an example of
	 * @param array $operation
	 * @param array $document
	 * @return array[]
	 */
	protected static function buildResponseExamples(array $request, array $operation, array $document) {

		$examples = array();

		foreach ((array) (isset($operation['responses']) ? $operation['responses'] : array()) as $code => $response) {

			$response = self::resolveResponse($response, $document);

			if (!is_array($response)) {
				continue;
			}

			// One success and one representative failure. Saving all seven failure codes would bury
			// the success example in a dropdown of near-identical envelopes.
			$isSuccess = ((int) $code >= 200 && (int) $code < 300);

			if (!$isSuccess && (string) $code !== '422') {
				continue;
			}

			// The schema endpoint serves JSON Schema's own registered type; everything else is plain
			// JSON on success and problem+json on failure.
			$mediaType = '';

			foreach (array('application/json', 'application/schema+json', 'application/problem+json') as $candidate) {
				if (isset($response['content'][$candidate])) {
					$mediaType = $candidate;
					break;
				}
			}

			if ($mediaType === '') {
				continue;
			}

			$schema = ConfigboxApiExampleHelper::resolveSchema($response['content'][$mediaType]['schema'], $document);
			$body = ConfigboxApiExampleHelper::forSchema($schema, $document);

			$examples[] = array(
				'name' => isset($response['description']) && $response['description'] !== ''
					? self::exampleName($response['description']) : (string) $code,
				'originalRequest' => $request,
				'status' => self::statusText((int) $code),
				'code' => (int) $code,
				'_postman_previewlanguage' => 'json',
				'header' => array(array('key' => 'Content-Type', 'value' => $mediaType)),
				'body' => json_encode($body, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE),
			);
		}

		return $examples;
	}

	/**
	 * A response description, fit to be a NAME.
	 *
	 * Descriptions legitimately carry markdown - the documentation panes render it. A name does not
	 * get rendered anywhere: Postman prints it verbatim in the sidebar and the example dropdown,
	 * backticks and all. So inline markup is stripped rather than carried: code ticks and emphasis
	 * marks go, links keep their text. Underscores stay - in these descriptions they are field
	 * names, not emphasis - and the trailing period goes because a list entry is a label, not a
	 * sentence.
	 *
	 * @param string $description The response description, possibly carrying inline markdown
	 * @return string
	 */
	protected static function exampleName($description) {
		$name = str_replace('`', '', $description);
		$name = preg_replace('/\*{1,2}([^*]+)\*{1,2}/', '$1', $name);
		$name = preg_replace('/\[([^\]]+)\]\([^)]*\)/', '$1', $name);
		return rtrim(trim($name), '.');
	}

	/**
	 * Follows a local `$ref` into components/responses.
	 *
	 * @param array|null $response
	 * @param array      $document
	 * @return array|null
	 */
	protected static function resolveResponse($response, array $document) {

		if (!is_array($response)) {
			return null;
		}

		if (isset($response['$ref']) && strpos($response['$ref'], '#/components/responses/') === 0) {
			$name = substr($response['$ref'], strrpos($response['$ref'], '/') + 1);
			return isset($document['components']['responses'][$name])
				? $document['components']['responses'][$name] : null;
		}

		return $response;
	}

	/**
	 * The reason phrase Postman shows beside the status code.
	 *
	 * @param int $code
	 * @return string
	 */
	protected static function statusText($code) {

		$texts = array(
			200 => 'OK', 201 => 'Created', 204 => 'No Content',
			400 => 'Bad Request', 401 => 'Unauthorized', 403 => 'Forbidden', 404 => 'Not Found',
			405 => 'Method Not Allowed', 409 => 'Conflict', 415 => 'Unsupported Media Type',
			422 => 'Unprocessable Content', 429 => 'Too Many Requests', 500 => 'Internal Server Error',
		);

		return isset($texts[$code]) ? $texts[$code] : '';
	}

	/**
	 * Operation description, the body's field table, and the response codes.
	 *
	 * THE FIELD TABLE IS THE POINT. Postman renders a request's description as markdown, and a raw
	 * JSON body has nowhere to hang per-field documentation - so a collection normally shows field
	 * NAMES and nothing else, and the reader goes hunting in a separate spec for what each one means.
	 * Emitting the write schema as a table puts the type, whether it is required, and the field's own
	 * description right beside the body that names it.
	 *
	 * @param array $operation
	 * @param array $document
	 * @return string
	 */
	protected static function buildRequestDescription(array $operation, array $document) {

		$parts = array();

		if (!empty($operation['description'])) {
			$parts[] = $operation['description'];
		}

		$table = self::buildFieldTable($operation, $document);

		if ($table !== '') {
			$parts[] = $table;
		}

		$codes = array();

		foreach ((array) (isset($operation['responses']) ? $operation['responses'] : array()) as $code => $response) {
			$description = isset($response['description']) ? $response['description'] : '';
			$codes[] = '`'.$code.'` — '.($description !== '' ? $description : 'See the API contract.');
		}

		if (count($codes)) {
			$parts[] = "**Responses**\n\n- ".implode("\n- ", $codes);
		}

		return implode("\n\n", $parts);
	}

	/**
	 * The request body's fields as a markdown table.
	 *
	 * Required first, matching the order of the body itself, so the two read together.
	 *
	 * @param array $operation
	 * @param array $document
	 * @return string '' when the operation takes no body
	 */
	protected static function buildFieldTable(array $operation, array $document) {

		$schema = ConfigboxApiExampleHelper::resolveSchema(
			isset($operation['requestBody']['content']['application/json']['schema'])
				? $operation['requestBody']['content']['application/json']['schema'] : null,
			$document);

		if (!is_array($schema) || empty($schema['properties'])) {
			return '';
		}

		$required = isset($schema['required']) ? (array) $schema['required'] : array();
		$readOnly = isset($schema['x-configbox']['readOnly']) ? (array) $schema['x-configbox']['readOnly'] : array();

		$names = array();

		foreach ($required as $name) {
			if (isset($schema['properties'][$name]) && !in_array($name, $readOnly, true)) {
				$names[] = $name;
			}
		}

		foreach (array_keys($schema['properties']) as $name) {
			if (!in_array($name, $names, true) && !in_array($name, $readOnly, true)) {
				$names[] = $name;
			}
		}

		if (!count($names)) {
			return '';
		}

		$rows = array();

		foreach ($names as $name) {

			$property = $schema['properties'][$name];

			$type = !empty($property['enum'])
				? implode(' \| ', array_map(function ($value) { return '`'.$value.'`'; }, $property['enum']))
				: '`'.ConfigboxApiExampleHelper::schemaType($property).'`';

			$rows[] = '| `'.$name.'` | '.$type.' | '
				.(in_array($name, $required, true) ? 'yes' : '') .' | '
				.self::cellText(isset($property['description']) ? $property['description'] : '').' |';
		}

		$notWritable = isset($schema['x-configbox']['notWritable']) ? (array) $schema['x-configbox']['notWritable'] : array();
		$table = "**Body fields**\n\n| Field | Type | Required | Description |\n| --- | --- | --- | --- |\n"
			.implode("\n", $rows);

		// Naming what a write CANNOT touch is worth a line - otherwise its absence from the table
		// reads as an omission in the documentation rather than a property of the entity.
		if (count($notWritable)) {
			$table .= "\n\nNot writable through the API: "
				.implode(', ', array_map(function ($name) { return '`'.$name.'`'; }, array_keys($notWritable))).'.';
		}

		return $table;
	}

	/**
	 * Makes a field description safe for one markdown table cell.
	 *
	 * A newline ends the row and a pipe starts a new column, so both have to go; the descriptions are
	 * written as prose and several of them contain code samples with pipes in them.
	 *
	 * @param string $text
	 * @return string
	 */
	protected static function cellText($text) {
		return trim(str_replace(array("\r\n", "\r", "\n", '|'), array(' ', ' ', ' ', '\|'), (string) $text));
	}

	/**
	 * Resolves an operation's parameters, following local `$ref`s into components/parameters.
	 *
	 * @param array $operation
	 * @param array $document
	 * @return array[]
	 */
	protected static function resolveParameters(array $operation, array $document) {

		$resolved = array();

		foreach ((array) (isset($operation['parameters']) ? $operation['parameters'] : array()) as $parameter) {

			if (isset($parameter['$ref'])) {
				$name = substr($parameter['$ref'], strrpos($parameter['$ref'], '/') + 1);
				if (isset($document['components']['parameters'][$name])) {
					$parameter = $document['components']['parameters'][$name];
				}
				else {
					continue;
				}
			}

			$resolved[] = $parameter;
		}

		return $resolved;
	}

	/**
	 * The structured URL Postman wants.
	 *
	 * `{id}` becomes `:id`, which Postman renders as an editable path variable. Left as `{id}` it is
	 * literal text in the URL and every request has to be hand-edited before it runs.
	 *
	 * @param string  $path
	 * @param array[] $parameters
	 * @return array
	 */
	protected static function buildUrl($path, array $parameters) {

		$segments = array_values(array_filter(explode('/', 'cbx-api'.$path), function ($segment) {
			return $segment !== '';
		}));

		$segments = array_map(function ($segment) {
			return preg_replace('/^\{(.+)\}$/', ':$1', $segment);
		}, $segments);

		$query = array();
		$variables = array();

		foreach ($parameters as $parameter) {

			$in = isset($parameter['in']) ? $parameter['in'] : 'query';
			$description = isset($parameter['description']) ? $parameter['description'] : '';

			if ($in === 'query') {
				$query[] = array(
					'key' => $parameter['name'],
					'value' => self::sampleValue($parameter),
					'description' => $description,
					// Optional parameters arrive disabled, so the request runs as-is and the user
					// ticks what they want rather than deleting what they do not.
					'disabled' => empty($parameter['required']),
				);
			}
			elseif ($in === 'path') {
				$variables[] = array(
					'key' => $parameter['name'],
					'value' => self::sampleValue($parameter),
					'description' => $description,
				);
			}
		}

		$raw = '{{baseUrl}}/'.implode('/', $segments);

		if (count($query)) {
			$pairs = array();
			foreach ($query as $item) {
				if (empty($item['disabled'])) {
					$pairs[] = $item['key'].'='.$item['value'];
				}
			}
			if (count($pairs)) {
				$raw .= '?'.implode('&', $pairs);
			}
		}

		$url = array(
			'raw' => $raw,
			'host' => array('{{baseUrl}}'),
			'path' => $segments,
		);

		if (count($query)) {
			$url['query'] = $query;
		}

		if (count($variables)) {
			$url['variable'] = $variables;
		}

		return $url;
	}

	/**
	 * A plausible value for a parameter, so a request can be run without first being filled in.
	 *
	 * @param array $parameter
	 * @return string
	 */
	protected static function sampleValue(array $parameter) {

		$schema = isset($parameter['schema']) ? $parameter['schema'] : array();

		if (isset($schema['default'])) {
			return (string) $schema['default'];
		}

		if (!empty($schema['enum'])) {
			return (string) reset($schema['enum']);
		}

		$type = isset($schema['type']) ? $schema['type'] : 'string';

		if ($type === 'integer' || $type === 'number') {
			return '1';
		}

		return '';
	}

	/**
	 * A JSON request body carrying EVERY writable field.
	 *
	 * This used to send only the required fields, on the reasoning that a body with all 70 fields of a
	 * product is something to delete rather than a starting point. That was the wrong trade: the body
	 * is where a reader looks to find out what a write accepts, and a four-field body silently
	 * documented a four-field entity. Every collection worth copying (Pipedrive's, Stripe's) ships the
	 * full field set.
	 *
	 * The compromise that keeps it runnable: **required fields carry real values, optional fields carry
	 * a typed placeholder** (`<string>`, `<integer>`, `<none|composite|shapediver>` for a closed set).
	 * Delete the placeholders you do not want and press Send - a placeholder left in an optional field
	 * is refused by `validateData()`, so the request tells you rather than storing nonsense. Read-only
	 * fields are left out entirely, since sending one is an error rather than a choice.
	 *
	 * @param array $operation
	 * @param array $document
	 * @return array
	 */
	protected static function buildBody(array $operation, array $document) {

		$schema = ConfigboxApiExampleHelper::resolveSchema(
			isset($operation['requestBody']['content']['application/json']['schema'])
				? $operation['requestBody']['content']['application/json']['schema'] : null,
			$document);

		$example = ConfigboxApiExampleHelper::forWriteSchema($schema);

		return array(
			'mode' => 'raw',
			'raw' => json_encode($example, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE),
			'options' => array('raw' => array('language' => 'json')),
		);
	}


}
