<?php

namespace Rovexo\CbxCore\Store\Views;

use ConfigboxProductData;
use ConfigboxRatingsHelper;
use KenedoPlatform;
use KRequest;
use Locale;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Http\Link as KLink;
use Rovexo\CbxCore\Framework\Mvc\Model as KenedoModel;
use Rovexo\CbxCore\Framework\Mvc\View as KenedoView;
use Rovexo\CbxCore\Framework\Texts\Languages as KenedoLanguageHelper;
use Rovexo\CbxCore\Framework\Texts\Text as KText;
use Rovexo\CbxCore\Store\Models\ReviewsModel as ConfigboxModelReviews;
use Rovexo\CbxCore\Store\Views\ReviewFormView as ConfigboxViewReviewform;
use Rovexo\CbxCore\Store\Views\ReviewsView as ConfigboxViewReviews;

use function array_count_values;
use function array_map;
use function array_merge;
use function array_sum;
use function class_exists;
use function count;
use function max;
use function mb_strtoupper;
use function mb_substr;
use function min;
use function round;
use function sprintf;
use function str_replace;
use function strtok;
use function strtolower;
use function trim;

/**
 * A product's reviews: the average, the approved reviews and the form to write one. The last section of the product
 * page; for a product without a page of its own a page by itself (view=reviews&product_id=).
 */
#[LegacyName('ConfigboxViewReviews')]
class ReviewsView extends KenedoView {

	/** The short name: in addresses, permissions, template folders. It does not change with the name of the class. */
	public const SLUG = 'reviews';

	public $component = 'com_configbox';
	public $controllerName = 'reviews';

	/** From how many ratings on the bars are shown: with fewer they say nothing */
	const MIN_RATINGS_FOR_BARS = 5;

	/**
	 * @var int
	 */
	public $productId;

	/**
	 * @var ConfigboxProductData Product data
	 */
	public $product;

	/**
	 * @var bool Whether this is the section of the product page: "Reviews" is a heading of that page then, else the
	 *      page's own with the product's name
	 */
	public $isPartOfProductPage = false;

	/**
	 * @var object[] Reviews for the product, newest first
	 */
	public $reviews;

	/**
	 * @var int Number of reviews
	 */
	public $count = 0;

	/**
	 * @var float|null Average of the ratings (one decimal), NULL where there is none
	 */
	public $average = NULL;

	/**
	 * @var array[] One entry for each rating from 5 to 1 stars: stars, count, percent (of all ratings). Empty below
	 *      MIN_RATINGS_FOR_BARS.
	 */
	public $bars = array();

	/**
	 * @var int Number of reviews to be shown initially (rest shows up on click on 'Show all')
	 */
	public $countVisibleReviewsInitial = 3;

	/**
	 * @var bool Indicates if the user can add a review (always true, just for template forward compat)
	 */
	public $canAddReview = true;

	/**
	 * @var string HTML with the review form
	 * @see ConfigboxViewReviewform
	 */
	public $formHtml;

	/**
	 * @var bool Whether the form is open from the start: it came back refused (sent without JavaScript)
	 */
	public $formIsOpen = false;

	/**
	 * @var string Address of this section with the form open - what the buttons lead to without JavaScript
	 */
	public $urlForm = '';

	/**
	 * @var string What the store says about checking reviews (text REVIEWS_CHECK_NOTE)
	 */
	public $checkNote = '';

	/**
	 * @var object The review the template 'review' renders, set by the template 'list'. Next to the model's fields:
	 *      wrapperClass, ownFields - a store's own fields that show here, each with name, label and value (plain text) - and
	 *      languageLabel, the name of its language where that is not the page's
	 */
	public $review;

	/**
	 * @return ConfigboxModelReviews
	 */
	function getDefaultModel() {
		return KenedoModel::getModel('ConfigboxModelReviews');
	}

	function getStyleSheetUrls() {
		$urls = parent::getStyleSheetUrls();
		$urls[] = KenedoPlatform::p()->getUrlAssets().'/css/storefront.css';
		$urls[] = KenedoPlatform::p()->getUrlAssets().'/css/reviews.css';
		return $urls;
	}

	function getJsInitCallsOnce() {
		$calls = parent::getJsInitCallsOnce();
		$calls[] = 'configbox/reviews::initReviewsPage';
		// The host's pinned header, for what is scrolled to (--cb-host-header-height)
		$calls[] = 'configbox/stickytop::init';
		return $calls;
	}

	function getJsInitCallsEach() {
		$calls = parent::getJsInitCallsEach();
		$calls[] = 'configbox/reviews::initReviewsPageEach';
		return $calls;
	}

	function prepareTemplateVars() {

		$this->checkNote = KText::_('REVIEWS_CHECK_NOTE', 'We read every review before it appears here. We do not check whether the person bought the product.');

		if (empty($this->productId)) {
			$this->productId = KRequest::getInt('product_id');
		}

		$this->reviews = $this->sortByLanguage((array) $this->getDefaultModel()->getReviews($this->productId));
		$this->product = KenedoModel::getModel('ConfigboxModelProduct')->getProduct($this->productId);

		$form = self::getView('ConfigboxViewReviewform')->setProductId($this->productId);
		$this->formHtml = $form->getHtml();
		$this->formIsOpen = $form->wasRefused;
		$this->urlForm = strtok($this->isPartOfProductPage ? ConfigboxRatingsHelper::getReviewsUrl($this->productId) : KLink::getRoute('index.php?option=com_configbox&view=reviews&product_id='.(int) $this->productId, false), '#').'#write-review';

		$displayProperties = $this->getDefaultModel()->getReviewDisplayProperties();

		$i = 1;
		foreach ($this->reviews as $review) {

			$review->ownFields = array();

			foreach ($displayProperties as $name => $property) {
				$value = isset($review->$name) ? trim((string) $property->getOutputValueFromRecordData($review)) : '';
				if ($value !== '') {
					$review->ownFields[] = (object) array('name' => $name, 'label' => $property->getPropertyDefinition('label', $name), 'value' => $value);
				}
			}

			// Trim any leading or trailing line breaks from comment
			$review->comment = trim($review->comment);

			if ($i > $this->countVisibleReviewsInitial) {
				$review->wrapperClass = 'review review-excess';
			}
			else {
				$review->wrapperClass = 'review';
			}
			$i++;
		}

		$this->prepareSummary();

		if (!$this->isPartOfProductPage) {
			KenedoPlatform::p()->setDocumentTitle(sprintf(KText::_('REVIEWS_PAGE_TITLE', 'Reviews of %s'), $this->product->title));
		}

	}

	/**
	 * The reviews in the visitor's language first, the others after them, each group newest first as it came. A
	 * review in another language gets languageLabel, the name of its language in the visitor's ("English" on an
	 * English page for a German review: "German"), '' otherwise. Counts and stars are over all of them.
	 *
	 * @param object[] $reviews
	 * @return object[]
	 */
	protected function sortByLanguage(array $reviews) {

		$visitorTag = KText::getLanguageTag();
		$own = array();
		$others = array();

		foreach ($reviews as $review) {
			$tag = (string) ($review->language_tag ?? '');
			if ($tag === '' || self::sameLanguage($tag, $visitorTag)) {
				$review->languageLabel = '';
				$own[] = $review;
			}
			else {
				$review->languageLabel = $this->getLanguageLabel($tag, $visitorTag);
				$others[] = $review;
			}
		}

		return array_merge($own, $others);
	}

	/**
	 * @param string $tagA
	 * @param string $tagB
	 * @return bool Whether two language tags are the same language (de-DE and de-AT are)
	 */
	protected static function sameLanguage($tagA, $tagB) {
		return strtolower(strtok(str_replace('_', '-', $tagA), '-')) === strtolower(strtok(str_replace('_', '-', $tagB), '-'));
	}

	/**
	 * @param string $tag        The review's language
	 * @param string $visitorTag The page's language
	 * @return string The language's name in the page's language, capitalised as a label
	 */
	protected function getLanguageLabel($tag, $visitorTag) {

		$label = '';
		if (class_exists('Locale')) {
			$label = (string) Locale::getDisplayLanguage(str_replace('-', '_', $tag), str_replace('-', '_', $visitorTag));
		}
		if ($label === '' || $label === $tag) {
			$language = KenedoLanguageHelper::getLanguageByTag($tag);
			$label = ($language && !empty($language->label)) ? $language->label : $tag;
		}

		return mb_strtoupper(mb_substr($label, 0, 1)).mb_substr($label, 1);
	}

	/**
	 * Number, average and bars. A review without a rating (the back office can store one) is not zero stars: it counts
	 * as a review only. Half stars of old reviews count for the bar above them.
	 */
	protected function prepareSummary() {

		$ratings = array();

		foreach ($this->reviews as $review) {
			if ((float) $review->rating > 0) {
				$ratings[] = (float) $review->rating;
			}
		}

		$this->count = count($this->reviews);
		$this->average = $ratings ? round(array_sum($ratings) / count($ratings), 1) : NULL;
		$this->bars = array();

		if (count($ratings) < self::MIN_RATINGS_FOR_BARS) {
			return;
		}

		$counts = array_count_values(array_map(function($rating) { return (int) max(1, min(5, round($rating))); }, $ratings));

		for ($stars = 5; $stars >= 1; $stars--) {
			$count = isset($counts[$stars]) ? $counts[$stars] : 0;
			$this->bars[] = array('stars' => $stars, 'count' => $count, 'percent' => round($count / count($ratings) * 100));
		}

	}

	/**
	 * @param int $productId
	 * @return ConfigboxViewReviews
	 */
	function setProductId($productId) {
		$this->productId = $productId;
		return $this;
	}

	/**
	 * Makes this the reviews section of the product page.
	 *
	 * @return ConfigboxViewReviews
	 */
	function setPartOfProductPage() {
		$this->isPartOfProductPage = true;
		return $this;
	}

}
