<?php
defined('CB_VALID_ENTRY') or die();

use Rovexo\CbxCore\Assistant\BackOffice\Screens\LegalDrafts;
use Rovexo\CbxCore\Assistant\BackOffice\Screens\ScreenAvailability;
use Rovexo\CbxCore\Assistant\BackOffice\Screens\ScreenBriefing;
use Rovexo\CbxCore\Assistant\BackOffice\Screens\ScreenContext;
use Rovexo\CbxCore\Assistant\BackOffice\Screens\ScreenToolDefinitions;
use Rovexo\CbxCore\Assistant\BackOffice\Screens\ScreenToolRunner;
use Rovexo\CbxCore\Assistant\BackOffice\Screens\StoreWebsite;
use Rovexo\CbxCore\Cbx;

/**
 * ConfigboxAdminAssistantScreen - the name from before the namespaces: what the back-office assistant knows about the
 * screen in front of the administrator, and the tools that work on it. Every method forwards to a service; new code
 * asks for that.
 *
 * Rovexo\CbxCore\Assistant\BackOffice\Screens:
 *   ScreenContext          the screen as the browser read it, checked and cut to size, and how the model is told it
 *   ScreenAvailability     whether the assistant works on a back-office screen (not in the builder on the storefront)
 *   ScreenBriefing         what the system prompt says about the screen and its tools; the "Show me" label
 *   ScreenToolDefinitions  the tools the model gets, with the event that lets a store add one
 *   ScreenToolRunner       runs a tool, a store's own through its event
 *   ScreenPointing         point_at and scroll_screen
 *   ValueProposals         propose_values
 *   StoreWebsite           read_store_website, and which site that is
 *   LegalBasis             read_legal_basis
 *   LegalDrafts            draft_text, and the draft's Markdown as HTML with its gaps marked
 *
 * The tools: explain the screen (point_at outlines a part of the page), fill it in (propose_values puts values on the
 * form as proposals the administrator accepts or undoes - the Save stays theirs), read the store's own website
 * (read_store_website), and draft a legal text from what the store already knows (read_legal_basis, draft_text - the
 * draft goes into the legal text editor and is never saved by the assistant).
 *
 * THE SCREEN COMES FROM THE BROWSER. The panel reads the page it sits on when a message goes out
 * (configbox/adminassistant::readScreen(): its title, its parts, its fields with their labels, values and choices) and
 * posts it as `context`. Nothing here trusts it: it is cut to size, the names are checked, and a proposal is only ever
 * a value in the browser until the administrator saves the form - with their own permissions.
 *
 * In the builder on the storefront none of this is offered: the page there is the shop, and the builder has its own
 * way of pointing at things (ConfigboxBuilderAssistant).
 *
 * Customizing: a store adds tools of its own or changes what the model is told with the events below.
 *
 *   onConfigboxAssistantScreenTools   (array &$tools)            the tool definitions the model gets on a screen
 *   onConfigboxAssistantScreenTool    (string $name, array $input, array|null &$outcome)
 *                                     runs a tool of the store's own: set $outcome to array{text, isError, event?}
 *
 * A class `CbxCustom\Assistant\BackOffice\Screens\<Service>` in <customization>/src/ that extends a service stands in
 * for it.
 *
 * @see ConfigboxAdminAssistantHelper the turn loop that calls this
 * @see docs/customization/com_configbox_back_office_assistant.md
 * @see docs/internal/modernization/old-and-new-names.md
 */
class ConfigboxAdminAssistantScreen {

	/** Marks a class that only forwards */
	const CBX_FACADE = true;

	const MAX_FIELDS = ScreenContext::MAX_FIELDS;
	const MAX_PARTS = ScreenContext::MAX_PARTS;
	const MAX_VALUE = ScreenContext::MAX_VALUE;
	const MAX_OPTIONS = ScreenContext::MAX_OPTIONS;

	/** How much of a page of the store's website the model gets, in characters. */
	const MAX_WEBSITE_TEXT = StoreWebsite::MAX_TEXT;

	/**
	 * @param array $raw What the panel posted as `context`
	 * @see ScreenContext::set()
	 */
	public static function setContext(array $raw) {
		Cbx::get(ScreenContext::class)->set($raw);
	}

	/**
	 * @return array|null
	 * @see ScreenContext::get()
	 */
	public static function getContext() {
		return Cbx::get(ScreenContext::class)->get();
	}

	/**
	 * Whether the screen tools are offered in this turn: in the back office, not in the builder.
	 *
	 * @return bool
	 * @see ScreenAvailability::isOn()
	 */
	public static function isOn() {
		return Cbx::get(ScreenAvailability::class)->isOn();
	}

	/**
	 * @return string The screen, its parts and its fields; '' when the browser named none
	 * @see ScreenContext::describe()
	 */
	public static function describeContext() {
		return Cbx::get(ScreenContext::class)->describe();
	}

	/**
	 * What the system prompt says about the screen and the tools that work on it.
	 *
	 * @return string
	 * @see ScreenBriefing::get()
	 */
	public static function getBriefing() {
		return Cbx::get(ScreenBriefing::class)->get();
	}

	/**
	 * The text of the "Show me" link after each part of a screen's explanation, in the admin's language (KText key
	 * "Show me", overridable in overrides.ini). The briefing names it, and ConfigboxChatAdvisorHelper::renderModelText()
	 * writes it for a link the model wrote in English all the same.
	 *
	 * @return string
	 * @see ScreenBriefing::getShowMeLabel()
	 */
	public static function getShowMeLabel() {
		return Cbx::get(ScreenBriefing::class)->getShowMeLabel();
	}

	/**
	 * The tools that move the browser without changing anything, in the back office and in the builder alike.
	 *
	 * @return array[] Messages API tool definitions
	 * @see ScreenToolDefinitions::getMoving()
	 */
	public static function getMovingToolDefinitions() {
		return Cbx::get(ScreenToolDefinitions::class)->getMoving();
	}

	/**
	 * @param bool $evenInBuilder A connected app gets one list for both places (ConfigboxAssistantAppTools)
	 * @return array[] Messages API tool definitions
	 * @see ScreenToolDefinitions::get()
	 */
	public static function getToolDefinitions($evenInBuilder = false) {
		return Cbx::get(ScreenToolDefinitions::class)->get((bool) $evenInBuilder);
	}

	/**
	 * @param string $name
	 * @return bool Whether the tool is one of this class's (or a store's, through the event)
	 * @see ScreenToolDefinitions::has()
	 */
	public static function isOwnTool($name) {
		// Only a text was ever a tool's name. The tools are asked for all the same: a store's observer of them was
		// always told
		if (!is_string($name)) {
			Cbx::get(ScreenToolDefinitions::class)->get();
			return false;
		}
		return Cbx::get(ScreenToolDefinitions::class)->has($name);
	}

	/**
	 * What the live line says while a tool of this class runs.
	 *
	 * @param string $name
	 * @param array  $input
	 * @return string
	 * @see ScreenToolDefinitions::describeNow()
	 */
	public static function describeNow($name, array $input) {
		// The names were compared loosely: TRUE read as the first tool, and nothing else that is no text as any
		if ($name === true) {
			$name = 'point_at';
		}
		return is_string($name) ? Cbx::get(ScreenToolDefinitions::class)->describeNow($name, $input) : '';
	}

	/**
	 * Runs a tool of this class.
	 *
	 * @param string $name
	 * @param array  $input
	 * @return array{text: string, isError: bool, event: array|null} `event`: the journal row's event_type, detail and
	 *               payload (the panel acts on point, propose and draft)
	 * @see ScreenToolRunner::run()
	 */
	public static function runTool($name, array $input) {
		// The names were compared loosely: TRUE read as the first tool. Whatever else is no text is the text PHP
		// makes of it, as it was in the refusal
		if ($name === true) {
			$name = 'point_at';
		}
		return Cbx::get(ScreenToolRunner::class)->run((string) $name, $input);
	}

	/**
	 * The store's website: Store information's, else this site's own address.
	 *
	 * @return string e.g. "https://www.example.com"
	 * @see StoreWebsite::getBase()
	 */
	public static function getWebsiteBase() {
		return Cbx::get(StoreWebsite::class)->getBase();
	}

	/**
	 * Markdown of the model with its gaps marked: [[…]] becomes <mark class="cb-legal-gap">.
	 *
	 * @param string $markdown
	 * @return string Safe HTML
	 * @see LegalDrafts::render()
	 */
	public static function renderDraftText($markdown) {
		return Cbx::get(LegalDrafts::class)->render((string) $markdown);
	}

}
