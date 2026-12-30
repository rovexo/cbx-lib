<?php

namespace Rovexo\CbxCore\Store\Views;

use ConfigboxProductData;
use ConfigboxUserHelper;
use ConfigboxViewHelper;
use KenedoPlatform;
use KRequest;
use KSession;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Errors\NotFoundException as KenedoNotFoundException;
use Rovexo\CbxCore\Framework\Http\Link as KLink;
use Rovexo\CbxCore\Framework\Mvc\Model as KenedoModel;
use Rovexo\CbxCore\Framework\Mvc\View as KenedoView;
use Rovexo\CbxCore\Framework\Properties\Property as KenedoProperty;
use Rovexo\CbxCore\Framework\Texts\Text as KText;
use Rovexo\CbxCore\Store\Models\ReviewsModel as ConfigboxModelReviews;
use Rovexo\CbxCore\Store\Views\ReviewFormView as ConfigboxViewReviewform;

use function array_filter;
use function count;
use function trim;

#[LegacyName('ConfigboxViewReviewform')]
class ReviewFormView extends KenedoView {

	/** The short name: in addresses, permissions, template folders. It does not change with the name of the class. */
	public const SLUG = 'reviewform';

	public $component = 'com_configbox';
	public $controllerName = 'reviewform';

	/**
	 * @var int
	 */
	public $productId;

	/**
	 * @var ConfigboxProductData Product data
	 */
	public $product;

	/**
	 * @var string Name of the user (if user data contains anything yet)
	 */
	public $name = '';

	/**
	 * @var string What was typed into a form that came back refused
	 */
	public $comment = '';

	/**
	 * @var int The stars chosen in that form, 0 for none
	 */
	public $rating = 0;

	/**
	 * @var bool Whether the form was sent without JavaScript and refused: it opens with what was typed
	 */
	public $wasRefused = false;

	/**
	 * @var string[] The word for each number of stars, 1 to 5
	 */
	public $ratingWords = array();

	/**
	 * @var string Where the form goes when it is sent without JavaScript
	 */
	public $formAction = '';

	/**
	 * @var object[] A store's own fields to ask for (ConfigboxModelReviews::getReviewFormProperties()), each with name,
	 *      label, hint, value, isRequired, maxLength, control (text, textarea, select or checkbox), choices (stored value
	 *      => text) and property (the KenedoProperty)
	 */
	public $ownFields = array();

	/**
	 * @var object The one of them that the template 'field' renders
	 */
	public $field;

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
		if (array_filter($this->ownFields, array($this, 'isLongSelect'))) {
			$urls[] = KenedoPlatform::p()->getUrlAssets().'/kenedo/external/tom-select-2.6.2/css/tom-select.bootstrap5.css';
		}
		return $urls;
	}

	function getJsInitCallsOnce() {
		$calls = parent::getJsInitCallsOnce();
		$calls[] = 'configbox/reviews::initReviewForm';
		return $calls;
	}

	function getJsInitCallsEach() {
		$calls = parent::getJsInitCallsEach();
		$calls[] = 'configbox/reviews::initReviewFormEach';
		return $calls;
	}

	function prepareTemplateVars() {

		if (empty($this->productId)) {
			$this->productId = KRequest::getInt('product_id');
		}

		if (empty($this->productId)) {
			throw new KenedoNotFoundException('No product was named to review.', 404);
		}

		$this->product = KenedoModel::getModel('ConfigboxModelProduct')->getProduct($this->productId);

		$this->formAction = KLink::getRoute('index.php?option=com_configbox&controller=reviews&task=storeReview', false);

		$this->ratingWords = array(
			1 => KText::_('REVIEW_RATING_1', 'Poor'),
			2 => KText::_('REVIEW_RATING_2', 'Fair'),
			3 => KText::_('REVIEW_RATING_3', 'OK'),
			4 => KText::_('REVIEW_RATING_4', 'Good'),
			5 => KText::_('REVIEW_RATING_5', 'Excellent'),
		);

		foreach ($this->getDefaultModel()->getReviewFormProperties() as $name => $property) {
			$this->ownFields[$name] = $this->getFieldOf($property);
		}

		// Nothing of one visitor on a page others get from a cache
		if (ConfigboxViewHelper::pageIsSharedByCache()) {
			return;
		}

		$user = ConfigboxUserHelper::getUser();
		$this->name = trim($user->billing_first_name.' '.$user->billing_last_name);

		$draft = KSession::get(ConfigboxModelReviews::DRAFT_KEY);

		if ($draft && $draft['productId'] == $this->productId) {
			$this->name = $draft['name'];
			$this->comment = $draft['comment'];
			$this->rating = $draft['rating'];
			$this->wasRefused = true;
			foreach ($this->ownFields as $name => $field) {
				$field->value = isset($draft['review']->$name) ? (string) $draft['review']->$name : '';
			}
			KSession::delete(ConfigboxModelReviews::DRAFT_KEY);
		}

	}

	/**
	 * @param KenedoProperty $property
	 * @return object See $ownFields
	 */
	protected function getFieldOf(KenedoProperty $property) {

		$options = (array) $property->getPropertyDefinition('optionTags', array());
		$choices = $property->getValueSet();

		if ($property->getType() === 'boolean') {
			$control = 'checkbox';
		}
		elseif ($choices) {
			$control = 'select';
		}
		else {
			$control = isset($options['USE_TEXTAREA']) ? 'textarea' : 'text';
		}

		return (object) array(
			'name' => $property->propertyName,
			'label' => $property->getPropertyDefinition('label', $property->propertyName),
			'hint' => $property->getPropertyDefinition('tooltip', ''),
			'value' => (string) $property->getPropertyDefinition('default', ''),
			'isRequired' => $property->isRequired(),
			'maxLength' => $this->getDefaultModel()->getMaxLength($property->propertyName),
			'control' => $control,
			'choices' => $choices,
			'property' => $property,
		);

	}

	/**
	 * @param object $field
	 * @return bool Whether the select has so many choices that it is made searchable
	 */
	function isLongSelect($field) {
		return $field->control === 'select' && count($field->choices) > 10;
	}

	/**
	 * @param int $productId
	 * @return ConfigboxViewReviewform
	 */
	function setProductId($productId) {
		$this->productId = $productId;
		return $this;
	}
	
}