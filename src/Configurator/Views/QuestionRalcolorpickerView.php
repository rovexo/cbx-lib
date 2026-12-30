<?php

namespace Rovexo\CbxCore\Configurator\Views;

use ConfigboxQuestionRalcolorpicker;
use Rovexo\CbxCore\Configurator\Models\RalColorsModel as ConfigboxModelRalColors;
use Rovexo\CbxCore\Configurator\Views\QuestionRalcolorpickerView as ConfigboxViewQuestion_Ralcolorpicker;
use Rovexo\CbxCore\Configurator\Views\QuestionView as ConfigboxViewQuestion;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Logging\Log as KLog;
use Rovexo\CbxCore\Framework\Mvc\Model as KenedoModel;

use function array_keys;
use function array_map;
use function in_array;

#[LegacyName('ConfigboxViewQuestion_Ralcolorpicker')]
class QuestionRalcolorpickerView extends ConfigboxViewQuestion {

	/** The short name: in addresses, permissions, template folders. It does not change with the name of the class. */
	public const SLUG = 'question_ralcolorpicker';

	/**
	 * @var object[] Contains all RAL color codes
	 */
	public $ralColors;

	/**
	 * @var string[] RAL color groups
	 */
	public $ralColorGroups;

	/**
	 * @var int Current RAL color ID
	 */
	public $selectedColorId;

	/**
	 * @var int Current RAL color Group ID
	 */
	public $selectedColorGroupId;

	public function prepareTemplateVars() {

		parent::prepareTemplateVars();

		// get model
		$colorModel = KenedoModel::getModel(ConfigboxModelRalColors::class);
		// get colors
		$this->ralColors = $colorModel->getColors();
		// get groups
		$this->ralColorGroups = $colorModel->getGroups();
		// set empty colors
		$this->selectedColorId = '';
		$this->selectedColorGroupId = 0;

		// load all available RAL color codes
		$ralColorsModel = KenedoModel::getModel(ConfigboxModelRalColors::class);
		$availableRalColors = $ralColorsModel->getColors();
		$allColorCodes = array_map('strval', array_keys($availableRalColors));

		// validate default value and selection
		if(!empty($this->question->default_value) && !in_array(ConfigboxQuestionRalcolorpicker::normalizeColorCode($this->question->default_value), $allColorCodes)) {
			KLog::log('Invalid default value of RAL Color Code. Value was `'.$this->question->default_value.'`', 'error');
		}
		elseif(in_array(ConfigboxQuestionRalcolorpicker::normalizeColorCode($this->selection), $allColorCodes)) {
			$this->selectedColorId = ConfigboxQuestionRalcolorpicker::normalizeColorCode($this->selection);
			$this->selectedColorGroupId = $this->selectedColorId[0];
		}

	}

	/**
	 * @param string $code Bare RAL code, e.g. "5010"
	 * @return string "RAL 5010 Gentian blue", in the customer's language
	 * @see ConfigboxQuestionRalcolorpicker::getColorName() - the overview prints the same text
	 */
	function getColorName($code) {
		return ConfigboxQuestionRalcolorpicker::getColorName($code);
	}

}