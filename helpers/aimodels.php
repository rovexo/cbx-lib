<?php
defined('CB_VALID_ENTRY') or die();

/**
 * THE AI PROVIDERS AND MODELS this version of ConfigBox can talk to - in code, on purpose. An admin
 * picks a model and enters the provider's key; endpoints, auth and capabilities are ours to know and to
 * keep current, never a field someone can mistype.
 *
 * A MODEL CHOICE is the value a model setting stores (ai_model, ai_analysis_model, ai_admin_model, ai_translation_model):
 *
 *  - an Anthropic model is its bare id, "claude-sonnet-5" - exactly what these settings held before
 *    other providers existed, so stored values, the chatadvisor.json override and entity-API clients
 *    keep working unchanged;
 *  - any other provider's is "<provider>:<model id>", "openai:gpt-5.5".
 *
 * WHAT A MODEL IS OFFERED FOR (`uses`) is decided by what the feature needs, and a model is listed only
 * for the features it does completely - no feature has a degraded mode:
 *
 *  - USE_CHAT      the storefront advisor and product finder: many tools, several calls per round, a
 *                  long system prompt (the catalog), quick answers.
 *  - USE_ANALYSIS  the journal analyses, the reconciler, the outreach drafts: long input, one tool or
 *                  long structured text out.
 *  - USE_ADMIN     the back-office authoring assistant: everything USE_CHAT needs over twenty-step
 *                  builds, AND IMAGES - the admin attaches screenshots and drawings to a message.
 *
 * A model joins this list only after it passed the acceptance run with ConfigBox's real requests
 * (docs/technical/com_configbox_ai_providers.md). Where a provider declares no Anthropic-compatible
 * endpoint, or its endpoint leaves out something we send, it is reached over the OpenAI wire instead.
 *
 * @see ConfigboxAiGateway the one place requests go out
 */
class ConfigboxAiModels {

	/** The model a setting without a stored choice stands for. */
	const DEFAULT_CHOICE = 'claude-sonnet-5';

	const USE_CHAT = 'chat';
	const USE_ANALYSIS = 'analysis';
	const USE_ADMIN = 'admin';
	/** Translating the catalogue: text in, text out. Every model that passed the analysis run is offered */
	const USE_TRANSLATION = 'translation';

	/** Anthropic Messages API (the provider's own or its Anthropic-compatible endpoint). */
	const WIRE_ANTHROPIC = 'anthropic';
	/** OpenAI Chat Completions (translated by ConfigboxAiGateway) - Mistral's own variant of it. */
	const WIRE_OPENAI = 'openai';
	/** OpenAI Responses API (translated by ConfigboxAiGateway): OpenAI and xAI. */
	const WIRE_RESPONSES = 'responses';
	/** Google's Gemini API, generateContent (translated by ConfigboxAiGateway). */
	const WIRE_GEMINI = 'gemini';

	const AUTH_X_API_KEY = 'x-api-key';
	const AUTH_BEARER = 'bearer';
	const AUTH_GOOGLE = 'x-goog-api-key';

	/** The provider processes the data in the EU/EEA. */
	const REGION_EU = 'eu';

	/** The provider processes the data outside the EU/EEA (or does not commit to a region). */
	const REGION_OUTSIDE_EEA = 'outside_eea';

	/**
	 * The providers, in the order the settings list them.
	 *
	 * id           the prefix of the model choices, and the mock's path segment
	 * name         shown in the settings and in messages
	 * wire         WIRE_*
	 * messagesUrl  the Messages endpoint (WIRE_ANTHROPIC)
	 * chatUrl      the Chat Completions endpoint (WIRE_OPENAI)
	 * checkUrl     a GET that needs a valid key and costs nothing (the model list)
	 * auth         AUTH_*
	 * keySetting   the settings field holding the key (all in #__cbx_config_ai)
	 * cacheControl whether the endpoint takes Anthropic's cache_control markers (removed otherwise)
	 * consoleUrl   where an admin gets an account and a key
	 * dataRegion   REGION_EU when the provider processes the data in the EU/EEA, REGION_OUTSIDE_EEA otherwise
	 *              (the settings warn about the latter; see getDataNote() and the provider guide's table)
	 *
	 * @return array[]
	 */
	public static function getProviders() {
		return array(
			'anthropic' => array(
				'id' => 'anthropic',
				'name' => 'Anthropic',
				'wire' => self::WIRE_ANTHROPIC,
				'messagesUrl' => 'https://api.anthropic.com/v1/messages',
				'checkUrl' => 'https://api.anthropic.com/v1/models',
				'auth' => self::AUTH_X_API_KEY,
				'keySetting' => 'ai_api_key',
				'cacheControl' => true,
				'consoleUrl' => 'https://platform.claude.com/settings/keys',
				'dataRegion' => self::REGION_OUTSIDE_EEA,
			),
			'openai' => array(
				'id' => 'openai',
				'name' => 'OpenAI',
				'wire' => self::WIRE_RESPONSES,
				'responsesUrl' => 'https://api.openai.com/v1/responses',
				'checkUrl' => 'https://api.openai.com/v1/models',
				'auth' => self::AUTH_BEARER,
				'keySetting' => 'ai_key_openai',
				'cacheControl' => false,
				'consoleUrl' => 'https://platform.openai.com/api-keys',
				'dataRegion' => self::REGION_OUTSIDE_EEA,
			),
			'google' => array(
				'id' => 'google',
				'name' => 'Google Gemini',
				'wire' => self::WIRE_GEMINI,
				'geminiUrl' => 'https://generativelanguage.googleapis.com/v1beta/models/',
				'checkUrl' => 'https://generativelanguage.googleapis.com/v1beta/models',
				'auth' => self::AUTH_GOOGLE,
				'keySetting' => 'ai_key_google',
				'cacheControl' => false,
				// Google answers an unknown key with 400 INVALID_ARGUMENT, not 401.
				'refusedKey' => array('status' => 400, 'marker' => 'API key not valid'),
				'consoleUrl' => 'https://aistudio.google.com/apikey',
				'dataRegion' => self::REGION_OUTSIDE_EEA,
			),
			'xai' => array(
				'id' => 'xai',
				'name' => 'xAI',
				'wire' => self::WIRE_RESPONSES,
				'responsesUrl' => 'https://api.x.ai/v1/responses',
				'checkUrl' => 'https://api.x.ai/v1/models',
				'auth' => self::AUTH_BEARER,
				'keySetting' => 'ai_key_xai',
				'cacheControl' => false,
				// xAI answers an unknown key with 400 "Incorrect API key provided".
				'refusedKey' => array('status' => 400, 'marker' => 'Incorrect API key'),
				'consoleUrl' => 'https://console.x.ai',
				'dataRegion' => self::REGION_OUTSIDE_EEA,
			),
			'mistral' => array(
				'id' => 'mistral',
				'name' => 'Mistral AI',
				'wire' => self::WIRE_OPENAI,
				// The EU host: requests are processed in the EU (the global host commits to no location).
				'chatUrl' => 'https://api.eu.mistral.ai/v1/chat/completions',
				'checkUrl' => 'https://api.eu.mistral.ai/v1/models',
				'auth' => self::AUTH_BEARER,
				'keySetting' => 'ai_key_mistral',
				'cacheControl' => false,
				'consoleUrl' => 'https://console.mistral.ai/api-keys',
				'dataRegion' => self::REGION_EU,
			),
			'deepseek' => array(
				'id' => 'deepseek',
				'name' => 'DeepSeek',
				'wire' => self::WIRE_ANTHROPIC,
				'messagesUrl' => 'https://api.deepseek.com/anthropic/v1/messages',
				'checkUrl' => 'https://api.deepseek.com/models',
				'auth' => self::AUTH_BEARER,
				'keySetting' => 'ai_key_deepseek',
				// Ignored there (caching is automatic) - removed rather than sent for nothing.
				'cacheControl' => false,
				'consoleUrl' => 'https://platform.deepseek.com/api_keys',
				'dataRegion' => self::REGION_OUTSIDE_EEA,
			),
			'moonshot' => array(
				'id' => 'moonshot',
				'name' => 'Moonshot AI (Kimi)',
				'wire' => self::WIRE_ANTHROPIC,
				'messagesUrl' => 'https://api.moonshot.ai/anthropic/v1/messages',
				'checkUrl' => 'https://api.moonshot.ai/v1/models',
				'auth' => self::AUTH_BEARER,
				'keySetting' => 'ai_key_moonshot',
				// Only a top-level marker is documented; block markers are ignored.
				'cacheControl' => false,
				'consoleUrl' => 'https://platform.kimi.ai',
				'dataRegion' => self::REGION_OUTSIDE_EEA,
			),
			'minimax' => array(
				'id' => 'minimax',
				'name' => 'MiniMax',
				'wire' => self::WIRE_ANTHROPIC,
				'messagesUrl' => 'https://api.minimax.io/anthropic/v1/messages',
				'checkUrl' => 'https://api.minimax.io/anthropic/v1/models',
				'auth' => self::AUTH_BEARER,
				'keySetting' => 'ai_key_minimax',
				'cacheControl' => false,
				'consoleUrl' => 'https://platform.minimax.io',
				'dataRegion' => self::REGION_OUTSIDE_EEA,
			),
			'qwen' => array(
				'id' => 'qwen',
				'name' => 'Alibaba Cloud (Qwen)',
				'wire' => self::WIRE_ANTHROPIC,
				// The international (Singapore) host: processed outside mainland China.
				'messagesUrl' => 'https://dashscope-intl.aliyuncs.com/apps/anthropic/v1/messages',
				'checkUrl' => 'https://dashscope-intl.aliyuncs.com/compatible-mode/v1/models',
				'auth' => self::AUTH_BEARER,
				'keySetting' => 'ai_key_qwen',
				'cacheControl' => true,
				'consoleUrl' => 'https://modelstudio.console.alibabacloud.com',
				'dataRegion' => self::REGION_OUTSIDE_EEA,
			),
		);
	}

	/**
	 * Where a provider processes what it is sent, and what to check before choosing it - shown with
	 * its key in the settings. Statements from the provider's own documentation (December 2026); the
	 * decision is the store's.
	 *
	 * @param string $providerId
	 * @return string
	 */
	public static function getDataNote($providerId) {

		switch ($providerId) {

			case 'anthropic':
				return KText::_('AI_DATA_NOTE_ANTHROPIC', 'Processed by Anthropic in the USA. What your store sends is not used for training. Anthropic offers a data processing addendum with EU standard contractual clauses.');

			case 'openai':
				return KText::_('AI_DATA_NOTE_OPENAI', 'Processed by OpenAI, in the USA unless your OpenAI project is set to the EU region, which OpenAI grants on request. What your store sends is not used for training and is kept 30 days for abuse monitoring. OpenAI offers a data processing addendum.');

			case 'google':
				return KText::_('AI_DATA_NOTE_GOOGLE', 'Processed by Google; Google says data may be stored or cached in any country, and offers no EU-only option for this kind of key. Use a key of a project with billing: on the free tier Google uses what it is sent to improve its products and lets people read it, and Google allows only paid use for visitors in the EU, EEA, Switzerland and UK.');

			case 'xai':
				return KText::_('AI_DATA_NOTE_XAI', 'Processed by xAI, with no choice of region (the USA in practice). What your store sends is not used for training without permission and is kept 30 days.');

			case 'mistral':
				return KText::_('AI_DATA_NOTE_MISTRAL', 'Processed by Mistral AI in the EU (France): ConfigBox uses its EU endpoint. Switch off the use of your data for model improvement in your Mistral admin settings, under Privacy - on a free plan Mistral may train on it.');

			case 'deepseek':
				return KText::_('AI_DATA_NOTE_DEEPSEEK', 'Processed and stored in the People\'s Republic of China. There is no EU adequacy decision for China, and DeepSeek offers no data processing addendum. Sending your visitors\' messages there needs a legal basis you can document - check with your data protection officer before choosing it.');

			case 'moonshot':
				return KText::_('AI_DATA_NOTE_MOONSHOT', 'Processed by Moonshot AI (Kimi), a company with roots in China, through a Singapore entity; its terms do not say in which country data is stored. Transfers rely on standard contractual clauses. Check with your data protection officer before choosing it.');

			case 'minimax':
				return KText::_('AI_DATA_NOTE_MINIMAX', 'Processed by MiniMax, a company with roots in China, through a Singapore entity; data is stored in the USA under the EU-US Data Privacy Framework. Its terms do not say whether what your store sends is used for training. Check with your data protection officer before choosing it.');

			case 'qwen':
				return KText::_('AI_DATA_NOTE_QWEN', 'Processed by Alibaba Cloud on its international platform (Singapore), on servers outside mainland China. Data is kept at most 30 days and not used for training without your consent. Alibaba is a company based in China.');

		}

		return '';

	}

	/**
	 * The models, in the order the pickers list them. Keyed by model choice.
	 *
	 * provider        a provider id
	 * id              the provider's model id
	 * label           what the picker shows
	 * uses            USE_* it may be chosen for
	 * thinksByDefault it reasons before answering unless told otherwise, so max_tokens needs headroom
	 *                 (the chat advisor raises its floor for these)
	 * effort          WIRE_ANTHROPIC: takes output_config.effort (removed otherwise)
	 * reasoningEffort WIRE_OPENAI: takes reasoning_effort (output_config.effort is mapped onto it)
	 * maxTokensField  WIRE_OPENAI: max_tokens (default) or max_completion_tokens
	 * minMaxTokens    the least max_tokens a request gets - for models whose budget includes a reasoning
	 *                 pass that cannot be switched off (the gateway raises a smaller one)
	 * verified        passed the acceptance run with ConfigBox's real requests: true for every use it
	 *                 has, or the list of uses it passed (a model may pass the chat and the analysis
	 *                 before the back-office assistant has been run with it). A model that has not is
	 *                 neither offered nor routed to - an unverified provider is invisible.
	 *
	 * @return array[]
	 */
	public static function getModels() {

		$all = array(self::USE_CHAT, self::USE_ANALYSIS, self::USE_ADMIN);
		// Text only: everything but the back-office assistant, whose admin attaches images.
		$textOnly = array(self::USE_CHAT, self::USE_ANALYSIS);

		return array(
			'claude-sonnet-5' => array(
				'provider' => 'anthropic',
				'id' => 'claude-sonnet-5',
				'label' => 'Claude Sonnet 5',
				'uses' => $all,
				'thinksByDefault' => true,
				'effort' => true,
				'verified' => true,
			),
			'claude-haiku-4-5-20251001' => array(
				'provider' => 'anthropic',
				'id' => 'claude-haiku-4-5-20251001',
				'label' => 'Claude Haiku 4.5',
				'uses' => $all,
				// Does not think unasked and rejects the effort parameter.
				'thinksByDefault' => false,
				'effort' => false,
				'verified' => true,
			),
			'claude-opus-5' => array(
				'provider' => 'anthropic',
				'id' => 'claude-opus-5',
				'label' => 'Claude Opus 5',
				'uses' => $all,
				'thinksByDefault' => true,
				'effort' => true,
				'verified' => true,
			),

			// --- OpenAI (Responses API: tools on the GPT-6 models need it) ---
			'openai:gpt-6.2-sol' => array(
				'provider' => 'openai', 'id' => 'gpt-6.2-sol', 'label' => 'GPT-6.2 Sol',
				'uses' => $all, 'thinksByDefault' => true, 'reasoningEffort' => true, 'verified' => true,
			),
			'openai:gpt-6.3-astra' => array(
				'provider' => 'openai', 'id' => 'gpt-6.3-astra', 'label' => 'GPT-6.3 Astra',
				'uses' => $all, 'thinksByDefault' => true, 'reasoningEffort' => true, 'verified' => true,
			),
			'openai:gpt-6.1-terra' => array(
				'provider' => 'openai', 'id' => 'gpt-6.1-terra', 'label' => 'GPT-6.1 Terra',
				'uses' => $all, 'thinksByDefault' => true, 'reasoningEffort' => true, 'verified' => true,
			),

			// --- Google ---
			'google:gemini-4-neon' => array(
				'provider' => 'google', 'id' => 'gemini-4-neon', 'label' => 'Gemini 4 Neon',
				'uses' => $all, 'thinksByDefault' => true, 'reasoningEffort' => true, 'minMaxTokens' => 16000, 'verified' => true,
			),
			'google:gemini-4-carbon' => array(
				'provider' => 'google', 'id' => 'gemini-4-carbon', 'label' => 'Gemini 4 Carbon',
				'uses' => $all, 'thinksByDefault' => true, 'reasoningEffort' => true, 'minMaxTokens' => 16000, 'verified' => true,
			),
			'google:gemini-4-hydrogen' => array(
				'provider' => 'google', 'id' => 'gemini-4-hydrogen', 'label' => 'Gemini 4 Hydrogen',
				'uses' => $all, 'thinksByDefault' => true, 'reasoningEffort' => true, 'minMaxTokens' => 16000, 'verified' => true,
			),

			// --- xAI (Responses API: its Chat Completions and Messages endpoints are deprecated) ---
			'xai:grok-4.7' => array(
				'provider' => 'xai', 'id' => 'grok-4.7', 'label' => 'Grok 4.7',
				'uses' => $textOnly, 'thinksByDefault' => true, 'reasoningEffort' => true, 'verified' => $textOnly,
			),
			'xai:grok-4.3' => array(
				'provider' => 'xai', 'id' => 'grok-4.3', 'label' => 'Grok 4.3',
				'uses' => $textOnly, 'thinksByDefault' => true, 'reasoningEffort' => true, 'verified' => $textOnly,
			),

			// --- Mistral (EU endpoint) ---
			'mistral:mistral-large-4' => array(
				'provider' => 'mistral', 'id' => 'mistral-large-4', 'label' => 'Mistral Large 4',
				'uses' => $textOnly, 'thinksByDefault' => true, 'reasoningEffort' => true, 'minMaxTokens' => 16000, 'verified' => $textOnly,
			),
			'mistral:mistral-small-latest' => array(
				'provider' => 'mistral', 'id' => 'mistral-small-latest', 'label' => 'Mistral Small 4',
				// Live chat acceptance (2026-12-16): it does not reliably ask before removing a cart line.
				// It passed the analysis, but a model that does only part of the job is left out.
				'uses' => $textOnly, 'thinksByDefault' => false, 'verified' => false,
			),

			// --- DeepSeek (Anthropic-compatible) ---
			'deepseek:deepseek-v4-pro' => array(
				'provider' => 'deepseek', 'id' => 'deepseek-v4-pro', 'label' => 'DeepSeek V4 Pro',
				// Replaces images with a placeholder: not for the back-office assistant.
				'uses' => $textOnly, 'thinksByDefault' => true, 'effort' => true, 'minMaxTokens' => 16000, 'verified' => $textOnly,
			),
			'deepseek:deepseek-flash' => array(
				'provider' => 'deepseek', 'id' => 'deepseek-flash', 'label' => 'DeepSeek Flash',
				// Not for the back office: with the tool list it misread an attached image (1 of 3 runs).
				'uses' => $all, 'thinksByDefault' => true, 'effort' => true, 'minMaxTokens' => 16000, 'verified' => $textOnly,
			),

			// --- Moonshot AI (Anthropic-compatible; K3 always thinks, max_tokens includes it) ---
			'moonshot:kimi-k3.1-pro' => array(
				'provider' => 'moonshot', 'id' => 'kimi-k3.1-pro', 'label' => 'Kimi K3.1 Pro',
				'uses' => $all, 'thinksByDefault' => true, 'effort' => true, 'minMaxTokens' => 16000, 'verified' => true,
			),

			// --- MiniMax (Anthropic-compatible; thinking counts toward max_tokens) ---
			'minimax:MiniMax-M4' => array(
				'provider' => 'minimax', 'id' => 'MiniMax-M4', 'label' => 'MiniMax M4',
				// Not for the back office: with the tool list it named a red image blue.
				'uses' => $textOnly, 'thinksByDefault' => true, 'effort' => true, 'minMaxTokens' => 16000, 'verified' => $textOnly,
			),
			'minimax:MiniMax-M3.1-Flash' => array(
				'provider' => 'minimax', 'id' => 'MiniMax-M3.1-Flash', 'label' => 'MiniMax M3.1 Flash',
				'uses' => $textOnly, 'thinksByDefault' => true, 'effort' => true, 'minMaxTokens' => 16000, 'verified' => $textOnly,
			),

			// --- Alibaba Cloud (Anthropic-compatible, international host) ---
			'qwen:qwen4-max' => array(
				'provider' => 'qwen', 'id' => 'qwen4-max', 'label' => 'Qwen4 Max',
				'uses' => $textOnly, 'thinksByDefault' => true, 'effort' => true, 'minMaxTokens' => 16000, 'verified' => false,
			),
			'qwen:qwen3.8-flash' => array(
				'provider' => 'qwen', 'id' => 'qwen3.8-flash', 'label' => 'Qwen3.8 Flash',
				'uses' => $textOnly, 'thinksByDefault' => true, 'effort' => true, 'minMaxTokens' => 16000, 'verified' => false,
			),
		);

	}

	/**
	 * Whether a model is offered for a use: it has the use and passed the acceptance run for it.
	 *
	 * @param array $model one of getModels()
	 * @param string $use self::USE_*
	 * @return bool
	 */
	public static function isVerifiedFor(array $model, $use) {
		if ($use === self::USE_TRANSLATION) {
			$use = self::USE_ANALYSIS;
		}
		if (!in_array($use, $model['uses'], true) || empty($model['verified'])) {
			return false;
		}
		return ($model['verified'] === true) || (is_array($model['verified']) && in_array($use, $model['verified'], true));
	}

	/**
	 * The providers at least one verified model belongs to - the ones the settings ask a key for.
	 *
	 * @return array[]
	 */
	public static function getOfferedProviders() {

		$offered = array();

		foreach (self::getModels() as $model) {
			if (!empty($model['verified'])) {
				$offered[$model['provider']] = true;
			}
		}

		return array_intersect_key(self::getProviders(), $offered);

	}

	/**
	 * The providers with at least one model offered for a use, in the settings' order.
	 *
	 * @param string $use USE_*
	 * @return array[] provider id => provider
	 */
	public static function getProvidersFor($use) {

		$offered = array();

		foreach (self::getModels() as $model) {
			if (self::isVerifiedFor($model, $use)) {
				$offered[$model['provider']] = true;
			}
		}

		return array_intersect_key(self::getProviders(), $offered);

	}

	/**
	 * @param string $id
	 * @return array|null
	 */
	public static function getProvider($id) {
		$providers = self::getProviders();
		return isset($providers[$id]) ? $providers[$id] : null;
	}

	/**
	 * The provider and model a stored choice stands for.
	 *
	 * @param string $choice "claude-…" or "<provider>:<model id>"
	 * @param bool $includeUnverified also a model that has not passed acceptance (the test-automation
	 *                                probe and the acceptance run only - never a feature)
	 * @return array{provider: array, model: array}|null null for a choice this version does not offer
	 */
	public static function resolve($choice, $includeUnverified = false) {

		$choice = trim((string) $choice);
		$models = self::getModels();

		// A Claude model this list no longer names - stored by an older version, or set in a
		// chatadvisor.json - goes to Anthropic as it is, with the plain payload, exactly as before
		// there were other providers. Whether Anthropic still serves it is Anthropic's answer.
		if (!isset($models[$choice]) && preg_match('/^claude-[a-z0-9.-]+$/', $choice)) {
			return array(
				'provider' => self::getProvider('anthropic'),
				'model' => array('provider' => 'anthropic', 'id' => $choice, 'label' => $choice, 'uses' => array(), 'thinksByDefault' => false, 'effort' => false),
			);
		}

		if ($choice === '' || !isset($models[$choice]) || (empty($models[$choice]['verified']) && !$includeUnverified)) {
			return null;
		}

		$provider = self::getProvider($models[$choice]['provider']);

		return ($provider === null) ? null : array('provider' => $provider, 'model' => $models[$choice]);

	}

	/**
	 * @param string $choice
	 * @return bool
	 */
	public static function thinksByDefault($choice) {
		$route = self::resolve($choice);
		return ($route !== null && !empty($route['model']['thinksByDefault']));
	}

	/**
	 * Whether the provider processes what it is sent outside the EU/EEA (or names no region).
	 *
	 * @param string $providerId
	 * @return bool
	 */
	public static function processesOutsideEea($providerId) {
		$provider = self::getProvider($providerId);
		return ($provider !== null && (isset($provider['dataRegion']) ? $provider['dataRegion'] : self::REGION_OUTSIDE_EEA) !== self::REGION_EU);
	}

	/**
	 * Every model choice whose provider processes data outside the EU/EEA: choice => provider name. The settings
	 * screen warns under the model pickers when one of these is chosen (adminSettings.js, data-ai-outside-eea).
	 *
	 * @return string[]
	 */
	public static function getOutsideEeaChoices() {

		$choices = array();

		foreach (self::getModels() as $choice => $model) {
			if (self::processesOutsideEea($model['provider'])) {
				$provider = self::getProvider($model['provider']);
				$choices[$choice] = $provider['name'];
			}
		}

		return $choices;
	}

	/**
	 * The provider a model choice goes to, by name ('' for a choice this version does not offer).
	 *
	 * @param string $choice
	 * @return string
	 */
	public static function getProviderName($choice) {
		$route = self::resolve($choice);
		return ($route === null) ? '' : (string) $route['provider']['name'];
	}

	/**
	 * The models a feature may use: choice => "Provider · Model". The settings' dropdowns.
	 *
	 * @param string $use USE_*
	 * @param string[] $notes choice => text to put after the label (recommended, cheapest, …)
	 * @return string[]
	 */
	public static function getChoices($use, array $notes = array()) {

		$choices = array();

		foreach (self::getModels() as $choice => $model) {

			if (!self::isVerifiedFor($model, $use)) {
				continue;
			}

			$provider = self::getProvider($model['provider']);

			if ($provider === null) {
				continue;
			}

			$label = $provider['name'].' · '.$model['label'];

			if (isset($notes[$choice]) && $notes[$choice] !== '') {
				$label .= ' ('.$notes[$choice].')';
			}

			$choices[$choice] = $label;

		}

		return $choices;

	}

}
