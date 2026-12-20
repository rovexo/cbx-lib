<?php
defined('CB_VALID_ENTRY') or die();

/**
 * Everything the configurator needs to RENDER one answer, held apart from the answer itself.
 *
 * ConfigboxViewQuestion used to write all of this onto the ConfigboxAnswer object: the css id, the
 * selected flag, the resolved image URLs — and, worse, straight over record columns, so `price`
 * stopped being the answer's price column and became the customer's current price, `description`
 * became content-modified HTML, and `availibility_date` — a DATE column — came to hold the sentence
 * "Available on 3 March 2026". Anything reading an answer after the view had run got presentation
 * strings where a column was expected.
 *
 * It was also unsound as well as untidy. ConfigboxQuestion::getQuestion() hands out a `clone`, and a
 * clone is SHALLOW: every clone shared one set of ConfigboxAnswer objects. So a second render in the
 * same process saw the first render's decoration — content modifiers applied twice, and a `selected`
 * class left on an answer that had since been deselected.
 *
 * Now the answer is never touched. This object holds the presentation state and a reference to the
 * answer it describes; templates read `$a->answer->title` for record data and `$a->cssId` for
 * presentation. Two names, two meanings, no collision.
 *
 * THE JSON KEYS ARE DELIBERATELY THE OLD ONES. jsonSerialize() reproduces the exact payload
 * `#configurator-data` carried before this split, typos included (`showAvailibilityInfo`,
 * `availibility_date`), because the storefront JS and any customer script read that blob and it is
 * not the surface this change was allowed to break. The PHP property names are the corrected ones.
 *
 * @see ConfigboxViewQuestion  the question's own computed state lives on the view itself
 * @see ConfigboxViewQuestion::prepareTemplateVars()  where these are built
 */
class ConfigboxAnswerPresentation implements JsonSerializable {

	/**
	 * @var ConfigboxAnswer The answer being presented. Read it for record data (title, sku, id, the
	 *                      custom fields); never written to.
	 */
	public $answer;

	/** @var string DOM id of the answer's wrapper, `answer-<id>` */
	public $cssId = '';

	/** @var bool Whether the answer's rule holds AND its question's does */
	public $applies = false;

	/** @var bool Whether the input is rendered disabled */
	public $disableControl = false;

	/** @var bool Whether this answer is the question's current selection */
	public $isSelected = false;

	/** @var string The customer's current price for this answer, in the active currency and tax mode */
	public $price = 0.0;

	/** @var string The recurring counterpart of $price */
	public $priceRecurring = 0.0;

	/** @var string The struck-through comparison price, 0 when there is none */
	public $wasPrice = 0.0;

	/** @var string The recurring counterpart of $wasPrice */
	public $wasPriceRecurring = 0.0;

	/**
	 * @var array The answer's texts where the store shows answer prices as surcharges, else empty
	 * (ConfigboxAnswerSurchargeHelper::getTexts(): priceSurchargeText, priceSurchargeSpoken,
	 * priceSurchargeIsAmount, priceRecurringSurchargeText, priceRecurringSurchargeSpoken).
	 */
	public $surcharge = array();

	/** @var bool Whether to show the availability note at all */
	public $showAvailabilityInfo = false;

	/**
	 * @var string Localized availability sentence, e.g. "Available on 3 March 2026" or "Not
	 *             available". NOT a date — the answer's own `availibility_date` column still is.
	 */
	public $availabilityText = '';

	/**
	 * @var bool Whether a rule can grey this answer out in its tile, which then says why (answer_note.php). False for
	 *           one that is hidden instead, or that is not available whatever is chosen.
	 */
	public $canBecomeUnavailable = false;

	/** @var string The answer description with content plugins applied and relative URLs fixed */
	public $description = '';

	/** @var string URL of the picker image, or a 1x1 transparent PNG when the answer has none */
	public $pickerImageSrc = '';

	/** @var string Extra attributes that defer loading of the picker image (`data-src="…"`) */
	public $pickerPreloadAttributes = '';

	/** @var string CSS classes for the picker image element */
	public $pickerPreloadCssClasses = '';

	/** @var string URL of the large option image, '' when the answer has none */
	public $optionImageSrc = '';

	/** @var string Ready-made <img> markup for the option image popup */
	public $optionImagePopupContent = '';

	/**
	 * @var int|null Width the option image popup should open at, in pixels. NULL — not 0 — when the
	 *               answer has no option image, because that is what `#configurator-data` has always
	 *               carried for those answers and the difference is visible to anything reading it.
	 */
	public $optionImagePopupWidth = null;

	/** @var string[] CSS classes for the answer wrapper, keyed by class name */
	protected $cssClasses = array();

	function __construct(ConfigboxAnswer $answer) {
		$this->answer = $answer;
	}

	/**
	 * @param string $class One class, or several separated by spaces
	 * @return $this
	 */
	function addCssClass($class) {

		$class = trim(str_replace('  ', ' ', (string) $class));

		foreach (explode(' ', $class) as $singleClass) {
			// The empty string is skipped, which the old implementation did not do: fed an answer
			// with no custom classes it stored a '' entry, and that entry rode along into the
			// `cssClasses` map of every question in #configurator-data.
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
	 * The answer as `#configurator-data` has always carried it: the record's own keys, with the
	 * presentation values written over the four price columns, the description and the availability
	 * date exactly as the view used to do in place.
	 *
	 * @return array
	 */
	public function jsonSerialize(): array {

		$data = get_object_vars($this->answer);

		$data['cssId']                    = $this->cssId;
		$data['applies']                  = $this->applies;
		$data['disableControl']           = $this->disableControl;
		$data['isSelected']               = $this->isSelected;
		$data['cssClasses']               = $this->getCssClasses();
		$data['price']                    = $this->price;
		$data['price_recurring']          = $this->priceRecurring;
		$data['was_price']                = $this->wasPrice;
		$data['was_price_recurring']      = $this->wasPriceRecurring;
		$data['showAvailibilityInfo']     = $this->showAvailabilityInfo;
		$data['availibility_date']        = $this->availabilityText;
		$data['description']              = $this->description;
		$data['pickerImageSrc']           = $this->pickerImageSrc;
		$data['pickerPreloadAttributes']  = $this->pickerPreloadAttributes;
		$data['pickerPreloadCssClasses']  = $this->pickerPreloadCssClasses;
		$data['optionImageSrc']           = $this->optionImageSrc;
		$data['optionImagePopupContent']  = $this->optionImagePopupContent;
		$data['optionImagePopupWidth']    = $this->optionImagePopupWidth;

		return $data;

	}

}
