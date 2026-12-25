<?php
defined('CB_VALID_ENTRY') or die();

class ConfigboxViewAdminconfig extends KenedoView {

	public $component = 'com_configbox';
	public $controllerName = 'adminconfig';

	/**
	 * @return ConfigboxModelConfig
	 * @throws Exception
	 */
	function getDefaultModel() {
		return KenedoModel::getModel('ConfigboxModelConfig');
	}

	function getJsInitCallsEach() {
		$calls = parent::getJsInitCallsEach();
		$calls[] = 'configbox/adminSettings::initEach';
		$calls[] = 'configbox/adminComplianceSwitches::initEach';
		return $calls;
	}

	function getStyleSheetUrls() {
		$urls = parent::getStyleSheetUrls();
		$urls[] = KenedoPlatform::p()->getUrlAssets().'/css/compliance.css';
		return $urls;
	}

	/**
	 * The view's attributes, plus what the AI model pickers' data-location warning needs (configbox/adminSettings):
	 *
	 *   data-ai-outside-eea       JSON: model choice => provider name, for every model whose provider processes data
	 *                             outside the EU/EEA (ConfigboxAiModels::getOutsideEeaChoices())
	 *   data-ai-outside-eea-text  the warning, with %s for the provider (KText AI_PROVIDER_OUTSIDE_EEA_WARNING)
	 *   data-ai-model-fields      JSON: the settings whose value is a model choice
	 *
	 * @return string
	 */
	function getViewAttributes() {

		$attributes = parent::getViewAttributes();

		$extra = array(
			'data-ai-outside-eea' => json_encode((object) ConfigboxAiModels::getOutsideEeaChoices()),
			'data-ai-outside-eea-text' => KText::_('AI_PROVIDER_OUTSIDE_EEA_WARNING', 'What is sent to this model is processed by %s outside the EU and EEA. Such a transfer needs a legal basis, such as the EU standard contractual clauses, and your privacy policy has to name it. Check with your data protection officer.'),
			'data-ai-model-fields' => json_encode(self::getAiModelFields()),
		);

		foreach ($extra as $key => $value) {
			$attributes .= ' '.$key.'="'.hsc($value).'"';
		}

		return $attributes;
	}

	/**
	 * @return string[] The settings that choose an AI model - the pickers that get the data-location warning
	 */
	protected static function getAiModelFields() {
		return array('ai_model', 'ai_analysis_model', 'ai_admin_model');
	}

	function getPageTitle() {
		return KText::_('Settings');
	}

	protected function prepareTemplateVarsForm() {

		$this->formAction = KLink::getRoute('index.php?option='.$this->component.'&controller='.$this->controllerName.'&output_mode=view_only', false);

		$model = $this->getDefaultModel();
		$this->record = $model->getRecord(1);

		$this->recordUsage = array();
		$this->properties = $model->getProperties();
		$this->pageTitle = $this->getPageTitle();
		$this->pageTasks = $model->getDetailsTasks();

	}

}
