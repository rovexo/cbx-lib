<?php

namespace Rovexo\CbxCore\Configurator\Views;

use ConfigboxAnswerPresentation;
use ConfigboxAnswerSurchargeHelper;
use ConfigboxAssignmentsHelper;
use ConfigboxConfiguration;
use ConfigboxConfiguratorApiHelper;
use ConfigboxPermissionHelper;
use ConfigboxProductData;
use ConfigboxQuestion;
use ConfigboxViewHelper;
use KenedoPlatform;
use Rovexo\CbxCore\Catalog\Products\AnswerPriceLabels;
use Rovexo\CbxCore\Cbx;
use Rovexo\CbxCore\Catalog\Models\ProductModel as ConfigboxModelProduct;
use Rovexo\CbxCore\Configurator\Views\ConfiguratorPageView as ConfigboxViewConfiguratorpage;
use Rovexo\CbxCore\Configurator\Views\QuestionView as ConfigboxViewQuestion;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Files\Files as KenedoFileHelper;
use Rovexo\CbxCore\Framework\Logging\Log as KLog;
use Rovexo\CbxCore\Framework\Mvc\Model as KenedoModel;
use Rovexo\CbxCore\Framework\Mvc\View as KenedoView;
use Rovexo\CbxCore\Framework\Texts\Text as KText;
use Rovexo\CbxCore\Framework\Time\Times as KenedoTimeHelper;

use function count;
use function dirname;
use function explode;
use function get_object_vars;
use function implode;
use function in_array;
use function intval;
use function is_file;
use function ob_get_clean;
use function ob_start;
use function preg_match;
use function str_replace;
use function strrpos;
use function strtolower;
use function substr;
use function trim;

#[LegacyName('ConfigboxViewQuestion')]
class QuestionView extends KenedoView {

	/** The short name: in addresses, permissions, template folders. It does not change with the name of the class. */
	public const SLUG = 'question';

	/** One transparent pixel in place of a picture that loads later: hosts turn an empty src into the home page's address */
	const BLANK_IMAGE = 'data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNkqAcAAIUAgUW0RjgAAAAASUVORK5CYII=';

	public $component = 'com_configbox';
	public $controllerName = '';

	/**
	 * @var int
	 */
	public $questionId;

	/**
	 * @var ConfigboxQuestion The question record and its behaviour. NEVER written to by this view —
	 *                        read it for record data (title, unit, question_type, custom fields).
	 *                        What this view computes for rendering lives on the view, below.
	 */
	public $question;

	/**
	 * @var ConfigboxAnswerPresentation[] One per answer, keyed by answer id, in the question's answer
	 *          order. Each holds what this view computed for that answer and a reference to the
	 *          answer record itself — `$answerPresentation->answer` for columns, the presentation's
	 *          own properties for everything the view worked out.
	 */
	public $answers = array();

	/** @var bool Whether the question's rule currently holds */
	public $applies = false;

	/** @var bool Whether the question's input is rendered disabled */
	public $disableControl = false;

	/**
	 * @var float|null The lower bound in force right now — the static `minval` column, or the result
	 *                 of the minimum calculation, or null when there is no lower bound. Re-evaluated
	 *                 per render, which is why it is here and not on the record.
	 */
	public $minValue = null;

	/** @var float|null The upper bound in force right now. @see $minValue */
	public $maxValue = null;

	/**
	 * @var string The question's description with content plugins applied and relative URLs fixed.
	 *
	 * The record's own `description` is left alone. Running the content modifiers is the one piece of
	 * genuine transformation this view does to a text field, and it is done HERE, on the view, rather
	 * than over the column — a question read after a render still holds its own description.
	 */
	public $description = '';

	/**
	 * @var string URL of the question's illustration, '' when it has none or when loading is deferred.
	 * @see $imagePreloadAttributes
	 */
	public $imageSrc = '';

	/** @var string CSS classes for the illustration element */
	public $imageCssClasses = '';

	/** @var string Attributes that defer loading of the illustration (`data-src="…"`) */
	public $imagePreloadAttributes = '';

	/** @var string[] CSS classes for the question wrapper, keyed by class name */
	protected $cssClasses = array();

	/**
	 * @var string CSS ID for the question's wrapper div
	 */
	public $questionCssId;

	/**
	 * @var string CSS classes for the question's wrapper div
	 */
	public $questionCssClasses;

	/**
	 * @var string data attributes for the questoin's wrapper div
	 */
	public $questionDataAttributes;

	/**
	 * @var ConfigboxProductData
	 * @see ConfigboxModelProduct::getProduct()
	 */
	public $product;

	/**
	 * @var string $priceLabel The label for regular price (comes from product settings)
	 * @see ConfigboxModelProduct::getProduct()
	 */
	public $priceLabel = '';

	/**
	 * @var string $priceLabelRecurring The label for the recurring price (comes from product settings)
	 * @see ConfigboxModelProduct::getProduct()
	 */
	public $priceLabelRecurring = '';

	/**
	 * @var boolean $showPricing Whether the answers show a price at all, regular or recurring: the customer may see
	 *      prices and the product shows its question prices (ConfigboxConfiguratorApiHelper::getShownPrices()).
	 */
	public $showPricing;

	/**
	 * @var boolean $showRegularPrices Whether the answers show their regular price; hidden ones are 0 on the answers
	 */
	public $showRegularPrices = false;

	/**
	 * @var boolean $showRecurringPrices Whether the answers show their recurring price; hidden ones are 0 on the answers
	 */
	public $showRecurringPrices = false;

	/**
	 * @var boolean $showPricesOnRequest Whether "Prices on request" stands where the price would be
	 *      (ConfigboxConfiguratorApiHelper::showsPricesOnRequestNote()).
	 */
	public $showPricesOnRequest = false;

	/**
	 * @var mixed $selection Current selection for the question
	 */
	public $selection;

	/**
	 * @var string $outputValue Current output value for the selection for the question
	 */
	public $outputValue;

	/**
	 * @var ConfigboxAnswerPresentation|null The answer a type template is rendering, for the partials
	 *      it calls for it (answer_pricing.php, answer_extras.php).
	 */
	public $currentAnswer = null;

	/**
	 * @var array|null What description_button.php and description_dialog.php show: id, title, html,
	 *      method (popover|dialog) and class. Prepared by describe().
	 */
	public $describedItem = null;

	/**
	 * @var string Id of the field the question's title labels when title_display is 'label' (set by
	 *      the type template before question_heading.php). '' for questions without one field.
	 */
	public $labelFor = '';

	/**
	 * @var bool Whether an answer of the question has an answer image: its tiles then show pictures.
	 */
	public $hasAnswerPictures = false;

	/**
	 * @var bool Whether the answers' prices show as surcharges (Settings > Configurator > Answer prices):
	 * answer_pricing.php then shows each $currentAnswer->surcharge instead of the full price.
	 */
	public $showSurcharges = false;

	/**
	 * @var string The question's longest surcharge text over every answer that could be chosen, '' for none:
	 * a compact answer keeps that much room for its price (answer_pricing.php, .answer-surcharge-sizer).
	 */
	public $surchargeLongest = '';

	/**
	 * @var string How the answers are laid out: grid, row, compact or pictures (getAnswerLayout()). The
	 * question's wrapper carries it as the class cb-answer-layout-<layout>; configurator.css does the rest.
	 */
	public $answerLayout = 'grid';

	/**
	 * @var bool Whether a rule can make an answer of the question unavailable while it stays in view
	 *           (greyed out, not hidden): the tiles then keep a line for "Not available with your
	 *           selection" under them in templates that still render answers_note.php.
	 */
	public $hasRuleBoundAnswers = false;

	/**
	 * @var bool $canQuickEdit Indicates if the current user can quick-edit configurator data
	 */
	public $canQuickEdit;

	/**
	 * @var bool $hasValidationMessage Indicates if there is a validation message to show
	 */
	public $hasValidationMessage;

	/**
	 * @var string $validationMessage The validation message to show (if any)
	 * @see hasValidationMessage
	 */
	public $validationMessage;

	/**
	 * @var bool Indicates if the heading should be shown (depends on title_display)
	 * @see ConfigboxQuestion::title_display
	 */
	public $showHeading;

	/**
	 * @var bool Indicates if the heading should be shown (depends on title_display)
	 * @see ConfigboxQuestion::title_display
	 */
	public $showLabel;

	/**
	 * @return NULL
	 */
	function getDefaultModel() {
		return NULL;
	}

	function display() {

		$this->prepareTemplateVars();

		if (empty($this->question)) {
			return;
		}

		$this->renderView();

	}

	function prepareTemplateVars() {

		if (!$this->questionId) {
			KLog::log('This view needs the questionId assigned before rending', 'error');
			return;
		}

		$question = ConfigboxQuestion::getQuestion($this->questionId);

		if (!$question) {
			return;
		}

		$this->showPricesOnRequest = ConfigboxConfiguratorApiHelper::showsPricesOnRequestNote();
		$this->canQuickEdit = ConfigboxPermissionHelper::canQuickEdit();

		$this->showHeading = ($question->title_display == 'heading');
		$this->showLabel = ($question->title_display == 'label');

		// Get the product. The assignments map only holds PUBLISHED questions on published pages and
		// products, so a question can legitimately be absent (unpublished, or mid-creation) - an
		// unguarded read raises a warning, and that is a fatal 500 wherever warnings are exceptions.
		// Read the current 'question_*' key, not the legacy 'element_*' alias.
		$productId = (ConfigboxAssignmentsHelper::getProductIdForQuestion($question->id) ?: 0);
		$productModel = KenedoModel::getModel('ConfigboxModelProduct');

		$shownPrices = ConfigboxConfiguratorApiHelper::getShownPrices($productId);
		$this->showRegularPrices = $shownPrices['questions'];
		$this->showRecurringPrices = $shownPrices['questionsRecurring'];
		$this->showPricing = ($this->showRegularPrices || $this->showRecurringPrices);

		// LEGACY: Add product data to the template
		$this->product = $productModel->getProduct($productId);

		if ($this->product->use_recurring_pricing) {
			$this->priceLabelRecurring = $this->product->priceLabelRecurring;
		}

		// Nothing below writes to $question or to its answers. Everything this view computes for
		// rendering is assigned to the VIEW, which is what the templates read it from.
		$this->applies = $question->applies();

		// The bounds in force right now: the static columns, or the result of the min/max
		// calculations, which move as other answers change. This used to be written over the
		// question's own minval/maxval columns.
		$this->minValue = $question->getMinimumValue();
		$this->maxValue = $question->getMaximumValue();

		$this->addCssClass('question');
		$this->addCssClass('type-'.$question->question_type);
		$this->addCssClass($question->question_css_classes);

		if ($question->display_while_disabled == 'hide') {
			$this->addCssClass('hide-non-applying');
		}
		else {
			$this->addCssClass('grey-out-non-applying');
		}

		// Set the CSS classes indicating compliance with rules
		if ($this->applies) {
			$this->addCssClass('applying-question');
		}
		else {
			$this->addCssClass('non-applying-question');
		}

		$this->disableControl = ($this->applies == false);

		// Run the question description through content modifiers
		$this->description = (string) $question->description;

		if ($this->description) {
			$this->description = trim(KenedoPlatform::p()->processContentModifiers($this->description));
			ConfigboxViewHelper::processRelativeUrls($this->description);
		}

		// Set preloading and delayed loading classes and attributes
		if ($question->el_image) {

			// The src itself. Its predecessor (`elementImageSrc`) was read by
			// views/question/tmpl/question_decoration.php and assigned by nothing at all, so every
			// question illustration rendered with an empty src.
			$this->imageSrc = (string) $question->el_image_href;

			if (!$this->applies && $question->display_while_disabled == 'hide') {
				$this->imageCssClasses = 'question-decoration preload-image';
				$this->imagePreloadAttributes = ' data-src="'.$question->el_image_href.'"';
				// Deferred: the src is carried by data-src until the question becomes visible.
				$this->imageSrc = self::BLANK_IMAGE;
			}
			else {
				$this->imageCssClasses = 'question-decoration';
				$this->imagePreloadAttributes = '';
			}

		}

		// Prepare the current selection for that question
		$configuration = ConfigboxConfiguration::getInstance();
		$selection = $configuration->getSelection($question->id);

		$this->selection = $selection;
		$this->outputValue = $question->getOutputValue();

		$this->addCssClass('title-display-'.$question->title_display);

		foreach ($question->answers as $answerId => $answer) {

			$a = new ConfigboxAnswerPresentation($answer);

			$a->cssId = 'answer-'.$answer->id;
			$a->disableControl = false;

			$a->applies = $this->applies && $answer->applies();

			// A price the store hides stays 0 - for every template, overrides included
			if ($this->showRegularPrices) {
				$a->price = $answer->getPrice();
				$a->wasPrice = $answer->getWasPrice();
			}
			if ($this->showRecurringPrices) {
				$a->priceRecurring = $answer->getPriceRecurring();
				$a->wasPriceRecurring = $answer->getWasPriceRecurring();
			}

			$a->showAvailabilityInfo = ($answer->available == 0);
			// The date in the store's date format, as the storefront's other dates; its spaces do not
			// break ("Feb 15, 2027"), so a narrow tile wraps before the date, never inside it
			$availableFrom = (string) $answer->availibility_date;
			$a->availabilityText = ($availableFrom !== '' && substr($availableFrom, 0, 4) !== '0000') ? KText::sprintf('Available on %s', str_replace(' ', "\u{00A0}", KenedoTimeHelper::getFormattedOnly($availableFrom, 'date'))) : KText::_('Not available');

			// Disable answer if question or answer does not apply
			if (!$this->applies || !$a->applies) {
				$a->disableControl = true;
			}

			$a->description = (string) $answer->description;

			if ($a->description) {
				$a->description = trim(KenedoPlatform::p()->processContentModifiers($a->description));
				ConfigboxViewHelper::processRelativeUrls($a->description);
			}

			$a->addCssClass('answer');

			if ($answer->option_picker_image) {
				$a->addCssClass('has-image-picker');
			}

			if ($answer->available == 0) {
				if ($answer->disable_non_available) {
					$a->addCssClass('not-available');
					$a->disableControl = true;
				}
			}
			else {
				$a->addCssClass('available');
			}

			// Set the CSS class to the selected option
			if ($selection == $answer->id) {
				$a->addCssClass('selected');
				$a->isSelected = true;
			}
			else {
				$a->isSelected = false;
			}

			// Set the CSS class indicating if the option is compliant
			if ($this->applies && $a->applies) {
				$a->addCssClass('applying-answer');
			}
			else {
				$a->addCssClass('non-applying-answer');
			}

			// This is for telling how the answers displays when not applying
			if ($answer->display_while_disabled == 'like_question') {
				if ($question->display_while_disabled == 'hide') {
					$a->addCssClass('hide-non-applying');
				}
				else {
					$a->addCssClass('grey-out-non-applying');
				}
			}
			elseif ($answer->display_while_disabled == 'hide') {
				$a->addCssClass('hide-non-applying');
			}
			else {
				$a->addCssClass('grey-out-non-applying');
			}

			// Make the picker image src a complete URL
			if ($answer->option_picker_image) {
				$a->pickerImageSrc = $answer->option_picker_image_href;
			}
			else {
				$a->pickerImageSrc = self::BLANK_IMAGE;
			}

			$hiddenWhileDisabled = ($answer->display_while_disabled == 'hide' || ($answer->display_while_disabled == 'like_question' && $question->display_while_disabled == 'hide'));

			// A picture nobody sees yet loads later (configurator.initImagePreloading). One that shows greyed
			// out loads with the page like the others.
			$isHiddenNow = (!$a->applies && $hiddenWhileDisabled) || (!$this->applies && $question->display_while_disabled == 'hide');
			if ($a->pickerImageSrc && $isHiddenNow) {
				$a->pickerPreloadAttributes = ' data-src="'.$a->pickerImageSrc.'"';
				$a->pickerImageSrc = self::BLANK_IMAGE;
				$a->pickerPreloadCssClasses = 'configbox-image-button-image preload-image';
			}
			else {
				$a->pickerPreloadAttributes = '';
				$a->pickerPreloadCssClasses = 'configbox-image-button-image';
			}

			// Make the option image src a complete URL
			if ($answer->option_image) {
				$a->optionImageSrc = $answer->option_image_href;
				$a->optionImagePopupContent = '<img src="'.$a->optionImageSrc.'" alt="'.hsc($answer->title).'" />';
				$dim = KenedoFileHelper::getImageDimensions(KenedoPlatform::p()->getDirDataStore().'/public/answer_images/'.$answer->option_image);
				$a->optionImagePopupWidth = $dim['width'] + 20;
				$this->hasAnswerPictures = true;
			}
			else {
				$a->optionImageSrc = '';
				$a->optionImagePopupContent = '';
			}

			if (trim((string) $answer->rules) !== '' && !$hiddenWhileDisabled) {
				$this->hasRuleBoundAnswers = true;
				$a->canBecomeUnavailable = !($answer->available == 0 && $answer->disable_non_available);
			}

			$this->answers[$answerId] = $a;

		}

		if ($this->product->use_recurring_pricing) {
			$hasRecurring = (array_filter($this->answers, function($a) { return $a->priceRecurring != 0; }) !== array());
			$this->priceLabel = Cbx::get(AnswerPriceLabels::class)->getRegular($this->product, $hasRecurring);
		}

		$this->prepareSurcharges($question, $selection);

		$this->answerLayout = $this->getAnswerLayout($question);
		$this->addCssClass('cb-answer-layout-'.$this->answerLayout);

		$this->questionCssId = 'question-'.intval($question->id);
		$this->questionCssClasses = $this->getCssClasses();

		$attributes = array(
			'question-id' => $question->id,
			'question-type' => $question->question_type,
			// The public form: the page is a client too (an upload record goes out without its server path)
			'selection' => ($selection === null) ? $selection : $question->getPublicSelection($selection),
			'output-value' => $question->getOutputValue(),
		);

		$dataAttributeHtml = '';
		foreach($attributes as $attr=>$value) {
			$dataAttributeHtml .= 'data-'.$attr.'="'.hsc($value).'" ';
		}
		$this->questionDataAttributes = trim($dataAttributeHtml);

		$this->question = $question;

	}

	/**
	 * With answer prices as surcharges, gives each answer its texts ($surcharge on the presentation) from
	 * the prices it shows - the same texts each selection's pricing update brings
	 * (ConfigboxAnswerSurchargeHelper, ConfigboxModelCartposition::getPricing()). Only where the customer
	 * sees the question prices: else there is no text at all.
	 *
	 * @param ConfigboxQuestion $question
	 * @param mixed $selection The question's current selection
	 */
	protected function prepareSurcharges($question, $selection) {

		$this->showSurcharges = false;
		$this->surchargeLongest = '';

		if ($this->showPricing == false || ConfigboxAnswerSurchargeHelper::isOn() == false || count($this->answers) == 0) {
			return;
		}

		$prices = array();
		foreach ($this->answers as $answerId => $answerPresentation) {
			$prices[$answerId] = array('price' => (float) $answerPresentation->price, 'priceRecurring' => (float) $answerPresentation->priceRecurring);
		}

		$selectedId = ($selection !== null && isset($prices[(int) $selection])) ? (int) $selection : null;
		$label = $this->showRecurringPrices ? (string) $this->priceLabelRecurring : '';
		$texts = ConfigboxAnswerSurchargeHelper::getTexts($question->question_type, $prices, $selectedId, $label);

		foreach ($this->answers as $answerId => $answerPresentation) {
			$answerPresentation->surcharge = $texts[$answerId];
		}

		$this->showSurcharges = true;
		$this->surchargeLongest = ConfigboxAnswerSurchargeHelper::getLongestText($question->question_type, $prices, $label);
	}

	/**
	 * The layout of the answers, from the question's "How the answers are laid out" (answer_layout). Only
	 * radio buttons and pictures have one; every other type, a picture question with one answer (an
	 * on/off tile) and "Large pictures" without a single picture are laid out as the grid. A store can
	 * add a layout of its own: a value the method does not know is passed on as it is (letters, digits
	 * and dashes), for custom.css to style - override the question model's answer_layout choices
	 * (model_property_customization/questions.php) to offer it.
	 *
	 * Called after the answers are prepared ($this->answers, $this->hasAnswerPictures).
	 *
	 * @param ConfigboxQuestion $question
	 * @return string
	 */
	function getAnswerLayout($question) {

		$layout = (string) ($question->answer_layout ?? 'grid');

		if (!in_array($question->question_type, array('radiobuttons', 'images'), true) || !preg_match('/^[a-z0-9-]+$/', $layout)) {
			return 'grid';
		}

		if ($question->question_type == 'images' && count($this->answers) == 1) {
			return 'grid';
		}

		if ($layout == 'pictures' && $question->question_type == 'radiobuttons' && $this->hasAnswerPictures == false) {
			return 'grid';
		}

		return $layout;
	}

	/**
	 * @param string $class One class, or several separated by spaces
	 * @return $this
	 */
	function addCssClass($class) {

		$class = trim(str_replace('  ', ' ', (string) $class));

		foreach (explode(' ', $class) as $singleClass) {
			// Skipping '' is deliberate: fed a question whose `question_css_classes` is empty, the old
			// implementation stored an empty entry, which produced a double space in the rendered class
			// attribute and an '' key in the cssClasses map inside #configurator-data.
			if ($singleClass !== '') {
				$this->cssClasses[$singleClass] = hsc($singleClass);
			}
		}

		return $this;

	}

	/**
	 * @param string $class
	 * @return $this
	 */
	function removeCssClass($class) {
		unset($this->cssClasses[$class]);
		return $this;
	}

	/**
	 * @return string Space-separated class list, ready for a class attribute
	 */
	function getCssClasses() {
		return implode(' ', $this->cssClasses);
	}

	/**
	 * The question as `#configurator-data` has always carried it: the record's own keys with this
	 * view's computed values written over the top, and the answers as their presentation objects
	 * (which serialize themselves the same way).
	 *
	 * The keys are the HISTORICAL ones, typos included — `elementImageSrc`, and `minval`/`maxval`
	 * holding the live bounds rather than the columns. The storefront JS and any customization
	 * script read this blob, and it is not the surface the presentation split was allowed to break.
	 *
	 * @return array
	 * @see ConfigboxViewConfiguratorpage::prepareTemplateVars()  the only caller
	 */
	function getConfiguratorData() {

		$data = get_object_vars($this->question);

		$data['applies']                       = $this->applies;
		$data['disableControl']                = $this->disableControl;
		$data['cssClasses']                    = $this->cssClasses;
		$data['minval']                        = $this->minValue;
		$data['maxval']                        = $this->maxValue;
		$data['description']                   = $this->description;
		$data['elementImageSrc']               = $this->imageSrc;
		$data['elementImageCssClasses']        = $this->imageCssClasses;
		$data['elementImagePreloadAttributes'] = $this->imagePreloadAttributes;
		$data['answers']                       = $this->answers;

		return $data;

	}

	/**
	 * Prepares $describedItem for the description partials, for the question or for $currentAnswer.
	 *
	 * @param string $what 'question' or 'answer'
	 * @return bool Whether it has a description shown in a popover or a dialog
	 */
	function describe($what) {

		if ($what == 'question') {
			$methods = [2 => 'popover', 3 => 'dialog'];
			$method = $methods[$this->question->desc_display_method] ?? '';
			$this->describedItem = [
				'id' => 'question-description-'.intval($this->question->id),
				'title' => $this->question->title,
				'html' => $this->description,
				'method' => $method,
				'class' => 'question-info-icon',
			];
		}
		else {
			$answer = $this->currentAnswer->answer;
			$methods = ['tooltip' => 'popover', 'modal' => 'dialog'];
			$method = $methods[$answer->desc_display_method] ?? '';
			$this->describedItem = [
				'id' => 'answer-description-'.intval($answer->id),
				'title' => $answer->title,
				'html' => $this->currentAnswer->description,
				'method' => $method,
				'class' => 'cb-answer-info answer-info-icon',
				// The whole sentence; shown while the answer cannot be chosen and its tile has the short form
				'note' => ($this->currentAnswer->canBecomeUnavailable) ? KText::_('ANSWERS_NOT_AVAILABLE_WITH_SELECTION', 'Not available with your selection') : '',
			];
		}

		return ($this->describedItem['html'] !== '' && $method !== '');

	}

	/**
	 * @return bool Whether the tiles have no room for a sentence: pictures side by side. Their note is the short one.
	 */
	protected function hasNarrowTiles() {
		return false;
	}

	/**
	 * @return string Id of the current answer's sentence on why it cannot be chosen (answer_note.php)
	 */
	protected function getAnswerNoteId() {
		return 'answer-note-'.intval($this->currentAnswer->answer->id);
	}

	/**
	 * The aria-describedby of the current answer's input: the sentence on why it cannot be chosen, while that is so
	 * and the question itself applies (else none of its answers can be chosen and no tile says anything).
	 * configurator.js keeps it up to date when a rule changes the answer.
	 *
	 * @param string $otherIds Ids of what describes the input in any case
	 * @return string The attribute, '' without any id
	 */
	protected function getAnswerInputDescription($otherIds = '') {

		$ids = $otherIds;

		if ($this->applies && $this->currentAnswer->canBecomeUnavailable && !$this->currentAnswer->applies) {
			$ids = trim($ids.' '.$this->getAnswerNoteId());
		}

		return ($ids !== '') ? 'aria-describedby="'.hsc($ids).'"' : '';
	}

	/**
	 * The attributes that name a group of answers (or a control that stands for them) after the
	 * question: its title element when one is shown, the title itself when none is.
	 *
	 * @param string $alsoId Id of an element whose text belongs in the name too (a dropdown's value)
	 * @return string
	 */
	function getGroupLabelAttributes($alsoId = '') {
		if ($this->showHeading || $this->showLabel) {
			return 'aria-labelledby="'.hsc(trim('question-title-'.intval($this->question->id).' '.$alsoId)).'"';
		}
		return 'aria-label="'.hsc($this->question->title).'"';
	}

	/**
	 * The attributes that name a question's field. Nothing when the title is the field's own
	 * <label> (title_display 'label' and $labelFor is this field).
	 *
	 * @param bool $isLabelTarget Whether this field is the one $labelFor names
	 * @return string
	 */
	function getFieldLabelAttributes($isLabelTarget = true) {
		if ($this->showLabel && $isLabelTarget) {
			return '';
		}
		return $this->getGroupLabelAttributes();
	}

	/**
	 * I override this method simply so developers get to this class quick via code jumping.
	 * @see renderView
	 *
	 * @param string|null $template
	 * @return string
	 */
	function getViewOutput($template = NULL) {
		return parent::getViewOutput($template);
	}

	/**
	 * This method differs slightly from the base class.
	 * @param string|null $template
	 */
	function renderView($template = NULL) {

		// Load AMD loader and CSS
		if (KenedoPlatform::p()->getDocumentType() == 'html') {
			$this->addAssets();
		}

		if ($template === NULL) {
			$template = 'default';
		}

		$template = str_replace('/' , '', $template);
		$template = str_replace('.', '', $template);

		$viewFolder = dirname($this->getViewPath());
		$viewName = strtolower(substr($viewFolder,strrpos($viewFolder, '/') + 1));

		$templatePaths = array();
		// Joomla-typical template override location
		$templatePaths['templateOverride'] 	= KenedoPlatform::p()->getTemplateOverridePath('com_configbox', $viewName, $template);
		// Custom template for the specific question type view
		$templatePaths['customTemplate'] 	= KenedoPlatform::p()->getDirCustomization() .'/templates/'. $viewName .'/'. $template.'.php';
		// SPECIAL: Custom template for the base question view
		$templatePaths['customGeneralTemplate'] 	= KenedoPlatform::p()->getDirCustomization() .'/templates/question/'. $template.'.php';
		// Regular template for specific question type view
		$templatePaths['defaultTemplate'] 	= dirname($this->getViewPath()).'/tmpl/'.$template.'.php';
		// SPECIAL: Regular template for the base question view
		$templatePaths['baseTemplate'] 	    = KenedoPlatform::p()->getComponentDir('com_configbox').'/views/question/tmpl/'.$template.'.php';

		$output = '';

		foreach ($templatePaths as $templatePath) {
			if (is_file($templatePath)) {
				ob_start();
				include($templatePath);
				$output = ob_get_clean();
				break;
			}
		}

		if ($output === false) {
			KLog::log('Template "'.$template.'" not found in "'.$templatePaths['defaultTemplate'].'" for view "'.get_class($this).'".', 'error', 'Template "'.$template.'" not found for view "'.get_class($this).'".');
		}

		echo $output;

	}

}
