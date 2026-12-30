<?php

namespace Rovexo\CbxCore\Customer\Controllers;

use ConfigboxAccountSecurity;
use ConfigboxAddressStoreFields;
use ConfigboxBuyerType;
use ConfigboxCommerce2Company;
use ConfigboxCommerce2CompanyChange;
use ConfigboxCommerce2CustomerArea;
use ConfigboxCommerce2Mandate;
use ConfigboxCommerce2Partner;
use ConfigboxCommerce2Party;
use ConfigboxCommerce2Settings;
use ConfigboxDocumentCurrency;
use ConfigboxFormTokenHelper;
use ConfigboxSavedCarts;
use ConfigboxStorefrontCommerceHelper;
use ConfigboxTimeZoneHelper;
use ConfigboxUserHelper;
use ConfigboxXhrFormHelper;
use Exception;
use KenedoPlatform;
use KRequest;
use KSession;
use Rovexo\CbxCore\Cbx;
use Rovexo\CbxCore\Customer\AddressRecipients;
use Rovexo\CbxCore\Customer\Controllers\Commerce2CustomerController as ConfigboxControllerCommerce2customer;
use Rovexo\CbxCore\Customer\Controllers\Commerce2CustomerRequestController as ConfigboxControllerCommerce2customerrequest;
use Rovexo\CbxCore\Customer\Views\Commerce2CustomerView as ConfigboxViewCommerce2customer;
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
use function array_flip;
use function array_intersect_key;
use function array_keys;
use function array_merge;
use function array_values;
use function ctype_digit;
use function implode;
use function in_array;
use function mb_strlen;
use function preg_match;
use function reset;
use function strtoupper;
use function trim;

/**
 * ConfigboxControllerCommerce2customer — the storefront's customer area.
 *
 * One page for everybody who is signed in and buys for themselves - a private person, or somebody of
 * a company with a company account. Its tabs (ConfigboxCommerce2CustomerArea::TABS): overview,
 * quotes, orders, approvals, addresses, company. A sales partner's people have the partner area
 * instead and are taken there.
 *
 * The page can be a menu item ("Customer area"). Its address is the menu item's, or .../customer-area
 * without one, and everything in it has an address under that one - see getUrlSegments():
 *
 *   .../quotes            .../quotes/12        .../quotes/12/pdf
 *   .../orders            .../orders/7         .../orders/7/pdf
 *   .../approvals
 *   .../addresses         .../addresses/new    .../addresses/5/edit
 *   .../company
 *
 * The quote and order pages are the storefront's own (ConfigboxControllerCommerce2quotes / ...order):
 * display() hands such an address to them, and they check who may see what.
 *
 * What changes something is sent with a form (POST) to .../addresses/save, .../addresses/5/delete,
 * .../addresses/5/default and .../apply (the request for a company account). The company's people
 * are changed through ConfigboxControllerCommerce2Company, which leads back here.
 *
 * The acting party comes from the session, never from the request; every address id from the request
 * is checked against it.
 *
 * @see ConfigboxControllerCommerce2customerrequest the page a company account is asked for on
 * @see ConfigboxCommerce2CustomerArea
 */
#[LegacyName('ConfigboxControllerCommerce2customer')]
class Commerce2CustomerController extends KenedoController {

	/** The short name: in addresses, permissions, template folders. It does not change with the name of the class. */
	public const SLUG = 'commerce2customer';

	/** @var bool The application came from the request page, so its answer shows there. */
	protected $applyReturnsToRequestPage = false;

	protected function getDefaultModel() {
		return NULL;
	}

	/**
	 * @return ConfigboxViewCommerce2customer
	 */
	protected function getDefaultView() {
		return KenedoView::getView('ConfigboxViewCommerce2customer');
	}

	protected function getDefaultViewList() {
		return NULL;
	}

	protected function getDefaultViewForm() {
		return NULL;
	}

	function display() {

		// The store does not offer this area: the page says so (the visitor used to land in the cart without a word).
		if (ConfigboxCommerce2Settings::isEnabled() == false) {
			ConfigboxViewCommerce2Unavailable::show(ConfigboxViewCommerce2Unavailable::AREA_CUSTOMER);
			return;
		}

		// The target of the request for a company account (a visitor may send it - apply() sees to that).
		if (KRequest::getKeyword('tab', '') === 'apply') {
			if ($this->isPost()) {
				$this->apply();
			}
			else {
				$this->redirectToArea('company');
			}
			return;
		}

		// The page's script sent a form, and the session ended meanwhile: it is told so, in words.
		if (ConfigboxXhrFormHelper::isXhr() && KenedoPlatform::p()->isLoggedIn() == false) {
			$this->sendJsonResponse(ConfigboxXhrFormHelper::getRefusedAnswer(KText::_('COMMERCE2_CUSTOMER_SIGN_IN_FIRST', 'Please sign in to get to your customer area.')));
			return;
		}

		if ($this->sendToLoginUnlessSignedIn($this->getPageLink()) == false) {
			return;
		}

		// Somebody of a sales partner works in the partner area - an order's or a quote's address leads to its page there.
		if (ConfigboxCommerce2Partner::isCurrentUserInArea()) {
			$link = ConfigboxCommerce2Partner::getAreaLink();
			foreach (array('order', 'quote') as $type) {
				if (KRequest::getInt($type.'_id')) {
					$link = ConfigboxCommerce2Partner::getDocumentLink($type, KRequest::getInt($type.'_id'), (KRequest::getKeyword('act', '') === 'pdf') ? 'pdf' : '');
				}
			}
			$this->setRedirect(KLink::getRoute($link, false));
			$this->redirect();
			return;
		}

		// The store requires a second sign-in step for this account and it has none yet: the Account
		// security tab first, nothing else (ConfigboxAccountSecurity::isSetupRequired()).
		if (KRequest::getKeyword('tab', '') !== 'security' && ConfigboxAccountSecurity::isSetupRequired(ConfigboxUserHelper::getUserId())) {
			$this->setRedirect(KLink::getRoute(ConfigboxCommerce2CustomerArea::getAreaLink('security', array('prompt' => '1')), false));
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
	 * The addresses below a tab that are not the tab itself: a quote, an order and their documents,
	 * and the targets of the address forms.
	 *
	 * @return bool true when the request was one of those (and is dealt with)
	 */
	protected function displayDocumentOrRunAct() {

		$tab = KRequest::getKeyword('tab', '');
		$act = KRequest::getKeyword('act', '');

		// The currency of a company account is chosen in Company, with the company's other data; the
		// currency of a personal account stays in Addresses (ConfigboxViewCommerce2customer::$currencyTab).
		if ($tab === 'company' && $act === 'currency') {

			if ($this->isPost() == false) {
				$this->redirectToArea('company');
				return true;
			}

			if ($this->checkToken() == false) {
				return true;
			}

			$this->saveCurrency('company');
			return true;
		}

		// The company tab: ask the store to change the company details, or take the request back.
		if ($tab === 'company' && ($act === 'change-request' || $act === 'change-withdraw')) {

			if ($this->isPost() == false) {
				$this->redirectToArea('company');
				return true;
			}

			if ($this->checkToken() == false) {
				return true;
			}

			($act === 'change-request') ? $this->requestCompanyChange() : $this->withdrawCompanyChange();
			return true;
		}

		// The Overview's "You buy as" (ConfigboxBuyerType); the Overview's links carry no tab
		if (($tab === '' || $tab === 'overview') && $act === 'buyertype') {

			if ($this->isPost() == false) {
				$this->redirectToArea('overview');
				return true;
			}

			if ($this->checkToken()) {
				$this->saveBuyerType();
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

		if ($tab === 'addresses' && in_array($act, array('save', 'delete', 'default', 'timezone', 'currency', 'buyerreference'), true)) {

			if ($this->isPost() == false) {
				$this->redirectToArea('addresses');
				return true;
			}

			if ($this->checkToken() == false) {
				return true;
			}

			if ($act === 'save') {
				$this->saveAddress();
			}
			elseif ($act === 'delete') {
				$this->deleteAddress();
			}
			elseif ($act === 'timezone') {
				$this->saveTimeZone();
			}
			elseif ($act === 'currency') {
				$this->saveCurrency();
			}
			elseif ($act === 'buyerreference') {
				$this->saveBuyerReference();
			}
			else {
				$this->makeAddressDefault();
			}

			return true;
		}

		foreach (array('quote' => 'ConfigboxControllerCommerce2quotes', 'order' => 'ConfigboxControllerCommerce2order') as $type => $class) {

			$id = KRequest::getInt($type.'_id');

			if ($tab !== $type.'s' || !$id) {
				continue;
			}

			// The area's addresses show a document and download it; what changes a quote keeps the
			// plain target of its form (ConfigboxCommerce2Partner::getDocumentLink()).
			$task = ($act === 'pdf') ? 'downloadPdf' : (($type === 'quote') ? 'showQuote' : 'showOrder');
			// An order's invoice, e-invoice and credit notes (ConfigboxCommerce2Partner::DOCUMENT_READ_ACTS)
			if ($type === 'order' && $act !== '' && in_array($act, ConfigboxCommerce2Partner::DOCUMENT_READ_ACTS, true)) {
				$task = ConfigboxCommerce2Partner::DOCUMENT_ACTS['order'][$act];
			}

			// A page for a quote or order that is not there (any more), or not this person's: say so
			// on the list instead of failing - a bookmark or an old e-mail link is an ordinary thing.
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

			$controller = KenedoController::getController($class);
			$controller->execute($task);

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

		foreach (array('quote_id', 'order_id', 'address_id') as $name) {
			if (KRequest::getInt($name)) {
				$params[$name] = KRequest::getInt($name);
			}
		}

		// "Add an address" from the cart exit: after signing in, the form is open and leads back there
		if (KRequest::getKeyword('act', '') === 'new') {
			$params['act'] = 'new';
		}
		if (ConfigboxCommerce2CustomerArea::getReturnLink() !== '') {
			$params['return_to'] = ConfigboxCommerce2CustomerArea::getReturnLink();
		}

		return ConfigboxCommerce2CustomerArea::getAreaLink($tab, $params);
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

		KenedoPlatform::p()->sendSystemMessage(KText::_('COMMERCE2_CUSTOMER_SIGN_IN_FIRST', 'Please sign in to get to your customer area.'), 'notice');
		$this->setRedirect(ConfigboxCommerce2Partner::getLoginUrl($link));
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
	 *   tab=addresses&act=new                   /addresses/new
	 *   tab=addresses&address_id=5&act=edit     /addresses/5/edit
	 *   tab=addresses&act=save                  /addresses/save
	 *   tab=savedcarts&saved_id=9&act=open      /saved-carts/9/open
	 *   tab=apply                               /apply
	 *
	 * The words shown are the English ones; the address carries the words of the link's language
	 * (/angebote/12/pdf in German) from ConfigboxCommerce2Partner::PATH_WORDS - the one map every
	 * area reads. Form targets (save, delete, default, apply) are English everywhere.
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
			$segments[] = ConfigboxCommerce2Partner::getPathWord(($view === 'commerce2customerrequest') ? 'company-request' : 'customer-area', $langTag);
		}

		if ($view === 'commerce2customerrequest') {
			return $segments;
		}

		$tab = isset($queryParameters['tab']) ? (string) $queryParameters['tab'] : '';
		unset($queryParameters['tab']);

		if ($tab === '' || $tab === 'overview' || preg_match('/^[a-z]+$/', $tab) == 0) {
			return $segments;
		}

		$segments[] = ConfigboxCommerce2Partner::getPathWord($tab, $langTag);

		$idNames = self::getIdNames();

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
	 * @return string[] tab => the request parameter of the record a number after the tab's word is
	 */
	protected static function getIdNames() {
		return array('quotes' => 'quote_id', 'orders' => 'order_id', 'addresses' => 'address_id', 'savedcarts' => 'saved_id');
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
		$idNames = self::getIdNames();

		// The address carries the language's word (or the English one) - the tab is its logical name.
		$tab = ConfigboxCommerce2Partner::getPathKey($segments[0]);

		if (isset($segments[1])) {
			// A number is the record; a word is what to do (addresses/new, addresses/save).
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
	 * logical names. Numbers pass as they are.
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

	// ================================================================================================
	// Addresses
	// ================================================================================================

	/**
	 * Add an address to the signed-in person's address book, or change one of theirs. Country, state
	 * and county come from the store's lists; the address keeps their codes.
	 */
	protected function saveAddress() {

		$addressId = KRequest::getInt('address_id');

		$fields = array(
			'label'          => KRequest::getString('address_label', ''),
			'recipient_name' => KRequest::getString('address_recipient_name', ''),
			'organization'   => KRequest::getString('address_organization', ''),
			'line1'          => KRequest::getString('address_line1', ''),
			'line2'          => KRequest::getString('address_line2', ''),
			'postal_code'    => KRequest::getString('address_postal_code', ''),
			'city'           => KRequest::getString('address_city', ''),
		);

		$fields = array_merge($fields, ConfigboxStorefrontCommerceHelper::resolveAddressPlace(
			KRequest::getInt('address_country_id'),
			KRequest::getInt('address_state_id'),
			KRequest::getInt('address_county_id'),
			KRequest::getInt('address_city_id')
		));

		// The fields the store added to the address
		$fields['store_fields'] = ConfigboxAddressStoreFields::getFromRequest(ConfigboxAddressStoreFields::FORM_CUSTOMER_AREA, 'address_');

		// The store's customer fields ("Account") say which of the form's fields are there and which
		// are needed. One the form does not show is left as it is - not emptied.
		$modes = ConfigboxStorefrontCommerceHelper::getAccountFieldModes();
		foreach (array('organization', 'line2', 'postal_code') as $field) {
			if ($modes[$field] === 'hidden') {
				unset($fields[$field]);
			}
		}

		// The rules are the address book's own (saveAddressForParty, which cbx_shop_save_address uses
		// as well) and the customer fields': what is missing is marked under its field, or - without
		// the page's script - said with the form filled in again.
		try {
			$issues = array_merge(ConfigboxStorefrontCommerceHelper::getAddressIssues($fields), ConfigboxStorefrontCommerceHelper::getAccountFieldIssues(array(
				'organization' => isset($fields['organization']) ? $fields['organization'] : '',
				'line2'        => isset($fields['line2']) ? $fields['line2'] : '',
				'postal_code'  => isset($fields['postal_code']) ? $fields['postal_code'] : '',
				'state'        => KRequest::getInt('address_state_id'),
				'county'       => KRequest::getInt('address_county_id'),
			), array_intersect_key($modes, array_flip(array('organization', 'line2', 'postal_code', 'state', 'county'))), KRequest::getInt('address_country_id'), KRequest::getInt('address_state_id')), ConfigboxAddressStoreFields::getIssues(ConfigboxAddressStoreFields::FORM_CUSTOMER_AREA, $fields['store_fields']));

			// Who it is for, where the account has no name: the checkout would ask for it
			$recipients = Cbx::get(AddressRecipients::class);
			if ($recipients->isMissing($fields)) {
				array_unshift($issues, array('field' => 'recipient_name', 'label' => 'Recipient', 'message' => $recipients->getFieldMessage()));
			}

			if ($issues) {
				throw new KenedoValidationException(KText::_('COMMERCE2_ADDRESS_INCOMPLETE', 'The address is incomplete.'), $issues);
			}

			$savedId = (int) ConfigboxStorefrontCommerceHelper::saveAddressForParty((int) ConfigboxCommerce2Party::resolveOrCreateCurrentParty(), $fields, $addressId);
		}
		catch (KenedoValidationException $e) {

			if (ConfigboxXhrFormHelper::isXhr()) {
				$this->sendJsonResponse(ConfigboxXhrFormHelper::getRefusedAnswer($e->getMessage(), ConfigboxXhrFormHelper::getIssues($e, self::ADDRESS_FIELD_MAP + ConfigboxAddressStoreFields::getFieldMap(ConfigboxAddressStoreFields::FORM_CUSTOMER_AREA, 'address_'))));
				return;
			}

			KSession::set('commerce2_customer_address', array('fields' => $fields, 'address_id' => $addressId, 'country_id' => KRequest::getInt('address_country_id'), 'state_id' => KRequest::getInt('address_state_id'), 'county_id' => KRequest::getInt('address_county_id'), 'city_id' => KRequest::getInt('address_city_id')));
			KenedoPlatform::p()->sendSystemMessage(implode(' ', $e->getMessages()), 'error');
			$back = (ConfigboxCommerce2CustomerArea::getReturnLink() !== '') ? array('return_to' => ConfigboxCommerce2CustomerArea::getReturnLink()) : array();
			$this->redirectToArea('addresses', ($addressId ? array('address_id' => $addressId, 'act' => 'edit') : array('act' => 'new')) + $back);
			return;
		}
		catch (Exception $e) {
			KLog::log('Saving an address in the customer area failed: '.$e->getMessage(), 'error');
			$this->refuse(KText::_('COMMERCE2_STORE_ADDRESS_SAVE_FAILED'), 'addresses');
			return;
		}

		// Came from the cart exit: back there, with the new address chosen
		$returnLink = ConfigboxCommerce2CustomerArea::getReturnLink();
		if ($returnLink !== '') {
			$this->doneAndReturn(KText::_('COMMERCE2_STORE_ADDRESS_SAVED'), $returnLink.'&address_id='.$savedId);
			return;
		}

		// The list shows which one it was, and brings it into view (address_saved, address_added)
		$this->done(KText::_('COMMERCE2_STORE_ADDRESS_SAVED'), 'addresses', array('address_saved' => $savedId) + ($addressId ? array() : array('address_added' => 1)));
	}

	/**
	 * It worked, and the page it was opened from is next (the cart exit's "Add an address").
	 *
	 * @param string $message
	 * @param string $link A link of this component before routing (ConfigboxCommerce2CustomerArea::getReturnLink())
	 */
	protected function doneAndReturn($message, $link) {

		if (ConfigboxXhrFormHelper::isXhr()) {
			// Another page: the browser goes there (reload), its view is not put in place of this one
			$this->sendJsonResponse(ConfigboxXhrFormHelper::getDoneAnswer($message, $link, true));
			return;
		}

		KenedoPlatform::p()->sendSystemMessage($message, 'notice');
		$this->setRedirect(KLink::getRoute($link, false));
		$this->redirect();
	}

	/**
	 * The preferred currency ("Currency" card): the company's for its administrators, the account's own
	 * for a personal account. Empty = the store's default currency.
	 *
	 * @param string $tab The tab the form is on, and the one the answer leads back to
	 */
	protected function saveCurrency($tab = 'addresses') {

		try {
			ConfigboxDocumentCurrency::savePreference((int) ConfigboxUserHelper::getUserId(), KRequest::getString('preferred_currency_id', ''));
		}
		catch (KenedoValidationException $e) {
			$this->refuse($e->getMessage(), $tab, array('preferred_currency_id' => $e->getMessage()));
			return;
		}

		$this->done(KText::_('CURRENCY_PREFERRED_SAVED', 'The currency was saved.'), $tab);
	}

	/**
	 * The company account an administrator of it may ask a change for - or null, after answering with
	 * the refusal. Changing the company details is the administrators' (like its currency and who
	 * belongs to it); the store checks the request before anything changes.
	 *
	 * @return object|null #__cbx_company row
	 */
	protected function getCompanyForChangeRequest() {

		$partyId = (int) ConfigboxCommerce2Party::getCurrentPartyId();
		$membership = $partyId ? ConfigboxCommerce2Mandate::getMembership($partyId) : null;
		$company = $membership ? ConfigboxCommerce2Company::getCompanyForParty($partyId) : null;

		if (!$company || $company->company_type !== ConfigboxCommerce2Company::TYPE_DIRECT_CUSTOMER) {
			$this->refuse(KText::_('COMPANY_CHANGE_NOT_POSSIBLE', 'A change cannot be requested for this company.'), 'company');
			return null;
		}

		if ($membership->role !== ConfigboxCommerce2Mandate::ROLE_ADMIN) {
			$this->refuse(KText::_('COMPANY_CHANGE_ADMIN_ONLY', 'Only an administrator of your company account can request a change of the company details.'), 'company');
			return null;
		}

		return $company;
	}

	/**
	 * The company tab's "Edit company details": new values for the company's details, or only a
	 * message (ConfigboxCommerce2CompanyChange::file()). The company stays as it is until the store has
	 * checked the request; a request that waits is replaced.
	 */
	protected function requestCompanyChange() {

		$company = $this->getCompanyForChangeRequest();

		if (!$company) {
			return;
		}

		$values = array();

		foreach (array_keys(ConfigboxCommerce2CompanyChange::getFields($company->company_type)) as $name) {
			if (KRequest::getVar($name, null) !== null) {
				$values[$name] = KRequest::getString($name, '');
			}
		}

		try {
			ConfigboxCommerce2CompanyChange::file((int) $company->id, (int) ConfigboxCommerce2Party::getCurrentPartyId(), $values, KRequest::getString('change_message', ''));
		}
		catch (KenedoValidationException $e) {
			$this->refuse($e->getMessage(), 'company', ConfigboxXhrFormHelper::getIssues($e));
			return;
		}

		$this->done(KText::_('COMPANY_CHANGE_SENT', 'Your request was sent. We will let you know by e-mail once it is decided.'), 'company');
	}

	/** The company tab's "Withdraw" on a change request that waits. */
	protected function withdrawCompanyChange() {

		$company = $this->getCompanyForChangeRequest();

		if (!$company) {
			return;
		}

		try {
			ConfigboxCommerce2CompanyChange::withdraw((int) $company->id);
		}
		catch (KenedoValidationException $e) {
			$this->refuse($e->getMessage(), 'company');
			return;
		}

		$this->done(KText::_('COMPANY_CHANGE_WITHDRAWN', 'Your change request was withdrawn.'), 'company');
	}

	/**
	 * The signed-in person's own time zone ("Your time zone"). Empty = decided by their address again.
	 */
	protected function saveTimeZone() {

		$posted = trim(KRequest::getString('timezone', ''));

		if ($posted !== '' && !ConfigboxTimeZoneHelper::isValid($posted)) {
			$this->refuse(KText::_('TIMEZONE_INVALID', 'Please choose a time zone from the list.'), 'addresses', array('timezone' => KText::_('TIMEZONE_INVALID', 'Please choose a time zone from the list.')));
			return;
		}

		ConfigboxTimeZoneHelper::setCustomerZone((int) ConfigboxUserHelper::getUserId(), $posted);
		ConfigboxUserHelper::resetUserCache(ConfigboxUserHelper::getUserId());

		$this->done(KText::_('TIMEZONE_SAVED', 'Your time zone was saved.'), 'addresses');
	}

	/**
	 * The signed-in person's own buyer reference for e-invoices (the Leitweg-ID of German authorities). Empty: none.
	 */
	protected function saveBuyerReference() {

		$posted = trim(KRequest::getString('buyer_reference', ''));
		$partyId = (int) ConfigboxCommerce2Party::getCurrentPartyId();

		if ($partyId === 0) {
			$this->redirectToArea('addresses');
			return;
		}
		if (mb_strlen($posted) > 255) {
			$message = KText::_('BUYER_REFERENCE_TOO_LONG', 'The buyer reference can have at most 255 characters.');
			$this->refuse($message, 'addresses', array('buyer_reference' => $message));
			return;
		}

		$db = KenedoPlatform::getDb();
		$db->setPreparedQuery("UPDATE `#__cbx_party` SET `buyer_reference` = :value WHERE `id` = :id", array('value' => ($posted !== '') ? $posted : null, 'id' => $partyId));
		$db->query();

		$this->done(KText::_('BUYER_REFERENCE_SAVED', 'Your buyer reference was saved.'), 'addresses');
	}

	/**
	 * "You buy as" on the Overview: a private person or a company, with the company's name and VAT ID - kept for the
	 * next checkout and quote request (ConfigboxBuyerType::storeForParty(), source 'account'). Orders already placed
	 * keep theirs. A fixed type (company account, sales partner, PunchOut) has nothing to save.
	 */
	protected function saveBuyerType() {

		$partyId = (int) ConfigboxCommerce2Party::getCurrentPartyId();
		if ($partyId === 0) {
			$this->redirectToArea('overview');
			return;
		}

		$buyer = ConfigboxBuyerType::resolve($partyId, ConfigboxBuyerType::getPosted(), 'account');
		if ($buyer->fixed && $buyer->source !== 'store_fixed') {
			$this->redirectToArea('overview');
			return;
		}

		$issues = ConfigboxBuyerType::getIssues($buyer);
		if ($issues) {
			$fields = array();
			foreach ($issues as $issue) {
				$fields[$issue['field']] = $issue['message'];
			}
			$this->refuse(implode(' ', array_column($issues, 'message')), 'overview', $fields);
			return;
		}

		try {
			ConfigboxBuyerType::storeForParty($partyId, $buyer, 'account');
		}
		catch (KenedoValidationException $e) {
			$this->refuse(ConfigboxBuyerType::getRefusalMessage($e), 'overview');
			return;
		}

		$this->done(KText::_('BUYER_TYPE_SAVED', 'Saved. Your next orders and quotes start with this.'), 'overview');
	}

	/**
	 * Remove one of the signed-in person's addresses. Quotes and orders keep the address they were
	 * made with - it is written into them.
	 */
	protected function deleteAddress() {

		$partyId = (int) ConfigboxCommerce2Party::getCurrentPartyId();

		try {
			ConfigboxStorefrontCommerceHelper::deleteAddressForParty($partyId, KRequest::getInt('address_id'));
		}
		catch (KenedoValidationException $e) {
			$this->refuse($e->getMessage(), 'addresses');
			return;
		}

		// The list is brought into view (address_removed)
		$this->done(KText::_('COMMERCE2_CUSTOMER_ADDRESS_DELETED', 'The address was removed.'), 'addresses', array('address_removed' => 1));
	}

	/**
	 * Make one of the signed-in person's addresses the one offered first - for invoices (`use` =
	 * billing), for deliveries (shipping), or both.
	 */
	protected function makeAddressDefault() {

		$partyId = (int) ConfigboxCommerce2Party::getCurrentPartyId();

		try {
			ConfigboxStorefrontCommerceHelper::setDefaultAddressForParty($partyId, KRequest::getInt('address_id'), KRequest::getKeyword('use', ''));
		}
		catch (KenedoValidationException $e) {
			$this->refuse($e->getMessage(), 'addresses');
			return;
		}

		$this->done(KText::_('COMMERCE2_STORE_ADDRESS_SAVED'), 'addresses');
	}

	// ================================================================================================
	// The answers of the tasks that change something
	// ================================================================================================

	/** The services' address fields by the names the address form posts them under. */
	const ADDRESS_FIELD_MAP = array(
		'recipient_name' => 'address_recipient_name',
		'line1'        => 'address_line1',
		'line2'        => 'address_line2',
		'city'         => 'address_city',
		'postal_code'  => 'address_postal_code',
		'country_code' => 'address_country_id',
		'label'        => 'address_label',
		'organization' => 'address_organization',
		'state'        => 'address_state_id',
		'county'       => 'address_county_id',
	);

	/**
	 * Puts a saved cart into the cart. Where the cart holds something, it is replaced only after the question on the
	 * page (configbox/savedcarts asks in a dialog; without JavaScript the tab asks at the saved cart, confirm=<id>).
	 */
	protected function openSavedCart() {

		$orderId = KRequest::getInt('saved_id');

		if (ConfigboxSavedCarts::countCurrentLines() && KRequest::getInt('replace') !== 1) {
			$this->setRedirect(KLink::getRoute(ConfigboxCommerce2CustomerArea::getAreaLink('savedcarts', array('confirm' => $orderId)), false));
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

	/**
	 * @return bool Whether the request carries the form token; when not, the refusal is answered.
	 */
	protected function checkToken() {

		if (ConfigboxXhrFormHelper::hasValidToken()) {
			return true;
		}

		$this->refuse(ConfigboxFormTokenHelper::getRefusalMessage());
		return false;
	}

	/**
	 * It worked: the page's script is told which page to show now, the plain form is sent there with
	 * the sentence as a message.
	 *
	 * @param string $message
	 * @param string $tab
	 * @param array  $params
	 */
	protected function done($message, $tab = '', array $params = array()) {

		if (ConfigboxXhrFormHelper::isXhr()) {
			$link = ($this->applyReturnsToRequestPage || KenedoPlatform::p()->isLoggedIn() == false)
				? ConfigboxCommerce2CustomerArea::getRequestLink()
				: ConfigboxCommerce2CustomerArea::getAreaLink($tab, $params);
			$this->sendJsonResponse(ConfigboxXhrFormHelper::getDoneAnswer($message, $link));
			return;
		}

		KenedoPlatform::p()->sendSystemMessage($message, 'notice');
		$this->redirectToArea($tab, $params);
	}

	/**
	 * It was refused: the script gets the sentence and the fields it is about, the plain form goes
	 * back with the sentence.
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

	// ================================================================================================
	// The request for a company account
	// ================================================================================================

	/**
	 * File the request for a company account. The store decides; until then the person orders as a
	 * private customer. A visitor gets a shop account with it and is signed in.
	 */
	function apply() {

		// Not taken where company accounts are set up at once, nor where the store sells to no direct customers.
		if (ConfigboxCommerce2CustomerArea::isOnRequest() == false || ConfigboxCommerce2CustomerArea::isEnabled() == false) {
			$this->redirectToArea(ConfigboxCommerce2CustomerArea::isEnabled() ? 'company' : '');
			return;
		}

		// Sent from the request page, the answer shows there - a visitor cannot see the area.
		$this->applyReturnsToRequestPage = (KRequest::getKeyword('from', '') === 'request');

		if ($this->checkToken() == false) {
			return;
		}

		$fields = array();

		foreach (array_keys(ConfigboxCommerce2CustomerArea::getRequestFields()) as $name) {
			$fields[$name] = KRequest::getString($name, '');
		}

		// Somebody without an account asks for one along with the request.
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
				if (trim($fields[$field]) === '') {
					$fields[$field] = $account[$from];
				}
			}
		}

		// Everything that is missing or wrong, in one go, and all of it before an account exists -
		// nobody gets one for a form that is then refused.
		$issues = $isVisitor ? ConfigboxCommerce2CustomerArea::getAccountIssues($account, $password, KRequest::getString('account_password2', '')) : array();

		try {
			ConfigboxCommerce2CustomerArea::validateRequest($fields);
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

			KSession::set('commerce2_customer_request', array_merge($fields, $account));
			KSession::set('commerce2_customer_request_issues', $issues);
			$this->redirectToArea('company');
			return;
		}

		try {

			$partyId = $isVisitor
				? ConfigboxCommerce2CustomerArea::registerApplicant($account, $password)
				: (int) ConfigboxCommerce2Party::resolveOrCreateCurrentParty();

			ConfigboxCommerce2CustomerArea::apply($partyId, $fields);
			KSession::delete('commerce2_customer_request');
		}
		catch (KenedoValidationException $e) {

			if (ConfigboxXhrFormHelper::isXhr()) {
				$this->sendJsonResponse(ConfigboxXhrFormHelper::getRefusedAnswer($e->getMessage(), ConfigboxXhrFormHelper::getIssues($e)));
				return;
			}

			// Nobody types a company's details twice: the form comes back filled in (not the password).
			KSession::set('commerce2_customer_request', array_merge($fields, $account));
			KenedoPlatform::p()->sendSystemMessage($e->getMessage(), 'error');
			$this->redirectToArea('company');
			return;
		}
		catch (Exception $e) {
			KLog::log('Company account request failed: '.$e->getMessage(), 'error');
			$this->refuse(KText::_('COMMERCE2_CUSTOMER_REQUEST_FAILED', 'Your request could not be saved. Please try again.'), 'company');
			return;
		}

		$message = KText::_('COMMERCE2_CUSTOMER_REQUEST_RECEIVED', 'Thank you. We have your request for a company account and get back to you by e-mail.');

		// A visitor was just given an account and signed in: the whole site changes around the page
		// (the sign-in link, the menu), so the script loads it rather than putting the view in place.
		if ($isVisitor && ConfigboxXhrFormHelper::isXhr()) {
			KenedoPlatform::p()->sendSystemMessage($message, 'notice');
			$this->sendJsonResponse(ConfigboxXhrFormHelper::getDoneAnswer($message, ConfigboxCommerce2CustomerArea::getRequestLink(), true));
			return;
		}

		$this->done($message, 'company');
	}

	/**
	 * @param string $tab    The tab to land on, '' for the area's first
	 * @param array  $params Further link parameters (see ConfigboxCommerce2CustomerArea::getAreaLink())
	 */
	protected function redirectToArea($tab = '', array $params = array()) {

		if ($this->applyReturnsToRequestPage || KenedoPlatform::p()->isLoggedIn() == false) {
			$this->setRedirect(KLink::getRoute(ConfigboxCommerce2CustomerArea::getRequestLink(), false));
			$this->redirect();
			return;
		}

		$this->setRedirect(KLink::getRoute(ConfigboxCommerce2CustomerArea::getAreaLink($tab, $params), false));
		$this->redirect();
	}

}
