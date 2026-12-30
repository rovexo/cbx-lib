<?php

namespace Rovexo\CbxCore\Configurator\Views;

use CbSettings;
use ConfigboxOrderData;
use ConfigboxOrderPositionData;
use ConfigboxQuestion;
use ConfigboxQuestionUpload;
use KenedoPlatform;
use Rovexo\CbxCore\Configurator\Views\PositionView as ConfigboxViewPosition;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Mvc\View as KenedoView;
use Rovexo\CbxCore\Sales\Models\OrderRecordModel as ConfigboxModelOrderRecord;

use function getimagesize;
use function intval;
use function is_file;
use function min;
use function rawurlencode;
use function round;

#[LegacyName('ConfigboxViewPosition')]
class PositionView extends KenedoView {

	/** The short name: in addresses, permissions, template folders. It does not change with the name of the class. */
	public const SLUG = 'position';

	public $component = 'com_configbox';
	public $controllerName = '';

	/**
	 * @var int Position ID - needs setting before rendering
	 */
	public $positionId;

	/**
	 * @var ConfigboxOrderPositionData Order record position data
	 * @see ConfigboxModelOrderrecord::getOrderRecord
	 */
	public $position;

	/**
	 * @var ConfigboxOrderData
	 */
	public $order;

	/**
	 * @var string Tells what the position is rendered for ('emailNotification, 'popup', 'quotation', 'admin')
	 */
	public $displayPurpose;

	/**
	 * @var boolean Indicates if product and option SKUs should be displayed. Depends on setting 'sku_in_order_record'.
	 */
	public $showSkus;

	/**
	 * @var bool Whether the position shows its configuration code (frozen with it, when the product has one). Setting
	 * 'show_configuration_code'; always in the admin.
	 */
	public $showConfigurationCode;

	/**
	 * @var string In a mail: where the reader sees every selection, linked after "and 17 more
	 * selections" ('' = no link). See ConfigboxSelectionList.
	 */
	public $fullListUrl = '';

	/**
	 * @var string Complete URL to the position image
	 */
	public $positionImageSrc;

	/**
	 * @var int Pixel width of the position image (as it should be displayed).
	 */
	public $positionImageWidth;

	/**
	 * @var int Pixel height of the position image (as it should be displayed).
	 */
	public $positionImageHeight;

	/**
	 * @var string Tells where the position is used ('emailNotification', 'popup', 'quotation')
	 * @depecated Use setDisplayPurpose(') instead
	 */
	public $showIn;

	/**
	 * @var boolean Indicates if the view is used as part of the admin order view
	 * @depecated Use setDisplayPurpose('admin') instead
	 */
	public $inAdmin;

	/**
	 * @var ConfigboxOrderData
	 * @depecated Use order instead
	 */
	public $record;


	/**
	 * @return NULL
	 */
	function getDefaultModel() {
		return NULL;
	}

	function prepareTemplateVars() {

		$this->showSkus = $this->inAdmin || CbSettings::getInstance()->get('sku_in_order_record');
		$this->showConfigurationCode = $this->inAdmin || (CbSettings::getInstance()->get('show_configuration_code') == '1');

		foreach ($this->order->positions as $position) {
			if ($position->id == $this->positionId) {
				$this->position = $position;
			}
		}

		$positionImageDir = KenedoPlatform::p()->getDirDataCustomer().'/public/position_images';
		$positionImageUrl = KenedoPlatform::p()->getUrlDataCustomer().'/public/position_images';

		if ($this->position->product_image && is_file($positionImageDir.'/'.$this->position->product_image)) {

			$this->positionImageSrc = $positionImageUrl.'/'.$this->position->product_image;

			$dimensions = getimagesize($positionImageDir.'/'.$this->position->product_image);
			$width = $dimensions[0];
			$height = $dimensions[1];

			if ($this->showIn == 'quotation') {
				$maxWidth = 1000;
				$maxHeight = 300;
			}
			else {
				$maxWidth = 500;
				$maxHeight = 500;
			}

			if ($width > $maxWidth) {
				$ratio = $height / $width;
				$width = $maxWidth;
				$height = intval($width * $ratio);
			}

			if ($height > $maxHeight) {
				$ratio = $width / $height;
				$height = $maxHeight;
				$width = intval($height * $ratio);
			}

			$this->positionImageWidth = $width;
			$this->positionImageHeight = $height;

		}


		// In the admin's order view a line without a frozen picture (one ordered before pictures were
		// frozen, or a product without a visualization) shows the product's CURRENT picture instead -
		// the visualization base image, else the product image. Admin only: a customer-facing record
		// shows what was frozen and nothing else. A deleted product or a missing file shows nothing.
		if (empty($this->positionImageSrc) && $this->inAdmin && !empty($this->position->product_id)) {
			$this->setFallbackProductImage((int) $this->position->product_id);
		}

		// The template prints output_value as HTML - into the cart's order record, the admin's order
		// view, the mails and the quotation, slip and invoice PDFs. A line's output_value is what the
		// customer typed for a text question, so it is made HTML-safe here, once, for every template
		// (overrides included): escaped, unless the question type declares HTML output.
		//
		// The lines are COPIED first. The position object belongs to the order record, which is cached
		// for the request, and the same order is often rendered twice in one request (the mail and the
		// quotation PDF attached to it): escaping the shared object would escape it twice.
		//
		// A file upload becomes a link. Its address is built from the stored file name (only for a file
		// that is in the upload folder) - never taken from a `url` in the record - and the file
		// name is escaped.
		if (!empty($this->position->configuration)) {

			$this->position = clone $this->position;
			$configuration = array();

			foreach ($this->position->configuration as $key => $selection) {

				$selection = clone $selection;

				if ($selection->question_type == 'upload' && $selection->value) {
					/** @var ConfigboxQuestionUpload $uploadType */
					$uploadType = ConfigboxQuestion::getTypeClassName('upload');
					$url = $uploadType::getFileUrl($selection->value);
					$name = hsc($uploadType::cleanName((string) $selection->output_value));
					$selection->output_value = ($url !== null) ? '<a href="'.hsc($url).'" download>'.$name.'</a>' : $name;
				}
				else {
					$selection->output_value = ConfigboxQuestion::getOutputValueHtml($selection->question_type, $selection->output_value);
				}

				$configuration[$key] = $selection;
			}

			$this->position->configuration = $configuration;
		}

	}

	/**
	 * Sets positionImageSrc/-Width/-Height from the product's current visualization base image or
	 * product image, scaled to fit 500 x 500 like a frozen picture.
	 *
	 * @param int $productId
	 */
	protected function setFallbackProductImage($productId) {

		$db = KenedoPlatform::getDb();
		$db->setPreparedQuery("SELECT `visualization_base_image`, `prod_image` FROM `#__cbx_products` WHERE `id` = :id", array('id' => $productId));
		$product = $db->loadAssoc();
		if (!$product) {
			return;
		}

		$candidates = array(
			array('file' => $product['visualization_base_image'], 'dir' => KenedoPlatform::p()->getDirDataStore().'/public/vis_product_images', 'url' => KenedoPlatform::p()->getUrlDataStore().'/public/vis_product_images'),
			array('file' => $product['prod_image'], 'dir' => KenedoPlatform::p()->getDirDataStore().'/public/product_images', 'url' => KenedoPlatform::p()->getUrlDataStore().'/public/product_images'),
		);

		foreach ($candidates as $candidate) {
			if (empty($candidate['file']) || !is_file($candidate['dir'].'/'.$candidate['file'])) {
				continue;
			}
			$dimensions = @getimagesize($candidate['dir'].'/'.$candidate['file']);
			if (!$dimensions || !$dimensions[0] || !$dimensions[1]) {
				continue;
			}
			$scale = min(1, 500 / $dimensions[0], 500 / $dimensions[1]);
			$this->positionImageSrc = $candidate['url'].'/'.rawurlencode($candidate['file']);
			$this->positionImageWidth = (int) round($dimensions[0] * $scale);
			$this->positionImageHeight = (int) round($dimensions[1] * $scale);
			return;
		}
	}

	/**
	 * @param ConfigboxOrderData $order
	 * @return static
	 */
	function setOrder($order) {
		$this->order = $order;
		$this->record = $order;
		return $this;
	}

	/**
	 * @param int $id
	 * @return static
	 */
	function setPositionId($id) {
		$this->positionId = $id;
		return $this;
	}

	/**
	 * @param string $purpose
	 * @return static
	 */
	function setDisplayPurpose($purpose) {
		$this->displayPurpose = $purpose;

		// Legacy
		$this->showIn = $purpose;

		return $this;
	}

	/**
	 * @param bool $inAdmin
	 * @return static
	 */
	function setInAdmin($inAdmin) {
		$this->inAdmin = $inAdmin;
		return $this;
	}

	/**
	 * @param string $url Absolute URL of the page that lists every selection (for mails)
	 * @return static
	 */
	function setFullListUrl($url) {
		$this->fullListUrl = (string) $url;
		return $this;
	}

}