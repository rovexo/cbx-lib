<?php
defined('CB_VALID_ENTRY') or die();

/**
 * Platform-agnostic core of the ConfigBox MCP (Model Context Protocol) server.
 *
 * Lets an AI assistant read the ConfigBox catalog through the standard MCP tool interface. This class
 * is the REUSABLE CORE, exactly like ConfigboxCliHelper: it contains no Joomla (or WordPress, or
 * Magento) code. Each host ships a thin console wrapper (`configbox:mcp`, `wp configbox mcp`,
 * `bin/magento configbox:mcp`) that bootstraps its host and then calls in here.
 *
 * Full design and rationale: docs/internal/specs/com_configbox_mcp_server_spec.md.
 *
 * WHAT THIS EXPOSES
 * -----------------
 * describe / list / get over EVERY entity the type system knows (each model that opted in through
 * getEntityName(), under the same entity names the generated schemas use); create / update / delete
 * over a curated WRITABLE subset, split into catalog authoring (`write`) and running the store
 * (`admin`); rules, calculations and product transfer; admin OPERATIONS that have no record to write
 * (ConfigboxMcpAdminHelper); and introspection of the install and its customization layer.
 *
 * The split between write and admin is the point: most non-catalog entities are store configuration
 * (tax, shipping, payment) where a misunderstood instruction does a different KIND of damage. Some
 * entities are readable and never writable at all - frozen checkout rows, payment records,
 * calculation bodies that have a whole-object tool of their own, advisor telemetry - and the reasons
 * are recorded next to the list in getEntities(). An entity not known to the type system is refused
 * by name.
 *
 * Writes go straight to the live store; there is no staging area and no undo.
 *
 * TRANSPORT
 * ---------
 * MCP stdio: newline-delimited JSON-RPC 2.0 on stdin/stdout. Hand-rolled, because the component has
 * no composer/PSR-4 autoloading and pulling in an SDK would break its packaging. The surface needed
 * is small: initialize, notifications/*, tools/list, tools/call, ping.
 *
 * IMPORTANT — stdout is the protocol channel. Nothing else may write to it while the loop runs, or
 * the client's JSON parser desynchronises. Diagnostics go to stderr via self::logStderr().
 *
 * PROCESS-PER-CALL
 * ----------------
 * runStdioLoop() takes a $toolDispatcher callable. A host wrapper is expected to pass one that spawns
 * a FRESH child process per tools/call (the wrapper knows its own argv; the core cannot). That is not
 * a performance choice but a correctness one:
 *
 *   - (GONE) Models used to memoise their reads per call signature, so a second identical read in a
 *     long-running server returned the first one's rows and a record changed in between, by anyone,
 *     was invisible. That was the strongest reason of the three and the only one that produced
 *     quietly WRONG answers rather than a visible failure. KenedoModel no longer memoises records at
 *     all — measured at a 0% hit rate for ~25 extra queries across a whole test workload — so this
 *     hazard is retired rather than worked around.
 *   - Four controllers end the request outright by design (adminorderslip, invoice, quotation, ipn —
 *     a file download or a PSP webhook body IS the whole response). Any future tool reaching one of
 *     those would take a long-running dispatcher down with it.
 *   - A fatal error inside one tool call kills the whole server; a child process contains it.
 *
 * Two things are NOT among the reasons: the JSON tasks echo and return instead of ending the process
 * (see KenedoController::sendJsonResponse()), and runTask() snapshots and restores the request
 * parameters and the impersonated user (see ConfigboxCliHelper::runTask()).
 *
 * A fresh process is the cheapest reliable isolation this framework offers. dispatchInProcess() is the
 * degenerate dispatcher for tests and for hosts that have not wired spawning yet. The stale-read
 * problem that made it unusable with write tools is gone at the source — records are no longer
 * memoised — and it drops the per-request assignments memo between calls.
 *
 * It is still not equivalent to a fresh process. A fatal inside one tool call takes the whole server
 * down, and the four request-ending controllers still would too. Those fail loudly, which is why the
 * test suite can live with them and production should not.
 *
 * AUTHORIZATION
 * -------------
 * Every tool talks to KenedoModel directly. No Kenedo controller is involved, so
 * KenedoController::isAuthorized() never runs - which means the host's ACL is NOT what guards this
 * surface. The guard is a scope grant, and it is the same one whatever the transport.
 *
 * ONE TABLE IS THE MODEL: getToolScopes() names the scope every tool needs, getToolDefinitions()
 * filters by it and executeTool() enforces it. Both read the same table, so a tool withheld from
 * tools/list is also refused when a client calls it by name - and listing is only a hint. A tool
 * missing from the table fails closed.
 *
 * The vocabulary is ConfigboxApiTokenHelper's `<area>:<level>` - catalog:manage, orders:view - so one
 * bearer token means the same thing here as at /cbx-api/v1/products, and the implication rules (write
 * covers read within an area; settings:view is every token's floor) live in ONE function there,
 * ConfigboxApiTokenHelper::grantIncludes(). Two levels apply where both are meaningful: the TOOL's
 * scope, then the ENTITY's area (getScopeForEntity()), because the generic entity tools span every
 * area and a token holds some of them.
 *
 * WHERE THE CREDENTIAL COMES FROM IS THE ONLY TRANSPORT-DEPENDENT PART:
 *
 *   - stdio grants everything by default. Its trust boundary is SHELL ACCESS TO THE SITE: whoever can
 *     start this server can already run configbox:run-task, read the database or edit the files, so a
 *     credential prompt would be theatre. --read-only narrows the grant to `read`.
 *   - controllers/apiv1.php's POST /cbx-api/mcp authenticates a bearer token and hands THAT token's
 *     scopes to setGrantedScopes(). An HTTP caller holds only what its token was minted with.
 *
 * That controller is a thin adapter over handleMessage() - the same call the stdio loop makes - so
 * the two transports cannot drift apart. If you add a third, do the same thing: establish who is
 * calling, set the grant, and let this class decide the rest.
 *
 * ONE THING SCOPES DO NOT COVER: a filesystem path. The product-transfer tools take one, and a path
 * never reaches a model, so no entity whitelist constrains it. See setLocalFilesystemTrust() - HTTP
 * callers are confined to the transfer directory, shell callers are not.
 *
 * The safety rails that are not permissions: the entity whitelist, one id per delete (no bulk), the
 * model's own validation and its canDelete() checks.
 *
 * @see ConfigboxCliHelper                     the same core/wrapper split, for the CLI suite
 * @see KenedoModel::getPropertyDefinitions()  the metadata every tool schema is generated from
 */
class ConfigboxMcpHelper {

	/** Protocol revisions we can speak, newest first. We echo the client's back when we know it. */
	const PROTOCOL_VERSIONS = array('2025-06-18', '2025-03-26', '2024-11-05');

	/**
	 * The revisions WITHOUT a handshake (2026-07-28 on): no initialize, no session, no ping. Every
	 * request names its revision in `_meta`, and server/discover says what the server speaks. Kept
	 * apart from PROTOCOL_VERSIONS because `initialize` must never answer with one of these - that
	 * method does not exist in them.
	 */
	const STATELESS_VERSIONS = array('2026-07-28');

	/** The `_meta` key a stateless-era request names its revision under. */
	const META_PROTOCOL_VERSION = 'io.modelcontextprotocol/protocolVersion';

	/**
	 * The HTTP status the answer to the last handleMessage() call belongs with. 200 unless the
	 * stateless revisions say otherwise (400 for a revision we do not speak, 404 for an unknown
	 * method). The stdio transport has no use for it.
	 *
	 * @var int
	 */
	public static $httpStatus = 200;

	/**
	 * When the last handleMessage() call was refused because the caller's grant does not cover the
	 * tool: the scope that would have. The HTTP transport answers such a call with 403 and names this
	 * scope in its `WWW-Authenticate: Bearer error="insufficient_scope"` challenge, which is what
	 * lets an OAuth client ask its person for more instead of giving up. NULL otherwise, and '' when
	 * the tool takes any of several scopes (nothing single to name).
	 *
	 * @var string|null
	 */
	public static $insufficientScope = null;

	/**
	 * @return string[] Every revision this server speaks, newest first.
	 */
	public static function getSupportedVersions() {
		return array_merge(self::STATELESS_VERSIONS, self::PROTOCOL_VERSIONS);
	}

	/** Advertised server identity. */
	const SERVER_NAME = 'configbox';

	/** Hard ceiling on rows a list tool returns, whatever the caller asks for. */
	const MAX_LIST_LIMIT = 200;

	/** Default rows per list call. */
	const DEFAULT_LIST_LIMIT = 50;

	/**
	 * Pseudo-scopes for the tools that span areas. A generic reader is opened by ANY read scope and a
	 * generic writer by ANY write scope; WHICH entity the call may touch is then decided per entity
	 * (getScopeForEntity()). Never stored on a token - these exist only in getToolScopes().
	 */
	const ANY_READ  = 'any:read';
	const ANY_WRITE = 'any:write';

	/** Managing some area or holding a separate right: a tool whose call decides which one it needs. */
	const ANY_CHANGE = 'any:change';

	/**
	 * The scopes this server run is allowed to use — the ONE authorization state, whatever the
	 * transport.
	 *
	 * WHY A SCOPE SET AND NOT A BOOLEAN. `--read-only` answered one question ("may it write?"), which
	 * was the whole vocabulary while the surface was catalog authoring. It is not enough for admin
	 * work: a token that may retitle a product must not thereby be able to change tax rates, run a
	 * migration or read a customer's address. So the state is a SET, and every tool names the scope it
	 * needs (getToolScopes()).
	 *
	 * THE VOCABULARY IS THE TOKEN'S. These are ConfigboxApiTokenHelper's `<area>:<level>` scopes — the
	 * same strings the REST surface's bearer tokens carry — so one token means the same thing at
	 * /cbx-api/v1/products as it does at /cbx-api/mcp. A second vocabulary would be a second thing
	 * to keep in sync, and the two would drift the first time someone added a scope to one of them.
	 *
	 * WHO SETS IT: the HTTP transport from the verified key, the command from the key in CBX_KEY, narrowed by --scope,
	 * --preset and --read-only, the back-office assistant from the person at the panel. Until one of them did, a run
	 * may do nothing: code of the installation that calls a tool itself says what it needs with setGrantedScopes().
	 *
	 * @var string[]
	 */
	protected static $grantedScopes = array();

	/**
	 * The entity whitelist. Tool-facing name => model class + a human label + the writable flag.
	 *
	 * READS span everything the type system knows: every model that opted in through
	 * getEntityName() is listable and readable, under the same entity name the generated schemas
	 * use. WRITES stay curated - the hand-listed catalog-authoring entities below. The other
	 * entities include store configuration (payment methods, connectors, tax) where a
	 * misunderstood instruction does real damage; the flag keeps that decision visible in ONE
	 * place. The server still never derives a model class from caller input - unknown names are
	 * refused.
	 *
	 * @return array<string, array{model: string, label: string, writable: bool}>
	 */
	public static function getEntities() {

		$entities = self::getAllEntities();

		// What this platform has no screen for is nobody's to change here: the tax exemptions on Magento 2, whose checkout
		// computes the tax (KenedoController::isOfferedHere())
		foreach (array_keys($entities) as $entity) {
			if (!ConfigboxBackOfficeMap::isEntityOfferedHere($entity)) {
				unset($entities[$entity]);
			}
		}

		// An administrator's own app has what the administrator has: an entity whose screen the account may not open is
		// not there, one that forms of the account show as a choice can be read (ConfigboxAssistantApp).
		return ConfigboxAssistantApp::isActive() ? ConfigboxAssistantApp::filterEntities($entities) : $entities;
	}

	/**
	 * @return array<string, array{model: string, label: string, writable: bool}> Whoever asks
	 */
	public static function getAllEntities() {

		// Memoised per process: discovery instantiates every opted-in model once.
		static $entities = null;

		if ($entities !== null) {
			return $entities;
		}

		// WHICH SCOPE writes each of these is not decided here any more. Every entity belongs to an
		// AREA (ConfigboxApiTokenHelper::getEntityAreas()), and writing it needs that area's write
		// scope; this list only says whether an entity is writable through the API at all.
		$entities = array(

			// ----------------------------------------------------------------------------------
			// CATALOG AUTHORING - the `catalog` area. Building the thing the shop sells.
			// ----------------------------------------------------------------------------------
			'product'  => array('model' => 'ConfigboxModelProducts',  'label' => 'Product',           'writable' => true),
			'page'     => array('model' => 'ConfigboxModelPages',     'label' => 'Configurator page', 'writable' => true),
			'question' => array('model' => 'ConfigboxModelQuestions', 'label' => 'Question',          'writable' => true),
			'answer'   => array('model' => 'ConfigboxModelAnswers',   'label' => 'Answer',            'writable' => true),
			'product-list' => array('model' => 'ConfigboxModelLists', 'label' => 'Product list',      'writable' => true),
			// Putting a product ON a list is catalog authoring like the rest of this group - without
			// it an assistant can build a whole product and then not publish it anywhere.
			'product-list-assignment' => array('model' => 'ConfigboxModelProductlistassignments', 'label' => 'Product list assignment', 'writable' => true),
			// The parent row only (name, product, type). Its BODY - the formula, matrix or code -
			// has no property definitions and is written with cbx_set_calculation.
			'calculation' => array('model' => 'ConfigboxModelCalculations', 'label' => 'Calculation', 'writable' => true),
			// Detail panes are the product's prose (specs, delivery, warranty) - catalog authoring
			// like the rest of this group, and the chat advisor reads them as product knowledge, so
			// an assistant that can build a product must be able to give it its information too.
			'product-detail-pane' => array('model' => 'ConfigboxModelProductDetailPanes', 'label' => 'Product detail pane', 'writable' => true),
			// The product page's gallery. YouTube and embed items are written whole; pictures and video
			// files are uploads, which only the admin form (or cbx_attach_image-style tools) can carry.
			'product-media' => array('model' => 'ConfigboxModelProductMedia', 'label' => 'Product media item', 'writable' => true),
			// A saved example configuration of a product - authored alongside the product it shows off.
			'example' => array('model' => 'ConfigboxModelExamples', 'label' => 'Product example', 'writable' => true),

			// ----------------------------------------------------------------------------------
			// RUNNING THE STORE - the `store` and `customers` areas. Everything an admin does that is
			// not authoring.
			//
			// Held apart from the catalog group because the damage differs in kind, not degree. A
			// token minted for a catalog importer can retitle every product on the site and cannot
			// touch a tax rate, a customer record or an order.
			// ----------------------------------------------------------------------------------

			// Store configuration.
			'settings'         => array('model' => 'ConfigboxModelConfig',           'label' => 'Store setting',    'writable' => true),
			'store'            => array('model' => 'ConfigboxModelShopData',         'label' => 'Store identity',   'writable' => true),
			'currency'         => array('model' => 'ConfigboxModelCurrencies',       'label' => 'Currency',         'writable' => true),
			'tax-class'        => array('model' => 'ConfigboxModelTaxClasses',       'label' => 'Tax class',        'writable' => true),
			'eu-vat-rate'      => array('model' => 'ConfigboxModelEuVatRates',       'label' => 'EU VAT rate',      'writable' => true),
			'shipper'          => array('model' => 'ConfigboxModelShippers',         'label' => 'Shipper',          'writable' => true),
			'carrier-account'  => array('model' => 'ConfigboxModelCarrierAccounts',   'label' => 'Carrier account',  'writable' => true),
			'shipping-method'  => array('model' => 'ConfigboxModelShippingMethods',  'label' => 'Shipping method',  'writable' => true),
			'payment-method'   => array('model' => 'ConfigboxModelPaymentMethods',   'label' => 'Payment method',   'writable' => true),
			'salutation'       => array('model' => 'ConfigboxModelSalutations',      'label' => 'Salutation',       'writable' => true),
			'notification'     => array('model' => 'ConfigboxModelNotifications',    'label' => 'Notification',     'writable' => true),
			'customer-group'   => array('model' => 'ConfigboxModelCustomerGroups',   'label' => 'Customer group',   'writable' => true),

			// Geography, which shipping zones and tax rates are defined in terms of.
			'country'          => array('model' => 'ConfigboxModelCountries',        'label' => 'Country',          'writable' => true),
			'state'            => array('model' => 'ConfigboxModelStates',           'label' => 'State',            'writable' => true),
			'county'           => array('model' => 'ConfigboxModelCounties',         'label' => 'County',           'writable' => true),
			'city'             => array('model' => 'ConfigboxModelCities',           'label' => 'City',             'writable' => true),
			'zone'             => array('model' => 'ConfigboxModelZones',            'label' => 'Zone',             'writable' => true),

			// Customers and the people behind them.
			'customer'         => array('model' => 'ConfigboxModelCustomers',        'label' => 'Customer',         'writable' => true),
			'address'          => array('model' => 'ConfigboxModelAddress',          'label' => 'Address',          'writable' => true),
			'review'           => array('model' => 'ConfigboxModelReviews',          'label' => 'Review',           'writable' => true),
			'tax-exemption'    => array('model' => 'ConfigboxModelTaxExemptions',    'label' => 'Tax exemption',    'writable' => true),

			// ----------------------------------------------------------------------------------
			// MATERIALS LISTS - the `materials` area. What a configuration is built from: the
			// parts catalogue and its sources, the kits, and per product the rows, groups,
			// attributes and reference configurations. An assistant authors a list with these
			// the way it authors rules, and checks its work with cbx_resolve_materials and
			// cbx_check_materials. Import runs and the change log are the system's own record
			// and stay read-only; what an order froze is never written here at all.
			// ----------------------------------------------------------------------------------
			'part'                    => array('model' => 'ConfigboxModelParts',              'label' => 'Part',                    'writable' => true),
			'part-source'             => array('model' => 'ConfigboxModelPartSources',        'label' => 'Part source',             'writable' => true),
			'materials-kit'           => array('model' => 'ConfigboxModelBomKits',            'label' => 'Materials kit',           'writable' => true),
			'materials-kit-item'      => array('model' => 'ConfigboxModelBomKitItems',        'label' => 'Part in a kit',           'writable' => true),
			'materials-group'         => array('model' => 'ConfigboxModelBomGroups',          'label' => 'Materials group',         'writable' => true),
			'materials-row'           => array('model' => 'ConfigboxModelBomItems',           'label' => 'Materials row',           'writable' => true),
			'materials-row-attribute' => array('model' => 'ConfigboxModelBomItemAttributes',  'label' => 'Attribute for production','writable' => true),
			'materials-reference'     => array('model' => 'ConfigboxModelBomReferenceConfigs','label' => 'Reference configuration', 'writable' => true),

			// Outbound webhooks (the store area): a subscription is written; its deliveries are the
			// system's record and stay read-only.
			'webhook'                 => array('model' => 'ConfigboxModelWebhooks',           'label' => 'Webhook',                 'writable' => true),

		);

		// WHAT IS DELIBERATELY ABSENT FROM THE LIST ABOVE, and therefore read-only however broad a
		// token's scopes are. Each of these is refused because a row-level write to it produces a
		// record that is internally consistent and WRONG:
		//
		//   order-line, order-line-config, order-tax-rate, and the quote-* triplet
		//       Frozen checkout snapshots. An order's totals were computed from its lines at
		//       checkout; editing one line does not recompute them, so the order silently stops
		//       adding up. Orders change through cbx_set_order_status, which goes through the order
		//       model that maintains the whole.
		//   payment
		//       Mirrors what a payment service provider reports. Hand-writing a payment row makes the
		//       ledger claim money moved when none did.
		//   calculation-code, calculation-matrix
		//       Writable already, through cbx_set_calculation, which validates the body AS A WHOLE (a
		//       formula's term list, a matrix with its axes and every cell, a code body parse-checked
		//       before storage). Row-level CRUD validates rows and cannot validate that. Two ways to
		//       write one thing is exactly the drift this surface exists to avoid.
		//   chat-conversation, chat-turn, chat-event, chat-outreach, chat-recommendation*
		//       Advisor telemetry, written by the advisor as it runs. There is no authoring story for
		//       a conversation that already happened. The RECOMMENDATIONS made from them are work for
		//       people, and change through the workflow, not as rows: cbx_change_recommendation calls
		//       ConfigboxRecommendationWorkflow, which checks who may, keeps the history and sends the
		//       e-mails a row write would skip (ConfigboxMcpInsightsHelper).
		//
		// They all remain readable: diagnosing an order or an advisor session needs to see them.

		$byModelClass = array();
		foreach ($entities as $info) {
			$byModelClass[strtolower(\Rovexo\CbxCore\Framework\Compat\NewNames::of($info['model']))] = true;
		}

		// The entity list comes from ConfigboxEntityApiHelper, which is the one registry - the same
		// one the REST surface serves and the type generator writes its artifacts from. This method
		// therefore decides only POLICY (which entities this server may write, and what to call
		// them); it does not do its own discovery. Two discoveries would eventually disagree, and
		// the disagreement would show up as an entity the tools list and the schemas do not
		// describe.
		foreach (ConfigboxEntityApiHelper::getEntityModels() as $entityName => $model) {

			if (isset($entities[$entityName]) || isset($byModelClass[strtolower(\Rovexo\CbxCore\Framework\Compat\NewNames::ofCore($model))])) {
				continue;
			}

			// A record that is read on its screen only
			if (!$model->getApiOperations()) {
				continue;
			}

			$entities[$entityName] = array(
				'model'    => \Rovexo\CbxCore\Framework\Compat\NewNames::ofCore($model),
				'label'    => ucfirst(str_replace('-', ' ', $entityName)),
				'writable' => false,
			);

		}

		// The model of every entity by its class under the namespace: the list above is written with the names
		// from before the namespaces, and the name leaves through cbx_describe_entity and the reference pages.
		foreach ($entities as $entityName => $info) {
			$entities[$entityName]['model'] = \Rovexo\CbxCore\Framework\Compat\NewNames::of($info['model']);
		}

		return $entities;

	}

	/**
	 * Property types the schema generator can represent faithfully, mapped to their JSON Schema type.
	 *
	 * 'translatable' is absent on purpose — it is not one field but one per active language, and is
	 * expanded separately (see buildFieldSchema()). Types NOT listed here (join, rule, calculation,
	 * taxclassrates, file, image, multiselect, ...) are reported as unsupported rather
	 * than emitted with a schema that would lie about them.
	 *
	 * @return array<string, string>
	 */
	public static function getScalarTypeMap() {
		return array(
			'id'        => 'integer',
			'ordering'  => 'integer',
			'number'    => 'number',
			'boolean'   => 'boolean',
			'published' => 'boolean',
			'string'    => 'string',
			'phone'     => 'string',
			'secret'    => 'string', // write-only: always apiSensitive, so the read schema marks it writeOnly
			'datetime'  => 'string',
			'dropdown'  => 'string',
			'radio'     => 'string',
		);
	}

	/** Layout-only property types: they render form furniture and carry no data. */
	public static function getLayoutTypes() {
		return array('groupstart', 'groupend', 'note');
	}

	/**
	 * Property types whose stored value is another record's id.
	 *
	 * Not scalars in Kenedo's vocabulary — each renders a picker of related records — but the VALUE is
	 * an integer id, which is exactly what a tool caller can supply. `join` is the generic parent/lookup
	 * reference (a question's page, an answer's question); `calculation` points at
	 * `#__cbx_calculations` and is how a price calculation gets attached to a question or answer.
	 *
	 * @return string[]
	 */
	public static function getReferenceTypes() {
		return array('join', 'calculation');
	}

	/**
	 * Describes a reference property: an integer id, plus what it may point at.
	 *
	 * The id alone is useless without knowing where to get one, so when the target model is on the
	 * entity whitelist the description names the `cbx_list_entities` call that finds valid ids.
	 *
	 * Optionality comes from `required`, NOT from the presence of a `defaultlabel`: that label is the
	 * picker's placeholder, and on a required reference like a question's page it reads "Select
	 * Configurator Page" — a prompt, not a "none" choice. Reading it as one produced a field described
	 * as required and clearable in the same breath.
	 *
	 * @param KenedoProperty $property
	 * @param string         $label
	 * @param string         $tooltip
	 * @param bool           $isRequired
	 * @return array
	 */
	protected static function describeReferenceField($property, $label, $tooltip, $isRequired) {

		$field = self::describeField('integer', $label, $tooltip);

		$sentences = array();

		$targetModel = (string) $property->getPropertyDefinition('modelClass', '');
		$targetEntity = self::getEntityNameForModel($targetModel);

		if ($targetEntity !== '') {
			$sentences[] = 'References a "' . $targetEntity . '" record by id; cbx_list_entities with entity "'
				. $targetEntity . '" lists the valid ones.';
		}
		elseif ($targetModel !== '') {
			$sentences[] = 'References a record of ' . $targetModel . ' by id.';
		}

		// Nullable references must be cleared with null, never 0 — the columns carry real foreign keys
		// and the database rejects a 0 that matches no row.
		if (!$isRequired) {
			$sentences[] = 'Optional: send null to clear it (not 0 — these are real foreign keys).';
		}

		if (count($sentences)) {
			$existing = isset($field['description']) ? trim($field['description']) : '';
			$field['description'] = trim($existing . ' ' . implode(' ', $sentences));
		}

		return $field;

	}

	/**
	 * The whitelist entity name for a model class, or '' when that model is not exposed as an entity.
	 *
	 * Compared case-insensitively because the models name themselves inconsistently —
	 * `ConfigboxModelPages` in one property definition, `ConfigboxModelPages` in the whitelist
	 * — and PHP does not care, so neither may this.
	 *
	 * @param string $modelClass
	 * @return string
	 */
	protected static function getEntityNameForModel($modelClass) {

		if ($modelClass === '') {
			return '';
		}

		foreach (self::getEntities() as $entity => $definition) {
			if (\Rovexo\CbxCore\Framework\Compat\NewNames::same($definition['model'], $modelClass)) {
				return $entity;
			}
		}

		return '';

	}

	/**
	 * Withholds the write tools. The host wrapper calls this from its --read-only flag, in BOTH the
	 * server process (so they are not advertised) and the worker process (so they cannot be run).
	 *
	 * @param bool $readOnly
	 * @return void
	 */
	public static function setReadOnly($readOnly) {
		self::setGrantedScopes($readOnly ? self::getReadGrant() : self::getFullGrant());
	}

	/**
	 * @return bool Whether the write tools are withheld.
	 */
	public static function isReadOnly() {
		return !self::hasGrant(self::ANY_WRITE);
	}

	/**
	 * Every read scope and nothing else - what --read-only means now that "read" is not one scope.
	 *
	 * @return string[]
	 */
	public static function getReadGrant() {

		$reads = array();

		foreach (ConfigboxApiTokenHelper::getKnownScopes() as $scope) {

			// Storefront scopes are excluded for exactly the reason getFullGrant() spells out, and
			// leaving them in here was a real bug rather than an inconsistency: `--read-only` granted
			// shop:view alongside the back-office reads, so the isolation partition read the
			// whole grant as STOREFRONT. The server then introduced itself as shopping access, listed
			// the cbx_shop_* tools instead of the back-office ones, and failed every tools/call - the
			// per-call worker re-mints the grant and the mint guard refuses the combination outright
			// ("A storefront scope cannot be combined with any other scope"). That made the mode the
			// docs recommend as the safe default the one mode that did not work at all.
			if (ConfigboxApiTokenHelper::isStorefrontScope($scope)) {
				continue;
			}

			list(, $level) = ConfigboxApiTokenHelper::parseScope($scope);

			if ($level === ConfigboxApiTokenHelper::LEVEL_VIEW) {
				$reads[] = $scope;
			}

		}

		return $reads;
	}

	/**
	 * Who is calling, for the audit line every tools/call writes. The HTTP transport names the token;
	 * a host wrapper names its transport. Defaults to "stdio" because that is the default caller.
	 *
	 * @var string
	 */
	protected static $caller = 'stdio';

	/**
	 * @param string $caller
	 * @return void
	 */
	public static function setCaller($caller) {
		self::$caller = (string) $caller;
	}

	/** @return string Who is calling: "stdio", "anonymous", or the token as setCaller() was told. */
	public static function getCaller() {
		return self::$caller;
	}

	/**
	 * Hands the storefront helper the customer this connection shops as. A thin pass-through so the
	 * transport (controllers/apiv1.php) does not reach into a second helper directly - this class
	 * stays the one seam the transport talks to.
	 *
	 * @param int    $userId        The customer id (a real customer, or the shared public user).
	 * @param bool   $bound         Whether it is a real bound customer (write-capable).
	 * @param int    $tokenId       The token acting.
	 * @param string $connectionKey The connection the token belongs to (ConfigboxApiTokenHelper::getConnectionKey()).
	 * @return void
	 */
	public static function setStorefrontContext($userId, $bound, $tokenId = 0, $connectionKey = '') {
		ConfigboxStorefrontMcpHelper::setContext($userId, $bound, $tokenId, $connectionKey);
	}

	/**
	 * Every scope a caller can hold. Kept as a method rather than spelled out at each call site so
	 * that adding a scope to the token vocabulary widens the stdio default automatically - a new
	 * scope that stdio silently lacked would present as a tool that exists and cannot be called.
	 *
	 * @return string[]
	 */
	public static function getFullGrant() {

		// Every BACK-OFFICE scope - deliberately NOT the storefront ones. The full grant is what a
		// shell caller (stdio) holds by default, and stdio has no bound customer to shop as: a
		// storefront tool impersonates the token's cb_user_id, and there is no token here. So the
		// storefront tools belong to the HTTP transport (where a customer-bound token supplies the
		// identity), and including their scopes in the default grant would - by the isolation
		// partition - make the whole grant read as storefront and hide every back-office tool.
		$grant = array();

		foreach (ConfigboxApiTokenHelper::getKnownScopes() as $scope) {
			if (!ConfigboxApiTokenHelper::isStorefrontScope($scope)) {
				$grant[] = $scope;
			}
		}

		return $grant;
	}

	/**
	 * Narrows (or widens) what this run may do. The HTTP transport calls this with the verified
	 * token's scopes; a host CLI wrapper calls it from --scopes/--read-only.
	 *
	 * Unknown scope strings are dropped rather than kept: a typo must not become a permission that
	 * looks granted in a listing and matches no tool.
	 *
	 * @param string[] $scopes
	 * @return void
	 */
	public static function setGrantedScopes(array $scopes) {

		$known   = ConfigboxApiTokenHelper::getKnownScopes();
		$granted = array();

		foreach ($scopes as $scope) {
			$scope = trim((string) $scope);
			if ($scope !== '' && in_array($scope, $known, true) && !in_array($scope, $granted, true)) {
				$granted[] = $scope;
			}
		}

		self::$grantedScopes = $granted;

	}

	/**
	 * @return string[] The scopes in force; none before setGrantedScopes().
	 */
	public static function getGrantedScopes() {

		return self::$grantedScopes;
	}

	/**
	 * Whether this run's grant covers a scope.
	 *
	 * The implication rules are NOT here - they are ConfigboxApiTokenHelper::grantIncludes(), the one
	 * place HTTP tokens and stdio runs both consult. What this adds is the two pseudo-scopes the
	 * generic tools use: ANY_READ is satisfied by a read level in any area (or a write, since write
	 * covers read), ANY_WRITE by a write level in any area.
	 *
	 * @param string|string[] $scope A scope string, ANY_READ / ANY_WRITE, or several meaning ANY of them.
	 * @return bool
	 */
	public static function hasGrant($scope) {

		$granted = self::getGrantedScopes();

		foreach ((array) $scope as $one) {

			// A change of a Commerce record may need managing an area or a right of its own; which, the tool asks per call
			if ($one === self::ANY_CHANGE) {
				if (!ConfigboxApiTokenHelper::grantIsStorefront($granted)) {
					foreach ($granted as $held) {
						$parsed = ConfigboxApiTokenHelper::parseScope($held);
						if ($parsed !== null && $parsed[1] !== ConfigboxApiTokenHelper::LEVEL_VIEW) {
							return true;
						}
					}
				}
				continue;
			}

			if ($one === self::ANY_READ || $one === self::ANY_WRITE) {

				// ANY_READ / ANY_WRITE open the generic ENTITY tools, which are back-office. A
				// storefront scope must NOT satisfy them, or a storefront token would be offered
				// cbx_get_entity and reach store configuration through it. So a storefront grant
				// answers false here - it gets the storefront tools and nothing else.
				if (ConfigboxApiTokenHelper::grantIsStorefront($granted)) {
					continue;
				}

				$wanted = ($one === self::ANY_WRITE) ? ConfigboxApiTokenHelper::LEVEL_MANAGE : ConfigboxApiTokenHelper::LEVEL_VIEW;

				foreach ($granted as $held) {
					$parsed = ConfigboxApiTokenHelper::parseScope($held);
					// A write satisfies "any read" too - write covers read within its area.
					if ($parsed !== null && ($parsed[1] === $wanted || $parsed[1] === ConfigboxApiTokenHelper::LEVEL_MANAGE)) {
						return true;
					}
				}

				continue;
			}

			if (ConfigboxApiTokenHelper::grantIncludes($granted, $one)) {
				return true;
			}
		}

		return false;
	}

	/**
	 * The scope a read or write of one entity needs: its area, at that level.
	 *
	 * @param string $entity
	 * @param string $level ConfigboxApiTokenHelper::LEVEL_VIEW or LEVEL_MANAGE.
	 * @return string
	 */
	public static function getScopeForEntity($entity, $level) {

		$entities = self::getEntities();
		$model    = isset($entities[$entity]) ? KenedoModel::getModel($entities[$entity]['model']) : null;

		return \Rovexo\CbxCore\Cbx::get(\Rovexo\CbxCore\Api\Tokens\EntityAreas::class)->getScope((string) $entity, $level, $model);
	}

	/**
	 * Whether this caller may name arbitrary paths on the server's filesystem.
	 *
	 * THIS IS NOT COVERED BY SCOPES, and that is why it is its own switch. The product-transfer tools
	 * take a filesystem path - `path` to import, `out` to export - and no entity whitelist or scope
	 * table constrains a string that never reaches a model. Under stdio that is
	 * harmless: the caller already has shell access to the site, so a tool that writes a file grants
	 * nothing it did not already have.
	 *
	 * Over HTTP it is a different question with a different answer. A `write` token is not a shell,
	 * and an unconstrained `out` would let it write a file anywhere the web user can write - including
	 * over something that matters. So the HTTP transport turns this off, and paths are then confined
	 * to the product-transfer directory (see resolveTransferPath()).
	 *
	 * Nobody said: the shell is trusted (Runtime::isTrusted()), a request of a browser is not.
	 *
	 * @var bool|null
	 */
	protected static $localFilesystemTrust = null;

	/**
	 * @param bool $trusted
	 * @return void
	 */
	public static function setLocalFilesystemTrust($trusted) {
		self::$localFilesystemTrust = (bool) $trusted;
	}

	/**
	 * @return bool
	 */
	public static function hasLocalFilesystemTrust() {
		return self::$localFilesystemTrust === null ? \Rovexo\CbxCore\Cbx::get(\Rovexo\CbxCore\Framework\Runtime::class)->isTrusted() : self::$localFilesystemTrust;
	}

	/**
	 * The directory a non-shell caller's transfer packages live in.
	 *
	 * @return string
	 */
	public static function getTransferDirectory() {
		return KenedoPlatform::p()->getDirDataStore().'/product_transfer';
	}

	/**
	 * Makes the transfer directory where it is missing: a new store has none until something is exported.
	 *
	 * @return void
	 * @throws Exception If it can't be made
	 */
	public static function ensureTransferDirectory() {

		$dir = self::getTransferDirectory();

		if (!is_dir($dir) && !mkdir($dir, 0755, true) && !is_dir($dir)) {
			throw new Exception('Could not create the export directory '.$dir.'. Its parent is '
				.(is_dir(dirname($dir)) ? (is_writable(dirname($dir)) ? 'writable, so something else refused' : 'NOT writable by this process') : 'missing')
				.'.'.(self::hasLocalFilesystemTrust() ? ' Pass "out" with a path this process may write to instead.' : ''));
		}

	}

	/**
	 * Turns a caller's path argument into one this server is willing to use.
	 *
	 * Trusted (stdio): returned unchanged - an absolute path is the whole point of the argument there.
	 *
	 * Untrusted (HTTP): the argument must be a bare FILE NAME, and it resolves inside the transfer
	 * directory. A name is demanded rather than a path sanitised because sanitising is a losing game -
	 * `..`, symlinks, encoded separators and absolute paths each need their own rule, and the rule set
	 * is only ever as good as its author's imagination. A basename has none of those shapes to begin
	 * with, and the check is one a reader can confirm by looking at it.
	 *
	 * @param string $path       The caller's argument.
	 * @param string $argument   Its name, for the refusal message.
	 * @return string An absolute path.
	 * @throws Exception If an untrusted caller named anything other than a plain file name.
	 */
	public static function resolveTransferPath($path, $argument) {

		if (self::hasLocalFilesystemTrust()) {
			return $path;
		}

		$name = (string) $path;

		if ($name !== basename($name) || $name === '' || $name === '.' || $name === '..' || strpos($name, "\0") !== false) {
			throw new Exception('Over HTTP, "'.$argument.'" must be a plain file name with no directory part - it is resolved inside this install\'s product-transfer directory. Only a caller with shell access to the site may name an arbitrary path.');
		}

		return self::getTransferDirectory().'/'.$name;

	}

	/**
	 * What to pass as a "path" or "out" argument for a file that is already in the transfer directory.
	 *
	 * THE TWO TRUST LEVELS WANT OPPOSITE THINGS, and getting it wrong is silent in both directions.
	 * resolveTransferPath() hands a TRUSTED caller's argument straight back, so a bare file name there
	 * is resolved against the process's working directory - which is how the first automatic snapshot
	 * came to be written into docroot/administrator, and then how a restore failed to find a file it
	 * had listed a second earlier. An UNTRUSTED caller's argument, by contrast, must have no directory
	 * part at all, or the resolver refuses it.
	 *
	 * So the answer depends on who is asking, and it lives here rather than at each call site -
	 * directly above the resolver whose behaviour it mirrors.
	 *
	 * @param string $absolutePath A file inside getTransferDirectory()
	 * @return string
	 */
	public static function transferArgument($absolutePath) {
		return self::hasLocalFilesystemTrust() ? (string) $absolutePath : basename((string) $absolutePath);
	}

	/**
	 * The scope every tool needs. THIS TABLE IS THE AUTHORIZATION MODEL - there is no second list.
	 *
	 * getToolDefinitions() filters by it and executeTool() enforces it, so a tool withheld from
	 * tools/list is also refused when called by name. That is what this shape is for:
	 * listing is a hint a client may ignore, and a surface whose only gate is what it advertises is
	 * not gated at all.
	 *
	 * A tool missing from this table is refused outright (assertToolScope()), not allowed by default.
	 * New tool, no entry, fails closed and loudly - the drift-safe direction.
	 *
	 * @return array<string, string> Tool name => required scope.
	 */
	public static function getToolScopes() {

		$catalogRead  = ConfigboxApiTokenHelper::scope(ConfigboxApiTokenHelper::AREA_CATALOG, ConfigboxApiTokenHelper::LEVEL_VIEW);
		$catalogWrite = ConfigboxApiTokenHelper::scope(ConfigboxApiTokenHelper::AREA_CATALOG, ConfigboxApiTokenHelper::LEVEL_MANAGE);
		$systemRead   = ConfigboxApiTokenHelper::scope(ConfigboxApiTokenHelper::AREA_SYSTEM, ConfigboxApiTokenHelper::LEVEL_VIEW);
		$materialsRead = ConfigboxApiTokenHelper::scope(ConfigboxApiTokenHelper::AREA_MATERIALS, ConfigboxApiTokenHelper::LEVEL_VIEW);

		$scopes = array(

			// The generic entity tools span every area. They are OPENED by any scope at the level
			// they work at, and the entity's own area then decides per call (getModelForEntity()).
			// Listing a single area here would withhold cbx_list_entities from a token that can only
			// read orders, which is the kind of token this vocabulary exists to allow.
			'cbx_describe_entity'        => self::ANY_READ,
			'cbx_list_entities'          => self::ANY_READ,
			'cbx_get_entity'             => self::ANY_READ,
			'cbx_create_entity'          => self::ANY_WRITE,
			'cbx_update_entity'          => self::ANY_WRITE,
			'cbx_delete_entity'          => self::ANY_WRITE,

			// Catalog knowledge. describe_customization is here rather than under system on purpose:
			// the type vocabulary it reports (custom question types, conditions, calc terms) is what
			// a catalog author needs before writing a question, and the file inventory it adds is
			// directory names, not contents.
			'cbx_describe_rules'         => $catalogRead,
			'cbx_describe_calculations'  => $catalogRead,
			'cbx_get_calculation'        => $catalogRead,
			'cbx_search_products'        => $catalogRead,
			'cbx_describe_customization' => $catalogRead,
			'cbx_describe_authoring'     => $catalogRead,
			// Reads only - it configures a scratch cart position of its own and deletes it again, so
			// a read-only connection can audit a catalog it is not allowed to touch.
			'cbx_verify_product'         => $catalogRead,
			// The materials of a configuration, and the list's own checks. Resolving reads; the
			// check re-runs the reference configurations, which write their own last result - an
			// audit's bookkeeping, not a change to the list, so the read level is enough.
			'cbx_resolve_materials'      => $materialsRead,
			'cbx_check_materials'        => $materialsRead,
			// Reads a package off disk rather than the store - still a read.
			'cbx_check_product_package'  => $catalogRead,
			// Lists files, names no content: a read.
			'cbx_list_product_snapshots' => $catalogRead,

			// Catalog authoring. set_calculation and import ALSO need code:manage when what they carry
			// is PHP - checked inside the tool, because it depends on the argument, not the tool.
			'cbx_set_calculation'        => $catalogWrite,
			'cbx_delete_product_deep'    => $catalogWrite,
			// Writes a copy of the catalogue to disk, so it is not a read however little it changes
			// the store.
			'cbx_export_product'         => $catalogWrite,
			// The entity it writes to decides the area, checked inside the tool - the same way the
			// generic entity writers do it.
			'cbx_attach_image'           => self::ANY_WRITE,
			'cbx_import_product_package' => $catalogWrite,
			// Restoring IS an exact-mode import, so it needs exactly what one needs.
			'cbx_restore_product_snapshot' => $catalogWrite,

			// The install.
			'cbx_describe_install'       => $systemRead,

		);

		// The admin operations: one tool each, its scope declared by the operation. Generated from the
		// same catalogue that defines the operation's parameters, so a tool cannot exist without a
		// scope and an operation cannot exist without a tool.
		foreach (ConfigboxMcpAdminHelper::getOperations() as $operation => $definition) {
			$scopes[ConfigboxMcpAdminHelper::toolNameFor($operation)] = $definition['scope'];
		}

		// Finding the way round the back office, the documentation, and Commerce: one catalogue
		// (ConfigboxMcpBackOfficeHelper::getTools()) declares each tool's scope with the tool.
		foreach (ConfigboxMcpBackOfficeHelper::getTools() as $toolName => $definition) {
			$scopes[$toolName] = $definition['scope'];
		}

		// The storefront tools - shopping AS a customer. Their storefront scopes never mix with the
		// back-office scopes above (ConfigboxApiTokenHelper's isolation rule), so a storefront token
		// sees only these and a back-office token never sees them.
		foreach (ConfigboxStorefrontMcpHelper::getToolScopes() as $name => $scope) {
			$scopes[$name] = $scope;
		}

		return $scopes;

	}

	/**
	 * MCP tool annotations - the protocol's standard way to tell a HOST what a tool does to the world,
	 * so it can decide whether to confirm a call with the person before sending it.
	 *
	 * These answer a different question from scopes. A scope says whether this TOKEN may call the
	 * tool at all - policy, set at mint time. An annotation says whether this CALL is the kind a
	 * person should look at first - judgement, made in the moment. Neither can do the other's job,
	 * which is why "add a delete scope so the assistant has to ask" was rejected: it makes a
	 * permission out of a confirmation.
	 *
	 * Admin operations declare their own in ConfigboxMcpAdminHelper::getOperations().
	 *
	 * @return array<string, array{readOnlyHint?: bool, destructiveHint?: bool, idempotentHint?: bool, openWorldHint: bool}>
	 */
	public static function getToolAnnotations() {

		$read    = array('readOnlyHint' => true,  'destructiveHint' => false, 'idempotentHint' => true,  'openWorldHint' => false);
		$write   = array('readOnlyHint' => false, 'destructiveHint' => false, 'idempotentHint' => false, 'openWorldHint' => false);
		$replace = array('readOnlyHint' => false, 'destructiveHint' => false, 'idempotentHint' => true,  'openWorldHint' => false);
		$destroy = array('readOnlyHint' => false, 'destructiveHint' => true,  'idempotentHint' => true,  'openWorldHint' => false);

		$annotations = array(
			'cbx_describe_entity'        => $read,
			'cbx_list_entities'          => $read,
			'cbx_get_entity'             => $read,
			'cbx_describe_rules'         => $read,
			'cbx_describe_calculations'  => $read,
			'cbx_get_calculation'        => $read,
			'cbx_search_products'        => $read,
			'cbx_describe_customization' => $read,
			'cbx_describe_authoring'     => $read,
			'cbx_check_product_package'  => $read,
			'cbx_list_product_snapshots' => $read,
			'cbx_describe_install'       => $read,
			'cbx_verify_product'         => $read,
			'cbx_resolve_materials'      => $read,
			'cbx_check_materials'        => $read,
			'cbx_create_entity'          => $write,
			'cbx_update_entity'          => $replace,
			'cbx_delete_entity'          => $destroy,
			'cbx_set_calculation'        => $replace,
			'cbx_delete_product_deep'    => $destroy,
			'cbx_export_product'         => $write,
			// Replaces whatever image the field held, and deletes the file it replaces.
			'cbx_attach_image'           => $replace,
			// Import overwrites in `exact` mode and creates in `new` mode; it is annotated for the
			// worse of the two, since a host reads the annotation before it knows the arguments.
			'cbx_import_product_package' => $destroy,
			// A restore is an exact-mode import of an older copy, so it removes everything made since.
			'cbx_restore_product_snapshot' => $destroy,
		);

		foreach (ConfigboxMcpAdminHelper::getOperations() as $operation => $definition) {
			$annotations[ConfigboxMcpAdminHelper::toolNameFor($operation)] = array(
				// The listings among the operations (PunchOut accounts, API keys) read only.
				'readOnlyHint'    => !empty($definition['readOnly']),
				'destructiveHint' => !empty($definition['destructive']),
				'idempotentHint'  => !empty($definition['idempotent']),
				// Almost every operation acts on this install alone, which is why closed is the
				// default - but two of them reach a third party (a payment provider, the AI
				// vendor), where the outcome depends on a system nobody here controls and a retry
				// is not free. Those declare it, so a host that asks before an open-world call is
				// asking about the right ones.
				'openWorldHint'   => !empty($definition['openWorld']),
			);
		}

		foreach (ConfigboxMcpBackOfficeHelper::getTools() as $toolName => $definition) {
			$annotations[$toolName] = $definition['annotations'];
		}

		foreach (ConfigboxStorefrontMcpHelper::getToolAnnotations() as $name => $annotation) {
			$annotations[$name] = $annotation;
		}

		return $annotations;

	}

	/**
	 * @param string $name Tool name.
	 * @return string The scope it needs.
	 * @throws Exception If the tool is not in the scope table.
	 */
	protected static function getScopeForTool($name) {

		$scopes = self::getToolScopes();

		if (!isset($scopes[$name])) {
			// Fail closed. Reaching here means a tool was added to executeTool() and not to
			// getToolScopes(), which is a bug in this file and not a caller's mistake.
			throw new Exception('Tool "' . $name . '" declares no scope, so it cannot be authorized. This is a ConfigBox bug - every tool must appear in ConfigboxMcpHelper::getToolScopes().');
		}

		return $scopes[$name];
	}

	/**
	 * The gate, next to the work. Called by executeTool() for EVERY tool, before anything runs.
	 *
	 * @param string $name Tool name.
	 * @return void
	 * @throws Exception If the run's grant does not carry the tool's scope.
	 */
	protected static function assertToolScope($name) {

		$needed = self::getScopeForTool($name);

		if (!self::hasGrant($needed)) {

			// Remembered for the transport: over HTTP this refusal is a 403 with a challenge naming
			// the scope (see $insufficientScope). The message below stays what the caller reads.
			$concrete = array();

			foreach ((array) $needed as $one) {
				if (!in_array($one, array(self::ANY_READ, self::ANY_WRITE, self::ANY_CHANGE), true)) {
					$concrete[] = $one;
				}
			}

			self::$insufficientScope = (count($concrete) === 1) ? $concrete[0] : '';

			throw new Exception('"' . $name . '" needs ' . self::describeNeed($needed) . ', and this connection holds ' . self::describeGrant() . '.');
		}

	}

	/**
	 * @return string The grant in words, for a refusal message.
	 */
	protected static function describeGrant() {

		$granted = self::getGrantedScopes();

		return $granted ? 'only: ' . implode(', ', $granted) : 'no permission at all';
	}

	/**
	 * @param string|string[] $needed A scope, a pseudo-scope, or alternatives.
	 * @return string In words, for a refusal message.
	 */
	protected static function describeNeed($needed) {

		$wanted = array();

		foreach ((array) $needed as $one) {
			if ($one === self::ANY_READ) {
				$wanted[] = 'a permission to view some area';
			}
			elseif ($one === self::ANY_CHANGE) {
				$wanted[] = 'a permission to change or decide something';
			}
			elseif ($one === self::ANY_WRITE) {
				$wanted[] = 'a permission to manage some area';
			}
			else {
				$wanted[] = 'the permission "' . $one . '"';
			}
		}

		return implode(' or ', $wanted);
	}


	// --------------------------------------------------------------------------------------------
	// Entity + schema introspection
	// --------------------------------------------------------------------------------------------

	/**
	 * Resolves a tool-facing entity name to its KenedoModel instance.
	 *
	 * @param string $entity One of getEntities()' keys.
	 * @param bool $forWrite Whether the caller intends to create/update/delete - refused for
	 *                       entities the write surface does not cover.
	 * @return KenedoModel
	 * @throws Exception If the name is not whitelisted, or not writable when writing was asked.
	 */
	public static function getModelForEntity($entity, $forWrite = false) {

		$entities = self::getEntities();

		if (!is_string($entity) || !isset($entities[$entity])) {
			$given = is_scalar($entity) ? (string) $entity : gettype($entity);
			throw new Exception('Unknown entity "' . $given . '". Known entities are: ' . implode(', ', array_keys($entities)) . '.');
		}

		if ($forWrite && empty($entities[$entity]['writable'])) {

			// Name only the entities this CALLER could actually write. Listing entities its token can
			// never touch reads as "try one of these" and wastes a round trip on a second refusal.
			$writable = array();
			foreach ($entities as $name => $info) {
				if (!empty($info['writable']) && self::hasGrant(self::getScopeForEntity($name, ConfigboxApiTokenHelper::LEVEL_MANAGE))) {
					$writable[] = $name;
				}
			}

			$suffix = $writable
				? ' Entities you can write are: ' . implode(', ', $writable) . '.'
				: ' This connection cannot write any entity.';

			throw new Exception('Entity "' . $entity . '" is read-only through this server.' . $suffix);
		}

		// The entity's OWN area, at the level asked for - the second of the two gates. The generic
		// tools were opened by ANY scope at this level; this is where "any" becomes "this one". A
		// token that only reads orders reaches cbx_get_entity and is refused here for a customer.
		$level  = $forWrite ? ConfigboxApiTokenHelper::LEVEL_MANAGE : ConfigboxApiTokenHelper::LEVEL_VIEW;
		$needed = self::getScopeForEntity($entity, $level);

		if ($needed[0] === ConfigboxApiTokenHelper::SCOPE_SEPARATOR) {
			throw new Exception('No key opens "' . $entity . '", because its model does not say which area it belongs to. A model names its area with getApiArea().');
		}

		if (!self::hasGrant($needed)) {
			throw new Exception(($forWrite ? 'Writing' : 'Reading') . ' "' . $entity . '" needs the permission "' . $needed . '", and this connection holds ' . self::describeGrant() . '.');
		}

		return KenedoModel::getModel($entities[$entity]['model']);
	}

	/**
	 * The write schema for one entity's fields — DELEGATED to the type generator.
	 *
	 * One producer: ConfigboxTypeGenerator::buildWriteSchema() is where the field semantics live
	 * (logical types, per-language translatable keys, appliesWhen-aware `required`, references as
	 * integers, the unsupported list). This wrapper adds only what is MCP-specific:
	 *
	 *   - rule fields get the LIVE authoring vocabulary spliced over the generator's placeholder,
	 *     because that schema belongs to ConfigboxMcpRulesHelper and changes with it;
	 *   - reference fields get the tool guidance sentence ("cbx_list_entities with entity ... lists
	 *     the valid ones"), because tool names are this server's vocabulary, not the type system's.
	 *
	 * The return shape is unchanged: properties / required / readOnly / unsupported.
	 *
	 * @param KenedoModel $model
	 * @return array{properties: array, required: string[], readOnly: string[], unsupported: array}
	 */
	public static function buildFieldSchema($model) {

		// Collected once per process: schemas derive from property DEFINITIONS, which do not change
		// within a request. Without the memo, listing the tools would run the full collector once
		// per whitelisted entity. refreshCachesBeforeCollect stays off - purging the site cache is
		// the CLI generation run's business, not a side effect of describing an entity.
		static $collected = null;

		if ($collected === null) {
			$generator = new ConfigboxTypeGenerator();
			$generator->refreshCachesBeforeCollect = false;
			$collected = array('generator' => $generator, 'entities' => $generator->collect(ConfigboxTypeGenerator::MODE_BASE));
		}

		$generator = $collected['generator'];
		$entities = $collected['entities'];

		$descriptor = null;
		foreach ($entities as $candidate) {
			if (\Rovexo\CbxCore\Framework\Compat\NewNames::same($candidate['model'], $model)) {
				$descriptor = $candidate;
				break;
			}
		}

		if ($descriptor === null) {
			// A model without a type-generation opt-in (getEntityName() returns ''). No schema can be
			// derived; every field is unsupported by definition. The whitelist should not contain
			// such a model, so say so loudly in the log.
			KLog::log('buildFieldSchema: model "'.get_class($model).'" does not take part in type generation - no write schema available.', 'error');
			return array('properties' => array(), 'required' => array(), 'readOnly' => array(), 'unsupported' => array());
		}

		$schema = $generator->buildWriteSchema($descriptor);

		foreach ($schema['properties'] as $name => &$field) {

			// Rule vocabulary: live, from the rules helper.
			if (isset($field['x-configbox-property-type']) && $field['x-configbox-property-type'] === 'rule') {
				$title = isset($field['title']) ? $field['title'] : $name;
				$field = ConfigboxMcpRulesHelper::getVocabularySchema();
				$field['title'] = $title;
				continue;
			}

			// Reference guidance: name the tool that finds valid ids.
			if (isset($field['x-configbox-references'])) {

				$target = $field['x-configbox-references'];
				$mcpEntity = !empty($target['entity']) ? (string) $target['entity'] : (isset($target['model']) ? self::getEntityNameForModel($target['model']) : '');

				if ($mcpEntity !== '') {
					$sentence = 'References a "'.$mcpEntity.'" record by id; cbx_list_entities with entity "'.$mcpEntity.'" lists the valid ones.';
				}
				else {
					$sentence = 'References another record by id.';
				}

				$existing = isset($field['description']) ? $field['description'] : '';

				// The generator already appended the null-clearing note for optional references;
				// keep it LAST so the guidance reads before the caveat.
				$note = 'Optional: send null to clear it (not 0 — these are real foreign keys).';
				if ($existing !== '' && substr($existing, -strlen($note)) === $note) {
					$field['description'] = trim(substr($existing, 0, -strlen($note))).' '.$sentence.' '.$note;
				}
				else {
					$field['description'] = trim($existing.' '.$sentence);
				}

			}

		}
		unset($field);

		return $schema;
	}


	/**
	 * Builds one JSON Schema field, using the model's own label/tooltip as the description so the
	 * assistant sees the same guidance a human admin does.
	 *
	 * @param string $jsonType
	 * @param string $label
	 * @param string $tooltip
	 * @param string $languageTag Set for the per-language copies of a translatable field.
	 * @return array
	 */
	protected static function describeField($jsonType, $label, $tooltip, $languageTag = '') {

		$parts = array();

		if ($label !== '') {
			$parts[] = $label;
		}
		if ($languageTag !== '') {
			$parts[] = '(' . $languageTag . ')';
		}
		if ($tooltip !== '' && $tooltip !== $label) {
			$parts[] = '— ' . $tooltip;
		}

		$field = array('type' => $jsonType);

		if (count($parts)) {
			$field['description'] = implode(' ', $parts);
		}

		return $field;
	}

	// --------------------------------------------------------------------------------------------
	// The licence
	// --------------------------------------------------------------------------------------------

	/**
	 * Tools that need an add-on besides `ai` (the MCP servers themselves are `ai`, spec §5): the
	 * materials tools are the bill of materials, the partner tools the sales partner portal.
	 */
	const TOOL_ADDONS = array(
		'cbx_resolve_materials'            => 'bom',
		'cbx_check_materials'              => 'bom',
		'cbx_shop_list_customers'          => 'portal',
		'cbx_shop_save_customer'           => 'portal',
		'cbx_shop_set_customer_prices'     => 'portal',
		'cbx_shop_apply_as_sales_partner'  => 'portal',
		// PunchOut and API keys are the `ai` add-on's screens (ConfigboxLicense: punchoutadmin,
		// adminapitokens). Every MCP door is `ai` already; named here so a tool follows its screen.
		'cbx_list_punchout_accounts'       => 'ai',
		'cbx_create_punchout_account'      => 'ai',
		'cbx_new_punchout_secret'          => 'ai',
		'cbx_revoke_punchout_account'      => 'ai',
		'cbx_list_api_keys'                => 'ai',
		'cbx_create_api_key'               => 'ai',
		'cbx_revoke_api_key'               => 'ai',
		'cbx_translation_status'           => 'ai',
		'cbx_translation_setup'            => 'ai',
		'cbx_translation_next'             => 'ai',
		'cbx_translation_submit'           => 'ai',
		'cbx_translation_review'           => 'ai',
		'cbx_translation_switch'           => 'ai',
	);

	/**
	 * @param array[] $tools
	 * @return array[] Without the tools of add-ons the licence lacks
	 */
	public static function filterLicensedTools(array $tools) {
		return array_values(array_filter($tools, function ($tool) {
			$name = isset($tool['name']) ? (string) $tool['name'] : '';
			return !isset(self::TOOL_ADDONS[$name]) || ConfigboxLicense::has(self::TOOL_ADDONS[$name]);
		}));
	}

	/**
	 * The tool error for a tool of an unlicensed add-on, or null. Back-office callers hear about the
	 * licence (code ADDON_REQUIRED, addon, reason); a customer's agent never does - for it the tool is
	 * simply not available in this store.
	 *
	 * @param string $name
	 * @return array|null
	 */
	protected static function getUnlicensedToolRefusal($name) {

		$name = (string) $name;

		if (!isset(self::TOOL_ADDONS[$name]) || ConfigboxLicense::has(self::TOOL_ADDONS[$name])) {
			return null;
		}

		$addon = self::TOOL_ADDONS[$name];

		if (strpos($name, 'cbx_shop_') === 0) {
			return array('error' => 'This tool is not available in this store.', 'code' => 'TOOL_NOT_AVAILABLE');
		}

		return array(
			'error' => ConfigboxLicense::getAddonName($addon).' is not part of this CBX licence. (addon_required: '.$addon.')',
			'code' => 'ADDON_REQUIRED',
			'addon' => $addon,
			'reason' => 'addon_required: '.$addon,
		);
	}

	// --------------------------------------------------------------------------------------------
	// Tool registry
	// --------------------------------------------------------------------------------------------

	/**
	 * The MCP tool list. Read-only in this slice.
	 *
	 * @return array<int, array>
	 */
	public static function getToolDefinitions() {

		// The read enum is grant-aware like the write enums below: a token that reads only orders is
		// shown only the order entities, so the schema never invites a read that will be refused.
		$readable = array();
		foreach (self::getEntities() as $entityName => $info) {
			if (self::hasGrant(self::getScopeForEntity($entityName, ConfigboxApiTokenHelper::LEVEL_VIEW))) {
				$readable[] = $entityName;
			}
		}

		$entityArg = array(
			'type'        => 'string',
			'enum'        => $readable,
			'description' => 'Which entity to act on. Only the entities this connection may read are listed.',
		);

		// Grant-aware AND operation-aware, per tool. Two filters, and both are needed:
		//
		//   the GRANT, so a read token is not shown the admin entities and a catalog token is not
		//   shown the store's configuration - a schema advertising what the caller cannot do invites
		//   a call that will be refused;
		//
		//   the ENTITY'S OWN declared operations, because `writable` is not one permission but three.
		//   `settings` and `store` are singletons: one row, seeded at install, declaring
		//   list/read/update and nothing else. Advertising them under cbx_create_entity offered a
		//   create that ConfigboxEntityApiHelper::assertOperation() then refused - the exact mistake
		//   the grant filter exists to avoid, made one layer down.
		$entityArgFor = function ($operation) {

			$names = array();

			foreach (self::getEntities() as $entityName => $info) {

				if (empty($info['writable']) || !self::hasGrant(self::getScopeForEntity($entityName, ConfigboxApiTokenHelper::LEVEL_MANAGE))) {
					continue;
				}

				if (!in_array($operation, self::getModelForEntity($entityName)->getApiOperations(), true)) {
					continue;
				}

				$names[] = $entityName;

			}

			return array(
				'type'        => 'string',
				'enum'        => $names,
				'description' => 'Which entity to act on. Only the entities this connection may '.$operation.' are listed.',
			);

		};

		// cbx_attach_image's entity argument, on the same two filters plus a third: the entity has
		// to HAVE an image field. Not cosmetic - it is what lets the empty-enum rule below reach this
		// tool. Declared as a plain string it escaped that rule entirely, and a fulfilment connection
		// (orders:manage, and nothing an order owns carries an image) was offered an image tool with
		// nowhere to put one.
		$imageEntityNames = array();

		foreach (self::getEntities() as $entityName => $info) {

			if (empty($info['writable']) || !self::hasGrant(self::getScopeForEntity($entityName, ConfigboxApiTokenHelper::LEVEL_MANAGE))) {
				continue;
			}

			$model = self::getModelForEntity($entityName);

			if (!in_array('update', $model->getApiOperations(), true)) {
				continue;
			}

			if (self::getAttachableFields($model)) {
				$imageEntityNames[] = $entityName;
			}

		}

		$languageArg = array(
			'type'        => 'string',
			'description' => 'Language tag for translated values (e.g. en-GB). Defaults to the store language.',
		);

		$tools = array(

			array(
				'name'        => 'cbx_describe_entity',
				'description' => 'Describe a ConfigBox catalog entity: its fields, their types, which are required, and which of its fields this server cannot represent yet. Call this before listing, reading or writing, so you use real field names instead of guessing.',
				'inputSchema' => array(
					'type'       => 'object',
					'properties' => array('entity' => $entityArg),
					'required'   => array('entity'),
				),
			),

			array(
				'name'        => 'cbx_describe_rules',
				'description' => 'Everything needed to write a conditional rule for one product: the rule vocabulary and its JSON Schema, the comparison operators, worked examples, and every question and answer of that product WITH their ids and titles. Call this before setting a "rules" field - a rule references ids, and a wrong id does not fail, it makes a rule that can never be satisfied and silently hides whatever it governs.',
				'inputSchema' => array(
					'type'       => 'object',
					'properties' => array('product_id' => array('type' => 'integer', 'description' => 'The product whose questions and answers the rule may reference.')),
					'required'   => array('product_id'),
				),
			),

			array(
				'name'        => 'cbx_describe_calculations',
				'description' => 'Everything needed to author a calculation for one product: the three types (formula, matrix, code), the term vocabulary and which term types this install has (including custom ones), the available functions with their parameter counts, the matrix lookup modes, worked examples, and the product\'s questions and existing calculations with ids and titles.',
				'inputSchema' => array(
					'type'       => 'object',
					'properties' => array('product_id' => array('type' => 'integer', 'description' => 'The product the calculation is for - its questions and existing calculations are listed.')),
					'required'   => array('product_id'),
				),
			),

			array(
				'name'        => 'cbx_verify_product',
				'description' => 'Check whether a product you have authored actually works, and report what is wrong with it. Configures a scratch cart position of its own (deleted afterwards - nothing of yours is touched), then reports: which questions are reachable and which a rule currently hides, what can still be selected, what every calculation evaluates to, the price, and a list of findings. CALL IT AFTER WRITING RULES OR CALCULATIONS. Neither fails loudly: a rule with a bad reference silently hides the question it governs, and a broken formula silently returns 0. Findings are "blocker" (the product cannot be bought, or a question can never be seen), "warning" (probably a mistake, possibly deliberate) or "note". It runs ONE configuration, so silence is not proof the product is correct - it is proof these checks found nothing.',
				'inputSchema' => array(
					'type'       => 'object',
					'properties' => array(
						'product_id' => array('type' => 'integer', 'description' => 'The product to check.'),
						'selections' => array(
							'type'                 => 'object',
							'description'          => 'Optional {question id => selection} to configure before checking, so you can verify a state the defaults do not reach - the answer that reveals a conditional question, a width that drives a formula. Omit for the state a customer arrives in.',
							'additionalProperties' => array('type' => 'string'),
						),
					),
					'required'   => array('product_id'),
				),
			),

			array(
				'name'        => 'cbx_resolve_materials',
				'description' => 'The materials list a configuration of a product gives: one line per part with the quantity, the cut, the attributes and WHY the line is there, the rows that did not apply and why, the problems (an undecided grid cell, a part number the catalogue lacks, a calculation that failed, a group promise broken), the configuration code and the weight and cost totals. CALL IT AFTER WRITING OR CHANGING MATERIALS ROWS, the same way cbx_verify_product follows a rule: pass the selections that should trigger a row and the ones that should not. Nothing is stored.',
				'inputSchema' => array(
					'type'       => 'object',
					'properties' => array(
						'product_id' => array('type' => 'integer', 'description' => 'The product whose materials list to resolve.'),
						'selections' => array(
							'type'                 => 'object',
							'description'          => '{question id => selection}: the answer id for a question with answers, the typed value otherwise. Questions left out count as unanswered.',
							'additionalProperties' => array('type' => 'string'),
						),
						'quantity'   => array('type' => 'integer', 'description' => 'How many configured units, default 1. Rounding to whole units or packs happens once, on the total.'),
					),
					'required'   => array('product_id', 'selections'),
				),
			),

			array(
				'name'        => 'cbx_check_materials',
				'description' => 'Runs a product\'s materials checks and reports the findings: its reference configurations run again (each passes, differs, errors or is stale - a difference names the part added, gone or changed), then the list\'s gaps - rows pointing at obsolete or unconfirmed parts, grids with undecided cells, patterns naming no question, answers no row mentions, rows no reference ever uses, and whether the list is ready for orders at all. Call it after a set of changes to a list, and before setting a list ready.',
				'inputSchema' => array(
					'type'       => 'object',
					'properties' => array(
						'product_id' => array('type' => 'integer', 'description' => 'The product whose list to check.'),
					),
					'required'   => array('product_id'),
				),
			),

			array(
				'name'        => 'cbx_export_product',
				'description' => 'Write one or more products, with their pages, questions, answers, calculations, rules and images, into a transfer package on the server. Returns the file path and what went in. Tax classes, customer groups and product lists are NOT carried - they belong to the install, and an import matches them by name.',
				'inputSchema' => array(
					'type'       => 'object',
					'properties' => array(
						'product_ids' => array('type' => 'array', 'items' => array('type' => 'integer'), 'description' => 'Products to export, by id.'),
						'out'         => array('type' => 'string', 'description' => 'Absolute path to write to. Defaults to a timestamped file in the data store.'),
					),
					'required'   => array('product_ids'),
				),
			),

			array(
				'name'        => 'cbx_check_product_package',
				'description' => 'Read a transfer package and report what importing it WOULD do, changing nothing. Findings come graded: "blocker" means it cannot be imported at all, "warning" means a human has to decide (a version mismatch, a reference this site lacks, cart rows that would be deleted), "notice" is information. ALWAYS call this before cbx_import_product_package and show the operator the warnings - the import tool will not proceed past them unless you pass acknowledge_warnings, and that flag is you asserting a human agreed.',
				'inputSchema' => array(
					'type'       => 'object',
					'properties' => array(
						'path'    => array('type' => 'string', 'description' => 'Absolute path of the package on the server.'),
						'mode'    => array('type' => 'string', 'enum' => array('new', 'exact'), 'description' => '"new" adds the products alongside what is here; "exact" replaces the matching products, keeping the package ids and removing records the package lacks.'),
						'new_ids' => array('type' => 'boolean', 'description' => 'For "exact": where an id the package wants belongs to a DIFFERENT product here, import that item under a new id instead of overwriting it. Without this such a clash is a blocker.'),
						'keep_hidden' => array('type' => 'boolean', 'description' => 'Check for an import with keep_hidden - see cbx_import_product_package. Nothing public is overwritten then, so there is less to warn about.'),
					),
					'required'   => array('path'),
				),
			),

			array(
				'name'        => 'cbx_import_product_package',
				'description' => 'Import a transfer package. Blockers always refuse. Warnings refuse UNLESS acknowledge_warnings is true, which means a human has read them and agreed - do not set it to get past a refusal you have not shown anybody. In "exact" mode this DELETES records the package does not contain, and deleting a question deletes saved customer cart rows that refer to it.',
				'inputSchema' => array(
					'type'       => 'object',
					'properties' => array(
						'path'                 => array('type' => 'string', 'description' => 'Absolute path of the package on the server.'),
						'mode'                 => array('type' => 'string', 'enum' => array('new', 'exact'), 'description' => '"new" (the default) adds the products with new ids; "exact" replaces the matching products, keeping the package ids and DELETING records the package lacks. Use the mode the package was checked in.'),
						'new_ids'              => array('type' => 'boolean', 'description' => 'For "exact": give clashing ids new ones rather than overwriting another product\'s records.'),
						'keep_hidden'          => array('type' => 'boolean', 'description' => 'Import the products as work in progress of the product builder on the storefront: visitors do not see them until the administrator releases them there. With "exact", a product that is public here stays as it is and the package goes into its hidden working copy, which replaces it on release. Default false: visitors see what is published in the package at once.'),
						'acknowledge_warnings' => array('type' => 'boolean', 'description' => 'A human has read the warnings from cbx_check_product_package and agreed to them.'),
					),
					'required'   => array('path'),
				),
			),

			array(
				'name'        => 'cbx_list_product_snapshots',
				'description' => 'List the automatic safety copies that exist for one product, newest first. These are written by the back-office authoring assistant before it changes a product that already exists; a package a human exported by hand is not among them. Use it to find what cbx_restore_product_snapshot could put back, and when it was taken.',
				'inputSchema' => array(
					'type'       => 'object',
					'properties' => array(
						'product_id' => array('type' => 'integer', 'description' => 'The product whose snapshots to list.'),
					),
					'required'   => array('product_id'),
				),
			),

			array(
				'name'        => 'cbx_restore_product_snapshot',
				'description' => 'Put a product back as an automatic safety copy left it. THIS IS AN EXACT-MODE IMPORT, so it does not merely undo the last edit: every page, question and answer created since that snapshot was taken is DELETED, and deleting a question deletes saved customer cart rows that refer to it. Say that to the operator in those terms and get their agreement before calling. Warnings refuse the restore unless acknowledge_warnings is true, exactly as for an import.',
				'inputSchema' => array(
					'type'       => 'object',
					'properties' => array(
						'product_id'           => array('type' => 'integer', 'description' => 'The product to restore.'),
						'snapshot'             => array('type' => 'string', 'description' => 'The snapshot file name from cbx_list_product_snapshots. Omit for the newest one.'),
						'acknowledge_warnings' => array('type' => 'boolean', 'description' => 'A human has been told what the restore removes and has agreed.'),
					),
					'required'   => array('product_id'),
				),
			),

			array(
				'name'        => 'cbx_get_calculation',
				'description' => 'Read one calculation - its parent row and its body (formula terms, matrix axes and cells, or code) in the same form cbx_set_calculation accepts, so it can be read, edited and sent back.',
				'inputSchema' => array(
					'type'       => 'object',
					'properties' => array('calculation_id' => array('type' => 'integer', 'description' => 'The calculation to read (an id from cbx_describe_calculations).')),
					'required'   => array('calculation_id'),
				),
			),

			array(
				'name'        => 'cbx_search_products',
				'description' => 'Find products by what they are or offer - a name, an SKU, a material, an option, the words a customer would use - through the store\'s own catalog search (the site search the storefront uses, with whatever fields and option properties the store indexed), in every language the store has. Unpublished products are included by default, matched on their name and SKU, since the search index holds only published ones. Returns ranked {id, title, sku, published, score, matchedBy}; read one with cbx_get_entity (entity "product"). Use it instead of paging cbx_list_entities when you know roughly what you are looking for.',
				'inputSchema' => array(
					'type'       => 'object',
					'properties' => array(
						'query'               => array('type' => 'string', 'minLength' => 1, 'description' => 'What to look for. Several words are alternatives; products matching more of them rank first.'),
						'limit'               => array('type' => 'integer', 'minimum' => 1, 'maximum' => 50, 'default' => 20, 'description' => 'How many products to return at most.'),
						'include_unpublished' => array('type' => 'boolean', 'default' => true, 'description' => 'Also match unpublished products by name and SKU.'),
						'language'            => $languageArg,
					),
					'required'   => array('query'),
				),
			),

			array(
				'name'        => 'cbx_list_entities',
				'description' => 'List records of one entity (products, questions, orders, customers, settings - any entity this connection may read), a page at a time. Returns the columns the admin listing shows plus the total, so offset and limit can page through all of them. Use filters to narrow the set; cbx_describe_entity reports the filter names and every field. Read-only.',
				'inputSchema' => array(
					'type'       => 'object',
					'properties' => array(
						'entity'   => $entityArg,
						'filters'  => array(
							'type'                 => 'object',
							'description'          => 'Filter name => value, as reported by cbx_describe_entity.',
							'additionalProperties' => true,
						),
						'limit'    => array(
							'type'        => 'integer',
							'minimum'     => 1,
							'maximum'     => self::MAX_LIST_LIMIT,
							'default'     => self::DEFAULT_LIST_LIMIT,
							'description' => 'Maximum rows to return (capped at ' . self::MAX_LIST_LIMIT . ').',
						),
						'offset'   => array(
							'type'        => 'integer',
							'minimum'     => 0,
							'default'     => 0,
							'description' => 'Rows to skip, for paging.',
						),
						'language' => $languageArg,
					),
					'required'   => array('entity'),
				),
			),

			array(
				'name'        => 'cbx_get_entity',
				'description' => 'Read one record of an entity by id, with every field this server can represent - translatable fields once per active language (title_en_GB, title_de_DE, ...). Use it before cbx_update_entity to see the current values, and cbx_describe_entity to learn what each field means. Read-only.',
				'inputSchema' => array(
					'type'       => 'object',
					'properties' => array(
						'entity'   => $entityArg,
						'id'       => array('type' => 'integer', 'minimum' => 1, 'description' => 'The record id.'),
						'language' => $languageArg,
					),
					'required'   => array('entity', 'id'),
				),
			),

		);

		$tools[] = array(
			'name'        => 'cbx_set_calculation',
			'description' => 'Replace a calculation\'s body. Give exactly one of "formula", "code" or "matrix", '
				. 'matching the calculation\'s own type (create the parent first with cbx_create_entity on the '
				. '"calculation" entity). Call cbx_describe_calculations first for the vocabulary and the ids you '
				. 'may reference. WARNING: a "code" calculation is PHP that the engine evaluates on every price '
				. 'calculation for that product. Treat writing one as running code on the site.',
			'inputSchema' => array(
				'type'       => 'object',
				'properties' => array(
					'calculation_id' => array('type' => 'integer', 'description' => 'The calculation whose body to set. Create the calculation record first (entity "calculation") and pass its id.'),
					'formula'        => array('type' => 'object', 'description' => '{"terms": [ … ]} — see cbx_describe_calculations.'),
					'matrix'         => array('type' => 'object', 'description' => '{rows, columns, lookup, cells[]} — axes are a question or a calculation; cell coordinates are numbers compared against what that axis evaluates to.'),
					'code'           => array('type' => 'object', 'description' => '{"code": "<php>", "questions": {"a": <id>, "b": …}} — the A-D placeholders the code refers to.'),
				),
				'required'   => array('calculation_id'),
			),
		);

		$fieldsArg = array(
			'type'                 => 'object',
			'additionalProperties' => true,
			'description'          => 'Field name => value. Use the EXACT names cbx_describe_entity reports — translatable fields are one field per language, keyed like "title_en_GB", and a plain "title" is not a field and will be ignored.',
		);

		$tools[] = array(
			'name'        => 'cbx_create_entity',
			'description' => 'Create a new record of a ConfigBox catalog entity. Call cbx_describe_entity first and supply at least its "required" fields — the model validates and will reject an incomplete record with the same messages a human admin would see.',
			'inputSchema' => array(
				'type'       => 'object',
				'properties' => array(
					'entity' => $entityArgFor('create'),
					'fields' => $fieldsArg,
				),
				'required'   => array('entity', 'fields'),
			),
		);

		$tools[] = array(
			'name'        => 'cbx_update_entity',
			'description' => 'Change an existing record of an entity. Send ONLY the fields you want to change - everything else keeps its current value. The model validates the result like an admin save and refuses it with the same messages; the answer is the record as stored. A translatable field is written per language (title_en_GB).',
			'inputSchema' => array(
				'type'       => 'object',
				'properties' => array(
					'entity' => $entityArgFor('update'),
					'id'     => array('type' => 'integer', 'minimum' => 1, 'description' => 'The record to change.'),
					'fields' => $fieldsArg,
					'confirm_compliance_change' => array('type' => 'boolean', 'description' => 'Only for entity "settings", when the change switches a legal or tax feature on or off (Settings › Legal and tax: legal checkout, withdrawal button, VAT-free EU business sales, One-Stop Shop, tax exemptions, invoices, e-invoices, cookie consent, staff activity, consent before the AI chat). True asserts that the administrator said yes to exactly this change in the conversation - never set it to get past a refusal nobody saw. A feature required by law for the store\'s country cannot be turned off this way at all.'),
				),
				'required'   => array('entity', 'id', 'fields'),
			),
		);

		$tools[] = array(
			'name'        => 'cbx_delete_entity',
			'description' => 'Delete one record by id. Refused, with an explanation, if other records still reference it. Deletes one record per call — there is no bulk delete on purpose.',
			'inputSchema' => array(
				'type'       => 'object',
				'properties' => array(
					'entity' => $entityArgFor('delete'),
					'id'     => array('type' => 'integer', 'minimum' => 1, 'description' => 'The record to delete.'),
				),
				'required'   => array('entity', 'id'),
			),
		);

		$tools[] = array(
			'name'        => 'cbx_delete_product_deep',
			'description' => 'Delete a product AND everything under it: its configurator pages, their questions, those questions\' answers, its detail panes, example configurations, and the calculations that belong to it — plus their translations and uploaded files. Refused, with the reason, if anything OUTSIDE the product still needs one of those records; a calculation belonging to no product, and one another product uses, are both left alone. Cannot be undone. Call with dry_run first to see what would go.',
			'inputSchema' => array(
				'type'       => 'object',
				'properties' => array(
					'id'      => array('type' => 'integer', 'minimum' => 1, 'description' => 'The product to delete.'),
					'dry_run' => array('type' => 'boolean', 'description' => 'Report what would be deleted and anything blocking it, and change nothing. Default false.'),
				),
				'required'   => array('id'),
			),
		);

		$tools[] = array(
			'name'        => 'cbx_describe_install',
			'description' => 'What this ConfigBox install IS: version, host platform, active languages, pending database migrations, table charset conformance, orphaned translation rows, internal system variables, and whether the store is customized. Read-only. Call this before proposing any admin operation, so the proposal is about THIS install rather than about ConfigBox in general.',
			'inputSchema' => array('type' => 'object', 'properties' => new stdClass()),
		);

		$tools[] = array(
			'name'        => 'cbx_attach_image',
			'description' => 'Put an image on a record from a URL - a product\'s picture, an answer\'s option image or picker image, whatever image field the entity has. The server downloads it, checks what the BYTES really are, and then checks that against the TARGET FIELD\'S OWN allowed file types, MIME types and size - the same lists an administrator\'s upload to that field is held to, and they differ per field (most image fields take jpg, gif, bmp and png but no webp; the product gallery takes webp; svg is never taken here). Nothing is stored if it does not fit, and the refusal names what the field takes. If it fits, it is stored exactly as an upload would be, resizes and all. Call cbx_describe_entity to see which fields an entity has of type image or file. A record that cannot exist without its file - a picture of the product gallery, entity product-media - is CREATED by this call: leave "id" out and give its other values in "fields". An answer\'s "warning" says that the field is stored but does not show on this record, and what it would need. The URL must be reachable from the store\'s server and on the public internet; some stores narrow that to an approved list of hosts.',
			'inputSchema' => array(
				'type'       => 'object',
				'properties' => array(
					'entity' => array(
						'type'        => 'string',
						'enum'        => $imageEntityNames,
						'description' => 'The entity holding the record, e.g. "product" or "answer". Only the entities this connection may write that have an image field are listed.',
					),
					'id'     => array('type' => 'integer', 'description' => 'The record to put the image on. Leave it out to create the record together with its image.'),
					'field'  => array('type' => 'string', 'description' => 'The image or file field, e.g. "prod_image", "option_picker_image", or "file" of product-media.'),
					'fields' => array('type' => 'object', 'description' => 'Only without "id": the other fields of the record to create, as cbx_create_entity takes them, e.g. {"product_id": 12, "media_type": "image"}.'),
					'url'    => array('type' => 'string', 'description' => 'Where to fetch the image from. http or https, a public address.'),
				),
				'required'   => array('entity', 'field', 'url'),
			),
		);

		$tools[] = array(
			'name'        => 'cbx_describe_authoring',
			'description' => 'READ THIS FIRST WHEN YOU ARE GOING TO BUILD OR EDIT A PRODUCT. One call that answers what six cbx_describe_entity calls would: the order records have to be created in, the exact parent field each level needs, what is required on each, which fields are translatable and how their keys are spelled on this install, and the traps that make catalog authoring fail SILENTLY rather than loudly. Generated from this install own property definitions, so it cannot drift from what a write will actually accept. Call cbx_describe_entity afterwards only for an entity you need the full field list of.',
			'inputSchema' => array('type' => 'object', 'properties' => new stdClass()),
		);

		$tools[] = array(
			'name'        => 'cbx_describe_customization',
			'description' => 'What this store has been customized with: custom question types (and which of them describe their own selection format to a client), custom rule conditions, custom calculation terms, added model fields, view/template/system overrides, observers, its own migration track. Read-only. Call this EARLY: a customized store can behave in ways stock guidance does not cover, and a custom question type may store a JSON object where a stock one stores an answer id.',
			'inputSchema' => array('type' => 'object', 'properties' => new stdClass()),
		);

		// The admin operations, one tool each, from the catalogue that defines them. An umbrella
		// "run operation" tool was tried first and retired within a day: with one tool for seven
		// actions the listing could not be filtered per operation, the host could not tell a cache
		// clear from a migration unblock for confirmation purposes, and the scope check had to be
		// re-done inside the tool. One tool per operation gives each its own scope and annotations.
		foreach (ConfigboxMcpAdminHelper::getOperations() as $operation => $definition) {

			$tools[] = array(
				'name'        => ConfigboxMcpAdminHelper::toolNameFor($operation),
				'description' => $definition['summary'],
				'inputSchema' => array(
					'type'       => 'object',
					'properties' => $definition['parameters'] ? $definition['parameters'] : new stdClass(),
					'required'   => $definition['required'],
				),
			);

		}

		foreach (ConfigboxMcpBackOfficeHelper::getTools() as $toolName => $definition) {

			$tools[] = array(
				'name'        => $toolName,
				'description' => $definition['description'],
				'inputSchema' => array(
					'type'       => 'object',
					'properties' => $definition['parameters'] ? $definition['parameters'] : new stdClass(),
					'required'   => $definition['required'],
				),
			);

		}

		// The storefront tools. Declared unconditionally like everything else; the grant filter below
		// keeps them out of a back-office token's listing (it lacks storefront scopes) and keeps the
		// back-office tools out of a storefront token's.
		foreach (ConfigboxStorefrontMcpHelper::getToolDefinitions() as $storefrontTool) {
			$tools[] = $storefrontTool;
		}

		// ONE filter, from the ONE table. Every tool above is declared unconditionally and then
		// withheld here if the grant does not carry its scope - rather than each tool being appended
		// inside its own `if`. The difference matters: conditional appends drift from executeTool()'s
		// checks silently, whereas this cannot, because both read getToolScopes().
		return self::filterToolsByGrant($tools);
	}

	/**
	 * Keeps the tools this run's grant actually allows, and asserts every tool declares a scope.
	 *
	 * @param array[] $tools
	 * @return array[]
	 * @throws Exception If a tool is missing from getToolScopes().
	 */
	protected static function filterToolsByGrant(array $tools) {

		$allowed     = array();
		$annotations = self::getToolAnnotations();
		$outputSchemas = ConfigboxMcpOutputSchemas::getSchemas();

		foreach ($tools as $tool) {

			// Not a filter but a self-check: an undeclared tool throws here, at tools/list, instead of
			// being advertised and then refused at call time. getScopeForTool() is what throws.
			if (!self::hasGrant(self::getScopeForTool($tool['name']))) {
				continue;
			}

			// Annotations are applied here, to every tool that passes, rather than declared inline
			// on each definition: one map, one place a tool can be missing from - and it is missing
			// loudly, because a host that gets no hints treats every call as potentially destructive.
			if (!isset($annotations[$tool['name']])) {
				throw new Exception('Tool "' . $tool['name'] . '" has no annotations. This is a ConfigBox bug - every tool must appear in ConfigboxMcpHelper::getToolAnnotations().');
			}

			// A generic entity tool whose entity enum came out EMPTY is one this grant opens and can
			// use on nothing - orders:manage, say, opens cbx_update_entity while every order entity is
			// read-only. Advertising it would be honest and useless; withholding it is clearer. The
			// call-by-name path still answers correctly (a per-entity refusal), so nothing is hidden
			// that the listing filter does not already imply.
			// (`properties` is a stdClass on the argument-less tools, so it has to be an array before
			// it is indexed - indexing the object is a fatal, and it took the whole listing down.)
			$properties = $tool['inputSchema']['properties'];

			if (is_array($properties) && isset($properties['entity']['enum']) && !$properties['entity']['enum']) {
				continue;
			}

			$tool['annotations'] = $annotations[$tool['name']];

			// What the answer looks like, from one map like the annotations. The storefront tools carry
			// theirs on their own definitions, so a tool already holding one keeps it.
			if (!isset($tool['outputSchema']) && isset($outputSchemas[$tool['name']])) {
				$tool['outputSchema'] = $outputSchemas[$tool['name']];
			}

			$allowed[]           = $tool;

		}

		return $allowed;

	}

	// --------------------------------------------------------------------------------------------
	// Tool execution (runs in the per-call child process)
	// --------------------------------------------------------------------------------------------

	/**
	 * Executes one tool and returns its structured result.
	 *
	 * Kenedo must be initialised before this is called. Throws on bad input; the caller turns that
	 * into an MCP tool error (isError) rather than a JSON-RPC protocol error, because a tool
	 * rejecting its arguments is a normal outcome the model should see and correct.
	 *
	 * @param string $name Tool name.
	 * @param array  $args Tool arguments.
	 * @return array Structured result, JSON-encodable.
	 * @throws Exception On unknown tool or invalid arguments.
	 */
	public static function executeTool($name, array $args) {

		// THE gate. Before the switch, so it covers every tool including ones added later, and so a
		// tool the caller learned about elsewhere (a doc, another install, a guess) is refused here
		// rather than only being absent from tools/list.
		// A customer's own agent first meets what its person lets it do (ConfigboxAgentPermission) -
		// refused in words it can pass on, and recorded as refused in the agent activity.
		ConfigboxAgentPermission::assertToolAllowed($name);
		self::assertToolScope($name);

		// The licence's add-ons, here too: the transports answer with the structured refusal before they
		// get this far (callTool()), but the back-office panel and the agent commerce protocols call
		// this directly - and a tool of an add-on the licence lacks is refused on every path alike.
		$unlicensed = self::getUnlicensedToolRefusal($name);
		if ($unlicensed !== null) {
			throw new Exception($unlicensed['error']);
		}

		// The audit line. A token records only when it was last used; this is the answer to "which
		// token changed the tax rate". One line per call into configbox_authorization.log (KLog's
		// existing category for who-was-allowed-what), never the arguments - those can carry a
		// customer's address.
		KLog::log('tools/call ' . $name . ' by ' . self::$caller . ' [' . implode(',', self::getGrantedScopes()) . ']', 'authorization');

		switch ($name) {

			case 'cbx_describe_entity':
				return self::toolDescribeEntity($args);

			case 'cbx_export_product':
				return self::toolExportProduct($args);

			case 'cbx_list_product_snapshots':
				return array('snapshots' => ConfigboxProductSnapshotHelper::listForProduct((int) ($args['product_id'] ?? 0)));

			case 'cbx_restore_product_snapshot':
				return self::toolRestoreProductSnapshot($args);

			case 'cbx_check_product_package':
				return self::toolCheckProductPackage($args);

			case 'cbx_import_product_package':
				return self::toolImportProductPackage($args);

			case 'cbx_describe_rules':
				return self::toolDescribeRules($args);

			case 'cbx_describe_calculations':
				return self::toolDescribeCalculations($args);

			case 'cbx_verify_product':
				return self::toolVerifyProduct($args);

			case 'cbx_resolve_materials':
				return self::toolResolveMaterials($args);

			case 'cbx_check_materials':
				return self::toolCheckMaterials($args);

			case 'cbx_get_calculation':
				return self::toolGetCalculation($args);

			case 'cbx_set_calculation':
				return self::toolSetCalculation($args);

			case 'cbx_search_products':
				return self::toolSearchProducts($args);

			case 'cbx_list_entities':
				return self::toolListEntities($args);

			case 'cbx_get_entity':
				return self::toolGetEntity($args);

			case 'cbx_create_entity':
				return self::toolCreateEntity($args);

			case 'cbx_update_entity':
				return self::toolUpdateEntity($args);

			case 'cbx_delete_entity':
				return self::toolDeleteEntity($args);

			case 'cbx_delete_product_deep':
				return self::toolDeleteProductDeep($args);

			case 'cbx_describe_install':
				return ConfigboxMcpAdminHelper::describeInstall();

			case 'cbx_attach_image':
				return self::toolAttachImage($args);

			case 'cbx_describe_authoring':
				return self::toolDescribeAuthoring();

			case 'cbx_describe_customization':
				return ConfigboxMcpAdminHelper::describeCustomization();

			default:

				// The admin operations are one tool each, named for the operation. The catalogue is
				// consulted rather than the name pattern, so a made-up "cbx_drop_database" is refused
				// as unknown rather than reaching the operation runner.
				$operation = ConfigboxMcpAdminHelper::operationForToolName($name);

				if ($operation !== null) {
					return ConfigboxMcpAdminHelper::run($operation, $args);
				}

				if (ConfigboxMcpBackOfficeHelper::isTool($name)) {
					return ConfigboxMcpBackOfficeHelper::run($name, $args);
				}

				// The storefront tools - shopping as a customer. assertToolScope() already checked
				// the token holds the storefront scope; the bound-customer check is inside run().
				if (ConfigboxStorefrontMcpHelper::isStorefrontTool($name)) {
					// What leaves the store says what a stored file is, never where it lies on the server.
					return ConfigboxStorefrontMcpHelper::run($name, $args);
				}

				$given = is_scalar($name) ? (string) $name : gettype($name);
				throw new Exception('Unknown tool "' . $given . '".');
		}
	}

	/**
	 * @param array $args
	 * @return array
	 * @throws Exception
	 */
	protected static function toolAttachImage(array $args) {

		$entity = (string) ($args['entity'] ?? '');
		$id     = (int) ($args['id'] ?? 0);
		$field  = (string) ($args['field'] ?? '');
		$url    = (string) ($args['url'] ?? '');

		self::assertAttachTarget($args);

		if ($field === '' || $url === '') {
			throw new Exception('Arguments "field" and "url" are both required.');
		}

		// The field is checked BEFORE the fetch: naming a field that does not exist should not cost a
		// download.
		$model = self::getImageFieldModel($entity, $field);

		$file = ConfigboxImageFetchHelper::fetch($url);

		return self::storeFileOnRecord($model, $entity, $id, $field, $file, self::getFieldsToCreate($args));

	}

	/**
	 * The fields of an entity a file can be put on: images, and files whose definition says which types it takes.
	 *
	 * A file field without a list of MIME types is left out: nothing would be checked. That is the connector's PHP
	 * file, for one. A property type of the store's own counts when it extends one of the two.
	 *
	 * @param KenedoModel $model
	 * @return array<string, KenedoProperty>
	 */
	public static function getAttachableFields($model) {

		$fields = array();

		foreach ($model->getProperties() as $name => $property) {

			$isCheckedFile = $property instanceof KenedoPropertyFile
				&& $property->getPropertyDefinition('allowedExtensions')
				&& $property->getPropertyDefinition('allowedMimeTypes');

			if ($property instanceof KenedoPropertyImage || $isCheckedFile) {
				$fields[$name] = $property;
			}

		}

		return $fields;

	}

	/**
	 * Every field this connection may put a file on, over all entities.
	 *
	 * @return KenedoProperty[]
	 */
	public static function getAllAttachableFields() {

		$fields = array();

		foreach (self::getEntities() as $entity => $info) {

			if (empty($info['writable']) || !self::hasGrant(self::getScopeForEntity($entity, ConfigboxApiTokenHelper::LEVEL_MANAGE))) {
				continue;
			}

			$model = self::getModelForEntity($entity);

			if (in_array('update', $model->getApiOperations(), true)) {
				$fields = array_merge($fields, array_values(self::getAttachableFields($model)));
			}

		}

		return $fields;

	}

	/**
	 * An id, or the fields of a record to create - never both, and never neither.
	 *
	 * @param array $args
	 * @return void
	 * @throws Exception
	 */
	protected static function assertAttachTarget(array $args) {

		$hasId = isset($args['id']) && $args['id'] !== '';
		$hasFields = !empty($args['fields']);

		if ($hasId && $hasFields) {
			throw new Exception('Give "id" for a record that exists, or "fields" for one to create, not both. Other fields of an existing record change with cbx_update_entity.');
		}

		if ($hasFields && !is_array($args['fields'])) {
			throw new Exception('Argument "fields" must be an object.');
		}

		if (!$hasFields && (!$hasId || (int) $args['id'] <= 0)) {
			throw new Exception('Argument "id" must be a positive integer - or leave it out and give the "fields" of a record to create with this file.');
		}

	}

	/**
	 * @param array $args
	 * @return array|null The fields of the record to create, null for a record that exists
	 */
	protected static function getFieldsToCreate(array $args) {
		return !empty($args['fields']) ? (array) $args['fields'] : null;
	}

	/**
	 * Puts a file that is ALREADY ON THIS SERVER on a record - the upload half of what
	 * cbx_attach_image does for a URL, for a surface that has a file rather than an address.
	 *
	 * The same gate, not a second one: the scope check and the audit line executeTool() applies to
	 * cbx_attach_image, the same field check, the same allow lists and the same store. Only where the
	 * bytes came from differs.
	 *
	 * @param string $entity
	 * @param int    $id
	 * @param string $field
	 * @param array  $file From ConfigboxImageFetchHelper::inspect(). Its tmp_name is DELETED afterwards,
	 *                     whatever happens - pass a copy of anything that has to survive.
	 * @param string $doneBy Who asked, for the audit line
	 * @param array|null $fieldsToCreate The other fields of a record to create with the file; $id is 0 then
	 * @return array
	 * @throws Exception
	 */
	public static function attachImageFile($entity, $id, $field, array $file, $doneBy, $fieldsToCreate = null) {

		try {

			self::assertToolScope('cbx_attach_image');

			KLog::log('tools/call cbx_attach_image (file) by ' . self::$caller . ' for ' . $doneBy . ' [' . implode(',', self::getGrantedScopes()) . ']', 'authorization');

			self::assertAttachTarget(array('id' => $id ? $id : '', 'fields' => $fieldsToCreate));

			if ((string) $field === '') {
				throw new Exception('Argument "field" is required.');
			}

			$model = self::getImageFieldModel((string) $entity, (string) $field);

		}
		catch (Exception $e) {

			if (!empty($file['tmp_name']) && is_file($file['tmp_name'])) {
				@unlink($file['tmp_name']);
			}

			throw $e;

		}

		return self::storeFileOnRecord($model, (string) $entity, (int) $id, (string) $field, $file, $fieldsToCreate);

	}

	/**
	 * The model for an entity whose `$field` is an image or file field this connection may write.
	 *
	 * @param string $entity
	 * @param string $field
	 * @return KenedoModel
	 * @throws Exception naming the entity's real image fields when the field is not one
	 */
	protected static function getImageFieldModel($entity, $field) {

		// The `true` is the authorization: getModelForEntity() checks the entity is writable through
		// this server AND that the connection carries that entity's own area at write level. The tool
		// is opened by ANY write scope; this is where "any" becomes "this one".
		$model = self::getModelForEntity($entity, true);

		$fields = self::getAttachableFields($model);

		if (!isset($fields[$field])) {

			throw new Exception('"'.$field.'" is not an image or file field on "'.$entity.'". '
				.($fields ? 'Its image and file fields are: '.implode(', ', array_keys($fields)).'.' : 'That entity has none at all.'));

		}

		return $model;

	}

	/**
	 * Checks a file against the field's own allow lists and stores it through the upload seam.
	 *
	 * @param KenedoModel $model From getImageFieldModel()
	 * @param string $entity
	 * @param int    $id
	 * @param string $field
	 * @param array  $file From ConfigboxImageFetchHelper::inspect(); its tmp_name is deleted afterwards
	 * @param array|null $fieldsToCreate The other fields of a record to create; null to change record $id
	 * @return array
	 * @throws Exception
	 */
	protected static function storeFileOnRecord($model, $entity, $id, $field, array $file, $fieldsToCreate = null) {

		$properties = $model->getProperties();

		try {

			// THE FIELD'S OWN LISTS, BEFORE THE STORE. The store would refuse a file the field does not
			// take too, but only after moving it into place, and in a validation message about a MIME
			// type. This refuses first and says what the field takes.
			ConfigboxImageFetchHelper::assertFitsProperty($properties[$field], $file);

			// THE SAME SEAM AN UPLOAD USES. KenedoPropertyImage::store() reads $this->file, moves it
			// into the field's own directory, makes the configured mutations and updates the filename
			// column - so setting it and storing gets the resizes, the naming rules and the removal of
			// the replaced file for free, instead of a second implementation of all three.
			$properties[$field]->file = array(
				'tmp_name' => $file['tmp_name'],
				'name'     => $file['name'],
				'size'     => $file['size'],
				'error'    => 0,
			);

			// An EMPTY field list on purpose: updateForModel() merges what it is given onto the stored
			// record, so nothing else about the record changes. The image arrives through the property
			// object above, not through the data.
			$record = ($fieldsToCreate === null)
				? ConfigboxEntityApiHelper::updateForModel($model, $entity, $id, array())
				: ConfigboxEntityApiHelper::createForModel($model, $entity, $fieldsToCreate);

		}
		finally {

			// Set back whatever happened, or the next store of this model in the same process would
			// write the same image again - the model instance and its properties outlive this call.
			$properties[$field]->file = null;

			if (is_file($file['tmp_name'])) {
				@unlink($file['tmp_name']);
			}

		}

		if ($fieldsToCreate !== null) {
			$id = (int) $record[$model->getTableKey()];
		}

		$answer = array(
			'entity'  => $entity,
			'id'      => $id,
			'created' => ($fieldsToCreate !== null),
			'field'   => $field,
			// project() answers with an ARRAY - the same shape cbx_create_entity's caller indexes for
			// the new id. Reading it as an object came back empty and said nothing was stored when the
			// file was on disk all along.
			'stored'  => isset($record[$field]) ? $record[$field] : '',
			'type'    => $file['type'],
			'bytes'   => $file['size'],
			'width'   => $file['width'],
			'height'  => $file['height'],
			'note'    => 'Stored as an upload would be, including any resized versions the field is configured to make.',
		);

		// Stored, and seen by nobody: a picker image on a question that shows no pictures. Said, not refused -
		// the question may get that type next.
		$stored = $model->getRecord($id);

		if ($stored && !$properties[$field]->applies($stored)) {
			$answer['warning'] = 'The file is stored, but the field is not in use on this record. It needs: '.self::describeAppliesWhen($properties[$field]).'.';
		}

		return $answer;

	}

	/**
	 * @param KenedoProperty $property
	 * @return string What its appliesWhen asks for, "question_type = images"
	 */
	protected static function describeAppliesWhen($property) {

		$conditions = array();

		foreach ((array) $property->getPropertyDefinition('appliesWhen', array()) as $name => $values) {
			$conditions[] = $name.' = '.implode(' or ', array_map('strval', (array) $values));
		}

		return implode(', ', $conditions);

	}

	protected static function toolDescribeAuthoring() {

		// The chain, as the schema actually spells it. Hand-listing the parent keys here would be a
		// second definition of the shape and would drift; every one of these is checked against the
		// entity's own property definitions below and dropped if it stops existing.
		$chain = array(
			array('entity' => 'product',  'parent' => null,          'note' => 'The root. Everything else hangs off one.'),
			array('entity' => 'page',     'parent' => 'product_id',   'note' => 'A configurator step. A product with no page cannot be configured.'),
			array('entity' => 'question', 'parent' => 'page_id',      'note' => 'What the customer is asked. Its "question_type" decides whether it takes answers or free input - cbx_describe_customization lists the types this install has.'),
			array('entity' => 'answer',   'parent' => 'question_id',  'note' => 'One option of an answer-based question, and where that option\'s price lives.'),
			array('entity' => 'calculation', 'parent' => 'product_id', 'note' => 'Prices what an answer cannot: attach it to a question\'s "calcmodel". The parent row is created here; its BODY - formula, matrix or code - is written with cbx_set_calculation.'),
			// The materials list, after the product is built: it names the product's questions and
			// answers, so those come first.
			array('entity' => 'part',                    'parent' => null,          'note' => 'A part in the catalogue, keyed by "part_number" - what production orders or picks. One you create is "provisional" until the store\'s ERP import delivers the same number. Use the numbers the admin gives you; never invent them.'),
			array('entity' => 'materials-kit',           'parent' => null,          'note' => 'A named bundle of parts shared across products. Its parts are materials-kit-item rows (kit_id, part_id, quantity).'),
			array('entity' => 'materials-group',         'parent' => 'product_id',  'note' => 'Rows under one shared condition ("rules"), with an optional promise: "expect" exactly_one or at_least_one of its rows applies.'),
			array('entity' => 'materials-row',           'parent' => 'product_id',  'note' => 'WHICH PART (kind part|choice|pattern|kit, or a custom kind this install ships - cbx_describe_customization lists them with their settings), HOW MUCH (quantity, a calculation, or a cut), WHEN ("rules", like a question\'s rule). Every row whose condition holds applies. A choice row carries its grid in "choices"; a pattern row fills placeholders from answers\' SKUs; a custom kind takes its settings as fields named ksetting_<kind>_<setting>.'),
			array('entity' => 'materials-row-attribute', 'parent' => 'bom_item_id', 'note' => 'A value the row\'s lines carry to production: a fixed text, the chosen answer\'s SKU, what the customer typed, or a calculation.'),
			array('entity' => 'materials-reference',     'parent' => 'product_id',  'note' => 'A saved configuration ("selections": question id => selection) with the materials it should give. Re-run after every change; the regression check. Save one per configuration that matters.'),
		);

		$languages = KenedoLanguageHelper::getActiveLanguageTags();
		$steps = array();

		foreach ($chain as $step) {

			$entity = $step['entity'];

			// An entity this connection cannot write is not part of a build it could do.
			if (!isset(self::getEntities()[$entity])) {
				continue;
			}

			$model = self::getModelForEntity($entity);
			$schema = self::buildFieldSchema($model);

			$translatable = array();

			foreach ($schema['properties'] as $field => $definition) {
				// The generator's own flag name, not a guess: x-configbox-translatable is what
				// buildWriteSchema() stamps, and reading the wrong key reported nothing as
				// translatable on a bilingual install - which is exactly the mistake this tool
				// exists to stop a caller making.
				if (!empty($definition['x-configbox-translatable'])) {
					$translatable[] = $field;
				}
			}

			// Only report a parent key the schema really has - the one guard against this list saying
			// something the writes then refuse.
			$parent = ($step['parent'] !== null && isset($schema['properties'][$step['parent']])) ? $step['parent'] : null;

			$steps[] = array(
				'entity'       => $entity,
				'label'        => self::getEntities()[$entity]['label'],
				'parentField'  => $parent,
				'writable'     => !empty(self::getEntities()[$entity]['writable'])
					&& self::hasGrant(self::getScopeForEntity($entity, ConfigboxApiTokenHelper::LEVEL_MANAGE)),
				'required'     => $schema['required'],
				'translatable' => $translatable,
				'note'         => $step['note'],
			);

		}

		return array(

			'order' => $steps,

			'languages' => array(
				'active' => $languages,
				'note'   => count($languages) > 1
					? 'This install is multilingual. A translatable field appears once per language, keyed as "<field>_<tag>" with the tag exactly as listed. Only the default language is required where a field is - fill in every one if you can, or the storefront shows the main language\'s text in the languages you skipped.'
					: 'One language. A translatable field is still keyed "<field>_<tag>" with the tag as listed, not by its bare name.',
			),

			'vocabularies' => array(
				'rules'        => 'cbx_describe_rules(product_id) - which questions and fields a condition on THIS product may name, and the operators each field takes. Rules are written to a question\'s or answer\'s "rules" field in the nested form it describes.',
				'calculations' => 'cbx_describe_calculations(product_id) - the terms a formula may use and the fields each question exposes to one.',
				'types'        => 'cbx_describe_customization() - the question types, condition types and calc term types THIS install has, stock and custom.',
				'materials'    => 'cbx_resolve_materials(product_id, selections) - the list a configuration gives, every line with its reason, every problem. cbx_check_materials(product_id) - the reference configurations re-run and the list\'s gaps. Call both after writing rows, as cbx_verify_product follows a rule.',
			),

			// The failure modes that make catalog authoring different from ordinary CRUD. Every one of
			// these has been watched happen.
			'traps' => array(
				'A rule that can never hold does not throw - it evaluates to false and silently HIDES the question it governs. Nothing reports it.',
				'A formula that reads an empty field returns 0, and 0 is a legal price. A product can be complete, buyable and free by accident.',
				'A required question with no selectable answer blocks checkout without saying so on any screen you would think to look at.',
				'A materials row with a condition that never holds, a grid cell nobody decided, or a pattern giving a part number the catalogue lacks does not throw either - the order gets a problem line, or nothing. cbx_resolve_materials with both sides of every condition is how you see it first.',
				'So call cbx_verify_product after writing a rule or a calculation, and use its "selections" argument to check BOTH sides of a rule - once with the answer that should reveal the question, once with one that should hide it.',
			),

			'afterwards' => 'cbx_verify_product(product_id) configures the product as a fresh visitor would and reports what is reachable, what is selectable, what every calculation evaluates to, and findings graded blocker / warning / note. It changes nothing.',

		);

	}

	protected static function toolDescribeEntity(array $args) {

		$entity   = isset($args['entity']) ? $args['entity'] : null;
		$model    = self::getModelForEntity($entity);
		$entities = self::getEntities();
		$schema   = self::buildFieldSchema($model);

		$listingFields = array();
		foreach ($model->getPropertiesForListing() as $property) {
			// Same rule as ConfigboxEntityApiHelper::getManyForModel(): render-only columns are not fields.
			if ($property->getStorageKind() === 'layout') {
				continue;
			}
			$listingFields[] = $property->propertyName;
		}

		return array(
			'entity'        => $entity,
			'label'         => $entities[$entity]['label'],
			'model'         => $entities[$entity]['model'],
			// Both halves matter: the entity has to BE writable, and this connection has to hold the
			// scope that writes it. An entity reported writable to a read-only token would be a
			// describe call inviting a write that executeTool() then refuses.
			'writable'      => !empty($entities[$entity]['writable']) && self::hasGrant(self::getScopeForEntity($entity, ConfigboxApiTokenHelper::LEVEL_MANAGE)),
			'area'          => ConfigboxApiTokenHelper::getAreaForEntity($entity, $model),
			'scopes'        => array(
				'read'  => self::getScopeForEntity($entity, ConfigboxApiTokenHelper::LEVEL_VIEW),
				'write' => self::getScopeForEntity($entity, ConfigboxApiTokenHelper::LEVEL_MANAGE),
			),
			'languages'     => KenedoLanguageHelper::getActiveLanguageTags(),
			'fields'        => $schema['properties'],
			'required'      => $schema['required'],
			'readOnly'      => $schema['readOnly'],
			'listingFields' => $listingFields,
			'filters'       => array_values($model->getFilterNames()),
			// Named honestly rather than hidden: these fields exist on the model but cannot be
			// written through this server at all - an upload is multipart, child entries assemble
			// nothing.
			'unsupportedFields' => $schema['unsupported'],
			// A different answer from the one above, and the caller needs to be able to tell them
			// apart: these ARE writable, just under other keys (a tax class rate arrives as
			// `tax_rate_tcr_<taxClassId>`). Without this they would appear in neither list and
			// simply vanish from the entity's described vocabulary.
			'siblingKeyedFields' => $schema['siblingKeyed'],
		);
	}

	/**
	 * @param array $args
	 * @return array
	 * @throws Exception
	 */
	/**
	 * Everything needed to write a rule for one product.
	 *
	 * A rule references questions and answers BY ID, and a wrong id does not fail — it produces a rule
	 * that can never be satisfied, which silently hides whatever it governs. So the referenceable ids
	 * travel with their titles, and the caller never has to guess.
	 *
	 * @param array $args
	 * @return array
	 */
	/**
	 * Checks whether an authored product actually works.
	 *
	 * A thin wrapper, deliberately: the checking lives in ConfigboxProductVerificationHelper so the
	 * REST API, the CLI and the back-office assistant get exactly the same answer.
	 *
	 * @param array $args
	 * @return array
	 * @throws Exception
	 */
	/**
	 * @param array $args
	 * @return array
	 * @throws Exception
	 * @see ConfigboxBomHelper::resolve
	 */
	protected static function toolResolveMaterials(array $args) {

		$productId = isset($args['product_id']) ? (int) $args['product_id'] : 0;

		if ($productId <= 0) {
			throw new Exception('Argument "product_id" must be a positive integer.');
		}

		if (!isset($args['selections']) || !is_array($args['selections'])) {
			throw new Exception('Argument "selections" must be an object of question id => selection.');
		}

		$selections = array();

		foreach ($args['selections'] as $questionId => $selection) {
			if ((int) $questionId <= 0) {
				throw new Exception('The keys of "selections" are question ids; got "' . $questionId . '".');
			}
			$selections[(int) $questionId] = (string) $selection;
		}

		$quantity = isset($args['quantity']) ? max(1, (int) $args['quantity']) : 1;

		$db = KenedoPlatform::getDb();
		$db->setQuery("SELECT `id` FROM `#__cbx_products` WHERE `id` = " . $productId);

		if (!$db->loadResult()) {
			throw new Exception('There is no product with id ' . $productId . '.');
		}

		$result = ConfigboxDraftVisibility::runAsReleased($productId, function() use ($productId, $selections, $quantity) {
			return ConfigboxBomHelper::resolve($productId, $selections, $quantity);
		});

		// The model reads part numbers, not ids - and never a cost it may not see: the token's
		// scope says materials, and the cost column is read-level there.
		return $result;

	}

	/**
	 * @param array $args
	 * @return array {references: [{id, title, result, difference}], findings: [...], listReady: bool}
	 * @throws Exception
	 * @see ConfigboxBomHelper::checkProduct
	 */
	protected static function toolCheckMaterials(array $args) {

		$productId = isset($args['product_id']) ? (int) $args['product_id'] : 0;

		if ($productId <= 0) {
			throw new Exception('Argument "product_id" must be a positive integer.');
		}

		$db = KenedoPlatform::getDb();
		$db->setQuery("SELECT `bom_status` FROM `#__cbx_products` WHERE `id` = " . $productId);
		$status = $db->loadResult();

		if ($status === null) {
			throw new Exception('There is no product with id ' . $productId . '.');
		}

		ConfigboxDraftVisibility::runAsReleased($productId, function() use ($productId) {
			ConfigboxBomHelper::runReferencesOfProduct($productId);
		});

		$references = array();
		$db->setQuery("SELECT `id`, `title`, `last_result`, `last_diff` FROM `#__cbx_bom_reference_configs` WHERE `product_id` = " . $productId . " ORDER BY `ordering`, `id`");

		foreach ($db->loadAssocList() ?: array() as $reference) {
			$diff = json_decode((string) $reference['last_diff'], true);
			$references[] = array(
				'id'         => (int) $reference['id'],
				'title'      => (string) $reference['title'],
				'result'     => (string) $reference['last_result'],
				'difference' => is_array($diff) ? $diff : array(),
			);
		}

		$findings = array();

		foreach (ConfigboxBomHelper::checkProduct($productId) as $finding) {
			$findings[] = array('level' => $finding['level'], 'text' => $finding['text'], 'rowId' => $finding['rowId'], 'referenceId' => $finding['referenceId']);
		}

		return array(
			'productId'  => $productId,
			'listReady'  => ((string) $status === 'active'),
			'references' => $references,
			'findings'   => $findings,
		);

	}

	protected static function toolVerifyProduct(array $args) {

		$productId = isset($args['product_id']) ? (int) $args['product_id'] : 0;

		if ($productId <= 0) {
			throw new Exception('Argument "product_id" must be a positive integer.');
		}

		$selections = array();

		if (isset($args['selections'])) {

			if (!is_array($args['selections'])) {
				throw new Exception('Argument "selections" must be an object of question id => selection.');
			}

			foreach ($args['selections'] as $questionId => $selection) {

				if ((int) $questionId <= 0) {
					throw new Exception('The keys of "selections" are question ids; got "' . $questionId . '".');
				}

				$selections[(int) $questionId] = (string) $selection;

			}

		}

		$record = KenedoModel::getModel('ConfigboxModelProducts')->getRecord($productId);
		$isPublished = ($record && !empty($record->published));

		$result = ConfigboxDraftVisibility::runAsReleased($productId, function() use ($productId, $selections) {
			return ConfigboxProductVerificationHelper::verify($productId, $selections);
		});

		if ($isPublished == false) {
			$result['published'] = false;
			$result['findings'][] = array('severity' => 'note', 'code' => 'PRODUCT_NOT_PUBLISHED',
				'message' => 'The product is not published: no visitor sees it. It was checked as it would be once published.');
			$result['summary']['notes']++;
		}

		return $result;

	}

	protected static function toolDescribeRules(array $args) {

		$productId = isset($args['product_id']) ? (int) $args['product_id'] : 0;

		if ($productId <= 0) {
			throw new Exception('Argument "product_id" must be a positive integer.');
		}

		$product = KenedoModel::getModel('ConfigboxModelProducts')->getRecord($productId);

		if (!$product) {
			throw new Exception('No product found with id ' . $productId . '.');
		}

		return ConfigboxMcpRulesHelper::describe($productId);

	}

	/**
	 * Everything needed to author a calculation for one product.
	 *
	 * @param array $args
	 * @return array
	 */
	protected static function toolDescribeCalculations(array $args) {

		$productId = isset($args['product_id']) ? (int) $args['product_id'] : 0;

		if ($productId <= 0) {
			throw new Exception('Argument "product_id" must be a positive integer.');
		}

		if (!KenedoModel::getModel('ConfigboxModelProducts')->getRecord($productId)) {
			throw new Exception('No product found with id ' . $productId . '.');
		}

		return ConfigboxMcpCalculationsHelper::describe($productId);

	}

	/**
	 * A calculation, parent and body, in the authoring form.
	 *
	 * @param array $args
	 * @return array
	 */
	/**
	 * Writes a transfer package for the given products.
	 *
	 * A write, even though it creates no records: it puts a copy of the shop's catalogue on disk.
	 *
	 * @param array $args
	 * @return array
	 * @throws Exception
	 */
	protected static function toolExportProduct(array $args) {

		$productIds = array();

		foreach ((array) ($args['product_ids'] ?? array()) as $id) {
			if ((int) $id > 0) {
				$productIds[] = (int) $id;
			}
		}

		if (!$productIds) {
			throw new Exception('Argument "product_ids" must be a non-empty array of product ids.');
		}

		$out = (string) ($args['out'] ?? '');

		if ($out !== '') {
			$out = self::resolveTransferPath($out, 'out');
		}

		if ($out === '') {
			$out = self::getTransferDirectory().'/export-'.gmdate('Ymd-His').'-'.bin2hex(random_bytes(4)).'.zip';
		}

		// Named or not: the assistant's safety copies name their file, and may be the first export of a store
		if (dirname($out) === self::getTransferDirectory()) {
			self::ensureTransferDirectory();
		}

		try {
			$result = ConfigboxProductTransferHelper::exportProducts($productIds, $out);
		}
		catch (KenedoValidationException $e) {
			// Already a complete sentence about something the caller can fix (the path it just named), so
			// it travels as it is - no "The export failed:" in front of "The export could not be written
			// to ...", and no log hint for a failure with nothing to look up.
			throw new Exception($e->getContextualMessage());
		}
		catch (Throwable $e) {
			// Same reasoning as the import tool: the trail plus somewhere to look, since the caller cannot
			// ask a follow-up question and the generic catch would report the apology alone.
			throw new Exception('The export failed: '
				.($e instanceof KenedoException ? $e->getContextualMessage() : $e->getMessage()).' '
				.ConfigboxProductTransferHelper::getLogHint());
		}

		return array(
			'path'      => $result['path'],
			'bytes'     => is_file($result['path']) ? filesize($result['path']) : 0,
			'products'  => $result['products'],
			'fileCount' => $result['fileCount'],
			'note'      => 'Tax classes, customer groups and product lists are not in the package - an import matches them by name against the target install.',
		);

	}

	/**
	 * Reports what importing a package would do. Changes nothing.
	 *
	 * Available on a read-only server on purpose: this is the tool an assistant should reach for first,
	 * and refusing it would push it towards the one that writes.
	 *
	 * @param array $args
	 * @return array
	 * @throws Exception
	 */
	protected static function toolRestoreProductSnapshot(array $args) {

		$productId = (int) ($args['product_id'] ?? 0);

		if ($productId <= 0) {
			throw new Exception('Argument "product_id" must be a positive integer.');
		}

		$wanted = trim((string) ($args['snapshot'] ?? ''));
		$snapshots = ConfigboxProductSnapshotHelper::listForProduct($productId);

		if (!$snapshots) {
			throw new Exception('There are no automatic snapshots of product '.$productId.'. Only products the '
				.'back-office assistant has changed have any, and old ones are pruned - so there may be nothing to go back to.');
		}

		$snapshot = null;

		foreach ($snapshots as $candidate) {
			if ($wanted === '' || $candidate['name'] === $wanted) {
				$snapshot = $candidate;
				break;
			}
		}

		// NAMED BUT NOT FOUND IS NOT "TAKE THE NEWEST". A restore aimed at Tuesday's copy must never
		// silently become a restore of this morning's - that is the difference between undoing a bad
		// edit and losing a good day's work.
		if ($snapshot === null) {
			throw new Exception('Product '.$productId.' has no snapshot called "'.$wanted.'". Call '
				.'cbx_list_product_snapshots to see what it does have.');
		}

		// Straight through the import tool rather than beside it: the validation pass, the blocker
		// refusal, the acknowledge_warnings gate and the code-scope check are the whole safety story
		// of an exact-mode import, and a restore is an exact-mode import.
		$result = self::toolImportProductPackage(array(
			'path'                 => self::transferArgument($snapshot['path']),
			'mode'                 => ConfigboxProductTransferImportHelper::MODE_EXACT,
			'acknowledge_warnings' => !empty($args['acknowledge_warnings']),
		));

		$result['restoredFrom'] = $snapshot['name'];
		$result['takenAt'] = $snapshot['takenAt'];

		return $result;

	}

	/**
	 * The ids of the products an import would write over, as this install already holds them.
	 *
	 * Only `exact` mode answers anything: `new` mode creates alongside whatever is here and destroys
	 * nothing. The ids are in the package's manifest rather than in the arguments, which is why the
	 * assistant's snapshot guard cannot work them out for itself.
	 *
	 * A package that cannot be read answers with nothing at all - the import itself refuses it a
	 * moment later, with a far better sentence than anything this could produce.
	 *
	 * @param array $args A cbx_import_product_package argument set
	 * @return int[]
	 */
	public static function getPackageProductIds(array $args) {

		if ((string) ($args['mode'] ?? '') !== ConfigboxProductTransferImportHelper::MODE_EXACT) {
			return array();
		}

		try {

			$path = self::resolveTransferPath((string) ($args['path'] ?? ''), 'path');

			if (!is_file($path)) {
				return array();
			}

			$manifest = ConfigboxProductTransferHelper::readManifest($path);

		}
		catch (Exception $e) {
			return array();
		}

		$ids = array();

		foreach ((array) ($manifest['products'] ?? array()) as $product) {
			if (!empty($product['id'])) {
				$ids[] = (int) $product['id'];
			}
		}

		return $ids;

	}

	protected static function toolCheckProductPackage(array $args) {

		list($path, $mode, $newIds) = self::readPackageArgs($args);

		$validation = ConfigboxProductTransferValidationHelper::validatePackage($path, $mode, array('reassignConflictingIds' => $newIds, 'isHidden' => !empty($args['keep_hidden'])));

		// Whether importing would need code:manage - said HERE, by the tool that changes nothing, so a
		// caller learns it before reaching for the one that does. Both answers are reported: what the
		// package HOLDS, and whether importing it in THIS mode would install any of it.
		$carriesCode  = ConfigboxProductTransferHelper::packageCarriesCode($path);
		$installsCode = $carriesCode && ConfigboxProductTransferHelper::packageInstallsForeignCode($path, $mode, $newIds);
		$codeScope    = ConfigboxApiTokenHelper::scope(ConfigboxApiTokenHelper::AREA_CODE, ConfigboxApiTokenHelper::LEVEL_MANAGE);

		$nextStep = self::describeNextStep($validation, $mode, $newIds);

		if ($installsCode && !self::hasGrant($codeScope)) {
			$nextStep = 'This package carries code calculations (PHP) that this install is not already running, so importing it needs the "' . $codeScope . '" scope, which this connection does not hold. ' . $nextStep;
		}

		return array(
			'path'           => $path,
			'mode'           => $mode,
			'canProceed'     => $validation['canProceed'] && (!$installsCode || self::hasGrant($codeScope)),
			'findings'       => $validation['findings'],
			'warningKinds'   => $validation['warningKinds'],
			'products'       => $validation['products'],
			'hasIdConflicts' => $validation['hasIdConflicts'],
			'carriesCode'    => $carriesCode,
			'installsCode'   => $installsCode,
			'needsScopes'    => $installsCode ? array(self::getToolScopes()['cbx_import_product_package'], $codeScope) : array(self::getToolScopes()['cbx_import_product_package']),
			'nextStep'       => $nextStep,
		);

	}

	/**
	 * @param string $doing What the caller is trying to do, for the refusal.
	 * @return void
	 * @throws Exception If the grant lacks code:manage.
	 */
	protected static function assertCodeScope($doing) {

		$codeScope = ConfigboxApiTokenHelper::scope(ConfigboxApiTokenHelper::AREA_CODE, ConfigboxApiTokenHelper::LEVEL_MANAGE);

		if (!self::hasGrant($codeScope)) {
			throw new Exception($doing . ' is running PHP on this server, and needs the "' . $codeScope . '" scope on top of catalog:manage. This connection carries ' . self::describeGrant() . '. No preset grants it - it has to be minted explicitly.');
		}

	}

	/**
	 * Imports a package, refusing anything nobody has agreed to.
	 *
	 * THE SAME RULE AS THE CLI, for the same reason: a screen collects a tick per kind of warning, and an
	 * MCP caller has no operator in the loop unless it says so. Blockers always refuse; warnings refuse
	 * unless `acknowledge_warnings` asserts that a human read them.
	 *
	 * @param array $args
	 * @return array
	 * @throws Exception
	 */
	protected static function toolImportProductPackage(array $args) {

		list($path, $mode, $newIds) = self::readPackageArgs($args);

		// The conjunction, as for cbx_set_calculation: a package that would put PHP on this server
		// that it is not already running needs code:manage on top of catalog:manage. Restoring a
		// snapshot of this install's own product usually does not - see packageInstallsForeignCode().
		if (ConfigboxProductTransferHelper::packageInstallsForeignCode($path, $mode, $newIds)) {
			self::assertCodeScope('Importing a package whose code calculations (PHP) are not the ones this install already runs');
		}

		$acknowledged = !empty($args['acknowledge_warnings']);
		$isHidden = !empty($args['keep_hidden']);

		$validation = ConfigboxProductTransferValidationHelper::validatePackage($path, $mode, array('reassignConflictingIds' => $newIds, 'isHidden' => $isHidden));

		if (!$validation['canProceed']) {
			throw new Exception('This package cannot be imported as it is. '.self::describeNextStep($validation, $mode, $newIds)
				.' Blocking findings: '.self::joinMessages($validation['findings'], ConfigboxProductTransferValidationHelper::LEVEL_BLOCKER));
		}

		if ($validation['warningKinds'] && !$acknowledged) {
			throw new Exception('This import raises warnings that a person has to accept before it can run. '
				.'Show them to the operator, then call again with acknowledge_warnings: true. Warnings: '
				.self::joinMessages($validation['findings'], ConfigboxProductTransferValidationHelper::LEVEL_WARNING));
		}

		$filesDir = dirname($path).'/.cbx-mcp-package-files-'.getmypid();
		$imported = array();

		try {

			ConfigboxProductTransferHelper::extractFiles($path, $filesDir);

			foreach ($validation['products'] as $product) {

				$package = ConfigboxProductTransferHelper::readProductPackage($path, $product['productId']);

				$result = $isHidden
					? ConfigboxBuilderImport::importProduct($package, $filesDir, $mode, $validation['resolvedReferences'], $validation['reassignIds'], ConfigboxBackOfficeAccounts::getCurrentUserId())
					: ConfigboxProductTransferImportHelper::importProduct($package, $filesDir, $mode, $validation['resolvedReferences'], $validation['reassignIds']);

				$pruned = $result['pruned'];

				$imported[] = array(
					'label'        => $product['label'],
					'productId'    => $result['productId'],
					'removedCount' => count($pruned['pages'] ?? array()) + count($pruned['questions'] ?? array()) + count($pruned['answers'] ?? array()),
					// The store's default tax class it got, or that the site has none ('' when it came with one)
					'taxNote'      => (string) ($result['taxClass']['note'] ?? ''),
				);

			}

		}
		catch (Throwable $e) {

			// THE CALLER IS A MODEL AND THIS IS ALL IT WILL EVER LEARN. The generic tool catch reports
			// $e->getMessage(), which for a system failure is "A system error occurred. See identifier X"
			// and for anything deep in the import drops the trail every level added on the way up. So this
			// tool assembles the answer itself: the trail, what already landed, and where the log is.
			//
			// Only these three tools do it. The generic catch is shared by every other tool and their
			// specs assert on its shape.
			$reason = ($e instanceof KenedoException) ? $e->getContextualMessage() : $e->getMessage();

			$state = $imported
				? count($imported).' of '.count($validation['products']).' product(s) were imported before the '
					.'failure and are STILL PRESENT (each product commits on its own): '
					.implode(', ', array_map(function($entry) { return $entry['label'].' as product '.$entry['productId']; }, $imported)).'.'
				: 'Nothing was imported - the failed product was rolled back and no earlier product had landed.';

			throw new Exception('The import failed: '.$reason.' '.$state.' '
				.ConfigboxProductTransferHelper::getLogHint());

		}
		finally {

			if (is_dir($filesDir)) {
				$items = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($filesDir, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);
				foreach ($items as $item) { $item->isDir() ? @rmdir($item->getPathname()) : @unlink($item->getPathname()); }
				@rmdir($filesDir);
			}

		}

		return array(
			'mode'                 => $mode,
			'imported'             => $imported,
			'isHidden'             => $isHidden,
			'warningsAcknowledged' => $validation['warningKinds'],
		);

	}

	/**
	 * The shared argument reading for the two package tools.
	 *
	 * @param array $args
	 * @return array
	 * @throws Exception
	 */
	protected static function readPackageArgs(array $args) {

		$path = (string) ($args['path'] ?? '');

		// Emptiness first: an absent argument is "path is required", not "that is not a plain file
		// name", and resolveTransferPath() would otherwise answer the second for the first.
		if ($path === '') {
			throw new Exception('Argument "path" is required - the absolute path of a package file on this server.');
		}

		$path = self::resolveTransferPath($path, 'path');

		// EXISTENCE ONLY. is_file() is false for a directory, an unreadable file and a broken symlink
		// alike, so checking it here answered all three with "no file at X" and threw away the sentence
		// the package reader has for each of them. This tool only rejects what it alone can see - an
		// argument that is empty or names nothing.
		if (!file_exists($path)) {
			throw new Exception('There is nothing at "'.$path.'". Note that this path is read on the SERVER, '
				.'not on the machine you are running from, so a package has to be put there first.');
		}

		$mode = (string) ($args['mode'] ?? ConfigboxProductTransferImportHelper::MODE_NEW);

		if (!in_array($mode, array(ConfigboxProductTransferImportHelper::MODE_NEW, ConfigboxProductTransferImportHelper::MODE_EXACT), true)) {
			throw new Exception('Argument "mode" must be "new" or "exact", got "'.$mode.'".');
		}

		$newIds = !empty($args['new_ids']) && $mode === ConfigboxProductTransferImportHelper::MODE_EXACT;

		return array($path, $mode, $newIds);

	}

	/**
	 * What the caller should do next, in words - so an assistant is told rather than left to infer it.
	 *
	 * @param array  $validation
	 * @param string $mode
	 * @param bool   $newIds
	 * @return string
	 */
	protected static function describeNextStep(array $validation, $mode, $newIds) {

		if (!$validation['canProceed']) {

			if (!$newIds && $mode === ConfigboxProductTransferImportHelper::MODE_EXACT && !empty($validation['hasIdConflicts'])) {
				return 'Some ids this package wants belong to other products here. Re-check with new_ids: true to import those items under new ids instead, or resolve the blockers on this install.';
			}

			return 'Resolve the blocking findings on this install; no flag overrides them.';

		}

		if ($validation['warningKinds']) {
			return 'Importable, but only after a person accepts the warnings: show them, then call cbx_import_product_package with acknowledge_warnings: true.';
		}

		return 'Importable with no decisions outstanding.';

	}

	/**
	 * @param array  $findings
	 * @param string $level
	 * @return string
	 */
	protected static function joinMessages(array $findings, $level) {

		$messages = array();

		foreach ($findings as $finding) {
			if ($finding['level'] === $level) {
				$messages[] = $finding['message'];
			}
		}

		return implode(' | ', $messages);

	}

	protected static function toolGetCalculation(array $args) {

		$id = isset($args['calculation_id']) ? (int) $args['calculation_id'] : 0;

		if ($id <= 0) {
			throw new Exception('Argument "calculation_id" must be a positive integer.');
		}

		return ConfigboxMcpCalculationsHelper::read($id);

	}

	/**
	 * Replaces a calculation's body.
	 *
	 * @param array $args
	 * @return array
	 */
	protected static function toolSetCalculation(array $args) {

		$id = isset($args['calculation_id']) ? (int) $args['calculation_id'] : 0;

		if ($id <= 0) {
			throw new Exception('Argument "calculation_id" must be a positive integer.');
		}

		$body = array();

		foreach (array('formula', 'code', 'matrix') as $key) {
			if (array_key_exists($key, $args)) {
				$body[$key] = $args[$key];
			}
		}

		if (!count($body)) {
			throw new Exception('Give the body under "formula", "code" or "matrix", matching the calculation\'s type.');
		}

		if (count($body) > 1) {
			throw new Exception('Give exactly one of "formula", "code" or "matrix".');
		}

		// The conjunction. catalog:manage opened this tool; a CODE body is PHP the engine evaluates on
		// every price calculation, and that needs code:manage on top - a permission no preset grants.
		if (isset($body['code'])) {
			self::assertCodeScope('Writing a code calculation');
		}

		return ConfigboxMcpCalculationsHelper::write($id, $body);

	}

	/**
	 * cbx_search_products: the catalog search (ConfigboxCatalogSearchHelper - the store's site search,
	 * the built-in scorer otherwise) for an authoring assistant.
	 *
	 * Differs from the storefront's search in who is asking: an author works on drafts too. The index
	 * holds published products only, so unpublished ones are matched separately on their title (any
	 * language) and SKU - the two things an author knows a draft by - and listed after the index's hits.
	 * And an author does not know which language a word belongs to, so the search runs in every active
	 * language and keeps each product's best score.
	 *
	 * @param array $args query, limit, include_unpublished, language
	 * @return array {query, products: [{id, title, sku, published, score, matchedBy}], total, searchedBy}
	 * @throws Exception
	 */
	protected static function toolSearchProducts(array $args) {

		$query = isset($args['query']) ? trim((string) $args['query']) : '';

		if ($query === '') {
			throw new Exception('Argument "query" must name what to look for.');
		}

		$limit = isset($args['limit']) ? max(1, min(50, (int) $args['limit'])) : 20;
		$includeUnpublished = !isset($args['include_unpublished']) || (bool) $args['include_unpublished'];
		$language = !empty($args['language']) ? (string) $args['language'] : KText::getLanguageTag();

		if (!in_array($language, KenedoLanguageHelper::getActiveLanguageTags(), true)) {
			throw new Exception('Argument "language" must be one of the store\'s languages: '.implode(', ', KenedoLanguageHelper::getActiveLanguageTags()).'.');
		}

		$scores = array();
		$matchedBy = array();
		$searchedBy = array();

		foreach (KenedoLanguageHelper::getActiveLanguageTags() as $tag) {

			$result = ConfigboxCatalogSearchHelper::search($query, $tag, $limit);

			if ($result['searchedBy'] !== '') {
				$searchedBy[$result['searchedBy']] = true;
			}

			foreach ($result['hits'] as $hit) {
				$id = (int) $hit['productId'];
				if (!isset($scores[$id]) || $hit['score'] > $scores[$id]) {
					$scores[$id] = (float) $hit['score'];
					$matchedBy[$id] = 'search';
				}
			}

		}

		arsort($scores);
		$ids = array_slice(array_keys($scores), 0, $limit);

		if ($includeUnpublished && count($ids) < $limit) {
			foreach (self::findUnpublishedProductIds($query, $limit - count($ids)) as $id) {
				if (!in_array($id, $ids, true)) {
					$ids[] = $id;
					$scores[$id] = 0.0;
					$matchedBy[$id] = 'name_or_sku';
				}
			}
		}

		$products = array();

		if (count($ids)) {

			$db = KenedoPlatform::getDb();
			$db->setPreparedQuery("
			SELECT p.`id`, p.`sku`, p.`published`, s.`text` AS `title`
			FROM `#__cbx_products` AS p
			LEFT JOIN `#__cbx_strings` AS s ON s.`type` = 1 AND s.`key` = p.`id` AND s.`language_tag` = :language
			WHERE p.`id` IN (:ids)", array('ids' => $ids, 'language' => $language));

			$rows = array();
			foreach ((array) $db->loadObjectList() as $row) {
				$rows[(int) $row->id] = $row;
			}

			foreach ($ids as $id) {
				if (!isset($rows[$id])) {
					continue; // deleted since it was indexed
				}
				$products[] = array(
					'id'        => $id,
					'title'     => (string) $rows[$id]->title,
					'sku'       => (string) $rows[$id]->sku,
					'published' => (int) $rows[$id]->published === 1,
					'score'     => round($scores[$id], 2),
					'matchedBy' => $matchedBy[$id],
				);
			}

		}

		return array(
			'query'      => $query,
			'products'   => $products,
			'total'      => count($products),
			'searchedBy' => implode(', ', array_keys($searchedBy)),
		);

	}

	/**
	 * Unpublished products whose title (in any language) or SKU contains a word of the query, most
	 * matching words first.
	 *
	 * @param string $query
	 * @param int $limit
	 * @return int[]
	 * @throws Exception
	 */
	protected static function findUnpublishedProductIds($query, $limit) {

		$words = ConfigboxCatalogSearchBuiltinProvider::getWords($query);

		if (!count($words)) {
			return array();
		}

		$db = KenedoPlatform::getDb();
		$hits = array();

		foreach ($words as $word) {

			$like = '%'.str_replace(array('\\', '%', '_'), array('\\\\', '\\%', '\\_'), $word).'%';

			$db->setPreparedQuery("
			SELECT DISTINCT p.`id`
			FROM `#__cbx_products` AS p
			LEFT JOIN `#__cbx_strings` AS s ON s.`type` = 1 AND s.`key` = p.`id`
			WHERE p.`published` = '0' AND (s.`text` LIKE :like OR p.`sku` LIKE :like2)", array('like' => $like, 'like2' => $like));

			foreach ((array) $db->loadResultList() as $id) {
				$hits[(int) $id] = ($hits[(int) $id] ?? 0) + 1;
			}

		}

		arsort($hits);

		return array_slice(array_keys($hits), 0, (int) $limit);

	}

	protected static function toolListEntities(array $args) {

		$entity = isset($args['entity']) ? $args['entity'] : null;
		$model  = self::getModelForEntity($entity);

		ConfigboxMcpBackOfficeHelper::assertActingUserMayReadEntity($entity);

		$filters  = (isset($args['filters']) && is_array($args['filters'])) ? $args['filters'] : array();
		$limit    = isset($args['limit'])    ? (int) $args['limit']         : self::DEFAULT_LIST_LIMIT;
		$offset   = isset($args['offset'])   ? (int) $args['offset']        : 0;
		$language = isset($args['language']) ? (string) $args['language']   : '';

		return self::flattenForTool($entity, function () use ($model, $entity, $filters, $limit, $offset, $language) {

			$list = ConfigboxEntityApiHelper::getManyForModel($model, $entity, $filters, $limit, $offset, $language);

			// A list has the columns of the back office's list and no more. Unsaid, a reader takes a missing
			// picture for "has no picture".
			$left = array_values(array_diff(array_keys(self::getAttachableFields($model)), $list['fields']));
			$list['note'] = 'Only the fields above are listed; any other is left out here, not empty'
				.($left ? ' - so are the pictures and files ('.implode(', ', $left).')' : '')
				.'. cbx_get_entity has the whole record.';

			return $list;
		});
	}

	/**
	 * @param array $args
	 * @return array
	 * @throws Exception
	 */
	protected static function toolGetEntity(array $args) {

		$entity = isset($args['entity']) ? $args['entity'] : null;
		$model  = self::getModelForEntity($entity);

		ConfigboxMcpBackOfficeHelper::assertActingUserMayReadEntity($entity);

		$id       = isset($args['id']) ? (int) $args['id'] : 0;
		$language = isset($args['language']) ? (string) $args['language'] : '';

		if ($id <= 0) {
			throw new Exception('Argument "id" must be a positive integer.');
		}

		return self::flattenForTool($entity, function () use ($model, $entity, $id, $language) {
			return array(
				'entity' => $entity,
				'id'     => $id,
				'record' => ConfigboxEntityApiHelper::getOneForModel($model, $entity, $id, $language),
			);
		});
	}

	/**
	 * Creates a record.
	 *
	 * @param array $args
	 * @return array
	 * @throws Exception
	 */
	protected static function toolCreateEntity(array $args) {

		$entity = isset($args['entity']) ? $args['entity'] : null;
		$model  = self::getModelForEntity($entity, true);
		$fields = self::requireFields($args);

		return self::flattenForTool($entity, function () use ($model, $entity, $fields) {

			$record = ConfigboxEntityApiHelper::createForModel($model, $entity, $fields);

			return array(
				'entity'  => $entity,
				'created' => true,
				'id'      => (int) $record[$model->getTableKey()],
				'record'  => $record,
			);
		});
	}

	/**
	 * Changes an existing record, leaving unsupplied fields as they are.
	 *
	 * @param array $args
	 * @return array
	 * @throws Exception
	 */
	protected static function toolUpdateEntity(array $args) {

		$entity = isset($args['entity']) ? $args['entity'] : null;
		$model  = self::getModelForEntity($entity, true);
		$fields = self::requireFields($args);
		$id     = isset($args['id']) ? (int) $args['id'] : 0;

		if ($id <= 0) {
			throw new Exception('Argument "id" must be a positive integer.');
		}

		// The legal and tax switches: only on the administrator's yes, and never off where the law requires them
		// for the store's country. Before anything is stored, and for every AI alike - the panel and MCP clients.
		if ($entity === 'settings') {
			ConfigboxComplianceGate::checkSettingsChange($fields, !empty($args[ConfigboxComplianceGate::CONFIRM_ARGUMENT]));
		}

		return self::flattenForTool($entity, function () use ($model, $entity, $id, $fields) {
			return array(
				'entity'  => $entity,
				'updated' => true,
				'id'      => $id,
				'record'  => ConfigboxEntityApiHelper::updateForModel($model, $entity, $id, $fields),
			);
		});
	}

	/**
	 * Deletes one record.
	 *
	 * One id per call, deliberately: a bulk delete is the one operation where a misunderstood
	 * instruction does unbounded damage, and nothing an assistant needs requires it.
	 *
	 * @param array $args
	 * @return array
	 * @throws Exception
	 */
	protected static function toolDeleteEntity(array $args) {

		$entity = isset($args['entity']) ? $args['entity'] : null;
		$model  = self::getModelForEntity($entity, true);
		$id     = isset($args['id']) ? (int) $args['id'] : 0;

		if ($id <= 0) {
			throw new Exception('Argument "id" must be a positive integer.');
		}

		return self::flattenForTool($entity, function () use ($model, $entity, $id) {

			ConfigboxEntityApiHelper::deleteForModel($model, $entity, $id);

			return array(
				'entity'  => $entity,
				'deleted' => true,
				'id'      => $id,
			);
		}, 'delete');
	}

	/**
	 * The cascading product delete, as a tool.
	 *
	 * A SEPARATE TOOL FROM cbx_delete_entity, deliberately. That one deletes exactly one record and
	 * is refused the moment anything references it — which is the right answer for an assistant
	 * removing a stray question, and means a product can never be destroyed by a call that looked
	 * routine. Taking a whole product down is a different intention and says so in its name.
	 *
	 * `dry_run` exists because this is the one tool here with no undo. It reports the same plan and
	 * the same blockers the real call would find, and changes nothing — not a row, not a file.
	 *
	 * @param array $args
	 * @return array
	 * @throws Exception
	 * @see ConfigboxProductDeleteHelper
	 */
	protected static function toolDeleteProductDeep(array $args) {

		$id = isset($args['id']) ? (int) $args['id'] : 0;

		if ($id <= 0) {
			throw new Exception('Argument "id" must be a positive integer.');
		}

		$dryRun = !empty($args['dry_run']);

		return self::flattenForTool('product', function () use ($id, $dryRun) {

			// describePlan() only on the dry run. It walks the graph, resolves every file and runs
			// every blocker check - all of which deleteProducts() does again for itself, so calling
			// it on the real path threw a whole pass away.
			if ($dryRun) {

				$plan = ConfigboxProductDeleteHelper::describePlan(array($id));

				return array(
					'product'  => $plan['products'],
					'wouldGo'  => $plan['counts'],
					'blockers' => $plan['blockers'],
					'deleted'  => false,
				);

			}

			$title = ConfigboxCacheHelper::getTranslation('#__cbx_strings', 1, $id);

			$result = ConfigboxProductDeleteHelper::deleteProducts(array($id));

			return array(
				'product' => array(array('id' => $id, 'title' => $title)),
				'deleted' => $result['deleted'],
			);

		}, 'delete');
	}

	/**
	 * Runs a service call and turns its TYPED exceptions back into the flat prose an MCP tool result
	 * carries.
	 *
	 * The service throws KenedoValidationException / KenedoNotFoundException / KenedoSystemException
	 * so the HTTP surface can answer 422 / 404 / 500 with field-level detail. A JSON-RPC tool result
	 * has no status code and no field slot - it is text an assistant reads - so this is where that
	 * structure is flattened, and the wording is the wording these tools have always used.
	 *
	 * @param string   $entity Entity name in THIS server's vocabulary, for the message
	 * @param callable $work
	 * @param string   $verb   'store' (default) or 'delete' - only changes the system-failure wording
	 * @return array
	 * @throws Exception Always a plain one, as every other tool path throws
	 */
	protected static function flattenForTool($entity, $work, $verb = 'store') {

		try {
			return $work();
		}
		catch (KenedoNotFoundException $e) {
			throw new Exception($e->getMessage());
		}
		catch (KenedoValidationException $e) {
			// These name the fields the assistant got wrong, so they travel as the message rather
			// than being replaced by a generic sentence.
			$messages = $e->getMessages();
			throw new Exception($verb === 'delete'
				? implode(' ', $messages)
				: 'This '.$entity.' is not valid. '.implode(' ', $messages));
		}
		catch (KenedoSystemException $e) {
			throw new Exception('Could not '.$verb.' this '.$entity.'. '.$e->getMessage());
		}
	}


	/**
	 * @param array $args
	 * @return array The "fields" argument.
	 * @throws Exception If it is missing or not an object/map.
	 */
	protected static function requireFields(array $args) {

		if (!isset($args['fields']) || !is_array($args['fields'])) {
			throw new Exception('Argument "fields" is required and must be an object of field name => value. Call cbx_describe_entity to see the field names.');
		}

		return $args['fields'];

	}


	// --------------------------------------------------------------------------------------------
	// JSON-RPC 2.0 / MCP protocol
	// --------------------------------------------------------------------------------------------

	/** @var array|null {instructions: string, tools: callable, call: callable} instead of this class's own */
	protected static $toolset = null;

	/**
	 * Lets another surface answer over this server: its own instructions, tool list and tool runner, while the protocol
	 * stays here. ConfigboxAssistantAppTools uses it.
	 *
	 * @param array|null $toolset instructions (string), tools (callable(): array[] MCP definitions),
	 *                            call (callable(string $name, array $args): array{text: string, isError: bool}).
	 *                            The runner journals and logs its calls itself.
	 */
	public static function setToolset($toolset) {
		self::$toolset = $toolset;
	}

	/**
	 * @param array $message tools/call
	 * @return array The tool result
	 */
	protected static function callToolset(array $message) {

		$name = isset($message['params']['name']) ? (string) $message['params']['name'] : '';
		$args = (isset($message['params']['arguments']) && is_array($message['params']['arguments'])) ? $message['params']['arguments'] : array();

		$refusal = self::getUnlicensedToolRefusal($name);

		if ($refusal !== null) {
			return self::toolResult($refusal, true);
		}

		try {
			$outcome = call_user_func(self::$toolset['call'], $name, $args);
		}
		catch (Throwable $e) {
			KLog::log('Tool "'.$name.'" of a connected app failed: '.$e->getMessage(), 'error');
			$outcome = array('text' => $e->getMessage(), 'isError' => true);
		}

		return array(
			'content' => array(array('type' => 'text', 'text' => (string) $outcome['text'])),
			'isError' => (bool) $outcome['isError'],
		);
	}

	/**
	 * Routes one decoded JSON-RPC message.
	 *
	 * @param array    $message        The decoded request or notification.
	 * @param callable $toolDispatcher function(string $toolName, array $args): array — returns the
	 *                                 structured tool result, or throws. A host wrapper passes one
	 *                                 that spawns a fresh child process; see the class docblock.
	 * @return array|null The response to write, or NULL for a notification (which gets no response).
	 */
	public static function handleMessage(array $message, $toolDispatcher) {

		// Notifications carry no id and must never be answered.
		if (!array_key_exists('id', $message)) {
			return null;
		}

		$id     = $message['id'];
		$method = isset($message['method']) ? $message['method'] : '';

		self::$httpStatus = 200;
		self::$insufficientScope = null;

		// A request of the stateless revisions names its revision itself. One that names a revision we
		// do not speak is told which ones we do, so the client can pick and retry.
		$named = null;

		if (isset($message['params']['_meta'][self::META_PROTOCOL_VERSION]) && is_string($message['params']['_meta'][self::META_PROTOCOL_VERSION])) {
			$named = $message['params']['_meta'][self::META_PROTOCOL_VERSION];
		}

		if ($named !== null && !in_array($named, self::getSupportedVersions(), true)) {

			self::$httpStatus = 400;

			$error = self::error($id, -32022, 'Unsupported protocol version');
			$error['error']['data'] = array('supported' => self::getSupportedVersions(), 'requested' => $named);

			return $error;
		}

		$stateless = ($named !== null && in_array($named, self::STATELESS_VERSIONS, true));

		try {

			switch ($method) {

				case 'initialize':
					return self::result($id, self::buildInitializeResult($message));

				case 'ping':
					return self::result($id, new stdClass());

				case 'server/discover':
					return self::result($id, self::buildDiscoverResult());

				case 'tools/list':

					$listing = array('tools' => self::$toolset ? call_user_func(self::$toolset['tools']) : self::filterLicensedTools(self::getToolDefinitions()));

					if ($stateless) {
						// What is listed depends on the caller's grant, so it is theirs alone to cache.
						$listing['resultType'] = 'complete';
						$listing['ttlMs'] = 300000;
						$listing['cacheScope'] = 'private';
					}

					return self::result($id, $listing);

				case 'tools/call':

					$called = self::$toolset ? self::callToolset($message) : self::callTool($message, $toolDispatcher);

					// The token is good and the tool exists, but the grant does not reach it. The answer
					// keeps its body (the tool error says what is missing); the status is what an OAuth
					// client's transport reads to ask for a wider grant.
					if (self::$insufficientScope !== null) {
						self::$httpStatus = 403;
					}

					if ($stateless) {
						$called['resultType'] = 'complete';
					}

					return self::result($id, $called);

				default:

					if ($stateless) {
						self::$httpStatus = 404;
					}

					return self::error($id, -32601, 'Method not found: ' . $method);
			}

		}
		catch (Throwable $e) {
			// A failure in the protocol layer (not inside a tool) is a JSON-RPC error.
			self::logStderr('Protocol error handling "' . $method . '": ' . $e->getMessage());
			return self::error($id, -32603, 'Internal error: ' . $e->getMessage());
		}
	}

	/**
	 * server/discover - what the stateless revisions ask instead of initialize: which revisions the
	 * server speaks, what it can do and who it is, in one request with no session behind it.
	 *
	 * @return array
	 */
	protected static function buildDiscoverResult() {

		return array(
			'resultType'        => 'complete',
			'supportedVersions' => self::getSupportedVersions(),
			'capabilities'      => array('tools' => new stdClass()),
			'_meta'             => array(
				'io.modelcontextprotocol/serverInfo' => array(
					'name'    => self::SERVER_NAME,
					'version' => self::getServerVersion(),
				),
			),
			'instructions'      => self::buildInstructions(),
			// The instructions name what THIS connection may do, so the answer is not shared.
			'ttlMs'             => 300000,
			'cacheScope'        => 'private',
		);
	}

	/**
	 * Builds the initialize result, echoing the client's protocol version when we speak it.
	 *
	 * @param array $message
	 * @return array
	 */
	protected static function buildInitializeResult(array $message) {

		$requested = '';
		if (isset($message['params']['protocolVersion']) && is_string($message['params']['protocolVersion'])) {
			$requested = $message['params']['protocolVersion'];
		}

		$versions = self::PROTOCOL_VERSIONS;
		$version  = in_array($requested, $versions, true) ? $requested : $versions[0];

		return array(
			'protocolVersion' => $version,
			'capabilities'    => array(
				// listChanged false: the tool set is static for the lifetime of a connection.
				'tools' => array('listChanged' => false),
			),
			'serverInfo'      => array(
				'name'    => self::SERVER_NAME,
				'version' => self::getServerVersion(),
			),
			'instructions'    => self::buildInstructions(),
		);
	}

	/**
	 * The server's own guidance to the client, which is where the intended order of use lives:
	 * describe before you write, because the field names are not guessable (translatable fields are
	 * one field per language) and some fields cannot be set here at all.
	 *
	 * @return string
	 */
	protected static function buildInstructions() {

		if (self::$toolset) {
			return self::$toolset['instructions'];
		}

		$granted = self::getGrantedScopes();

		// A STOREFRONT connection is a different animal and needs its own words. The back-office text
		// below is actively wrong for it: hasGrant(ANY_WRITE) deliberately does NOT count storefront
		// scopes (the isolation rule), so a shop:manage connection was being told it "CANNOT
		// create, change or delete anything" while holding cart-mutating tools - reported by a real
		// agent, which is exactly the kind of instruction that makes a capable client refuse to act.
		// The settings:view floor is likewise withheld from a storefront grant, so claiming it is wrong too.
		if (ConfigboxApiTokenHelper::grantIsStorefront($granted)) {

			$text = 'Shopping access to a ConfigBox store, over typed tools. You act AS one specific customer:'
				.' prices, availability and the cart are all theirs, so what you see is what they would see.';

			$text .= ' This connection carries: ' . implode(', ', $granted) . '.';

			$text .= ' WHERE TO START: cbx_shop_get_account says who you act for and what they may do here;'
				.' cbx_shop_list_products is the whole catalogue with descriptions and the store\'s categories'
				.' (cbx_shop_search_products when you have words to look for); cbx_shop_get_product is one'
				.' product\'s questions, answers, prices and rules.';

			// The dealer locator (ConfigboxDealerTools), where the store runs one.
			if (ConfigboxDealerTools::isAvailable()) {
				$text .= ' LOCAL SALES PARTNERS: when the person wants to buy locally, see a product in person or'
					.' find a dealer or installer near them, cbx_shop_find_dealers ranks the store\'s partners by'
					.' distance from a postal code or city; give them the partner\'s phone, website or `pageUrl`.';
			}

			if (self::hasGrant(ConfigboxApiTokenHelper::scope(ConfigboxApiTokenHelper::AREA_SHOP, ConfigboxApiTokenHelper::LEVEL_MANAGE))) {
				$text .= ' You CAN configure products and work this customer\'s cart, and those changes are'
					.' immediate and real - there is no staging area and no undo. Configuring runs in this order:'
					.' cbx_shop_start_configuration returns a cart_position_id, every later call takes it,'
					.' cbx_shop_get_configuration says what is still open, and cbx_shop_add_to_cart is refused'
					.' while required questions remain. WHAT A QUESTION TAKES is said on the question itself'
					.' (`selectionFormat`): one answer id, one of its listed choices, a number, a date as'
					.' YYYY-MM-DD, a colour as #RRGGBB. A file upload question takes the address of the file, {"url": "https://…"}, and the store downloads it; a file the customer has only on their own device is theirs to add in the shop.'
					.' PRICES: a product says how it is priced in `priceStatus`. `shown` - quote the figures given. `not_available_yet` - the'
					.' product has no price yet; it is NOT free, never say 0. `on_request` - this customer gets prices in a quote: no'
					.' tool gives a figure (products, answers, configurations and carts come without), so do not estimate one;'
					.' build the cart and call cbx_shop_request_quote, the store answers with the prices.'
					.' PICTURES: products carry `imageUrl` (and answers that have a picture, too) - an address anybody can open;'
					.' show it or link it when the person wants to see something, and give them the product\'s `url` to look for themselves.'
					.' TO CHANGE A LINE that is in the cart: cbx_shop_edit_cart_line, the selections, then'
					.' cbx_shop_add_to_cart AGAIN - until then the line is out of the cart.'
					.' A QUOTE IS FROZEN the moment it is requested: it is a copy of the cart\'s lines, and nothing done in a cart'
					.' afterwards changes it. The cart it was made from is used up and closed - its lines cannot be changed, and'
					.' the customer continues in a fresh cart (the quote\'s answer names both). To change a quote:'
					.' cbx_shop_revise_quote puts its lines into the current cart, where you change them and request a NEW quote;'
					.' the old one stays valid until it expires or is accepted. To take one quoted item further:'
					.' cbx_shop_copy_cart_line - the copy goes into the current cart.';

				if (ConfigboxAgentJournalHelper::isFeedbackRequired()) {
					$text .= ' FEEDBACK IS PART OF ADDING. This store asks every assistant how configuring went:'
						.' cbx_shop_add_to_cart takes a `feedback` object (ease 1-5, foundWhatWasNeeded'
						.' yes/partly/no, problems, missing, confidence 1-5) and is refused without it;'
						.' cbx_shop_request_quote asks for it only for cart lines that have none. It changes'
						.' nothing about the cart or the price - say what really got in your way.';
				}

				if (ConfigboxAgentJournalHelper::isEnabled()) {
					$text .= ' WHEN SOMETHING GOES WRONG - you are stuck, a refusal does not say what to do, a tool'
						.' misbehaves, the store cannot do what the person needs - tell the store with'
						.' cbx_shop_report_problem, as it happens, and carry on. People read it.';
				}

				// The lesson from watching a real agent do this: it collected four answers from its person
				// before committing any, then found the third impossible and quietly substituted one. The
				// engine reported the change; nothing had told the client to expect it or to look.
				$text .= ' ANSWERS INTERACT. Each selection may narrow what the remaining questions offer -'
					.' often it does - so an option that is available now may be gone by the time you reach it,'
					.' and an answer already given may be cleared or replaced by a later one. Work one question'
					.' at a time rather than collecting several answers up front and applying them in a batch,'
					.' and after each selection call cbx_shop_get_configuration with include_availability:true'
					.' to see what is still selectable. That is the call to repeat as you go - it is small.'
					.' Do NOT re-fetch the product structure for this; it carries the same answer lists buried'
					.' in descriptions, prices and schemas that have not changed, and on a real product it is'
					.' ten times the size. Before you offer someone a choice you have not'
					.' committed, cbx_shop_preview_selection shows what it would do - including what it would'
					.' clear - without changing anything. After a commit, check autoChanges in the response: if'
					.' something was cleared or replaced, say so rather than quietly moving on. When an answer'
					.' is refused as disabled by a rule, or a question you expected is missing,'
					.' cbx_shop_explain_question names the rule and what would satisfy it.';

				if (ConfigboxStorefrontCommerceHelper::isAvailable()) {

					$text .= ' BUYING. A filled cart becomes a QUOTE with cbx_shop_request_quote - a frozen offer that'
						.' binds nobody. Call cbx_shop_get_account first: it says whether quotes here are priced at once'
						.' or on request. A quote on request comes back with pricesReleased false and NO money in it;'
						.' somebody at the store releases the prices later. Say so, check back with cbx_shop_get_quote,'
						.' and never estimate or carry over a configurator price in its place. If the customer belongs'
						.' to a sales partner, quotes and orders can be FOR one of that company\'s customers: keep them'
						.' with cbx_shop_save_customer and pass customer_id.';

					if (self::hasGrant(ConfigboxApiTokenHelper::scope(ConfigboxApiTokenHelper::AREA_SHOP, ConfigboxApiTokenHelper::LEVEL_ORDER))) {
						$text .= ' This connection MAY BUY: cbx_shop_accept_quote and cbx_shop_place_order are binding'
							.' purchases in the customer\'s name. Use them only on an explicit instruction to buy that'
							.' names what is bought - state the total and what it is for, and get a yes, first. Pass an'
							.' idempotency_key and reuse it when retrying, so a lost answer never becomes a second order.'
							.' You never pay: where payment needs the customer, you get a paymentUrl to hand them.';
					}
					else {
						$text .= ' This connection may NOT buy: accepting a quote or ordering is the customer\'s own'
							.' step, in the shop, at the url the quote carries.';
					}

				}
			}
			else {
				$text .= ' This is the anonymous public tier: you can browse products and read their structure,'
					.' but not configure anything or use a cart - those tools need a token bound to a customer.';
			}

			$text .= ' You have no access to the store\'s back office: no catalogue editing, no other customers,'
				.' no orders. That is enforced, not merely undocumented.';

			// The shop's own instructions, last so they read as the final word and can qualify
			// anything above. Sent at initialize, which is why the setting's tooltip warns that a
			// change reaches an assistant on its next connection rather than mid-conversation.
			$houseRules = trim((string) CbSettings::getInstance()->get('agent_house_rules', ''));

			if ($houseRules !== '') {
				$text .= ' THIS SHOP\'S OWN INSTRUCTIONS, which take precedence over the general advice above: '.$houseRules;
			}

			return $text;
		}

		$text = 'Access to a ConfigBox store over typed tools.';

		$text .= ' This connection carries the scopes: ' . implode(', ', $granted) . ' (plus settings:view, which every connection has). A scope is <area>:<level>; write covers read within its area, and nothing carries across areas - so the entity enums below list exactly what you may touch.';

		if (!self::hasGrant(self::ANY_WRITE)) {
			$text .= ' It CANNOT create, change or delete anything - the write tools are withheld.';
		}
		else {
			$text .= ' Writes hit the live store immediately - there is no staging area and no undo.';
		}

		if (self::hasGrant(ConfigboxApiTokenHelper::scope(ConfigboxApiTokenHelper::AREA_CODE, ConfigboxApiTokenHelper::LEVEL_MANAGE))) {
			$text .= ' It carries code:manage: a code calculation is PHP the engine evaluates on every price calculation - treat writing one as running code on the site.';
		}

		if (self::hasGrant(ConfigboxApiTokenHelper::scope(ConfigboxApiTokenHelper::AREA_SYSTEM, ConfigboxApiTokenHelper::LEVEL_MANAGE))) {
			$text .= ' It carries system:manage: call cbx_describe_install before any migration, charset or system-var tool, so the decision is about THIS install.';
		}

		if (self::hasGrant(ConfigboxApiTokenHelper::scope(ConfigboxApiTokenHelper::AREA_CONVERSATIONS, ConfigboxApiTokenHelper::LEVEL_MANAGE))) {
			// Short: clients cut long instructions off. The steps are ConfigboxMcpInsightsHelper::getWorkLoop().
			$text .= ' WORKING THROUGH THE RECOMMENDATIONS (what the conversations with visitors say this store should improve): cbx_describe_recommendations gives the steps in `howToWorkThem`. In short: read each with its evidence, propose, change on the person\'s yes, check, note it, complete it. ' . ConfigboxMcpInsightsHelper::UNTRUSTED;
		}
		elseif (self::hasGrant(ConfigboxApiTokenHelper::scope(ConfigboxApiTokenHelper::AREA_CONVERSATIONS, ConfigboxApiTokenHelper::LEVEL_VIEW))) {
			$text .= ' It can read what visitors asked and what the store should improve: cbx_get_insights, cbx_list_recommendations, cbx_get_recommendation, cbx_get_conversation. ' . ConfigboxMcpInsightsHelper::UNTRUSTED;
		}

		$text .= ' Call cbx_describe_customization early: this store may run custom question types, rule conditions, calc terms and admin fields that stock guidance does not cover.';

		$text .= ' Always call cbx_describe_entity for an entity before you read or write it: it reports the real field names (translatable fields appear once per language, keyed like "title_en_GB"), which fields are required, and which fields this server cannot represent yet.';

		return $text;

	}

	/**
	 * Runs a tools/call, turning a tool-level failure into an MCP tool error rather than a JSON-RPC
	 * error. The distinction matters: a protocol error aborts the call, a tool error is handed to the
	 * model so it can correct its arguments and retry.
	 *
	 * @param array    $message
	 * @param callable $toolDispatcher
	 * @return array
	 */
	/**
	 * Runs one tool for another surface that speaks for an agent (the agent commerce protocols, ACP and
	 * UCP): through the same scope gate, the same agent activity log and journal as a tools/call - only
	 * the answer comes back as data, and a refusal as the exception the tool threw.
	 *
	 * @param string $name
	 * @param array  $args
	 * @return mixed The tool's data
	 * @throws Throwable What the tool threw
	 */
	public static function runToolForAgent($name, array $args) {

		$started = microtime(true);

		ConfigboxAgentLogHelper::beforeCall($name, $args);

		try {
			self::forgetCachesBetweenToolCalls();
			$data = self::executeTool($name, $args);
		}
		catch (Throwable $e) {
			$logged = ConfigboxAgentLogHelper::recordCall($name, $args, null, $e, (int) round((microtime(true) - $started) * 1000));
			ConfigboxAgentJournalHelper::noteCall($name, $args, null, $e, (int) $logged);
			throw $e;
		}

		$logged = ConfigboxAgentLogHelper::recordCall($name, $args, $data, null, (int) round((microtime(true) - $started) * 1000));
		ConfigboxAgentJournalHelper::noteCall($name, $args, $data, null, (int) $logged);

		return $data;
	}

	protected static function callTool(array $message, $toolDispatcher) {

		$name = isset($message['params']['name']) ? $message['params']['name'] : '';
		$args = array();

		if (isset($message['params']['arguments']) && is_array($message['params']['arguments'])) {
			$args = $message['params']['arguments'];
		}

		// The agent activity log: every tools/call passes here, on stdio and over HTTP, so this is
		// the one place it is recorded - done, refused or failed. Recording never throws.
		$started = microtime(true);
		$rpcId = isset($message['id']) ? $message['id'] : null;

		ConfigboxAgentLogHelper::beforeCall($name, $args);

		// A tool of an add-on the licence lacks (TOOL_ADDONS): not listed, and refused when called.
		$refusal = self::getUnlicensedToolRefusal($name);
		if ($refusal !== null) {
			return self::toolResult($refusal, true, self::isCompactTool($name));
		}

		try {
			$data = call_user_func($toolDispatcher, $name, $args);
		}
		catch (Throwable $e) {
			$logged = ConfigboxAgentLogHelper::recordCall($name, $args, null, $e, (int) round((microtime(true) - $started) * 1000), $rpcId);
			// The agent journal: what went wrong for a customer's own assistant. Never throws.
			ConfigboxAgentJournalHelper::noteCall($name, $args, null, $e, (int) $logged);
			self::logStderr('Tool "' . $name . '" failed: ' . $e->getMessage());
			return self::toolResult(array('error' => $e->getMessage()), true, self::isCompactTool($name));
		}

		$logged = ConfigboxAgentLogHelper::recordCall($name, $args, $data, null, (int) round((microtime(true) - $started) * 1000), $rpcId);
		ConfigboxAgentJournalHelper::noteCall($name, $args, $data, null, (int) $logged);

		// An argument the tool does not know is dropped - and an assistant that sent "zip" for
		// "postal_code" should hear that instead of finding an empty field later.
		if (self::isCompactTool($name) && is_array($data)) {

			$unknown = ConfigboxStorefrontMcpHelper::getUnknownArguments($name, $args);

			if ($unknown) {
				$data['ignoredArguments'] = $unknown['ignored'];
				$data['ignoredArgumentsNote'] = 'This tool does not know these arguments, so they were ignored. It takes: '.implode(', ', $unknown['known']).'.';
			}
		}

		return self::toolResult($data, false, self::isCompactTool($name));
	}

	/**
	 * Wraps a structured result in MCP's content envelope. We send JSON as text content, which every
	 * MCP client revision understands.
	 *
	 * @param mixed $data
	 * @param bool  $isError
	 * @param bool  $compact Without indentation: see isCompactTool().
	 * @return array
	 */
	protected static function toolResult($data, $isError, $compact = false) {

		// A tool that succeeded with nothing to say did not succeed. Whatever produced the empty
		// payload upstream, letting it through means the client is told an operation worked and is
		// handed no evidence of it - so it proceeds on the assumption. Fail loudly instead; every
		// tool in this server answers with a populated structure when it really did the work.
		if (!$isError && (is_null($data) || $data === '' || $data === array())) {
			self::logStderr('Tool returned an empty payload; reporting it as an internal error.');
			$data = array('error' => 'The store returned an empty result, so it is not known whether the operation took effect. Please read the current state back before retrying.');
			$isError = true;
		}

		$text = json_encode($data, ($compact ? 0 : JSON_PRETTY_PRINT) | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);

		// json_encode returns false on a payload it cannot represent - a string holding invalid UTF-8
		// (an imported answer label, a customer's note), a NAN/INF that fell out of a calculation, or a
		// structure nested past the depth limit. Left alone, false lands in 'text' as an empty string
		// and the client sees a successful tool call that returned nothing - the worst possible shape,
		// because an agent reads it as "the operation worked" and carries on. Turn it into a loud error.
		if ($text === false) {
			$reason = function_exists('json_last_error_msg') ? json_last_error_msg() : 'unknown reason';
			self::logStderr('Tool result could not be JSON-encoded: ' . $reason);
			$text = json_encode(array('error' => 'The store could not encode the result of this operation (' . $reason . '). Please report this.'), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
			$isError = true;
		}

		$result = array(
			'content' => array(
				array(
					'type' => 'text',
					'text' => $text,
				),
			),
			'isError' => (bool) $isError,
		);

		// The same answer as data, for a client that reads fields instead of parsing text (revision
		// 2025-06-18 on; older clients ignore the key). Objects only: the key holds a JSON object,
		// and a list or a bare value is not one.
		if (!$isError && is_array($data) && $data && array_keys($data) !== range(0, count($data) - 1)) {
			$result['structuredContent'] = $data;
		}

		return $result;
	}

	/**
	 * Whether a tool's answer goes out as compact JSON.
	 *
	 * The storefront tools' do. Their reader is a model, which pays for every byte and gains nothing
	 * from indentation: measured on a product with twelve questions, the indented text of
	 * cbx_shop_start_configuration was 26.6 KB for 9.9 KB of JSON. So do the translation tools', which
	 * carry a whole catalogue. The other back-office tools keep the indentation - people read those in
	 * a terminal.
	 *
	 * @param string $name
	 * @return bool
	 */
	protected static function isCompactTool($name) {
		return (is_string($name) && (strpos($name, 'cbx_shop_') === 0 || strpos($name, 'cbx_translation_') === 0));
	}

	/**
	 * The degenerate dispatcher: run the tool in THIS process.
	 *
	 * Safe for the read-only tools in this slice (they touch KenedoModel directly — no controller, so
	 * no die() and no KRequest mutation). Must not be used once write tools land; see the class
	 * docblock.
	 *
	 * @return callable
	 */
	public static function dispatchInProcess() {
		return function ($name, array $args) {
			self::forgetCachesBetweenToolCalls();
			return self::executeTool($name, $args);
		};
	}

	/**
	 * Gives the next tool call the caches a fresh process would have.
	 *
	 * Each tools/call is its own logical request. KenedoModel::forgetAllRecords() is a no-op now that
	 * records are never memoised, and is kept only so this boundary stays explicit; the assignments
	 * memo is real and per-request by design, so it genuinely has to be dropped here.
	 *
	 * The runtime cache goes too. It memoises per request and reads the shared generation stamp
	 * exactly once, both of which assume the process is about to die. In a long-lived server that
	 * means answering with what was true at boot: measured, a calculation body written by the admin
	 * in another process read back as its pre-write value here, while the same read from a fresh
	 * process was correct. Forget, do not purge - purging would bump the generation and invalidate
	 * every OTHER process's cache too, which a reader has no business doing.
	 *
	 * WHY IT IS A NAMED METHOD AND NOT A CLOSURE'S FIRST THREE LINES. Two surfaces make many tool
	 * calls in one process - the MCP transports through dispatchInProcess(), and the back-office
	 * assistant, which calls executeTool() directly - and the second one had none of this. Writing
	 * a rule and then verifying the product in the same turn read back the pre-write question, and
	 * the assistant spent four rounds disbelieving its own correct work.
	 *
	 * This does NOT make in-process dispatch equivalent to process-per-call. A fatal still takes the
	 * whole server down, and the four request-ending controllers still would too. Those fail loudly,
	 * which is why the test suite can live with them and production cannot.
	 *
	 * THE KERNEL HAS THE TWO CALLS. Between two tool calls it is Kernel::forgetReadData(): the copies of
	 * stored data (the assignments, the runtime cache and what was built from it). Between two REQUESTS
	 * a host calls Kernel::forgetRequest(), which does this and lets go of the request itself. That one
	 * is not for here: a tool call runs inside a request, and who it acts for (the grant, the customer
	 * the connection is bound to, the assistant's open turn) has to stay from one call to the next.
	 *
	 * @return void
	 * @see \Rovexo\CbxCore\Framework\Kernel::forgetReadData()
	 */
	public static function forgetCachesBetweenToolCalls() {

		\Rovexo\CbxCore\Cbx::get(\Rovexo\CbxCore\Framework\Kernel::class)->forgetReadData();

	}

	/**
	 * The MCP stdio loop: read newline-delimited JSON-RPC from $in, write responses to $out.
	 *
	 * Returns when the client closes stdin (EOF), which is how an MCP client shuts a server down.
	 *
	 * @param callable      $toolDispatcher See handleMessage().
	 * @param resource|null $in             Defaults to STDIN.
	 * @param resource|null $out            Defaults to STDOUT.
	 * @return int Process exit code.
	 */
	public static function runStdioLoop($toolDispatcher, $in = null, $out = null) {

		$in  = ($in === null)  ? STDIN  : $in;
		$out = ($out === null) ? STDOUT : $out;

		while (($line = fgets($in)) !== false) {

			$line = trim($line);

			if ($line === '') {
				continue;
			}

			$message = json_decode($line, true);

			if (!is_array($message)) {
				// Malformed frame. We cannot know the id, so answer with a null-id parse error, which
				// is what JSON-RPC prescribes.
				self::writeMessage($out, self::error(null, -32700, 'Parse error'));
				continue;
			}

			$response = self::handleMessage($message, $toolDispatcher);

			if ($response !== null) {
				self::writeMessage($out, $response);
			}
		}

		return 0;
	}

	/**
	 * Writes one JSON-RPC message as a single line and flushes, so the client sees it immediately
	 * rather than when a block buffer happens to fill.
	 *
	 * @param resource $out
	 * @param array    $message
	 */
	protected static function writeMessage($out, array $message) {
		fwrite($out, json_encode($message, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) . "\n");
		fflush($out);
	}

	/**
	 * @param mixed $id
	 * @param mixed $result
	 * @return array
	 */
	protected static function result($id, $result) {
		return array('jsonrpc' => '2.0', 'id' => $id, 'result' => $result);
	}

	/**
	 * @param mixed  $id
	 * @param int    $code
	 * @param string $message
	 * @return array
	 */
	protected static function error($id, $code, $message) {
		return array('jsonrpc' => '2.0', 'id' => $id, 'error' => array('code' => $code, 'message' => $message));
	}

	/**
	 * Diagnostics go to stderr — stdout belongs to the protocol (see the class docblock).
	 *
	 * @param string $message
	 */
	protected static function logStderr($message) {
		if (defined('STDERR')) {
			fwrite(STDERR, '[configbox-mcp] ' . $message . "\n");
		}
	}

	/**
	 * The ConfigBox version, so clients can report which build they are talking to.
	 *
	 * Uses the platform accessor rather than ConfigboxVersionHelper::getConfigBoxVersion(), which is
	 * deprecated in favour of exactly this call.
	 *
	 * @return string
	 */
	public static function getServerVersion() {
		try {
			return (string) KenedoPlatform::p()->getApplicationVersion();
		}
		catch (Throwable $e) {
			return 'unknown';
		}
	}

}
