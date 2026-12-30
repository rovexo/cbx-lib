<?php
defined('CB_VALID_ENTRY') or die();

use Rovexo\CbxCore\Cbx;

// imports of package A
use Rovexo\CbxCore\Assistant\Advisor\Journal\Conversations;
use Rovexo\CbxCore\Assistant\Advisor\Journal\DiagnosticLog;
use Rovexo\CbxCore\Assistant\Advisor\Journal\JournalAccess;
use Rovexo\CbxCore\Assistant\Advisor\Journal\JournalRetention;
use Rovexo\CbxCore\Assistant\Advisor\Journal\PendingQuestions;
use Rovexo\CbxCore\Assistant\Advisor\Journal\ToolOutcomeLines;
use Rovexo\CbxCore\Assistant\Advisor\Journal\TurnEvents;
use Rovexo\CbxCore\Assistant\Advisor\Journal\TurnRecords;
use Rovexo\CbxCore\Assistant\Advisor\Panel\AdvisorPanel;
use Rovexo\CbxCore\Assistant\Advisor\Panel\PanelPlacement;
use Rovexo\CbxCore\Assistant\Advisor\Replies\AnswerMatchers;
use Rovexo\CbxCore\Assistant\Advisor\Replies\ChangeClaimChecks;
use Rovexo\CbxCore\Assistant\Advisor\Replies\ChoiceListChecks;
use Rovexo\CbxCore\Assistant\Advisor\Replies\CodeChecks;
use Rovexo\CbxCore\Assistant\Advisor\Replies\ModelTextRenderer;
use Rovexo\CbxCore\Assistant\Advisor\Replies\MoneyFigureChecks;
use Rovexo\CbxCore\Assistant\Advisor\Replies\ReplyAssembly;
use Rovexo\CbxCore\Assistant\Advisor\Replies\ReplyWords;
use Rovexo\CbxCore\Assistant\Advisor\Replies\RuleClaimChecks;
use Rovexo\CbxCore\Assistant\Advisor\Reviews\ConversationReviews;
use Rovexo\CbxCore\Assistant\Advisor\Reviews\DueConversations;
use Rovexo\CbxCore\Assistant\Advisor\Reviews\ReviewAnswers;
use Rovexo\CbxCore\Assistant\Advisor\Reviews\ReviewPrompt;
use Rovexo\CbxCore\Assistant\Advisor\Reviews\ReviewStorage;
use Rovexo\CbxCore\Assistant\Advisor\Reviews\ReviewSweep;
use Rovexo\CbxCore\Assistant\Advisor\Settings\AdvisorAvailability;
use Rovexo\CbxCore\Assistant\Advisor\Settings\AdvisorSettings;
use Rovexo\CbxCore\Assistant\Advisor\Settings\AdvisorSurfaces;
use Rovexo\CbxCore\Assistant\Advisor\Transport\ModelTransport;

// imports of package B
use Rovexo\CbxCore\Assistant\Advisor\Conversation\AdvisorTurns;
use Rovexo\CbxCore\Assistant\Advisor\Conversation\HistoryCleaning;
use Rovexo\CbxCore\Assistant\Advisor\Conversation\ModelRounds;
use Rovexo\CbxCore\Assistant\Advisor\Conversation\SelectionSnapshots;
use Rovexo\CbxCore\Assistant\Advisor\Tools\AnswerFacts;
use Rovexo\CbxCore\Assistant\Advisor\Tools\CartLineChooser;
use Rovexo\CbxCore\Assistant\Advisor\Tools\CartLineNaming;
use Rovexo\CbxCore\Assistant\Advisor\Tools\CartLines;
use Rovexo\CbxCore\Assistant\Advisor\Tools\ConfigurationSkus;
use Rovexo\CbxCore\Assistant\Advisor\Tools\RuntimeApi;
use Rovexo\CbxCore\Assistant\Advisor\Tools\SelectionPreviews;
use Rovexo\CbxCore\Assistant\Advisor\Tools\StatedSizes;
use Rovexo\CbxCore\Assistant\Advisor\Tools\ToolRunner;
use Rovexo\CbxCore\Assistant\Advisor\Tools\UnneededExtras;

// imports of package C
use Rovexo\CbxCore\Assistant\Advisor\Briefing\CatalogDigest;
use Rovexo\CbxCore\Assistant\Advisor\Briefing\ConfiguratorBriefing;
use Rovexo\CbxCore\Assistant\Advisor\Briefing\LanguageNotes;
use Rovexo\CbxCore\Assistant\Advisor\Briefing\LiveState;
use Rovexo\CbxCore\Assistant\Advisor\Briefing\PricingDigest;
use Rovexo\CbxCore\Assistant\Advisor\Briefing\ProductStructure;
use Rovexo\CbxCore\Assistant\Advisor\Briefing\RuleExplanations;
use Rovexo\CbxCore\Assistant\Advisor\Briefing\RuleSentences;
use Rovexo\CbxCore\Assistant\Advisor\Briefing\TurnBriefing;
use Rovexo\CbxCore\Assistant\Advisor\Finder\CatalogEntries;
use Rovexo\CbxCore\Assistant\Advisor\Finder\CatalogIndex;
use Rovexo\CbxCore\Assistant\Advisor\Finder\FinderBriefing;
use Rovexo\CbxCore\Assistant\Advisor\Finder\ListTitles;
use Rovexo\CbxCore\Assistant\Advisor\Finder\ProductDetails;
use Rovexo\CbxCore\Assistant\Advisor\Finder\ProductSearch;
use Rovexo\CbxCore\Assistant\Advisor\Knowledge\InformationReader;
use Rovexo\CbxCore\Assistant\Advisor\Knowledge\InformationSources;
use Rovexo\CbxCore\Assistant\Advisor\Knowledge\PromptText;
use Rovexo\CbxCore\Assistant\Advisor\ToolSet\SharedToolDefinitions;
use Rovexo\CbxCore\Assistant\Advisor\ToolSet\StoreToolDefinitions;
use Rovexo\CbxCore\Assistant\Advisor\ToolSet\ToolDefinitions;

/**
 * The configurator chat advisor: a Claude-backed assistant the store visitor can talk to about the
 * product they are configuring - and that can DO things, not just talk. It answers from the
 * product's own structure (questions, answers, prices, descriptions) and acts through the same
 * visitor-scope runtime API the configurator page itself uses, all the way to the cart.
 *
 * ARCHITECTURE
 * ------------
 * One HTTP round trip per visitor message: the panel POSTs the (trimmed) conversation to
 * ConfigboxControllerChatadvisor::sendMessage, this helper runs the Claude tool-use loop
 * SERVER-SIDE within that request, and the reply plus a stateChanged flag go back to the panel.
 *
 * The tools are thin wrappers over ConfigboxControllerConfiguratorpage's API tasks
 * (setSelection, getConfiguration, explainQuestion, addConfigurationToCart), executed in-process
 * through ConfigboxCliHelper::runTask() WITHIN THE VISITOR'S OWN REQUEST AND SESSION. That is the
 * whole reconciliation story: the assistant's selections land in the exact same session state the
 * page reads, every ownership and validity guard of the API stays in force
 * (requireOwnedPosition(), questionBelongsToProduct(), isSelectableValue(), the confirmation
 * flow), and afterwards the panel re-renders the page through the configurator's own
 * switchPage(), which re-reads that state. Two clients of one API - no second source of truth.
 *
 * SECURITY
 * --------
 * - The API key lives in data/store/private/settings/chatadvisor.json - gitignored, never
 *   web-served (deny rules), never sent to the browser. Without the file the feature is OFF and
 *   the page renders no panel.
 * - The assistant can only do what the visitor's own browser could: configure the visitor's own
 *   cart position. No admin surface, no catalog writes, no other user's data. runTask() runs as
 *   the session's current user - no impersonation parameter is ever passed.
 * - Visitor input goes into MESSAGES, never into the system prompt. Prompt-injection through chat
 *   can therefore at worst call the visitor-scope tools above - the same things the visitor's own
 *   clicks could do.
 *
 * TOKEN ECONOMY
 * -------------
 * Model and budget come from the settings file (default: Haiku, small maxTokens). The product
 * digest - the big block - is a separate system message with cache_control, so Anthropic's prompt
 * caching pays for it once per conversation, not once per message. History is capped, tool
 * results are projected down to what the assistant needs, and tool exchanges are not replayed in
 * later panel messages.
 *
 * @see ConfigboxControllerChatadvisor      the HTTP endpoint
 * @see assets/javascript/chatadvisor.js    the panel
 * @see docs/technical/com_configbox_chat_advisor.md
 */
class ConfigboxChatAdvisorHelper {

	const CBX_FACADE = true;

	/** The catalog digest's pricing block lists at most this many calculations. */
	const PRICING_DIGEST_MAX_CALCULATIONS = 40;

	/** A matrix with more cells than this is summarised to its breakpoints and value range. */
	const PRICING_DIGEST_MAX_MATRIX_CELLS = 150;

	/** A code calculation is cut after this many characters. */
	const PRICING_DIGEST_MAX_CODE_CHARS = 1500;

	/** Hard stop for the tool-use loop within one visitor message. */
	const MAX_TOOL_ROUNDS = 8;

	/** Messages of history the panel may replay (older ones are dropped server-side too). */
	const MAX_HISTORY_MESSAGES = 16;

	/** Characters per history message before truncation. */
	const MAX_MESSAGE_CHARS = 4000;

	/**
	 * The persona a BACK-OFFICE conversation carries, and the one thing that tells this journal's
	 * storefront rows from its authoring ones.
	 *
	 * The journal is shared: the back-office authoring assistant writes conversations, turns and
	 * events into these same tables, because they are the right shape for it and a second set would
	 * drift. What must NOT be shared is everything downstream of a shopper conversation - the
	 * lessons-learned sweep, the reconciler that turns lessons into recommendations, and the vendor
	 * relay that can send those to the CBX Insights Hub. An admin describing their own catalog to
	 * their own assistant did not consent to any of that, and the text is about the store's internals
	 * rather than about a visitor's experience of it, so it would be both a disclosure and noise.
	 *
	 * It is a safe discriminator because the storefront's persona is a closed choice list - advisor,
	 * sales, consultant (buildSystemBlocks()) - and "author" is not on it and cannot be selected.
	 *
	 * @see ConfigboxAdminAssistantHelper
	 */
	const PERSONA_AUTHOR = 'author';


	/**
	 * Caps on what one plugged-in product information source may contribute.
	 *
	 * Two numbers because the two modes cost differently. An INLINE source sits in the cached prefix
	 * of every message of every conversation, so it is kept small enough that a store cannot double
	 * its own bill with one generous `content`. A FETCHED one is read on demand, once, when the
	 * conversation actually needs it, so it can be far larger before refusing it is worth the
	 * trouble. Both truncate with a note rather than dropping: a partial manual still answers most
	 * questions about it.
	 *
	 * @see getProductInformationSources()
	 */
	const INFORMATION_INLINE_MAX_BYTES = 20000;
	const INFORMATION_FETCH_MAX_BYTES = 120000;

	/**
	 * How many products the catalog index may carry, and how long one summary line may be.
	 *
	 * 250 x ~300 characters is a brief of roughly 20-25k tokens at the extreme - a lot, but it buys
	 * an assistant that knows the catalog without being asked, which is the entire point of the
	 * product finder. Past that the index is capped and find_products becomes the way in: paying
	 * for a 2000-product catalog on every turn to answer one question is the trade going the wrong
	 * way. Most stores are nowhere near either number.
	 *
	 * @see getCatalogIndex()
	 */
	const CATALOG_INDEX_MAX_PRODUCTS = 250;
	// 420, raised from 300 once a real catalog showed what 300 buys. A store's summary callback is
	// asked for the most useful line about a product that exists, and the useful line is facts AND a
	// sentence - what it is for, how it mounts, how much light, what colour temperature. At 300 the
	// facts lost: on a 206-product catalog, 141 summaries hit the cap with marketing prose and
	// the fact tail was cut off entirely, leaving the model to tell a dozen siblings apart by their
	// intro text. The cost of the extra 120 characters is small and paid once rather than per
	// message: the catalog block carries cache_control, is identical for every visitor with the same
	// price visibility, and is read from the prompt cache on all but the first request.
	const CATALOG_INDEX_SUMMARY_CHARS = 420;

	/** How much of a product's AI advice the catalogue brief carries; get_product_details has all of it. */
	const CATALOG_INDEX_ADVICE_CHARS = 200;

	/** @var array|null Memo for getSettings() */
	protected static $settings = null;

	/** @var array[] Memo for getProductInformationSources(), keyed by product id */
	protected static $memoInformationSources = array();

	/** @var array[]|null Memo for getCatalogIndex() */
	protected static $memoCatalogIndex = null;

	/** @var array[]|null Memo for getCatalogInformationSources() */
	protected static $memoCatalogSources = null;

	/** @var string[]|null Memo for getListTitles() */
	protected static $memoListTitles = null;

	/** @var bool[] Memo for isConfigured()'s availability veto, keyed by surface */
	protected static $memoAvailable = array();

	/**
	 * Whether the advisor is configured AND available to the visitor making this request.
	 *
	 * THE ONE GATE. The configurator and cart views ask it before rendering the panel and before
	 * loading its CSS and its init call, and sendMessage() asks it before accepting a message - so a
	 * `false` here removes the feature rather than hiding it: no panel, no assets, and an endpoint
	 * that refuses. That is why the per-visitor veto belongs here and not in a template, where
	 * "hidden" would mean "still reachable by anyone who knows the URL, still spending your tokens".
	 *
	 * `onConfigboxChatAdvisorIsAvailable` lets a site decide WHO gets it: return false to withhold.
	 * A store rolling the assistant out to staff first, to one customer group, or to a country, does
	 * it here. An observer that returns anything else - or does not implement the method - has no
	 * opinion, so a site that wants no restriction writes nothing and nothing changes.
	 *
	 * A THROWING OBSERVER WITHHOLDS. Failing open would mean a typo silently reopens the assistant to
	 * everyone, which is the one outcome a staged rollout cannot tolerate; failing closed is visible
	 * within a minute and costs nobody anything but the feature. Logged as an error either way.
	 *
	 * @return bool
	 */
	public static function isConfigured($surface = 'configurator') {
		return Cbx::get(AdvisorAvailability::class)->isAvailable((string) $surface);
	}

	/**
	 * The canonical name of a surface, for the one place that has to agree with every other.
	 *
	 * Anything unrecognised becomes 'configurator' - the most restricted surface, the one whose
	 * tools cannot reach the cart and cannot propose products. A typo in a caller must lose
	 * capability, never gain it.
	 *
	 * @param string $surface
	 * @return string 'configurator', 'cart', 'productlist', 'checkout' or 'quoterequest'
	 */
	public static function normalizeSurface($surface) {
		return Cbx::get(AdvisorSurfaces::class)->normalize((string) $surface);
	}

	/**
	 * The corner of the window the advisor's button and panel stand in (setting ai_advisor_corner). A visitor
	 * who moved the panel to the other side keeps their side (configbox/chatadvisor).
	 *
	 * An observer can choose another one per page: onConfigboxGetChatAdvisorCorner($corner, $surface). The last
	 * one that returns a corner decides.
	 *
	 * @param string $surface 'configurator', 'cart' or 'productlist'
	 * @return string 'bottom_right', 'bottom_left', 'top_right' or 'top_left'
	 */
	public static function getCorner($surface) {
		return Cbx::get(PanelPlacement::class)->getCorner($surface);
	}

	/**
	 * The small script for pages that don't render the panel themselves: the website's own pages (a guide,
	 * "About us") and ConfigBox pages without the advisor. It loads the panel - the product finder - only where
	 * the visitor arrives through a link in one of the advisor's replies, or goes on to a page of the website
	 * with a conversation open. Everybody else gets these few lines and nothing more: no request, no session.
	 *
	 * The two storage keys and the matching rule are configbox/chatadvisor's (takeLinkRecord()).
	 *
	 * @param bool $alsoOpenConversation Whether an open conversation is reason enough (the website's pages). Where
	 *                                   it is not (the checkout, the account), a page reached through a reply's
	 *                                   link keeps the panel when it is loaded again.
	 * @return string JavaScript, '' where the product finder is off. Whether THIS visitor gets it is asked when the
	 *                panel is loaded (isConfigured()): a site's own check may need the session, and these few
	 *                lines are on every page.
	 */
	public static function getPageScript($alsoOpenConversation) {
		return Cbx::get(PanelPlacement::class)->getPageScript((bool) $alsoOpenConversation);
	}

	/**
	 * Whether THIS visitor would be shown a sign-in note instead of a configurator: the store runs
	 * the configurator for signed-in customers only and nobody is signed in. The product finder
	 * reads it to say so before the handover (see buildCatalogSystemBlocks and open_configurator);
	 * the answer itself is ConfigboxPermissionHelper's, memoised there per request.
	 *
	 * @return bool
	 */
	public static function visitorMustSignInToConfigure() {
		return Cbx::get(AdvisorAvailability::class)->visitorMustSignIn();
	}

	/** @var object|null The #__cbx_config_ai row, read once per request */
	protected static $configRow = null;

	/**
	 * Forgets the settings this helper remembers - after they were stored (with CbSettings::reload()).
	 *
	 * @return void
	 */
	public static function resetSettings() {
		Cbx::get(AdvisorSettings::class)->forget();
	}

	/**
	 * The AI settings, as an object whose properties are the `ai_*` columns.
	 *
	 * HISTORY, BECAUSE THE SHAPE IS ODD ON PURPOSE. These are `storeExternally` fields in their own
	 * table (#__cbx_config_ai), and CbSettings used to run one flat
	 * `SELECT * FROM #__cbx_config` - a table with no `ai_` columns at all. So
	 * `CbSettings::get('ai_…')` silently returned NULL for every one of them and everything the admin
	 * saved here was ignored at runtime; on dev machines the legacy chatadvisor.json masked it by
	 * supplying the key. This method existed to route around that.
	 *
	 * **CbSettings reads external tables now** (@see CbSettings::loadExternalSettings), so it is the
	 * single source and this is a projection of it rather than a second query. Kept as a method
	 * because half a dozen call sites read properties off the object it returns, and because
	 * "the advisor's settings" is a useful thing to name; deleted the duplicate READ, which is what
	 * could actually drift.
	 *
	 * That "reads external tables now" is held by a test rather than by this sentence:
	 * tests/specs/api/agent-storefront-settings.spec.ts flips settings stored the same way and
	 * requires the surface to change, so a regression there fails the suite rather than quietly
	 * making this docblock wrong - which is exactly how its predecessor rotted.
	 *
	 * @return object Never null - an install whose migration has not run yields an empty object, and
	 *                the code defaults at each call site then apply exactly as before.
	 */
	public static function getConfigRow() {
		return Cbx::get(AdvisorSettings::class)->getRow();
	}

	/**
	 * @param object $row
	 * @param string $key
	 * @return string
	 */
	protected static function readSetting($row, $key) {
		return is_object($row) ? Cbx::get(AdvisorSettings::class)->readSetting($row, (string) $key) : '';
	}

	/**
	 * The wishlist items already filed in a conversation, as one line each - what the model gets
	 * shown so it does not file the same gap twice across turns.
	 *
	 * @param int $conversationId
	 * @return string[] "- title (category)" lines, oldest first
	 */
	protected static function getFiledWishSummaries($conversationId) {
		return Cbx::get(PendingQuestions::class)->getFiledWishSummaries((int) $conversationId);
	}

	/**
	 * The feature's settings, from the store settings' "AI Configurator Assistant" group
	 * (its own table #__cbx_config_ai), with a legacy JSON-file override.
	 *
	 * @return array{enabled: bool, apiKey: string, model: string, maxTokens: int, persona: string,
	 *               greeting: string, houseRules: string, mayAddToCart: bool, mayDrivePage: bool, mayAssistCheckout: bool,
	 *               corner: string, mayEditCart: bool, rateLimit: int, journal: bool, journalToFile: bool,
	 *               autoAnalyze: bool}
	 */
	public static function getSettings() {
		return Cbx::get(AdvisorSettings::class)->get();
	}

	/**
	 * Every provider's stored key, decrypted, by its setting name (ConfigboxAiModels: `keySetting`).
	 * Empty for a provider without one. Read through ConfigboxAiGateway::getKey(), which also applies
	 * the chatadvisor.json overrides.
	 *
	 * @return string[]
	 */
	public static function getProviderKeys() {
		return Cbx::get(AdvisorSettings::class)->getProviderKeys();
	}

	/**
	 * Handles one visitor message: runs the Claude tool-use loop and returns the reply plus what
	 * happened to the configuration on the way.
	 *
	 * Every turn writes a diagnostic block to logs/custom_chatadvisor.log - context, the
	 * selections before and after, the model's reasoning, every tool call with its outcome, the
	 * structured list of selections made, token usage, and any capability wishes the model
	 * reported. That log is the feedback loop for iterating on the advisor.
	 *
	 * @param int $cartPositionId The visitor's cart position (ownership is enforced by every tool)
	 * @param int $productId The product being configured
	 * @param array $history Conversation as [{role: 'user'|'assistant', content: string}, ...],
	 *                       newest last, the new visitor message included
	 * @param string $pageUrl The configurator page URL the panel sits on, for the journal
	 * @param string $conversationRef The journal reference (CADV-…) the panel echoes back, or ''
	 *                                for a new conversation
	 * @param string $surface 'configurator', 'cart' or 'productlist' - which panel sent this
	 * @param string $pageContext What the HOST PAGE says about itself (productlist surface only):
	 *                            the panel's data-chatadvisor-page-context, set by the page that
	 *                            rendered it. '' from a plain product list.
	 * @return array{reply: string, stateChanged: bool, addedToCart: bool, cartChanged: bool,
	 *               redirectUrl: string, conversationRef: string}
	 * @throws Exception on configuration or API failure
	 */
	public static function handleMessage($cartPositionId, $productId, array $history, $pageUrl = '', $conversationRef = '', $surface = 'configurator', $pageContext = '') {
		return Cbx::get(AdvisorTurns::class)->handle((int) $cartPositionId, (int) $productId, $history, (string) $pageUrl, (string) $conversationRef, (string) $surface, (string) $pageContext);
	}

	/**
	 * Finds the journal conversation the panel refers to, or starts a new one.
	 *
	 * The panel echoes the reference it was handed; the server stays authoritative. A reference
	 * that does not exist or belongs to ANOTHER cart position (a stale echo, or someone pasting a
	 * foreign id) starts a fresh conversation rather than appending to the wrong record.
	 *
	 * ONE CONVERSATION FROM THE PRODUCT FINDER TO THE CART. The panel carries its transcript from
	 * the finder onto the configurator it hands over to (and from there to the cart, as it always
	 * did), and the journal row has to follow, or the admin reads a conversation that stops at
	 * "opening the configurator for you" and a second one that starts mid-sentence. So a row the
	 * finder started - bound to nothing, position 0 - is BOUND to the first configuration it
	 * reaches, and a turn made back on the finder (position forced to 0 there) keeps appending to
	 * the row it belongs to rather than measuring the finder's zero against the row's position.
	 * What still starts a fresh row is the one case that is a different conversation: a reference
	 * bound to one configuration arriving with another.
	 *
	 * @param string $reference As echoed by the panel, or ''
	 * @param int $cartPositionId
	 * @param int $productId
	 * @param string $pageUrl
	 * @param array $settings
	 * @param string $surface Which panel sent the message (see handleMessage)
	 * @return object The conversation row (id, reference, and the aggregate columns)
	 * @throws Exception when the row cannot be created
	 */
	protected static function resolveConversation($reference, $cartPositionId, $productId, $pageUrl, array $settings, $surface = 'configurator') {
		return Cbx::get(Conversations::class)->resolve((string) $reference, (int) $cartPositionId, (int) $productId, (string) $pageUrl, $settings, (string) $surface);
	}

	/** Session: the conversations this visitor started before having a user. */
	const STARTED_KEY = 'chatadvisor_started';

	/**
	 * @param int $conversationId
	 * @return bool Whether the conversation began in this session, by a visitor without a user
	 */
	protected static function isStartedHere($conversationId) {
		return Cbx::get(Conversations::class)->isStartedHere((int) $conversationId);
	}

	/**
	 * Writes the turn row and rolls its numbers up onto the conversation - the aggregates the
	 * journal list filters and sorts by.
	 *
	 * Never throws: the journal must not take the conversation down with it.
	 *
	 * @param object $conversation As returned by resolveConversation()
	 * @param array $diag The turn's diagnostic data
	 * @param stdClass $turn The turn's outcome collector
	 */
	protected static function persistTurn($conversation, array $diag, $turn) {
		Cbx::get(TurnRecords::class)->persist(is_object($conversation) ? $conversation : new stdClass(), $diag, is_object($turn) ? $turn : null);
	}

	/**
	 * Writes one turn's events - the queryable record of everything that happened in it.
	 *
	 * One row per reasoning line, tool call, selection/cart action, capability wish, unfulfilled
	 * visitor request, dropped confirmation flag and error. This is what makes questions like
	 * "every refused selection", "which tool errors most" or "all unfulfilled requests by
	 * category" plain SQL instead of a JSON walk - for the admin journal and for the analysis
	 * agent reading through the MCP server alike.
	 *
	 * @param int $turnId
	 * @param int $conversationId
	 * @param array $diag The turn's diagnostic data
	 */
	protected static function persistEvents($turnId, $conversationId, array $diag) {
		Cbx::get(TurnEvents::class)->persist((int) $turnId, (int) $conversationId, $diag);
	}

	/**
	 * The CURRENT CONFIGURATION note that rides with the visitor's message (see handleMessage()).
	 *
	 * @param string[] $selectionLines getSelectionsSummary()'s lines
	 * @return string
	 */
	protected static function buildConfigurationNote(array $selectionLines) {
		return Cbx::get(TurnBriefing::class)->buildConfigurationNote($selectionLines);
	}

	/**
	 * What the model is told about a configuration at the start of a turn, without asking it
	 * anything: the system blocks and the note that rides with the visitor's message - the same
	 * builders handleMessage() uses, in the same order.
	 *
	 * The seam the payload-level specs read (testautomation::getAdvisorBriefing). What the advisor
	 * KNOWS is decided here; what it SAYS is the model's business and is never asserted on.
	 *
	 * @param int $productId
	 * @param int $cartPositionId
	 * @return array {selections: string[], messageNote: string, system: string[]}
	 */
	public static function getTurnBriefing($productId, $cartPositionId) {
		return Cbx::get(TurnBriefing::class)->get((int) $productId, (int) $cartPositionId);
	}

	/**
	 * The configuration half of a turn's payload: the selections snapshot (also the journal's
	 * "before"), the note that rides with the visitor's message, and the system blocks.
	 *
	 * @param int $productId
	 * @param int $cartPositionId
	 * @return array {selections: string[], messageNote: string, systemBlocks: array[]}
	 */
	protected static function buildTurnContext($productId, $cartPositionId) {
		return Cbx::get(TurnBriefing::class)->buildContext((int) $productId, (int) $cartPositionId);
	}

	/**
	 * The current selections of a position, compact and human-friendly - one line per answered
	 * question, plus completeness and the total. Used for the diagnostic log's before/after blocks.
	 *
	 * @param int $cartPositionId
	 * @return string[] Lines
	 */
	protected static function getSelectionsSummary($cartPositionId) {
		return Cbx::get(SelectionSnapshots::class)->getSummary((int) $cartPositionId);
	}

	/**
	 * The preset default selection per question, as a comparable selection string: the default
	 * answer's id for choice questions (skipped when several answers are flagged - ambiguous),
	 * else the question's non-empty default_value for free-input questions.
	 *
	 * @param int[] $questionIds
	 * @return string[] questionId => default selection string
	 */
	protected static function getQuestionDefaults(array $questionIds) {
		return Cbx::get(SelectionSnapshots::class)->getQuestionDefaults($questionIds);
	}

	/**
	 * One compact outcome line for a tool call, for the diagnostic log.
	 *
	 * @param string $name Tool name
	 * @param array $result What the tool returned
	 * @return string
	 */
	protected static function summarizeToolResult($name, array $result) {
		return Cbx::get(ToolOutcomeLines::class)->summarize((string) $name, $result);
	}

	/**
	 * Writes one turn's diagnostic block to logs/custom_chatadvisor.log.
	 *
	 * Human-first formatting: an operator reads this to understand what the advisor did and why,
	 * and to collect its capability wishes for the next iteration. The one machine-ish part is the
	 * `selections made` JSON, which is grep-able and parseable.
	 *
	 * @param array $diag As assembled in handleMessage()
	 */
	protected static function writeDiagnosticLog(array $diag) {
		Cbx::get(DiagnosticLog::class)->write($diag);
	}

	/**
	 * Whether the CURRENT user may see the diagnostic journal.
	 *
	 * The journal shows visitor conversations verbatim - stricter than the general admin area:
	 * Joomla limits it to SUPER USERS (core.admin), WordPress to administrators (manage_options) -
	 * both are what the platform's platformUserIsSuperUser() expresses. On Magento 2 (and
	 * standalone) that check concerns CUSTOMERS and is always false, so there the admin area's own
	 * ACL - which every admin controller already enforces - is the whole gate: a regular admin.
	 *
	 * One policy, two call sites: the controller's isAuthorized() and the admin menu (no link for
	 * someone the controller would refuse).
	 *
	 * @return bool
	 */
	public static function currentUserMayViewJournal() {
		return Cbx::get(JournalAccess::class)->currentUserMayView();
	}

	/**
	 * The same policy for a named back-office user - the back-office assistant asks it for the
	 * administrator it acts for (ConfigboxMcpBackOfficeHelper::actingUserMayViewJournal()).
	 *
	 * @param int $platformUserId
	 * @return bool
	 */
	public static function userMayViewJournal($platformUserId) {
		return Cbx::get(JournalAccess::class)->userMayView((int) $platformUserId);
	}

	/**
	 * Writes (or rewrites) a conversation's lessons-learned analysis.
	 *
	 * One Claude call over the whole conversation - transcript, tool trace, refusals, errors and
	 * the capability wishes - producing a compact review a later ANALYSIS AGENT reads in bulk: the
	 * point is collecting improvement potential that only surfaces in real-world interactions.
	 * Stored on the conversation row (readable through the admin UI and the MCP chat-conversation
	 * entity) and appended to logs/custom_chatadvisor_lessons.log as the cumulative stream.
	 *
	 * @param int $conversationId
	 * @return string The lessons text
	 * @throws Exception when the conversation is missing, the advisor unconfigured, or the API fails
	 */
	public static function analyzeConversation($conversationId) {
		return Cbx::get(ConversationReviews::class)->analyze((int) $conversationId);
	}

	/**
	 * The paid request of a review. A failure is kept on the conversation before it is thrown on, so that the scheduled
	 * analysis does not send it without end (ConfigboxChatReviewAttemptsHelper).
	 *
	 * @param object $conversation needs id
	 * @param array  $payload
	 * @return array The Messages API response
	 * @throws Exception
	 */
	protected static function requestReview($conversation, array $payload) {
		return Cbx::get(ConversationReviews::class)->request(is_object($conversation) ? $conversation : new stdClass(), $payload);
	}

	/**
	 * The review of an AI agent's session: one Claude call over what the agent did, what was refused
	 * or failed, where it went in circles, and what it said itself.
	 *
	 * @param int $conversationId
	 * @return string The lessons text
	 * @throws Exception when the session is missing, there is no API key, or the API fails
	 */
	protected static function analyzeAgentSession($conversationId) {
		return Cbx::get(ConversationReviews::class)->analyzeAgentSession((int) $conversationId);
	}

	/**
	 * The second half of the analysis: reads the model's answer and writes the review to the
	 * conversation - the text, the structure where the answer had one, the tone. On its own so the
	 * path from "an answer arrived" to "the row holds the review" can be run with an answer that
	 * no model was asked for (the test suite does; nothing else should). An answer without a review is kept on the
	 * conversation as a failed attempt (ConfigboxChatReviewAttemptsHelper).
	 *
	 * @param object $conversation needs id, reference, product_id
	 * @param array $response The Messages API response
	 * @return string The lessons text
	 * @throws Exception when the answer holds no review
	 */
	public static function storeAnalysisResponse($conversation, array $response) {
		return Cbx::get(ReviewStorage::class)->store(is_object($conversation) ? $conversation : new stdClass(), $response);
	}

	/**
	 * The categories a review sorts its findings into: the stakeholders of the recommendation
	 * backlog, in their display order. One vocabulary for both, so a finding and the
	 * recommendation it feeds are filed under the same name.
	 *
	 * @return string[]
	 * @see ConfigboxChatOutreachHelper::STAKEHOLDERS
	 */
	public static function getLessonCategories() {
		return Cbx::get(ReviewPrompt::class)->getCategories();
	}

	/**
	 * @return string
	 */
	protected static function buildAnalysisSystemPrompt() {
		return Cbx::get(ReviewPrompt::class)->getInstructions();
	}

	/**
	 * The tool the analysis answers with - the review's shape as a schema.
	 *
	 * @return array
	 */
	protected static function getAnalysisToolDefinition() {
		return Cbx::get(ReviewPrompt::class)->getToolDefinition();
	}

	/**
	 * Reads the analysis answer: the record_review call, validated - or, when the model answered in
	 * text after all, that text as a review without categories (how every review looked before
	 * 3.8.51, and what the screens still show under a plain heading).
	 *
	 * @param array $response
	 * @return array lessons (string), structured (array|null), satisfaction, satisfactionNote
	 */
	public static function parseAnalysisResponse(array $response) {
		return Cbx::get(ReviewAnswers::class)->parse($response);
	}

	/**
	 * Models now and then send the list of findings, or the whole review, as JSON TEXT in `findings` (seen
	 * with Sonnet 5, December 2026). The review is complete and paid for, so it is read from there. What is
	 * filled in beside `findings` counts before what is inside it.
	 *
	 * @param array $input the record_review call's input
	 * @return array the input with `findings` as a list, where the text could be read
	 */
	protected static function unwrapReviewInput(array $input) {
		return Cbx::get(ReviewAnswers::class)->unwrapInput($input);
	}

	/**
	 * A review's structure, checked: what is stored in `lessons_structured` and what the screens
	 * render. Takes the tool's input (a flat list of findings, each naming its category) or the
	 * stored form (findings keyed by category) and returns the stored form:
	 *
	 *   {"version": 1, "summary": "...", "findings": {"catalog": [{"headline": "...", "detail": "...", "quote": "..."}], ...}}
	 *
	 * Categories with nothing in them are absent; a finding without a headline or with a category
	 * nobody owns is dropped; `quote` is absent when there is none.
	 *
	 * @param mixed $input decoded JSON
	 * @return array|null null when there is neither a summary nor a finding
	 */
	public static function normalizeStructuredLessons($input) {
		return Cbx::get(ReviewAnswers::class)->normalize($input);
	}

	/**
	 * A structured review as plain text - what goes into `lessons_learned` beside the structure.
	 *
	 * Everything that read the prose keeps reading this: the journal's search, the reconciler that
	 * folds reviews into the recommendation backlog (it gets the findings already filed under the
	 * backlog's own stakeholder keys), the Markdown export, the lessons log and the API's
	 * chat-conversation entity.
	 *
	 * @param array $structured as normalizeStructuredLessons() returns it
	 * @return string
	 */
	public static function renderStructuredLessonsAsText(array $structured) {
		return Cbx::get(ReviewAnswers::class)->renderAsText($structured);
	}

	/**
	 * Analyzes every conversation that is idle and not yet analyzed - the cron/CLI entry.
	 *
	 * Idle means no turn for $idleMinutes: an active conversation would get a premature review
	 * that the next turn invalidates. Failures are logged per conversation and do not stop the
	 * sweep.
	 *
	 * One run at a time: a run that finds another one going returns `skipped: running` and touches
	 * nothing. Every run leaves a record of when it ran and how it ended.
	 * @see ConfigboxChatAnalysisScheduleHelper
	 *
	 * @param int $idleMinutes
	 * @param int $max Per run, a lid on API spend
	 * @param string|null $trigger ConfigboxChatAnalysisScheduleHelper::TRIGGER_*; default: schedule from the console, manual otherwise
	 * @return array{analyzed: string[], failed: string[], pruned: int, skipped?: string} References
	 * @see self::analyzeIdleConversations() - the method itself follows pruneJournal() below
	 */
	/**
	 * Deletes journalled conversations past the retention window.
	 *
	 * The journal keeps what visitors TYPED, so an install running the advisor accumulates personal
	 * text indefinitely - a privacy liability well before it is a disk one, and the one open item
	 * the journal spec deliberately left unimplemented rather than inventing a policy.
	 *
	 * The policy is the admin's: a number of days, 0 meaning keep everything, which is the default so
	 * an upgrade never silently deletes an existing corpus. Turns and events go with their
	 * conversation - they are FK children with ON DELETE CASCADE - and the aggregate counters live on
	 * the conversation row, so a pruned corpus stays internally consistent.
	 *
	 * NOT THE AUTHORING ASSISTANT'S CONVERSATIONS. They share these tables, and this used to delete them
	 * on the storefront's schedule - a privacy setting about visitors deciding how long an
	 * administrator's build history lasts. They have their own rule now.
	 * @see ConfigboxAdminAssistantHelper::pruneExpiredConversations()
	 *
	 * @param int $retentionDays 0 to keep everything
	 * @return int conversations deleted
	 */
	public static function pruneJournal($retentionDays) {
		return Cbx::get(JournalRetention::class)->prune((int) $retentionDays);
	}

	/**
	 * The analysis sweep: reviews what is due, folds the reviews into the backlog, relays.
	 *
	 * @param int         $idleMinutes
	 * @param int         $max     The lid on reviews per run - conversations and agent sessions together.
	 * @param string|null $trigger
	 * @param string      $source  Whose to review: `both` (default), `human` (visitor conversations
	 *                             only) or `agent` (sessions of customers' AI agents only).
	 * @param bool        $withGivenUp also reviews that failed and wait or were given up, after all others - only when a
	 *                             person asked for this run, never for a job or an AI agent: each is a paid request.
	 * @return array analyzed, failed, pruned, skipped
	 */
	public static function analyzeIdleConversations($idleMinutes = 30, $max = 20, $trigger = null, $source = 'both', $withGivenUp = false) {
		return Cbx::get(ReviewSweep::class)->run((int) $idleMinutes, (int) $max, ($trigger === null) ? null : (string) $trigger, (string) $source, (bool) $withGivenUp);
	}

	/**
	 * Which conversations are due for their review: never analysed or analysed before the last
	 * turn, a shopper's, and quiet for $idleMinutes - and not waiting after a failed review, or given up.
	 *
	 * @param int $idleMinutes
	 * @param string $source
	 * @param bool $withGivenUp leaves the last point out
	 * @return string SQL condition over #__cbx_chat_conversations
	 */
	protected static function getDueConversationsCondition($idleMinutes, $source = 'both', $withGivenUp = false) {
		return Cbx::get(DueConversations::class)->getCondition((int) $idleMinutes, (string) $source, (bool) $withGivenUp);
	}

	/**
	 * @param int $conversationId
	 * @return bool Whether this conversation (or agent session) waits for its review right now,
	 *              leaving the idle time aside.
	 */
	public static function isConversationDue($conversationId) {
		return Cbx::get(DueConversations::class)->isDue((int) $conversationId);
	}

	/**
	 * @param int $idleMinutes
	 * @return int how many conversations wait for their review
	 */
	public static function countIdleConversationsDue($idleMinutes = 30, $source = 'both') {
		return Cbx::get(DueConversations::class)->countDue((int) $idleMinutes, (string) $source);
	}

	/**
	 * The sweep itself - analyzeIdleConversations() without the lock and the run record.
	 *
	 * @param int $idleMinutes
	 * @param int $max
	 * @param string $source
	 * @param bool $withGivenUp
	 * @return array analyzed (string[]), failed (string[]), pruned (int), skipped ('auto-analyze-off', when it is)
	 */
	protected static function sweepIdleConversations($idleMinutes, $max, $source = 'both', $withGivenUp = false) {
		return Cbx::get(ReviewSweep::class)->sweep((int) $idleMinutes, (int) $max, (string) $source, (bool) $withGivenUp);
	}

	/**
	 * The visitor-scope tools the assistant may call. Every one maps onto a configuratorpage API
	 * task - see executeTool() - so their guards, validations and confirmation flow apply as-is.
	 *
	 * @return array[]
	 */
	/**
	 * The tools every surface holds, defined once.
	 *
	 * suggest_replies and add_wishlist_item are not about the configurator, the cart or the catalog -
	 * one is how the assistant offers a tap instead of a sentence, the other is how a conversation
	 * tells the team what the store is missing. Both belong everywhere, and both carry long,
	 * carefully worded descriptions that were drifting the moment a second surface needed them.
	 *
	 * @return array[]
	 */
	protected static function getSharedToolDefinitions() {
		return Cbx::get(SharedToolDefinitions::class)->get();
	}

	/**
	 * THE DEALER LOCATOR, on every surface while the store runs one (ConfigboxDealerTools): a visitor
	 * who would rather buy from somebody near them - see the product in person, have it fitted, talk to
	 * a local partner - is served, not turned away as "unrelated". find_dealers and get_dealer read what
	 * the locator page shows anyway. contact_dealer sends a message in the visitor's name, so it goes
	 * through the same two-turn asking as remove_cart_line and is withheld, like that tool, without the
	 * journal the asking is read back from.
	 *
	 * @return array[]
	 */
	protected static function getDealerToolDefinitions() {
		return Cbx::get(SharedToolDefinitions::class)->getDealerTools();
	}

	/**
	 * The line of the rules that tells the assistant local partners are part of its job - placed before
	 * "decline anything unrelated", which would otherwise send a visitor asking for a dealer away.
	 *
	 * @return string '' while the store runs no dealer locator
	 */
	protected static function getDealerRule() {
		return Cbx::get(SharedToolDefinitions::class)->getDealerRule();
	}

	/**
	 * WHERE AND FOR WHOM, for a tool a SITE plugged in - handed to its availability check and to its
	 * callback. The MCP builds the same thing (ConfigboxStorefrontMcpHelper::toolContext()), which is
	 * what lets one piece of site code serve the panel and the customer's own agent unchanged.
	 *
	 * Built in one place and used by both the listing and the dispatch, so the question "may this
	 * person use this tool?" cannot be answered one way when it is offered and another when it is
	 * called.
	 *
	 * @param string $surface        Which panel: configurator, cart or productlist.
	 * @param int    $cartPositionId The configuration in hand, where there is one.
	 * @param int    $productId      The product in hand, where there is one.
	 * @param int    $conversationId This conversation, for a tool that wants to journal against it.
	 * @return array
	 */
	public static function getCustomToolContext($surface, $cartPositionId = 0, $productId = 0, $conversationId = 0) {
		return Cbx::get(StoreToolDefinitions::class)->getContext((string) $surface, (int) $cartPositionId, (int) $productId, (int) $conversationId);
	}

	/**
	 * Appends the site's own tools to a surface's set.
	 *
	 * Called from each surface's branch rather than once at the end, because the product finder
	 * returns its set whole (see getToolDefinitions()) - and a merge the early return skips is a
	 * feature that works on two surfaces out of three, which is the kind of bug nobody reports.
	 *
	 * @param array[] $tools   The definitions built so far; their names are what a custom tool may not
	 *                         claim.
	 * @param string  $surface
	 * @param int     $cartPositionId
	 * @param int     $productId
	 * @return array[]
	 */
	protected static function appendCustomTools(array $tools, $surface, $cartPositionId = 0, $productId = 0) {
		return Cbx::get(StoreToolDefinitions::class)->append($tools, (string) $surface, (int) $cartPositionId, (int) $productId);
	}

	/**
	 * The tools the model may call.
	 *
	 * @param string $surface 'configurator', or 'cart' - where the visitor is. On the CART the
	 *                        configuration is finished and in the basket, so the tools that would
	 *                        change its SELECTIONS are withheld: offering to adjust a product the
	 *                        visitor considers bought is worse than admitting the limit. What the
	 *                        cart gets instead is the basket itself - quantity, remove, copy, and
	 *                        reopening the line in the configurator - which is what a visitor on
	 *                        that page actually asks for, and what the page's own buttons do.
	 * @param int $cartPositionId The line the conversation is about. Needed here, not just in
	 *                        executeTool(), because whether the cart may still be changed decides
	 *                        which tools are advertised at all.
	 *
	 * Public because WHAT THE ASSISTANT IS HOLDING is a question worth being able to ask from
	 * outside the loop - the E2E suite pins the withholding rules through it, and it needs no API
	 * key to answer, so the surface can be asserted on a store that has no advisor configured.
	 */
	public static function getToolDefinitions($surface = 'configurator', $cartPositionId = 0, $productId = 0) {
		return Cbx::get(ToolDefinitions::class)->get((string) $surface, (int) $cartPositionId, (int) $productId);
	}

	/**
	 * Executes one tool through the configuratorpage API, in-process, in the visitor's session.
	 *
	 * @param string $name Tool name as advertised
	 * @param array $input Tool input from the model
	 * @param int $cartPositionId Injected server-side - the model never chooses the position
	 * @param int $productId The product being configured
	 * @param stdClass $turn This turn's outcome collector: stateChanged, addedToCart, redirectUrl,
	 *                       actions[] (structured selections made), wishes[]
	 * @return array JSON-ready result for the model
	 * @throws Exception on unknown tool
	 */
	protected static function executeTool($name, array $input, $cartPositionId, $productId, $turn, $surface = 'configurator') {
		return Cbx::get(ToolRunner::class)->run((string) $name, $input, (int) $cartPositionId, (int) $productId, ($turn instanceof stdClass) ? $turn : null, (string) $surface);
	}

	/**
	 * The preview_selection tool: one change or several, previewed TOGETHER through the engine.
	 *
	 * Several changes in one overlay is the point. With one question per preview, "what would it
	 * cost with the motor and 5 m width?" had the model adding up two previews' figures - and it
	 * quoted the motor-only total, or the motor's surcharge twice, never what the configurator
	 * shows for the combination. ConfigboxConfiguratorApiHelper::previewSelections() has the store
	 * compute the combination itself, price-table rounding included.
	 *
	 * Refuses exactly what the previewSelection task refuses (a position that is not the visitor's,
	 * a question of another product, an answer the question does not have), in the same problem
	 * shape, so the model reads a refusal the same way as before.
	 *
	 * @param array $input {question_id, selection} or {changes: [{question_id, selection}]}
	 * @param int $cartPositionId
	 * @return array
	 */
	protected static function previewChanges(array $input, $cartPositionId) {
		return Cbx::get(SelectionPreviews::class)->preview($input, (int) $cartPositionId);
	}

	/**
	 * The questions that are open and answerable right now, with the answers the rules currently
	 * allow - excluding the question just answered.
	 *
	 * Deliberately narrow: only questions that APPLY, are unanswered, and have selectable answers.
	 * That is the set a visitor can act on next, which is what the assistant should be naming.
	 *
	 * @param int $productId
	 * @param int $cartPositionId
	 * @param int $justAnsweredQuestionId
	 * @return array[] [{questionId, title, options: [{id, title, price}]}]
	 */
	protected static function getNewlyAvailableOptions($productId, $cartPositionId, $justAnsweredQuestionId) {
		return Cbx::get(SelectionPreviews::class)->getNewlyAvailableOptions((int) $productId, (int) $cartPositionId, (int) $justAnsweredQuestionId);
	}

	/**
	 * Whether an EARLIER turn of this conversation presented exactly this change for confirmation.
	 *
	 * That is the evidence the visitor was actually asked: the previous turn ended with the
	 * assistant reporting needsConfirmation, and the visitor's reply is what triggered the current
	 * turn. Within one turn the visitor cannot have answered anything, so same-turn confirmations
	 * never qualify. @see executeTool()'s set_selection case
	 *
	 * @param int $conversationId
	 * @param int $questionId
	 * @param string $selection
	 * @return bool
	 */
	/**
	 * The journal line for a task that refused, from its problem document.
	 *
	 * The code is what an operator reading the journal needs (CART_NOT_EDITABLE says something
	 * quite different from INVALID_QUANTITY), so it leads; the detail follows when there is one.
	 *
	 * @param array $response Decoded ConfigboxApiResponse document
	 * @return string
	 */
	protected static function problemOutcome(array $response) {
		return Cbx::get(RuntimeApi::class)->problemOutcome($response);
	}

	/**
	 * Whether the visitor was asked, in the LAST turn, to confirm this action.
	 *
	 * The action-level twin of hasPendingConfirmation(): that one guards a selection the store
	 * wants confirmed, this one guards a tool whose effect cannot be taken back. Same reasoning,
	 * same window - the last turn only, because a request the visitor has since talked past is
	 * stale - and the same failure mode it exists to stop: the model setting the flag in the very
	 * turn it was told to act, so the visitor is never asked at all.
	 *
	 * @param int $conversationId
	 * @param string $action The tool name, as written into the events table
	 * @param int $subject What the confirmation was ABOUT — the cart position, in the `selection`
	 *                     column. A yes for one line must not authorise acting on another, which
	 *                     matters from the moment the model can name a line rather than always
	 *                     acting on the conversation's own.
	 * @return bool
	 */
	/**
	 * The cart line the visitor was asked about in the LAST turn and has not answered for yet.
	 *
	 * WHY THE NOTE HAS TO SAY THIS OUT LOUD. Watched live: the assistant asked "are you sure you
	 * want to remove the Espresso Machine?", the visitor said "yes please, go ahead", and the
	 * assistant replied "Done — I've removed the Espresso Machine from your basket" **without
	 * calling anything at all**. The turn has zero tool events; the line was still in the cart. A
	 * tool result cannot defend against that, because no tool ran — the model simply believed the
	 * asking had been the doing.
	 *
	 * So the outstanding action rides with the next message, the same fix that worked for the live
	 * configuration state and for the cart's line list: put the fact where it is read. The model
	 * arrives at the visitor's "yes" already holding the sentence that says nothing has happened
	 * yet and exactly which call carries it out.
	 *
	 * @param int $conversationId
	 * @return int The cart position awaiting confirmation, or 0
	 */
	/**
	 * The line choices offered in the LAST turn, so this turn can read the visitor's answer.
	 *
	 * A turn is rebuilt from the visible transcript alone — earlier tool calls and their results are
	 * not replayed — so the label => cartPositionId mapping the chooser handed the model is gone by
	 * the time the visitor answers. Without it the model asks again, and the visitor is stuck in a
	 * loop answering the same question. (Watched live: offered two lines, the visitor tapped one,
	 * and it offered the same two again.)
	 *
	 * @param int $conversationId
	 * @return array[] [{cartPositionId, label, cartRow}], or empty
	 */
	protected static function getOfferedCartChoices($conversationId) {
		return Cbx::get(PendingQuestions::class)->getOfferedCartChoices((int) $conversationId);
	}

	protected static function getPendingRemovalPosition($conversationId) {
		return Cbx::get(PendingQuestions::class)->getPendingRemovalPosition((int) $conversationId);
	}

	protected static function hasPendingActionConfirmation($conversationId, $action, $subject) {
		return Cbx::get(PendingQuestions::class)->hasPendingActionConfirmation((int) $conversationId, (string) $action, (string) $subject);
	}

	protected static function hasPendingConfirmation($conversationId, $questionId, $selection) {
		return Cbx::get(PendingQuestions::class)->hasPendingConfirmation((int) $conversationId, (int) $questionId, (string) $selection);
	}

	/**
	 * Whether two selection strings denote the same value for a question — candidate forms,
	 * stored forms or a mix; both sides are normalized through the type's getStorableValue()
	 * by ConfigboxQuestion::isSameSelection().
	 *
	 * The advisor must never compare selection strings with ===: a custom type may normalize
	 * on store (canonical JSON key order, trimming), and byte comparison then reports a
	 * successful change as failed (the `stuck` flag), drops legitimate confirmations, or
	 * misses the preset-default match. Falls back to plain string equality when the question
	 * cannot be loaded — the pre-framework behaviour.
	 *
	 * @param int $questionId
	 * @param string $candidate A selection in the form a client sent it
	 * @param string $stored A selection as stored (or another candidate; normalizing both sides is safe)
	 * @return bool
	 */
	protected static function selectionsMatch($questionId, $candidate, $stored) {
		return Cbx::get(RuntimeApi::class)->selectionsMatch((int) $questionId, $candidate, $stored);
	}

	/**
	 * Runs one runtime API task in-process and decodes its ConfigboxApiResponse JSON.
	 *
	 * Defaults to `configuratorpage` because most tools live there; the cart tools pass `cart`.
	 * Going through the tasks rather than the models is the whole point - ownership, the order's
	 * status and the validation all sit in the task, so a tool cannot be a way around them.
	 *
	 * @param string $task
	 * @param array $params
	 * @param string $controller
	 * @return array Decoded response document (both success and problem+json shapes)
	 * @throws Exception when the output is not JSON
	 */
	protected static function runApiTask($task, array $params, $controller = 'configuratorpage') {
		return Cbx::get(RuntimeApi::class)->run((string) $task, $params, (string) $controller);
	}

	/**
	 * Whether the cart this configuration sits in may still be changed.
	 *
	 * Asked BEFORE the tools are advertised, not after they are called: a cart that has become an
	 * order refuses every mutation with a 409, and a tool the model can see is a tool it will
	 * eventually offer - so the visitor would be promised a change and then told no. Same question
	 * the cart page asks once for its whole template ($this->canEditOrder), same answer.
	 *
	 * @param int $cartPositionId
	 * @return bool
	 */
	protected static function cartIsEditable($cartPositionId) {
		return Cbx::get(CartLines::class)->isEditable((int) $cartPositionId);
	}

	/**
	 * What the CART PAGE's panel should bind a fresh conversation to.
	 *
	 * THE PANEL NEEDS A CART POSITION AND A PRODUCT to say anything at all: the position is what
	 * every tool acts on and what ownership is checked against, the product is whose catalog digest
	 * goes into the system prompt. On the configurator both are on the page — the view carries them
	 * as data attributes, because a configurator page IS a position. On the cart there is no such
	 * view, so the panel read them out of the stored conversation, which means they existed only for
	 * a visitor who had already talked to the advisor on the configurator and travelled here.
	 *
	 * Everyone else — came back the next day, opened the cart from the menu, cleared their session
	 * storage — got a panel that answered every message with "Missing cartPositionId". A chat window
	 * that cannot chat is worse than no chat window.
	 *
	 * So the cart advertises a binding of its own: its FIRST line, which is the row at the top of the
	 * page the visitor is looking at. That decides which product the assistant knows in depth; it
	 * does not limit what it can DO, because the cart tools take a line id and `list_cart_lines`
	 * shows them all.
	 *
	 * @return array{cartPositionId:int, productId:int, lines:array<int,int>} lines maps position id
	 *         to product id, for validating a stored conversation against what is actually in the
	 *         cart. All zeroes / empty when there is nothing to bind to.
	 */
	/** Whether getPanelHtml() gave this page its panel already. */
	protected static $panelRendered = false;

	/**
	 * The advisor's panel for a page, once per page - what the storefront's controllers add after the page's
	 * view, and what a platform that renders the views without them (WordPress shortcodes, Magento blocks)
	 * calls in their place. '' where the page gets no panel: the surface's switch is off, the product is not
	 * published, the cart is empty, or the page has its panel already.
	 *
	 * Kinds and what each needs:
	 *   'productlist'   the product finder (its own switch)
	 *   'product'       the product finder, told the product - $view: ConfigboxViewProduct after display()
	 *   'configurator'  the configuring assistant (also 'configuratorpage')
	 *   'cart'          the advisor on the cart, bound to the cart's lines (getPanelBinding()) -
	 *                   $view: ConfigboxViewCart after display(); only where its showAdvisor says so
	 *   'checkout'      the Commerce checkout - $view: ConfigboxViewCommerce2Checkout after display()
	 *   'quoterequest'  the quote request - $view: ConfigboxViewCommerce2Exit after display()
	 *
	 * Render the page's view first, then add this after it. The panel brings its own assets.
	 *
	 * @param string $kind
	 * @param KenedoView|null $view the page's view, where the kind needs it
	 * @return string HTML
	 */
	public static function getPanelHtml($kind, $view = null) {
		return Cbx::get(AdvisorPanel::class)->getHtml((string) $kind, is_object($view) ? $view : null);
	}

	public static function getPanelBinding() {
		return Cbx::get(AdvisorPanel::class)->getBinding();
	}

	/**
	 * The one cart line the visitor's message names, or 0 when it names none or several.
	 *
	 * Text matching, not judgement: which line's product title does what they just wrote quote the
	 * most of? It exists because the model would not make the call on its own even holding the list
	 * - see where the result is put into the note, and CADV-TJPDU2-D182 for the conversation that
	 * showed it.
	 *
	 * NOBODY QUOTES A PRODUCT TITLE IN FULL, and requiring it (as the first version of this did)
	 * made the whole thing inert on the case this repo had already written down. The measurement
	 * spec's cart holds "Espresso Machine Product" and "E2E fixture product" and the visitor says
	 * "Make the espresso machine three, please" - two of the three title words, in order, and no
	 * whole title anywhere. That is how people name things, and it is not ambiguous.
	 *
	 * So the measure is the longest run of CONSECUTIVE title words quoted as a phrase in the
	 * message, and the winner has to beat every other line outright. Still conservative, because a
	 * named id is acted on as given:
	 * - a run of one word only counts when that word is the entire title, so "product" or "machine"
	 *   on its own names nothing;
	 * - any tie is 0 - two of the same product, one title inside another ("Heavy 27" in
	 *   "Heavy 270"), or two titles sharing the quoted phrase;
	 * - a phrase under three characters is ignored, since short tokens turn up inside ordinary
	 *   words.
	 *
	 * @param array[] $lines The cart lines, as getCartLines() projects them
	 * @param string $message What the visitor just wrote
	 * @return int The cart position id, or 0
	 */
	protected static function getLineNamedInMessage(array $lines, $message) {
		return Cbx::get(CartLineNaming::class)->getLineNamedIn($lines, (string) $message);
	}

	/**
	 * Lowercased words, punctuation dropped, letters and digits of any script kept - "Heavy 27" and
	 * "Lumen 40" are product names, so digits are part of a title as much as letters are.
	 *
	 * @param string $text
	 * @return string[]
	 */
	protected static function tokenizeForMatching($text) {
		return Cbx::get(CartLineNaming::class)->tokenize((string) $text);
	}

	/**
	 * The lines of the cart this conversation's position sits in, as the runtime API projects them.
	 *
	 * Goes through `cart::getCart` with the cart named explicitly rather than reading the model:
	 * that task checks the cart belongs to the visitor and applies the price-visibility gates, so a
	 * line list assembled here cannot show more than the cart page would.
	 *
	 * Only FINISHED lines are in a cart, which is the right set for every caller here — an
	 * unfinished position is a configuration in progress and is not something the visitor can point
	 * at on the cart page.
	 *
	 * @param int $cartPositionId
	 * @return array[] The `positions` of the cart projection, or an empty array
	 */
	protected static function getCartLines($cartPositionId) {
		return Cbx::get(CartLines::class)->get((int) $cartPositionId);
	}

	/**
	 * Which line a cart tool should act on.
	 *
	 * THE MODEL MAY NAME A LINE, BUT ONLY ONE OF THIS CART'S. Without a `cart_position_id` the
	 * conversation's own line is the target, which is what the panel is grounded in and what every
	 * cart tool used to be limited to. With one, it has to be a line of the SAME cart — the cart the
	 * visitor is looking at.
	 *
	 * That is a deliberately tighter rule than ownership. The tasks behind the tools already refuse
	 * a position belonging to somebody else (404), so ownership is not what this adds; it stops the
	 * assistant reaching into an OLD cart of the same customer, which they are not looking at and
	 * did not mention. The id also has to have come from `list_cart_lines` to be known at all, so a
	 * guessed number does not resolve.
	 *
	 * @param array $input Tool input
	 * @param int $cartPositionId The conversation's own line
	 * @return int The position to act on, or 0 when the named one is not in this cart
	 */
	protected static function resolveTargetPosition(array $input, $cartPositionId) {
		return Cbx::get(CartLines::class)->resolveTarget($input, (int) $cartPositionId);
	}

	/**
	 * The line a mutating cart tool should act on — or the chooser, when that is not decided.
	 *
	 * AMBIGUITY IS REFUSED BY THE SERVER, NOT DISCOURAGED IN THE PROMPT. Telling the model to ask
	 * when an instruction fits two lines does not hold: measured on a two-line cart, "take the
	 * fixture product out of my basket" went straight to remove_cart_line on the bound line about
	 * half the time, even with the lines listed in the message and the rule stated next to them. It
	 * is the same finding the confirmation guard rests on — wording moves the odds, a mechanism
	 * settles them — and here the cost of guessing is a line the visitor never pointed at, deleted
	 * with its configuration.
	 *
	 * So: in a cart with more than one line, a mutating tool that does NOT name a line does not act.
	 * It answers with the choices and puts the buttons on screen, and the visitor decides. A model
	 * that genuinely knows which line is meant says so explicitly — the id of the conversation's own
	 * line is in the message it was given — and is not slowed down at all.
	 *
	 * @param array $input Tool input
	 * @param int $cartPositionId The conversation's own line
	 * @param stdClass $turn
	 * @return array{positionId: int, response: array|null} response non-null means: do not act
	 */
	protected static function requireUnambiguousLine(array $input, $cartPositionId, $turn) {
		return Cbx::get(CartLineChooser::class)->requireUnambiguousLine($input, (int) $cartPositionId, ($turn instanceof stdClass) ? $turn : null);
	}

	/**
	 * Puts one button per cart line on screen and hands the model the label→id mapping.
	 *
	 * Shared by `ask_which_cart_line` (the model asking on purpose) and the ambiguity refusal above
	 * (the server asking on its behalf), so the visitor sees the same thing either way.
	 *
	 * @param array[] $lines Projected cart positions
	 * @param stdClass $turn
	 * @param string $outcome What to journal this as
	 * @return array The tool result
	 */
	protected static function offerCartLineChoice(array $allLines, array $onlyIds, $turn, $outcome) {
		return Cbx::get(CartLineChooser::class)->offer($allLines, $onlyIds, ($turn instanceof stdClass) ? $turn : null, (string) $outcome);
	}

	/**
	 * The answer a cart tool gives when the model named a line that is not in this cart.
	 *
	 * @param int $requested
	 * @return array
	 */
	protected static function unknownCartLine($requested) {
		return Cbx::get(CartLines::class)->unknownLine((int) $requested);
	}

	/**
	 * Labels for a set of cart lines, each one distinguishable from the others.
	 *
	 * TWO LINES OF THE SAME PRODUCT READ IDENTICALLY, and two identical buttons are worse than none:
	 * the visitor cannot tell them apart, and neither can the model when the answer comes back. So a
	 * colliding label is qualified — BOTH sides of it, because "Bike" next to "Bike — € 119.00"
	 * still leaves the first one unexplained.
	 *
	 * Price first: it is what the cart page shows and what a visitor recognises. When the prices
	 * match too, the qualifier becomes the ROW NUMBER instead — not the cart position id. The id is
	 * a database key; it means nothing to a shopper, it made the assistant read ids aloud ("the
	 * single one at €119.00 (#4705)"), and the cart page in front of them is a numbered list, which
	 * is the thing they can actually look at.
	 *
	 * Shared with the removal handshake, which has to name the line it is about to delete in the
	 * same words the buttons would have used — a confirmation reading "this line" over a cart of
	 * lookalikes asks the visitor to agree to something they cannot see.
	 *
	 * @param array $candidates Projected cart positions, in cart order
	 * @param array $ordinals cartPositionId => row number on the cart page
	 * @return string[] Indexed like $candidates
	 */
	protected static function qualifyCartLineLabels(array $candidates, array $ordinals) {
		return Cbx::get(CartLineChooser::class)->qualifyLabels($candidates, $ordinals);
	}

	/**
	 * How to refer to ONE line so the visitor knows which of theirs it is.
	 *
	 * @param array $allLines Every line in the cart, in cart order
	 * @param int $positionId
	 * @return string Empty when the line is not in this cart
	 */
	protected static function describeCartLine(array $allLines, $positionId) {
		return Cbx::get(CartLineChooser::class)->describe($allLines, (int) $positionId);
	}

	/**
	 * One short button label for a cart line: what it is, and how many.
	 *
	 * Built from the line's OWN title rather than from anything the model wrote — a chooser whose
	 * buttons the assistant could word itself is a chooser that can offer a line the cart does not
	 * have. Kept short because these render as pills in a 360px panel.
	 *
	 * @param array $line A projected cart position
	 * @return string
	 */
	protected static function cartLineLabel(array $line) {
		return Cbx::get(CartLineChooser::class)->label($line);
	}

	/**
	 * Trims an API response document to what the model needs - the data on success, the problem
	 * fields on error - so tool results do not spend tokens on envelope repetition.
	 *
	 * @param array $response Decoded ConfigboxApiResponse document
	 * @return array
	 */
	protected static function projectForModel(array $response) {
		return Cbx::get(RuntimeApi::class)->project($response);
	}

	/**
	 * Adds the SKU picture to a projected getConfiguration result: each selection gains `sku`
	 * (the question type's getSku over the STORED selection - the exact value an order line
	 * freezes), and the result gains `configurationSku`, the non-empty skus joined with '/' in
	 * catalog order (the selections come pre-sorted by the API's getQuestionIdsSorted).
	 *
	 * This is what lets the assistant answer "what is my configuration code?" - a real visitor
	 * request that used to end at the bare product SKU (found in the 2026-08-15 role-played
	 * trial: a contractor wanted the code for his quote and left without it). The skus come from
	 * the store, not from the projected selection - projectSelection() may reshape composite
	 * selections, and getSku() is defined over the stored form.
	 *
	 * @param array $projected The projectForModel() result of getConfiguration
	 * @param int $cartPositionId
	 * @return array
	 */
	protected static function addSkusToConfiguration(array $projected, $cartPositionId) {
		return Cbx::get(ConfigurationSkus::class)->add($projected, (int) $cartPositionId);
	}

	/**
	 * The system prompt: persona and ground rules, then the product digest as its own block with
	 * cache_control so the API caches the expensive part across the conversation's requests.
	 *
	 * @param int $productId
	 * @param int $cartPositionId
	 * @return array[] Anthropic system content blocks
	 */
	protected static function buildSystemBlocks($productId, $cartPositionId, array $currentSelections = array()) {
		return Cbx::get(ConfiguratorBriefing::class)->build((int) $productId, (int) $cartPositionId, $currentSelections);
	}

	/**
	 * One getStructure read with the live state folded in - the source both system blocks split.
	 *
	 * @param int $productId
	 * @param int $cartPositionId
	 * @return array {product, pages[]}
	 * @throws Exception
	 */
	protected static function readStructure($productId, $cartPositionId) {
		return Cbx::get(ProductStructure::class)->read((int) $productId, (int) $cartPositionId);
	}

	/**
	 * The CATALOG half of the product knowledge: pages, questions, answers, prices, descriptions -
	 * everything that only changes when the shop owner edits the product.
	 *
	 * Deliberately free of `applies`, `answered`, `selection`, `isSelected` and `selectable`: those
	 * are live state and belong in the other block. That absence is what makes this block safe to
	 * prompt-cache for the whole conversation - there is nothing in it that can go stale while the
	 * visitor clicks.
	 *
	 * `isDefault` is the one entry that reads like live state and is not: it says what the shop
	 * owner PRESET, and a rule can rule that answer out for this visitor. It stays here (it is
	 * catalog data, and moving it would make this block vary per configuration, defeating the
	 * cache); buildLiveStateBlock() names any preset default that is currently unavailable, so the
	 * correction travels in the block that is re-read every message.
	 *
	 * @param array $structure As returned by readStructure()
	 * @return string JSON
	 */
	protected static function buildCatalogDigest(array $structure) {
		return Cbx::get(CatalogDigest::class)->build($structure);
	}

	/**
	 * The catalog digest as an array - for tests and tooling that want to see exactly what the
	 * model is told about a product (the testautomation controller's getAdvisorDigest task).
	 *
	 * @param int $productId
	 * @param int $cartPositionId 0 for the bare structure; a position folds the live state in, which
	 *                            the digest then drops again - it never carries selections
	 * @return array
	 * @throws Exception
	 */
	public static function getCatalogDigest($productId, $cartPositionId = 0) {
		return Cbx::get(CatalogDigest::class)->getAsArray((int) $productId, (int) $cartPositionId);
	}

	/**
	 * How the product's price is made up: every question and answer whose price is not a fixed
	 * amount but the result of a calculation, and the calculations themselves.
	 *
	 * The digest already lists each answer's fixed price. What it could not say was where a
	 * CALCULATED price comes from - a run priced per foot, an area priced per m², a surcharge that is
	 * a matrix over two dimensions. A visitor who asked how to bring the price down when a shorter run
	 * would do it got an assistant that did not know the price depended on the length at all. This
	 * block hands the model the calculation (the same reading the MCP admin tools give an assistant
	 * that authors calculations), so it can reason about the levers and then quote the exact figure
	 * through preview_selection.
	 *
	 * Constant per product and per price visibility, like the rest of the digest - so it rides in
	 * the cached catalog block for free. Gated twice, like every price the model sees: the customer
	 * group's enable_see_pricing and the product's show_questionprices switch; a recurring price's
	 * calculation is included only where the product shows recurring question prices.
	 *
	 * @param array $structure The getStructure projection the digest is built from
	 * @return array|null Null when nothing is calculated or the visitor may not see question prices
	 */
	protected static function buildPricingDigest(array $structure) {
		return Cbx::get(PricingDigest::class)->build($structure);
	}

	/**
	 * One calculation as the model reads it: the formula in the authoring vocabulary, the matrix
	 * with its axes and (when it is small) its cells, the code as it is. Big matrices are summarised
	 * to their breakpoints and value range - a 60 × 60 table is 3,600 cells the model does not need
	 * to know a price steps at 2-foot increments; preview_selection has the exact cell.
	 *
	 * @param array $read The ConfigboxMcpCalculationsHelper::read() result
	 * @return array
	 */
	protected static function describeCalculationForModel(array $read) {
		return Cbx::get(PricingDigest::class)->describeCalculation($read);
	}

	/**
	 * The ids of the calculations a read calculation refers to - a {"calculation": id} term anywhere
	 * in a formula (groups and function parameters included), a matrix axis fed by a calculation.
	 *
	 * @param array $read The ConfigboxMcpCalculationsHelper::read() result
	 * @return int[]
	 */
	protected static function collectCalculationReferences(array $read) {
		return Cbx::get(PricingDigest::class)->collectReferences($read);
	}

	/**
	 * Model text for an admin surface: escaped, then the inline-markdown the models actually
	 * write (bold, italic, inline code) rendered, line breaks kept. Without this the journal
	 * showed literal ** asterisks ** in every reply bubble.
	 *
	 * Markdown links `[label](url)` become `<a class="cb-model-link">` for http(s), `index.php?`,
	 * site paths and the assistant's `#cb-part-<id>` only - rendered on the already-escaped text, so a `javascript:` address stays text.
	 * The back-office assistant links the admin to places this way (cbx_backoffice_link).
	 *
	 * @param string $text
	 * @return string HTML
	 */
	public static function renderModelText($text) {
		return Cbx::get(ModelTextRenderer::class)->render((string) $text);
	}

	/**
	 * Line breaks kept, and Markdown tables (a header row, a row of dashes, rows) as HTML tables.
	 *
	 * @param string $html Escaped text with its inline Markdown rendered
	 * @return string HTML
	 */
	protected static function renderModelTables($html) {
		return Cbx::get(ModelTextRenderer::class)->renderTables((string) $html);
	}

	/**
	 * Puts a link the model wrote with doubled parentheses - `[label]((url))` - into the plain form
	 * `[label](url)`. The panel's renderer tolerates both; this keeps the journal, the transcript and
	 * any other reader of the stored reply from showing the bracket mess.
	 *
	 * @param string $text
	 * @return string
	 */
	public static function normalizeLinks($text) {
		return Cbx::get(ReplyAssembly::class)->normalizeLinks((string) $text);
	}

	/**
	 * The visitor's tone a review gave, in words - the stored value is the review tool's enum.
	 *
	 * @param string $satisfaction positive, negative, mixed, neutral or no-indication
	 * @return string
	 */
	public static function getSatisfactionLabel($satisfaction) {
		return Cbx::get(ReviewAnswers::class)->getSatisfactionLabel((string) $satisfaction);
	}

	/**
	 * Where a turn happened, in words - the stored value is the surface key.
	 *
	 * @param string $surface configurator, cart or productlist
	 * @return string
	 */
	public static function getSurfaceLabel($surface) {
		return Cbx::get(AdvisorSurfaces::class)->getLabel((string) $surface);
	}

	/**
	 * The product information a SITE has plugged in, on top of what the catalog itself carries.
	 *
	 * A store knows things about its products that no configurator schema describes - photometric
	 * measurements, installation manuals, a compatibility matrix, certifications, an internal spec
	 * database. The advisor is only as good as what it can see, and hardcoding any of that here
	 * would be wrong, because it differs per store. So a site contributes sources through the usual
	 * observer event, and each source chooses how it reaches the model:
	 *
	 * - `inline` - the content is written into the PRODUCT system block, beside the catalog. That
	 *   block is the cached prefix, so it costs its tokens once per conversation rather than once
	 *   per message. Right for something small and nearly always relevant.
	 *
	 * - `fetch` - the source is only DESCRIBED up front, and the model calls
	 *   `get_product_information` to read it when the conversation turns that way. Right for
	 *   anything long, anything rarely needed, and anything expensive to produce: a 40-page manual
	 *   or a remote lookup does not belong in every conversation's prefix on the chance it comes up.
	 *
	 * Either way the model sees `title` and `description` and nothing else when deciding whether a
	 * source is worth reading - so write the description FOR THE MODEL, not for a developer. Say
	 * what is in there and when it helps.
	 *
	 * An observer returns an array of declarations:
	 *
	 *     function onConfigboxGetProductInformationSources($productId) {
	 *         return array(
	 *             array(
	 *                 'id'          => 'photometrics',
	 *                 'title'       => 'Photometric data',
	 *                 'description' => 'Measured lumen output, efficacy, beam angles and '
	 *                                  .'distribution per lamp option. Use for any question about '
	 *                                  .'brightness, glare, spacing or coverage.',
	 *                 'mode'        => 'fetch',
	 *                 'query'       => 'Optional: the lamp option or measurement of interest.',
	 *                 'callback'    => array('MyHelper', 'getPhotometrics'),
	 *             ),
	 *         );
	 *     }
	 *
	 * A `fetch` callback is called as `callback($productId, $query, $context)` and returns a string
	 * or an array (an array is JSON-encoded for the model). `$context` carries `cartPositionId` and
	 * `surface`, so a source can answer about the line being configured rather than the product in
	 * the abstract.
	 *
	 * A bad declaration is SKIPPED with a log line rather than taken half-applied: a source is
	 * extra knowledge, and failing to add it must never cost the visitor their conversation. An id
	 * can be claimed only once - first registration wins - because the id is how the model names a
	 * source and it has to mean one thing.
	 *
	 * @param int $productId
	 * @return array[] Normalised declarations, keyed by id
	 */
	public static function getProductInformationSources($productId) {
		return Cbx::get(InformationSources::class)->getOfProduct((int) $productId);
	}

	/**
	 * Validates one declaration from getProductInformationSources(), or returns NULL.
	 *
	 * @param mixed $declaration
	 * @param string $observerClass For the log line - a site with several observers needs to know which
	 * @return array|null
	 */
	protected static function normalizeProductInformationSource($declaration, $observerClass) {
		return Cbx::get(InformationSources::class)->normalize($declaration, (string) $observerClass);
	}

	/**
	 * Joins everything the model said across the tool rounds into one reply.
	 *
	 * Order is preserved, because that is the order the visitor would have heard it in: a sentence
	 * before a tool call reads as "let me check that", and the answer that follows reads as the
	 * answer. Nothing is dropped for being short - the model was told to speak before acting, and
	 * second-guessing which of its sentences were meant for the visitor is how the answer got lost in
	 * the first place.
	 *
	 * The one thing that IS dropped is a part a later part repeats verbatim. A model that answers in
	 * one round and then restates the same paragraph while wrapping up would otherwise say it twice,
	 * and the duplicate reads as a glitch rather than as emphasis.
	 *
	 * @param string[] $parts One entry per round that produced text, already trimmed
	 * @return string
	 */
	/**
	 * Notes on writing in the page's language, beside the rule to write in it: what a model gets wrong in that
	 * language. German replies came with English sentence patterns ("Sollen Sie ... wirklich probieren?",
	 * "kostet 85 % ... hinzu", "Zusätzlich bemerken Sie:") and cheers ("Perfekt!", "Erledigt!"). Empty for a
	 * language without notes. Called with self::, so not replaceable by a subclass: a store adds notes of its
	 * own (for its language, or against these) in the advisor's house rules setting (`ai_house_rules`).
	 *
	 * @param string $languageTag e.g. de-DE
	 * @return string lines of the ground rules, each ending in a line break
	 */
	protected static function getLanguageStyleNotes($languageTag) {
		return Cbx::get(LanguageNotes::class)->get((string) $languageTag);
	}

	/**
	 * The reply without decoration the visitor never asked for: check marks and similar symbols, and a cheer
	 * that opens a paragraph ("Perfect!", "Done.", "Erledigt!"). The prompt asks for plain replies; this holds
	 * when the model forgets (seen in every live take of the advisor film: "Perfect!", "Done!", "✓" items).
	 * Only whole interjections are taken, at the start of a paragraph or a list item - "Done" inside a sentence
	 * stays.
	 *
	 * @param string $text
	 * @return string
	 */
	protected static function plainReply($text) {
		return Cbx::get(ReplyAssembly::class)->plain((string) $text);
	}

	protected static function assembleSpokenReply(array $parts) {
		return Cbx::get(ReplyAssembly::class)->assemble(array_map('strval', $parts));
	}

	/**
	 * Reads ONE product information source, whatever its mode.
	 *
	 * Public and mode-agnostic because the advisor is not the only caller: an agent arriving over the
	 * storefront MCP has no cached prompt prefix, so the inline/fetch split - which exists purely to
	 * manage the cost of a conversation's prefix - means nothing to it. It just wants the content.
	 * One reader for both keeps the two surfaces from drifting into different answers for the same
	 * question.
	 *
	 * Always returns a payload rather than throwing. A source that is unknown, throws, or comes back
	 * empty is reported as exactly that, because a caller told "the lookup failed" can say so, while
	 * one handed nothing fills the gap from memory.
	 *
	 * @param string $id
	 * @param string $query Free text the source may use to narrow what it returns
	 * @param int $productId
	 * @param array $context Passed to a fetch callback; `cartPositionId` and `surface` are filled in
	 * @param bool $includeInline Whether an `inline` source may be read this way
	 * @return array
	 */
	public static function readProductInformation($id, $query, $productId, array $context = array(), $includeInline = true) {
		return Cbx::get(InformationReader::class)->readOfProduct((string) $id, (string) $query, (int) $productId, $context, (bool) $includeInline);
	}

	/**
	 * The ADVISOR's reader, for the get_product_information tool.
	 *
	 * Differs from readProductInformation() in one way: an inline source is refused rather than
	 * served. The tool's enum only ever lists fetchable ids, so a model asking for an inline one has
	 * misread its own prompt - and that content is already in front of it, in the product block.
	 * Saying so is more use than serving it twice.
	 *
	 * @param string $id
	 * @param string $query
	 * @param int $productId
	 * @param int $cartPositionId
	 * @param string $surface
	 * @return array
	 */
	protected static function readProductInformationSource($id, $query, $productId, $cartPositionId, $surface) {
		return Cbx::get(InformationReader::class)->readForAdvisor((string) $id, (string) $query, (int) $productId, (int) $cartPositionId, (string) $surface);
	}

	/**
	 * The product's PROSE, for the advisor's digest: descriptions and detail panes, tags stripped.
	 *
	 * @param int $productId
	 * @return array {description?, longDescription?, detailPanes?: [{heading, content}]}
	 */
	protected static function getProductKnowledge($productId) {
		return Cbx::get(CatalogDigest::class)->getProductKnowledge((int) $productId);
	}

	/**
	 * The LIVE half: what is selected, what currently applies, what cannot be picked right now, and
	 * what is still open. Small, never cached, re-read on every message - so a click the visitor
	 * made between two messages is visible to the assistant immediately.
	 *
	 * Every question that does not apply and every answer that cannot be picked carries its REASON
	 * - what the rule needs and what is there now ("needs Drive is Motor with remote control, now
	 * Crank handle"). Without it the model had the bare fact beside a catalog that calls the answer
	 * the preset default and a product text saying it "comes with the motor", and it told a visitor
	 * with the crank chosen that the LED light was selected. The reason is the same one the
	 * configurator would give (explainQuestion's blockers), read for this configuration.
	 *
	 * @param array $structure As returned by readStructure()
	 * @param string[] $currentSelections The journal's human-readable snapshot, reused verbatim
	 * @param int $cartPositionId The configuration the reasons are read for (0: no reasons)
	 * @return string
	 */
	protected static function buildLiveStateBlock(array $structure, array $currentSelections, $cartPositionId = 0) {
		return Cbx::get(LiveState::class)->build($structure, $currentSelections, (int) $cartPositionId);
	}

	/**
	 * For set_selection: the rules a paid answer would help meet that the configuration meets already. An answer
	 * is "one way" to meet a rule when a condition `<its question> is <it>` stands in the rule of another answer
	 * or question of the product; the rule is met without it when that rule holds now while the answer is not
	 * selected. Empty when the answer is free, selected already, or needed by no met rule - then nothing is
	 * held back. The model lifts the hold with `wanted_for_itself` when the answer serves the visitor's own need
	 * (stainless steel for a food plant is one way to IP66 too, and wanted for itself).
	 *
	 * @param int $cartPositionId
	 * @param int $questionId
	 * @param string $selection the answer id
	 * @param bool $selectedAlready the answer is selected (this turn's undo pass): would the rule hold without it?
	 * @param array[] $turnExtras this turn's other paid extras ({questionId, selection}). When only they meet the
	 *        rule, two extras of this turn do the same job and one goes: the one asked LATER IN THE CATALOG
	 *        (the door after the material). Catalog order and not the model's order, so the outcome is the same
	 *        whichever the model chose first.
	 * @return array[] each {rule: whose rule, needs: the rule in words, metBy: what meets it now}
	 */
	protected static function getUnneededForMetRules($cartPositionId, $questionId, $selection, $selectedAlready = false, array $turnExtras = array()) {
		return Cbx::get(UnneededExtras::class)->getUnneeded((int) $cartPositionId, (int) $questionId, (string) $selection, (bool) $selectedAlready, $turnExtras);
	}

	/**
	 * Whether conditions (projectRule's, groups included) hold `<question> is <answer>` with "==".
	 *
	 * @param array[] $conditions
	 * @param int $questionId
	 * @param int $answerId
	 * @return bool
	 */
	protected static function ruleNamesAnswer(array $conditions, $questionId, $answerId) {
		return Cbx::get(UnneededExtras::class)->ruleNamesAnswer($conditions, (int) $questionId, (int) $answerId);
	}

	/**
	 * What the store writes about an answer and its question, in the page's language: their descriptions,
	 * verbatim. Empty texts are left out.
	 *
	 * @param int $questionId
	 * @param string $selection the answer id (other selections - text, numbers - get the question's text only)
	 * @return array {answer?: string, question?: string}
	 */
	protected static function getAnswerFacts($questionId, $selection) {
		return Cbx::get(AnswerFacts::class)->get((int) $questionId, (string) $selection);
	}

	/**
	 * Every rule of the product in words, as `availableWhen` on its question or answer: all the ways to make it
	 * available, in the page's language ("Material is Stainless steel 1.4301, brushed OR Material is Stainless
	 * steel 1.4404 OR Door is Solid door, double-lip gasket and 4-point lock"). Catalog data - no state - so the
	 * catalog block stays cacheable. A German take said IP66 works "nur mit Edelstahl 1.4404 oder mit einer
	 * besonderen Tür", leaving 1.4301 out: the model is told to quote this list whole or not at all.
	 *
	 * @param array $structure readStructure()
	 * @param int $cartPositionId
	 * @return array the structure with availableWhen where a rule can be put in words
	 */
	protected static function addRuleAlternatives(array $structure, $cartPositionId) {
		return Cbx::get(RuleSentences::class)->addAlternatives($structure, (int) $cartPositionId);
	}

	/**
	 * A rule as one sentence in the page's language, without the current state - what `availableWhen` says,
	 * and what completeRuleClaims() puts in place of a half-said restriction. The model quotes it, so it is
	 * written to be read by a visitor: "IP66 gibt es nur mit Edelstahl 1.4301, gebürstet oder Edelstahl 1.4404
	 * (Material) oder mit Volltür, Doppellippendichtung und 4-Punkt-Verriegelung (Tür)." Never the operator
	 * form ("wenn: Material ist … ODER …"), which a live German take read out to the visitor word for word.
	 *
	 * Alternatives of one question stand together, the question named once after them. A rule of "is not"
	 * conditions that must all hold (or a negated rule of alternatives) says what the subject is NOT
	 * available with. Every word comes from KText (CHATADVISOR_RULE_*), so a store words it in overrides.ini.
	 *
	 * @param array $rule explainQuestion's / projectRule's rule (hasRule, negated, conditions)
	 * @param string $subject what the rule is of: the answer's or question's title (ruleSubject() shortens it)
	 * @return string '' for no rule, or one that cannot be put in words
	 */
	protected static function ruleInWords(array $rule, $subject) {
		return Cbx::get(RuleSentences::class)->inWords($rule, (string) $subject);
	}

	/**
	 * What a rule is of, as a sentence names it: an answer's title up to " - " ("IP66" of "IP66 - staubdicht,
	 * starkes Strahlwasser"), and a long one up to its first comma.
	 *
	 * @param string $title
	 * @return string
	 */
	protected static function ruleSubject($title) {
		return Cbx::get(RuleSentences::class)->subject((string) $title);
	}

	/**
	 * ruleInWords()'s worker: the conditions as the part after "only available with". Alternatives of one
	 * question are joined ("Edelstahl 1.4301 oder Edelstahl 1.4404 (Material)"), the next question follows
	 * with "or with" / "and with"; a group stands in brackets. With $asAnswers, "is not" reads as the answer
	 * itself (the caller says "not available with").
	 *
	 * @param array[] $conditions projectRule's conditions
	 * @param bool $asAnswers
	 * @return string '' when a condition cannot be put in words
	 */
	protected static function rulePhrases(array $conditions, $asAnswers) {
		return Cbx::get(RuleSentences::class)->phrases($conditions, (bool) $asAnswers);
	}

	/**
	 * Sizes the visitor named, in millimetres: "etwa 1 m", "ca. 100 cm", "about 1 metre", "1,2 m", "1.000 mm".
	 * A number with its unit; m³ and m² are not lengths. A point or comma in metres or centimetres is a
	 * decimal; in millimetres "1.000" and "1,000" are a thousand.
	 *
	 * @param string[] $texts
	 * @return float[]
	 */
	protected static function getStatedSizes(array $texts) {
		return Cbx::get(StatedSizes::class)->getStated($texts);
	}

	/**
	 * A number and a length unit in millimetres; 0 when it is none.
	 *
	 * @param string $number as written
	 * @param string $unit
	 * @return float
	 */
	protected static function toMillimetres($number, $unit) {
		return Cbx::get(StatedSizes::class)->toMillimetres((string) $number, (string) $unit);
	}

	/**
	 * For set_selection: is the chosen answer of a size question the nearest to a size the visitor named?
	 * Applies when every answer of the question is a length ("1,000 mm") and a size the visitor named lies
	 * within the question's range (a quarter beyond its ends). Empty when the choice is fine or nothing applies.
	 *
	 * @param string[] $visitorTexts what the visitor wrote in this conversation
	 * @param int $questionId
	 * @param string $selection the answer id
	 * @return array {visitorSaid, youChose, nearest, atOrAbove[]} or empty
	 */
	protected static function checkStatedSize(array $visitorTexts, $questionId, $selection) {
		return Cbx::get(StatedSizes::class)->check($visitorTexts, (int) $questionId, (string) $selection);
	}

	/**
	 * A sentence of the reply that restricts an answer ("only with", "nur mit", "requires", "no longer
	 * offered with") and names some of the alternatives its rule allows, but not all, is replaced by the
	 * rule's sentence (ruleInWords): "IP66 is only available with Stainless steel 1.4301, brushed or Stainless
	 * steel 1.4404 (Material) or with Solid door, double-lip gasket and 4-point lock (Door)."
	 *
	 * Live German takes said IP66 works "nur mit Edelstahl oder mit einer speziellen Tür" (1.4301 left
	 * out) and that the UL listing "wird mit dem Kühlgerät nicht mehr angeboten" (115 V left out). The
	 * prompt asks for availableWhen whole; this holds where the model does not.
	 *
	 * "Must" counts too: "Für IP66 … Das Material muss dafür Edelstahl 1.4301 oder 1.4404 sein" (a finder take,
	 * the door left out), and "for that" / "dafür" before a list joined by or: "brauchen Sie IP66 und dafür
	 * wiederum Edelstahl 1.4301 oder 1.4404" (another). So do "needs" / "braucht" / "erforderlich", unless
	 * negated just before ("nicht nötig"), and a choice offered "between" alternatives, the subject named in
	 * that sentence or the one before: "Für IP66 … entscheiden Sie zwischen Edelstahl 1.4404 oder einer Tür mit
	 * Doppellippendichtung" (a live German take, 1.4301 left out). "Required for IP66" names the subject after
	 * the restricting words ("double-lip gasket - required for IP66", a live English finder reply, where the door
	 * is one alternative of three).
	 *
	 * Last, a reply that names two or more of a rule's alternatives but not all of them anywhere - "1.4404 does
	 * it, the double-lip door is not needed" - gets the rule's sentence added as a paragraph of its own, once.
	 *
	 * Only rules that are a plain choice (alternatives joined by OR, each "question is answer") are
	 * checked - the claim the model shortens. A sentence counts when it names the answer before the
	 * restricting words (or, starting with a pronoun, the sentence before names it) and speaks of the
	 * alternatives' questions after it.
	 *
	 * Rules are catalog data, so this needs no configuration: it runs on the configurator and in the finder.
	 *
	 * @param string $text the reply
	 * @param int $productId
	 * @return string
	 */
	protected static function completeRuleClaims($text, $productId) {
		return Cbx::get(RuleClaimChecks::class)->complete((string) $text, (int) $productId);
	}

	/**
	 * Whether the text names one of the things, each a list of naming words, as whole words (namesWord():
	 * "230" is not found in "2.302,00").
	 *
	 * @param string $text
	 * @param array[] $things
	 * @return bool
	 */
	protected static function namesAnyOf($text, array $things) {
		return Cbx::get(ReplyWords::class)->namesAnyOf((string) $text, $things);
	}

	/**
	 * completeRuleClaims()' sentence pass.
	 *
	 * @param string $text
	 * @param array[] $claims getRuleClaimIndex()
	 * @param string $cue
	 * @param string $need
	 * @param string $negation
	 * @param string $forCue
	 * @param string $weakCue
	 * @param string $betweenCue
	 * @param string $or
	 * @return string
	 */
	protected static function completeRuleSentences($text, array $claims, $cue, $need, $negation, $forCue, $weakCue, $betweenCue, $or) {
		return Cbx::get(RuleClaimChecks::class)->completeSentences((string) $text, $claims, (string) $cue, (string) $need, (string) $negation, (string) $forCue, (string) $weakCue, (string) $betweenCue, (string) $or);
	}

	/**
	 * The rules of a product's questions and answers, projected without a configuration (rules are catalog
	 * data): questionId => [rule, answers => [answerId => rule]], only where something has a rule. The
	 * shape is explainQuestion's (hasRule, negated, conditions), with the labels in the current language.
	 *
	 * @param int $productId
	 * @return array[]
	 */
	protected static function getProductRules($productId) {
		return Cbx::get(RuleSentences::class)->ofProduct((int) $productId);
	}

	/**
	 * The product's plain-choice rules for completeRuleClaims(): per answer or question whose rule is
	 * alternatives joined by OR, each "question is answer" - its name, the words that name it, the words
	 * that name each alternative and the words of the alternatives' questions, and the rule in words.
	 *
	 * Words that name an answer are those of its title its sibling answers do not share ("1.4301",
	 * "gebürstet", but not "Edelstahl"), and a code with a digit ("UL-508A" of "UL-508A-Listung").
	 *
	 * @param int $productId
	 * @return array[] name, words[], alternatives[][], contextWords[], altQuestions[] (the alternatives' question ids), rule
	 */
	protected static function getRuleClaimIndex($productId) {
		return Cbx::get(RuleClaimChecks::class)->getIndex((int) $productId);
	}

	/**
	 * The words of a title that name it among its siblings: a code with a digit ("IP66", "1.4301",
	 * "UL-508A"), and words of six letters or more no sibling has, cut to eight letters so that a
	 * compound ("Doppellippen-Tür") still matches. With no siblings, every such word.
	 *
	 * @param string $title
	 * @param string[] $siblings
	 * @return string[] lower case
	 */
	protected static function namingWords($title, array $siblings) {
		return Cbx::get(ReplyWords::class)->namingWords((string) $title, array_map('strval', $siblings));
	}

	/**
	 * Where the first of the words appears in the text (case-insensitive), as a byte offset.
	 *
	 * @param string $text
	 * @param string[] $words lower case
	 * @return int|false
	 */
	protected static function findWords($text, array $words) {
		return Cbx::get(ReplyWords::class)->findWords((string) $text, array_map('strval', $words));
	}

	/**
	 * The reply of a turn that opened a configurator, without an offer to open it: "Shall I open the
	 * configurator for you?" / "Öffne ich den Konfigurator für Sie?" after it was opened (a live German take).
	 * A sentence that offers or asks to open or take the visitor there goes; a German statement written
	 * verb-first ("Öffne ich den Konfigurator für Sie -") is put in order ("Ich öffne ...").
	 *
	 * @param string $text
	 * @return string
	 */
	protected static function dropOpenOffer($text) {
		return Cbx::get(ReplyAssembly::class)->dropOpenOffer((string) $text);
	}

	/**
	 * Markdown links the panel can show as links stay; any other keeps only its label. A live English finder
	 * reply wrote "[Control cabinet Ström](tel:Control cabinet Ström)", which the window showed as raw text.
	 * Kept: http(s), a site path ("/..."), a back-office "index.php?...", a tel: link around a real phone number
	 * (written without its spaces) and a mailto: link around an e-mail address. The panel (chatadvisor.js,
	 * linkButton) renders exactly these.
	 *
	 * @param string $text
	 * @return string
	 */
	protected static function sanitizeLinks($text) {
		return Cbx::get(ReplyAssembly::class)->sanitizeLinks((string) $text);
	}

	/**
	 * The reply's sentences in a line, as completeRuleClaims() splits them.
	 *
	 * @param string $line
	 * @return string[]
	 */
	protected static function splitSentences($line) {
		return Cbx::get(ReplyWords::class)->splitSentences((string) $line);
	}

	/**
	 * A text with its thousands separators taken out of numbers ("1.000 mm" -> "1000 mm"), so a title and a
	 * reply that write a number differently still match. A grade ("1.4301") and decimals stay.
	 *
	 * @param string $text
	 * @return string lower case
	 */
	protected static function withPlainNumbers($text) {
		return Cbx::get(ReplyWords::class)->withPlainNumbers((string) $text);
	}

	/**
	 * Whether a text names one of the words as a word of its own: nothing of a word before it, and a code or
	 * number not running on ("100" is not in "1000 mm", "ip66" not in "ip667"). A cut stem ("doppelli") may go
	 * on into its word.
	 *
	 * @param string $text lower case
	 * @param string[] $words lower case
	 * @return bool
	 */
	protected static function namesWord($text, array $words) {
		return Cbx::get(ReplyWords::class)->namesWord((string) $text, array_map('strval', $words));
	}

	/**
	 * The answers of a product with the words that name each in a reply: namingWords() among its siblings,
	 * and its short title ("1.000 mm", "IP66") where no sibling's title holds it.
	 *
	 * @param int $productId
	 * @return array[] questionId, questionTitle, answerId, title, words[] (lower case, plain numbers)
	 */
	protected static function getAnswerMatchers($productId) {
		return Cbx::get(AnswerMatchers::class)->get((int) $productId);
	}

	/**
	 * What is selected in a configuration: questionId => the selection (an answer id for a choice).
	 *
	 * @param int $cartPositionId
	 * @return string[]
	 */
	protected static function getSelectedAnswers($cartPositionId) {
		return Cbx::get(SelectionSnapshots::class)->getSelectedAnswers((int) $cartPositionId);
	}

	/**
	 * A sentence that says something was added, set or changed is true to the configuration after the turn,
	 * or it goes. A live German take said "Die Tür mit Doppellippendichtung und 4-Punkt-Verriegelung wurde
	 * automatisch hinzugefügt – genau das, was IP66 braucht" while the configuration kept the foamed-in door.
	 * In its place the reply says what the question has now ("Tür bleibt Volltür, eingeschäumt.",
	 * CHATADVISOR_CLAIM_STAYS).
	 *
	 * A sentence counts when it has a word of change ("hinzugefügt", "eingestellt", "added", "set to"), is no
	 * question, and holds no negation, no "instead" and no "or" (those speak of choices, not of what was done);
	 * it is false when it names an answer of the product that is not selected after the turn.
	 *
	 * @param string $text
	 * @param int $productId
	 * @param string[] $after getSelectedAnswers() after the turn
	 * @return string
	 */
	protected static function checkChangeClaims($text, $productId, array $after) {
		return Cbx::get(ChangeClaimChecks::class)->check((string) $text, (int) $productId, $after);
	}

	/**
	 * A question that offers what the same turn already did goes: "Soll ich auf 1.000 mm wechseln?" after the
	 * width was set to 1,000 mm (a live German take). A question counts when it asks to do something ("Soll
	 * ich", "Shall I") and names an answer this turn selected.
	 *
	 * @param string $text
	 * @param int $productId
	 * @param string[] $before getSelectedAnswers() before the turn
	 * @param string[] $after getSelectedAnswers() after it
	 * @return string
	 */
	protected static function dropAskedAndDone($text, $productId, array $before, array $after) {
		return Cbx::get(ChangeClaimChecks::class)->dropAskedAndDone((string) $text, (int) $productId, $before, $after);
	}

	/**
	 * A code with a meaning borrowed from a sibling answer, put right. Answer titles of the form
	 * "<code> - <meaning>" ("IP66 - staubdicht, starkes Strahlwasser") carry the store's meaning of the code;
	 * a reply writing "IP66 - Spritzwasserschutz" gives it IP54's ("IP54 - staubgeschützt, Spritzwasser").
	 * Where the words just after the code name a sibling's meaning and none of its own, they are replaced by
	 * the code's own meaning. Wording of the reply's own ("IP66 - die richtige Wahl") stays.
	 *
	 * @param string $text
	 * @param int $productId
	 * @return string
	 */
	protected static function correctCodeLabels($text, $productId) {
		return Cbx::get(CodeChecks::class)->correctLabels((string) $text, (int) $productId);
	}

	/**
	 * A sentence that names a code of a kind the product's data uses - a material grade ("1.4301"), a class or
	 * norm with letters ("IP66", "UL-508A") - but one that neither the data nor the visitor wrote, goes: a live
	 * German take named "Edelstahl 1.4304", a grade the store does not have.
	 *
	 * @param string $text
	 * @param int[] $productIds the products the reply can speak of
	 * @param string[] $visitorTexts what the visitor wrote
	 * @return string
	 */
	protected static function dropInventedCodes($text, array $productIds, array $visitorTexts) {
		return Cbx::get(CodeChecks::class)->dropInvented((string) $text, $productIds, $visitorTexts);
	}

	/**
	 * A list of a question's answers that leaves out one of them that no rule restricts is completed, in place:
	 * "Für das Kühlgerät braucht es 230 V oder 400 V." -> "Für das Kühlgerät braucht es 230 V, 400 V oder 115 V."
	 * (a live German what-if take; 115 V has no rule and goes with the cooling unit too). An answer with a rule of
	 * its own may rightly be left out, so only answers without one count as missing.
	 *
	 * A sentence counts when it names two or more answers of one question joined by "or", says what is needed or
	 * possible ("braucht", "möglich", "gibt es", "needs", "available" …) and names an answer of another question the
	 * list is for ("für das Kühlgerät"); a list of recommendations ("für Lebensmittel Edelstahl 1.4301 oder 1.4404")
	 * names none and stays. A sentence that
	 * speaks of a rule whose alternatives are answers of that question (the IP66 rule naming the materials) is
	 * left to completeRuleClaims().
	 *
	 * @param string $text
	 * @param int $productId
	 * @return string
	 */
	protected static function completeChoiceLists($text, $productId) {
		return Cbx::get(ChoiceListChecks::class)->complete((string) $text, (int) $productId);
	}

	/**
	 * An answer's title up to its first comma ("115 V" of "115 V, 60 Hz, für Nordamerika") when no other answer's
	 * title starts the same, else the whole title.
	 *
	 * @param string $title
	 * @param string[] $allTitles the question's answers' titles
	 * @return string
	 */
	protected static function shortAnswerTitle($title, array $allTitles) {
		return Cbx::get(ReplyWords::class)->shortAnswerTitle((string) $title, array_map('strval', $allTitles));
	}

	/**
	 * The amounts of money a text writes, in cents: "6.052,00 €", "€ 420", "2,754.50 EUR".
	 *
	 * @param string $text
	 * @return int[]
	 */
	protected static function getMoneyFigures($text) {
		return Cbx::get(MoneyFigureChecks::class)->getMoneyFigures((string) $text);
	}

	/**
	 * A written amount in cents: two digits after the last point or comma are cents, any other point, comma or
	 * space groups thousands.
	 *
	 * @param string $figure
	 * @return int
	 */
	protected static function parseAmount($figure) {
		return Cbx::get(MoneyFigureChecks::class)->parseAmount((string) $figure);
	}

	/**
	 * A sentence that names an amount of money the turn's data does not hold goes: a live German what-if take gave
	 * the material's share as "etwa 2.754 €", a figure it had worked out itself and that did not add up. An amount
	 * counts as held when the tool results, the prompt's blocks or the conversation so far write it (as a price or
	 * as a number), or when it is the difference of two amounts of one tool result (a preview's before and after).
	 *
	 * @param string $text
	 * @param string[] $toolResults the turn's tool results, as the model got them
	 * @param string $context the prompt's blocks and the conversation, as text
	 * @return string
	 */
	protected static function dropUnfoundFigures($text, array $toolResults, $context) {
		return Cbx::get(MoneyFigureChecks::class)->dropUnfoundFigures((string) $text, array_map('strval', $toolResults), (string) $context);
	}

	/**
	 * Whether a round's tool results held a selection back or put one back (notNeeded, undone).
	 *
	 * @param array[] $results the round's tool_result blocks
	 * @return bool
	 */
	protected static function roundWasOverruled(array $results) {
		return Cbx::get(ModelRounds::class)->wasOverruled($results);
	}

	/**
	 * The title of a question's preset answer, in the page's language; '' without one.
	 *
	 * @param int $questionId
	 * @return string
	 */
	protected static function getPresetAnswerTitle($questionId) {
		return Cbx::get(AnswerFacts::class)->getPresetAnswerTitle((int) $questionId);
	}

	/**
	 * Whether a condition is `<question> is <answer>` for one of the pairs.
	 *
	 * @param array $item projectRule's condition
	 * @param array[] $pairs [[questionId, answerId], ...]
	 * @return bool
	 */
	protected static function isConditionOn(array $item, array $pairs) {
		return Cbx::get(UnneededExtras::class)->isConditionOn($item, $pairs);
	}

	/**
	 * Whether conditions hold with `<question> is <answer>` counted as not met, for each of the pairs: does the
	 * rule need those answers?
	 * Read both with AND before OR and strictly left to right; only when both readings hold is the answer
	 * called not needed - a rule mixing AND and OR without brackets is not guessed at.
	 *
	 * @param array[] $conditions projectRule's conditions
	 * @param array[] $pairs [[questionId, answerId], ...]
	 * @return bool
	 */
	protected static function conditionsHoldWithout(array $conditions, array $pairs) {
		return Cbx::get(UnneededExtras::class)->conditionsHoldWithout($conditions, $pairs);
	}

	/**
	 * The satisfied `<question> is <answer>` conditions among the pairs.
	 *
	 * @param array[] $conditions projectRule's conditions
	 * @param array[] $found by reference, [[questionId, answerId], ...]
	 * @param array[] $pairs the pairs to look for
	 */
	protected static function collectMetPairs(array $conditions, array &$found, array $pairs) {
		Cbx::get(UnneededExtras::class)->collectMetPairs($conditions, $found, $pairs);
	}

	/**
	 * Where a question comes in the product: page order, then question order.
	 *
	 * @param int $questionId
	 * @return int
	 */
	protected static function getCatalogRank($questionId) {
		return Cbx::get(UnneededExtras::class)->getCatalogRank((int) $questionId);
	}

	/**
	 * Whether an answer costs extra: a price, or a calculation for its price.
	 *
	 * @param int $questionId
	 * @param int|string $answerId
	 * @return bool
	 */
	protected static function isPaidAnswer($questionId, $answerId) {
		return Cbx::get(UnneededExtras::class)->isPaidAnswer((int) $questionId, (string) $answerId);
	}

	/**
	 * After a selection in a turn: this turn's earlier paid extras (chosen without wanted_for_itself) that a
	 * met rule no longer needs go back to their previous answer.
	 *
	 * @param stdClass $turn
	 * @param int $cartPositionId
	 * @param int $justChangedQuestionId the selection just made (never undone here)
	 * @return array[] what was put back: {questionId, selection, previous, notNeeded}
	 */
	protected static function undoUnneededExtras($turn, $cartPositionId, $justChangedQuestionId) {
		return Cbx::get(UnneededExtras::class)->undo(($turn instanceof stdClass) ? $turn : null, (int) $cartPositionId, (int) $justChangedQuestionId);
	}

	/**
	 * The conditions of a rule that hold now, in words ("Material is Stainless steel 1.4404").
	 *
	 * @param array[] $conditions
	 * @param string[] $met by reference
	 */
	protected static function collectMetConditions(array $conditions, array &$met, array $leaveOut = array()) {
		Cbx::get(UnneededExtras::class)->collectMetConditions($conditions, $met, $leaveOut);
	}

	/**
	 * Why a question and its answers are or are not available in this configuration: explainQuestion's
	 * answer - each rule with its conditions, and `blockedBy`. Empty without a configuration.
	 *
	 * @param int $cartPositionId
	 * @param int $questionId
	 * @return array explainQuestion's data
	 */
	protected static function getExplanation($cartPositionId, $questionId) {
		return Cbx::get(RuleExplanations::class)->get((int) $cartPositionId, (int) $questionId);
	}

	/**
	 * The reason as the live block prints it, from the whole rule of a question ($answerId 0) or of one of its
	 * answers: " - needs Material is Stainless steel 1.4301 (now: Powder-coated steel) OR Door is Solid door,
	 * double-lip gasket (now: Solid door, foamed-in gasket)". A rule of one condition reads as describeBlockers
	 * prints it.
	 *
	 * The and/or is the point. The failing conditions alone, listed, read as a recipe: an advisor told that IP66
	 * "needs" stainless steel and the double-lip door chose the stainless steel and bought the door as well
	 * (+ EUR 420), though the store's rule asks for either.
	 *
	 * @param array $explanation getExplanation()
	 * @param int $answerId
	 * @return string
	 */
	protected static function describeRule(array $explanation, $answerId) {
		return Cbx::get(RuleExplanations::class)->describeRule($explanation, (int) $answerId);
	}

	/**
	 * describeRule()'s worker: conditions, AND/OR and brackets in words. Empty when a condition cannot be put
	 * in words (a calculation, a customer group): the caller falls back to the failing conditions.
	 *
	 * @param array[] $conditions projectRule()'s `conditions`
	 * @return string
	 */
	protected static function describeConditions(array $conditions) {
		return Cbx::get(RuleExplanations::class)->describeConditions($conditions);
	}

	/**
	 * What blocks a question or its answers in this configuration - explainQuestion's `blockedBy`.
	 *
	 * @param int $cartPositionId
	 * @param int $questionId
	 * @return array[] explainQuestion's blockers; an answer's carry forAnswerId
	 */
	protected static function getBlockers($cartPositionId, $questionId) {
		return Cbx::get(RuleExplanations::class)->getBlockers((int) $cartPositionId, (int) $questionId);
	}

	/**
	 * The reason as the live block prints it: " - needs Drive is Motor with remote control (now:
	 * Crank handle)". For a question ($answerId 0) its own rule's blockers, for an answer that
	 * answer's. Empty when the rule names nothing a visitor could change (a calculation, say).
	 *
	 * @param array[] $blockers getBlockers()
	 * @param int $answerId
	 * @return string
	 */
	protected static function describeBlockers(array $blockers, $answerId) {
		return Cbx::get(RuleExplanations::class)->describeBlockers($blockers, (int) $answerId);
	}

	/**
	 * History as the API accepts it: user/assistant roles alternating or not (the API tolerates
	 * repeats), string content, capped in count and per-message size.
	 *
	 * @param array $history
	 * @return array[]
	 */
	protected static function sanitizeHistory(array $history) {
		return Cbx::get(HistoryCleaning::class)->clean($history);
	}

	/**
	 * Searches the catalog for the find_products tool.
	 *
	 * Through the store's catalog search (ConfigboxCatalogSearchHelper) - Smart Search on Joomla, the
	 * WordPress/Magento integrations' search once they register one, the built-in scorer otherwise - so
	 * the advisor finds what the site search finds, including a store's own indexed fields and the
	 * options a product offers.
	 *
	 * The search's hits are only candidates: it answers from an index built for everybody. A product
	 * is returned only if THIS visitor may be offered it (getCatalogProductIds(), narrowed by
	 * onConfigboxFilterCatalogIndexProductIds), so a product the visitor may not see still cannot be
	 * found by searching for it - and one past the brief's 250-product cap still can. Products whose
	 * summary line (the store's information sources) holds a query word follow the search's hits. Over-fetches, because candidates dropped here must not shrink the
	 * result below $limit.
	 *
	 * @param string $query
	 * @param int $limit
	 * @return array[] The matching index entries, best first
	 */
	protected static function findCatalogProducts($query, $limit) {
		return Cbx::get(ProductSearch::class)->find((string) $query, (int) $limit);
	}

	/**
	 * The long form of ONE product, for get_product_details: everything the core itself knows that
	 * helps decide whether this is the right product.
	 *
	 * It is not the configurator's catalog digest. That digest exists to CONFIGURE a product - it
	 * carries every rule, price, default and selection format, because an assistant driving a
	 * configuration needs all of it. Deciding between products needs a different, much smaller
	 * reading: what it is, what it costs to start from, and what it will ask you to choose. Handing
	 * a product finder the full digest for each of five candidates would spend the conversation's
	 * budget on rules for products the visitor is about to rule out.
	 *
	 * @param int $productId Already checked against the catalog index by the caller
	 * @return array
	 */
	protected static function buildProductDetails($productId) {
		return Cbx::get(ProductDetails::class)->build((int) $productId);
	}

	/**
	 * The system blocks for the PRODUCT FINDER on list pages.
	 *
	 * Deliberately not a variant of buildSystemBlocks(). That one briefs an assistant sitting inside
	 * one product, and almost every rule it carries is about a thing this surface does not have: a
	 * live configuration, selections that can go stale between messages, questions that rules enable
	 * and disable, a cart position its tools act on. Threading a second mode through it would make
	 * both harder to read and neither more correct.
	 *
	 * What this one has to get right is different, and smaller:
	 *
	 * - the job is CHOOSING, not configuring - narrow the catalog to one or two candidates and hand
	 *   the visitor over;
	 * - the handover is the point. A product finder that gives good advice and leaves the visitor to
	 *   find the product themselves has failed at the only thing it is for;
	 * - it must not invent products. A model holding a catalog index will cheerfully extrapolate a
	 *   variant that would be reasonable to stock, and in this store's own voice;
	 * - the index is a SHORT reading of each product, and the model has to know that, or it will
	 *   answer detailed questions from a one-line summary rather than fetching the depth.
	 *
	 * @return array[] System blocks for the API payload
	 */
	protected static function buildCatalogSystemBlocks() {
		return Cbx::get(FinderBriefing::class)->build();
	}

	/**
	 * THE CATALOG INDEX - the "short set" the product finder is briefed with.
	 *
	 * One line per product in the store, carrying only what it takes to RECOGNISE a product as a
	 * candidate: what it is called, what it is, roughly what it costs, and where it lives. Not what
	 * it takes to advise on one in depth - that is the long set, fetched per product through
	 * get_product_information() once the conversation has narrowed to a shortlist.
	 *
	 * THAT SPLIT IS THE WHOLE DESIGN. A product finder has to know the catalog exists before the
	 * visitor has said anything, so this rides in every conversation's prefix and is paid for on
	 * every turn. A full knowledge document per product - specifications, options, documents,
	 * photometrics - is 20-200x the size and is wanted for two or three products per conversation,
	 * so putting it in the prefix would mean paying for the entire catalog in depth to answer
	 * "what do you have for a stairwell?". Lean here, deep on demand.
	 *
	 * WHAT A STORE ADDS. The summary line is the core's own reading of a product. A store that keeps
	 * better matching copy elsewhere - application notes, a selection guide, a profile per product -
	 * declares it through onConfigboxGetProductInformationSources()'s `summary` callback, which is
	 * folded in here, and through onConfigboxGetCatalogInformationSources() for knowledge that is
	 * about the catalog as a whole rather than one product.
	 *
	 * VISIBILITY IS NOT THIS METHOD'S CALL ALONE. Core knows about publishing and nothing else; a
	 * store where products are gated per customer group, per country or per contract has to be able
	 * to narrow the list, or the assistant will cheerfully propose something the visitor cannot
	 * open. onConfigboxFilterCatalogIndexProductIds() exists for that, and it INTERSECTS: every
	 * observer with an opinion must allow a product for it to survive. Same reasoning as the
	 * availability veto - a mistake there must cost a proposal, never leak one.
	 *
	 * @see getCatalogInformationSources()  store-wide knowledge, inline or fetched
	 * @see CATALOG_INDEX_MAX_PRODUCTS      what happens to a catalog bigger than the prefix can hold
	 * @return array[] Keyed by product id, in list order
	 */
	public static function getCatalogIndex() {
		return Cbx::get(CatalogIndex::class)->get();
	}

	/**
	 * @return array[] Keyed by product id
	 * @throws Exception
	 */
	protected static function buildCatalogIndex() {
		return Cbx::get(CatalogIndex::class)->build();
	}

	/**
	 * @var int[]|null Memo of getCatalogProductIds()
	 */
	protected static $memoCatalogProductIds = null;

	/**
	 * Every product THIS visitor may be offered, uncapped, in storefront order - the catalog index
	 * before CATALOG_INDEX_MAX_PRODUCTS cuts it. find_products searches this, so a product past the
	 * brief's cap is still found.
	 *
	 * @return int[] id => id
	 * @throws Exception
	 */
	protected static function getCatalogProductIds() {
		return Cbx::get(CatalogIndex::class)->getProductIds();
	}

	/**
	 * One product's catalog index entry - what the brief and find_products say about it.
	 *
	 * @param int $productId
	 * @return array|null NULL when the product cannot be read
	 * @throws Exception
	 */
	protected static function buildCatalogEntry($productId) {
		return Cbx::get(CatalogEntries::class)->build((int) $productId);
	}

	/**
	 * Lets a site narrow the catalog to what THIS visitor may actually be offered.
	 *
	 * Intersects: an observer returning an array keeps only those ids; one returning NULL (or not
	 * implementing the method) has no opinion. Several observers therefore AND together, and a
	 * single one of them can only ever remove.
	 *
	 * @param int[] $productIds id => id
	 * @return int[] id => id
	 */
	protected static function filterCatalogIndexProductIds(array $productIds) {
		return Cbx::get(CatalogIndex::class)->filterProductIds($productIds);
	}

	/**
	 * Published list titles, id => title.
	 *
	 * @return string[]
	 */
	protected static function getListTitles() {
		return Cbx::get(ListTitles::class)->get();
	}

	/**
	 * One product's summary line for the index: the store's own `summary` source if it declared one,
	 * otherwise the product's short description.
	 *
	 * Tags out and whitespace collapsed, because this goes into a prompt - markup spends tokens and
	 * tells the model nothing. Cut on a word boundary with an ellipsis so the model can see that it
	 * is reading a truncation and should fetch the full source if the detail matters.
	 *
	 * @param object $product
	 * @return string
	 */
	protected static function summarizeForCatalogIndex($product) {
		return Cbx::get(CatalogEntries::class)->summarize($product);
	}

	/**
	 * The store's summary line for a product in one language - what the brief shows for it, from the
	 * first information source with a `summary` that answers. For the search index, which builds every
	 * language in one request: the callback gets the language as its second argument, and for the call
	 * ConfigBox's own current language is switched to it, so a callback that reads translated texts
	 * through KText gets that language too. Restored afterwards, whatever happens.
	 *
	 * @param int $productId
	 * @param string $languageTag e.g. de-DE
	 * @return string '' when no source summarises this product
	 */
	public static function getProductSummaryLine($productId, $languageTag) {
		return Cbx::get(InformationReader::class)->getSummaryLine((int) $productId, (string) $languageTag);
	}

	/**
	 * Calls one source's `summary` callback, bounded and never fatal.
	 *
	 * @param array $source A normalised declaration
	 * @param int $productId
	 * @return string '' when the source has no summary, returned nothing useful, or failed
	 */
	protected static function readProductInformationSummary(array $source, $productId, $languageTag = '') {
		return Cbx::get(InformationReader::class)->readSummary($source, (int) $productId, (string) $languageTag);
	}

	/**
	 * Markup out, whitespace collapsed, cut on a word boundary.
	 *
	 * @param string $text
	 * @param int $maxChars
	 * @return string
	 */
	protected static function trimForPrompt($text, $maxChars) {
		return Cbx::get(PromptText::class)->shorten((string) $text, (int) $maxChars);
	}

	/**
	 * STORE-WIDE knowledge sources, declared the same way product ones are.
	 *
	 * The product sources answer "tell me more about THIS product". This answers "how does this
	 * catalog work" - a selection guide, a matching profile per product, a comparison table, the
	 * ranges and what distinguishes them. A product finder needs that kind of thing to narrow a
	 * catalog at all, and there is nowhere to hang it off a single product because it is about the
	 * relationships between them.
	 *
	 * Same declaration shape, same two modes, same reasoning for each (see
	 * getProductInformationSources()): `inline` rides in every conversation's prefix and must be
	 * small and nearly always useful; `fetch` is read on demand and is where anything long belongs.
	 * A fetch callback is called as `callback($query, $context)` - no product id, because there is
	 * no product.
	 *
	 * @return array[] Normalised declarations, keyed by id
	 */
	public static function getCatalogInformationSources() {
		return Cbx::get(InformationSources::class)->getOfCatalog();
	}

	/**
	 * Reads one store-wide source. Mirrors readProductInformation() for the catalog sources.
	 *
	 * @param string $id The source id
	 * @param string $query Optional, passed to the callback
	 * @param array $context Merged into the callback's context
	 * @return array{ok: bool, text: string, error: string}
	 */
	public static function readCatalogInformation($id, $query = '', array $context = array()) {
		return Cbx::get(InformationReader::class)->readOfCatalog((string) $id, (string) $query, $context);
	}

	/**
	 * One request to a language model - kept for code written before ConfigboxAiGateway, which is
	 * what it is now. The key is the one of the provider the payload's model belongs to; the
	 * parameter is ignored.
	 *
	 * @param array $payload An Anthropic Messages API request whose `model` is a ConfigboxAiModels choice
	 * @param string $apiKey Ignored
	 * @param int $timeout
	 * @return array The answer, in the Anthropic Messages API shape
	 * @throws Exception on transport or API errors (visitor-safe message, details in the log)
	 * @deprecated Call ConfigboxAiGateway::send()
	 */
	public static function callApi(array $payload, $apiKey = '', $timeout = 300) {
		return Cbx::get(ModelTransport::class)->send($payload, (int) $timeout);
	}

}
