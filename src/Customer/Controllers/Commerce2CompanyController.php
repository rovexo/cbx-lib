<?php

namespace Rovexo\CbxCore\Customer\Controllers;

use ConfigboxCommerce2CustomerArea;
use ConfigboxCommerce2Mandate;
use ConfigboxCommerce2Party;
use ConfigboxCommerce2Settings;
use ConfigboxFormTokenHelper;
use ConfigboxXhrFormHelper;
use Exception;
use KenedoPlatform;
use KRequest;
use Rovexo\CbxCore\Customer\Controllers\Commerce2CompanyController as ConfigboxControllerCommerce2Company;
use Rovexo\CbxCore\Customer\Views\Commerce2CompanyView as ConfigboxViewCommerce2Company;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Errors\ValidationException as KenedoValidationException;
use Rovexo\CbxCore\Framework\Http\Link as KLink;
use Rovexo\CbxCore\Framework\Logging\Log as KLog;
use Rovexo\CbxCore\Framework\Mvc\Controller as KenedoController;
use Rovexo\CbxCore\Framework\Mvc\View as KenedoView;
use Rovexo\CbxCore\Framework\Texts\Text as KText;
use Rovexo\CbxCore\Sales\Views\Commerce2UnavailableView as ConfigboxViewCommerce2Unavailable;

use function sprintf;

/**
 * ConfigboxControllerCommerce2Company — the storefront's company account.
 *
 * A buying company is several people of one customer who see each other's quotes and orders, each
 * with a say in how much they may order by themselves. The page:
 *   - nobody's company yet → what it is, and the form to set one up (create)
 *   - a member             → the colleagues and what each may do, the orders waiting for approval;
 *                            an administrator also adds, changes and removes colleagues
 *
 * Deciding an approval itself happens on the quote (commerce2quotes::decideApproval), where the
 * approver sees what they are approving.
 *
 * Every task runs guard() first: Commerce 2 on, signed in, the form token (ConfigboxFormTokenHelper).
 * The acting party comes from the session. The forms are sent by configbox/xhrforms, which gets JSON
 * (ConfigboxXhrFormHelper); without the script they post the plain way and come back to the tab.
 *
 * @see ConfigboxCommerce2Mandate
 */
#[LegacyName('ConfigboxControllerCommerce2Company')]
class Commerce2CompanyController extends KenedoController {

	/** The short name: in addresses, permissions, template folders. It does not change with the name of the class. */
	public const SLUG = 'commerce2company';

	protected function getDefaultModel() {
		return NULL;
	}

	/**
	 * @return ConfigboxViewCommerce2Company
	 */
	protected function getDefaultView() {
		return KenedoView::getView('ConfigboxViewCommerce2Company');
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

		// The company page is the customer area's company tab now; this address keeps working.
		$this->redirectToPage();
	}

	/**
	 * @return int|false The acting party id, or false once the refusal is answered: Commerce 2 off,
	 *                   nobody signed in, or - for a task that changes something - no form token.
	 */
	protected function guard() {

		if (ConfigboxCommerce2Settings::isEnabled() == false) {
			if (ConfigboxXhrFormHelper::isXhr()) {
				$this->sendJsonResponse(ConfigboxXhrFormHelper::getRefusedAnswer(KText::_('COMMERCE2_STORE_NOT_LOGGED_IN')));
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

		if (ConfigboxXhrFormHelper::hasValidToken() == false) {
			$this->refuse(ConfigboxFormTokenHelper::getRefusalMessage());
			return false;
		}

		try {
			return (int) ConfigboxCommerce2Party::resolveOrCreateCurrentParty();
		}
		catch (KenedoValidationException $e) {
			$this->refuse($e->getMessage());
			return false;
		}
	}

	/** Set up the company account, with the signed-in person as its administrator. */
	function create() {

		$partyId = $this->guard();
		if ($partyId === false) {
			return;
		}

		// A store that sells to no direct customers sets up no company accounts for them.
		if (ConfigboxCommerce2CustomerArea::isEnabled() == false) {
			$this->refuse(KText::_('COMMERCE2_CUSTOMER_CREATE_OFF', 'This store does not set up company accounts.'));
			return;
		}

		// Where company accounts are asked for, nobody sets one up themselves.
		if (ConfigboxCommerce2CustomerArea::isOnRequest()) {
			$this->refuse(KText::_('COMMERCE2_CUSTOMER_CREATE_ON_REQUEST', 'Company accounts are set up by us. Please send a request.'));
			return;
		}

		try {
			ConfigboxCommerce2Mandate::createCompany($partyId, KRequest::getString('company_name', ''), KRequest::getString('company_tax_id', ''));
		}
		catch (KenedoValidationException $e) {
			$this->refuse($e->getMessage(), ConfigboxXhrFormHelper::getIssues($e));
			return;
		}
		catch (Exception $e) {
			KLog::log('Creating a company account failed: '.$e->getMessage(), 'error');
			$this->refuse(KText::_('COMMERCE2_COMPANY_SAVE_FAILED', 'That could not be saved.'));
			return;
		}

		$this->done(KText::_('COMMERCE2_COMPANY_CREATED', 'Your company account is set up. Add your colleagues below.'));
	}

	/**
	 * Add a colleague by the e-mail of their shop account, or change what one may do - a member's Edit
	 * posts `member_party_id` instead of the e-mail. Role, limits and "may set up AI agents" are
	 * checked by ConfigboxCommerce2Mandate::setMemberMandate(), the rule the back office uses too.
	 */
	function saveMember() {

		$partyId = $this->guard();
		if ($partyId === false) {
			return;
		}

		try {
			ConfigboxCommerce2Mandate::saveMember(
				$partyId,
				KRequest::getString('member_email', ''),
				KRequest::getKeyword('member_role', ConfigboxCommerce2Mandate::ROLE_BUYER),
				KRequest::getString('order_limit_net', ''),
				KRequest::getString('order_limit_month_net', ''),
				KRequest::getString('agents_allowed', ''),
				KRequest::getInt('member_party_id')
			);
		}
		catch (KenedoValidationException $e) {
			$this->refuse($e->getMessage(), ConfigboxXhrFormHelper::getIssues($e));
			return;
		}
		catch (Exception $e) {
			KLog::log('Saving a company member failed: '.$e->getMessage(), 'error');
			$this->refuse(KText::_('COMMERCE2_COMPANY_SAVE_FAILED', 'That could not be saved.'));
			return;
		}

		$this->done(KText::_('COMMERCE2_COMPANY_MEMBER_SAVED', 'Saved.'));
	}

	function removeMember() {

		$partyId = $this->guard();
		if ($partyId === false) {
			return;
		}

		try {
			$moved = ConfigboxCommerce2Mandate::removeMember($partyId, KRequest::getInt('member_party_id'));
		}
		catch (KenedoValidationException $e) {
			$this->refuse($e->getMessage());
			return;
		}
		catch (Exception $e) {
			KLog::log('Removing a company member failed: '.$e->getMessage(), 'error');
			$this->refuse(KText::_('COMMERCE2_COMPANY_SAVE_FAILED', 'That could not be saved.'));
			return;
		}

		$message = KText::_('COMMERCE2_COMPANY_MEMBER_REMOVED', 'Your colleague no longer belongs to the company account.');

		$what = ConfigboxCommerce2Mandate::describeCounts($moved);

		if ($what !== '') {
			$message .= ' '.sprintf(KText::_('COMMERCE2_COMPANY_MEMBER_REMOVED_HANDED', 'Their %s are yours now.'), $what);
		}

		$this->done($message);
	}

	/**
	 * Suspend a colleague: they cannot sign in until an administrator reactivates them; their
	 * sessions end and their API keys and AI agents are refused meanwhile (ConfigboxCommerce2Mandate).
	 */
	function suspendMember() {

		$partyId = $this->guard();
		if ($partyId === false) {
			return;
		}

		try {
			ConfigboxCommerce2Mandate::suspendMember($partyId, KRequest::getInt('member_party_id'));
		}
		catch (KenedoValidationException $e) {
			$this->refuse($e->getMessage());
			return;
		}
		catch (Exception $e) {
			KLog::log('Suspending a company member failed: '.$e->getMessage(), 'error');
			$this->refuse(KText::_('COMMERCE2_COMPANY_SAVE_FAILED', 'That could not be saved.'));
			return;
		}

		$this->done(KText::_('COMMERCE2_COMPANY_MEMBER_SUSPENDED', 'Suspended. Your colleague cannot sign in until you reactivate the account.'));
	}

	/** Lift a colleague's suspension. */
	function reactivateMember() {

		$partyId = $this->guard();
		if ($partyId === false) {
			return;
		}

		try {
			ConfigboxCommerce2Mandate::reactivateMember($partyId, KRequest::getInt('member_party_id'));
		}
		catch (KenedoValidationException $e) {
			$this->refuse($e->getMessage());
			return;
		}
		catch (Exception $e) {
			KLog::log('Reactivating a company member failed: '.$e->getMessage(), 'error');
			$this->refuse(KText::_('COMMERCE2_COMPANY_SAVE_FAILED', 'That could not be saved.'));
			return;
		}

		$this->done(KText::_('COMMERCE2_COMPANY_MEMBER_REACTIVATED', 'Reactivated. Your colleague can sign in again.'));
	}

	/**
	 * It worked: the page's script (configbox/xhrforms) is told to show the company tab as it is now;
	 * the plain form is sent there with the sentence as a message.
	 *
	 * @param string $message
	 */
	protected function done($message) {

		if (ConfigboxXhrFormHelper::isXhr()) {
			$this->sendJsonResponse(ConfigboxXhrFormHelper::getDoneAnswer($message, ConfigboxCommerce2CustomerArea::getAreaLink('company')));
			return;
		}

		KenedoPlatform::p()->sendSystemMessage($message, 'notice');
		$this->redirectToPage();
	}

	/**
	 * It was refused: the script marks the fields named, the plain form goes back with the sentence.
	 *
	 * @param string   $message
	 * @param string[] $issues field name => message
	 */
	protected function refuse($message, array $issues = array()) {

		if (ConfigboxXhrFormHelper::isXhr()) {
			$this->sendJsonResponse(ConfigboxXhrFormHelper::getRefusedAnswer($message, $issues));
			return;
		}

		KenedoPlatform::p()->sendSystemMessage($message, 'error');
		$this->redirectToPage();
	}

	protected function redirectToPage() {
		$this->setRedirect(KLink::getRoute(ConfigboxCommerce2CustomerArea::getAreaLink('company'), false));
		$this->redirect();
	}

}
