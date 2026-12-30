<?php

namespace Rovexo\CbxCore\Sales\Controllers;

use Commerce2QuoteDocument;
use Commerce2QuoteService;
use ConfigboxApprovalDecidedException;
use ConfigboxApprovals;
use ConfigboxCommerce2Partner;
use ConfigboxCommerce2Settings;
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
use Rovexo\CbxCore\Framework\Texts\Text as KText;
use Rovexo\CbxCore\Sales\Controllers\QuotePricingController as ConfigboxControllerQuotepricing;
use Rovexo\CbxCore\Sales\Views\Commerce2UnavailableView as ConfigboxViewCommerce2Unavailable;
use Rovexo\CbxCore\Sales\Views\QuotePricingView as ConfigboxViewQuotepricing;

use function strtoupper;
use function trim;

/**
 * ConfigboxControllerQuotepricing — the storefront pages of manual pricing (view=quotepricing):
 *
 *   default   Quotes: every quote the person may see (automatic and manual pricing), with filters
 *   quote     one quote (`id`) with everything needed to price it: release the prices, or decline
 *             or return the request with a message to the customer; the store's internal note
 *
 * For the people with the permission "Price quotes" (ConfigboxQuotePricing) - regional sales managers
 * see and price their own sales partners' quotes only. A visitor goes to the sign-in first and comes
 * back to the page asked for (the e-mail's button leads here).
 *
 * Acting is a POST to the quote page with `act` = release | decline | note, sent by the page's script
 * without a page load (configbox/xhrforms) or as a plain form. Release and decline go through the
 * approvals model (ConfigboxApprovals::decide(TYPE_PRICE_RELEASE)) - first decision wins, and the same
 * release service as the back office and the API.
 */
#[LegacyName('ConfigboxControllerQuotepricing')]
class QuotePricingController extends KenedoController {

	/** The short name: in addresses, permissions, template folders. It does not change with the name of the class. */
	public const SLUG = 'quotepricing';

	protected function getDefaultModel() {
		return NULL;
	}

	/**
	 * @return ConfigboxViewQuotepricing
	 */
	protected function getDefaultView() {
		return KenedoView::getView('ConfigboxViewQuotepricing');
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

		$quoteId = (KRequest::getKeyword('layout', '') === 'quote') ? KRequest::getInt('id') : 0;

		// The staff of a back office with users of its own (Magento) sign in on this page
		KenedoController::getController('ConfigboxControllerStaffsignin')->serve(ConfigboxQuotePricing::getPageLink($quoteId), function() use ($quoteId) {
			$this->showPage($quoteId);
		});
	}

	/**
	 * The page for whoever the request works for: the signed-in account, or somebody of the staff (StaffAtWork).
	 *
	 * @param int $quoteId 0 for the list
	 */
	protected function showPage($quoteId) {

		$pageLink = ConfigboxQuotePricing::getPageLink($quoteId);

		if (Cbx::get(StaffAtWork::class)->isWorking() == false && KenedoPlatform::p()->isLoggedIn() == false) {

			if (ConfigboxXhrFormHelper::isXhr()) {
				$this->sendJsonResponse(ConfigboxXhrFormHelper::getRefusedAnswer(KText::_('QUOTE_PRICING_SIGN_IN_FIRST', 'Please sign in to see the quotes.')));
				return;
			}

			KenedoPlatform::p()->sendSystemMessage(KText::_('QUOTE_PRICING_SIGN_IN_FIRST', 'Please sign in to see the quotes.'), 'notice');
			$this->setRedirect(ConfigboxCommerce2Partner::getLoginUrl($pageLink));
			$this->redirect();
			return;
		}

		$act = KRequest::getKeyword('act', '');

		// The quote's PDF as the store sees it (`copy=customer`: a sales partner's copy for its customer).
		if ($act === 'pdf' && $quoteId) {
			$quote = ConfigboxQuotePricing::getQuoteRow($quoteId);
			if (!$quote || !ConfigboxQuotePricing::mayViewQuote($quote)) {
				$this->refuse(ConfigboxQuotePricing::getPageLink(), KText::_('QUOTE_PRICING_NOT_YOURS', 'This quote is not there, or not yours to price.'));
				return;
			}
			Commerce2QuoteDocument::send($quoteId, false);
			return;
		}

		if ($act !== '' && $quoteId) {
			if ($this->isPost()) {
				$this->act($act, $quoteId);
			}
			else {
				$this->redirectTo($pageLink);
			}
			return;
		}

		parent::display();
	}

	/**
	 * @param string $act release | prices | decline | note
	 * @param int    $quoteId
	 */
	protected function act($act, $quoteId) {

		$pageLink = ConfigboxQuotePricing::getPageLink($quoteId);

		if (ConfigboxXhrFormHelper::hasValidToken() == false) {
			$this->refuse($pageLink, ConfigboxFormTokenHelper::getRefusalMessage());
			return;
		}

		$quote = ConfigboxQuotePricing::getQuoteRow($quoteId);

		if (!$quote || !ConfigboxQuotePricing::mayViewQuote($quote)) {
			$this->refuse(ConfigboxQuotePricing::getPageLink(), KText::_('QUOTE_PRICING_NOT_YOURS', 'This quote is not there, or not yours to price.'));
			return;
		}

		try {

			switch ($act) {

				case 'release':
					// The one release every page uses (ConfigboxQuotePricing::releasePrices): a discount sent
					// along is saved first, then the approvals model releases (first decision wins).
					$discount = (KRequest::getVar('discount_pct', null) !== null) ? KRequest::getString('discount_pct', '') : null;
					$warning = ConfigboxQuotePricing::releasePrices($quoteId, KRequest::getVar('unit_price', array()), $discount, KRequest::getString('valid_until', ''), false, 'pricing_page');
					$this->done($pageLink, trim(KText::_('QUOTE_PRICING_DONE_RELEASED', 'The prices are released. The customer can see them now and accept the quote.').' '.$warning));
					return;

				case 'prices':
					// The same saving as the back office and the approvals page (ConfigboxQuotePricing::savePrices).
					$warning = ConfigboxQuotePricing::savePrices($quoteId, KRequest::getVar('unit_price', array()), KRequest::getString('discount_pct', ''), false, 'pricing_page');
					$this->done($pageLink, ($warning !== '') ? $warning : KText::_('LINE_PRICES_SAVED', 'The prices are saved.'));
					return;

				case 'decline':
					$outcome = (KRequest::getKeyword('outcome', '') === Commerce2QuoteService::DECLINE_RETURN) ? Commerce2QuoteService::DECLINE_RETURN : Commerce2QuoteService::DECLINE_FINAL;
					ConfigboxApprovals::decide(ConfigboxApprovals::TYPE_PRICE_RELEASE, $quoteId, false, KRequest::getString('store_message', ''), array('outcome' => $outcome));
					$this->done($pageLink, ($outcome === Commerce2QuoteService::DECLINE_RETURN)
						? KText::_('QUOTE_PRICING_DONE_RETURNED', 'Returned for changes. The customer got your message by e-mail and can amend the quote.')
						: KText::_('QUOTE_PRICING_DONE_DECLINED', 'Declined. The customer got your message by e-mail.'));
					return;

				case 'note':
					ConfigboxQuotePricing::setInternalNote($quoteId, KRequest::getString('internal_note', ''));
					$this->done($pageLink, KText::_('QUOTE_PRICING_DONE_NOTE', 'The internal note is saved.'));
					return;
			}

			$this->refuse($pageLink, KText::_('QUOTE_PRICING_UNKNOWN_ACT', 'That is not something this page can do.'));
		}
		catch (ConfigboxApprovalDecidedException $e) {
			$this->refuse($pageLink, KText::_('QUOTE_PRICING_DECIDED_ALREADY', 'Somebody else answered this quote request first. The page shows what was decided.'));
		}
		catch (KenedoValidationException $e) {
			$this->refuse($pageLink, $e->getMessage(), ConfigboxXhrFormHelper::getIssues($e));
		}
		catch (Exception $e) {
			KLog::log('Quote pricing: "'.$act.'" on quote '.$quoteId.' failed: '.$e->getMessage(), 'error');
			$this->refuse($pageLink, KText::_('QUOTE_PRICING_FAILED', 'That did not work. Please try again, or do it in the back office.'));
		}
	}

	/**
	 * @param string $pageLink
	 * @param string $message
	 */
	protected function done($pageLink, $message) {

		if (ConfigboxXhrFormHelper::isXhr()) {
			$this->sendJsonResponse(ConfigboxXhrFormHelper::getDoneAnswer($message, $pageLink));
			return;
		}

		KenedoPlatform::p()->sendSystemMessage($message, 'notice');
		$this->redirectTo($pageLink);
	}

	/**
	 * @param string   $pageLink
	 * @param string   $message
	 * @param string[] $issues
	 */
	protected function refuse($pageLink, $message, array $issues = array()) {

		if (ConfigboxXhrFormHelper::isXhr()) {
			$this->sendJsonResponse(ConfigboxXhrFormHelper::getRefusedAnswer($message, $issues));
			return;
		}

		KenedoPlatform::p()->sendSystemMessage($message, 'error');
		$this->redirectTo($pageLink);
	}

	/**
	 * @param string $link
	 */
	protected function redirectTo($link) {
		$this->setRedirect(KLink::getRoute($link, false));
		$this->redirect();
	}

	/**
	 * @return bool
	 */
	protected function isPost() {
		return (isset($_SERVER['REQUEST_METHOD']) && strtoupper((string) $_SERVER['REQUEST_METHOD']) === 'POST');
	}

}
