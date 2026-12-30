<?php

namespace Rovexo\CbxCore\Customer\Controllers;

use Commerce2QuoteService;
use ConfigboxAccountSecurity;
use ConfigboxAddressStoreFields;
use ConfigboxBuyerType;
use ConfigboxBuyingOptions;
use ConfigboxCommerce2CompanyChange;
use ConfigboxCommerce2DirectOrder;
use ConfigboxCommerce2Mandate;
use ConfigboxCommerce2Partner;
use ConfigboxCommerce2PartnerTeam;
use ConfigboxCommerce2Party;
use ConfigboxCommerce2Settings;
use ConfigboxCustomerSelectHelper;
use ConfigboxDocumentCurrency;
use ConfigboxFormTokenHelper;
use ConfigboxGuestAccount;
use ConfigboxInvitationHelper;
use ConfigboxJsonResponse;
use ConfigboxPasswordRules;
use ConfigboxSavedCarts;
use ConfigboxSetupGroups;
use ConfigboxStorefrontCommerceHelper;
use ConfigboxTimeZoneHelper;
use ConfigboxTracking;
use ConfigboxUpdateHelper;
use ConfigboxUserHelper;
use ConfigboxXhrFormHelper;
use Exception;
use KenedoPlatform;
use KRequest;
use KSession;
use Rovexo\CbxCore\Customer\Controllers\Commerce2PartnerController as ConfigboxControllerCommerce2Partner;
use Rovexo\CbxCore\Customer\Controllers\Commerce2PartnerRequestController as ConfigboxControllerCommerce2partnerrequest;
use Rovexo\CbxCore\Customer\Views\Commerce2PartnerView as ConfigboxViewCommerce2Partner;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Errors\ValidationException as KenedoValidationException;
use Rovexo\CbxCore\Framework\Http\Link as KLink;
use Rovexo\CbxCore\Framework\Http\Routes as KenedoRouterHelper;
use Rovexo\CbxCore\Framework\Logging\Log as KLog;
use Rovexo\CbxCore\Framework\Mvc\Controller as KenedoController;
use Rovexo\CbxCore\Framework\Mvc\Model as KenedoModel;
use Rovexo\CbxCore\Framework\Mvc\View as KenedoView;
use Rovexo\CbxCore\Framework\Texts\Text as KText;
use Rovexo\CbxCore\Sales\Views\Commerce2UnavailableView as ConfigboxViewCommerce2Unavailable;

use function array_column;
use function array_diff_key;
use function array_filter;
use function array_flip;
use function array_intersect_key;
use function array_key_exists;
use function array_keys;
use function array_merge;
use function array_unique;
use function array_unshift;
use function array_values;
use function count;
use function ctype_digit;
use function filter_var;
use function implode;
use function in_array;
use function preg_match;
use function reset;
use function sprintf;
use function strtoupper;
use function trim;

/**
 * ConfigboxControllerCommerce2Partner — the storefront's sales-partner area.
 *
 * One page with three faces, depending on where the signed-in person's company stands:
 *   - nobody's partner yet  → the application form (apply)
 *   - waiting / rejected / suspended → what the store said, and for a rejection the form again
 *   - approved              → the company's customers: the list, and a form to add or change one
 *
 * A customer here is a party WITHOUT a login - a name and contact details the sales company keeps so
 * its quotes and orders can say who they are for. Its addresses are kept with it (saveCustomer takes
 * one address inline, because "who is it and where do they sit" is one question to the person typing).
 *
 * Both the page and every task are for signed-in people only: the page sends a visitor to the login
 * and brings them back, a task runs guard() first. The acting party comes from the session, never
 * from the request, and every customer id from the request is checked against it.
 *
 * The page can be a menu item ("Sales partner area"). Its address is the menu item's, or
 * .../partner-area without one - see getUrlSegments() and ConfigboxParseRoute().
 *
 * EVERYTHING in the area has an address under that one: the tabs (.../quotes), a customer
 * (.../customers/12, .../customers/new), a quote or an order with what can be done with it
 * (.../quotes/12, .../quotes/12/pdf, .../quotes/12/accept, .../orders/7) and the forms' targets
 * (.../customers/save, .../apply). The quote and order pages are the storefront's own
 * (ConfigboxControllerCommerce2Quotes / ...Order) - display() hands such an address to them.
 *
 * @see ConfigboxControllerCommerce2partnerrequest the same page for somebody who asks for an account
 *
 * @see ConfigboxCommerce2Partner
 * @see ConfigboxCommerce2Party::saveCustomerForAgent()
 */
#[LegacyName('ConfigboxControllerCommerce2Partner')]
class Commerce2PartnerController extends KenedoController {

	/** The short name: in addresses, permissions, template folders. It does not change with the name of the class. */
	public const SLUG = 'commerce2partner';

	protected function getDefaultModel() {
		return NULL;
	}

	/**
	 * @return ConfigboxViewCommerce2Partner
	 */
	/** @var bool The application came from the account request page, so its answer shows there. */
	protected $applyReturnsToRequestPage = false;

	protected function getDefaultView() {
		return KenedoView::getView('ConfigboxViewCommerce2Partner');
	}

	protected function getDefaultViewList() {
		return NULL;
	}

	protected function getDefaultViewForm() {
		return NULL;
	}

	function display() {

		// The store does not offer this area: the page says so (the visitor used to land in the cart without a word).
		if (ConfigboxCommerce2Partner::isEnabled() == false) {
			ConfigboxViewCommerce2Unavailable::show(ConfigboxViewCommerce2Unavailable::AREA_PARTNER);
			return;
		}

		// The application form's target (somebody without an account may send it - apply() sees to that).
		if (KRequest::getKeyword('tab', '') === 'apply') {
			if ($this->isPost()) {
				$this->apply();
			}
			else {
				$this->redirectToArea();
			}
			return;
		}

		// The page's script sent a form, and the session ended meanwhile: it is told so, in words.
		if (ConfigboxXhrFormHelper::isXhr() && KenedoPlatform::p()->isLoggedIn() == false) {
			$this->sendJsonResponse(ConfigboxXhrFormHelper::getRefusedAnswer(KText::_('COMMERCE2_PARTNER_SIGN_IN_FIRST', 'Sign in to apply or to get to your customers.')));
			return;
		}

		if ($this->sendToLoginUnlessSignedIn($this->getPageLink()) == false) {
			return;
		}

		// The store requires a second sign-in step for this account and it has none yet: the Account
		// security tab first, nothing else (ConfigboxAccountSecurity::isSetupRequired()).
		if (KRequest::getKeyword('tab', '') !== 'security' && ConfigboxCommerce2Partner::isCurrentUserInArea() && ConfigboxAccountSecurity::isSetupRequired(ConfigboxUserHelper::getUserId())) {
			$this->setRedirect(KLink::getRoute(ConfigboxCommerce2Partner::getAreaLink('security', array('prompt' => '1')), false));
			$this->redirect();
			return;
		}

		if ($this->displayDocumentOrRunAct()) {
			return;
		}

		$this->getDefaultView()->display();
	}

	/**
	 * @return bool Whether the request was sent with POST - the area's addresses that change something
	 *              do nothing on a plain visit.
	 */
	protected function isPost() {
		return (isset($_SERVER['REQUEST_METHOD']) && strtoupper((string) $_SERVER['REQUEST_METHOD']) === 'POST');
	}

	/**
	 * The addresses below a tab that are not the tab itself: a quote, an order, their documents and
	 * what is done with them, and the customer form's target. The quote and order pages are the
	 * storefront's own controllers - they check who may see what, this only finds the right one.
	 *
	 * @return bool true when the request was one of those (and is dealt with)
	 */
	protected function displayDocumentOrRunAct() {

		$tab = KRequest::getKeyword('tab', '');
		$act = KRequest::getKeyword('act', '');

		if ($tab === 'company' && $act === 'currency') {
			if ($this->isPost() && $this->checkToken()) {
				$this->saveCurrency();
			}
			elseif ($this->isPost() == false) {
				$this->redirectToArea('company');
			}
			return true;
		}

		if ($tab === 'company' && $act === 'timezone') {
			if ($this->isPost() && $this->checkToken()) {
				$this->saveTimeZone();
			}
			elseif ($this->isPost() == false) {
				$this->redirectToArea('company');
			}
			return true;
		}

		// The company tab: ask for a change of the company details, or take the request back.
		if ($tab === 'company' && ($act === 'change-request' || $act === 'change-withdraw')) {
			if ($this->isPost()) {
				($act === 'change-request') ? $this->requestCompanyChange() : $this->withdrawCompanyChange();
			}
			else {
				$this->redirectToArea('company');
			}
			return true;
		}

		// Saved carts: open one, or remove it (ConfigboxSavedCarts)
		if ($tab === 'savedcarts' && ($act === 'open' || $act === 'delete')) {

			if ($this->isPost() == false) {
				$this->redirectToArea('savedcarts');
				return true;
			}

			if ($this->checkToken()) {
				($act === 'open') ? $this->openSavedCart() : $this->removeSavedCart();
			}

			return true;
		}

		// The company tab's colleagues: what a supervisor does (ConfigboxCommerce2PartnerTeam).
		if ($tab === 'company' && in_array($act, self::COLLEAGUE_ACTS, true)) {
			if ($this->isPost()) {
				$this->runColleagueAct($act);
			}
			else {
				$this->redirectToArea('company');
			}
			return true;
		}

		if ($tab === 'customers' && $act === 'save') {
			if ($this->isPost()) {
				$this->saveCustomer();
			}
			else {
				$this->redirectToArea('customers');
			}
			return true;
		}

		foreach (array('quote' => 'ConfigboxControllerCommerce2quotes', 'order' => 'ConfigboxControllerCommerce2order') as $type => $class) {

			$id = KRequest::getInt($type.'_id');

			if ($tab !== $type.'s' || !$id) {
				continue;
			}

			$acts = ConfigboxCommerce2Partner::DOCUMENT_ACTS[$type];

			if (!isset($acts[$act])) {
				$act = '';
			}

			// A copy for the partner's customer is the same document, laid out for them.
			if ($act === 'customer-pdf') {
				KRequest::setVar('copy', 'customer');
			}

			// What changes the quote is sent with a form; visiting the address shows the quote.
			if (in_array($act, array('accept', 'prices', 'approval', 'details', 'amend', 'copy', 'deal', 'customer'), true) && $this->isPost() == false) {
				$act = '';
			}

			// A page for a quote or order that is not there (any more), or not the company's: say so
			// on the list instead of failing - a bookmark or an old e-mail link is an ordinary thing.
			if ($act === '' && KenedoPlatform::p()->isLoggedIn()) {

				$partyId = (int) ConfigboxCommerce2Party::getCurrentPartyId();
				$document = ($type === 'quote')
					? KenedoModel::getModel('ConfigboxModelQuote')->getQuoteForParty($id, $partyId)
					: KenedoModel::getModel('ConfigboxModelSalesOrder')->getOrderForParty($id, $partyId);

				if (!$document) {
					KenedoPlatform::p()->sendSystemMessage(($type === 'quote')
						? KText::_('COMMERCE2_STORE_QUOTE_NOT_YOURS', 'That quote is not available to you.')
						: KText::_('COMMERCE2_STORE_ORDER_NOT_YOURS', 'That order could not be found.'), 'error');
					$this->redirectToArea($tab);
					return true;
				}
			}

			$controller = KenedoController::getController($class);
			$controller->execute($acts[$act]);

			if ($controller->redirectUrl) {
				$this->setRedirect($controller->redirectUrl);
			}

			return true;
		}

		return false;
	}

	/**
	 * @return string This page's link, before routing
	 */
	protected function getPageLink() {
		$tab = KRequest::getKeyword('tab', '');
		$params = array();

		foreach (array('quote_id', 'order_id', 'customer_party_id') as $name) {
			if (KRequest::getInt($name)) {
				$params[$name] = KRequest::getInt($name);
			}
		}

		return ConfigboxCommerce2Partner::getAreaLink($tab, $params);
	}

	/**
	 * The page is for people who are signed in. Anybody else goes to the login and comes back here.
	 *
	 * @param string $link Where to come back to, before routing
	 * @return bool true when somebody is signed in; false after the redirect was set
	 */
	protected function sendToLoginUnlessSignedIn($link) {

		if (KenedoPlatform::p()->isLoggedIn()) {
			return true;
		}

		$login = ConfigboxCommerce2Partner::getLoginUrl($link);

		KenedoPlatform::p()->sendSystemMessage(KText::_('COMMERCE2_PARTNER_SIGN_IN_FIRST', 'Sign in to apply or to get to your customers.'), 'notice');
		$this->setRedirect($login);
		$this->redirect();

		return false;
	}

	/**
	 * The page's address: its menu item's when there is one, otherwise one word after the component -
	 * followed by what the link is about, in words:
	 *
	 *   tab=quotes                              /quotes
	 *   tab=quotes&quote_id=12                  /quotes/12
	 *   tab=quotes&quote_id=12&act=pdf          /quotes/12/pdf
	 *   tab=orders&order_id=7                   /orders/7
	 *   tab=customers&customer_party_id=5       /customers/5
	 *   tab=customers&act=new                   /customers/new
	 *   tab=customers&act=save                  /customers/save
	 *   tab=apply                               /apply
	 *
	 * The words shown are the English ones; the address carries the words of the link's language
	 * (/angebote/12/pdf in German) from ConfigboxCommerce2Partner::PATH_WORDS - the one map every
	 * platform reads. Form targets (save, apply, accept, prices, approval) are English everywhere.
	 *
	 * getSegmentMatching() and getSegmentParsing() read them back. Links that name a `task` keep
	 * their plain address.
	 *
	 * @param string[] $queryParameters
	 * @return string[]
	 */
	function getUrlSegments(&$queryParameters) {

		if (!empty($queryParameters['task'])) {
			return array();
		}

		$view = isset($queryParameters['view']) ? $queryParameters['view'] : '';
		$langTag = (!empty($queryParameters['lang'])) ? $queryParameters['lang'] : KenedoPlatform::p()->getLanguageTag();
		$id = KenedoRouterHelper::getItemIdByLink('index.php?option=com_configbox&view='.$view, $langTag);

		unset($queryParameters['view']);

		$segments = array();

		if ($id) {
			$queryParameters['Itemid'] = $id;
		}
		else {
			$segments[] = ConfigboxCommerce2Partner::getPathWord(($view === 'commerce2partnerrequest') ? 'request' : 'area', $langTag);
		}

		if ($view === 'commerce2partnerrequest') {
			return $segments;
		}

		$tab = isset($queryParameters['tab']) ? (string) $queryParameters['tab'] : '';
		unset($queryParameters['tab']);

		if ($tab === '' || $tab === 'overview' || preg_match('/^[a-z]+$/', $tab) == 0) {
			return $segments;
		}

		$segments[] = ConfigboxCommerce2Partner::getPathWord($tab, $langTag);

		$idNames = array('quotes' => 'quote_id', 'orders' => 'order_id', 'customers' => 'customer_party_id', 'savedcarts' => 'saved_id');

		if (isset($idNames[$tab]) && !empty($queryParameters[$idNames[$tab]]) && (int) $queryParameters[$idNames[$tab]] > 0) {
			$segments[] = (string) (int) $queryParameters[$idNames[$tab]];
			unset($queryParameters[$idNames[$tab]]);
		}

		if (isset($queryParameters['act']) && preg_match('/^[a-z][a-z-]*$/', (string) $queryParameters['act'])) {
			$segments[] = ConfigboxCommerce2Partner::getPathWord((string) $queryParameters['act'], $langTag);
			unset($queryParameters['act']);
		}

		return $segments;
	}

	/**
	 * Reads back what getUrlSegments() wrote: which request parameter each word of the address is.
	 *
	 * @param string   $activeViewName
	 * @param string[] $segments The words after the area's own address
	 * @return string[]
	 */
	public function getSegmentMatching($activeViewName, $segments) {

		$segments = array_values($segments);

		if (!$segments) {
			return array();
		}

		$matching = array('tab');
		$idNames = array('quotes' => 'quote_id', 'orders' => 'order_id', 'customers' => 'customer_party_id', 'savedcarts' => 'saved_id');

		// The address carries the language's word (or the English one) - the tab is its logical name.
		$tab = ConfigboxCommerce2Partner::getPathKey($segments[0]);

		if (isset($segments[1])) {
			// A number is the record; a word is what to do (customers/new, customers/save).
			if (isset($idNames[$tab]) && ctype_digit((string) $segments[1])) {
				$matching[] = $idNames[$tab];
				if (isset($segments[2])) {
					$matching[] = 'act';
				}
			}
			else {
				$matching[] = 'act';
			}
		}

		return $matching;
	}

	/**
	 * The words of the address that are words (the tab, what to do) are translated back to their
	 * logical names - ConfigboxCommerce2Partner::getPathKey() understands the language's word and
	 * the English one. Numbers pass as they are.
	 *
	 * @param string   $activeViewName
	 * @param string[] $segments The words after the area's own address
	 * @return callable[] Per segment number, what turns the word into the parameter's value
	 */
	public function getSegmentParsing($activeViewName, $segments) {

		$parsing = array();

		foreach ($this->getSegmentMatching($activeViewName, $segments) as $number => $parameterName) {
			if ($parameterName === 'tab' || $parameterName === 'act') {
				$parsing[$number] = array('ConfigboxCommerce2Partner', 'getPathKey');
			}
		}

		return $parsing;
	}

	/**
	 * Shared gate for the writing tasks. Returns the acting party id, or false after redirecting.
	 *
	 * @return int|false
	 */
	protected function guard() {

		if (ConfigboxCommerce2Partner::isEnabled() == false) {
			if (ConfigboxXhrFormHelper::isXhr()) {
				$this->sendJsonResponse(ConfigboxXhrFormHelper::getRefusedAnswer(KText::_('COMMERCE2_PARTNER_NOT_APPROVED', 'Your company is not approved as a sales partner yet.')));
				return false;
			}
			$this->setRedirect(KLink::getRoute('index.php?option=com_configbox&view=cart', false));
			$this->redirect();
			return false;
		}

		if (KenedoPlatform::p()->isLoggedIn() == false) {
			$this->refuse(KText::_('COMMERCE2_STORE_NOT_LOGGED_IN'));
			return false;
		}

		return (int) ConfigboxCommerce2Party::getCurrentPartyId();
	}

	/**
	 * @return bool Whether the request carries the form token (ConfigboxFormTokenHelper); when not, the
	 *              refusal is answered.
	 */
	protected function checkToken() {

		if (ConfigboxXhrFormHelper::hasValidToken()) {
			return true;
		}

		$this->refuse(ConfigboxFormTokenHelper::getRefusalMessage());
		return false;
	}

	/**
	 * It worked: the page's script (configbox/xhrforms) is told which page to show now, the plain form
	 * is sent there with the sentence as a message.
	 *
	 * @param string $message
	 * @param string $tab
	 */
	/**
	 * The company's preferred currency ("Currency" card) - its administrators only.
	 */
	protected function saveCurrency() {

		try {
			ConfigboxDocumentCurrency::savePreference((int) ConfigboxUserHelper::getUserId(), KRequest::getString('preferred_currency_id', ''));
		}
		catch (KenedoValidationException $e) {
			if (ConfigboxXhrFormHelper::isXhr()) {
				$this->sendJsonResponse(ConfigboxXhrFormHelper::getRefusedAnswer($e->getMessage(), array('preferred_currency_id' => $e->getMessage())));
				return;
			}
			KenedoPlatform::p()->sendSystemMessage($e->getMessage(), 'error');
			$this->redirectToArea('company');
			return;
		}

		$this->done(KText::_('CURRENCY_PREFERRED_SAVED', 'The currency was saved.'), 'company');
	}

	/**
	 * The signed-in person's own time zone ("Your time zone"). Empty = decided by their address again.
	 */
	protected function saveTimeZone() {

		$posted = trim(KRequest::getString('timezone', ''));

		if ($posted !== '' && !ConfigboxTimeZoneHelper::isValid($posted)) {
			$message = KText::_('TIMEZONE_INVALID', 'Please choose a time zone from the list.');
			if (ConfigboxXhrFormHelper::isXhr()) {
				$this->sendJsonResponse(ConfigboxXhrFormHelper::getRefusedAnswer($message, array('timezone' => $message)));
				return;
			}
			KenedoPlatform::p()->sendSystemMessage($message, 'error');
			$this->redirectToArea('company');
			return;
		}

		ConfigboxTimeZoneHelper::setCustomerZone((int) ConfigboxUserHelper::getUserId(), $posted);
		ConfigboxUserHelper::resetUserCache(ConfigboxUserHelper::getUserId());

		$this->done(KText::_('TIMEZONE_SAVED', 'Your time zone was saved.'), 'company');
	}

	protected function done($message, $tab = '') {

		if (ConfigboxXhrFormHelper::isXhr()) {
			$link = $this->applyReturnsToRequestPage ? ConfigboxCommerce2Partner::getRequestLink() : ConfigboxCommerce2Partner::getAreaLink($tab);
			$this->sendJsonResponse(ConfigboxXhrFormHelper::getDoneAnswer($message, $link));
			return;
		}

		KenedoPlatform::p()->sendSystemMessage($message, 'notice');
		$this->redirectToArea($tab);
	}

	/**
	 * It was refused: the script marks the fields named, the plain form goes back with the sentence.
	 *
	 * @param string   $message
	 * @param string   $tab
	 * @param string[] $issues field name => message
	 */
	protected function refuse($message, $tab = '', array $issues = array()) {

		if (ConfigboxXhrFormHelper::isXhr()) {
			$this->sendJsonResponse(ConfigboxXhrFormHelper::getRefusedAnswer($message, $issues));
			return;
		}

		KenedoPlatform::p()->sendSystemMessage($message, 'error');
		$this->redirectToArea($tab);
	}

	/**
	 * Puts a saved cart into the cart. Where the cart holds something, it is replaced only after the question on the
	 * page (configbox/savedcarts asks in a dialog; without JavaScript the tab asks at the saved cart, confirm=<id>).
	 */
	protected function openSavedCart() {

		$orderId = KRequest::getInt('saved_id');

		if (ConfigboxSavedCarts::countCurrentLines() && KRequest::getInt('replace') !== 1) {
			$this->setRedirect(KLink::getRoute(ConfigboxCommerce2Partner::getAreaLink('savedcarts', array('confirm' => $orderId)), false));
			$this->redirect();
			return;
		}

		try {
			$report = ConfigboxSavedCarts::open($orderId);
		}
		catch (KenedoValidationException $e) {
			$this->refuse($e->getMessage(), 'savedcarts');
			return;
		}

		KenedoPlatform::p()->sendSystemMessage(ConfigboxSavedCarts::getOpenedMessage($report), 'notice');
		$this->setRedirect(KLink::getRoute('index.php?option=com_configbox&view=cart', false));
		$this->redirect();
	}

	protected function removeSavedCart() {

		if (ConfigboxSavedCarts::remove(KRequest::getInt('saved_id'))) {
			$this->done(KText::_('SAVED_CART_REMOVED', 'The saved cart was removed.'), 'savedcarts');
			return;
		}

		$this->refuse(KText::_('SAVED_CART_NOT_FOUND', 'This saved cart is not there any more.'), 'savedcarts');
	}

	/** What the company tab's colleague forms send (act=...), all POST and for a supervisor. */
	const COLLEAGUE_ACTS = array('colleague-invite', 'colleague-role', 'colleague-suspend', 'colleague-reactivate', 'colleague-remove', 'invitation-withdraw');

	/** The invite form's fields => what ConfigboxInvitationHelper calls them in a refusal. */
	const INVITE_FIELD_MAP = array('email' => 'colleague_email', 'first_name' => 'colleague_first_name', 'last_name' => 'colleague_last_name', 'role' => 'colleague_role');

	/**
	 * A supervisor's act on a colleague: invite, change the role, suspend, reactivate, take out of the
	 * company, withdraw an invitation. The rules are ConfigboxCommerce2PartnerTeam's - only a supervisor,
	 * never on oneself, never the last supervisor.
	 *
	 * @param string $act One of COLLEAGUE_ACTS
	 */
	protected function runColleagueAct($act) {

		$partyId = $this->guard();
		if ($partyId === false) { return; }

		if ($this->checkToken() == false) {
			return;
		}

		$memberPartyId = KRequest::getInt('colleague_party_id');
		$message = '';

		try {

			switch ($act) {

				case 'colleague-invite':
					$result = ConfigboxCommerce2PartnerTeam::invite($partyId, array(
						'email'      => KRequest::getString('colleague_email', ''),
						'first_name' => KRequest::getString('colleague_first_name', ''),
						'last_name'  => KRequest::getString('colleague_last_name', ''),
						'role'       => KRequest::getKeyword('colleague_role', ConfigboxCommerce2PartnerTeam::ROLE_EMPLOYEE),
						'note'       => KRequest::getString('colleague_note', ''),
					));
					$message = ConfigboxCommerce2PartnerTeam::invitesNeedApproval()
						? sprintf(KText::_('PARTNER_TEAM_INVITED_APPROVAL', 'The invitation went to %s. Once they accept it, the store checks the request and lets them in.'), (string) $result['invitation']->email)
						: sprintf(KText::_('PARTNER_TEAM_INVITED', 'The invitation went to %s. They join your company as soon as they accept it.'), (string) $result['invitation']->email);
					break;

				case 'colleague-role':
					ConfigboxCommerce2PartnerTeam::changeRole($partyId, $memberPartyId, KRequest::getKeyword('colleague_role', ''));
					$message = KText::_('PARTNER_TEAM_ROLE_SAVED', 'The role was saved.');
					break;

				case 'colleague-suspend':
					ConfigboxCommerce2PartnerTeam::suspend($partyId, $memberPartyId);
					$message = KText::_('PARTNER_TEAM_SUSPENDED_DONE', 'The account is suspended. They cannot sign in until you reactivate it.');
					break;

				case 'colleague-reactivate':
					ConfigboxCommerce2PartnerTeam::reactivate($partyId, $memberPartyId);
					$message = KText::_('PARTNER_TEAM_REACTIVATED_DONE', 'The account is active again.');
					break;

				case 'colleague-remove':
					$moved = ConfigboxCommerce2PartnerTeam::remove($partyId, $memberPartyId);
					$message = KText::_('PARTNER_TEAM_REMOVED_DONE', 'Your colleague no longer works for the company here.');
					$what = ConfigboxCommerce2Mandate::describeCounts($moved);
					if ($what !== '') {
						$message .= ' '.sprintf(KText::_('COMMERCE2_COMPANY_MEMBER_REMOVED_HANDED', 'Their %s are yours now.'), $what);
					}
					break;

				case 'invitation-withdraw':
					$partner = ConfigboxCommerce2PartnerTeam::assertSupervisor($partyId);
					$invitation = ConfigboxInvitationHelper::getInvitation(KRequest::getInt('invitation_id'));
					if (!$invitation || (int) $invitation->company_id !== (int) $partner->id) {
						throw new KenedoValidationException(KText::_('INVITATION_ERROR_GONE', 'That invitation does not exist any more.'));
					}
					ConfigboxInvitationHelper::withdraw((int) $invitation->id);
					$message = KText::_('PARTNER_TEAM_INVITATION_WITHDRAWN', 'The invitation was withdrawn. Its link does not work any more.');
					break;
			}
		}
		catch (KenedoValidationException $e) {
			$issues = ConfigboxXhrFormHelper::getIssues($e, self::INVITE_FIELD_MAP);
			$this->refuse(($e->getMessage() !== '') ? $e->getMessage() : (string) reset($issues), 'company', $issues);
			return;
		}
		catch (Exception $e) {
			KLog::log('A colleague act ('.$act.') failed: '.$e->getMessage(), 'error');
			$this->refuse(KText::_('COMMERCE2_COMPANY_SAVE_FAILED', 'That could not be saved.'), 'company');
			return;
		}

		$this->done($message, 'company');
	}

	// ================================================================================================
	// A finished configuration goes into a quote (asked for by the configurator page)
	// ================================================================================================

	/**
	 * The person and the cart position a configurator request is about - or null, after answering with a refusal.
	 * For everybody whose customer group may ask for quotes, and only for a position of their own cart.
	 *
	 * @return array|null partyId (0 for a visitor), isGuest, positionId, cartId
	 */
	protected function getQuoteDialogContext() {

		// A visitor asks with their details (ConfigboxGuestAccount), unless the store wants the sign-in first
		$isGuest = (KenedoPlatform::p()->isLoggedIn() == false);

		if (ConfigboxCommerce2Settings::isEnabled() == false || ($isGuest && ConfigboxGuestAccount::isAllowed(ConfigboxGuestAccount::PURPOSE_QUOTE) == false)) {
			echo ConfigboxJsonResponse::makeOne()->setSuccess(false)->setFeedback(KText::_('COMMERCE2_STORE_NOT_LOGGED_IN'))
				->setCustomData('needsLogin', ConfigboxCommerce2Settings::isEnabled())->toJson();
			return null;
		}

		// The customer group's "Enable Quotation Request" (and the store's own reasons) hold here too, as at the cart exit.
		if (ConfigboxCommerce2DirectOrder::getQuoteRequestBlocker() !== '') {
			echo ConfigboxJsonResponse::makeOne()->setSuccess(false)->setFeedback(ConfigboxBuyingOptions::getNoQuoteSentence())->toJson();
			return null;
		}

		$positionId = KRequest::getInt('cartPositionId');
		$positionModel = KenedoModel::getModel('ConfigboxModelCartposition');
		$position = ($positionId && $positionModel->userOwnsPosition($positionId)) ? $positionModel->getPosition($positionId) : null;

		if (!$position) {
			echo ConfigboxJsonResponse::makeOne()->setSuccess(false)->setFeedback(KText::_('COMMERCE2_PARTNER_QUOTE_ADD_FAILED', 'The configuration could not be put in a quote. Please try again.'))->toJson();
			return null;
		}

		return array(
			'partyId'    => $isGuest ? 0 : (int) ConfigboxCommerce2Party::resolveOrCreateCurrentParty(),
			'isGuest'    => $isGuest,
			'positionId' => (int) $positionId,
			'cartId'     => (int) $position->cart_id,
		);
	}

	/**
	 * The dialog "Add to a quote" of the configurator page: the open quotes of the person, or of their sales
	 * partner company, and what a new quote needs. Answers JSON with the dialog's HTML.
	 */
	function getQuoteDialog() {

		$context = $this->getQuoteDialogContext();

		if ($context === null) {
			return;
		}

		$view = $this->getDefaultView();
		if ($context['isGuest']) {
			$view->prepareGuestQuoteDialog(KRequest::getString('return_url', ''));
		}
		else {
			$view->prepareQuoteDialog($context['partyId'], Commerce2QuoteService::resolveLinePricingMode($context['partyId'], $context['cartId'], $context['positionId']));
		}

		echo ConfigboxJsonResponse::makeOne()->setSuccess(true)->setCustomData('html', $view->getViewOutput('quotedialog'))->toJson();
	}

	/**
	 * The search behind every select for one of the customers somebody keeps (ConfigboxCustomerSelectHelper):
	 * a sales partner's people and staff, each among their own customers only. Answers JSON with the matches
	 * for `term`.
	 */
	function findCustomers() {

		$partyId = (int) ConfigboxCommerce2Party::getCurrentPartyId();

		if (ConfigboxCommerce2Party::isAgent($partyId) == false) {
			echo ConfigboxJsonResponse::makeOne()->setSuccess(false)->setFeedback(KText::_('COMMERCE2_PARTNER_SIGN_IN_FIRST', 'Sign in to apply or to get to your customers.'))->toJson();
			return;
		}

		echo ConfigboxJsonResponse::makeOne()->setSuccess(true)->setCustomData('data', ConfigboxCustomerSelectHelper::search($partyId, KRequest::getString('term', '')))->toJson();
	}

	/**
	 * Puts the finished configuration into a quote: one of the open quotes (quote_id; one that is not among
	 * them is refused, whoever's it is), or a new one made on the spot (quote_id empty). Somebody of a sales
	 * partner makes it for a customer the company keeps (customer_id), a customer named right here
	 * (customer_name) or - where the store allows it - nobody named; everybody else for themselves, with a
	 * reference (customer_reference) and a note (buyer_note) if they like - a customer sent along is ignored - and,
	 * for a new quote, "I'm buying as" (buyer_type, buyer_company_name, buyer_vat_id; ConfigboxBuyerType), which is
	 * kept on the customer and frozen into the quote; a missing answer is refused with buyerIssues.
	 *
	 * The configuration becomes a line the way every line does (Commerce2FreezeService), and leaves
	 * the cart: it is in the quote now. Answers JSON with the quote's address in the partner area.
	 */
	function putConfigurationInQuote() {

		$context = $this->getQuoteDialogContext();

		if ($context === null) {
			return;
		}

		if ($this->isPost() == false) {
			echo ConfigboxJsonResponse::makeOne()->setSuccess(false)->setFeedback(KText::_('COMMERCE2_PARTNER_QUOTE_ADD_FAILED', 'The configuration could not be put in a quote. Please try again.'))->toJson();
			return;
		}

		// The dialog's form carries the session's form token; another site cannot make the browser send it.
		if (ConfigboxFormTokenHelper::requestHasValidToken() == false) {
			echo ConfigboxJsonResponse::makeOne()->setSuccess(false)->setFeedback(ConfigboxFormTokenHelper::getRefusalMessage())->toJson();
			return;
		}

		$partyId = $context['partyId'];
		$positionId = $context['positionId'];
		$positionModel = KenedoModel::getModel('ConfigboxModelCartposition');

		try {

			if (count($positionModel->getMissingSelections(null, $positionId)) !== 0) {
				throw new KenedoValidationException(KText::_('COMMERCE2_PARTNER_QUOTE_INCOMPLETE', 'The configuration is not complete yet.'));
			}

			$quoteId = KRequest::getInt('quote_id');
			if ($context['isGuest']) {
				$quoteId = 0;
			}

			// "I'm buying as" for a new quote of the buyer's own, as in the quote request (ConfigboxBuyerType): checked
			// before anything is written, frozen into the quote. Somebody of a sales partner quoting for a customer is not
			// asked (a company, as always); an open quote keeps the type it has.
			$buyer = null;
			$quotesForOwn = ($quoteId === 0 && (int) $partyId && ConfigboxCommerce2Partner::getApprovedPartnerForParty($partyId)) ? false : ($quoteId === 0);
			if ($quotesForOwn && ConfigboxUpdateHelper::tableFieldExists('#__cbx_party', 'buyer_type')) {
				$buyer = ConfigboxBuyerType::resolve($context['isGuest'] ? 0 : (int) $partyId, ConfigboxBuyerType::getPosted(), 'quote_request');
				$buyerIssues = ConfigboxBuyerType::getIssues($buyer);
				if ($buyerIssues) {
					echo ConfigboxJsonResponse::makeOne()->setSuccess(false)->setFeedback(implode(' ', array_column($buyerIssues, 'message')))->setCustomData('buyerIssues', $buyerIssues)->toJson();
					return;
				}
			}

			// A visitor: their account is made now, when nothing else stands against the quote
			if ($context['isGuest']) {
				$details = ConfigboxGuestAccount::getPosted();
				$issues = ConfigboxGuestAccount::getIssues($details);
				if ($issues) {
					echo ConfigboxJsonResponse::makeOne()->setSuccess(false)->setFeedback(implode(' ', array_column($issues, 'message')))->setCustomData('guestIssues', $issues)->toJson();
					return;
				}
				$partyId = ConfigboxGuestAccount::create($details, ConfigboxGuestAccount::PURPOSE_QUOTE);
			}

			// The answer is the customer's latest: kept for their next checkout and quote request (a store's observer may
			// refuse it, with its own message)
			if ($buyer) {
				try {
					ConfigboxBuyerType::storeForParty((int) $partyId, $buyer, 'quote_request');
				}
				catch (KenedoValidationException $e) {
					throw new KenedoValidationException(ConfigboxBuyerType::getRefusalMessage($e));
				}
			}

			// Who a new quote is for - decided before anything is written.
			$customerPartyId = 0;

			$partner = ConfigboxCommerce2Partner::getApprovedPartnerForParty($partyId);

			if ($quoteId === 0 && !$partner) {
				$customerPartyId = $partyId;
			}
			elseif ($quoteId === 0) {

				$customerChoice = KRequest::getString('customer_id', '');
				$customerName = trim(KRequest::getString('customer_name', ''));

				if ($customerChoice === 'new') {
					if ($customerName === '') {
						throw new KenedoValidationException(KText::_('COMMERCE2_PARTNER_QUOTE_CUSTOMER_NAME_MISSING', 'Enter the name of the new customer.'));
					}
					$customerPartyId = (int) ConfigboxCommerce2Party::createCustomerForAgent($partyId, $customerName);
				}
				elseif ((int) $customerChoice > 0) {
					$customerPartyId = (int) $customerChoice;
				}
				else {
					// Nobody named: the quote service refuses it where the customer has to be named.
					if (ConfigboxCommerce2Partner::getCustomerDisclosure($partner) === 'required') {
						throw new KenedoValidationException(KText::_('COMMERCE2_PARTNER_QUOTE_CUSTOMER_MISSING', 'Choose who the quote is for.'));
					}
					$customerPartyId = $partyId;
				}
			}

			// A configuration counts as finished from here on - what a line is frozen from.
			ConfigboxTracking::markPassingCartLine($positionId);
			$positionModel->editPosition($positionId, array('finished' => 1));
			KenedoModel::getModel('ConfigboxModelCart')->forgetMemoizedData();

			try {
				if ($quoteId === 0) {
					$quoteId = Commerce2QuoteService::createFromCart(array(
						'cartId'            => $context['cartId'],
						'authorPartyId'     => $partyId,
						'customerPartyId'   => $customerPartyId,
						'positionIds'       => array($positionId),
						'customerReference' => KRequest::getString('customer_reference', ''),
						'buyerNote'         => KRequest::getString('buyer_note', ''),
						'buyer'             => $buyer,
					));
					$message = KText::_('COMMERCE2_PARTNER_QUOTE_STARTED', 'The new quote %s starts with your configuration.');
				}
				else {
					Commerce2QuoteService::addPositionToQuote($quoteId, $partyId, $context['cartId'], $positionId);
					$message = KText::_('COMMERCE2_PARTNER_QUOTE_ADDED', 'Your configuration is in quote %s now.');
				}
			}
			catch (Exception $e) {
				// Not in a quote after all: the configuration stays what it was, open in the configurator.
				$positionModel->editPosition($positionId, array('finished' => 0));
				throw $e;
			}

			// It is in the quote now - it does not stay in the cart as well.
			$positionModel->removePosition($positionId);

			$db = KenedoPlatform::getDb();
			$db->setQuery("SELECT `quote_number` FROM `#__cbx_quote` WHERE `id` = ".(int) $quoteId);
			$number = (string) $db->loadResult();

			// A host that does not sign the visitor in: their quote's page is behind the sign-in, so the dialog says it
			if ($context['isGuest'] && ConfigboxGuestAccount::signsIn() == false) {
				ConfigboxGuestAccount::leaveAccount();
				echo ConfigboxJsonResponse::makeOne()->setSuccess(true)->setCustomData('quoteId', (int) $quoteId)
					->setCustomData('sentMessage', KText::_('COMMERCE2_GUEST_QUOTE_SENT', 'Thank you, we have received your request. Your quote and the access to your customer account are on their way to you by e-mail.'))->toJson();
				return;
			}

			// Shown once on the quote's page (a message sent from a background request would not survive to it).
			KSession::set('commerce2_quote_notice_'.(int) $quoteId, sprintf($message, $number));

			echo ConfigboxJsonResponse::makeOne()->setSuccess(true)
				->setCustomData('quoteId', (int) $quoteId)
				->setCustomData('redirectUrl', KLink::getRoute(ConfigboxCommerce2Partner::getDocumentLink('quote', $quoteId), false))
				->toJson();
		}
		catch (KenedoValidationException $e) {
			echo ConfigboxJsonResponse::makeOne()->setSuccess(false)->setFeedback($e->getMessage())->toJson();
		}
		catch (Exception $e) {
			KLog::logException($e);
			echo ConfigboxJsonResponse::makeOne()->setSuccess(false)->setFeedback(KText::_('COMMERCE2_PARTNER_QUOTE_ADD_FAILED', 'The configuration could not be put in a quote. Please try again.'))->toJson();
		}
	}

	/**
	 * File the application. The store decides; until then the company is "waiting for approval".
	 */
	function apply() {

		if (ConfigboxCommerce2Partner::isEnabled() == false) {
			$this->setRedirect(KLink::getRoute('index.php?option=com_configbox&view=cart', false));
			$this->redirect();
			return;
		}

		// Sent from the account request page, the answer shows there - a visitor cannot see the area.
		$this->applyReturnsToRequestPage = (KRequest::getKeyword('from', '') === 'request');

		if ($this->checkToken() == false) {
			return;
		}

		// Whatever the store asks for - the fields are the ones its settings name, read by their names.
		$fields = array();

		foreach (array_keys(ConfigboxCommerce2Partner::getApplicationFields(true)) as $name) {
			$fields[$name] = KRequest::getString($name, '');
		}

		// Somebody without an account asks for one along with the application.
		$account = array(
			'account_first_name' => trim(KRequest::getString('account_first_name', '')),
			'account_last_name'  => trim(KRequest::getString('account_last_name', '')),
			'account_email'      => trim(KRequest::getString('account_email', '')),
		);

		$isVisitor = (KenedoPlatform::p()->isLoggedIn() == false);
		$password = KRequest::getString('account_password', '');

		if ($isVisitor) {
			// The person is the contact unless the form says otherwise.
			foreach (array('contact_first_name' => 'account_first_name', 'contact_last_name' => 'account_last_name') as $field => $from) {
				if (array_key_exists($field, $fields) && trim($fields[$field]) === '') {
					$fields[$field] = $account[$from];
				}
			}
		}

		// Everything that is missing or wrong, in one go: each field is marked where it stands, so
		// nobody sends the form five times to learn of five problems. And all of it before an account
		// exists - nobody gets one for a form that is then refused.
		$issues = $isVisitor ? $this->getAccountIssues($account, $password, KRequest::getString('account_password2', '')) : array();

		try {
			ConfigboxCommerce2Partner::validateApplication($fields);
		}
		catch (KenedoValidationException $e) {
			foreach ($e->getIssues() as $issue) {
				if (!empty($issue['field'])) {
					$issues[$issue['field']] = $issue['message'];
				}
			}
		}

		if ($issues) {

			if (ConfigboxXhrFormHelper::isXhr()) {
				$this->sendJsonResponse(ConfigboxXhrFormHelper::getRefusedAnswer(reset($issues), $issues));
				return;
			}

			KSession::set('commerce2_partner_application', array_merge($fields, $account));
			KSession::set('commerce2_partner_application_issues', $issues);
			$this->redirectToArea();
			return;
		}

		try {

			if ($isVisitor) {
				$partyId = $this->registerApplicant($account, $password);
			}
			else {
				$partyId = (int) ConfigboxCommerce2Party::resolveOrCreateCurrentParty();
			}

			ConfigboxCommerce2Partner::apply($partyId, $fields);
			KSession::delete('commerce2_partner_application');
		}
		catch (KenedoValidationException $e) {

			if (ConfigboxXhrFormHelper::isXhr()) {
				$this->sendJsonResponse(ConfigboxXhrFormHelper::getRefusedAnswer($e->getMessage(), ConfigboxXhrFormHelper::getIssues($e)));
				return;
			}

			// Nobody types a company's details twice: the form comes back filled in (not the password).
			KSession::set('commerce2_partner_application', array_merge($fields, $account));
			KenedoPlatform::p()->sendSystemMessage($e->getMessage(), 'error');
			$this->redirectToArea();
			return;
		}
		catch (Exception $e) {
			KLog::log('Sales partner application failed: '.$e->getMessage(), 'error');
			$this->refuse(KText::_('COMMERCE2_PARTNER_APPLICATION_FAILED', 'Your application could not be saved. Please try again.'));
			return;
		}

		$message = KText::_('COMMERCE2_PARTNER_APPLICATION_RECEIVED', 'Thank you. We have received your application and will get back to you.');

		// A visitor was just given an account and signed in: the whole site changes around the page
		// (the sign-in link, the menu), so the script loads it rather than putting the view in place.
		if ($isVisitor && ConfigboxXhrFormHelper::isXhr()) {
			KenedoPlatform::p()->sendSystemMessage($message, 'notice');
			$this->sendJsonResponse(ConfigboxXhrFormHelper::getDoneAnswer($message, $this->applyReturnsToRequestPage ? ConfigboxCommerce2Partner::getRequestLink() : ConfigboxCommerce2Partner::getAreaLink(), true));
			return;
		}

		$this->done($message);
	}

	/**
	 * Add a customer, or change one the company keeps. Takes one address along (optional): given for a
	 * new customer it becomes their default billing and delivery address; given for an existing one
	 * with `address_id` it changes that address, without it adds another.
	 */
	function saveCustomer() {

		$partyId = $this->guard();
		if ($partyId === false) { return; }

		if ($this->checkToken() == false) {
			return;
		}

		if (!ConfigboxCommerce2Partner::getApprovedPartnerForParty($partyId)) {
			$this->refuse(KText::_('COMMERCE2_PARTNER_NOT_APPROVED', 'Your company is not approved as a sales partner yet.'));
			return;
		}

		$customerId = KRequest::getInt('customer_party_id');

		// Which of the form's fields are there, and which are needed: the store's customer fields
		// ("Account" column) - the form was drawn from the same answer.
		$modes = ConfigboxStorefrontCommerceHelper::getAccountFieldModes();

		$customer = array(
			'kind'         => KRequest::getString('customer_kind', 'person'),
			'display_name' => KRequest::getString('customer_display_name', ''),
		);

		// A field the form does not show is left as it is - not emptied.
		foreach (array('email', 'phone', 'tax_id') as $field) {
			if ($modes[$field] !== 'hidden') {
				$customer[$field] = KRequest::getString('customer_'.$field, '');
			}
		}

		// The currency quotes for this customer start in (the form shows it when the store has several).
		if (KRequest::getVar('customer_preferred_currency_id', null) !== null) {
			$customer['preferred_currency_id'] = KRequest::getInt('customer_preferred_currency_id', 0);
		}

		$address = null;

		// Without a street, no address - unless the store asks for one.
		if ($modes['line1'] !== 'hidden' && (trim(KRequest::getString('address_line1', '')) !== '' || $modes['line1'] === 'required')) {

			$address = array(
				'recipient_name' => KRequest::getString('address_recipient_name', ''),
				'organization'   => KRequest::getString('address_organization', ''),
				'line1'          => KRequest::getString('address_line1', ''),
				'line2'          => KRequest::getString('address_line2', ''),
				'postal_code'    => KRequest::getString('address_postal_code', ''),
				'city'           => KRequest::getString('address_city', ''),
				'country_code'   => KRequest::getString('address_country_code', ''),
			);

			foreach (array('line2', 'postal_code') as $field) {
				if ($modes[$field] === 'hidden') {
					unset($address[$field]);
				}
			}

			// The form chooses country, state and county from the store's lists; the address
			// keeps their codes. (A caller that sends the two-letter code instead still can.)
			if (KRequest::getInt('address_country_id')) {
				$address = array_merge($address, ConfigboxStorefrontCommerceHelper::resolveAddressPlace(
					KRequest::getInt('address_country_id'),
					KRequest::getInt('address_state_id'),
					KRequest::getInt('address_county_id'),
					KRequest::getInt('address_city_id')
				));
			}

			// The fields the store added to the address
			$address['store_fields'] = ConfigboxAddressStoreFields::getFromRequest(ConfigboxAddressStoreFields::FORM_PARTNER_AREA, 'address_');
		}

		// Everything the customer fields ask for, and what an address needs, named at once.
		$checked = array_intersect_key($customer, array_flip(array('email', 'phone', 'tax_id')));
		if ($address !== null) {
			$checked += array(
				'line1'       => $address['line1'],
				'line2'       => isset($address['line2']) ? $address['line2'] : '',
				'postal_code' => isset($address['postal_code']) ? $address['postal_code'] : '',
				'state'       => KRequest::getInt('address_state_id'),
				'county'      => KRequest::getInt('address_county_id'),
			);
		}
		$issues = ConfigboxStorefrontCommerceHelper::getAccountFieldIssues($checked, array_diff_key($modes, array_flip(array('city', 'country_code'))), KRequest::getInt('address_country_id'), KRequest::getInt('address_state_id'));
		if ($address !== null) {
			$issues = array_merge(ConfigboxStorefrontCommerceHelper::getAddressIssues($address), array_filter($issues, function($issue) { return $issue['field'] !== 'line1'; }), ConfigboxAddressStoreFields::getIssues(ConfigboxAddressStoreFields::FORM_PARTNER_AREA, $address['store_fields']));
		}
		if (trim($customer['display_name']) === '') {
			$message = KText::_('COMMERCE2_PARTNER_CUSTOMER_NAME_NEEDED', 'A customer needs a name.');
			array_unshift($issues, array('field' => 'display_name', 'label' => 'Name', 'message' => $message));
		}

		if ($issues) {
			$e = new KenedoValidationException(KText::_('COMMERCE2_PARTNER_CUSTOMER_INCOMPLETE', 'Some details of the customer are missing.'), array_values($issues));
			$this->refuse($e->getMessage(), 'customers', ConfigboxXhrFormHelper::getIssues($e, self::CUSTOMER_FIELD_MAP + ConfigboxAddressStoreFields::getFieldMap(ConfigboxAddressStoreFields::FORM_PARTNER_AREA, 'address_')));
			return;
		}

		$db = KenedoPlatform::getDb();
		$db->startTransaction();

		try {

			$customerId = ConfigboxCommerce2Party::saveCustomerForAgent($partyId, $customer, $customerId);

			if ($address !== null) {
				ConfigboxStorefrontCommerceHelper::saveAddressForParty($customerId, $address, KRequest::getInt('address_id'));
			}

			$db->commitTransaction();

		}
		catch (KenedoValidationException $e) {
			$db->rollbackTransaction();
			// The services' rules (saveCustomerForAgent, saveAddressForParty - cbx_shop_save_customer's
			// too), each marked under the form's field.
			$this->refuse(implode(' ', array_unique(array_merge(array($e->getMessage()), $e->getMessages()))), 'customers', ConfigboxXhrFormHelper::getIssues($e, self::CUSTOMER_FIELD_MAP + ConfigboxAddressStoreFields::getFieldMap(ConfigboxAddressStoreFields::FORM_PARTNER_AREA, 'address_')));
			return;
		}
		catch (Exception $e) {
			$db->rollbackTransaction();
			KLog::log('Saving a sales partner customer failed: '.$e->getMessage(), 'error');
			$this->refuse(KText::_('COMMERCE2_PARTNER_CUSTOMER_SAVE_FAILED', 'The customer could not be saved.'), 'customers');
			return;
		}

		$this->done(KText::_('COMMERCE2_PARTNER_CUSTOMER_SAVED', 'The customer was saved.'), 'customers');
	}

	/**
	 * The company tab's "Request a change": new values for the company's details, or only a message
	 * (ConfigboxCommerce2CompanyChange::file()). The company record stays as it is until the store
	 * decides; a request that waits is replaced.
	 */
	function requestCompanyChange() {

		$partyId = $this->guard();
		if ($partyId === false) { return; }

		if ($this->checkToken() == false) {
			return;
		}

		$partner = ConfigboxCommerce2Partner::getApprovedPartnerForParty($partyId);

		if (!$partner) {
			$this->refuse(KText::_('COMMERCE2_PARTNER_NOT_APPROVED', 'Your company is not approved as a sales partner yet.'), 'company');
			return;
		}

		$values = array();

		foreach (array_keys(ConfigboxCommerce2CompanyChange::getFields()) as $name) {
			if (KRequest::getVar($name, null) !== null) {
				$values[$name] = KRequest::getString($name, '');
			}
		}

		try {
			ConfigboxCommerce2CompanyChange::file((int) $partner->id, $partyId, $values, KRequest::getString('change_message', ''));
		}
		catch (KenedoValidationException $e) {
			$this->refuse($e->getMessage(), 'company', ConfigboxXhrFormHelper::getIssues($e));
			return;
		}

		$this->done(KText::_('COMPANY_CHANGE_SENT', 'Your request was sent. We will let you know by e-mail once it is decided.'), 'company');
	}

	/** The company tab's "Withdraw" on a change request that waits. */
	function withdrawCompanyChange() {

		$partyId = $this->guard();
		if ($partyId === false) { return; }

		if ($this->checkToken() == false) {
			return;
		}

		$partner = ConfigboxCommerce2Partner::getApprovedPartnerForParty($partyId);

		try {
			if (!$partner) {
				throw new KenedoValidationException(KText::_('COMMERCE2_PARTNER_NOT_APPROVED', 'Your company is not approved as a sales partner yet.'));
			}
			ConfigboxCommerce2CompanyChange::withdraw((int) $partner->id);
		}
		catch (KenedoValidationException $e) {
			$this->refuse($e->getMessage(), 'company');
			return;
		}

		$this->done(KText::_('COMPANY_CHANGE_WITHDRAWN', 'Your change request was withdrawn.'), 'company');
	}

	/** The services' customer and address fields by the names the customer form posts them under. */
	const CUSTOMER_FIELD_MAP = array(
		'display_name' => 'customer_display_name',
		'email'        => 'customer_email',
		'phone'        => 'customer_phone',
		'tax_id'       => 'customer_tax_id',
		'line1'        => 'address_line1',
		'line2'        => 'address_line2',
		'city'         => 'address_city',
		'postal_code'  => 'address_postal_code',
		'country_code' => 'address_country_id',
		'state'        => 'address_state_id',
		'county'       => 'address_county_id',
	);

	/**
	 * Gives a visitor who applies a shop account and signs them in - what the shop's own registration
	 * does (ConfigboxControllerUser::registerUser()), with the application's wording.
	 *
	 * @param string[] $account   account_first_name, account_last_name, account_email (checked by getAccountIssues())
	 * @param string   $password
	 * @return int the person's party
	 * @throws KenedoValidationException when the host refuses the account
	 */
	protected function registerApplicant(array $account, $password) {

		$userId = ConfigboxUserHelper::getUserId();

		if ($userId == 0) {
			$userId = ConfigboxUserHelper::createNewUser();
			ConfigboxUserHelper::setUserId($userId);
		}

		$userData = ConfigboxUserHelper::getUser($userId);
		$userData->billing_email = $account['account_email'];
		$userData->billing_first_name = $account['account_first_name'];
		$userData->billing_last_name = $account['account_last_name'];

		// An applicant: the store decides their kind - no website group yet (ConfigboxSetupGroups). Not at
		// the account's creation, and not at the sign-in right after it either: that sign-in runs before
		// the request is filed, and would find "no request" and make them a direct customer.
		ConfigboxUserHelper::$assignGroupsOnCreation = false;
		ConfigboxSetupGroups::$suspended = true;
		try {
			$registration = ConfigboxUserHelper::registerPlatformUser($userData, $password);

			if ($registration == false) {
				throw new KenedoValidationException((string) ConfigboxUserHelper::$error);
			}

			if (KenedoPlatform::p()->login($registration->username) == false) {
				throw new KenedoValidationException(KText::_('COMMERCE2_PARTNER_ACCOUNT_NO_LOGIN', 'Your account was created, but we could not sign you in. Please sign in and send your application again.'));
			}

			// Not every host tells ConfigBox of the sign-in in this request (Magento does with the next one). The
			// customer's record is needed now: the mails about the application go to its address.
			ConfigboxUserHelper::syncWithPlatformUser(true);
		}
		finally {
			ConfigboxUserHelper::$assignGroupsOnCreation = true;
			ConfigboxSetupGroups::$suspended = false;
		}

		// The "Time zone" of the form (preselected from the browser) - on the record the sign-in settled on,
		// which is not always the one the visitor had before
		ConfigboxTimeZoneHelper::storeFromRequest((int) ConfigboxUserHelper::getUserId());

		return (int) ConfigboxCommerce2Party::resolveOrCreateCurrentParty();
	}

	/**
	 * What is missing or wrong about the account a visitor asks for - every field, not the first.
	 *
	 * @param string[] $account   account_first_name, account_last_name, account_email
	 * @param string   $password
	 * @param string   $password2 the password once more
	 * @return string[] field name => what to tell the person, empty when all is well
	 */
	protected function getAccountIssues(array $account, $password, $password2) {

		$issues = array();

		if ($account['account_first_name'] === '') {
			$issues['account_first_name'] = KText::_('COMMERCE2_PARTNER_ISSUE_FIRST_NAME', 'Please enter your first name.');
		}

		if ($account['account_last_name'] === '') {
			$issues['account_last_name'] = KText::_('COMMERCE2_PARTNER_ISSUE_LAST_NAME', 'Please enter your last name.');
		}

		if ($account['account_email'] === '') {
			$issues['account_email'] = KText::_('COMMERCE2_PARTNER_ISSUE_EMAIL', 'Please enter your e-mail address.');
		}
		elseif (!filter_var($account['account_email'], FILTER_VALIDATE_EMAIL)) {
			$issues['account_email'] = KText::_('COMMERCE2_PARTNER_EMAIL_INVALID', 'That e-mail address is not valid.');
		}
		elseif (ConfigboxUserHelper::getUserIdByEmail($account['account_email'])) {
			$issues['account_email'] = KText::_('COMMERCE2_PARTNER_ACCOUNT_EXISTS', 'There is an account with this e-mail address already. Please sign in and send your application from there.');
		}

		if ((string) $password === '') {
			$issues['account_password'] = KText::_('COMMERCE2_PARTNER_ISSUE_PASSWORD', 'Please choose a password.');
		}
		elseif (ConfigboxPasswordRules::getProblem($password, $account['account_email']) !== '') {
			$issues['account_password'] = ConfigboxPasswordRules::getProblem($password, $account['account_email']);
		}
		elseif ((string) $password !== (string) $password2) {
			$issues['account_password2'] = KText::_('COMMERCE2_PARTNER_ISSUE_PASSWORD_REPEAT', 'The two passwords are not the same.');
		}

		return $issues;
	}

	/**
	 * @param string $tab    The tab to land on, '' for the area's first
	 * @param array  $params Further link parameters (see ConfigboxCommerce2Partner::getAreaLink())
	 */
	protected function redirectToArea($tab = '', array $params = array()) {

		if ($this->applyReturnsToRequestPage) {
			$this->setRedirect(KLink::getRoute(ConfigboxCommerce2Partner::getRequestLink(), false));
			$this->redirect();
			return;
		}

		$this->setRedirect(KLink::getRoute(ConfigboxCommerce2Partner::getAreaLink($tab, $params), false));
		$this->redirect();
	}

}
