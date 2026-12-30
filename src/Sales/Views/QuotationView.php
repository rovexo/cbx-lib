<?php

namespace Rovexo\CbxCore\Sales\Views;

use ConfigboxCountryHelper;
use ConfigboxImageResizer;
use ConfigboxOrderData;
use ConfigboxPdfPage;
use ConfigboxStoreHelper;
use KenedoPlatform;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Mvc\Model as KenedoModel;
use Rovexo\CbxCore\Framework\Mvc\View as KenedoView;
use Rovexo\CbxCore\Sales\Models\OrderRecordModel as ConfigboxModelOrderRecord;
use Rovexo\CbxCore\Sales\Views\PdfDocumentView as ConfigboxViewPdfdocument;
use Rovexo\CbxCore\Sales\Views\QuotationView as ConfigboxViewQuotation;
use Rovexo\CbxCore\Sales\Views\RecordView as ConfigboxViewRecord;

use function intval;
use function is_file;

#[LegacyName('ConfigboxViewQuotation')]
class QuotationView extends KenedoView {

	/** The short name: in addresses, permissions, template folders. It does not change with the name of the class. */
	public const SLUG = 'quotation';

	public $component = 'com_configbox';
	public $controllerName = '';

	/**
	 * @var ConfigboxPdfPage|null $pdfPage The page the 'header_footer' template is drawing on - set only
	 * while it draws, see ConfigboxDomPdfHelper::addPageDecoration()
	 */
	public $pdfPage;

	/**
	 * @var string When the quotation was issued (UTC 'Y-m-d H:i:s'), the date it prints - set by
	 * ConfigboxModelQuotation::createQuotation(), which stores the same time as the record's created_on.
	 * Empty: now (previews).
	 */
	public $issuedOn = '';

	/**
	 * @var string Complete URL to the default CSS file (there is a separate CSS file for quote PDFs)
	 */
	public $hrefCssSystem;

	/**
	 * @var string Complete URL to the custom CSS file.
	 */
	public $hrefCssCustom;

	/**
	 * @var boolean Indicates if the shop logo should be displayed (depends on if one is uploaded in shop data)
	 */
	public $useShopLogo;

	/**
	 * @var int Pixel height of the logo as it should appear.
	 */
	public $shopLogoHeight;

	/**
	 * @var int Pixel width of the logo as it should appear.
	 */
	public $shopLogoWidth;

	/**
	 * @var string Complete URL to the shop logo.
	 */
	public $shopLogoUrl;

	/**
	 * @var object $shopData Object holding all store information
	 */
	public $shopData;

	/**
	 * @var ConfigboxViewPdfdocument What every store PDF shares: the styles and the letterhead
	 */
	public $pdfDocument;

	/**
	 * @var string $shopCountryName Country name of the shop data's country ID
	 */
	public $shopCountryName;

	/**
	 * @var string $shopStateName State name of the shop data's state ID
	 */
	public $shopStateName;

	/**
	 * @var int $orderId ID of the order record used in the quote - NEEDS TO BE SET BEFORE CALLING DISPLAY()
	 */
	public $orderId;

	/**
	 * @var ConfigboxOrderData $orderRecord Order record holding everything about the order
	 * @see ConfigboxModelOrderrecord::getOrderRecord
	 */
	public $orderRecord;

	/**
	 * @var string $orderRecordHtml HTML with the info about all positions of the order record
	 * @see ConfigboxViewRecord
	 */
	public $orderRecordHtml;

	/**
	 * @return NULL
	 */
	function getDefaultModel() {
		return NULL;
	}

	function prepareTemplateVars() {

		// Order ID must be set before using this view
		$orderId = $this->orderId;
		
		$orderModel = KenedoModel::getModel('ConfigboxModelOrderrecord');
		$orderModel->unsetOrderRecord($orderId);
		$this->orderRecord = $orderModel->getOrderRecord($orderId);

		if (!$this->orderRecord) {
			return;
		}

		$this->shopData = ConfigboxStoreHelper::getStoreRecord($this->orderRecord->store_id);
		$this->pdfDocument = KenedoView::getView('ConfigboxViewPdfdocument')->setStore($this->orderRecord->store_id);

		$this->shopCountryName = ConfigboxCountryHelper::getCountryName($this->shopData->country_id);
		$this->shopStateName = ConfigboxCountryHelper::getStateName($this->shopData->state_id);

		$this->hrefCssSystem = KenedoPlatform::p()->getDirAssets().'/css/pdf-quotation.css';
		$this->hrefCssCustom = KenedoPlatform::p()->getDirCustomizationAssets().'/css/custom.css';

		$this->useShopLogo = false;
		$this->shopLogoWidth = 0;
		$this->shopLogoHeight = 0;

		$filePath = KenedoPlatform::p()->getDirDataStore().'/public/shoplogos/'. $this->shopData->shoplogo;

		if (is_file($filePath)) {

			$this->useShopLogo = true;
			$this->shopLogoUrl = $filePath;

			$image = new ConfigboxImageResizer($filePath);

			$maxWidth = 1000;
			$maxHeight = 60;

			if ($image->width > $maxWidth || $image->height > $maxHeight) {
				$dimensions = $image->getDimensions($maxWidth, $maxHeight, 'containment');
				$this->shopLogoWidth = intval($dimensions['optimalWidth']);
				$this->shopLogoHeight = intval($dimensions['optimalHeight']);
			}
			else {
				// A logo that fits is drawn at its own size (it used to be drawn with no size at all)
				$this->shopLogoWidth = intval($image->width);
				$this->shopLogoHeight = intval($image->height);
			}

		}

	}
}