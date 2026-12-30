<?php

namespace Rovexo\CbxCore\Store\Views\Admin;

use ConfigboxAiModels;
use Exception;
use KenedoPlatform;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Http\Link as KLink;
use Rovexo\CbxCore\Framework\Mvc\Model as KenedoModel;
use Rovexo\CbxCore\Framework\Mvc\View as KenedoView;
use Rovexo\CbxCore\Framework\Texts\Languages as KenedoLanguageHelper;
use Rovexo\CbxCore\Framework\Texts\Text as KText;
use Rovexo\CbxCore\Store\Models\ConfigModel as ConfigboxModelConfig;
use Rovexo\CbxCore\Store\Views\Admin\ConfigView as ConfigboxViewAdminconfig;

use function in_array;
use function json_encode;

#[LegacyName('ConfigboxViewAdminconfig')]
class ConfigView extends KenedoView {

	/** The short name: in addresses, permissions, template folders. It does not change with the name of the class. */
	public const SLUG = 'adminconfig';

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

	function getJsInitCallsOnce() {
		$calls = parent::getJsInitCallsOnce();
		// "Ready to go?" in the group Shipping (property template deliverycheck)
		$calls[] = 'configbox/adminDeliveryCheck::initOnce';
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
		return array('ai_model', 'ai_analysis_model', 'ai_admin_model', 'ai_translation_model');
	}

	function getPageTitle() {
		return KText::_('Settings');
	}

	protected function prepareTemplateVarsForm() {

		$this->formAction = KLink::getRoute('index.php?option='.$this->component.'&controller='.$this->controllerName.'&output_mode=view_only', false);

		$model = $this->getDefaultModel();
		$this->record = $model->getRecord(1);

		// Never chosen, or not active any more: the form names the language that applies
		if (!in_array($this->record->language_tag ?? '', KenedoLanguageHelper::getActiveLanguageTags(), true)) {
			$this->record->language_tag = KenedoLanguageHelper::getMainLanguageTag();
		}

		$this->recordUsage = array();
		$this->properties = $model->getProperties();
		$this->pageTitle = $this->getPageTitle();
		$this->pageTasks = $this->filterPageTasks($model->getDetailsTasks());

	}

}
