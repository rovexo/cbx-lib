<?php

namespace Rovexo\CbxCore\Sales\Controllers;

use Commerce2QuoteDocument;
use Commerce2QuoteService;
use ConfigboxApprovalDecidedException;
use ConfigboxApprovals;
use ConfigboxCommerce2ManagerScope;
use ConfigboxConfigurationCodes;
use ConfigboxFormTokenHelper;
use ConfigboxLinePrices;
use ConfigboxQuotePricing;
use Exception;
use KenedoPlatform;
use KRequest;
use Rovexo\CbxCore\Cbx;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Events\Observers as KenedoObserver;
use Rovexo\CbxCore\Framework\Errors\ValidationException as KenedoValidationException;
use Rovexo\CbxCore\Framework\Http\Link as KLink;
use Rovexo\CbxCore\Framework\Logging\Log as KLog;
use Rovexo\CbxCore\Framework\Mvc\Controller as KenedoController;
use Rovexo\CbxCore\Framework\Mvc\Model as KenedoModel;
use Rovexo\CbxCore\Framework\Mvc\View as KenedoView;
use Rovexo\CbxCore\Framework\Texts\Text as KText;
use Rovexo\CbxCore\Sales\Controllers\QuotesController as ConfigboxControllerQuotes;
use Rovexo\CbxCore\Sales\Delivery\QuoteDelivery;
use Rovexo\CbxCore\Sales\Models\QuoteModel as ConfigboxModelQuote;
use Rovexo\CbxCore\Sales\Views\QuotesView as ConfigboxViewQuotes;
use Rovexo\CbxCore\Sales\Views\QuoteView as ConfigboxViewQuote;

use function array_values;
use function implode;
use function in_array;
use function strtoupper;
use function trim;

/**
 * ConfigboxControllerQuotes — admin CRUD controller for Commerce 2 quotes.
 * Metadata-driven Kenedo admin controller (list + form rendered from the model's getPropertyDefinitions()).
 */
#[LegacyName('ConfigboxControllerQuotes')]
class QuotesController extends KenedoController {

	/** The short name: in addresses, permissions, template folders. It does not change with the name of the class. */
	public const SLUG = 'quotes';

	/** @return ConfigboxModelQuote */
	protected function getDefaultModel() {
		return KenedoModel::getModel('ConfigboxModelQuote');
	}

	protected function getDefaultView() {
		return $this->getDefaultViewList();
	}

	/** @return ConfigboxViewQuotes */
	protected function getDefaultViewList() {
		return KenedoView::getView('ConfigboxViewQuotes');
	}

	/** @return ConfigboxViewQuote */
	protected function getDefaultViewForm() {
		return KenedoView::getView('ConfigboxViewQuote');
	}

	/**
	 * Back office, every task. The name carries no `admin` prefix: this declaration makes the quote list
	 * and form ask for back-office access. The storefront's quote area is commerce2quotes.
	 *
	 * @param string $task
	 * @return bool
	 */
	protected function requiresBackOfficeAccess($task) {
		return true;
	}

	/**
	 * Request guards that differ from what the task names say (KenedoController::getRequestGuard()).
	 *
	 * @return string[]
	 */
	protected function getTaskGuards() {
		return array('generateConfigurationCode' => KenedoController::GUARD_FORM);
	}

	/**
	 * "Generate the code again" on a line without a configuration code (configbox/adminConfigurationCode).
	 *
	 * @see ConfigboxConfigurationCodes::answerGenerateTask()
	 */
	function generateConfigurationCode() {
		ConfigboxConfigurationCodes::answerGenerateTask('quote', KRequest::getInt('id'), KRequest::getInt('line_id'))->send();
	}

	/**
	 * Whether a posted answer on a quote may go ahead: a POST with this session's form token, and - for a
	 * regional sales manager - a quote of one of their own sales partners (as the quote view narrows them).
	 * Refuses with a message and the way back to the quote otherwise.
	 *
	 * @param int $quoteId
	 * @return bool
	 */
	protected function mayAnswerQuote($quoteId) {

		$refusal = '';

		if (strtoupper((string) (isset($_SERVER['REQUEST_METHOD']) ? $_SERVER['REQUEST_METHOD'] : '')) !== 'POST' || ConfigboxFormTokenHelper::requestHasValidToken() == false) {
			$refusal = ConfigboxFormTokenHelper::getRefusalMessage();
		}
		else {
			$quote = ConfigboxQuotePricing::getQuoteRow($quoteId);
			if (!$quote) {
				$refusal = KText::_('QUOTE_NOT_FOUND', 'There is no such quote.');
			}
			elseif (ConfigboxCommerce2ManagerScope::isRestricted() && !in_array((int) $quote->sales_partner_id, ConfigboxCommerce2ManagerScope::getVisiblePartnerIds(), true)) {
				$refusal = KText::_('QUOTE_PRICING_NOT_YOUR_PARTNER', 'This quote is not one of your sales partners\' - it is priced by the administration of your store.');
			}
		}

		if ($refusal === '') {
			return true;
		}

		KenedoPlatform::p()->sendSystemMessage($refusal, 'error');
		$this->setRedirect(KLink::getRoute('index.php?option=com_configbox&controller=quotes'.($quoteId ? '&task=edit&id='.(int) $quoteId : ''), false));
		$this->redirect();
		return false;
	}

	/**
	 * Release the prices of a quote that is waiting for them (status `requested`).
	 *
	 * Posted from the panel on the quote form: one net unit price per line (prefilled with what the
	 * calculation says; change it to quote a different price) and the date the quote is valid until.
	 * The buyer sees prices from here on, and can accept.
	 */
	function releasePrices() {

		$quoteId = KRequest::getInt('id');

		if ($this->mayAnswerQuote($quoteId) == false) {
			return;
		}

		try {
			// The one release every page uses (ConfigboxQuotePricing::releasePrices): a discount sent along
			// is saved first, then the approvals model releases (first decision wins).
			$discount = (KRequest::getVar('discount_pct', null) !== null) ? KRequest::getString('discount_pct', '') : null;
			$warning = ConfigboxQuotePricing::releasePrices($quoteId, KRequest::getVar('unit_price', array()), $discount, KRequest::getString('valid_until', ''), true, 'admin');
			KenedoPlatform::p()->sendSystemMessage(KText::_('COMMERCE2_QUOTE_RELEASED', 'The prices are released. The customer can see them now and accept the quote.'), 'notice');
			if ($warning !== '') {
				KenedoPlatform::p()->sendSystemMessage($warning, 'warning');
			}
		}
		catch (KenedoValidationException $e) {
			KenedoPlatform::p()->sendSystemMessage($e->getMessage(), 'error');
		}
		catch (Exception $e) {
			KLog::log('Releasing quote '.$quoteId.' failed: '.$e->getMessage(), 'error');
			KenedoPlatform::p()->sendSystemMessage(KText::_('COMMERCE2_QUOTE_RELEASE_FAILED', 'The prices could not be released.').' '.$e->getMessage(), 'error');
		}

		$this->setRedirect(KLink::getRoute('index.php?option=com_configbox&controller=quotes&task=edit&id='.(int) $quoteId, false));
		$this->redirect();
	}

	/**
	 * The store's own unit prices of an open quote's lines (`unit_price[<line id>]`; the list price or
	 * empty puts a line back at its list price) and the quote's discount in percent (`discount_pct`) -
	 * ConfigboxLinePrices::setStorePrices(). Refused while the store does not let staff set their own
	 * prices, on a closed quote, and for a regional sales manager outside their partners or without the
	 * store's leave to release prices.
	 */
	function setLinePrices() {

		$quoteId = KRequest::getInt('id');

		if ($this->mayAnswerQuote($quoteId) == false) {
			return;
		}

		try {
			// The same saving as the pricing page and the approvals page (ConfigboxQuotePricing::savePrices).
			// Below the list price is the store's call - saved, and said (as a warning, not a plain notice).
			$warning = ConfigboxQuotePricing::savePrices($quoteId, KRequest::getVar('unit_price', array()), KRequest::getString('discount_pct', ''), true, 'admin');
			KenedoPlatform::p()->sendSystemMessage(($warning !== '') ? $warning : KText::_('LINE_PRICES_SAVED', 'The prices are saved.'), ($warning !== '') ? 'warning' : 'notice');
		}
		catch (KenedoValidationException $e) {
			$messages = array_values($e->getMessagesByField());
			KenedoPlatform::p()->sendSystemMessage(($e->getMessage() !== '') ? $e->getMessage() : implode(' ', $messages), 'error');
		}
		catch (Exception $e) {
			KLog::log('Setting the line prices of quote '.$quoteId.' failed: '.$e->getMessage(), 'error');
			KenedoPlatform::p()->sendSystemMessage(KText::_('LINE_PRICES_FAILED', 'The prices could not be saved.').' '.$e->getMessage(), 'error');
		}

		$this->setRedirect(KLink::getRoute('index.php?option=com_configbox&controller=quotes&task=edit&id='.(int) $quoteId, false));
		$this->redirect();
	}

	/**
	 * The delivery of a quote, added by the person who prices it (Rovexo\CbxCore\Sales\Delivery\QuoteDelivery): one
	 * of the store's methods for the quote's delivery address and weight (`delivery_key`), or a delivery in the
	 * store's own words (`delivery_key=custom`, `delivery_title`, `delivery_net` - the net price). It takes the place
	 * of the delivery the quote has; `delivery_key=none` takes it off. Allowed where the quote's prices may be set:
	 * a quote that waits for its prices, or an open quote while staff may set their own prices.
	 */
	function setDelivery() {

		$quoteId = KRequest::getInt('id');

		if ($this->mayAnswerQuote($quoteId) == false) {
			return;
		}

		$quote = ConfigboxQuotePricing::getQuoteRow($quoteId);
		$key = trim(KRequest::getString('delivery_key', ''));
		$delivery = Cbx::get(QuoteDelivery::class);

		try {
			if ((string) $quote->status !== 'requested' && ConfigboxLinePrices::getStaffBlocker($quote, true) !== '') {
				throw new KenedoValidationException(ConfigboxLinePrices::getStaffBlocker($quote, true));
			}

			// A store steps in: refuse it (throw a KenedoValidationException), or note it
			KenedoObserver::triggerEvent('onCbxQuoteDeliveryBeforeSet', array($quoteId, $key));

			if ($key === 'none') {
				$delivery->remove($quoteId);
				$message = KText::_('CBX_DELIVERY_QUOTE_REMOVED', 'The delivery is taken off the quote.');
			}
			elseif ($key === 'custom') {
				$title = trim(KRequest::getString('delivery_title', ''));
				$price = trim(KRequest::getString('delivery_net', ''));
				if ($title === '') {
					throw new KenedoValidationException(KText::_('CBX_DELIVERY_QUOTE_TITLE_MISSING', 'Enter what the delivery is called on the quote.'));
				}
				$problem = ConfigboxLinePrices::getPriceProblem($price);
				if ($price === '' || $problem !== '') {
					throw new KenedoValidationException(($problem !== '') ? $problem : KText::_('CBX_DELIVERY_QUOTE_PRICE_MISSING', 'Enter the net price of the delivery.'));
				}
				$delivery->setCustom($quoteId, $title, (float) str_replace(',', '.', $price), $delivery->getDefaultTaxClassId());
				$message = KText::_('CBX_DELIVERY_QUOTE_SAVED', 'The delivery is on the quote.');
			}
			else {
				if ($delivery->setMethod($quoteId, $key) === null) {
					throw new KenedoValidationException(KText::_('CBX_DELIVERY_QUOTE_NOT_OFFERED', 'This delivery method is not offered for the address and the weight of the quote.'));
				}
				$message = KText::_('CBX_DELIVERY_QUOTE_SAVED', 'The delivery is on the quote.');
			}

			KenedoPlatform::p()->sendSystemMessage($message, 'notice');
		}
		catch (KenedoValidationException $e) {
			KenedoPlatform::p()->sendSystemMessage($e->getMessage(), 'error');
		}
		catch (Exception $e) {
			KLog::log('Setting the delivery of quote '.$quoteId.' failed: '.$e->getMessage(), 'error');
			KenedoPlatform::p()->sendSystemMessage(KText::_('CBX_DELIVERY_QUOTE_FAILED', 'The delivery could not be saved.'), 'error');
		}

		$this->setRedirect(KLink::getRoute('index.php?option=com_configbox&controller=quotes&task=edit&id='.(int) $quoteId, false));
		$this->redirect();
	}

	/**
	 * Answer a quote that waits for prices without prices: return it to the buyer for changes
	 * (`outcome=returned` - they may amend it and ask again) or decline it for good
	 * (`outcome=declined`). The message (`store_message`, required) goes to the buyer by e-mail and is
	 * on their quote page. Through the one approvals model, like releasePrices: first decision wins.
	 */
	function declineQuote() {

		$quoteId = KRequest::getInt('id');
		$outcome = (KRequest::getString('outcome', '') === Commerce2QuoteService::DECLINE_RETURN) ? Commerce2QuoteService::DECLINE_RETURN : Commerce2QuoteService::DECLINE_FINAL;

		if ($this->mayAnswerQuote($quoteId) == false) {
			return;
		}

		try {
			ConfigboxApprovals::decide(ConfigboxApprovals::TYPE_PRICE_RELEASE, $quoteId, false, trim(KRequest::getString('store_message', '')), array('outcome' => $outcome));
			KenedoPlatform::p()->sendSystemMessage(($outcome === Commerce2QuoteService::DECLINE_RETURN)
				? KText::_('QUOTE_RETURNED_DONE', 'The quote went back to the customer for changes. They got your message by e-mail.')
				: KText::_('QUOTE_DECLINED_DONE', 'The quote request is declined. The customer got your message by e-mail.'), 'notice');
		}
		catch (ConfigboxApprovalDecidedException $e) {
			KenedoPlatform::p()->sendSystemMessage(KText::_('QUOTE_ALREADY_DECIDED', 'Somebody else answered this quote request first - nothing was changed.'), 'error');
		}
		catch (KenedoValidationException $e) {
			KenedoPlatform::p()->sendSystemMessage($e->getMessage(), 'error');
		}
		catch (Exception $e) {
			KLog::log('Declining quote '.$quoteId.' failed: '.$e->getMessage(), 'error');
			KenedoPlatform::p()->sendSystemMessage(KText::_('QUOTE_DECLINE_FAILED', 'The quote request could not be answered.').' '.$e->getMessage(), 'error');
		}

		$this->setRedirect(KLink::getRoute('index.php?option=com_configbox&controller=quotes&task=edit&id='.(int) $quoteId, false));
		$this->redirect();
	}

	/**
	 * The store's internal note on a quote (`internal_note`; empty removes it). Never shown to the
	 * customer or the sales partner.
	 */
	function saveInternalNote() {

		$quoteId = KRequest::getInt('id');

		if ($this->mayAnswerQuote($quoteId) == false) {
			return;
		}

		try {
			if (!ConfigboxQuotePricing::getQuoteRow($quoteId)) {
				throw new Exception('There is no quote with ID '.$quoteId.'.');
			}
			ConfigboxQuotePricing::setInternalNote($quoteId, KRequest::getString('internal_note', ''));
			KenedoPlatform::p()->sendSystemMessage(KText::_('QUOTE_INTERNAL_NOTE_SAVED', 'The internal note is saved.'), 'notice');
		}
		catch (Exception $e) {
			KLog::log('Saving the internal note of quote '.$quoteId.' failed: '.$e->getMessage(), 'error');
			KenedoPlatform::p()->sendSystemMessage(KText::_('QUOTE_INTERNAL_NOTE_FAILED', 'The internal note could not be saved.').' '.$e->getMessage(), 'error');
		}

		$this->setRedirect(KLink::getRoute('index.php?option=com_configbox&controller=quotes&task=edit&id='.(int) $quoteId, false));
		$this->redirect();
	}

	/**
	 * The quote document as the store sees it (prices always included): PDF, or `document_format=html`.
	 */
	function downloadPdf() {
		Commerce2QuoteDocument::send(KRequest::getInt('id'), false);
	}

}
