<?php
defined('CB_VALID_ENTRY') or die();

/**
 * CUSTOM TOOLS - how a site gives the assistants something to DO that ConfigBox never shipped.
 *
 * ConfigBox already lets a site contribute what the assistants KNOW: product information sources and
 * catalog information sources (see ConfigboxChatAdvisorHelper::getProductInformationSources()). Those
 * are read-only by construction - a source is asked a question and answers with text. Everything a
 * visitor might want DONE is a fixed list written in this component: set a selection, add to the cart,
 * open a configurator.
 *
 * That list is the wrong place to stop, because the actions that matter most are per store. A B2B
 * store's sales agents work in quotes; a rental shop's visitors reserve dates; a trade store's
 * customers order against a project number. None of that exists in ConfigBox, all of it is already
 * built as custom controllers and models in `data/customization/`, and until now none of it could be
 * reached by an assistant - leaving the one thing a conversation is good at (doing the fiddly step for
 * someone who does not want to learn the screen) permanently off the table.
 *
 * So a site declares a TOOL, and both assistants get it:
 *
 *  - the on-site CHAT ADVISOR, in the panel on the configurator, the cart or a product list
 *  - the customer's OWN AGENT over MCP, through the storefront tools (helpers/storefrontmcp.php)
 *
 * WHY ONE REGISTRY FOR BOTH. These two surfaces are the same question asked twice - "what may an
 * assistant do here, as this person?" - and a site that had to declare its tool twice would end up
 * with two tools that drift: a description improved on one surface and not the other, a guard added
 * here and forgotten there. One declaration, two consumers, and the surfaces differ only in what they
 * can OFFER (a browser can be navigated; an MCP client cannot be).
 *
 * WHAT A DECLARATION LOOKS LIKE. An observer (see docs/customization/com_configbox_events_and_observers.md)
 * answers onConfigboxGetCustomTools with a list of them:
 *
 *     function onConfigboxGetCustomTools() {
 *         return array(
 *             array(
 *                 'name'        => 'shop_reserve_dates',
 *                 'title'       => 'Reserve the rental dates',
 *                 'description' => 'Hold this configuration for a date range. Call it once the '
 *                                  .'visitor has named both dates; it answers with the hold '
 *                                  .'reference and the page where they confirm it.',
 *                 'schema'      => array(
 *                     'type'       => 'object',
 *                     'properties' => array(
 *                         'from' => array('type' => 'string', 'description' => 'First rental day, YYYY-MM-DD.'),
 *                         'to'   => array('type' => 'string', 'description' => 'Last rental day, YYYY-MM-DD.'),
 *                     ),
 *                     'required'   => array('from', 'to'),
 *                 ),
 *                 'writes'      => true,
 *                 'surfaces'    => array('configurator', 'cart', 'mcp'),
 *                 'requiresUser'=> true,
 *                 'available'   => array('MyRentalTools', 'mayReserve'),
 *                 'callback'    => array('MyRentalTools', 'reserve'),
 *             ),
 *         );
 *     }
 *
 * THE CALLBACK IS ORDINARY SITE CODE. It is called as `callback(array $args, array $context)` and runs
 * AS THE ACTING CUSTOMER - this helper establishes that user for the length of the call and puts the
 * previous one back afterwards, exactly as ConfigboxCliHelper::runTask() does. So the callback may use
 * ConfigboxUserHelper::getUserId() and every model that reads it, and the same code is correct on both
 * surfaces: the advisor's acting user is the signed-in visitor, the MCP's is the token's customer, and
 * neither case needs a branch in the tool.
 *
 * The callback returns an array (JSON-encoded for the model) or a string (wrapped as `text`). Two keys
 * are reserved:
 *
 *  - `error` - a sentence the model is allowed to read out. Set it for a refusal the VISITOR caused
 *    ("that quote is not yours"); throw for a failure they did not.
 *  - `openUrl` - a page the visitor should be taken to. On the advisor surfaces, and only where the
 *    operator allows the assistant to drive the page, this navigates the browser after the reply is
 *    delivered; everywhere else it comes back as `url` for the model to offer as a link. THIS is how a
 *    tool finishes a job on a page the conversation cannot reach, which is most of them.
 *
 * Two more are read on the advisor surfaces and dropped over MCP, where there is no page to act on:
 * `refreshConfiguration` re-renders the configurator (set it whenever the tool changed selections, or
 * the visitor is left looking at a page that no longer matches the server), and `configurationGone`
 * says the cart position this conversation is about has been consumed - moved onto a quote, turned
 * into an order - so the panel drops a transcript it can no longer ground.
 *
 * WHAT CORE DOES NOT DECIDE FOR YOU. There is no store setting that turns custom tools on, because a
 * declaration is already the opt-in: only the site's own code can write one, and a site that deployed
 * one meant to. What core does enforce is the same three things it enforces for its own tools - the
 * MCP scope (`writes` picks shop:view or shop:manage), the bound-customer rule for a write,
 * and `requiresUser` for a tool that is meaningless for a guest. Everything finer than that - which
 * customer group, which Joomla group, which product - belongs in `available`, which is asked per
 * request and whose answer is the store's business rule, not ConfigBox's. It runs as the acting
 * customer exactly as the callback does (see asUser()), so it can ask the same questions.
 *
 * A BAD DECLARATION IS SKIPPED, with a log line, rather than taken half-applied - the same stance as
 * information sources. A tool nobody can see is a missing feature; a half-validated tool in an
 * assistant's hands is a support case.
 *
 * @see ConfigboxChatAdvisorHelper::getToolDefinitions  the advisor's half of the merge
 * @see ConfigboxStorefrontMcpHelper::getTools  the MCP's half
 * @see docs/customization/com_configbox_custom_tools.md  the guide, with a worked example
 */
class ConfigboxCustomToolsHelper {

	/** The event a site answers with its declarations. No parameters: see getAllTools(). */
	const EVENT = 'onConfigboxGetCustomTools';

	/**
	 * Where a tool may be offered. The first three are the on-site advisor's panels; `mcp` is the customer's own agent;
	 * `webmcp` is the assistant in the visitor's browser, on the configurator page (experimental).
	 */
	const SURFACES = array('configurator', 'cart', 'productlist', 'mcp', 'checkout', 'quoterequest', 'webmcp');

	/**
	 * Where a tool is offered that names no surfaces. The checkout and the quote request have to be named: there is no
	 * configuration in hand there, and what is said on them is personal. So has `webmcp`: what reads the answer there
	 * is a program the store does not know.
	 */
	const DEFAULT_SURFACES = array('configurator', 'cart', 'productlist', 'mcp');

	/**
	 * The name cap. 32 characters because an advisor tool call is journaled into
	 * `#__cbx_chat_events`.`event_type`, which is VARCHAR(32) - a longer name would be a failed
	 * insert at the end of a turn that otherwise worked, which is a miserable way to learn about it.
	 */
	const MAX_NAME_LENGTH = 32;

	/** @var array<string, array>|null Declarations by name, fired once per request. */
	protected static $tools = NULL;

	/**
	 * Every declared tool, keyed by name, whatever surface it is for and whoever is asking.
	 *
	 * UNFILTERED ON PURPOSE, and fired with no parameters. The MCP's scope table and annotation table
	 * are POLICY: they must hold an entry for every tool that exists, or a caller naming a tool it was
	 * never offered gets "this tool declares no scope, which is a ConfigBox bug" instead of a refusal
	 * it can act on (ConfigboxMcpHelper::getScopeForTool()). So what EXISTS is decided once per
	 * request, and who may use it is decided per call - by `surfaces`, `requiresUser` and `available`,
	 * all of which are checked where the tool is offered and again where it is run.
	 *
	 * @return array<string, array> Normalised declarations, keyed by name.
	 */
	public static function getAllTools() {

		if (self::$tools !== NULL) {
			return self::$tools;
		}

		self::$tools = array();

		try {
			$returns = KenedoObserver::triggerEvent(self::EVENT, array());
		}
		catch (Exception $e) {
			KLog::log('Custom assistant tools: an observer threw, so there are none this request. '.$e->getMessage(), 'warning');
			$returns = array();
		}

		foreach ((array) $returns as $observerClass => $declared) {

			foreach ((array) $declared as $declaration) {

				$tool = self::normalizeTool($declaration, (string) $observerClass);

				if ($tool === NULL) {
					continue;
				}

				if (isset(self::$tools[$tool['name']])) {
					KLog::log('Custom assistant tool "'.$tool['name'].'" was declared twice; the one from '
						.$observerClass.' is ignored. A tool name is how the model asks for it, so it has to mean '
						.'one thing.', 'warning');
					continue;
				}

				self::$tools[$tool['name']] = $tool;

			}

		}

		return self::$tools;

	}

	/**
	 * The tools on offer on one surface, for the person this request is about.
	 *
	 * @param array $context See run() for what is in it. `surface` decides the set.
	 * @return array<string, array>
	 */
	public static function getToolsForSurface(array $context) {

		$surface = isset($context['surface']) ? (string) $context['surface'] : '';
		$offered = array();

		foreach (self::getAllTools() as $name => $tool) {

			if (!in_array($surface, $tool['surfaces'], true)) {
				continue;
			}

			if ($tool['requiresUser'] && !self::hasActingUser($context)) {
				continue;
			}

			if (!self::isAvailable($tool, $context)) {
				continue;
			}

			$offered[$name] = $tool;

		}

		return $offered;

	}

	/**
	 * The advisor's tool definitions for one surface - its own shape, with `input_schema`.
	 *
	 * @param array    $context See run().
	 * @param string[] $taken   Names core already uses on this surface; a clash is dropped, not renamed.
	 * @return array[]
	 */
	public static function getAdvisorToolDefinitions(array $context, array $taken = array()) {

		$definitions = array();
		$takenIndex = array_flip($taken);

		foreach (self::getToolsForSurface($context) as $name => $tool) {

			if (isset($takenIndex[$name])) {
				KLog::log('Custom assistant tool "'.$name.'" ('.$tool['observer'].') is not offered: ConfigBox has a '
					.'tool of that name. Rename yours - prefixing it with something of the store\'s own is the usual '
					.'way.', 'warning');
				continue;
			}

			$definitions[] = array(
				'name'         => $name,
				'description'  => $tool['description'],
				'input_schema' => $tool['schema'],
			);

		}

		return $definitions;

	}

	/**
	 * The storefront MCP's shape, merged into ConfigboxStorefrontMcpHelper::getTools() so that the
	 * scope table, the annotation table, the listing and the dispatch all pick them up with no further
	 * wiring. UNFILTERED, like getAllTools() and for the same reason - the listing and run() filter.
	 *
	 * @return array<string, array>
	 */
	public static function getStorefrontTools() {

		$read  = ConfigboxApiTokenHelper::scope(ConfigboxApiTokenHelper::AREA_SHOP, ConfigboxApiTokenHelper::LEVEL_VIEW);
		$write = ConfigboxApiTokenHelper::scope(ConfigboxApiTokenHelper::AREA_SHOP, ConfigboxApiTokenHelper::LEVEL_MANAGE);

		$tools = array();

		foreach (self::getAllTools() as $name => $tool) {

			if (!in_array('mcp', $tool['surfaces'], true)) {
				continue;
			}

			$tools[$name] = array(
				'summary'     => $tool['description'],
				'scope'       => $tool['writes'] ? $write : $read,
				'annotations' => array(
					'readOnlyHint'    => !$tool['writes'],
					'destructiveHint' => $tool['destructive'],
					'idempotentHint'  => $tool['idempotent'],
					// Closed by default: a tool that reaches a third party says so itself, and a host
					// that asks before an open-world call should be asking about the right ones.
					'openWorldHint'   => $tool['openWorld'],
				),
				'schema'      => $tool['schema'],
				'custom'      => true,
			);

		}

		return $tools;

	}

	/**
	 * @param string $name
	 * @return bool Whether a site declared a tool of this name.
	 */
	public static function isCustomTool($name) {
		$tools = self::getAllTools();
		return isset($tools[(string) $name]);
	}

	/**
	 * Runs one custom tool.
	 *
	 * ALWAYS THROWS ON A REFUSAL rather than returning one, because both callers already turn an
	 * exception into something their surface understands: the advisor's loop hands the model
	 * `{"error": "..."}` and keeps the conversation going, and the MCP transport answers a tool error.
	 * One rule, no per-surface error plumbing.
	 *
	 * @param string $name    The tool.
	 * @param array  $args    What the model sent.
	 * @param array  $context Where this is happening:
	 *                        `surface`        - one of SURFACES, required.
	 *                        `userId`         - the acting customer; the callback runs as them.
	 *                        `bound`          - MCP only: whether `userId` is a real customer rather
	 *                                           than the shared public user.
	 *                        `productId`      - the product in hand, where there is one.
	 *                        `cartPositionId` - the configuration in hand, where there is one.
	 *                        `conversationId` - advisor only, for a tool that wants to journal.
	 * @return array The callback's result, normalised. May carry `openUrl`, which the CALLER applies.
	 * @throws Exception On an unknown or withheld tool, a missing argument, or a callback that failed.
	 */
	public static function run($name, array $args, array $context) {

		$name = (string) $name;
		$tools = self::getAllTools();

		if (!isset($tools[$name])) {
			throw new Exception('Unknown tool "'.$name.'".');
		}

		$tool = $tools[$name];
		$surface = isset($context['surface']) ? (string) $context['surface'] : '';

		// REFUSED BY NAME, NOT MERELY WITHHELD FROM THE LISTING. A model may call a tool it never
		// listed - from a cached listing, or because another surface had it - and the answer must not
		// depend on whether it looked first.
		if (!in_array($surface, $tool['surfaces'], true)) {
			throw new Exception('"'.$name.'" is not available here. It is offered '
				.(count($tool['surfaces']) ? 'on: '.implode(', ', $tool['surfaces']) : 'nowhere').'.');
		}

		if ($tool['requiresUser'] && !self::hasActingUser($context)) {
			throw new Exception('"'.$name.'" needs a signed-in customer, and this conversation is not with one. '
				.'Ask them to sign in and offer it again.');
		}

		if (!self::isAvailable($tool, $context)) {
			throw new Exception('"'.$name.'" is not available to this customer. Do not offer it again in this '
				.'conversation, and do not describe what it would have done as though it were on the table.');
		}

		foreach ($tool['required'] as $required) {
			if (!array_key_exists($required, $args) || $args[$required] === NULL || $args[$required] === '') {
				throw new Exception('"'.$name.'" needs the "'.$required.'" argument.');
			}
		}

		$callback = $tool['callback'];

		try {
			$result = self::asUser($context, function() use ($callback, $args, $context) {
				return call_user_func($callback, $args, $context);
			});
		}
		catch (Throwable $e) {

			KLog::logException($e);
			KLog::log('Custom assistant tool "'.$name.'" ('.$tool['observer'].') threw: '.$e->getMessage(), 'error');

			// The model is told the tool failed, not what the stack looked like. It needs enough to
			// stop promising the visitor the outcome, and nothing more.
			throw new Exception('"'.$name.'" could not be completed: '.$e->getMessage());

		}

		return self::normalizeResult($result, $tool);

	}

	/**
	 * @param array $tool    A normalised declaration.
	 * @param array $context See run().
	 * @return bool Whether the store says this person may use it right now. A thrown `available` means no.
	 */
	protected static function isAvailable(array $tool, array $context) {

		if ($tool['available'] === NULL) {
			return true;
		}

		$available = $tool['available'];

		try {
			return (bool) self::asUser($context, function() use ($available, $context) {
				return call_user_func($available, $context);
			});
		}
		catch (Throwable $e) {
			KLog::logException($e);
			KLog::log('Custom assistant tool "'.$tool['name'].'" ('.$tool['observer'].'): its availability check threw, '
				.'so the tool is withheld this request. '.$e->getMessage(), 'error');
			return false;
		}

	}

	/**
	 * Runs $fn AS the customer this request is about, and puts the previous acting user back however
	 * we leave.
	 *
	 * WHY BOTH THE CALLBACK AND THE AVAILABILITY CHECK GO THROUGH THIS. On the advisor surfaces the
	 * acting user is the visitor already, so it is a no-op. Over MCP there is no session user at all
	 * until one is set - so a site's `BcHelper::userIsAgent()` with no argument, which is the obvious
	 * way to write an availability check, would be asking about nobody and answering false (or worse,
	 * about the shared public user and answering true). Establishing the user for BOTH halves means
	 * site code reads the same way on both surfaces and is right on both.
	 *
	 * Snapshot and restore, rather than set-and-leave, for the reason ConfigboxCliHelper::runTask()
	 * gives: several tools run in one process, and the next one must not inherit this one's user.
	 *
	 * @param array    $context See run(); `userId` is the customer.
	 * @param callable $fn
	 * @return mixed Whatever $fn returned.
	 */
	protected static function asUser(array $context, $fn) {

		$userId = isset($context['userId']) ? (int) $context['userId'] : 0;
		$snapshot = ConfigboxUserHelper::getUserIdSnapshot();

		try {

			if ($userId > 0) {
				ConfigboxUserHelper::setUserId($userId);
			}

			return call_user_func($fn);

		}
		finally {
			ConfigboxUserHelper::restoreUserIdSnapshot($snapshot);
		}

	}

	/**
	 * @param array $context See run().
	 * @return bool Whether there is a real person behind this request. Over MCP the shared public user
	 *              is NOT one, which is the same distinction ConfigboxStorefrontMcpHelper draws with
	 *              its `bound` flag - and the reason a write tool is refused an unbound connection.
	 */
	protected static function hasActingUser(array $context) {

		if (isset($context['bound'])) {
			return (bool) $context['bound'];
		}

		return (isset($context['userId']) && (int) $context['userId'] > 0);

	}

	/**
	 * @param mixed $result What the callback returned.
	 * @param array $tool   Its declaration, for the log line.
	 * @return array
	 * @throws Exception If it returned something that cannot be handed to a model.
	 */
	protected static function normalizeResult($result, array $tool) {

		if ($result === NULL || $result === true) {
			return array('ok' => true);
		}

		if (is_string($result)) {
			return array('ok' => true, 'text' => $result);
		}

		if (is_object($result)) {
			$result = get_object_vars($result);
		}

		if (!is_array($result)) {
			KLog::log('Custom assistant tool "'.$tool['name'].'" ('.$tool['observer'].') returned a '
				.gettype($result).'. A tool returns an array, a string, or nothing.', 'error');
			throw new Exception('"'.$tool['name'].'" answered in a shape this assistant cannot read. The store team '
				.'has been told; do not retry it.');
		}

		if (isset($result['openUrl'])) {

			$url = trim((string) $result['openUrl']);

			unset($result['openUrl']);

			// Carried as `url` whatever the surface does with it, so a model that cannot navigate can
			// still hand the address over, and one that can has the address in the reply as well.
			if ($url !== '') {
				$result['url'] = $url;
				$result['openUrl'] = $url;
			}

		}

		return $result;

	}

	/**
	 * Validates one declaration, or returns NULL after saying in the log what was wrong with it.
	 *
	 * @param mixed  $declaration
	 * @param string $observerClass For the log line - a site with several observers needs to know which.
	 * @return array|null
	 */
	protected static function normalizeTool($declaration, $observerClass) {

		if (!is_array($declaration)) {
			KLog::log('Custom assistant tool from '.$observerClass.' was skipped: a declaration must be an array.', 'warning');
			return NULL;
		}

		$name = isset($declaration['name']) ? (string) $declaration['name'] : '';

		// The name is what the model types back verbatim, and what every MCP client shows in its
		// permission prompt. Keep it boring, and keep it short - see MAX_NAME_LENGTH.
		if (!preg_match('/^[a-z][a-z0-9_]{2,'.(self::MAX_NAME_LENGTH - 1).'}$/', $name)) {
			KLog::log('Custom assistant tool from '.$observerClass.' was skipped: "'.$name.'" is not a usable name (a '
				.'lowercase letter, then letters, digits or underscores, 3 to '.self::MAX_NAME_LENGTH.' characters).', 'warning');
			return NULL;
		}

		$description = isset($declaration['description']) ? trim((string) $declaration['description']) : '';

		// Without a description the model has a name and no idea when to use it, which is worse than
		// not offering the tool: it either never calls it or calls it for the wrong thing.
		if ($description === '') {
			KLog::log('Custom assistant tool "'.$name.'" ('.$observerClass.') was skipped: it has no description, which '
				.'is the only thing the assistant reads to decide whether to call it.', 'warning');
			return NULL;
		}

		if (!isset($declaration['callback']) || !is_callable($declaration['callback'])) {
			KLog::log('Custom assistant tool "'.$name.'" ('.$observerClass.') was skipped: its `callback` is missing or '
				.'not callable. A tool that cannot run is not a tool.', 'warning');
			return NULL;
		}

		if (isset($declaration['available']) && !is_callable($declaration['available'])) {
			KLog::log('Custom assistant tool "'.$name.'" ('.$observerClass.') was skipped: its `available` is not '
				.'callable. Leave it out to offer the tool to everyone.', 'warning');
			return NULL;
		}

		$surfaces = array();

		foreach ((isset($declaration['surfaces']) ? (array) $declaration['surfaces'] : self::DEFAULT_SURFACES) as $surface) {

			$surface = (string) $surface;

			if (!in_array($surface, self::SURFACES, true)) {
				KLog::log('Custom assistant tool "'.$name.'" ('.$observerClass.'): surface "'.$surface.'" is not one of '
					.implode(', ', self::SURFACES).', so it is ignored.', 'warning');
				continue;
			}

			$surfaces[] = $surface;

		}

		if (!count($surfaces)) {
			KLog::log('Custom assistant tool "'.$name.'" ('.$observerClass.') was skipped: it names no surface it can be '
				.'offered on.', 'warning');
			return NULL;
		}

		$schema = (isset($declaration['schema']) && is_array($declaration['schema'])) ? $declaration['schema'] : array();

		$schema['type'] = 'object';

		// An empty property list has to be an OBJECT in the JSON, not an array: `"properties": []` is
		// rejected by the Anthropic API and by strict MCP clients alike. The same stdClass trick core's
		// own no-argument tools use.
		if (!isset($schema['properties']) || !is_array($schema['properties']) || !count($schema['properties'])) {
			$schema['properties'] = new stdClass();
		}

		$required = array();

		foreach ((isset($schema['required']) ? (array) $schema['required'] : array()) as $key) {

			$key = (string) $key;

			// A required argument the schema does not describe is a dead end: the model is told it must
			// send something and never told what. Dropped from `required` rather than skipping the
			// whole tool - the rest of it still works.
			if (!is_object($schema['properties']) && !isset($schema['properties'][$key])) {
				KLog::log('Custom assistant tool "'.$name.'" ('.$observerClass.'): "'.$key.'" is required but is not '
					.'among its properties, so the requirement is dropped.', 'warning');
				continue;
			}

			$required[] = $key;

		}

		if (count($required)) {
			$schema['required'] = $required;
		}
		else {
			unset($schema['required']);
		}

		return array(
			'name'        => $name,
			'title'       => isset($declaration['title']) ? trim((string) $declaration['title']) : $name,
			'description' => $description,
			'schema'      => $schema,
			'required'    => $required,
			'callback'    => $declaration['callback'],
			'available'   => isset($declaration['available']) ? $declaration['available'] : NULL,
			'surfaces'    => $surfaces,
			'writes'      => !empty($declaration['writes']),
			'destructive' => !empty($declaration['destructive']),
			'idempotent'  => !empty($declaration['idempotent']),
			'openWorld'   => !empty($declaration['openWorld']),
			'requiresUser'=> !empty($declaration['requiresUser']),
			'observer'    => (string) $observerClass,
		);

	}

	/**
	 * Drops the memo. For a test that registers an observer mid-run, and for a long-lived process
	 * (the MCP's stdio transport) that must not serve a stale list.
	 *
	 * @return void
	 */
	public static function forget() {
		self::$tools = NULL;
	}

}
