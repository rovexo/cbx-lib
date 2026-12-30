<?php

namespace Rovexo\CbxCore\Sales\Controllers;

use Commerce2QuoteService;
use ConfigboxApprovals;
use ConfigboxCommerce2ApprovalRequired;
use ConfigboxCommerce2Partner;
use ConfigboxCommerce2Settings;
use ConfigboxCommerce2Territory;
use ConfigboxCompanyFromRequest;
use ConfigboxFormTokenHelper;
use ConfigboxQuotePricing;
use ConfigboxXhrFormHelper;
use Exception;
use KenedoPlatform;
use KRequest;
use Rovexo\CbxCore\Access\Website\StaffAtWork;
use Rovexo\CbxCore\Cbx;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Errors\ValidationException as KenedoValidationException;
use Rovexo\CbxCore\Framework\Http\Link as KLink;
use Rovexo\CbxCore\Framework\Logging\Log as KLog;
use Rovexo\CbxCore\Framework\Mvc\Controller as KenedoController;
use Rovexo\CbxCore\Framework\Mvc\View as KenedoView;
use Rovexo\CbxCore\Framework\Properties\Types\SalesterritoriesProperty as KenedoPropertySalesterritories;
use Rovexo\CbxCore\Framework\Texts\Text as KText;
use Rovexo\CbxCore\Sales\Controllers\ApprovalsController as ConfigboxControllerApprovals;
use Rovexo\CbxCore\Sales\Views\ApprovalsView as ConfigboxViewApprovals;
use Rovexo\CbxCore\Sales\Views\Commerce2UnavailableView as ConfigboxViewCommerce2Unavailable;

use function array_values;
use function implode;
use function in_array;
use function rawurlencode;
use function strtoupper;
use function trim;

/**
 * ConfigboxControllerApprovals — the storefront page Approvals (view=approvals).
 *
 * Everybody who decides approvals finds here what waits for THEM - ConfigboxApprovals::getPending():
 * the store's staff, regional sales managers (their own sales partners), the store's approvers without
 * a back-office login, and the approvers of a customer's company (orders above a limit). Anybody else
 * signed in sees that nothing waits for them. A visitor goes to the sign-in first.
 *
 * The page can be a menu item (type "Approvals", access level "Approvers", made by the setup
 * checklist). Deciding is a POST to the page with `act=decide` - sent by the page's script without a
 * page load (configbox/xhrforms), or as a plain form - and goes through ConfigboxApprovals::decide(),
 * the same as in the back office: first decision wins.
 */
#[LegacyName('ConfigboxControllerApprovals')]
class ApprovalsController extends KenedoController {

	/** The short name: in addresses, permissions, template folders. It does not change with the name of the class. */
	public const SLUG = 'approvals';

	protected function getDefaultModel() {
		return NULL;
	}

	/**
	 * @return ConfigboxViewApprovals
	 */
	protected function getDefaultView() {
		return KenedoView::getView('ConfigboxViewApprovals');
	}

	protected function getDefaultViewList() {
		return NULL;
	}

	protected function getDefaultViewForm() {
		return NULL;
	}

	function display() {

		if (ConfigboxCommerce2Settings::isEnabled() == false) {
			ConfigboxViewCommerce2Unavailable::show(ConfigboxViewCommerce2Unavailable::AREA_CUSTOMER);
			return;
		}

		// The staff of a back office with users of its own (Magento) sign in on this page
		KenedoController::getController('ConfigboxControllerStaffsignin')->serve(ConfigboxApprovals::getPageLink(), function() {
			$this->showPage();
		});
	}

	/**
	 * The page for whoever the request works for: the signed-in account, or somebody of the staff (StaffAtWork).
	 */
	protected function showPage() {

		$isSignedIn = (Cbx::get(StaffAtWork::class)->isWorking() || KenedoPlatform::p()->isLoggedIn());

		if (ConfigboxXhrFormHelper::isXhr() && $isSignedIn == false) {
			$this->sendJsonResponse(ConfigboxXhrFormHelper::getRefusedAnswer(KText::_('APPROVALS_SIGN_IN_FIRST', 'Please sign in to see the approvals that wait for you.')));
			return;
		}

		if ($isSignedIn == false) {
			KenedoPlatform::p()->sendSystemMessage(KText::_('APPROVALS_SIGN_IN_FIRST', 'Please sign in to see the approvals that wait for you.'), 'notice');
			$this->setRedirect(ConfigboxCommerce2Partner::getLoginUrl(ConfigboxApprovals::getPageLink()));
			$this->redirect();
			return;
		}

		// The form of a new company, for the dialog: the form itself, and what its territories field asks.
		if (in_array(KRequest::getKeyword('act', ''), array('company_form', 'territory_regions', 'territory_overlaps'), true)) {
			$this->answerCompanyForm(KRequest::getKeyword('act', ''));
			return;
		}

		if (KRequest::getKeyword('act', '') === 'decide') {
			if ($this->isPost()) {
				$this->decide();
			}
			else {
				$this->redirectToPage();
			}
			return;
		}

		parent::display();
	}

	/**
	 * "A new company" for an account request: `act=company_form` answers with the whole company form, filled in
	 * from the request (view companyrequestform); the other two answer the territories field in it, as the
	 * back office's tasks companies.regions and companies.territoryOverlaps do. All only for somebody who may
	 * decide the request `approval_type` / `approval_id` now.
	 *
	 * @param string $act
	 */
	protected function answerCompanyForm($act) {

		$type = KRequest::getKeyword('approval_type', '');
		$id = KRequest::getInt('approval_id');
		$request = ConfigboxCompanyFromRequest::isCompanyRequestType($type) ? ConfigboxApprovals::getRow($type, $id) : null;

		if (!$request || ConfigboxApprovals::getBlocker($type, $request) !== '') {
			throw new Exception(KText::_('APPROVALS_NOT_YOURS', 'This approval is not yours to give.'), 403);
		}

		if ($act === 'territory_regions') {
			$this->sendJsonResponse((object) ConfigboxCommerce2Territory::getRegions(KRequest::getString('country', '')));
			return;
		}

		if ($act === 'territory_overlaps') {
			$this->sendJsonResponse(ConfigboxCommerce2Territory::describeTerritories(0, KenedoPropertySalesterritories::cleanCodes(KRequest::getString('codes', ''))));
			return;
		}

		$link = ConfigboxApprovals::getPageLink();
		$named = '&approval_type='.$type.'&approval_id='.$id.'&output_mode=view_only';

		$view = KenedoView::getView('ConfigboxViewCompanyrequestform');
		$view->prepareFor($type, $request, KLink::getRoute($link, false), array(
			'act'           => 'decide',
			'approval_type' => $type,
			'approval_id'   => $id,
			'decision'      => 'approve',
			'mode'          => 'new',
		), array(
			'regions'  => KLink::getRoute($link.'&act=territory_regions'.$named, false),
			'overlaps' => KLink::getRoute($link.'&act=territory_overlaps'.$named, false),
		));
		$view->display();
	}

	/**
	 * Approve or decline one approval: `approval_type`, `approval_id`, `decision` (approve | decline),
	 * `decision_note`; for account requests which company (readMode(), readChosenCompanyId()), and with
	 * `company_form=1` the new company's form.
	 */
	protected function decide() {

		if (ConfigboxXhrFormHelper::hasValidToken() == false) {
			$this->refuse(ConfigboxFormTokenHelper::getRefusalMessage());
			return;
		}

		$type = KRequest::getKeyword('approval_type', '');
		$id = KRequest::getInt('approval_id');
		$decision = KRequest::getKeyword('decision', '');

		// "Apply" of "Adjust before deciding": the quote's prices, discount and note change, nothing is decided.
		if (KRequest::getInt('adjust', 0) === 1) {
			$this->adjust($type, $id);
			return;
		}

		// A quote request answered without prices: final (declined) or back for changes (returned). The
		// button itself says which - a "Return for changes" that counted on a script to say so declined
		// the quote for good when it was clicked before the script was there.
		$outcome = KRequest::getKeyword('outcome', 'declined');

		if ($decision === 'return') {
			$decision = 'decline';
			$outcome = Commerce2QuoteService::DECLINE_RETURN;
		}

		if (!in_array($decision, array('approve', 'decline'), true)) {
			$this->refuse(KText::_('COMMERCE2_PARTNER_DECIDE_INVALID', 'Choose to approve or to decline.'));
			return;
		}

		try {

			// A quote's prices are released the way every page releases them (ConfigboxQuotePricing):
			// with the prices, discount and validity as adjusted here.
			if ($type === ConfigboxApprovals::TYPE_PRICE_RELEASE && $decision === 'approve') {
				$this->saveInternalNote($id);
				$discount = (KRequest::getVar('discount_pct', null) !== null) ? KRequest::getString('discount_pct', '') : null;
				$warning = ConfigboxQuotePricing::releasePrices($id, KRequest::getVar('unit_price', array()), $discount, KRequest::getString('valid_until', ''), false, 'approvals_page');
				$this->done(trim(KText::_('QUOTE_PRICING_DONE_RELEASED', 'The prices are released. The customer can see them now and accept the quote.').' '.$warning));
				return;
			}

			$result = ConfigboxApprovals::decide($type, $id, ($decision === 'approve'), KRequest::getString('decision_note', ''), array(
				'mode'                => $this->readMode(),
				'existing_partner_id' => $this->readChosenCompanyId(),
				'company_name'        => KRequest::getString('company_name', $this->getRequestedCompanyName($type, $id)),
				'company_data'        => $this->readCompanyForm($type, $id),
				'reason'              => 'approvals_page',
				'outcome'             => $outcome,
			));

			$message = ($decision === 'approve')
				? KText::_('APPROVALS_DONE_APPROVED', 'Approved. The person who asked is told by e-mail.')
				: KText::_('APPROVALS_DONE_DECLINED', 'Declined. The person who asked is told by e-mail.');

			if ($type === ConfigboxApprovals::TYPE_PRICE_RELEASE && $decision === 'decline' && $outcome === Commerce2QuoteService::DECLINE_RETURN) {
				$message = KText::_('QUOTE_PRICING_DONE_RETURNED', 'Returned for changes. The customer got your message by e-mail and can amend the quote.');
			}

			if ($type === ConfigboxApprovals::TYPE_AGENT_ORDER && $decision === 'approve' && $result['orderId']) {
				$message = KText::_('AGENT_ORDER_APPROVED_MESSAGE', 'Approved - it is an order now. The customer was told by e-mail.');
			}
			elseif ($type === ConfigboxApprovals::TYPE_AGENT_ORDER && $decision === 'approve') {
				$message = KText::_('AGENT_ORDER_APPROVED_CHECKOUT_MESSAGE', 'Approved. The customer pays first: they got the checkout link by e-mail, and it is ordered once it is paid.');
			}

			$this->done($message);
		}
		catch (ConfigboxCommerce2ApprovalRequired $e) {
			$this->done(KText::_('APPROVALS_DONE_STORE_NEXT', 'Approved. An AI agent placed this order, so it now waits for the store\'s approval.'));
		}
		catch (KenedoValidationException $e) {
			$this->refuse($e->getMessage(), ConfigboxXhrFormHelper::getIssues($e));
		}
		catch (Exception $e) {
			KLog::log('Deciding approval '.$type.' '.$id.' on the Approvals page failed: '.$e->getMessage(), 'error');
			$this->refuse(KText::_('APPROVALS_DECIDE_FAILED', 'That did not work. Please try again, or decide it in the back office.'));
		}
	}

	/**
	 * The page sends `company_choice` (match | new | other); `mode` (existing | new) with `existing_partner_id` says
	 * the same for a client of its own.
	 *
	 * @return string existing | new
	 */
	protected function readMode() {
		$choice = KRequest::getKeyword('company_choice', '');
		return ($choice === '') ? KRequest::getKeyword('mode', 'existing') : (($choice === 'new') ? 'new' : 'existing');
	}

	/** @return int The store's company the person is approved for */
	protected function readChosenCompanyId() {
		return (KRequest::getKeyword('company_choice', '') === 'match') ? KRequest::getInt('match_partner_id') : KRequest::getInt('existing_partner_id');
	}

	/** @return string What the person called their company, '' where the request is not about an account */
	protected function getRequestedCompanyName($type, $id) {
		$request = ConfigboxCompanyFromRequest::isCompanyRequestType($type) ? ConfigboxApprovals::getRow($type, $id) : null;
		return $request ? (string) $request->company_name : '';
	}

	/**
	 * @param string $type
	 * @param int    $id
	 * @return object|null The company as its form was filled in; null when the form was not part of the request
	 */
	protected function readCompanyForm($type, $id) {

		if (KRequest::getInt('company_form', 0) !== 1 || !ConfigboxCompanyFromRequest::isCompanyRequestType($type)) {
			return null;
		}

		$request = ConfigboxApprovals::getRow($type, $id);

		return $request ? ConfigboxCompanyFromRequest::readPosted($type, $request) : null;
	}

	/**
	 * "Adjust before deciding" of a quote that waits for prices: `unit_price[<line id>]`, `discount_pct`
	 * and `internal_note`, saved the way the back office and the pricing page save them
	 * (ConfigboxQuotePricing::savePrices(), ConfigboxQuotePricing::setInternalNote()). The page comes back
	 * with the quote's panel open.
	 *
	 * @param string $type
	 * @param int    $id
	 */
	protected function adjust($type, $id) {

		if ($type !== ConfigboxApprovals::TYPE_PRICE_RELEASE) {
			$this->refuse(KText::_('QUOTE_PRICING_UNKNOWN_ACT', 'That is not something this page can do.'));
			return;
		}

		$quote = ConfigboxQuotePricing::getQuoteRow($id);

		if (!$quote || !ConfigboxQuotePricing::mayViewQuote($quote)) {
			$this->refuse(KText::_('QUOTE_PRICING_NOT_YOURS', 'This quote is not there, or not yours to price.'));
			return;
		}

		try {
			// Without leave to set prices the panel carries the note alone; prices sent anyway are refused.
			$warning = '';
			if (KRequest::getVar('unit_price', null) !== null || KRequest::getVar('discount_pct', null) !== null) {
				$warning = ConfigboxQuotePricing::savePrices($id, KRequest::getVar('unit_price', array()), KRequest::getString('discount_pct', ''), false, 'approvals_page');
			}
			$this->saveInternalNote($id);
			$this->done(($warning !== '') ? $warning : KText::_('APPROVALS_ADJUST_SAVED', 'Your changes are saved. The customer sees no prices until you release them.'), ConfigboxApprovals::getPageLink().'&open='.rawurlencode($type.'-'.(int) $id));
		}
		catch (KenedoValidationException $e) {
			$messages = array_values($e->getMessagesByField());
			$this->refuse(($e->getMessage() !== '') ? $e->getMessage() : implode(' ', $messages), ConfigboxXhrFormHelper::getIssues($e));
		}
		catch (Exception $e) {
			KLog::log('Adjusting quote '.$id.' on the Approvals page failed: '.$e->getMessage(), 'error');
			$this->refuse(KText::_('LINE_PRICES_FAILED', 'The prices could not be saved.'));
		}
	}

	/**
	 * The store's internal note of a quote, when the form carried it (`internal_note`).
	 *
	 * @param int $quoteId
	 */
	protected function saveInternalNote($quoteId) {
		if (KRequest::getVar('internal_note', null) !== null) {
			ConfigboxQuotePricing::setInternalNote($quoteId, KRequest::getString('internal_note', ''));
		}
	}

	/**
	 * @param string $message
	 * @param string $link Where to go then, before routing ('' for the page)
	 */
	protected function done($message, $link = '') {

		// Decided on its row (configbox/requestRows): the row says it, the page stays.
		if (KRequest::getInt('ajax', 0) === 1) {
			$this->sendJsonResponse(ConfigboxXhrFormHelper::getDecidedAnswer($message));
			return;
		}

		$link = ($link !== '') ? $link : ConfigboxApprovals::getPageLink();

		if (ConfigboxXhrFormHelper::isXhr()) {
			$this->sendJsonResponse(ConfigboxXhrFormHelper::getDoneAnswer($message, $link));
			return;
		}

		KenedoPlatform::p()->sendSystemMessage($message, 'notice');
		$this->setRedirect(KLink::getRoute($link, false));
		$this->redirect();
	}

	/**
	 * @param string   $message
	 * @param string[] $issues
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
		$this->setRedirect(KLink::getRoute(ConfigboxApprovals::getPageLink(), false));
		$this->redirect();
	}

	/**
	 * @return bool
	 */
	protected function isPost() {
		return (isset($_SERVER['REQUEST_METHOD']) && strtoupper((string) $_SERVER['REQUEST_METHOD']) === 'POST');
	}

}
