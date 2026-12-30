<?php
defined('CB_VALID_ENTRY') or die();

/**
 * The OpenAPI 3.1 description of everything ConfigBox exposes over HTTP.
 *
 * WHAT CONSUMES THIS
 * ------------------
 * Postman, Insomnia, Bruno, Swagger UI, Redoc, Stoplight, and every client generator worth using
 * import OpenAPI directly. This document is therefore the product, not a by-product: the Postman
 * collection is generated from it, the HTML reference is rendered from it, and a client SDK can be
 * generated from it without anyone writing a line of glue.
 *
 * WHY 3.1 AND NOT 3.0
 * -------------------
 * 3.1 uses JSON Schema 2020-12 as its schema language, unchanged, and `generated/schemas/**` IS JSON
 * Schema 2020-12. The committed artifacts drop in verbatim. 3.0 uses a dialect that only resembles
 * JSON Schema - no `$id`, `nullable: true` instead of a `null` type, `example` instead of `examples`
 * - so targeting it would mean a lossy conversion of every schema on the way out, per request, that
 * nobody validates. The document would then describe an API subtly different from the one the
 * schemas describe.
 *
 * EVERY SCHEMA IS INLINED. THIS IS THE IMPORTANT ONE.
 * ---------------------------------------------------
 * An earlier version `$ref`-ed the schema URLs this API serves - elegant, one copy, and useless in
 * practice. Those URLs require a bearer token, and no importer sends one while dereferencing: Postman
 * silently produced a collection with empty request bodies, Swagger UI showed "could not resolve
 * reference", and generators emitted `object` for every payload. A document that only resolves for a
 * client that already knows the API is not documentation.
 *
 * So every entity's read and write schema is copied into `components/schemas` as `ProductRead` /
 * `ProductWrite`, and every `$ref` is local (`#/components/schemas/...`). The document is self-
 * contained: save it to a file, open it offline, import it anywhere. The served schema URLs remain,
 * for a client that wants one schema rather than all of them.
 *
 * ASSEMBLED PER REQUEST, NOT COMMITTED
 * ------------------------------------
 * The entity list, the active languages and the base URL are properties of the STORE, not of the
 * codebase. A committed document would describe whichever store generated it. The schemas it inlines
 * ARE committed and are read from disk, so a client validates against the artifact that shipped.
 *
 * @see ConfigboxControllerApiv1   the REST surface
 * @see ConfigboxPostmanHelper     the collection generated from this
 * @see docs/technical/com_configbox_http_api.md
 */
class ConfigboxOpenApiHelper {

	/**
	 * Swagger UI for the /v1/docs page: the swagger-ui-dist version vendored under
	 * assets/kenedo/external/swagger-ui-dist-<version>/ (its README says how to update it).
	 */
	const SWAGGER_UI_VERSION = '5.36.0';

	/**
	 * How entities are grouped in the documentation.
	 *
	 * PRESENTATION, NOT DOMAIN. This is the one place in the component that decides how the API reads
	 * to a human, and it is deliberately here rather than on the models: an entity's group is a
	 * documentation concern that changes with how the product is explained, not with what it is. A
	 * `getEntityGroup()` on 42 models would be 42 edits to reorganise a sidebar.
	 *
	 * Grouping matters more than it looks. Postman turns each tag into a FOLDER, Redoc into a
	 * sidebar section. Forty-two flat entities is a wall; six named groups is a map. Anything not
	 * listed falls into "Other", which is visible enough to prompt someone to place it.
	 *
	 * @return array<string, array{title:string, description:string, entities:string[]}>
	 */
	public static function getEntityGroups() {
		return array(
			'catalog' => array(
				'title' => 'Catalog',
				'description' => 'The product tree and its pricing. A product owns pages, a page owns questions, '
					.'a question owns answers - and calculations price whatever refers to them. This is the group '
					.'you author a configurable product in.',
				'entities' => array('product', 'page', 'question', 'answer', 'product-list',
					'product-list-assignment', 'product-detail-pane', 'product-media', 'calculation', 'calculation-code',
					'calculation-matrix'),
			),
			'customers' => array(
				'title' => 'Customers and parties',
				'description' => 'Who buys. A party is the general actor (a person or a company); a customer is a '
					.'party that can log in; addresses and relationships hang off parties.',
				'entities' => array('customer', 'party', 'party-relationship', 'company', 'sales-partner-product', 'product-group-rate', 'sales-partner-territory', 'regional-sales-manager', 'address', 'salutation', 'tax-exemption'),
			),
			'orders' => array(
				'title' => 'Orders and quotes',
				'description' => 'What was bought, and what was offered. An order and a quote have the same shape - '
					.'lines, line configurations and tax rates - because a quote becomes an order. Payments record '
					.'what was collected. These records are FROZEN copies: changing a product does not rewrite an '
					.'order that already sold it.',
				'entities' => array('sales-order', 'order-line', 'order-line-config', 'order-tax-rate',
					'quote', 'quote-line', 'quote-line-config', 'quote-tax-rate', 'deal-stage', 'payment'),
			),
			'store' => array(
				'title' => 'Store configuration',
				'description' => 'How the store behaves rather than what it sells: money, tax, delivery, payment and '
					.'the notifications it sends. Changing anything here affects every product at once, which is why '
					.'the MCP server keeps this group read-only.',
				'entities' => array('currency', 'tax-class', 'shipper', 'shipping-method', 'carrier-account', 'payment-method',
					'payment-provider', 'connector', 'notification', 'review', 'example', 'settings', 'store',
					'customer-group', 'eu-vat-rate'),
			),
			'geography' => array(
				'title' => 'Geography',
				'description' => 'Countries, their subdivisions and the zones that group them for tax and delivery. '
					.'Mostly reference data you read rather than write.',
				'entities' => array('country', 'county', 'city', 'state', 'zone'),
			),
			'materials' => array(
				'title' => 'Materials',
				'description' => 'What a configuration is built from: the parts catalogue and the sources that fill it, '
					.'a product\'s materials list (rows, groups, kits, attributes), the reference configurations that '
					.'check it, and its change history. The resolver and the order hand-over are the `materials/*` '
					.'operations under this tag, beside the entities.',
				'entities' => array('part', 'part-source', 'part-sync-run', 'materials-kit', 'materials-kit-item',
					'materials-group', 'materials-row', 'materials-row-attribute', 'materials-reference',
					'materials-change'),
			),
			'webhooks' => array(
				'title' => 'Webhooks',
				'description' => 'Outbound subscriptions - which events go to which URL, signed - and the record of '
					.'every delivery attempt.',
				'entities' => array('webhook', 'webhook-delivery'),
			),
			'advisor' => array(
				'title' => 'Chat advisor',
				'description' => 'The diagnostic journal of the storefront chat advisor: conversations, their turns '
					.'and the events raised while answering. Observation records - read them to analyse, do not '
					.'author them.',
				'entities' => array('chat-conversation', 'chat-turn', 'chat-event'),
			),
		);
	}

	/**
	 * Tag name for an entity, e.g. 'question' => 'Catalog'.
	 *
	 * @param string $entity
	 * @return string
	 */
	public static function getGroupTitleForEntity($entity) {

		foreach (self::getEntityGroups() as $group) {
			if (in_array($entity, $group['entities'], true)) {
				return $group['title'];
			}
		}

		return 'Other';
	}

	// ---------------------------------------------------------------------------------------------
	// The document
	// ---------------------------------------------------------------------------------------------

	/**
	 * The whole thing.
	 *
	 * @return array{servers: array<int, array{variables?: array{baseUrl?: array{default?: string}}}>, paths: array<string, array>, tags: array}
	 */
	public static function buildDocument() {

		$document = array(
			'openapi' => '3.1.0',
			'info' => self::buildInfo(),
			'servers' => self::buildServers(),
			'tags' => self::buildTags(),
			'security' => array(array('bearerAuth' => array())),
			'components' => self::buildComponents(),
			'paths' => self::buildPaths(),
			'webhooks' => self::buildWebhooks(),
			'externalDocs' => array(
				'description' => 'CBX technical documentation',
				'url' => 'https://docs.cbx-configurator.com/docs/technical/',
			),
		);

		return $document;
	}

	/**
	 * @return array
	 */
	protected static function buildInfo() {
		return array(
			'title' => 'CBX API v1',
			'version' => 'v1',
			'summary' => 'Author a product configurator, drive one as a customer, and read the orders it produces.',
			'description' => self::getOverview(),
			'contact' => array(
				'name' => 'Rovexo',
				'url' => 'https://www.cbx-configurator.com/',
			),
			'license' => array(
				'name' => 'CBX licence',
				'url' => 'https://www.cbx-configurator.com/en/terms',
			),
		);
	}

	/**
	 * The prose at the top of the document - the first thing a human reads in any viewer.
	 *
	 * @return string
	 */
	protected static function getOverview() {
		return "Two surfaces, one store.\n\n"
			."**`/v1/{entity}`** is a REST resource API over every entity the type system knows: read, "
			."create, change and delete, with a JSON Schema per entity for both directions. This is how you "
			."author a catalog, and how you read customers and orders.\n\n"
			."**`/configuratorpage/*` and `/cart/*`** drive a configuration the way a customer does - start "
			."one, ask what applies, choose, find out why something is unavailable, and finish it into a cart. "
			."These are session-based and need a cookie jar.\n\n"
			."### Conventions worth knowing before the first call\n\n"
			."- **The HTTP status carries the outcome.** There is no `success` field. `2xx` answers "
			."`{data, meta}`; `4xx`/`5xx` answers RFC 9457 problem+json.\n"
			."- **Branch on `code`, never on `detail`.** Codes are stable and never translated; `detail` is "
			."prose that changes with a language string.\n"
			."- **Translatable fields are objects keyed by language**, with the tag underscored: "
			."`{\"title\": {\"en_GB\": \"…\"}}`. Writes also accept the flat `title_en_GB`.\n"
			."- **`PATCH` is partial**: fields you do not send keep their stored value. A field sent empty IS "
			."cleared. `PUT` is not offered, because this API cannot replace a record wholesale.\n"
			."- **A create must supply the store's default language** for a required translatable field; the other "
			."languages are optional. A `PATCH` need not.\n"
			."- **The base URL is the plain site root** (`https://example.com`), on a multilingual site "
			."too and with every method: the store answers `/cbx-api/…` without redirecting to a language. "
			."Add a language segment (`https://example.com/de`) only when you want the answer in that "
			."language.\n\n"
			."### This document describes THIS store, and it is generated per request\n\n"
			."It is not a file that ships with the product. The entity list, the base URL and **the "
			."languages named inside every translatable field** are read from the live install each time "
			."`GET /openapi.json` is served — so a store with a custom entity documents it, and a store "
			."with three languages shows three keys under `title`.\n\n"
			."**So after you add or remove a language — or install a customization that adds an entity — "
			."re-fetch this document and it is already correct.** Nothing needs regenerating and no "
			."version changes; the change is visible on the next request.\n\n"
			."Two things follow from that:\n\n"
			."- **Point your tooling at the URL and there is nothing to do at all.** "
			."`GET /v1/openapi.json` is not a file being served; it is built when you ask for it, and it "
			."is public - a tool can import it by link without a key. `GET /v1/docs` shows it in Swagger UI.\n"
			."- **A saved copy is a snapshot.** `openapi.json`, the Postman collection and the HTML "
			."reference written by `configbox:api:export` are exports taken at a moment — which is what "
			."makes them mailable to an integrator, and what makes them go stale. Re-run the export "
			."after a change that matters.\n"
			."- **Only the names are store-specific, never the shape.** A translatable is an object keyed "
			."by language whatever the languages are, and the schema keeps its `propertyNames` pattern "
			."alongside the named ones — so a language added after you fetched this document is still "
			."ACCEPTED by a client validating against it, merely not yet listed.";
	}

	/**
	 * One server with the base URL as a variable.
	 *
	 * The variable is not decoration: Postman turns it into a collection variable, so a user points the
	 * whole collection at their own store by editing one field.
	 *
	 * PLAIN SITE ROOT, no language segment. This used to suggest the prefixed form (`…/en`) because on
	 * a multilingual site the unprefixed URL answered 301, and that redirect was not harmless: the
	 * language filter exempts POST but not PATCH, PUT or DELETE, and a client following a 301 may
	 * re-issue it as GET - so an update answered 200 with an unchanged record. The system plugin now
	 * suppresses that redirect for `/cbx-api/…`, so every method reaches the endpoint at the bare URL
	 * and the language segment is no longer needed. It still WORKS if someone includes one (that
	 * request simply runs in that language); it is just no longer required.
	 *
	 * @return array
	 */
	protected static function buildServers() {

		$base = rtrim(KenedoPlatform::p()->getUrlBase(), '/');

		return array(array(
			'url' => '{baseUrl}/cbx-api',
			'description' => 'This store',
			'variables' => array(
				'baseUrl' => array(
					'default' => $base,
					'description' => 'Your site root, e.g. https://example.com - no language segment needed, '
						.'on a multilingual site too. Include one (e.g. https://example.com/de) only if you '
						.'want the API to answer in that language.',
				),
			),
		));
	}

	/**
	 * Root tags. Postman renders one folder per tag, in this order.
	 *
	 * @return array
	 */
	protected static function buildTags() {

		$tags = array(
			array(
				'name' => 'Discovery',
				'description' => 'What this store exposes, its JSON Schemas, and this document. Start here.',
			),
			array(
				'name' => 'Configurator',
				'description' => 'Drive a configuration as a customer would: start one, read what applies, choose, '
					.'ask why something is unavailable, preview a change before making it, and finish into a cart. '
					.'**Session-based** - use a cookie jar. Three of these exist because state alone is not enough: '
					.'`explainQuestion` turns "unavailable" into "select Steel for Frame", `previewSelection` '
					.'answers "what would happen" and changes nothing, and `getDependencies` hands over the '
					.'influence graph so a client need not rediscover it by trial and error.',
			),
			array(
				'name' => 'Cart',
				'description' => 'Read the cart and change what is in it. Also session-based.',
			),
			array(
				'name' => 'Authentication',
				'description' => 'Customer login, logout and registration for the storefront session. Unrelated to '
					.'the bearer token that guards `/v1` - that authenticates a PROGRAM, this authenticates a '
					.'SHOPPER.',
			),
		);

		foreach (self::getEntityGroups() as $group) {
			$tags[] = array('name' => $group['title'], 'description' => $group['description']);
		}

		$tags[] = array('name' => 'Visualizations', 'description' => 'Pictures and 3D models of a configuration. '
			.'Both ways use the same shapes: what this store sends to an image endpoint (the webhook '
			.'`visualizationRequest`), and what its own renderers take from other programs.');

		$tags[] = array('name' => 'Commerce', 'description' => 'Quotes, orders, payments, companies and their people, '
			.'requests, invitations and territories - each in ONE canonical representation (the `<Type>Resource` '
			.'schemas), the same one webhooks carry as `resource`. Writes go through the services the back office '
			.'uses; what a resource cannot do is an action or nothing. The storage rows behind them stay readable '
			.'as entities.');

		$tags[] = array('name' => 'My account', 'description' => 'What a customer\'s or sales partner\'s own API key '
			.'(created in their account) can read and change: their own quotes, orders and company - and a sales '
			.'partner\'s customers. Always scoped to the key\'s owner.');

		$tags[] = array('name' => 'Other', 'description' => 'Entities not yet placed in a group.');

		return $tags;
	}

	// ---------------------------------------------------------------------------------------------
	// Components
	// ---------------------------------------------------------------------------------------------

	/**
	 * @return array
	 */
	protected static function buildComponents() {
		return array(
			'securitySchemes' => array(
				'bearerAuth' => array(
					'type' => 'http',
					'scheme' => 'bearer',
					'description' => "An API key, sent as `Authorization: Bearer <key>`. Make one in the admin under "
						."**Automation > API Keys**, or with `".ConfigboxCliHelper::getCliInvocation('cbx:key:create')
						." \"my client\" --permission=catalog:manage --permission=orders:view`.\n\nShown once and never again - keep it "
						."where you keep passwords. A key holds scopes of the form `area:level` (`catalog:view`, "
						."`orders:manage`, …): manage covers view within an area, nothing carries across areas, and every "
						."key reads the store configuration. A call outside the key's scopes answers `403`.\n\n"
						."The configurator and cart endpoints do NOT use this - they are session-based.",
				),
			),
			'schemas' => array_merge(
				self::buildEnvelopeSchemas(),
				// Read, Write and ListRow per entity, from the committed generated/schemas/{read,write,list}.
				self::inlineEntitySchemas(),
				self::buildResourceSchemas(),
				self::buildMaterialsSchemas(),
				ConfigboxVisualizationSchemas::getComponents(),
				ConfigboxRuntimeApiCatalog::getSchemas()
			),
			'parameters' => self::buildCommonParameters(),
			'responses' => self::buildCommonResponses(),
		);
	}

	/**
	 * Every entity's committed read and write schema, inlined under `ProductRead` / `ProductWrite`.
	 *
	 * Read from disk rather than rebuilt: the committed artifact IS the contract, and a schema
	 * regenerated on the fly could differ from the one a client validated against at build time.
	 *
	 * `$id` and `$schema` are stripped. `$id` inside a component changes the base URI a relative
	 * `$ref` resolves against, which quietly breaks resolution in strict tools; `$schema` is
	 * redundant once the document has declared its dialect, and confuses several importers.
	 *
	 * @return array<string, array>
	 */
	protected static function inlineEntitySchemas() {

		$schemas = array();
		$dir = KenedoPlatform::p()->getComponentDir('com_configbox').'/generated/schemas';

		foreach (ConfigboxEntityApiHelper::getEntityNames() as $entity) {
			foreach (array('read' => 'Read', 'write' => 'Write', 'list' => 'ListRow') as $kind => $suffix) {

				$file = $dir.'/'.$kind.'/'.$entity.'.json';

				if (!is_file($file)) {
					continue;
				}

				$schema = json_decode(file_get_contents($file), true);

				if (!is_array($schema)) {
					continue;
				}

				// A schema's own definitions (the rule vocabulary) become components of their own -
				// the same names in every entity schema that carries them, so they are listed once -
				// and its `#/$defs/X` pointers follow them there, as with the resource schemas.
				if (isset($schema['$defs'])) {
					foreach ($schema['$defs'] as $defName => $definition) {
						$schemas[$defName] = self::pointDefsAtComponents($definition);
					}
				}

				unset($schema['$id'], $schema['$schema'], $schema['$defs']);
				$schema = self::pointDefsAtComponents($schema);

				// A list row carries no per-language keys - only a single read does.
				$schemas[self::getSchemaName($entity, $suffix)] = ($kind === 'list') ? $schema : self::nameActiveLanguages($schema);
			}
		}

		return $schemas;
	}

	/**
	 * Names THIS store's languages inside every translatable field.
	 *
	 * THE DIVISION OF LABOUR, AND THE POINT OF IT. A committed schema states the SHAPE of a
	 * translatable - an object whose keys are language tags - and deliberately names none of them,
	 * because the active set belongs to the install rather than to the codebase. A committed artifact
	 * that says `de_DE` documents whichever store generated it: a customer running fr-FR was handed a
	 * field that does not exist for them and denied the one that does.
	 *
	 * This document is assembled per request from the live install - it already reports that store's
	 * entities, base URL and languages - so it is the artifact that legitimately knows the answer.
	 * Here the pattern is filled in: each active language becomes a NAMED property, `title_en_GB`
	 * beside `title`, so a client reading the served document sees the real keys.
	 *
	 * The `patternProperties` entry is left in place. A store can add a language between an export
	 * and a request, and a document that would then REJECT the new key is worse than one that merely
	 * fails to enumerate it.
	 *
	 * @param array $schema One entity schema, as committed
	 * @return array The same schema with the live languages named
	 */
	protected static function nameActiveLanguages(array $schema) {

		if (empty($schema['properties'])) {
			return $schema;
		}

		$tags = KenedoLanguageHelper::getActiveLanguageTags();

		if (!$tags) {
			return $schema;
		}

		// Collected first, added after: appending to the array being walked is a trap even where
		// PHP's copy-on-write happens to make it work, and the added keys are not themselves
		// translatable so re-visiting them would be pure waste.
		$languageKeys = array();

		foreach ($schema['properties'] as $name => $property) {

			if (empty($property['x-configbox-translatable'])) {
				continue;
			}

			foreach ($tags as $tag) {

				$key = $name.'_'.KenedoLanguageHelper::getTagKey($tag);

				// Never overwrite a real declared property - a field whose own name happens to
				// collide with a generated one keeps its declaration.
				if (isset($schema['properties'][$key])) {
					continue;
				}

				$languageKeys[$key] = array(
					'type' => 'string',
					'description' => $tag.' text of `'.$name.'`.',
					'x-configbox-derived-from' => $name,
				);
			}
		}

		$schema['properties'] = array_merge($schema['properties'], $languageKeys);

		ksort($schema['properties']);

		return $schema;
	}

	/**
	 * 'product-list' + 'Read' => 'ProductListRead'.
	 *
	 * @param string $entity
	 * @param string $suffix
	 * @return string
	 */
	public static function getSchemaName($entity, $suffix) {
		return str_replace(' ', '', ucwords(str_replace('-', ' ', $entity))).$suffix;
	}

	/**
	 * The envelope and problem shapes, which belong to the transport rather than to any entity.
	 *
	 * @return array
	 */
	protected static function buildEnvelopeSchemas() {
		return array(
			'Problem' => array(
				'type' => 'object',
				'title' => 'Problem details',
				'description' => 'RFC 9457, plus the `code`, `errors` and `validationIssues` extension members '
					.'this API adds. Returned for every 4xx and 5xx, as `application/problem+json`.',
				'required' => array('type', 'title', 'status', 'code'),
				'properties' => array(
					'type' => array('type' => 'string', 'format' => 'uri',
						'description' => 'URI identifying the problem type.'),
					'title' => array('type' => 'string',
						'description' => 'Human summary of the problem TYPE - stable across occurrences.'),
					'status' => array('type' => 'integer',
						'description' => 'Mirrors the HTTP status, so the body survives being logged on its own.'),
					'code' => array('type' => 'string',
						'description' => 'Stable machine code, SCREAMING_SNAKE, never translated. **Branch on this**, never on `detail`.'),
					'detail' => array('type' => 'string',
						'description' => 'Translated explanation of THIS occurrence. Free to change.'),
					'errors' => array('type' => 'array', 'description' => 'Every problem found.',
						'items' => array('type' => 'object', 'properties' => array(
							'code' => array('type' => 'string', 'description' => 'Stable machine code of this problem, like the top-level `code`.'),
							'message' => array('type' => 'string', 'description' => 'Translated explanation of this problem.'),
							'meta' => array('type' => 'object', 'additionalProperties' => true,
								'description' => 'Details that help a program act on it - an open map whose keys depend on the code, e.g. `questionId` and `pageId` on REQUIRED_UNANSWERED. Absent when there are none.'),
						), 'required' => array('code', 'message'))),
					'validationIssues' => array('type' => 'array',
						'description' => 'Field-level problems, for a form to highlight.',
						'items' => array('type' => 'object', 'properties' => array(
							'field' => array('type' => 'string', 'description' => 'The field name, as sent.'),
							'code' => array('type' => 'string', 'description' => 'Stable machine code of the issue, e.g. INVALID or REQUIRED.'),
							'message' => array('type' => 'string', 'description' => 'Translated explanation, fit to show next to the field.'),
						), 'required' => array('field', 'code', 'message'))),
					'meta' => array('$ref' => '#/components/schemas/ResponseMeta',
						'description' => 'About the failure rather than the problem: `failedAt` (where a nested operation broke) or `logIdentifier` (the log entry of a 500). Absent when there is nothing.'),
				),
				'examples' => array(array(
					'type' => ConfigboxApiResponse::TYPE_BASE . 'validation-failed',
					'title' => 'Validation failed',
					'status' => 422,
					'code' => 'VALIDATION_FAILED',
					'detail' => 'Field Title cannot be empty.',
					'errors' => array(array('code' => 'VALIDATION_FAILED', 'message' => 'Field Title cannot be empty.')),
					'validationIssues' => array(array('field' => 'title', 'code' => 'INVALID', 'message' => 'Field Title cannot be empty.')),
				)),
			),
			'PagingMeta' => array(
				'type' => 'object',
				'description' => 'About the response rather than the resource.',
				'properties' => array(
					'total' => array('type' => 'integer', 'description' => 'Matching records BEFORE paging - what you page against.'),
					'offset' => array('type' => 'integer', 'description' => 'Where this page starts, as asked.'),
					'limit' => array('type' => 'integer', 'description' => 'The page size used.'),
					'returned' => array('type' => 'integer', 'description' => 'Records in THIS response.'),
				),
			),
			// Every key any response puts in `meta` (ConfigboxApiResponse::addMeta()), so `meta` is a
			// defined shape everywhere; open because a customization may add its own.
			'ResponseMeta' => array(
				'type' => 'object',
				'description' => 'About the response rather than the resource - never the outcome. Absent when there is nothing to say.',
				'properties' => array(
					'total' => array('type' => 'integer', 'description' => 'On a list: matching records before paging.'),
					'offset' => array('type' => 'integer', 'description' => 'On a list: where this page starts.'),
					'limit' => array('type' => 'integer', 'description' => 'On a list: the page size used.'),
					'returned' => array('type' => 'integer', 'description' => 'On a list: records in this response.'),
					'feedback' => array('type' => 'string', 'description' => 'A message to show the user, e.g. "Record saved."'),
					'failedAt' => array('type' => 'array', 'items' => array('type' => 'string'),
						'description' => 'On a failure inside a nested operation: where it broke, outermost first.'),
					'logIdentifier' => array('type' => 'string', 'description' => 'On a 500: the identifier of the log entry holding the detail.'),
					'loginUrl' => array('type' => 'string', 'description' => 'On a 401 from the storefront: where to sign in.'),
					'loginModal' => array('type' => 'boolean', 'description' => 'On a 401 from the storefront: the sign-in can open as a modal.'),
				),
				'additionalProperties' => true,
			),
		);
	}

	/**
	 * @return array
	 */
	protected static function buildCommonParameters() {
		return array(
			'limit' => array(
				'name' => 'limit', 'in' => 'query',
				'description' => 'Records per page. Clamped to the maximum, whatever is asked for.',
				'schema' => array('type' => 'integer', 'minimum' => 1,
					'maximum' => ConfigboxEntityApiHelper::MAX_LIST_LIMIT,
					'default' => ConfigboxEntityApiHelper::DEFAULT_LIST_LIMIT),
			),
			'offset' => array(
				'name' => 'offset', 'in' => 'query',
				'description' => 'Records to skip. Use with `meta.total` to page.',
				'schema' => array('type' => 'integer', 'minimum' => 0, 'default' => 0),
			),
			'languageTag' => array(
				'name' => 'languageTag', 'in' => 'query',
				'description' => 'Which language to resolve single-language values in. Omit for the store default. '
					.'Named `languageTag` and not `language` because the host language filter consumes a request '
					.'variable called `language` before the component sees it.',
				'schema' => array('type' => 'string', 'enum' => KenedoLanguageHelper::getActiveLanguageTags()),
			),
			'filter' => array(
				'name' => 'filter', 'in' => 'query',
				'description' => 'Model filters, as `filter[name]=value`. Namespaced so a filter can never collide '
					.'with a reserved parameter.',
				'style' => 'deepObject', 'explode' => true,
				'schema' => array('type' => 'object', 'additionalProperties' => array('type' => 'string')),
			),
			'entityId' => array(
				'name' => 'id', 'in' => 'path', 'required' => true,
				'description' => 'The record id.',
				'schema' => array('type' => 'integer', 'minimum' => 1),
			),
		);
	}

	/**
	 * @return array
	 */
	protected static function buildCommonResponses() {

		$problem = array('content' => array('application/problem+json' =>
			array('schema' => array('$ref' => '#/components/schemas/Problem'))));

		return array(
			'Unauthorized' => array('description' => 'No API key, or one that is mistyped, revoked or expired. Carries `WWW-Authenticate: Bearer`.') + $problem,
			'Forbidden' => array('description' => 'The API key is valid but lacks the scope this call needs. Retrying with the same credentials will never help.') + $problem,
			'NotFound' => array('description' => 'No such entity, record or endpoint.') + $problem,
			'MethodNotAllowed' => array('description' => 'Wrong verb for this path. Carries `Allow`.') + $problem,
			'ValidationFailed' => array('description' => 'The data was refused. `validationIssues` names the fields.') + $problem,
			'ServerError' => array('description' => "Something broke. The detail is in the store's error log under the identifier in the message - never in the response.") + $problem,
		);
	}

	// ---------------------------------------------------------------------------------------------
	// Paths
	// ---------------------------------------------------------------------------------------------

	/**
	 * @return array
	 */
	protected static function buildPaths() {

		$paths = array();

		$paths['/v1/'] = self::buildIndexPath();
		$paths['/v1/openapi.json'] = self::buildOpenApiPath();
		$paths['/v1/docs'] = self::buildDocsPath();
		$paths['/v1/postman.json'] = self::buildPostmanPath();
		$paths['/v1/schemas/{kind}/{entity}.json'] = self::buildSchemaPath();

		// Only the operations the entity supports (KenedoModel::getApiOperations()) appear - the
		// shared layer refuses the rest, and a documented operation that always refuses is the
		// "documented lie" this API is built to avoid. Singletons (settings, store) drop POST/DELETE.
		foreach (ConfigboxEntityApiHelper::getEntityModels() as $entity => $model) {

			$operations = $model->getApiOperations();

			$collection = self::buildCollectionPath($entity);
			if (!in_array('list', $operations, true)) {
				unset($collection['get']);
			}
			if (!in_array('create', $operations, true)) {
				unset($collection['post']);
			}
			if ($collection) {
				$paths['/v1/'.$entity] = $collection;
			}

			$record = self::buildRecordPath($entity);
			if (!in_array('read', $operations, true)) {
				unset($record['get']);
			}
			if (!in_array('update', $operations, true)) {
				unset($record['patch']);
			}
			if (!in_array('delete', $operations, true)) {
				unset($record['delete']);
			}
			if ($record) {
				$paths['/v1/'.$entity.'/{id}'] = $record;
			}

		}

		foreach (self::buildMaterialsPaths() as $path => $operations) {
			$paths[$path] = $operations;
		}

		foreach (self::buildVisualizationPaths() as $path => $operations) {
			$paths[$path] = $operations;
		}

		foreach (self::buildCommercePaths() as $path => $operations) {
			$paths[$path] = $operations;
		}

		// What a customer's own API key reads and writes under /v1/my/...
		foreach (self::buildAccountPaths() as $path => $operations) {
			$paths[$path] = $operations;
		}

		foreach (ConfigboxRuntimeApiCatalog::getEndpoints() as $endpoint) {
			$paths['/'.$endpoint['controller'].'/'.$endpoint['task']] = self::buildRuntimePath($endpoint);
		}

		return $paths;
	}

	/**
	 * The materials resource beside the entities: the resolver for any selection map or a live
	 * cart position, an order's frozen materials and its hand-over document, the push to the ERP,
	 * and the ERP pushing its item master in. Served by ConfigboxControllerApiv1::handleMaterials()
	 * The materials shapes as components: a resolved line, a skipped row, the purchasing sum, a frozen
	 * line, the hand-over document. Written from ConfigboxBomHelper::resolve() / makeLine() /
	 * makeSkipped() / flatten() / getFrozenMaterialsOfOrder() and ConfigboxBomPushHelper.
	 *
	 * @return array<string, array>
	 */
	protected static function buildMaterialsSchemas() {

		$num = array('type' => array('number', 'null'));
		$attributes = array('type' => array('object', 'array'), 'additionalProperties' => true, 'items' => array('type' => 'string'), 'maxItems' => 0,
			'description' => 'Attribute name => value, incl. configuration_code. An empty list when there are none.');
		$cut = array('type' => array('object', 'null'), 'description' => 'How to cut it; null when it is not cut to size.',
			'properties' => array(
				'pieces' => array('description' => 'Pieces per unit.') + $num,
				'length' => array('description' => 'Length of a piece.') + $num,
				'width' => array('description' => 'Width of a piece; null for a length cut.') + $num,
				'unit' => array('type' => 'string', 'description' => 'The unit of length and width, e.g. mm.'),
			));
		// A frozen line is the stored record: database columns, values as the database driver hands them.
		$dbNumber = array('type' => array('string', 'number', 'integer', 'null'));

		return array(
			'MaterialsLine' => array('type' => 'object', 'description' => 'One resolved line: what one row of the materials list gives for these selections.',
				'properties' => array(
					'rowId' => array('type' => 'integer', 'description' => 'The materials row.'),
					'groupId' => array('type' => 'integer', 'description' => 'Its group.'),
					'groupTitle' => array('type' => 'string', 'description' => 'The group\'s title.'),
					'kind' => array('type' => 'string', 'description' => 'The row kind: fixed, choice, pattern, kit, …'),
					'kitName' => array('type' => 'string', 'description' => 'The kit the line came from; empty when none.'),
					'partId' => array('type' => 'integer', 'description' => 'The part; 0 with a partNumber is a number the catalogue lacks.'),
					'partNumber' => array('type' => 'string', 'description' => 'The part number.'),
					'partTitle' => array('type' => 'string', 'description' => 'The part\'s title.'),
					'partStatus' => array('type' => 'string', 'description' => 'active, provisional or obsolete.'),
					'partRevision' => array('type' => 'string', 'description' => 'The part\'s revision.'),
					'sourceKey' => array('type' => 'string', 'description' => 'The part source it came from.'),
					'externalId' => array('type' => array('string', 'null'), 'description' => 'The ERP\'s own key, when it differs from the part number.'),
					'unit' => array('type' => 'string', 'description' => 'The unit quantities are counted in.'),
					'quantityPerUnit' => array('type' => 'number', 'description' => 'For one configured unit, after scrap.'),
					'quantity' => array('type' => 'number', 'description' => 'The line total after the position quantity and the rounding.'),
					'cut' => $cut,
					'attributes' => $attributes,
					'unitWeight' => array('description' => 'Weight of one unit; null when unknown.') + $num,
					'unitCost' => array('description' => 'Cost of one unit; null when unknown.') + $num,
					'isFinishedItem' => array('type' => 'boolean', 'description' => 'The row is flagged as the finished item.'),
					'reason' => array('type' => 'string', 'description' => 'Why the line is there, in words.'),
					'quantityReason' => array('type' => 'string', 'description' => 'How the quantity came about, in words.'),
					'kindReason' => array('type' => 'string', 'description' => 'How the row kind picked the part, in words.'),
					'problem' => array('type' => 'string', 'description' => 'What could not be resolved - never dropped silently. Empty when nothing.'),
				),
				'required' => array('rowId', 'partId', 'partNumber', 'unit', 'quantityPerUnit', 'quantity', 'cut', 'problem'),
			),
			'MaterialsSkipped' => array('type' => 'object', 'description' => 'A row (or grid cell) that gave nothing for these selections, and why.',
				'properties' => array(
					'rowId' => array('type' => 'integer', 'description' => 'The row.'),
					'groupId' => array('type' => 'integer', 'description' => 'Its group.'),
					'groupTitle' => array('type' => 'string', 'description' => 'The group\'s title.'),
					'partNumber' => array('type' => 'string', 'description' => 'The row\'s part number, if it names one.'),
					'partTitle' => array('type' => 'string', 'description' => 'The part\'s title.'),
					'why' => array('type' => 'string', 'description' => 'Why it gave nothing, in words.'),
					'applied' => array('type' => 'boolean', 'description' => 'True when the row held and gave nothing on purpose (e.g. quantity 0).'),
					'what' => array('type' => 'string', 'description' => 'What the row is, in words.'),
				),
				'required' => array('rowId', 'why', 'applied'),
			),
			'MaterialsPurchasingLine' => array('type' => 'object', 'description' => 'The purchasing view: identical parts summed.',
				'properties' => array(
					'partId' => array('type' => 'integer', 'description' => 'The part (resolver only).'),
					'partNumber' => array('type' => 'string', 'description' => 'The part number.'),
					'partTitle' => array('type' => 'string', 'description' => 'Its title.'),
					'partStatus' => array('type' => 'string', 'description' => 'Its status (resolver only).'),
					'unit' => array('type' => 'string', 'description' => 'The unit.'),
					'quantity' => array('type' => 'number', 'description' => 'The summed quantity.'),
					'lines' => array('type' => 'integer', 'description' => 'How many lines were summed (resolver only).'),
					'unitWeight' => array('description' => 'Weight of one unit (resolver only).') + $num,
					'unitCost' => array('description' => 'Cost of one unit (resolver only).') + $num,
					'externalId' => array('type' => array('string', 'null'), 'description' => 'The ERP\'s key (frozen materials only).'),
					'sourceKey' => array('type' => 'string', 'description' => 'The part source (frozen materials only).'),
				),
				'required' => array('partNumber', 'unit', 'quantity'),
			),
			'MaterialsFrozenLine' => array('type' => 'object', 'additionalProperties' => true,
				'description' => 'One line frozen with the order - the stored record as it is, so its members are the table\'s columns in snake_case.',
				'properties' => array(
					'id' => array('description' => 'The line\'s id - what a correction names.') + $dbNumber,
					'position_id' => array('description' => 'The order position.') + $dbNumber,
					'part_id' => array('description' => 'The part, if it was in the catalogue.') + $dbNumber,
					'group_title' => array('type' => 'string', 'description' => 'The group\'s title.'),
					'kit_name' => array('type' => 'string', 'description' => 'The kit, if any.'),
					'part_number' => array('type' => 'string', 'description' => 'The part number.'),
					'part_title' => array('type' => 'string', 'description' => 'Its title.'),
					'part_revision' => array('type' => 'string', 'description' => 'Its revision.'),
					'part_status' => array('type' => 'string', 'description' => 'Its status when frozen.'),
					'source_key' => array('type' => 'string', 'description' => 'The part source.'),
					'external_id' => array('type' => array('string', 'null'), 'description' => 'The ERP\'s key.'),
					'unit' => array('type' => 'string', 'description' => 'The unit.'),
					'quantity_per_unit' => array('description' => 'For one unit.') + $dbNumber,
					'quantity' => array('description' => 'The line total.') + $dbNumber,
					'original_quantity' => array('description' => 'The quantity before a correction; null when uncorrected.') + $dbNumber,
					'cut_pieces' => $dbNumber + array('description' => 'Pieces per unit, if cut.'),
					'cut_length' => $dbNumber + array('description' => 'Piece length, if cut.'),
					'cut_width' => $dbNumber + array('description' => 'Piece width, if cut.'),
					'cut_unit' => array('type' => 'string', 'description' => 'Unit of the cut.'),
					'attributes' => array('type' => array('string', 'null'), 'description' => 'The attributes, JSON-encoded.'),
					'unit_weight' => $dbNumber + array('description' => 'Weight of one unit.'),
					'unit_cost' => $dbNumber + array('description' => 'Cost of one unit.'),
					'is_removed' => $dbNumber + array('description' => '1 when a planner removed it.'),
					'is_manual' => $dbNumber + array('description' => '1 when a planner added it.'),
					'reason' => array('type' => array('string', 'null'), 'description' => 'Why it is there.'),
					'problem' => array('type' => 'string', 'description' => 'What could not be resolved.'),
				),
			),
			'MaterialsTotals' => array('type' => 'object', 'description' => 'What the parts weigh and cost, against what was sold. null where no line carries the figure.',
				'properties' => array(
					'weight' => array('description' => 'Total weight.') + $num,
					'cost' => array('description' => 'Total cost.') + $num,
					'priceNet' => array('type' => 'number', 'description' => 'What was sold, net.'),
					'margin' => array('description' => 'priceNet - cost.') + $num,
					'marginPercent' => array('description' => 'The margin in percent of priceNet.') + $num,
					'configuratorWeight' => array('description' => 'The configurator\'s own shipping weight, for comparison.') + $num,
				),
				'required' => array('weight', 'cost', 'priceNet', 'margin', 'marginPercent', 'configuratorWeight'),
			),
			'MaterialsPushRecord' => array('type' => 'object', 'description' => 'One hand-over attempt.',
				'properties' => array(
					'id' => array('type' => 'integer', 'description' => 'The attempt\'s record.'),
					'status' => array('type' => 'string', 'enum' => array('ok', 'failed'), 'description' => 'ok or failed.'),
					'erpDocumentId' => array('type' => array('string', 'null'), 'description' => 'The ERP\'s document id, when it answered one.'),
					'message' => array('type' => array('string', 'null'), 'description' => 'The confirmation, or the endpoint\'s answer.'),
					'sourceId' => array('type' => 'integer', 'description' => 'The part source.'),
					'sourceTitle' => array('type' => 'string', 'description' => 'Its title.'),
				),
				'required' => array('id', 'status', 'sourceId'),
			),
		);
	}

	/**
	 * The materials resource beside the entities: the resolver for any selection map or a live
	 * cart position, an order's frozen materials and its hand-over document, the push to the ERP,
	 * and the ERP pushing its item master in. Served by ConfigboxControllerApiv1::handleMaterials()
	 * and handlePushedParts(); documented by hand because they are not entity CRUD.
	 *
	 * @return array path => operations
	 */
	protected static function buildMaterialsPaths() {

		$tag = 'Materials';

		$line = array('$ref' => '#/components/schemas/MaterialsLine');

		$resolution = array('type' => 'object', 'description' => 'The resolver\'s result.', 'properties' => array(
			'productId' => array('type' => 'integer', 'description' => 'The product whose materials list was resolved.'),
			'revision' => array('type' => 'integer', 'description' => 'The list\'s revision at the time.'),
			'status' => array('type' => 'string', 'description' => 'draft or active - only an active list is frozen onto orders.'),
			'positionQuantity' => array('type' => 'integer', 'description' => 'How many of the configured product the line quantities are for (1 unless a quantity was given).'),
			'configurationCode' => array('type' => 'string', 'description' => 'The configuration code the product\'s generator makes of the selections; empty when it has none, or it is made only for a cart line or a document.'),
			'lines' => array('type' => 'array', 'items' => $line, 'description' => 'What the product needs, one entry per row that applied, in list order.'),
			'skipped' => array('type' => 'array', 'description' => 'The rows that gave nothing for these selections, and why.',
				'items' => array('$ref' => '#/components/schemas/MaterialsSkipped')),
			'problems' => array('type' => 'array', 'items' => array('type' => 'string'),
				'description' => 'Product-level problems: the configuration code, a group\'s condition, a group\'s promise.'),
			'flattened' => array('type' => 'array', 'items' => array('$ref' => '#/components/schemas/MaterialsPurchasingLine'),
				'description' => 'The purchasing view: identical parts summed.'),
			'cutList' => array('type' => 'array', 'items' => $line, 'description' => 'The lines that are cut to size, for the workshop. Empty when none is.'),
			'totals' => array('type' => 'object', 'description' => 'The roll-ups.', 'required' => array('lines', 'weight', 'cost', 'problems'), 'properties' => array(
				'lines' => array('type' => 'integer', 'description' => 'How many lines.'),
				'weight' => array('type' => array('number', 'null'), 'description' => 'What they weigh; null when no line knows.'),
				'cost' => array('type' => array('number', 'null'), 'description' => 'What they cost; null when no line knows.'),
				'problems' => array('type' => 'integer', 'description' => 'Product problems plus lines with a problem.'),
			)),
			'finishedItem' => array('oneOf' => array($line, array('type' => 'null')),
				'description' => 'The line of the row flagged as the finished item, or null.'),
		), 'required' => array('productId', 'revision', 'status', 'positionQuantity', 'configurationCode', 'lines', 'skipped', 'problems', 'flattened', 'cutList', 'totals', 'finishedItem'));

		$selectionParams = array(
			array('name' => 'product', 'in' => 'query', 'required' => true, 'schema' => array('type' => 'integer'),
				'description' => 'The product whose list to resolve.'),
			array('name' => 's', 'in' => 'query', 'required' => false, 'style' => 'deepObject', 'explode' => true,
				'schema' => array('type' => 'object', 'additionalProperties' => array('type' => 'string')),
				'description' => 'The selections: `s[<questionId>]=<answerId or typed value>`, one per question. A question left out is unanswered.'),
			array('name' => 'quantity', 'in' => 'query', 'required' => false, 'schema' => array('type' => 'integer', 'minimum' => 1, 'default' => 1),
				'description' => 'The position quantity the line totals are multiplied by before the rounding.'),
		);

		$orderId = array('name' => 'orderId', 'in' => 'path', 'required' => true, 'schema' => array('type' => 'integer'),
			'description' => 'The order\'s id (the `sales-order` record), not its order number.');

		$pushRecord = array('$ref' => '#/components/schemas/MaterialsPushRecord');

		$s = function ($description) {
			return array('type' => 'string', 'description' => $description);
		};
		$i = function ($description) {
			return array('type' => 'integer', 'description' => $description);
		};

		$frozen = array('type' => 'object', 'description' => 'The materials frozen with the order.',
			'required' => array('positions', 'flattened', 'cutList', 'problems', 'revisionRange', 'hasLines', 'totals'),
			'properties' => array(
				'positions' => array('type' => 'array', 'description' => 'One entry per order position.', 'items' => array('type' => 'object',
					'required' => array('positionId', 'productTitle', 'quantity', 'configurationCode', 'lines', 'totals'),
					'properties' => array(
						'positionId' => $i('The order position.'),
						'productTitle' => $s('The product, as ordered.'),
						'quantity' => $i('How many were ordered.'),
						'configurationCode' => $s('The configuration code; empty when the product has none.'),
						'lines' => array('type' => 'array', 'items' => array('$ref' => '#/components/schemas/MaterialsFrozenLine'), 'description' => 'Its frozen lines, removed ones included (flagged).'),
						'totals' => array('$ref' => '#/components/schemas/MaterialsTotals', 'description' => 'The position\'s roll-ups.'),
					))),
				'flattened' => array('type' => 'array', 'items' => array('$ref' => '#/components/schemas/MaterialsPurchasingLine'), 'description' => 'The purchasing view over the active lines.'),
				'cutList' => array('type' => 'array', 'items' => array('$ref' => '#/components/schemas/MaterialsFrozenLine'), 'description' => 'The active lines that are cut to size.'),
				'problems' => $i('Active lines with a problem.'),
				'revisionRange' => $s('The list revision(s) the lines came from, e.g. "4" or "3-4"; empty when unknown.'),
				'hasLines' => array('type' => 'boolean', 'description' => 'Whether the order carries any materials.'),
				'totals' => array('$ref' => '#/components/schemas/MaterialsTotals', 'description' => 'The order\'s roll-ups.'),
			));

		$documentLine = array('type' => 'object', 'description' => 'One active line.',
			'required' => array('lineId', 'partNumber', 'quantity', 'unit'),
			'properties' => array(
				'lineId' => $i('The frozen line.'),
				'partNumber' => $s('The part number.'),
				'externalId' => array('type' => array('string', 'null'), 'description' => 'The ERP\'s own key, when known.'),
				'sourceKey' => $s('The part source.'),
				'title' => $s('The part\'s title.'),
				'revision' => $s('Its revision.'),
				'quantity' => array('type' => 'number', 'description' => 'The line total.'),
				'quantityPerUnit' => array('type' => 'number', 'description' => 'For one unit.'),
				'unit' => $s('The unit.'),
				'cut' => array('type' => array('object', 'null'), 'description' => 'How to cut it; null when not cut.', 'properties' => array(
					'pieces' => array('type' => array('number', 'null'), 'description' => 'Pieces per unit.'),
					'length' => array('type' => 'number', 'description' => 'Piece length.'),
					'width' => array('type' => array('number', 'null'), 'description' => 'Piece width.'),
					'unit' => $s('Unit of length and width.'),
				)),
				'attributes' => array('type' => array('object', 'array'), 'additionalProperties' => true, 'items' => array('type' => 'string'), 'maxItems' => 0,
					'description' => 'Attribute name => value. An empty list when there are none.'),
				'isFinishedItem' => array('type' => 'boolean', 'description' => 'The finished item.'),
				'isManual' => array('type' => 'boolean', 'description' => 'Added by a planner.'),
				'group' => $s('The group\'s title.'),
				'kit' => $s('The kit, if any.'),
				'problem' => $s('What could not be resolved; empty when nothing.'),
			));

		$document = array('type' => 'object', 'description' => 'The hand-over document.',
			'required' => array('document', 'version', 'idempotencyKey', 'generatedAt', 'site', 'order', 'positions', 'purchasing', 'totals', 'revisionRange', 'problems'),
			'properties' => array(
				'document' => array('type' => 'string', 'const' => 'configbox.order-materials', 'description' => 'What this is.'),
				'version' => $i('The document format version.'),
				'idempotencyKey' => $s('Changes only when the lines do - key on it and an order is never booked twice.'),
				'generatedAt' => $s('When this was produced (UTC, Y-m-d H:i:s).'),
				'site' => $s('The store\'s base URL.'),
				'order' => array('type' => 'object', 'description' => 'The order.', 'required' => array('id', 'createdOn', 'status', 'customer'), 'properties' => array(
					'id' => $i('The order id.'),
					'createdOn' => $s('When it was placed.'),
					'status' => $i('Its status id.'),
					'customer' => array('type' => 'object', 'description' => 'Who ordered, and where it goes.', 'properties' => array(
						'company' => $s('Billing company.'),
						'firstName' => $s('Billing first name.'),
						'lastName' => $s('Billing last name.'),
						'email' => $s('Billing e-mail.'),
						'vatNumber' => $s('VAT number.'),
						'shipping' => array('type' => 'object', 'description' => 'The delivery address.', 'properties' => array(
							'company' => $s('Company.'),
							'name' => $s('Name.'),
							'address' => $s('Street lines.'),
							'postCode' => $s('Post code.'),
							'city' => $s('City.'),
							'country' => $s('ISO country code.'),
						)),
					)),
				)),
				'positions' => array('type' => 'array', 'description' => 'One entry per order position.', 'items' => array('type' => 'object',
					'required' => array('positionId', 'productTitle', 'quantity', 'configurationCode', 'lines'),
					'properties' => array(
						'positionId' => $i('The order position.'),
						'productTitle' => $s('The product.'),
						'quantity' => $i('How many.'),
						'configurationCode' => $s('The configuration code.'),
						'lines' => array('type' => 'array', 'items' => $documentLine, 'description' => 'Its active lines.'),
					))),
				'purchasing' => array('type' => 'array', 'items' => array('$ref' => '#/components/schemas/MaterialsPurchasingLine'), 'description' => 'Identical parts summed.'),
				'totals' => array('$ref' => '#/components/schemas/MaterialsTotals'),
				'revisionRange' => $s('The list revision(s) the lines came from.'),
				'problems' => $i('Active lines with a problem.'),
			));

		$partsRun = array('type' => 'object', 'description' => 'What the batch did.',
			'required' => array('run', 'status', 'batch', 'seen', 'created', 'updated', 'adopted', 'obsoleted', 'complete'),
			'properties' => array(
				'run' => $i('The sync run this batch belongs to - batches of one delivery share it.'),
				'status' => $s('The run\'s status: running until the batch with complete:true, then done or failed.'),
				'batch' => array('type' => 'object', 'description' => 'This batch alone.', 'properties' => array(
					'created' => $i('Parts created.'),
					'updated' => $i('Parts updated.'),
					'adopted' => $i('Provisional parts that got their number.'),
				)),
				'seen' => $i('Parts delivered so far in the run.'),
				'created' => $i('Created so far in the run.'),
				'updated' => $i('Updated so far in the run.'),
				'adopted' => $i('Adopted so far in the run.'),
				'obsoleted' => $i('Marked obsolete when the run completed.'),
				'complete' => array('type' => 'boolean', 'description' => 'This batch ended the delivery.'),
			));

		return array(
			'/v1/materials/resolve' => array('get' => array(
				'tags' => array($tag),
				'summary' => 'Resolve a product\'s materials for a selection map',
				'description' => 'What the product\'s materials list gives for these selections - the lines with '
					.'their quantities, cuts, attributes and reasons, the rows that did not apply and why, the '
					.'problems, the purchasing view and the totals. Nothing is stored. Needs `materials:view`.',
				'operationId' => 'resolveMaterials',
				'parameters' => $selectionParams,
				'responses' => array('200' => self::jsonResponse('The resolution.', self::envelope($resolution))) + self::failureResponses(true),
			)),
			'/v1/materials/position/{cartPositionId}' => array('get' => array(
				'tags' => array($tag),
				'summary' => 'Resolve the materials of a live cart position',
				'description' => 'The same resolution for a cart position\'s current selections and quantity. Needs `materials:view`.',
				'operationId' => 'resolveMaterialsForPosition',
				'parameters' => array(array('name' => 'cartPositionId', 'in' => 'path', 'required' => true, 'schema' => array('type' => 'integer'),
					'description' => 'The cart position\'s id - one configured product in a cart.')),
				'responses' => array('200' => self::jsonResponse('The resolution.', self::envelope($resolution))) + self::failureResponses(),
			)),
			'/v1/materials/order/{orderId}' => array('get' => array(
				'tags' => array($tag),
				'summary' => 'An order\'s frozen materials',
				'description' => 'The materials frozen when the order was placed, per position, with the purchasing '
					.'view, the cut list, the problems and the totals - corrections included, removed lines flagged. '
					.'Needs `materials:view`.',
				'operationId' => 'getOrderMaterials',
				'parameters' => array($orderId),
				'responses' => array('200' => self::jsonResponse('The frozen materials.', self::envelope($frozen))) + self::failureResponses(),
			)),
			'/v1/materials/order/{orderId}/document' => array('get' => array(
				'tags' => array($tag),
				'summary' => 'The hand-over document of an order',
				'description' => 'One JSON document for the ERP: the order and its customer, every position with its '
					.'configuration code and lines, the purchasing view, the totals - and an `idempotencyKey` that '
					.'changes only when the lines do, so an ERP that keys on it never books the same order twice. '
					.'What a REST source\'s push sends and a webhook with materials attaches. Needs `materials:view`.',
				'operationId' => 'getOrderMaterialsDocument',
				'parameters' => array($orderId),
				'responses' => array('200' => self::jsonResponse('The document.', self::envelope($document))) + self::failureResponses(true),
			)),
			'/v1/materials/order/{orderId}/push' => array('post' => array(
				'tags' => array($tag),
				'summary' => 'Hand an order\'s materials to the ERP',
				'description' => 'Pushes the hand-over document to one part source, or to every source that can take '
					.'orders. Every attempt is recorded on the order, failed ones too. Needs `materials:manage`.',
				'operationId' => 'pushOrderMaterials',
				'parameters' => array($orderId),
				'requestBody' => array('required' => false, 'content' => array('application/json' => array('schema' => array(
					'type' => 'object', 'properties' => array(
						'source_id' => array('type' => 'integer', 'description' => 'One source; 0 or omitted means every pushable one.'),
					),
				)))),
				'responses' => array('200' => self::jsonResponse('The attempts.', self::envelope(array('type' => 'object', 'properties' => array(
					'pushes' => array('type' => 'array', 'items' => $pushRecord, 'description' => 'One entry per part source the document was handed to.'),
				))))) + self::failureResponses(true),
			)),
			'/v1/materials/parts' => array('post' => array(
				'tags' => array($tag),
				'summary' => 'Push parts into the catalogue',
				'description' => 'The ERP delivers its item master to a part source of the `push` kind, in batches. '
					.'Parts are matched by part number - created, updated, or adopted when a provisional part carries '
					.'the number. `complete: true` on the last batch marks every part of the source the batches did '
					.'not deliver obsolete; parts are never deleted. The whole batch is refused when an entry lacks '
					.'partNumber or title. Needs `materials:manage`.',
				'operationId' => 'pushParts',
				'requestBody' => array('required' => true, 'content' => array('application/json' => array('schema' => array(
					'type' => 'object', 'required' => array('source', 'parts'), 'properties' => array(
						'source' => array('type' => 'integer', 'description' => 'The part source\'s id (a source of the push kind).'),
						'complete' => array('type' => 'boolean', 'default' => false, 'description' => 'This batch ends a complete delivery of the catalogue.'),
						'parts' => array('type' => 'array', 'description' => 'The parts of this batch.', 'items' => array('type' => 'object', 'required' => array('partNumber', 'title'), 'properties' => array(
							'partNumber' => array('type' => 'string', 'description' => 'The ERP\'s article number - what parts are matched by. A string: leading zeros are kept.'),
							'title' => array('type' => 'string', 'description' => 'The part\'s name as the ERP has it.'),
							'unit' => array('type' => 'string', 'description' => 'The unit quantities are counted in, as the ERP names it: pc, m, m2, kg, l.'),
							'externalId' => array('type' => 'string', 'description' => 'The ERP\'s own key for the part, when it differs from the part number.'),
							'description' => array('type' => 'string', 'description' => 'Longer text about the part.'),
							'packSize' => array('type' => 'number', 'description' => 'Units per pack, for rows that round up to whole packs.'),
							'weight' => array('type' => 'number', 'description' => 'Weight of one unit in the store\'s weight unit.'),
							'unitCost' => array('type' => 'number', 'description' => 'Purchase cost of one unit in the base currency.'),
							'revision' => array('type' => 'string', 'description' => 'The part\'s revision as the ERP tracks it.'),
							'active' => array('type' => 'boolean', 'description' => 'False marks the part obsolete. Default true.'),
						))),
					),
				)))),
				'responses' => array('200' => self::jsonResponse('What the batch did.', self::envelope($partsRun))) + self::failureResponses(true),
			)),
		);

	}

	/**
	 * One task-style runtime endpoint (configurator, cart, auth).
	 *
	 * @param array $endpoint From ConfigboxRuntimeApiCatalog
	 * @return array
	 */
	protected static function buildRuntimePath(array $endpoint) {

		$parameters = array();

		foreach ($endpoint['params'] as $name => $param) {
			$parameters[] = array(
				'name' => $name,
				'in' => 'query',
				'required' => !empty($param['required']),
				'description' => $param['description'],
				'schema' => array('type' => isset($param['type']) ? $param['type'] : 'string'),
			);
		}

		$operation = array(
			'tags' => array($endpoint['tag']),
			'summary' => $endpoint['summary'],
			'description' => $endpoint['description'],
			'operationId' => $endpoint['controller'].ucfirst($endpoint['task']),
			'security' => array(array()),
			'parameters' => $parameters,
			'responses' => array(
				(string) $endpoint['status'] => self::jsonResponse(
					$endpoint['returns'],
					self::envelope(array('$ref' => '#/components/schemas/'.$endpoint['response']))
				),
			),
		);

		// What each failure means on THIS endpoint, with its codes - all problem+json bodies.
		foreach ($endpoint['errors'] as $status => $description) {
			$operation['responses'][(string) $status] = self::problemResponse($description);
		}

		return array(strtolower($endpoint['method']) => $operation);
	}

	/**
	 * A failure response with its own description, as application/problem+json.
	 *
	 * @param string $description
	 * @return array
	 */
	protected static function problemResponse($description) {
		return array(
			'description' => $description,
			'content' => array('application/problem+json' => array('schema' => array('$ref' => '#/components/schemas/Problem'))),
		);
	}

	// ---------------------------------------------------------------------------------------------
	// Commerce resources and webhooks
	// ---------------------------------------------------------------------------------------------

	/**
	 * The component name of a commerce resource's representation: quote => QuoteResource.
	 *
	 * @param string $type
	 * @return string
	 */
	public static function getResourceSchemaName($type) {
		return str_replace(' ', '', ucwords(str_replace('-', ' ', $type))).'Resource';
	}

	/**
	 * Every commerce resource's schema as a component, plus the shapes they share (Money, PartyRef,
	 * AddressSnapshot). From ConfigboxApiResourceSchemas - the same declaration the committed files
	 * under generated/schemas/resources are written from - with `#/$defs/X` pointed at the component.
	 *
	 * @return array<string, array>
	 */
	protected static function buildResourceSchemas() {

		$schemas = array();

		foreach (ConfigboxApiResourceSchemas::getSharedDefinitions() as $name => $definition) {
			$schemas[$name] = self::pointDefsAtComponents($definition);
		}

		foreach (ConfigboxApiResourceSchemas::getSchemas() as $type => $schema) {
			unset($schema['$schema'], $schema['$id'], $schema['$defs']);
			$schemas[self::getResourceSchemaName($type)] = self::markOpenMaps(self::pointDefsAtComponents($schema));
		}

		$schemas['WebhookEnvelope'] = ConfigboxApiResourceSchemas::webhookEnvelope();

		return $schemas;
	}

	/**
	 * A resource schema states a free-form map (a form's other answers by field name) as a bare
	 * `{type: object}`. Here that is said explicitly - `additionalProperties: true` - so the document
	 * has no object left whose shape is unstated. The committed resource schemas are untouched.
	 *
	 * @param array $schema
	 * @return array
	 */
	protected static function markOpenMaps(array $schema) {

		$isObject = isset($schema['type']) && ($schema['type'] === 'object' || (is_array($schema['type']) && in_array('object', $schema['type'], true)));

		if ($isObject && !isset($schema['properties']) && !isset($schema['additionalProperties']) && !isset($schema['patternProperties']) && !isset($schema['$ref'])) {
			$schema['additionalProperties'] = true;
		}

		foreach (array('properties', 'patternProperties') as $key) {
			if (isset($schema[$key]) && is_array($schema[$key])) {
				foreach ($schema[$key] as $name => $sub) {
					if (is_array($sub)) {
						$schema[$key][$name] = self::markOpenMaps($sub);
					}
				}
			}
		}

		if (isset($schema['items']) && is_array($schema['items'])) {
			$schema['items'] = self::markOpenMaps($schema['items']);
		}

		return $schema;
	}

	/**
	 * @param array $schema
	 * @return array
	 */
	protected static function pointDefsAtComponents(array $schema) {
		$json = json_encode($schema, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
		$json = str_replace('"#/$defs/', '"#/components/schemas/', $json);
		return json_decode($json, true);
	}

	/**
	 * /v1/commerce/... - generated from ConfigboxApiResources, so a resource, filter or action added
	 * there is documented here at once.
	 *
	 * @return array path => operations
	 */
	/**
	 * The person's own account, for the API keys customers and sales partners issue themselves
	 * (ConfigboxCustomerApiKeys): served by ConfigboxControllerApiv1::handleMy() with
	 * ConfigboxApiMyHelper. Quotes, orders, the company and the customers are the commerce
	 * resources' shapes, filtered to what this person may see.
	 *
	 * @return array<string, array>
	 */
	protected static function buildAccountPaths() {

		$tag = 'My account';
		$paths = array();
		$s = function ($description) {
			return array('type' => 'string', 'description' => $description);
		};
		$nullable = function ($schema) {
			return array('oneOf' => array($schema, array('type' => 'null')));
		};
		$keyNote = ' Works with an API key a customer or sales partner made in their account (and with any key bound to a customer).';
		$idParam = array('name' => 'id', 'in' => 'path', 'required' => true, 'schema' => array('type' => 'integer'), 'description' => 'Its ID.');
		$paging = array(array('$ref' => '#/components/parameters/limit'), array('$ref' => '#/components/parameters/offset'));

		$account = array('type' => 'object', 'required' => array('person', 'company', 'salesPartner', 'key', 'links'), 'properties' => array(
			'person' => array('type' => 'object', 'description' => 'Who the key acts as.', 'properties' => array(
				'partyId' => array('type' => array('integer', 'null'), 'description' => 'The person\'s party, or null for a shop account without one.'),
				'name' => $s('Their name.'),
				'email' => $s('Their e-mail address.'),
			)),
			'company' => $nullable(array('type' => 'object', 'description' => 'The company the person belongs to.', 'properties' => array(
				'id' => array('type' => 'integer', 'description' => 'The company ID (the `company` resource).'),
				'name' => $s('Its name.'),
				'role' => array('type' => array('string', 'null'), 'description' => 'The person\'s role in it: admin, approver, buyer, or null.'),
			))),
			'salesPartner' => $nullable(array('type' => 'object', 'description' => 'The sales partner the person works for.', 'properties' => array(
				'id' => array('type' => 'integer', 'description' => 'The sales partner\'s company ID.'),
			))),
			'key' => array('type' => 'object', 'description' => 'The key making this request.', 'properties' => array(
				'id' => array('type' => 'integer', 'description' => 'Its ID.'),
				'name' => $s('The name its holder gave it.'),
				'preset' => array('type' => array('string', 'null'), 'description' => 'The preset it was made with: read, configure, quotes, orders, partner_read, partner_sync or custom; null for a key not made in the account.'),
				'scopes' => array('type' => 'array', 'items' => array('type' => 'string'), 'description' => 'What it may do.'),
				'expires' => array('type' => array('string', 'null'), 'format' => 'date-time', 'description' => 'When it stops working (UTC).'),
				'customerKey' => array('type' => 'boolean', 'description' => 'Whether it is a key made in the account - such a key reaches /v1/my and the MCP endpoint only.'),
			)),
			'links' => array('type' => 'object', 'description' => 'Where to go next.', 'additionalProperties' => array('type' => 'string', 'format' => 'uri')),
		));

		$paths['/v1/my'] = array('get' => array(
			'tags' => array($tag),
			'summary' => 'Who this key acts as, and what it may do',
			'description' => 'The person, their company and sales partner, the key\'s preset, scopes and expiry, and links to what it can read.'.$keyNote,
			'operationId' => 'getMyAccount',
			'responses' => array('200' => self::jsonResponse('The account.', self::envelope($account))) + self::failureResponses(),
		));

		foreach (array('quote' => array('quotes', 'Quote'), 'order' => array('orders', 'Order')) as $type => $names) {
			$ref = array('$ref' => '#/components/schemas/'.self::getResourceSchemaName($type));
			$paths['/v1/my/'.$names[0]] = array('get' => array(
				'tags' => array($tag),
				'summary' => 'List my '.$names[0],
				'description' => 'The person\'s and their colleagues\' '.$names[0].', newest first; with `partner:view` also those of the sales partner\'s customers. Needs `account:view`.'.$keyNote,
				'operationId' => 'listMy'.$names[1].'s',
				'parameters' => $paging,
				'responses' => array('200' => self::jsonResponse('A page.', self::envelope(array('type' => 'object', 'properties' => array(
					'type' => array('type' => 'string', 'description' => 'The resource type: '.$type.'.'),
					'items' => array('type' => 'array', 'items' => $ref, 'description' => 'The '.$names[0].' of this page, each in full.'),
				)), array('$ref' => '#/components/schemas/PagingMeta')))) + self::failureResponses(),
			));
			$paths['/v1/my/'.$names[0].'/{id}'] = array('get' => array(
				'tags' => array($tag),
				'summary' => 'Read one of my '.$names[0],
				'description' => 'One '.$type.', if the person may see it - otherwise 404, never 403. Needs `account:view`.'.$keyNote,
				'operationId' => 'getMy'.$names[1],
				'parameters' => array($idParam),
				'responses' => array('200' => self::jsonResponse('The '.$type.'.', self::envelope($ref))) + self::failureResponses(),
			));
		}

		$paths['/v1/my/company'] = array('get' => array(
			'tags' => array($tag),
			'summary' => 'Read my company',
			'description' => 'The company the person belongs to; 404 when they belong to none. Needs `account:view`.'.$keyNote,
			'operationId' => 'getMyCompany',
			'responses' => array('200' => self::jsonResponse('The company.', self::envelope(array('$ref' => '#/components/schemas/'.self::getResourceSchemaName('company'))))) + self::failureResponses(),
		));

		$party = array('$ref' => '#/components/schemas/'.self::getResourceSchemaName('party'));
		$customerBody = array('required' => true, 'content' => array('application/json' => array('schema' => array(
			'type' => 'object',
			'description' => 'The customer\'s fields, camelCase as in the party resource (name, email, phone, address fields ...). An unknown field is refused.',
			'additionalProperties' => true,
		))));

		$paths['/v1/my/customers'] = array(
			'get' => array(
				'tags' => array($tag),
				'summary' => 'List my customers',
				'description' => 'A sales partner\'s customers. Needs `partner:view`; 404 for a person who is not with a sales partner.'.$keyNote,
				'operationId' => 'listMyCustomers',
				'responses' => array('200' => self::jsonResponse('The customers.', self::envelope(array('type' => 'object', 'properties' => array(
					'type' => array('type' => 'string', 'description' => 'The resource type: party.'),
					'items' => array('type' => 'array', 'items' => $party, 'description' => 'The customers.'),
				)), array('$ref' => '#/components/schemas/PagingMeta')))) + self::failureResponses(),
			),
			'post' => array(
				'tags' => array($tag),
				'summary' => 'Add a customer',
				'description' => 'Adds a customer to the sales partner. Needs `partner:manage`.'.$keyNote,
				'operationId' => 'createMyCustomer',
				'requestBody' => $customerBody,
				'responses' => array('201' => self::jsonResponse('The new customer.', self::envelope($party))) + self::failureResponses(true),
			),
		);

		$paths['/v1/my/customers/{id}'] = array(
			'get' => array(
				'tags' => array($tag),
				'summary' => 'Read one of my customers',
				'description' => 'One of the sales partner\'s customers; 404 for anyone else\'s. Needs `partner:view`.'.$keyNote,
				'operationId' => 'getMyCustomer',
				'parameters' => array($idParam),
				'responses' => array('200' => self::jsonResponse('The customer.', self::envelope($party))) + self::failureResponses(),
			),
			'patch' => array(
				'tags' => array($tag),
				'summary' => 'Change one of my customers',
				'description' => 'Changes the fields sent; 404 for a customer of someone else. Needs `partner:manage`.'.$keyNote,
				'operationId' => 'updateMyCustomer',
				'parameters' => array($idParam),
				'requestBody' => $customerBody,
				'responses' => array('200' => self::jsonResponse('The customer.', self::envelope($party))) + self::failureResponses(true),
			),
		);

		// The person's own webhooks (ConfigboxCustomerWebhooks).
		$eventKeys = ConfigboxCustomerWebhooks::getKeys();
		$delivery = array('type' => 'object', 'description' => 'One delivery of the log.', 'properties' => array(
			'id' => array('type' => 'integer', 'description' => 'The delivery ID (header X-CBX-Delivery).'),
			'event' => $s('The event key, or webhook.test.'),
			'status' => array('type' => 'string', 'enum' => array('pending', 'ok', 'failed', 'dead', 'expired'), 'description' => 'pending: not sent yet (or kept while the webhook is paused); ok: delivered; failed: will be tried again at nextAttemptAt; dead: given up after the last try; expired: not sent, it waited longer than '.ConfigboxCustomerWebhooks::getHoldDays().' days.'),
			'attempts' => array('type' => 'integer', 'description' => 'Attempts made.'),
			'responseStatus' => array('type' => array('integer', 'null'), 'description' => 'The HTTP status the receiver answered last, null when it did not answer.'),
			'createdAt' => array('type' => array('string', 'null'), 'format' => 'date-time', 'description' => 'When the event happened (UTC).'),
			'lastAttemptAt' => array('type' => array('string', 'null'), 'format' => 'date-time', 'description' => 'The last attempt (UTC).'),
			'nextAttemptAt' => array('type' => array('string', 'null'), 'format' => 'date-time', 'description' => 'The next attempt (UTC), null when none is due.'),
		));
		$webhook = array('type' => 'object', 'required' => array('id', 'url', 'events', 'status'), 'properties' => array(
			'id' => array('type' => 'integer', 'description' => 'Its ID (header X-CBX-Webhook).'),
			'name' => $s('A name for people; the host of the address unless one was given.'),
			'url' => array('type' => 'string', 'format' => 'uri', 'description' => 'Where the deliveries are POSTed: https, on the public internet.'),
			'events' => array('type' => 'array', 'items' => array('type' => 'string', 'enum' => $eventKeys), 'description' => 'The events it gets.'),
			'status' => array('type' => 'string', 'enum' => array('active', 'paused'), 'description' => 'Paused: nothing is sent, but its events are kept; once it is active again they go out, oldest first. A delivery that could not go out within '.ConfigboxCustomerWebhooks::getHoldDays().' days is dropped (status expired).'),
			'pausedBy' => array('type' => array('string', 'null'), 'enum' => array('auto', 'owner', 'store', null), 'description' => 'auto: ten failed attempts in a row; owner: the person; store: the store (only the store can switch it on again).'),
			'pausedAt' => array('type' => array('string', 'null'), 'format' => 'date-time', 'description' => 'When it was paused (UTC).'),
			'consecutiveFailures' => array('type' => 'integer', 'description' => 'Failed attempts since the last delivered one; ten pause it.'),
			'lastDelivery' => $nullable(array('type' => 'object', 'description' => 'The last attempt.', 'properties' => array(
				'at' => array('type' => 'string', 'format' => 'date-time', 'description' => 'When (UTC).'),
				'status' => $s('ok or failed.'),
			))),
			'includesPartnerCustomers' => array('type' => 'boolean', 'description' => 'Whether it also hears about the documents of the sales partner\'s customers (made by a sales partner person with partner:view).'),
			'createdAt' => array('type' => array('string', 'null'), 'format' => 'date-time', 'description' => 'When it was made (UTC).'),
			'deliveries' => array('type' => 'array', 'items' => $delivery, 'description' => 'One webhook only: its newest 20 deliveries.'),
		));
		$webhookNote = ' Each delivery is a signed POST (X-CBX-Signature: t=<unix>,v1=HMAC-SHA256 hex of "<t>.<raw body>" with the secret) whose `resource` is exactly what GET /v1/my/quotes/{id} or /v1/my/orders/{id} returns for this person. Every event, field and header, and what the receiver answers: '.ConfigboxCustomerWebhookDocs::getPageUrl().' (OpenAPI: '.ConfigboxCustomerWebhookDocs::getDocumentUrl().').';

		$paths['/v1/my/webhooks'] = array(
			'get' => array(
				'tags' => array($tag),
				'summary' => 'List my webhooks',
				'description' => 'The person\'s own webhooks, with the events they may choose from (`events`) and how many they may have (`max`). Needs `account:view`.'.$keyNote,
				'operationId' => 'listMyWebhooks',
				'responses' => array('200' => self::jsonResponse('The webhooks.', self::envelope(array('type' => 'object', 'properties' => array(
					'type' => array('type' => 'string', 'description' => 'The resource type: webhook.'),
					'items' => array('type' => 'array', 'items' => $webhook, 'description' => 'The webhooks, newest first.'),
					'events' => array('type' => 'array', 'items' => array('type' => 'string'), 'description' => 'The event keys this person may subscribe to.'),
					'max' => array('type' => 'integer', 'description' => 'How many webhooks the person may have.'),
				)), array('$ref' => '#/components/schemas/PagingMeta')))) + self::failureResponses(),
			),
			'post' => array(
				'tags' => array($tag),
				'summary' => 'Set up a webhook',
				'description' => 'Registers a webhook; the answer carries its signing `secret` - the only time it is shown. Needs `account:manage`. A private, loopback or non-https address is refused (422).'.$webhookNote.$keyNote,
				'operationId' => 'createMyWebhook',
				'requestBody' => array('required' => true, 'content' => array('application/json' => array('schema' => array(
					'type' => 'object', 'required' => array('url', 'events'), 'additionalProperties' => false,
					'properties' => array(
						'url' => array('type' => 'string', 'format' => 'uri', 'description' => 'https address on the public internet.'),
						'events' => array('type' => 'array', 'items' => array('type' => 'string', 'enum' => $eventKeys), 'description' => 'The events to get (at least one).'),
						'name' => $s('Optional name, up to 100 characters.'),
					),
				)))),
				'responses' => array('201' => self::jsonResponse('The webhook, with its secret.', self::envelope(array('allOf' => array($webhook, array('type' => 'object', 'properties' => array(
					'secret' => $s('The signing secret (whsec_...). Shown once.'),
				))))))) + self::failureResponses(true),
			),
		);

		$paths['/v1/my/webhooks/{id}'] = array(
			'get' => array(
				'tags' => array($tag),
				'summary' => 'Read one of my webhooks',
				'description' => 'One webhook with its newest 20 deliveries; 404 for anyone else\'s. Needs `account:view`.'.$keyNote,
				'operationId' => 'getMyWebhook',
				'parameters' => array($idParam),
				'responses' => array('200' => self::jsonResponse('The webhook.', self::envelope($webhook))) + self::failureResponses(),
			),
			'patch' => array(
				'tags' => array($tag),
				'summary' => 'Change, pause or resume one of my webhooks',
				'description' => 'Changes `events`, `name` or `status` (active / paused). The address cannot change - make a new webhook. 409 PAUSED_BY_STORE when the store paused it. Needs `account:manage`.'.$keyNote,
				'operationId' => 'updateMyWebhook',
				'parameters' => array($idParam),
				'requestBody' => array('required' => true, 'content' => array('application/json' => array('schema' => array(
					'type' => 'object', 'additionalProperties' => false,
					'properties' => array(
						'events' => array('type' => 'array', 'items' => array('type' => 'string', 'enum' => $eventKeys), 'description' => 'The events to get.'),
						'name' => $s('Its name.'),
						'status' => array('type' => 'string', 'enum' => array('active', 'paused'), 'description' => 'Pause it, or switch it on again (clears the run of failures).'),
					),
				)))),
				'responses' => array('200' => self::jsonResponse('The webhook.', self::envelope($webhook)), '409' => self::problemResponse('PAUSED_BY_STORE: the store paused this webhook; only the store can switch it on again.')) + self::failureResponses(true),
			),
			'delete' => array(
				'tags' => array($tag),
				'summary' => 'Delete one of my webhooks',
				'description' => 'Deletes it with its delivery log. Needs `account:manage`.'.$keyNote,
				'operationId' => 'deleteMyWebhook',
				'parameters' => array($idParam),
				'responses' => array('200' => self::jsonResponse('Deleted.', self::envelope(array('type' => 'object', 'properties' => array(
					'type' => $s('webhook'), 'id' => array('type' => 'integer', 'description' => 'Its ID.'), 'deleted' => array('type' => 'boolean', 'description' => 'true'),
				))))) + self::failureResponses(),
			),
		);

		$paths['/v1/my/webhooks/{id}/test'] = array('post' => array(
			'tags' => array($tag),
			'summary' => 'Send the test event to one of my webhooks',
			'description' => 'Sends `webhook.test` now, signed like every delivery, and says whether the receiver took it (any 2xx). Needs `account:manage`.'.$keyNote,
			'operationId' => 'testMyWebhook',
			'parameters' => array($idParam),
			'responses' => array('200' => self::jsonResponse('What happened.', self::envelope(array('type' => 'object', 'properties' => array(
				'delivered' => array('type' => 'boolean', 'description' => 'Whether the receiver answered 2xx.'),
				'delivery' => $delivery,
			))))) + self::failureResponses(),
		));

		return $paths;
	}

	protected static function buildCommercePaths() {

		$tag = 'Commerce';
		$paths = array();

		$paths['/v1/commerce'] = array('get' => array(
			'tags' => array($tag),
			'summary' => 'List the commerce resources',
			'description' => 'Every commerce resource the API key may read, with its collection URL, schema, filters, writes and actions.',
			'operationId' => 'getCommerceIndex',
			'responses' => array('200' => self::jsonResponse('The resources.', self::envelope(array(
				'type' => 'object',
				'required' => array('resources'),
				'properties' => array(
					'resources' => array('type' => 'array', 'description' => 'One entry per resource the key may read.',
						'items' => array('type' => 'object', 'required' => array('type', 'label', 'collectionUrl', 'schema', 'area'), 'properties' => array(
							'type' => array('type' => 'string', 'description' => 'The resource type, e.g. quote.'),
							'label' => array('type' => 'string', 'description' => 'Its name in words.'),
							'description' => array('type' => 'string', 'description' => 'What it is.'),
							'collectionUrl' => array('type' => 'string', 'format' => 'uri', 'description' => 'Its list URL.'),
							'schema' => array('type' => 'string', 'format' => 'uri', 'description' => 'The JSON Schema of one resource.'),
							'area' => array('type' => 'string', 'description' => 'The scope area guarding it: `<area>:view` to read, `<area>:manage` to change.'),
							'filters' => array('type' => 'array', 'items' => array('type' => 'string'), 'description' => 'The `filter[...]` names its list accepts.'),
							'writes' => array('type' => 'array', 'items' => array('type' => 'string'), 'description' => 'The writes it supports: create, update, delete.'),
							'actions' => array('type' => 'array', 'items' => array('type' => 'string'), 'description' => 'The actions under `/{id}/<action>`.'),
						))),
				),
			)))) + self::failureResponses(),
		));

		foreach (ConfigboxApiResources::getResources() as $type => $resource) {

			$ref = array('$ref' => '#/components/schemas/'.self::getResourceSchemaName($type));
			$name = str_replace(' ', '', ucwords(str_replace('-', ' ', $type)));
			$label = strtolower($resource['label']);
			$scopeRead = '`'.$resource['area'].':view`';
			$scopeWrite = '`'.$resource['area'].':manage`';
			$base = '/v1/commerce/'.$resource['path'];

			$parameters = array(
				array('$ref' => '#/components/parameters/limit'),
				array('$ref' => '#/components/parameters/offset'),
			);

			foreach ((isset($resource['filters']) ? $resource['filters'] : array()) as $filter => $declared) {
				$schema = array('type' => ($declared['type'] === 'int') ? 'integer' : (($declared['type'] === 'bool') ? 'boolean' : 'string'));
				if (isset($declared['enum'])) {
					$schema['enum'] = $declared['enum'];
				}
				$parameters[] = array('name' => 'filter['.$filter.']', 'in' => 'query', 'required' => false, 'schema' => $schema, 'description' => $declared['description']);
			}

			if (!empty($resource['updatedColumn'])) {
				$parameters[] = array('name' => 'filter[updatedSince]', 'in' => 'query', 'required' => false,
					'schema' => array('type' => 'string', 'format' => 'date-time'),
					'description' => 'Only what changed at or after this moment (ISO 8601) - for syncing.');
			}

			$collection = array('get' => array(
				'tags' => array($tag),
				'summary' => 'List '.$resource['label'].' resources',
				'description' => $resource['description'].' Unknown filters are refused. Needs '.$scopeRead.'.',
				'operationId' => 'listCommerce'.$name,
				'parameters' => $parameters,
				'responses' => array('200' => self::jsonResponse('A page.', self::envelope(array('type' => 'object', 'properties' => array(
					'type' => array('type' => 'string', 'description' => 'The resource type: '.$type.'.'),
					'items' => array('type' => 'array', 'items' => $ref, 'description' => 'The resources of this page, each in full.'),
				)), array('$ref' => '#/components/schemas/PagingMeta')))) + self::failureResponses(true),
			));

			$writes = ConfigboxApiResourceActions::getWriteOperations($resource);
			$bodyFor = function ($arguments) {
				$properties = array();
				$required = array();
				foreach ($arguments as $argument => $declared) {
					$properties[$argument] = array_intersect_key($declared, array_flip(array('type', 'enum', 'description')));
					if (!empty($declared['required'])) {
						$required[] = $argument;
					}
				}
				$schema = array('type' => 'object', 'additionalProperties' => false, 'properties' => $properties);
				if ($required) {
					$schema['required'] = $required;
				}
				return array('required' => true, 'content' => array('application/json' => array('schema' => $schema)));
			};
			$fieldsBody = function () use ($resource) {
				$properties = array();
				foreach ($resource['write']['fields'] as $key => $column) {
					$properties[$key] = array('description' => 'As in the resource.');
				}
				return array('required' => true, 'content' => array('application/json' => array('schema' => array('type' => 'object', 'additionalProperties' => false, 'properties' => $properties))));
			};

			if (in_array('create', $writes, true)) {
				$collection['post'] = array(
					'tags' => array($tag),
					'summary' => 'Create '.$label,
					'description' => !empty($resource['create']['description']) ? $resource['create']['description'].' Needs '.$scopeWrite.'.' : 'Creates one. Needs '.$scopeWrite.'.',
					'operationId' => 'createCommerce'.$name,
					'requestBody' => !empty($resource['create']) ? $bodyFor($resource['create']['arguments']) : $fieldsBody(),
					'responses' => array('201' => self::jsonResponse('The resource as created.', self::envelope($ref))) + self::failureResponses(true),
				);
			}

			$paths[$base] = $collection;

			$idParam = array('name' => 'id', 'in' => 'path', 'required' => true, 'schema' => array('type' => 'integer'), 'description' => 'The '.$label.'\'s id.');

			$record = array('get' => array(
				'tags' => array($tag),
				'summary' => 'Get '.$label,
				'description' => 'The '.$label.' in its canonical representation - exactly what a webhook about it carries as `resource`. Needs '.$scopeRead.'.',
				'operationId' => 'getCommerce'.$name,
				'parameters' => array($idParam),
				'responses' => array('200' => self::jsonResponse('The resource.', self::envelope($ref))) + self::failureResponses(),
			));

			if (in_array('update', $writes, true)) {
				$record['patch'] = array(
					'tags' => array($tag),
					'summary' => 'Change '.$label,
					'description' => 'Changes the fields sent: '.implode(', ', array_keys($resource['write']['fields'])).'. Any other field is refused. Needs '.$scopeWrite.'.',
					'operationId' => 'updateCommerce'.$name,
					'parameters' => array($idParam),
					'requestBody' => $fieldsBody(),
					'responses' => array('200' => self::jsonResponse('The resource after the change.', self::envelope($ref))) + self::failureResponses(true),
				);
			}

			if (in_array('delete', $writes, true)) {
				$record['delete'] = array(
					'tags' => array($tag),
					'summary' => 'Remove '.$label,
					'description' => 'Needs '.$scopeWrite.'. Answers with what was removed under `before`.',
					'operationId' => 'deleteCommerce'.$name,
					'parameters' => array($idParam),
					'responses' => array('200' => self::jsonResponse('Removed.', self::envelope(array('type' => 'object', 'properties' => array(
						'type' => array('type' => 'string', 'description' => 'The resource type.'),
						'id' => array('type' => 'integer', 'description' => 'Its id.'),
						'deleted' => array('type' => 'boolean', 'description' => 'Always true.'),
						'before' => $ref + array('description' => 'The resource as it was.'),
					))))) + self::failureResponses(true),
				);
			}

			$paths[$base.'/{id}'] = $record;

			foreach ((isset($resource['actions']) ? $resource['actions'] : array()) as $action => $declared) {
				$paths[$base.'/{id}/'.$action] = array('post' => array(
					'tags' => array($tag),
					'summary' => ucfirst($action).' ('.$label.')',
					'description' => $declared['description'].' Needs `'.implode('` and `', ConfigboxApiResources::getPermissionsFor($type, $action)).'`.',
					'operationId' => 'commerce'.$name.str_replace(' ', '', ucwords(str_replace('-', ' ', $action))),
					'parameters' => array($idParam),
					'requestBody' => $bodyFor($declared['arguments']),
					'responses' => array('200' => self::jsonResponse('The resource after the action.', self::envelope($ref))) + self::failureResponses(true),
				));
			}
		}

		return $paths;
	}

	/**
	 * The OpenAPI 3.1 `webhooks` section: one entry per event, its payload the envelope with
	 * `resource` pointing at the resource's schema - the same component its REST GET answers with.
	 *
	 * @return array
	 */
	protected static function buildWebhooks() {

		$webhooks = array();

		foreach (ConfigboxWebhookEvents::getEvents() as $key => $event) {

			$type = $event['resource'];

			if ($type === null) {
				$resource = array('type' => 'null', 'description' => 'The test event carries no resource.');
			}
			elseif (ConfigboxApiResources::getResource($type)) {
				$resource = array('oneOf' => array(
					array('$ref' => '#/components/schemas/'.self::getResourceSchemaName($type)),
					array('type' => 'null'),
				), 'description' => 'The '.$type.' exactly as GET /v1/commerce/'.ConfigboxApiResources::getResource($type)['path'].'/{id} returns it under `data`; null when it was removed (then `context.before` holds it).');
			}
			else {
				$resource = array('oneOf' => array(
					array('$ref' => '#/components/schemas/'.self::getSchemaName($type, 'Read')),
					array('type' => 'null'),
				), 'description' => 'The '.$type.' record exactly as GET /v1/'.$type.'/{id} returns it under `data.record`.');
			}

			$envelope = ConfigboxApiResourceSchemas::webhookEnvelope($resource);
			$envelope['properties']['event'] = array('type' => 'string', 'const' => $key, 'description' => 'Always '.$key.'.');

			$webhooks[$key] = array('post' => array(
				'tags' => array('Webhooks'),
				'summary' => $event['label'],
				'description' => $event['carries']."\n\nGroup: ".$event['group'].'. Sent as a POST with `X-CBX-Event`, `X-CBX-Delivery`, `X-CBX-Webhook`, `X-CBX-Attempt` and `X-CBX-Signature` (`t=<unix>,v1=<HMAC-SHA256 of "<t>.<raw body>" with the secret>`). Answer 2xx; anything else is retried.',
				'operationId' => 'webhook'.str_replace(' ', '', ucwords(str_replace(array('.', '_'), ' ', $key))),
				'requestBody' => array('required' => true, 'content' => array('application/json' => array('schema' => $envelope))),
				'responses' => array('2XX' => array('description' => 'Received. Anything else is retried on the backoff schedule.')),
			));
		}

		$webhooks['visualizationRequest'] = array('post' => array(
			'tags' => array('Visualizations'),
			'summary' => 'A picture of a configuration is needed',
			'description' => 'What CBX posts to the image endpoint named in Settings or on a product (visualization "Generated image"), '
				.'when a customer looks at a configuration that has no picture yet. This is a question, not a notice: the answer is the picture. '
				.'Answer within the timeout of the settings (10 seconds unless changed), with the bare file or with JSON.'
				."\n\nWith a secret in the settings the request carries `X-CBX-Signature` (`t=<unix>,v1=<HMAC-SHA256 of \"<t>.<raw body>\" with the secret>`), "
				.'as webhooks do; with an authorization in the settings it is sent as the `Authorization` header.'
				."\n\nCBX keeps the picture and asks again for the same selections only after about 30 days, or when the endpoint\'s settings change. "
				.'After a failure that is no fault of the selections (no answer, 5xx, 429, 401, 403, 404) it waits 30 seconds before it asks again.',
			'operationId' => 'webhookVisualizationRequest',
			'requestBody' => array('required' => true, 'content' => array('application/json' => array(
				'schema' => array('$ref' => '#/components/schemas/VisualizationRequest'),
				'example' => ConfigboxVisualizationSchemas::getExampleRequest(),
			))),
			'responses' => array(
				'200' => array('description' => 'The picture, the 3D model, or JSON with one or both.', 'content' => self::getVisualizationContent()),
				'204' => array('description' => 'There is no picture of this configuration. The shop shows the product image.'),
				'422' => array('description' => 'The selections cannot be drawn. The shop shows the product image and does not ask again for them at once.'),
			),
		));

		return $webhooks;
	}

	/**
	 * What an answer with a picture may be, by content type - of an image endpoint and of this store's own.
	 *
	 * @return array[]
	 */
	protected static function getVisualizationContent() {

		$content = array('application/json' => array('schema' => array('$ref' => '#/components/schemas/VisualizationResponse')));

		foreach (array('image/png', 'image/jpeg', 'image/webp', 'model/gltf-binary') as $type) {
			$content[$type] = array('schema' => array('type' => 'string', 'format' => 'binary', 'description' => 'The file itself.'));
		}

		return $content;
	}

	/**
	 * This store's own renderers, for other programs. Served by ConfigboxControllerApiv1::handleVisualizations()
	 * under `catalog:view`.
	 *
	 * @return array<string, array>
	 */
	protected static function buildVisualizationPaths() {
		return array(
			'/v1/visualizations' => array('get' => array(
				'tags' => array('Visualizations'),
				'summary' => 'List the renderers of this store',
				'description' => 'The renderers in the store\'s customization folder (`visualization_renderers/`) that take requests from outside. Needs `catalog:view`.',
				'operationId' => 'listVisualizationRenderers',
				'responses' => array(
					'200' => self::jsonResponse('The renderers.', self::envelope(array(
						'type' => 'object',
						'required' => array('renderers'),
						'properties' => array('renderers' => array('type' => 'array', 'items' => array(
							'type' => 'object',
							'required' => array('key', 'label', 'url'),
							'properties' => array(
								'key' => array('type' => 'string', 'description' => 'The renderer\'s key, for the path.'),
								'label' => array('type' => 'string', 'description' => 'Its name in the back office.'),
								'url' => array('type' => 'string', 'format' => 'uri', 'description' => 'Where to post a request.'),
							),
						), 'description' => 'Empty when the store has none.')),
					))),
				) + self::failureResponses(),
			)),
			'/v1/visualizations/{renderer}' => array('post' => array(
				'tags' => array('Visualizations'),
				'summary' => 'Make a picture or a 3D model',
				'description' => 'Runs one of the store\'s renderers on the selections in the body and answers with what it makes. Nothing is kept. '
					.'The request and the answer have the shapes CBX uses with an image endpoint, so another CBX store can name this address as its endpoint, with the API key as its authorization. '
					.'The renderer\'s settings are those of the product where it uses this renderer, else those in Settings.'
					."\n\nThe answer follows `Accept`: `image/*` gives the bare picture, `model/gltf-binary` the bare GLB file, everything else JSON with both in base64, without the `data` envelope. Needs `catalog:view`.",
				'operationId' => 'makeVisualization',
				'parameters' => array(array('name' => 'renderer', 'in' => 'path', 'required' => true,
					'description' => 'The renderer\'s key.', 'schema' => array('type' => 'string'))),
				'requestBody' => array('required' => true, 'content' => array('application/json' => array(
					'schema' => array('$ref' => '#/components/schemas/VisualizationRequest'),
					'example' => ConfigboxVisualizationSchemas::getExampleRequest(),
				))),
				'responses' => array(
					'200' => array('description' => 'What the renderer made.', 'content' => self::getVisualizationContent()),
					'204' => array('description' => 'The renderer has no picture of these selections.'),
					'503' => self::problemResponse('The renderer cannot work at the moment, for instance because a program it needs does not answer. Try again later.'),
				) + self::failureResponses(true),
			)),
		);
	}

	/**
	 * Wraps a payload schema in the success envelope.
	 *
	 * @param array $dataSchema
	 * @param array|null $metaRef
	 * @return array
	 */
	protected static function envelope(array $dataSchema, $metaRef = null) {
		return array(
			'type' => 'object',
			'required' => array('data'),
			'properties' => array(
				'data' => $dataSchema + array('description' => 'The answer itself.'),
				'meta' => ($metaRef !== null) ? $metaRef : array('$ref' => '#/components/schemas/ResponseMeta'),
			),
		);
	}

	/**
	 * @param string $description
	 * @param array  $schema
	 * @param array|null $example
	 * @param string $mediaType The document endpoints serve their own registered type
	 * @return array
	 */
	protected static function jsonResponse($description, array $schema, $example = null, $mediaType = 'application/json') {

		$media = array('schema' => $schema);

		if ($example !== null) {
			$media['examples'] = array('default' => array('value' => $example));
		}

		return array('description' => $description, 'content' => array($mediaType => $media));
	}

	/**
	 * The failure responses a path can produce.
	 *
	 * @param bool $withValidation
	 * @return array
	 */
	protected static function failureResponses($withValidation = false) {

		$responses = array(
			'401' => array('$ref' => '#/components/responses/Unauthorized'),
			'403' => array('$ref' => '#/components/responses/Forbidden'),
			'404' => array('$ref' => '#/components/responses/NotFound'),
			'405' => array('$ref' => '#/components/responses/MethodNotAllowed'),
			'500' => array('$ref' => '#/components/responses/ServerError'),
		);

		if ($withValidation) {
			$responses['422'] = array('$ref' => '#/components/responses/ValidationFailed');
		}

		ksort($responses);

		return $responses;
	}

	/**
	 * GET /v1/ - discovery.
	 *
	 * @return array
	 */
	protected static function buildIndexPath() {
		return array('get' => array(
			'tags' => array('Discovery'),
			'summary' => 'Get the API index',
			'description' => 'The entity list, the active languages and the schema URLs. Generated from the live '
				.'registry, so it cannot name an entity the API does not serve.',
			'operationId' => 'getIndex',
			'responses' => array(
				'200' => self::jsonResponse('The API index.', self::envelope(array(
					'type' => 'object',
					'properties' => array(
						'api' => array('type' => 'string', 'description' => 'The API\'s name: "ConfigBox REST API".'),
						'version' => array('type' => 'string', 'description' => 'The API version in the path: "v1".'),
						'openapi' => array('type' => 'string', 'format' => 'uri', 'description' => 'Where this OpenAPI document is served.'),
						'docs' => array('type' => 'string', 'format' => 'uri', 'description' => 'The interactive reference (Swagger UI) over this document.'),
						'postman' => array('type' => 'string', 'format' => 'uri', 'description' => 'A Postman collection of this store, as a download. Add `?for=account` for only what a key made in a customer account can reach.'),
						'languages' => array('type' => 'array', 'items' => array('type' => 'string'),
							'description' => 'The store\'s active language tags, e.g. ["en-GB", "de-DE"] - the keys a translatable field carries.'),
						'entities' => array('type' => 'array',
							'description' => 'Every entity the API key may read, with its URLs. An entity outside the key\'s scopes is left out.',
							'items' => array('type' => 'object', 'properties' => array(
								'entity' => array('type' => 'string', 'description' => 'The entity name, as in the URL.'),
								'collectionUrl' => array('type' => 'string', 'format' => 'uri', 'description' => 'The list and create URL.'),
								'readSchema' => array('type' => 'string', 'format' => 'uri', 'description' => 'The JSON Schema of a record as read.'),
								'listSchema' => array('type' => 'string', 'format' => 'uri', 'description' => 'The JSON Schema of one row of the list - the key and the listing columns.'),
								'writeSchema' => array('type' => 'string', 'format' => 'uri', 'description' => 'The JSON Schema of what a create or change accepts.'),
							))),
						'commerce' => array('type' => 'string', 'format' => 'uri', 'description' => 'The commerce resource index (GET /v1/commerce).'),
						'mcp' => array('type' => 'object',
							'description' => 'Where the MCP server of this store answers: the Model Context Protocol over the same API keys.',
							'properties' => array(
								'url' => array('type' => 'string', 'format' => 'uri', 'description' => 'The MCP endpoint.'),
								'transport' => array('type' => 'string', 'description' => 'Always "streamable-http".'),
								'protocol' => array('type' => 'string', 'description' => 'JSON-RPC 2.0 (Model Context Protocol).'),
								'method' => array('type' => 'string', 'description' => 'Always "POST".'),
								'auth' => array('type' => 'string', 'description' => 'How to authenticate, in words.'),
								'note' => array('type' => 'string', 'description' => 'How to start a session, in words.'),
							)),
					),
				))),
			) + self::failureResponses(),
		));
	}

	/**
	 * @return array
	 */
	protected static function buildOpenApiPath() {
		return array('get' => array(
			'tags' => array('Discovery'),
			'summary' => 'This document',
			'description' => 'The OpenAPI 3.1 description of this store, with every schema inlined so it can be '
				.'imported anywhere without further fetches. Public: no API key needed.',
			'operationId' => 'getOpenApiDocument',
			'security' => array(),
			'responses' => array(
				// BARE, deliberately - the one shape every importer and validator on earth already
				// knows. Wrapping a standard document in our envelope made this URL unreadable to
				// exactly the tools it exists for. Failures still answer problem+json.
				'200' => self::jsonResponse('The OpenAPI document itself - served bare, NOT in the envelope, '
					.'so an importer can be pointed straight at this URL.',
					array('type' => 'object', 'required' => array('openapi', 'info', 'paths'),
						'description' => 'An OpenAPI 3.1 document - see https://spec.openapis.org/oas/v3.1.0. Only its top level is spelled out here.',
						'properties' => array(
							'openapi' => array('type' => 'string', 'description' => 'The OpenAPI version, 3.1.x.'),
							'jsonSchemaDialect' => array('type' => 'string', 'format' => 'uri', 'description' => 'The JSON Schema dialect of the schemas.'),
							'info' => array('type' => 'object', 'additionalProperties' => true, 'description' => 'Title, version and overview.',
								'properties' => array(
									'title' => array('type' => 'string', 'description' => 'The API\'s name.'),
									'version' => array('type' => 'string', 'description' => 'The document\'s version.'),
								)),
							'servers' => array('type' => 'array', 'items' => array('type' => 'object', 'additionalProperties' => true), 'description' => 'This store\'s API base URL.'),
							'tags' => array('type' => 'array', 'items' => array('type' => 'object', 'additionalProperties' => true), 'description' => 'The groups the operations are filed under.'),
							'paths' => array('type' => 'object', 'additionalProperties' => array('type' => 'object', 'additionalProperties' => true), 'description' => 'Every endpoint, by path.'),
							'webhooks' => array('type' => 'object', 'additionalProperties' => array('type' => 'object', 'additionalProperties' => true), 'description' => 'Every event a webhook can deliver, by name.'),
							'components' => array('type' => 'object', 'additionalProperties' => true, 'description' => 'The shared schemas, parameters, responses and security schemes.'),
						))),
			) + self::failureResponses(),
		));
	}

	/**
	 * /v1/postman.json - the collection ConfigboxPostmanHelper builds from this document, as a download.
	 *
	 * @return array
	 */
	protected static function buildPostmanPath() {
		return array('get' => array(
			'tags' => array('Discovery'),
			'summary' => 'A Postman collection of this store',
			'description' => 'This document as a Postman collection (v2.1), sent as a file download: `baseUrl` is set to '
				.'this store and bearer auth reads the collection variable `cbxToken`, left empty for you to paste a key '
				.'into. Built per request, so it is always current. Public: no API key needed.',
			'operationId' => 'getPostmanCollection',
			'security' => array(),
			// Not a request worth running from inside the collection it downloads.
			'x-configbox-browser-page' => true,
			'parameters' => array(
				array('name' => 'for', 'in' => 'query', 'required' => false,
					'description' => '`account` keeps only what a key made in a customer or sales-partner account can '
						.'reach: the index and `/v1/my`. Leave it out for every endpoint.',
					'schema' => array('type' => 'string', 'enum' => array('account'))),
			),
			'responses' => array(
				'200' => self::jsonResponse('The collection, as an attachment (`Content-Disposition`).',
					array('type' => 'object', 'required' => array('info', 'item'),
						'description' => 'A Postman Collection v2.1 - see https://schema.getpostman.com/json/collection/v2.1.0/collection.json. Only its top level is spelled out here.',
						'properties' => array(
							'info' => array('type' => 'object', 'additionalProperties' => true, 'description' => 'Name, description and the schema URL.'),
							'auth' => array('type' => 'object', 'additionalProperties' => true, 'description' => 'Bearer auth with the token `{{cbxToken}}`.'),
							'variable' => array('type' => 'array', 'items' => array('type' => 'object', 'additionalProperties' => true), 'description' => 'The collection variables `baseUrl` and `cbxToken`.'),
							'item' => array('type' => 'array', 'items' => array('type' => 'object', 'additionalProperties' => true), 'description' => 'One folder per group, with its requests.'),
						))),
			) + self::failureResponses(),
		));
	}

	/**
	 * @return array
	 */
	protected static function buildDocsPath() {
		return array('get' => array(
			'tags' => array('Discovery'),
			'summary' => 'The interactive reference (Swagger UI)',
			'description' => 'An HTML page that renders this document with Swagger UI. "Authorize" takes an API key, '
				.'so "Try it out" sends real requests to this store. Public: no API key needed to open it.',
			'operationId' => 'getApiDocsPage',
			'security' => array(),
			'x-configbox-browser-page' => true,
			'responses' => array(
				'200' => array('description' => 'The page.', 'content' => array('text/html' => array('schema' => array('type' => 'string')))),
			),
		));
	}

	/**
	 * The Swagger UI page over the OpenAPI document. Swagger UI ships with the component
	 * (assets/kenedo/external/swagger-ui-dist-<version>/), so the page makes no third-party request
	 * and works on an install without internet access. It used to come from jsDelivr with SRI hashes.
	 *
	 * THE HEADER IS OURS, NOT SWAGGER'S. Swagger UI's own info block put the whole overview - every
	 * convention, two headings, the licence links - as one wall of text above the first endpoint,
	 * with the title as the only thing that looked like a page. What a developer needs first is
	 * short: whose API this is, the base URL to copy, how to send the key, and the files to import.
	 * That is the header (assets/css/api-docs.css); the overview moves into a fold below it, and
	 * Swagger's info block is hidden. The reference itself is untouched.
	 *
	 * English, like the OpenAPI document and the reference under it: a German header over an English
	 * reference would be one page in two languages.
	 *
	 * @param string $documentUrl Where the OpenAPI document is served
	 * @return string
	 */
	public static function renderSwaggerPage($documentUrl) {

		$base = KenedoPlatform::p()->getUrlAssets().'/kenedo/external/swagger-ui-dist-'.self::SWAGGER_UI_VERSION;
		$e = function ($value) {
			return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
		};

		$documentUrl = (string) $documentUrl;
		$apiBaseUrl = preg_replace('#/openapi\.json$#', '', $documentUrl);
		$postmanUrl = $apiBaseUrl.'/postman.json';
		$cssUrl = KenedoPlatform::p()->getUrlAssets().'/css/api-docs.css?version='.rawurlencode(ConfigboxViewHelper::getCacheBusterValue());

		$store = ConfigboxStoreHelper::getStoreRecord();
		$storeName = ($store && !empty($store->shopname)) ? trim((string) $store->shopname) : '';
		$logoUrl = ($store && !empty($store->shoplogo_href)) ? (string) $store->shoplogo_href : '';

		$info = self::buildInfo();
		$pageTitle = ($storeName !== '' ? $storeName.' - ' : '').$info['title'].' reference';

		$brand = '';
		if ($logoUrl !== '' || $storeName !== '') {
			$brand = '<div class="cbx-api-docs-brand">'
				.($logoUrl !== '' ? '<img class="cbx-api-docs-logo" src="'.$e($logoUrl).'" alt="'.$e($storeName).'">' : '')
				// The name only without a logo: a logo nearly always spells it already.
				.(($storeName !== '' && $logoUrl === '') ? '<span class="cbx-api-docs-store">'.$e($storeName).'</span>' : '')
				.'<span class="cbx-api-docs-kicker">Developer documentation</span>'
				.'</div>';
		}

		$header = '<header class="cbx-api-docs-head">'
			.'<div class="cbx-api-docs-inner">'
			.$brand
			.'<div class="cbx-api-docs-titlerow">'
			.'<h1 class="cbx-api-docs-title">'.$e($info['title']).'</h1>'
			.'<span class="cbx-api-docs-badge">Version '.$e($info['version']).'</span>'
			.'<span class="cbx-api-docs-badge cbx-api-docs-badge-soft">OpenAPI 3.1</span>'
			.'</div>'
			.'<p class="cbx-api-docs-lead">'
			.'Connect your own software to '.($storeName !== '' ? $e($storeName) : 'this store').': read the catalog, '
			.'configure products, read quotes and orders, and keep customer data in step. Every endpoint is listed '
			.'below and can be tried from this page.'
			.'</p>'
			.'<div class="cbx-api-docs-cards">'

			.'<section class="cbx-api-docs-card cbx-api-docs-card-url">'
			.'<h2>Base URL</h2>'
			.'<div class="cbx-api-docs-copyrow">'
			.'<code class="cbx-api-docs-base-url" id="cbx-api-docs-base-url">'.$e($apiBaseUrl).'</code>'
			.'<button type="button" class="cbx-api-docs-copy" data-copy-target="cbx-api-docs-base-url" data-label="Copy" data-copied="Copied">Copy</button>'
			.'</div>'
			.'<p>Every path below starts here. No language segment is needed, on a multilingual store too.</p>'
			.'</section>'

			.'<section class="cbx-api-docs-card cbx-api-docs-card-auth">'
			.'<h2>Authentication</h2>'
			.'<p>Send an API key with every call:</p>'
			.'<code class="cbx-api-docs-snippet">Authorization: Bearer &lt;key&gt;</code>'
			.'<p>The store makes keys in its admin; customers and sales partners make their own in their account, '
			.'under AI agents. To try a call here, choose <strong>Authorize</strong> below and paste a key.</p>'
			.'</section>'

			.'<section class="cbx-api-docs-card cbx-api-docs-card-files">'
			.'<h2>Import into your tools</h2>'
			.'<ul class="cbx-api-docs-files">'
			.'<li><a class="cbx-api-docs-file cbx-api-docs-postman" href="'.$e($postmanUrl).'" download>'
			.'<span class="cbx-api-docs-file-name">Postman collection</span>'
			.'<span class="cbx-api-docs-file-note">Every endpoint, base URL and key variable filled in</span></a></li>'
			.'<li><a class="cbx-api-docs-file cbx-api-docs-postman-account" href="'.$e($postmanUrl.'?for=account').'" download>'
			.'<span class="cbx-api-docs-file-name">Postman collection for account keys</span>'
			.'<span class="cbx-api-docs-file-note">Only what a key made in a customer account can reach</span></a></li>'
			.'<li><a class="cbx-api-docs-file cbx-api-docs-openapi" href="'.$e($documentUrl).'" target="_blank" rel="noopener">'
			.'<span class="cbx-api-docs-file-name">OpenAPI description</span>'
			.'<span class="cbx-api-docs-file-note">openapi.json, for Insomnia, Bruno or a client generator</span></a></li>'
			.(ConfigboxCustomerWebhooks::isEnabled()
				? '<li><a class="cbx-api-docs-file cbx-api-docs-webhooks" href="'.$e(ConfigboxCustomerWebhookDocs::getPageUrl()).'" target="_blank" rel="noopener">'
				.'<span class="cbx-api-docs-file-name">Webhooks for customers and sales partners</span>'
				.'<span class="cbx-api-docs-file-note">What each delivery holds and what the receiver answers</span></a></li>'
				: '')
			.'</ul>'
			.'</section>'

			.'</div>'
			.'<details class="cbx-api-docs-more">'
			.'<summary>About this API - its two parts and the conventions worth knowing</summary>'
			.'<div class="cbx-api-docs-prose">'.ConfigboxApiHtmlHelper::renderMarkdown(self::getOverview()).'</div>'
			.'</details>'
			.'</div>'
			.'</header>';

		// Copy: the clipboard API where the page is secure, selecting the text otherwise - an
		// install on plain http has no navigator.clipboard, and a button that does nothing is worse
		// than one that leaves the text selected for Ctrl+C.
		$script = '(() => {'
			.'document.querySelectorAll(".cbx-api-docs-copy").forEach((button) => {'
			.'button.addEventListener("click", async () => {'
			.'const target = document.getElementById(button.dataset.copyTarget);'
			.'const text = target?.textContent ?? "";'
			.'let copied = false;'
			.'try { if (navigator.clipboard) { await navigator.clipboard.writeText(text); copied = true; } } catch (error) { copied = false; }'
			.'if (!copied) { const range = document.createRange(); range.selectNodeContents(target); const selection = window.getSelection(); selection.removeAllRanges(); selection.addRange(range); copied = document.execCommand("copy"); }'
			.'if (copied) { button.textContent = button.dataset.copied; button.classList.add("is-copied"); setTimeout(() => { button.textContent = button.dataset.label; button.classList.remove("is-copied"); }, 2000); }'
			.'});'
			.'});'
			.'})();';

		return '<!DOCTYPE html>'."\n"
			.'<html lang="en"><head><meta charset="utf-8">'
			.'<meta name="viewport" content="width=device-width, initial-scale=1">'
			.'<meta name="robots" content="noindex">'
			.'<title>'.$e($pageTitle).'</title>'
			.'<link rel="stylesheet" href="'.$e($base.'/swagger-ui.css').'">'
			.'<link rel="stylesheet" href="'.$e($cssUrl).'">'
			.'</head><body class="cbx-api-docs">'
			.$header
			.'<main class="cbx-api-docs-reference"><div id="swagger-ui"></div></main>'
			.'<script>'.$script.'</script>'
			.'<script src="'.$e($base.'/swagger-ui-bundle.js').'"></script>'
			.'<script>'
			.'window.addEventListener("load", function () {'
			.'window.ui = SwaggerUIBundle({url: '.json_encode($documentUrl, JSON_UNESCAPED_SLASHES).', dom_id: "#swagger-ui", deepLinking: true, persistAuthorization: false, tryItOutEnabled: false});'
			.'});'
			.'</script>'
			.'</body></html>';
	}

	/**
	 * @return array
	 */
	protected static function buildSchemaPath() {
		return array('get' => array(
			'tags' => array('Discovery'),
			'summary' => 'One entity JSON Schema',
			'description' => 'The committed schema, served from disk at the path its own `$id` implies. `read` '
				.'describes what a GET of one record returns, `list` one row of a list GET; `write` describes what a POST or PATCH may send. Every one of these '
				.'is also inlined into this document under `components/schemas`. Public: no API key needed.',
			'operationId' => 'getEntitySchema',
			'security' => array(),
			'parameters' => array(
				array('name' => 'kind', 'in' => 'path', 'required' => true,
					'description' => 'Which direction the schema describes.',
					'schema' => array('type' => 'string', 'enum' => array('read', 'list', 'write'))),
				array('name' => 'entity', 'in' => 'path', 'required' => true,
					'description' => 'The entity name.',
					'schema' => array('type' => 'string', 'enum' => ConfigboxEntityApiHelper::getEntityNames())),
			),
			'responses' => array(
				// Bare for the same reason as the OpenAPI document: a validator dereferencing this
				// URL as a `$ref` expects the schema at the ROOT, not under `data`.
				'200' => self::jsonResponse('The JSON Schema itself - served bare, NOT in the envelope, '
					.'under its own media type.',
					array('type' => 'object', 'required' => array('$id'), 'additionalProperties' => true,
						'description' => 'A JSON Schema (2020-12) document. Only the members every entity schema has are spelled out.',
						'properties' => array(
							'$schema' => array('type' => 'string', 'format' => 'uri', 'description' => 'The dialect.'),
							'$id' => array('type' => 'string', 'format' => 'uri', 'description' => 'The schema\'s own address - this URL.'),
							'title' => array('type' => 'string', 'description' => 'The schema\'s name.'),
							'type' => array('type' => 'string', 'description' => 'Always object.'),
							'properties' => array('type' => 'object', 'additionalProperties' => array('type' => 'object', 'additionalProperties' => true), 'description' => 'The fields, by name.'),
							'required' => array('type' => 'array', 'items' => array('type' => 'string'), 'description' => 'The fields that must be present.'),
						)),
					null, 'application/schema+json'),
			) + self::failureResponses(),
		));
	}

	/**
	 * /v1/{entity} - list and create.
	 *
	 * @param string $entity
	 * @return array
	 */
	protected static function buildCollectionPath($entity) {

		$tag = self::getGroupTitleForEntity($entity);
		$label = self::getEntityLabel($entity);
		$readRef = array('$ref' => '#/components/schemas/'.self::getSchemaName($entity, 'Read'));
		$writeRef = array('$ref' => '#/components/schemas/'.self::getSchemaName($entity, 'Write'));

		return array(
			'get' => array(
				'tags' => array($tag),
				'summary' => 'List '.$label.' records',
				'description' => 'A page of records, projected down to the LISTING columns rather than the full '
					.'record - a full record carries every joined and derived column, which is a lot of bytes for a '
					.'caller deciding what to read next. Read one record for every field.',
				'operationId' => 'list'.self::getSchemaName($entity, ''),
				'parameters' => array(
					array('$ref' => '#/components/parameters/limit'),
					array('$ref' => '#/components/parameters/offset'),
					array('$ref' => '#/components/parameters/languageTag'),
					array('$ref' => '#/components/parameters/filter'),
				),
				'responses' => array(
					'200' => self::jsonResponse('A page of records.', self::envelope(
						array('type' => 'object', 'properties' => array(
							'entity' => array('type' => 'string', 'examples' => array($entity), 'description' => 'The entity name, as in the URL.'),
							'fields' => array('type' => 'array', 'items' => array('type' => 'string'),
								'description' => 'The listing columns present on each record.'),
							'records' => array(
								'type' => 'array',
								'description' => 'The records of this page, each with the listing columns named in `fields`. Empty when nothing matches.',
								'items' => array('$ref' => '#/components/schemas/'.self::getSchemaName($entity, 'ListRow')),
							),
						)),
						array('$ref' => '#/components/schemas/PagingMeta')
					)),
				) + self::failureResponses(true),
			),
			'post' => array(
				'tags' => array($tag),
				'summary' => 'Create '.self::getEntityPhrase($entity),
				'description' => 'Creates one record. A required translatable field must carry the store\'s DEFAULT '
					.'language; the others are optional. Unknown field names are refused rather than ignored.',
				'operationId' => 'create'.self::getSchemaName($entity, ''),
				'requestBody' => array(
					'required' => true,
					'description' => 'The fields to set. See the `'.self::getSchemaName($entity, 'Write').'` schema.',
					'content' => array(
						'application/json' => array('schema' => $writeRef),
						'application/x-www-form-urlencoded' => array('schema' => $writeRef),
					),
				),
				'responses' => array(
					'201' => self::jsonResponse('The record, as stored.', self::envelope(array(
						'type' => 'object',
						'properties' => array(
							'entity' => array('type' => 'string', 'examples' => array($entity), 'description' => 'The entity name, as in the URL.'),
							'id' => array('type' => 'integer', 'examples' => array(1), 'description' => 'The record\'s id.'),
							'record' => $readRef,
						),
					))),
				) + self::failureResponses(true),
			),
		);
	}

	/**
	 * /v1/{entity}/{id} - read, change, delete.
	 *
	 * @param string $entity
	 * @return array
	 */
	protected static function buildRecordPath($entity) {

		$tag = self::getGroupTitleForEntity($entity);
		$label = self::getEntityLabel($entity);
		$readRef = array('$ref' => '#/components/schemas/'.self::getSchemaName($entity, 'Read'));
		$writeRef = array('$ref' => '#/components/schemas/'.self::getSchemaName($entity, 'Write'));
		$idParam = array('$ref' => '#/components/parameters/entityId');

		$recordEnvelope = self::envelope(array(
			'type' => 'object',
			'properties' => array(
				'entity' => array('type' => 'string', 'examples' => array($entity), 'description' => 'The entity name, as in the URL.'),
				'id' => array('type' => 'integer', 'examples' => array(1), 'description' => 'The record\'s id.'),
				'record' => $readRef,
			),
		));

		return array(
			'get' => array(
				'tags' => array($tag),
				'summary' => 'Read one '.$label,
				'description' => 'The full record, with translations nested under their field.',
				'operationId' => 'get'.self::getSchemaName($entity, ''),
				'parameters' => array($idParam, array('$ref' => '#/components/parameters/languageTag')),
				'responses' => array('200' => self::jsonResponse('The record.', $recordEnvelope))
					+ self::failureResponses(true),
			),
			'patch' => array(
				'tags' => array($tag),
				'summary' => 'Change some fields of '.self::getEntityPhrase($entity),
				'description' => '**Partial.** Fields you do not send keep their stored value; a field sent empty IS '
					.'cleared. Unlike a create, a translatable need not carry every language - the ones you omit '
					.'keep their text.',
				'operationId' => 'update'.self::getSchemaName($entity, ''),
				'parameters' => array($idParam),
				'requestBody' => array(
					'required' => true,
					'description' => 'Only the fields to change.',
					'content' => array(
						'application/json' => array('schema' => $writeRef),
						'application/x-www-form-urlencoded' => array('schema' => $writeRef),
					),
				),
				'responses' => array('200' => self::jsonResponse('The record, as stored.', $recordEnvelope))
					+ self::failureResponses(true),
			),
			'delete' => array(
				'tags' => array($tag),
				'summary' => 'Delete '.self::getEntityPhrase($entity),
				'description' => 'Refused with `422` when something still references the record; the message names '
					.'what. One id per call - there is no bulk form.',
				'operationId' => 'delete'.self::getSchemaName($entity, ''),
				'parameters' => array($idParam),
				'responses' => array(
					'200' => self::jsonResponse('Deleted.', self::envelope(array(
						'type' => 'object',
						'properties' => array(
							'entity' => array('type' => 'string', 'examples' => array($entity), 'description' => 'The entity name, as in the URL.'),
							'id' => array('type' => 'integer', 'examples' => array(1), 'description' => 'The record\'s id.'),
							'deleted' => array('type' => 'boolean', 'description' => 'Always true - a delete that did not happen answers with an error instead.'),
						),
					))),
				) + self::failureResponses(true),
			),
		);
	}

	/**
	 * A human label for an entity: 'product-list' => 'product list'.
	 *
	 * @param string $entity
	 * @return string
	 */
	protected static function getEntityLabel($entity) {
		return str_replace('-', ' ', $entity);
	}

	/**
	 * "a product" / "an answer". Trivial, and worth it: a reference that reads like a machine wrote
	 * it is one a reader trusts a little less, and there are 42 of these on every page.
	 *
	 * @param string $entity
	 * @return string
	 */
	protected static function getEntityPhrase($entity) {

		$label = self::getEntityLabel($entity);
		$article = in_array(substr($label, 0, 1), array('a', 'e', 'i', 'o', 'u'), true) ? 'an' : 'a';

		return $article.' '.$label;
	}

}
