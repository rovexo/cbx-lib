<?php
defined('CB_VALID_ENTRY') or die();

/**
 * What the back-office assistant knows about the screen in front of the administrator, and the five tools that work on
 * it: explain it (point_at outlines a part of the page), fill it in (propose_values puts values on the form as
 * proposals the administrator accepts or undoes - the Save stays theirs), read the store's own website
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
 * @see ConfigboxAdminAssistantHelper the turn loop that calls this
 * @see docs/customization/com_configbox_back_office_screens.md
 */
class ConfigboxAdminAssistantScreen {

	const MAX_FIELDS = 120;
	const MAX_PARTS = 40;
	const MAX_VALUE = 300;
	const MAX_OPTIONS = 40;

	/** How much of a page of the store's website the model gets, in characters. */
	const MAX_WEBSITE_TEXT = 12000;

	/** @var array|null The screen of this request, sanitized. */
	protected static $context = null;

	/**
	 * @param array $raw What the panel posted as `context`
	 */
	public static function setContext(array $raw) {

		$clean = function ($value, $length = self::MAX_VALUE) {
			$value = is_scalar($value) ? trim((string) $value) : '';
			$value = preg_replace('/\s+/u', ' ', $value);
			return function_exists('mb_substr') ? mb_substr($value, 0, $length) : substr($value, 0, $length);
		};

		$context = array(
			'screen' => preg_replace('/[^a-z0-9:_\/.-]/i', '', $clean(isset($raw['screen']) ? $raw['screen'] : '', 120)),
			'label' => array(),
			'parts' => array(),
			'fields' => array(),
		);

		foreach (array_slice((array) (isset($raw['label']) ? $raw['label'] : array()), 0, 4) as $piece) {
			$piece = $clean($piece, 80);
			if ($piece !== '') {
				$context['label'][] = $piece;
			}
		}

		foreach (array_slice((array) (isset($raw['parts']) ? $raw['parts'] : array()), 0, self::MAX_PARTS) as $part) {
			$id = is_array($part) && isset($part['id']) ? (string) $part['id'] : '';
			if (!preg_match('/^p[0-9]{1,3}$/', $id)) {
				continue;
			}
			$context['parts'][$id] = $clean(isset($part['label']) ? $part['label'] : '', 120);
		}

		foreach (array_slice((array) (isset($raw['fields']) ? $raw['fields'] : array()), 0, self::MAX_FIELDS) as $field) {

			$name = is_array($field) && isset($field['name']) ? (string) $field['name'] : '';

			if (!preg_match('/^[A-Za-z0-9_\[\].-]{1,120}$/', $name) || isset($context['fields'][$name])) {
				continue;
			}

			$options = array();

			foreach (array_slice((array) (isset($field['options']) ? $field['options'] : array()), 0, self::MAX_OPTIONS) as $option) {
				if (is_array($option) && isset($option['value'])) {
					$options[$clean($option['value'], 80)] = $clean(isset($option['label']) ? $option['label'] : '', 80);
				}
			}

			$context['fields'][$name] = array(
				'name' => $name,
				'label' => $clean(isset($field['label']) ? $field['label'] : '', 120),
				'type' => preg_replace('/[^a-z-]/', '', $clean(isset($field['type']) ? $field['type'] : 'text', 20)),
				'value' => $clean(isset($field['value']) ? $field['value'] : ''),
				'options' => $options,
				'part' => (isset($field['part']) && preg_match('/^p[0-9]{1,3}$/', (string) $field['part'])) ? (string) $field['part'] : '',
			);
		}

		self::$context = $context;
	}

	/**
	 * @return array|null
	 */
	public static function getContext() {
		return self::$context;
	}

	/**
	 * Whether the screen tools are offered in this turn: in the back office, not in the builder.
	 *
	 * @return bool
	 */
	public static function isOn() {
		return !ConfigboxBuilderAssistant::isOn();
	}

	/**
	 * @return string The screen, its parts and its fields; '' when the browser named none
	 */
	public static function describeContext() {

		$lines = array();
		$context = self::$context;

		if ($context && ($context['label'] || $context['parts'] || $context['fields'])) {

			$lines[] = 'THE SCREEN IN FRONT OF THE ADMIN, read from their browser: '.($context['label'] ? implode(' > ', $context['label']) : $context['screen']).($context['screen'] !== '' ? ' (screen id "'.$context['screen'].'")' : '').'.';

			if ($context['parts']) {
				$parts = array();
				foreach ($context['parts'] as $id => $label) {
					$parts[] = $id.' "'.$label.'"';
				}
				$lines[] = 'Its parts, top to bottom: '.implode(', ', $parts).'.';
			}

			if ($context['fields']) {
				$lines[] = 'Its fields (name, label, current value, choices):';
				foreach ($context['fields'] as $field) {
					$line = '- '.$field['name'].' "'.$field['label'].'" = '.($field['value'] === '' ? '(empty)' : '"'.$field['value'].'"');
					if ($field['options']) {
						$choices = array();
						foreach ($field['options'] as $value => $label) {
							$choices[] = $value.($label !== '' && $label !== $value ? ' ('.$label.')' : '');
						}
						$line .= ' - choices: '.implode(', ', $choices);
					}
					$lines[] = $line;
				}
			}
		}

		return implode("\n", $lines);
	}

	/**
	 * What the system prompt says about the screen and the tools that work on it.
	 *
	 * @return string
	 */
	public static function getBriefing() {

		if (!self::isOn()) {
			return '';
		}

		$lines = array();
		$context = self::$context;
		$described = self::describeContext();

		if ($described !== '') {
			$lines[] = $described;
			$lines[] = '';
			$lines[] = 'EXPLAINING THE SCREEN. When the admin asks what this screen is for, answer short: one sentence on what the screen decides, then its parts as a numbered list, each with what it means for THIS store, and after each a Markdown link ['.self::getShowMeLabel().'](#cb-part-<id>) with the part\'s id, which outlines that part on their page. Write that link exactly so - its text in the admin\'s language as given here, the # and the id, never an address in front of it. point_at outlines one part right away. Look things up in the guide (cbx_search_docs) rather than guessing, and end with what is worth doing next.';
		}

		if ($context && $context['fields']) {
			$lines[] = '';
			$lines[] = 'FILLING IN THIS SCREEN. To put values into fields of this screen, use propose_values, NOT the entity tools: the values appear on the form as proposals, the admin accepts or undoes each one, and saves the form themselves. Use only field names from the list above, and for a field with choices one of its choice values. Give each value its source (the page or the record it comes from). Leave out what you could not find, and ask for it in your reply. Records that are not on this screen are changed with the entity tools as before.';
		}

		$lines[] = '';
		$lines[] = 'THE STORE\'S WEBSITE. read_store_website reads one page of the store\'s own website (that site only). Its imprint, legal notice or contact page usually has the company name, address, phone, VAT ID and register number - read it when the admin asks you to fill something in "from my website".';
		$lines[] = '';
		$lines[] = 'DRAFTING TEXTS. Legal texts (privacy notice, terms, withdrawal policy, delivery information, accessibility statement, imprint ...) are drafted with draft_text, from what the store has entered: call read_legal_basis for the text first - it gives the store\'s details, the services it uses and the template with the usual sections - and read anything else with the entity tools. Never invent a fact, and never a figure: periods and deadlines (the withdrawal period, the refund deadline) come from read_legal_basis (withdrawalPeriodDays, withdrawalByLaw); where it has none, write the sentence without a number. What CBX cannot know is a gap, written in the text as [[what is missing]] and listed in gaps. Each section names the store data it is built from (sources, in the admin\'s words: "Your business", "Payment", "AI chat"). One language per draft, the admin\'s unless they ask for another. You never save a legal text: the admin inserts the draft into the legal text editor, reads it, fills the gaps and saves it. After draft_text, say in two sentences what the draft is built from and what it could not know, and ask for the first gap. Do not write legal texts with the entity tools. The imprint (legal notice) is optional: most websites have one in their own pages, so draft it when the admin asks for it, from the seller details (legal name, address, contact, managing director, company register, VAT ID).';

		return implode("\n", $lines);
	}

	/**
	 * The text of the "Show me" link after each part of a screen's explanation, in the admin's language (KText key
	 * "Show me", overridable in overrides.ini). The briefing names it, and ConfigboxChatAdvisorHelper::renderModelText()
	 * writes it for a link the model wrote in English all the same.
	 *
	 * @return string
	 */
	public static function getShowMeLabel() {
		$label = trim(str_replace(array('[', ']', "\n"), '', (string) KText::_('Show me')));
		return ($label !== '') ? $label : 'Show me';
	}

	/**
	 * The tools that move the browser without changing anything, in the back office and in the builder alike.
	 *
	 * @return array[] Messages API tool definitions
	 */
	public static function getMovingToolDefinitions() {
		return array(
			array(
				'name' => 'scroll_screen',
				'description' => 'Scroll the administrator\'s page, as they would: to the top, to the bottom, or up or down by most of a window. In the back office also to one part of the screen or one field of the form, without the outline of point_at.',
				'input_schema' => array(
					'type' => 'object',
					'properties' => array(
						'to' => array('type' => 'string', 'enum' => array('top', 'bottom', 'up', 'down', 'part', 'field')),
						'part' => array('type' => 'string', 'description' => 'With "part": a part id of the screen, like "p2".'),
						'field' => array('type' => 'string', 'description' => 'With "field": a field name of the screen.'),
					),
					'required' => array('to'),
				),
			),
			array(
				'name' => 'refresh_screen',
				'description' => 'Draw what the administrator is looking at again, so that it shows what is stored now: the screen in the back office with the product tree beside it, or the shop page in the builder. Use it after changing a record they have open, or a list they are looking at. A form with unsaved changes is left alone, and the answer says so.',
				'input_schema' => array('type' => 'object', 'properties' => new stdClass()),
			),
		);
	}

	/**
	 * @param bool $evenInBuilder A connected app gets one list for both places (ConfigboxAssistantAppTools)
	 * @return array[] Messages API tool definitions
	 */
	public static function getToolDefinitions($evenInBuilder = false) {

		if (!self::isOn() && !$evenInBuilder) {
			return self::getMovingToolDefinitions();
		}

		$texts = array_keys(ConfigboxLegalTextVersions::TEXTS);

		$tools = array(
			array(
				'name' => 'point_at',
				'description' => 'Outline one part of the screen in front of the admin, labelled "Shown by the assistant", and scroll it into view. Use the part ids of the screen description. It changes nothing.',
				'input_schema' => array(
					'type' => 'object',
					'properties' => array(
						'part' => array('type' => 'string', 'description' => 'A part id of the screen, like "p2".'),
						'why' => array('type' => 'string', 'description' => 'One short sentence for the activity line.'),
					),
					'required' => array('part'),
				),
			),
			array(
				'name' => 'propose_values',
				'description' => 'Put values into fields of the screen in front of the admin, as proposals: each shows on the form with the old value and its source, and the admin accepts or undoes it. Nothing is saved - the admin saves the form. Only for fields of the screen description.',
				'input_schema' => array(
					'type' => 'object',
					'properties' => array(
						'values' => array(
							'type' => 'array',
							'items' => array(
								'type' => 'object',
								'properties' => array(
									'field' => array('type' => 'string', 'description' => 'The field name, from the screen description.'),
									'value' => array('type' => 'string', 'description' => 'The new value; for a field with choices, a choice value.'),
									'source' => array('type' => 'string', 'description' => 'Where it comes from, short: "fjordholm.example/impressum", "your order of 12 May".'),
								),
								'required' => array('field', 'value'),
							),
						),
					),
					'required' => array('values'),
				),
			),
			array(
				'name' => 'read_store_website',
				'description' => 'Read one page of the store\'s own website as text (the website of Store information, else this site). Only that site.',
				'input_schema' => array(
					'type' => 'object',
					'properties' => array(
						'path' => array('type' => 'string', 'description' => 'A path on the site ("/impressum", "/contact") or a full address on it. Empty for the home page.'),
					),
				),
			),
			array(
				'name' => 'read_legal_basis',
				'description' => 'Everything the store has entered that a legal text is built from: its legal name, address, contact, website, VAT ID and tax number, managing director, company register, country, where it delivers, the languages, the payment and shipping methods its checkout offers, its AI chat and the consent settings, plus the template of the text with its usual sections. Call it before draft_text.',
				'input_schema' => array(
					'type' => 'object',
					'properties' => array(
						'text' => array('type' => 'string', 'enum' => $texts, 'description' => 'Which text.'),
					),
					'required' => array('text'),
				),
			),
			array(
				'name' => 'draft_text',
				'description' => 'Hand the admin a draft of a legal text: they see it as a card with its sources and gaps, can preview it, and insert it into the legal text editor, where they read it and save it. Nothing is saved by this.',
				'input_schema' => array(
					'type' => 'object',
					'properties' => array(
						'text' => array('type' => 'string', 'enum' => $texts),
						'language' => array('type' => 'string', 'description' => 'The language tag of the draft, like "en-GB" - one of the store\'s languages.'),
						'sections' => array(
							'type' => 'array',
							'items' => array(
								'type' => 'object',
								'properties' => array(
									'heading' => array('type' => 'string'),
									'body' => array('type' => 'string', 'description' => 'Markdown. A gap is written [[what is missing - please add]].'),
									'sources' => array('type' => 'array', 'items' => array('type' => 'string'), 'description' => 'The store data the section is built from, in the admin\'s words.'),
								),
								'required' => array('heading', 'body'),
							),
						),
						'gaps' => array(
							'type' => 'array',
							'items' => array(
								'type' => 'object',
								'properties' => array(
									'label' => array('type' => 'string', 'description' => 'What is missing: "Data protection contact".'),
									'why' => array('type' => 'string', 'description' => 'Short: "not entered", "not known to CBX".'),
								),
								'required' => array('label'),
							),
						),
					),
					'required' => array('text', 'language', 'sections'),
				),
			),
		);

		$tools = array_merge(self::getMovingToolDefinitions(), $tools);

		KenedoObserver::triggerEvent('onConfigboxAssistantScreenTools', array(&$tools));

		return $tools;
	}

	/**
	 * @param string $name
	 * @return bool Whether the tool is one of this class's (or a store's, through the event)
	 */
	public static function isOwnTool($name) {

		foreach (self::getToolDefinitions() as $tool) {
			if ($tool['name'] === $name) {
				return true;
			}
		}

		return false;
	}

	/**
	 * What the live line says while a tool of this class runs.
	 *
	 * @param string $name
	 * @param array  $input
	 * @return string
	 */
	public static function describeNow($name, array $input) {
		switch ($name) {
			case 'point_at':
				return 'Pointing at a part of your screen';
			case 'propose_values':
				return 'Proposing values on the form';
			case 'read_store_website':
				return 'Reading your website';
			case 'read_legal_basis':
				return 'Reading what your store has entered';
			case 'draft_text':
				return 'Writing the draft';
			case 'scroll_screen':
				return 'Scrolling your page';
			case 'refresh_screen':
				return 'Drawing your screen again';
		}
		return '';
	}

	/**
	 * Runs a tool of this class.
	 *
	 * @param string $name
	 * @param array  $input
	 * @return array{text: string, isError: bool, event: array|null} `event`: the journal row's event_type, detail and
	 *               payload (the panel acts on point, propose and draft)
	 */
	public static function runTool($name, array $input) {

		try {
			switch ($name) {
				case 'point_at':
					return self::pointAt($input);
				case 'propose_values':
					return self::proposeValues($input);
				case 'read_store_website':
					return self::readStoreWebsite($input);
				case 'read_legal_basis':
					return self::readLegalBasis($input);
				case 'draft_text':
					return self::draftText($input);
				case 'scroll_screen':
					return self::scrollScreen($input);
				case 'refresh_screen':
					return array('text' => 'Their screen shows what is stored now.', 'isError' => false, 'event' => array(
						'event_type' => 'refresh',
						'detail' => 'Screen drawn again',
						'payload' => array('label' => 'Screen drawn again'),
					));
			}

			$outcome = null;
			KenedoObserver::triggerEvent('onConfigboxAssistantScreenTool', array($name, $input, &$outcome));

			if (is_array($outcome) && isset($outcome['text'])) {
				return array('text' => (string) $outcome['text'], 'isError' => !empty($outcome['isError']), 'event' => isset($outcome['event']) ? $outcome['event'] : null);
			}

			return self::refuse('There is no tool "'.$name.'".');
		}
		catch (Exception $e) {
			return self::refuse($e->getMessage());
		}
	}

	/**
	 * @param string $text
	 * @return array
	 */
	protected static function refuse($text) {
		return array('text' => $text, 'isError' => true, 'event' => null);
	}

	/**
	 * @param array $input
	 * @return array
	 */
	protected static function pointAt(array $input) {

		$part = isset($input['part']) ? (string) $input['part'] : '';
		$parts = self::$context ? self::$context['parts'] : array();

		if (!isset($parts[$part])) {
			return self::refuse('There is no part "'.$part.'" on this screen. The parts are: '.implode(', ', array_keys($parts)).'.');
		}

		$why = isset($input['why']) ? substr((string) $input['why'], 0, 200) : '';

		return array(
			'text' => 'The part "'.$parts[$part].'" is outlined on the admin\'s screen.',
			'isError' => false,
			'event' => array(
				'event_type' => 'point',
				'tool_name' => 'point_at',
				'detail' => $parts[$part],
				'payload' => array('label' => $parts[$part], 'part' => $part, 'why' => $why),
			),
		);
	}

	/**
	 * @param array $input
	 * @return array
	 */
	protected static function scrollScreen(array $input) {

		$to = isset($input['to']) ? (string) $input['to'] : '';
		$target = '';

		if (!in_array($to, array('top', 'bottom', 'up', 'down', 'part', 'field'), true)) {
			return self::refuse('"to" is one of top, bottom, up, down, part, field.');
		}

		if ($to === 'part' || $to === 'field') {

			$target = isset($input[$to]) ? (string) $input[$to] : '';
			$known = (self::isOn() && self::$context) ? self::$context[$to.'s'] : array();

			if (!isset($known[$target])) {
				return self::refuse('There is no '.$to.' "'.$target.'" on this screen.'.($known ? ' There are: '.implode(', ', array_keys($known)).'.' : ''));
			}
		}

		return array(
			'text' => 'Their page is scrolled.',
			'isError' => false,
			'event' => array(
				'event_type' => 'scroll',
				'detail' => 'Scrolled the page',
				'payload' => array('label' => 'Scrolled the page', 'to' => $to, 'target' => $target),
			),
		);
	}

	/**
	 * @param array $input
	 * @return array
	 */
	protected static function proposeValues(array $input) {

		$fields = self::$context ? self::$context['fields'] : array();
		$values = (isset($input['values']) && is_array($input['values'])) ? $input['values'] : array();
		$proposals = array();
		$refused = array();

		foreach ($values as $value) {

			$name = (is_array($value) && isset($value['field'])) ? (string) $value['field'] : '';

			if (!isset($fields[$name])) {
				$refused[] = '"'.$name.'" is not a field of this screen';
				continue;
			}

			$field = $fields[$name];
			$new = isset($value['value']) && is_scalar($value['value']) ? (string) $value['value'] : '';

			if ($field['options'] && !array_key_exists($new, $field['options'])) {
				$refused[] = '"'.$new.'" is not a choice of '.$name.' (choices: '.implode(', ', array_keys($field['options'])).')';
				continue;
			}

			$proposals[] = array(
				'field' => $name,
				'label' => $field['label'],
				'value' => substr($new, 0, 2000),
				'valueLabel' => $field['options'] ? (string) $field['options'][$new] : '',
				'was' => $field['value'],
				'source' => isset($value['source']) ? substr((string) $value['source'], 0, 200) : '',
			);
		}

		if (!$proposals) {
			return self::refuse('Nothing was proposed: '.implode('; ', $refused).'.');
		}

		$text = count($proposals).' values are on the form as proposals. The admin accepts or undoes each one and saves the form.';

		if ($refused) {
			$text .= ' Not proposed: '.implode('; ', $refused).'.';
		}

		return array(
			'text' => $text,
			'isError' => false,
			'event' => array(
				'event_type' => 'propose',
				'tool_name' => 'propose_values',
				'detail' => sprintf('Proposed %d values on the form', count($proposals)),
				'payload' => array('label' => sprintf('Proposed %d values on the form', count($proposals)), 'proposals' => $proposals),
			),
		);
	}

	/**
	 * The store's website: Store information's, else this site's own address.
	 *
	 * @return string e.g. "https://www.example.com"
	 */
	public static function getWebsiteBase() {

		$store = ConfigboxStoreHelper::getStoreRecord();
		$website = $store ? trim((string) $store->shopwebsite) : '';

		if ($website !== '' && !preg_match('#^https?://#i', $website)) {
			$website = 'https://'.$website;
		}

		if ($website === '' || !parse_url($website, PHP_URL_HOST)) {
			$website = rtrim(KenedoPlatform::p()->getUrlBase(), '/');
		}

		$parts = parse_url($website);

		return (isset($parts['scheme']) ? strtolower($parts['scheme']) : 'https').'://'.strtolower((string) $parts['host']).(isset($parts['port']) ? ':'.(int) $parts['port'] : '');
	}

	/**
	 * @param array $input
	 * @return array
	 */
	protected static function readStoreWebsite(array $input) {

		$base = self::getWebsiteBase();
		$path = isset($input['path']) ? trim((string) $input['path']) : '';
		$host = parse_url($base, PHP_URL_HOST);

		if (preg_match('#^https?://#i', $path)) {
			$asked = parse_url($path, PHP_URL_HOST);
			// The site itself and its www twin, nothing else: this fetches from the store's server
			if (!$asked || ltrim(preg_replace('/^www\./', '', strtolower($asked)), '.') !== preg_replace('/^www\./', '', $host)) {
				return self::refuse('Only pages of the store\'s own website ('.$host.') can be read.');
			}
			$url = $path;
		}
		else {
			$url = $base.'/'.ltrim($path, '/');
		}

		if (!preg_match('#^https?://[^\s]+$#i', $url)) {
			return self::refuse('That is not an address.');
		}

		$curl = curl_init($url);
		curl_setopt_array($curl, array(
			CURLOPT_RETURNTRANSFER => true,
			CURLOPT_FOLLOWLOCATION => true,
			CURLOPT_MAXREDIRS => 3,
			CURLOPT_PROTOCOLS => CURLPROTO_HTTP | CURLPROTO_HTTPS,
			CURLOPT_REDIR_PROTOCOLS => CURLPROTO_HTTP | CURLPROTO_HTTPS,
			CURLOPT_TIMEOUT => 10,
			CURLOPT_USERAGENT => 'CBX back-office assistant',
			CURLOPT_HTTPHEADER => array('Accept: text/html'),
		));
		$body = curl_exec($curl);
		$status = (int) curl_getinfo($curl, CURLINFO_RESPONSE_CODE);
		$finalHost = parse_url((string) curl_getinfo($curl, CURLINFO_EFFECTIVE_URL), PHP_URL_HOST);

		if ($body === false || $status >= 400) {
			return self::refuse('The page '.$url.' could not be read'.($status ? ' (HTTP '.$status.')' : '').'.');
		}

		// A redirect away from the site is not followed into the answer
		if ($finalHost && preg_replace('/^www\./', '', strtolower($finalHost)) !== preg_replace('/^www\./', '', $host)) {
			return self::refuse('The page '.$url.' leads to another site ('.$finalHost.').');
		}

		$body = substr((string) $body, 0, 600000);
		$body = preg_replace('#<(script|style|noscript|svg)\b[^>]*>.*?</\1>#is', ' ', $body);
		$body = preg_replace('#<(br|/p|/div|/li|/h[1-6]|/tr)\b[^>]*>#i', "\n", $body);
		$text = html_entity_decode(strip_tags($body), ENT_QUOTES | ENT_HTML5, 'UTF-8');
		$text = trim(preg_replace("/[ \t]+/", ' ', preg_replace("/\n\s*\n+/", "\n", $text)));
		$text = function_exists('mb_substr') ? mb_substr($text, 0, self::MAX_WEBSITE_TEXT) : substr($text, 0, self::MAX_WEBSITE_TEXT);

		$shown = preg_replace('#^https?://#i', '', $url);

		return array(
			'text' => 'The page '.$url.' says:'."\n\n".$text,
			'isError' => false,
			'event' => array(
				'event_type' => 'tool_call',
				'tool_name' => 'read_store_website',
				'outcome' => 'ok',
				'detail' => 'Opened '.$shown,
				'payload' => array('label' => 'Opened '.$shown, 'url' => $url, 'external' => true),
			),
		);
	}

	/**
	 * @param array $input
	 * @return array
	 */
	protected static function readLegalBasis(array $input) {

		$key = isset($input['text']) ? (string) $input['text'] : '';
		$labels = ConfigboxLegalTextVersions::getTextLabels();

		if (!isset($labels[$key])) {
			return self::refuse('There is no legal text "'.$key.'". Texts: '.implode(', ', array_keys($labels)).'.');
		}

		$store = ConfigboxStoreHelper::getStoreRecord();
		$country = ConfigboxComplianceRules::getStoreCountryIso();
		$view = KenedoView::getView('ConfigboxViewAdminsetupassistant');
		$template = ConfigboxSetupLegalTexts::getTemplateHtml($key, $view);

		$languages = array();
		foreach (KenedoLanguageHelper::getActiveLanguages() as $tag => $language) {
			$languages[] = $tag;
		}

		// What the checkout customers use offers (Commerce's payment providers while Commerce is on) - the classic payment
		// methods alone left a Commerce store's terms saying it took no payment at all
		$methods = ConfigboxSetupAssistant::getCheckoutMethodNames();

		$ai = ConfigboxChatAdvisorHelper::getSettings();
		$config = ConfigboxChatAdvisorHelper::getConfigRow();

		$basis = array(
			'text' => $key,
			'title' => $labels[$key],
			'legalName' => ConfigboxStoreHelper::getLegalName($store),
			'storeName' => $store ? (string) $store->shopname : '',
			'address' => ConfigboxSetupLegalTexts::getAddressLine($store),
			'email' => $store ? trim((string) $store->shopemailsales) : '',
			'phone' => $store ? trim((string) ($store->shopphonesales ?? '')) : '',
			'website' => $store ? trim((string) $store->shopwebsite) : '',
			'vatId' => $store ? trim((string) ($store->shopuid ?? '')) : '',
			'taxNumber' => $store ? trim((string) ($store->shoptaxregno ?? '')) : '',
			'managingDirector' => $store ? trim((string) ($store->shopowner ?? '')) : '',
			'companyRegister' => $store ? trim((string) ($store->shopcomreg ?? '')) : '',
			'country' => $country !== '' ? ConfigboxComplianceRules::getCountryName($country) : '',
			'deliversTo' => ConfigboxSetupLegalTexts::getDeliveryCountriesText(),
			// The figures a withdrawal policy states: the store's own period, and what the law of its country sets (null: no
			// figure on file - the text then names none)
			'withdrawalPeriodDays' => ConfigboxWithdrawal::getPeriodDays(),
			'withdrawalPeriodStarts' => ConfigboxWithdrawal::getPeriodStart(),
			// Not a figure of the policy: the days CBX adds to the dispatch for the way to the customer (no law sets them)
			'withdrawalDeliveryDays' => ConfigboxWithdrawal::getDeliveryDays(),
			'withdrawalByLaw' => ConfigboxComplianceRules::getWithdrawalTerms(),
			'languages' => $languages,
			'writtenIn' => ConfigboxSetupLegalTexts::getWrittenLanguages($key),
			'paymentMethods' => $methods['payment'],
			'shippingMethods' => $methods['shipping'],
			'checkoutMethodsNote' => ($methods['checkout'] === 'platform')
				? 'The platform\'s own checkout takes the payments and the shipping: CBX does not know its payment and shipping methods - ask the admin, never write that there are none.'
				: '',
			'aiChatOnWebsite' => !empty($ai['enabled']) || !empty($ai['catalogEnabled']),
			'aiProvider' => !empty($ai['model']) ? ConfigboxAiModels::getProviderName($ai['model']) : '',
			'aiOutsideEea' => (!empty($ai['model']) && ($route = ConfigboxAiModels::resolve($ai['model']))) ? ConfigboxAiModels::processesOutsideEea($route['provider']['id']) : null,
			'aiAsksConsent' => isset($config->ai_ask_consent) ? ((string) $config->ai_ask_consent === '1') : null,
			'template' => trim(preg_replace('/\s+/u', ' ', strip_tags(str_replace(array('</h3>', '</p>', '</li>'), array("</h3>\n", "</p>\n", "</li>\n"), $template)))),
		);

		return array(
			'text' => json_encode($basis, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
			'isError' => false,
			'event' => array(
				'event_type' => 'tool_call',
				'tool_name' => 'read_legal_basis',
				'outcome' => 'ok',
				'detail' => 'Read what the store has entered for the '.$labels[$key],
				'payload' => array('label' => 'Read your store: '.$labels[$key]),
			),
		);
	}

	/**
	 * Markdown of the model with its gaps marked: [[…]] becomes <mark class="cb-legal-gap">.
	 *
	 * @param string $markdown
	 * @return string Safe HTML
	 */
	public static function renderDraftText($markdown) {
		$html = ConfigboxChatAdvisorHelper::renderModelText((string) $markdown);
		return preg_replace('/\[\[([^\[\]]{1,200})\]\]/u', '<mark class="cb-legal-gap">[$1]</mark>', $html);
	}

	/**
	 * @param array $input
	 * @return array
	 */
	protected static function draftText(array $input) {

		$key = isset($input['text']) ? (string) $input['text'] : '';
		$labels = ConfigboxLegalTextVersions::getTextLabels();

		if (!isset($labels[$key])) {
			return self::refuse('There is no legal text "'.$key.'".');
		}

		$language = isset($input['language']) ? (string) $input['language'] : '';
		$active = KenedoLanguageHelper::getActiveLanguages();

		if (!isset($active[$language])) {
			return self::refuse('"'.$language.'" is not a language of this store. Its languages: '.implode(', ', array_keys($active)).'.');
		}

		$sections = array();
		$sources = array();

		foreach ((array) (isset($input['sections']) ? $input['sections'] : array()) as $section) {

			if (!is_array($section) || !isset($section['body'])) {
				continue;
			}

			$sectionSources = array();
			foreach ((array) (isset($section['sources']) ? $section['sources'] : array()) as $source) {
				$source = trim(substr((string) $source, 0, 40));
				if ($source !== '') {
					$sectionSources[] = $source;
					$sources[$source] = true;
				}
			}

			$sections[] = array(
				'heading' => trim(substr(isset($section['heading']) ? (string) $section['heading'] : '', 0, 200)),
				'html' => self::renderDraftText(substr((string) $section['body'], 0, 20000)),
				'sources' => $sectionSources,
			);
		}

		if (!$sections) {
			return self::refuse('A draft needs at least one section.');
		}

		$gaps = array();
		foreach ((array) (isset($input['gaps']) ? $input['gaps'] : array()) as $gap) {
			if (is_array($gap) && !empty($gap['label'])) {
				$gaps[] = array('label' => substr((string) $gap['label'], 0, 120), 'why' => substr(isset($gap['why']) ? (string) $gap['why'] : '', 0, 120));
			}
		}

		$html = '';
		foreach ($sections as $section) {
			$html .= ($section['heading'] !== '' ? '<h3>'.hsc($section['heading']).'</h3>' : '').$section['html'];
		}

		$store = ConfigboxStoreHelper::getStoreRecord();

		$draft = array(
			'label' => 'Wrote a draft: '.$labels[$key],
			'text' => $key,
			'title' => $labels[$key],
			'language' => $language,
			'languageLabel' => isset($active[$language]) ? KenedoLanguageHelper::getLabel($active[$language]) : $language,
			'storeName' => ConfigboxStoreHelper::getLegalName($store),
			'date' => KenedoTimeHelper::getFormattedOnly('now', 'date'),
			'sections' => $sections,
			'sources' => array_keys($sources),
			'gaps' => $gaps,
			'html' => $html,
		);

		return array(
			'text' => 'The draft is shown to the admin as a card: what it is built from, the '.count($gaps).' gaps, a preview, and "Insert into the editor". It is not saved.',
			'isError' => false,
			'event' => array(
				'event_type' => 'draft',
				'tool_name' => 'draft_text',
				'detail' => $draft['label'],
				'payload' => $draft,
			),
		);
	}

}
