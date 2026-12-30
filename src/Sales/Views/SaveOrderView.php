<?php

namespace Rovexo\CbxCore\Sales\Views;

use ConfigboxCommerce2Settings;
use ConfigboxSavedCarts;
use ConfigboxStepAddresses;
use ConfigboxUserHelper;
use KenedoPlatform;
use KRequest;
use Rovexo\CbxCore\Customer\Views\CustomerFormView as ConfigboxViewCustomerform;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Errors\ValidationException as KenedoValidationException;
use Rovexo\CbxCore\Framework\Http\Link as KLink;
use Rovexo\CbxCore\Framework\Mvc\Model as KenedoModel;
use Rovexo\CbxCore\Framework\Mvc\View as KenedoView;
use Rovexo\CbxCore\Framework\Texts\Text as KText;
use Rovexo\CbxCore\Sales\Models\RfqModel as ConfigboxModelRfq;
use Rovexo\CbxCore\Sales\Views\SaveOrderView as ConfigboxViewSaveorder;

use function array_values;
use function implode;
use function intval;
use function json_encode;

#[LegacyName('ConfigboxViewSaveorder')]
class SaveOrderView extends KenedoView {

	/** The short name: in addresses, permissions, template folders. It does not change with the name of the class. */
	public const SLUG = 'saveorder';

	public $component = 'com_configbox';
	public $controllerName = 'saveorder';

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
	 * @var bool $isSignedIn If the visitor is signed in. A guest gets "Already have an account? Sign in" in the dialog
	 *                       (tmpl/dialog_sign_in_prompt.php)
	 */
	public $isSignedIn = false;

	/**
	 * @var bool $saveAtOnce The dialog saves without showing the form: the visitor is signed in and their account has
	 *                       everything the customer group's Save cart form asks for. The form is in the dialog anyway,
	 *                       hidden, for what the server may still refuse.
	 * @see ConfigboxViewSaveorder::prepareDialog()
	 */
	public $saveAtOnce = false;

	/**
	 * @var bool $isDialog If the view renders the dialog (prepareDialog()), not the page
	 */
	public $isDialog = false;

	/**
	 * @var string $dialogStylesheetsJson The dialog's stylesheets, loaded before it shows (tmpl/dialog.php, data-stylesheets)
	 */
	public $dialogStylesheetsJson = '[]';

	/**
	 * @var string $urlAccount Where a saved cart is found again: the tab "Saved carts", with Commerce off the account page (ConfigboxSavedCarts)
	 */
	public $urlAccount;

	/** @var bool $savedCartsHaveTab Whether that is the tab "Saved carts" (Commerce on), not the account page's orders */
	public $savedCartsHaveTab = false;

	/**
	 * @return ConfigboxModelRfq $model
	 */
	public function getDefaultModel() {
		return NULL;
	}

	function getStyleSheetUrls() {
		$urls = parent::getStyleSheetUrls();
		$urls[] = KenedoPlatform::p()->getUrlAssets().'/css/storefront.css';
		$urls[] = KenedoPlatform::p()->getUrlAssets().'/css/checkout.css';
		// A guest can sign in inside the dialog: the store's sign-in card
		if ($this->isDialog && $this->isSignedIn == false) {
			$urls[] = KenedoPlatform::p()->getUrlAssets().'/css/login.css';
		}
		return $urls;
	}

	function getJsInitCallsOnce() {

		$calls = parent::getJsInitCallsOnce();
		$calls[] = 'configbox/saveorder::initSaveOrderPage';

		return $calls;
	}

	function prepareTemplateVars() {

		$this->customerFormHtml = $this->getCustomerFormHtml(NULL);

		$this->cartId = KRequest::getInt('cart_id');
		$this->urlCart = KLink::getRoute('index.php?option=com_configbox&view=cart&cart_id='.$this->cartId);
		$this->urlAccount = KLink::getRoute(ConfigboxSavedCarts::getListLink(), false);
		$this->savedCartsHaveTab = ConfigboxCommerce2Settings::isEnabled();
		$this->isSignedIn = KenedoPlatform::p()->isLoggedIn();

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

		ConfigboxStepAddresses::describePage(KText::_('Save Cart'));

	}

	/**
	 * The dialog "Save your cart" over the cart (tmpl/dialog.php), rendered for ConfigboxControllerSaveorder::getSaveDialog().
	 * The same data as the page, plus whether the dialog can save at once.
	 *
	 * @param int $cartId
	 * @return $this
	 */
	public function prepareDialog($cartId) {

		$this->isDialog = true;
		$this->cartId = (int) $cartId;
		$this->urlCart = KLink::getRoute('index.php?option=com_configbox&view=cart&cart_id='.$this->cartId, false);
		$this->urlAccount = KLink::getRoute(ConfigboxSavedCarts::getListLink(), false);
		$this->savedCartsHaveTab = ConfigboxCommerce2Settings::isEnabled();
		$this->isSignedIn = KenedoPlatform::p()->isLoggedIn();
		$this->saveAtOnce = ($this->isSignedIn && $this->hasCompleteCustomerData());

		// The dialog asks a guest to sign in itself, in the same dialog (tmpl/dialog_sign_in_prompt.php)
		$this->customerFormHtml = $this->getCustomerFormHtml(false);
		$this->dialogStylesheetsJson = json_encode(array_values($this->getOptimizedStylesheetUrls()), JSON_UNESCAPED_SLASHES);
		return $this;
	}

	/**
	 * @param bool|null $useLoginForm NULL: as the store's setting says (show_recurring_login_cart)
	 * @return string The customer form of the form type saveorder
	 */
	protected function getCustomerFormHtml($useLoginForm) {

		$view = KenedoView::getView('ConfigboxViewCustomerform');
		$view->setFormType('saveorder');

		if ($useLoginForm !== NULL) {
			$view->setUseLoginForm($useLoginForm);
		}

		$view->prepareTemplateVars();

		return $view->getViewOutput();
	}

	/**
	 * @return bool If the customer's stored data has everything the Save cart form asks for (the customer fields'
	 *              "required" for Save Order, the same check saveOrder runs on the form)
	 */
	protected function hasCompleteCustomerData() {

		$customer = ConfigboxUserHelper::getUser(NULL, NULL, false);

		if (empty($customer) || empty($customer->id)) {
			return false;
		}

		// Checked on a copy: the helper keeps the record for the rest of the request
		$customer = clone $customer;

		$model = KenedoModel::getModel('ConfigboxModelCustomers');
		$model->addStorePropertyValues($customer);

		try {
			$model->validateData($customer, 'saveorder');
		}
		catch (KenedoValidationException $e) {
			return false;
		}

		return true;
	}

}
