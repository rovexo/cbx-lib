<?php
defined('CB_VALID_ENTRY') or die();

class ConfigboxViewQuestion extends KenedoView {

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
	 * @var boolean $showPricing Indicates if pricing shall be visible to the customer: the customer group may see prices
	 *      and they are not given in a quote (ConfigboxConfiguratorApiHelper::canSeePricing()).
	 */
	public $showPricing;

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
	 * @var string $price Current price of the question
	 */
	public $price;

	/**
	 * @var string $priceRecurring Current recurring price of the question
	 */
	public $priceRecurring;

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

		$this->showPricing = ConfigboxConfiguratorApiHelper::canSeePricing();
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

		// LEGACY: Add product data to the template
		$this->product = $productModel->getProduct($productId);

		if ($this->product->use_recurring_pricing) {
			$this->priceLabel = $this->product->priceLabel;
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
				$this->imageSrc = '';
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

		$this->price = ConfigboxPrices::getQuestionPrice($question->id, $configuration->getSelections());
		$this->priceRecurring = ConfigboxPrices::getQuestionPriceRecurring($question->id, $configuration->getSelections());

		$this->addCssClass('title-display-'.$question->title_display);

		foreach ($question->answers as $answerId => $answer) {

			$a = new ConfigboxAnswerPresentation($answer);

			$a->cssId = 'answer-'.$answer->id;
			$a->disableControl = false;

			$a->applies = $this->applies && $answer->applies();

			$a->price = $answer->getPrice();
			$a->priceRecurring = $answer->getPriceRecurring();
			$a->wasPrice = $answer->getWasPrice();
			$a->wasPriceRecurring = $answer->getWasPriceRecurring();

			$a->showAvailabilityInfo = ($answer->available == 0);
			$a->availabilityText = (!empty($answer->availibility_date) && $answer->availibility_date != '0000 00:00:00') ? KText::sprintf('Available on %s', $answer->availibility_date) : KText::_('Not available');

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
				$a->pickerImageSrc = 'data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNkqAcAAIUAgUW0RjgAAAAASUVORK5CYII=';
			}

			// Set preloading/delayed loading CSS classes and attributes
			if ($a->pickerImageSrc && (!$a->applies || !$this->applies) && ($question->display_while_disabled == 'hide' || $answer->display_while_disabled == 'hide')) {
				$a->pickerPreloadAttributes = ' data-src="'.$a->pickerImageSrc.'"';
				$a->pickerImageSrc = '';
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
			}
			else {
				$a->optionImageSrc = '';
				$a->optionImagePopupContent = '';
			}

			$this->answers[$answerId] = $a;

		}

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