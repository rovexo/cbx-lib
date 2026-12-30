<?php

namespace Rovexo\CbxCore\Sales\Views;

use ConfigboxStepAddresses;
use ConfigboxTracking;
use KenedoPlatform;
use KRequest;
use Rovexo\CbxCore\Customer\Views\CustomerFormView as ConfigboxViewCustomerform;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Http\Link as KLink;
use Rovexo\CbxCore\Framework\Mvc\Model as KenedoModel;
use Rovexo\CbxCore\Framework\Mvc\View as KenedoView;
use Rovexo\CbxCore\Framework\Texts\Text as KText;
use Rovexo\CbxCore\Sales\Models\RfqModel as ConfigboxModelRfq;
use Rovexo\CbxCore\Sales\Views\RfqView as ConfigboxViewRfq;

use function implode;
use function intval;

#[LegacyName('ConfigboxViewRfq')]
class RfqView extends KenedoView {

	/** The short name: in addresses, permissions, template folders. It does not change with the name of the class. */
	public const SLUG = 'rfq';

	public $component = 'com_configbox';
	public $controllerName = 'rfq';

	/**
	 * @var string HTML attributes for the view (contains URLs for loading various sub views)
	 */
	public $viewAttributes;

	/**
	 * @var string $customerFormHtml
	 * @see ConfigboxViewCustomerform
	 */
	public $customerFormHtml;

	/**
	 * @var int $cartId Cart ID to make a quote from
	 */
	public $cartId;

	/**
	 * @var string $urlCart URL to the cart page
	 */
	public $urlCart;

	/**
	 * @var string $trackingCode You can make a template override 'tracking_code' for this view to have tracking code.
	 */
	public $trackingCode;

	/**
	 * @return ConfigboxModelRfq $model
	 */
	public function getDefaultModel() {
		return KenedoModel::getModel('ConfigboxModelRfq');
	}

	function getStyleSheetUrls() {
		$urls = parent::getStyleSheetUrls();
		$urls[] = KenedoPlatform::p()->getUrlAssets().'/css/storefront.css';
		$urls[] = KenedoPlatform::p()->getUrlAssets().'/css/checkout.css';
		return $urls;
	}

	function getTrackingData() {
		$cart = $this->cartId ? KenedoModel::getModel('ConfigboxModelCart')->getCartDetails((int) $this->cartId) : null;
		if (!$cart || empty($cart->positions)) {
			return array();
		}
		return array('events' => array(array('name' => 'quote_request_start', 'params' => ConfigboxTracking::getCartParams($cart), 'once' => 'quote_request_start-cart-'.(int) $this->cartId)));
	}

	function getJsInitCallsOnce() {

		$calls = parent::getJsInitCallsOnce();
		$calls[] = 'configbox/rfq::initRfqPage';

		return $calls;
	}

	function prepareTemplateVars() {

		$view = KenedoView::getView('ConfigboxViewCustomerform');
		$view->setFormType('quotation');
		$view->prepareTemplateVars();
		$this->customerFormHtml = $view->getViewOutput();

		$this->cartId = KRequest::getInt('cart_id');
		$this->urlCart = KLink::getRoute('index.php?option=com_configbox&view=cart&cart_id='.$this->cartId);

		// Get tracking code (comes from overridden templates, empty otherwise)
		$this->trackingCode = $this->getViewOutput('tracking_code');

		$attributes = array(
			'data-cart-id' => intval($this->cartId),
		);

		$viewAttributes = array();
		foreach ($attributes as $key=>$value) {
			$viewAttributes[] = $key . '="'.hsc($value).'"';
		}

		$this->viewAttributes = implode(' ', $viewAttributes);

		ConfigboxStepAddresses::describePage(KText::_('Get a quotation'));

	}


}