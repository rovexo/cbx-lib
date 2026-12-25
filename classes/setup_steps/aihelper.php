<?php
defined('CB_VALID_ENTRY') or die();

/**
 * Your AI helper: the first step, optional. The owner picks an AI provider and enters a key; the key is checked with
 * the provider and stored where Settings › AI keeps it (the provider's key field of #__configbox_config_ai, the same
 * key the website's assistant uses). The back-office assistant is switched on with the provider's recommended model,
 * so the "Ask the assistant" buttons of the later steps work.
 *
 * Not asked here, on purpose: what the assistant may change (ai_admin_reach) keeps its default, and the model can be
 * changed in the Settings. "Skip – set up without AI" sets the step up later; nothing else needs it.
 */
class ConfigboxSetupStepAihelper extends ConfigboxSetupStep {

	/** How many providers show as cards before "more providers". */
	const PROMINENT = 3;

	public function getDefinition() {
		return array(
			'phase' => 'store',
			'position' => 10,
			'required' => false,
			'since' => '3.8.520',
			'features' => array(ConfigboxSetupAssistant::EVERY_STORE),
			'title' => KText::_('SETUP_STEP_AIHELPER', 'Your AI helper'),
			'intro' => KText::_('SETUP_STEP_AIHELPER_PURPOSE', 'Connect an AI provider and an assistant helps you through every step. Optional.'),
			'about' => KText::_('SETUP_STEP_AIHELPER_ABOUT', 'CBX works with the AI provider you choose, with a key of your own account there. The same key serves the assistant on your website later, if you want one.'),
			'skip' => KText::_('SETUP_STEP_AIHELPER_SKIP', 'Everything works without it; the buttons that ask the assistant stay away. You can add a key in Settings › AI any time.'),
			'skipLabel' => KText::_('SETUP_STEP_AIHELPER_SKIP_LABEL', 'Skip – set up without AI'),
			'nextLabel' => KText::_('SETUP_STEP_AIHELPER_CONNECT', 'Connect and continue'),
			'help' => 'your-ai-helper',
		);
	}

	public function isDoneFromData() {
		return ConfigboxAdminAssistantHelper::isConfigured() ? true : null;
	}

	public function getSummary() {
		if (!ConfigboxAdminAssistantHelper::isConfigured()) {
			return array();
		}
		$settings = ConfigboxAdminAssistantHelper::getSettings();
		return array(ConfigboxAiModels::getProviderName($settings['model']).' · '.self::getModelLabel($settings['model']));
	}

	public function prepare($view) {

		$settings = ConfigboxAdminAssistantHelper::getSettings();
		$route = ConfigboxAiModels::resolve($settings['model']);
		$current = $route ? (string) $route['provider']['id'] : 'anthropic';

		$providers = array();
		foreach (ConfigboxAiModels::getProvidersFor(ConfigboxAiModels::USE_ADMIN) as $id => $provider) {
			// One source for the model's name: the model this store has set for its provider, else the one recommended
			$model = ($route && $id === $current && (string) $settings['model'] !== '') ? (string) $settings['model'] : self::getRecommendedModel($id);
			$providers[$id] = array(
				'name' => $provider['name'],
				'model' => $model,
				'modelLabel' => self::getModelLabel($model),
				'modelRecommended' => ($model !== '' && $model === self::getRecommendedModel($id)),
				'hasKey' => (ConfigboxAiGateway::getKey($id) !== ''),
				'keyEnding' => self::getKeyEnding(ConfigboxAiGateway::getKey($id)),
				'dataNote' => ConfigboxAiModels::getDataNote($id),
				'outsideEea' => ConfigboxAiModels::processesOutsideEea($id),
				'consoleUrl' => isset($provider['consoleUrl']) ? (string) $provider['consoleUrl'] : '',
			);
		}

		if (!isset($providers[$current])) {
			$current = (string) key($providers);
		}

		$view->stepData = array(
			'licensed' => ConfigboxLicense::has(ConfigboxLicense::ADDON_AI),
			'tryUrl' => ConfigboxLicense::canPreview(ConfigboxLicense::ADDON_AI) ? ConfigboxLicense::getOrderUrl(ConfigboxLicense::ADDON_AI, 'preview') : '',
			'providers' => $providers,
			'prominent' => array_slice(array_keys($providers), 0, self::PROMINENT),
			'current' => $current,
			'connected' => ConfigboxAdminAssistantHelper::isConfigured(),
			'enabled' => $settings['enabled'],
			'restricted' => ConfigboxCommerce2ManagerScope::isRestricted(),
		);

		// Connected already: the button saves the switch, it connects nothing.
		if ($view->stepData['connected']) {
			$view->step['nextLabel'] = '';
		}

		// Without the AI add-on there is nothing to connect: the step explains that, and its one button goes on (the step
		// counts as set up later; the launcher stays away - ConfigboxAdminAssistantHelper::isOffered())
		if (!$view->stepData['licensed']) {
			$view->step['continueOnly'] = true;
			$view->step['skipLabel'] = KText::_('SETUP_ASSISTANT_CONTINUE', 'Continue');
		}
	}

	public function store() {

		$providers = ConfigboxAiModels::getProvidersFor(ConfigboxAiModels::USE_ADMIN);
		$providerId = KRequest::getKeyword('ai_provider', '');
		$typed = trim((string) KRequest::getVar('ai_key', '', 'METHOD', 'raw'));
		$label = KText::_('SETUP_STEP_AIHELPER_KEY', 'Your key');

		if (!isset($providers[$providerId])) {
			throw $this->fieldError('ai_provider', KText::_('SETUP_STEP_AIHELPER_PROVIDER', 'AI provider'), KText::_('SETUP_STEP_AIHELPER_CHOOSE_PROVIDER', 'Choose a provider.'));
		}

		$provider = $providers[$providerId];
		$key = ($typed !== '') ? $typed : ConfigboxAiGateway::getKey($providerId);

		if ($key === '') {
			throw $this->fieldError('ai_key', $label, KText::_('SETUP_STEP_AIHELPER_ENTER_KEY', 'Enter the key from your account with the provider – or skip this step.'));
		}

		$check = ConfigboxAiGateway::checkKey($providerId, $key);
		if (empty($check['ok'])) {
			throw $this->fieldError('ai_key', $label, (string) $check['message']);
		}

		$fields = array();

		if ($typed !== '') {
			KRequest::setVar($provider['keySetting'], $typed);
			$fields[] = $provider['keySetting'];
		}

		// The switch of a store that has a key already (it may switch the back-office assistant off here).
		$enabled = (KRequest::getVar('ai_admin_enabled', null) === null) ? '1' : ((KRequest::getInt('ai_admin_enabled', 0) === 1) ? '1' : '0');
		KRequest::setVar('ai_admin_enabled', $enabled);
		$fields[] = 'ai_admin_enabled';

		// The provider's recommended model - unless the stored one is of this provider already.
		$settings = ConfigboxAdminAssistantHelper::getSettings();
		$route = ConfigboxAiModels::resolve($settings['model']);
		if (!$route || (string) $route['provider']['id'] !== $providerId) {
			KRequest::setVar('ai_admin_model', self::getRecommendedModel($providerId));
			$fields[] = 'ai_admin_model';
		}

		ConfigboxSetupAssistant::storeFields('ConfigboxModelConfig', 1, $fields);
	}

	/**
	 * @param string $providerId
	 * @return string The provider's first model verified for the back-office assistant (the lists put the
	 *                recommended one first)
	 */
	public static function getRecommendedModel($providerId) {
		foreach (ConfigboxAiModels::getModels() as $choice => $model) {
			if ($model['provider'] === $providerId && ConfigboxAiModels::isVerifiedFor($model, ConfigboxAiModels::USE_ADMIN)) {
				return (string) $choice;
			}
		}
		return '';
	}

	/**
	 * @param string $choice
	 * @return string
	 */
	protected static function getModelLabel($choice) {
		$models = ConfigboxAiModels::getModels();
		return isset($models[$choice]['label']) ? (string) $models[$choice]['label'] : (string) $choice;
	}

	/**
	 * @param string $key
	 * @return string The key's last four characters
	 */
	protected static function getKeyEnding($key) {
		return (strlen((string) $key) > 8) ? substr((string) $key, -4) : '';
	}

}
