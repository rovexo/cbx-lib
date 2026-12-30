<?php

namespace Rovexo\CbxCore\Store\Views;

use ConfigboxCountryHelper;
use ConfigboxImageResizer;
use ConfigboxMailHelper;
use ConfigboxStoreHelper;
use KenedoPlatform;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Mvc\View as KenedoView;
use Rovexo\CbxCore\Store\Models\ShopDataModel as ConfigboxModelShopData;
use Rovexo\CbxCore\Store\Views\EmailTemplateView as ConfigboxViewEmailtemplate;

use function intval;
use function is_file;

#[LegacyName('ConfigboxViewEmailtemplate')]
class EmailTemplateView extends KenedoView {

	/** The short name: in addresses, permissions, template folders. It does not change with the name of the class. */
	public const SLUG = 'emailtemplate';

	public $component = 'com_configbox';
	public $controllerName = '';

	/**
	 * @var bool Indicates if the shop logo should be shown or not. Depends on if a logo was uploaded at "Store Information"
	 */
	public $useShopLogo;

	/**
	 * @var int The px width of the logo as it should be displayed (is not the actual image dimension)
	 */
	public $shopLogoWidth;

	/**
	 * @var int The px height of the logo as it should be displayed (is not the actual image dimension)
	 */
	public $shopLogoHeight;

	/**
	 * @var string Complete URL to the shop logo image
	 */
	public $shopLogoUrl;

	/**
	 * @var string HTML for the email content (excluding the decorative wrapper)
	 */
	public $emailContent;

	/**
	 * @var object Store information (see backend: Store information)
	 * @see ConfigboxModelShopData::getShopdata
	 */
	public $shopData;

	/**
	 * @var string $shopCountryName Country name of the shop data's country ID
	 */
	public $shopCountryName;

	/**
	 * @var string $shopStateName State name of the shop data's state ID
	 */
	public $shopStateName;

	/**
	 * @var string[]|null Which of the store's legal pages the footer links (terms, privacy, withdrawal); null: every one
	 *                    it has. A business order's mails pass terms and privacy only - there is no right of withdrawal
	 *                    (ConfigboxMailHelper::frame(), ConfigboxCommerce2OrderMail::compose()).
	 */
	public $legalLinkKeys = null;

	/**
	 * @return NULL
	 */
	function getDefaultModel() {
		return NULL;
	}

	function prepareTemplateVars() {
			
		$this->shopData = ConfigboxStoreHelper::getStoreRecord();

		$this->shopCountryName = ConfigboxCountryHelper::getCountryName($this->shopData->country_id);
		$this->shopStateName = ConfigboxCountryHelper::getStateName($this->shopData->state_id);

		// The box the logo is fitted into, in CSS pixels. Upload it at two or three times that size so
		// it stays sharp on high-density screens - it is shown at the fitted size.
		$maxWidth = 240;
		$maxHeight = 48;
		
		$filePath = KenedoPlatform::p()->getDirDataStore().'/public/shoplogos/'. $this->shopData->shoplogo;

		if (is_file($filePath)) {

			$this->useShopLogo = true;
			$this->shopLogoUrl = KenedoPlatform::p()->getUrlDataStore().'/public/shoplogos/'. $this->shopData->shoplogo;
				
			$image = new ConfigboxImageResizer($filePath);
				
			if ($image->width > $maxWidth || $image->height > $maxHeight) {
				$dimensions = $image->getDimensions($maxWidth, $maxHeight, 'containment');
				$this->shopLogoWidth = intval($dimensions['optimalWidth']);
				$this->shopLogoHeight = intval($dimensions['optimalHeight']);
			}
			else {
				$this->shopLogoWidth = $image->width;
				$this->shopLogoHeight = $image->height;
			}
				
		}
		else {
			$this->useShopLogo = false;
		}
		
	}

	/**
	 * The mail, with every relative address in it made absolute - the logo and whatever pictures or
	 * links the content carries (see ConfigboxMailHelper::makeUrlsAbsolute()).
	 *
	 * @param string|null $template
	 * @return string
	 */
	function getViewOutput($template = NULL) {
		return ConfigboxMailHelper::makeUrlsAbsolute(parent::getViewOutput($template));
	}

	/**
	 * @param string $emailContent
	 * @return $this
	 */
	function setEmailContent($emailContent) {
		$this->emailContent = $emailContent;
		return $this;
	}
	
}