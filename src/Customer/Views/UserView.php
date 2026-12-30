<?php

namespace Rovexo\CbxCore\Customer\Views;

use ConfigboxAccountSecurity;
use ConfigboxApiActivityHelper;
use ConfigboxFormIssuesHelper;
use ConfigboxLoginHelper;
use ConfigboxUserData;
use ConfigboxUserHelper;
use InterfaceKenedoPlatform;
use KenedoPlatform;
use KRequest;
use Rovexo\CbxCore\Agents\Views\AccountAgentActivityView as ConfigboxViewAccountagentactivity;
use Rovexo\CbxCore\Customer\Views\CustomerFormView as ConfigboxViewCustomerform;
use Rovexo\CbxCore\Customer\Views\UserView as ConfigboxViewUser;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Http\Link as KLink;
use Rovexo\CbxCore\Framework\Mvc\Model as KenedoModel;
use Rovexo\CbxCore\Framework\Mvc\View as KenedoView;
use Rovexo\CbxCore\Framework\Texts\Text as KText;
use Rovexo\CbxCore\Sales\Models\OrderRecordModel as ConfigboxModelOrderRecord;

use function implode;
use function in_array;

#[LegacyName('ConfigboxViewUser')]
class UserView extends KenedoView {

	/** The short name: in addresses, permissions, template folders. It does not change with the name of the class. */
	public const SLUG = 'user';

	/** The browser's title is the page's (KenedoView::display()). */
	public $setsDocumentTitle = true;

	/** The heading of each layout: sign in, registering, the account page, its address form. */
	function getPageTitle() {
		switch (KRequest::getKeyword('layout')) {
			case 'login':
				return KText::_('LOGIN_TITLE', 'Sign in');
			case 'register':
				return KText::_('Register');
			case 'editprofile':
				return KText::_('Your delivery and billing information');
			default:
				return KText::_('Your account');
		}
	}

	public $component = 'com_configbox';
	public $controllerName = 'user';

	/**
	 * @var string HTML attributes for the view (contains URLs for loading various sub views)
	 */
	public $viewAttributes;

	/**
	 * @var ConfigboxUserData Customer data record
	 * @see ConfigboxUserHelper::getUser
	 */
	public $customer;

	/**
	 * @var object[] Order records that belong to the current user
	 * @see ConfigboxModelOrderrecord::getOrderrecord
	 */
	public $orderRecords;

	/**
	 * @var boolean Indicates if the current user has a temporary account (hasn't been registered yet)
	 */
	public $isTemporaryAccount;

	/** @var object[] The customer's connected AI assistants (their API tokens), newest first. */
	public $apiConnections = array();

	/** @var string The customer's own agent activity, rendered (ConfigboxViewAccountagentactivity); empty for a visitor */
	public $apiActivity = '';

	/** @var string Where the "turn off" button posts. */
	public $urlRevokeToken = '';

	/**
	 * @var boolean True when a registered customer is signed in. A visitor always has a ConfigBox
	 * user record (a temporary one is created on sight), so "has an account" is not the same thing.
	 */
	public $isLoggedIn;

	/**
	 * @var string "Signed in as <name>" with Log out (ConfigboxUserHelper::getSignedInBarHtml()) - the sign-in
	 * page shows it to somebody who is signed in already. Empty for everybody else.
	 */
	public $signedInBarHtml = '';

	/**
	 * @var string The URL of the page currently being displayed.
	 *
	 * Forms in this view post here instead of to a routed URL. A routed URL resolves to whichever
	 * menu item the platform picked for this view, and that menu item may be restricted to logged-in
	 * users — which makes the login form post to a page a guest is not allowed to open. The platform
	 * then answers with its own login screen, so a login that actually succeeded looks like it
	 * failed. The page the visitor is looking at is reachable by definition.
	 */
	public $urlSelf;

	/**
	 * @var string $customerFormHtml
	 * @see ConfigboxViewCustomerform
	 */
	public $customerFormHtml;

	/**
	 * @var string $urlCustomerAccount SEF-URL to customer account page
	 */
	public $urlCustomerAccount;

	/**
	 * @var string SEF URL to customer edit form
	 */
	public $urlEditForm;

	/**
	 * @var string $urlPasswordReset The URL comes from the platform method
	 * @see InterfaceKenedoPlatform::getPasswordResetLink
	 */
	public $urlPasswordReset;


	/** @var bool Whether the sign-in form is rendered for the modal (no page heading, a close button) */
	public $loginInModal = false;

	/** @var string The start of the ids in the part 'loginhelp' */
	public $loginHelpIdPrefix = 'configbox_';

	/** @var string The id of the form the fields of the part 'loginhelp' belong to, where the part stands in another form; '' for a form of its own */
	public $loginHelpFormId = '';


	/** @var string Where to go after signing in - an address of this site, '' for the default */
	public $loginReturnUrl = '';

	/** @var string Where loginUser is posted */
	public $urlLoginTask = '';

	/** @var string Where "Forgot your password?" leads ('' = ConfigBox's own code-by-e-mail panel) */
	public $urlPasswordResetPage = '';

	/** @var bool Whether "Keep me signed in" is offered */
	public $offerRemember = false;

	/** @var array[] Ways to an account (ConfigboxLoginHelper::getRegisterLinks()) */
	public $registerLinks = array();

	/** @var array[] Where a signed-in customer can go (ConfigboxLoginHelper::getAreaLinks()) */
	public $areaLinks = array();

	/** @var string The signed-in customer's name */
	public $signedInName = '';

	/** @var string The data-msg-* attributes of the form (ConfigboxFormIssuesHelper) */
	public $loginFormAttributes = '';

	/** @var bool Whether "Sign in with a passkey" is offered (the platform has passkeys) */
	public $offerPasskeySignIn = false;

	/** @var string Which address the part account_address shows: 'billing' or 'shipping' */
	public $accountAddressKind = 'billing';

	/**
	 * @return NULL
	 */
	function getDefaultModel() {
		return NULL;
	}

	function getStyleSheetUrls() {
		$urls = parent::getStyleSheetUrls();
		$urls[] = KenedoPlatform::p()->getUrlAssets().'/kenedo/external/tom-select-2.6.2/css/tom-select.bootstrap5.css';
		// Every page of the view is in the storefront design: sign-in, registering, the account page and its
		// address form. storefront.css also makes the view follow the store's colour scheme.
		$urls[] = KenedoPlatform::p()->getUrlAssets().'/css/storefront.css';
		$urls[] = KenedoPlatform::p()->getUrlAssets().'/css/login.css';
		return $urls;
	}

	/**
	 * "I have none of these any more" (part 'loginhelp') for a sign-in that stands elsewhere, as in "Your details".
	 *
	 * @param string $idPrefix
	 * @param string $formId The form its fields belong to; '' for a form of its own
	 * @return string HTML
	 */
	function getLoginHelpHtml($idPrefix, $formId = '') {
		$this->loginHelpIdPrefix = $idPrefix;
		$this->loginHelpFormId = $formId;
		return $this->getViewOutput('loginhelp');
	}

	/**
	 * What the sign-in form needs (views/user/tmpl/loginform.php) - on the sign-in page and in the
	 * sign-in modal. Kept apart from prepareTemplateVars(), which loads the whole account page.
	 *
	 * @param string $returnUrl Where to go after signing in (checked: only addresses of this site)
	 * @param bool $inModal
	 */
	function prepareLoginForm($returnUrl, $inModal) {

		$this->loginInModal = (bool) $inModal;
		$this->loginReturnUrl = ConfigboxLoginHelper::toSafeReturnUrl($returnUrl);
		$this->urlLoginTask = KLink::getRoute('index.php?option=com_configbox&controller=user&task=loginUser&output_mode=view_only', false);
		$this->offerRemember = ConfigboxLoginHelper::supportsRememberedLogin();
		$this->offerPasskeySignIn = ConfigboxAccountSecurity::supportsPasskeys();
		$this->isLoggedIn = ConfigboxUserHelper::isSignedInCustomer();
		$this->registerLinks = $this->isLoggedIn ? array() : ConfigboxLoginHelper::getRegisterLinks();
		$this->areaLinks = $this->isLoggedIn ? ConfigboxLoginHelper::getAreaLinks() : array();
		$this->signedInName = $this->isLoggedIn ? ConfigboxLoginHelper::getSignedInName() : '';
		$this->signedInBarHtml = $this->isLoggedIn ? ConfigboxUserHelper::getSignedInBarHtml() : '';
		$this->loginFormAttributes = ConfigboxFormIssuesHelper::getFormAttributes(array(
			'required' => KText::_('LOGIN_FIELD_REQUIRED', 'Fill in this field.'),
			'email' => KText::_('LOGIN_EMAIL_INVALID', 'That e-mail address does not look right.'),
		));

	}


	function getJsInitCallsOnce() {

		$calls = parent::getJsInitCallsOnce();
		$calls[] = 'configbox/user::initUserPage';
		$calls[] = 'configbox/signout::initSignOut';
		$calls[] = 'configbox/loginForm::initLoginForms';

		return $calls;
	}

	function prepareTemplateVars() {

		if (ConfigboxUserHelper::getUserId() == 0) {
			$userId = ConfigboxUserHelper::createNewUser();
			ConfigboxUserHelper::setUserId($userId);
		}

		$view = KenedoView::getView('ConfigboxViewCustomerform');
		$view->setFormType('profile');
		$view->prepareTemplateVars();
		$this->customerFormHtml = $view->getViewOutput('default');

		$this->urlCustomerAccount = KLink::getRoute('index.php?option=com_configbox&view=user');
		$this->urlEditForm = KLink::getRoute('index.php?view=user&layout=editprofile', true);

		$customer = ConfigboxUserHelper::getUser();
		$this->customer = $customer;
		$this->isTemporaryAccount = (empty($customer->id) || $customer->is_temporary == 1);
		// Signed in for the host AND for ConfigBox - the same answer the host's own account control
		// and the areas give.
		$this->isLoggedIn = ConfigboxUserHelper::isSignedInCustomer();

		// "Signed in as <name>" with Log out, for the page that says the visitor is signed in already.
		$this->signedInBarHtml = ($this->isLoggedIn) ? ConfigboxUserHelper::getSignedInBarHtml() : '';

		$this->urlSelf = (!empty($_SERVER['REQUEST_URI'])) ? $_SERVER['REQUEST_URI'] : $this->urlCustomerAccount;

		$orderModel  	= KenedoModel::getModel('ConfigboxModelOrderrecord');
		$ordersModel  	= KenedoModel::getModel('ConfigboxModelOrders');

		$orderRecords = $ordersModel->getUserOrders();
		$orderStatuses = $orderModel->getOrderStatuses();

		$orderPageStatuses = array(2,3,4,5,6,7,11,13,14);
		
		foreach ($orderRecords as $orderRecord) {
			$orderRecord->statusString = $orderStatuses[$orderRecord->status]->title;
			$orderRecord->toUserOrders = (in_array($orderRecord->status,$orderPageStatuses));
		}

		$this->orderRecords = $orderRecords;

		// Connected AI assistants and what they have been doing. Only for a real, signed-in customer:
		// a guest has a temporary user that owns no tokens, and rendering an empty "connected apps"
		// panel to someone who cannot have any is just noise.
		$this->apiConnections = array();
		$this->apiActivity    = '';

		$currentUser = ConfigboxUserHelper::getUser();

		if ($currentUser && (int) $currentUser->is_temporary === 0) {
			$customerId = (int) ConfigboxUserHelper::getUserId();
			$this->apiConnections = ConfigboxApiActivityHelper::getConnectionsForCustomer($customerId);
			// What they did: the customer's own part of the agent activity log, as a block.
			$this->apiActivity    = ConfigboxViewAccountagentactivity::getPanelHtml(false);
			$this->urlRevokeToken = KLink::getRoute('index.php?option=com_configbox&controller=user&task=revokeApiToken', false);
		}

		$attributes = array(
			'data-url-after-store' => KLink::getRoute('index.php?option=com_configbox&view=user'),
		);

		$viewAttributes = array();
		foreach ($attributes as $key=>$value) {
			$viewAttributes[] = $key . '="'.hsc($value).'"';
		}
		$this->viewAttributes = implode(' ', $viewAttributes);

		// The sign-in page (layout login) - and the account page has the same values at hand.
		$this->prepareLoginForm(KRequest::getString('return_success', ''), false);

	}
}
