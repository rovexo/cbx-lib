<?php
defined('CB_VALID_ENTRY') or die();

/**
 * The generated image or 3D model beside the questions (visualization type `generated`), with the module
 * configbox/visualization keeping it up to date.
 *
 * The page never waits for the image: one that is kept already is in the markup, any other is asked for by the module
 * while the product image shows.
 *
 * @see ConfigboxVisualization
 */
class ConfigboxViewGeneratedvisualization extends KenedoView {

	public $component = 'com_configbox';
	public $controllerName = '';

	/** @var int Set it when you use the view as a sub view (setPositionId()) */
	public $cartPositionId;

	/** @var object The product's data */
	public $product;

	/** @var object ConfigboxVisualization::getForPosition() */
	public $picture;

	/** @var string The image to begin with: the generated one, or the product's */
	public $imageUrl = '';

	/** @var bool Whether $imageUrl shows the selections */
	public $isGenerated = false;

	function getViewCssClasses() {
		$classes = parent::getViewCssClasses();
		$classes[] = 'configbox-block';
		$classes[] = 'block-visualization';
		return $classes;
	}

	function getJsInitCallsOnce() {
		$calls = parent::getJsInitCallsOnce();
		$calls[] = 'configbox/visualization::initOnce';
		return $calls;
	}

	function getJsInitCallsEach() {
		$calls = parent::getJsInitCallsEach();
		$calls[] = 'configbox/visualization::initEach';
		return $calls;
	}

	function prepareTemplateVars() {

		if (empty($this->cartPositionId)) {
			$this->cartPositionId = ConfigboxConfiguration::getInstance()->getPositionId();
		}

		$productId = ConfigboxConfiguration::getInstance($this->cartPositionId)->getProductId();

		$this->product = KenedoModel::getModel('ConfigboxModelProduct')->getProduct($productId);
		$this->picture = ConfigboxVisualization::getForPosition($this->cartPositionId);
		$this->isGenerated = ($this->picture->imageUrl !== '');
		$this->imageUrl = $this->isGenerated ? $this->picture->imageUrl : (string) $this->product->prod_image_href;
	}

	/**
	 * @param int $cartPositionId
	 * @return $this
	 */
	function setPositionId($cartPositionId) {
		$this->cartPositionId = $cartPositionId;
		return $this;
	}

}
