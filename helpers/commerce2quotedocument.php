<?php
defined('CB_VALID_ENTRY') or die();

use Rovexo\CbxCore\Cbx;
use Rovexo\CbxCore\Framework\Http\FileResponse;
use Rovexo\CbxCore\Framework\Http\Responses;
use Rovexo\CbxCore\Framework\Kernel;

/**
 * Commerce2QuoteDocument — a Commerce 2 quote as a PDF.
 *
 * TWO LAYOUTS, CHOSEN BY WHO THE QUOTE IS FOR.
 *
 *   default   A quote somebody raised for themselves. Addressed to them.
 *   partner   A quote a sales partner raised for one of its customers. Addressed to the sales
 *             company - it is the store's counterpart, and its prices are the ones on the page - with
 *             the customer the quote is for named in a block of its own, so the partner can tell its
 *             quotes apart and the store knows whose project this is.
 *
 * Both are templates of ConfigboxViewCommerce2Quotepdf (`default.php`, `partner.php`), so a store
 * restyles either through the usual template override without touching this class.
 *
 * NOT STORED. The classic quotation writes a file once and serves it forever. A Commerce 2 quote
 * changes what it may show (a request has no prices until the store releases them), so it is rendered
 * from the frozen rows each time; the rows are the record, the PDF is a view of them.
 *
 * THE PRICE GATE. Rendered for the buyer, the document reads the quote through
 * Commerce2QuoteService::projectQuote(), which leaves the money out of a quote whose prices are not
 * released. The templates print what is there.
 */
class Commerce2QuoteDocument {

	/**
	 * @param int $quoteId
	 * @return string 'default' | 'partner'
	 */
	public static function getLayout($quoteId) {

		$db = KenedoPlatform::getDb();
		$db->setQuery("SELECT `author_party_id`, `customer_party_id`, `customer_undisclosed` FROM `#__cbx_quote` WHERE `id` = ".(int) $quoteId);
		$quote = $db->loadObject();

		if ($quote && ((int) $quote->author_party_id !== (int) $quote->customer_party_id || !empty($quote->customer_undisclosed))) {
			return 'partner';
		}

		return 'default';
	}

	/**
	 * A quote's projection with the store's prices replaced by what the partner charges its customer - the
	 * partner's layer of each line (ConfigboxLinePrices), the store's price where it gave none, with the
	 * store's discount to the partner passed through (ConfigboxLinePrices::customerCopy()).
	 *
	 * @param array $quote Commerce2QuoteService::projectQuote(), with prices.
	 * @return array
	 */
	protected static function atCustomerPrices(array $quote) {
		return ConfigboxLinePrices::atCustomerPrices($quote, 'quote');
	}

	/**
	 * The document's HTML - what the PDF is made from, and what a test or a `debug` request reads.
	 *
	 * @param int  $quoteId
	 * @param bool $forBuyer false = the store's own copy, prices always shown
	 * @return string
	 * @throws KenedoNotFoundException
	 */
	public static function getHtml($quoteId, $forBuyer = true, $copy = '') {
		return self::inCustomerLanguage('quote', $quoteId, function() use ($quoteId, $forBuyer, $copy) {
			$view = self::getView($quoteId, $forBuyer, $copy);
			return $view->getViewOutput($view->layout);
		});
	}

	/**
	 * Runs $fn with the language of the document's CUSTOMER switched on - the language of their shop account
	 * (ConfigboxCommerce2CustomerMail::getLanguageOfParty()) - whoever asks for the document: the customer, the sales
	 * partner who raised it, the store's staff. Texts, numbers, dates, the tax's name and the store's country follow it.
	 * A customer without an account language (a partner's customer without an account, an older account) gets the
	 * page's language, as before. The caches that hold translated texts are forgotten on the way in and out, as
	 * ConfigboxInvoiceDocument::inOrderLanguage() does for the classic invoice.
	 *
	 * @param string   $type quote | order
	 * @param int      $id
	 * @param callable $fn
	 * @return mixed What $fn returns
	 */
	public static function inCustomerLanguage($type, $id, $fn) {

		$db = KenedoPlatform::getDb();
		$db->setPreparedQuery("SELECT `customer_party_id` FROM `#__cbx_".(($type === 'order') ? 'order' : 'quote')."` WHERE `id` = :id", array('id' => (int) $id));
		$customerPartyId = (int) $db->loadResult();

		$customerLanguage = $customerPartyId ? ConfigboxCommerce2CustomerMail::getLanguageOfParty($customerPartyId) : '';
		$originalLanguage = KText::getLanguageTag();
		$switch = ($customerLanguage !== '' && $customerLanguage !== $originalLanguage && in_array($customerLanguage, (array) KenedoLanguageHelper::getActiveLanguageTags(), true));

		if ($switch) {
			KText::setLanguage($customerLanguage);
			ConfigboxStoreHelper::forgetStoreRecords();
		}

		try {
			return $fn();
		}
		finally {
			if ($switch) {
				KText::setLanguage($originalLanguage);
				ConfigboxStoreHelper::forgetStoreRecords();
			}
		}
	}

	/**
	 * The view a quote document is rendered with - prepared, ready for getViewOutput($view->layout)
	 * and for the page decoration (its `header_footer` template: the footer with the store's details).
	 *
	 * @param int    $quoteId
	 * @param bool   $forBuyer
	 * @param string $copy
	 * @return ConfigboxViewCommerce2Quotepdf
	 * @throws KenedoNotFoundException
	 */
	public static function getView($quoteId, $forBuyer = true, $copy = '') {

		$quote = Commerce2QuoteService::projectQuote($quoteId, $forBuyer);

		if (!$quote) {
			throw new KenedoNotFoundException('There is no quote with ID '.(int) $quoteId.'.');
		}

		$layout = self::getLayout($quoteId);

		// A buyer who is the customer of the sales partner gets the copy at the partner's prices - never
		// the store's price to the partner (ConfigboxLinePrices::viewerOf()).
		if ($forBuyer && $copy === '' && $layout === 'partner') {
			$readerId = (int) ConfigboxCommerce2Party::getCurrentPartyId();
			$db = KenedoPlatform::getDb();
			$db->setPreparedQuery("SELECT * FROM `#__cbx_quote` WHERE `id` = :id", array('id' => (int) $quoteId));
			$row = $db->loadObject();
			if ($readerId && $row && ConfigboxLinePrices::viewerOf($row, $readerId) === ConfigboxLinePrices::VIEWER_PARTNER_CUSTOMER) {
				$copy = 'customer';
			}
		}

		// The copy a sales partner hands to ITS customer: the same lines at the partner's own prices,
		// addressed to the customer, offered by the partner. Only where there is a partner and prices.
		if ($copy === 'customer' && $layout === 'partner' && isset($quote['totals'])) {
			$quote = self::atCustomerPrices($quote);
			$layout = 'customer';
		}

		/** @var ConfigboxViewCommerce2Quotepdf $view */
		$view = KenedoView::getView('ConfigboxViewCommerce2Quotepdf');
		$view->quote = $quote;
		$view->layout = $layout;
		$view->prepareTemplateVars();

		return $view;
	}

	/**
	 * An order as the document templates read it: the quote projection's shape, with the order's own
	 * number, date and who signed it off.
	 *
	 * @param int $orderId
	 * @return array
	 * @throws KenedoNotFoundException
	 */
	public static function orderAsDocument($orderId) {

		$db = KenedoPlatform::getDb();
		$db->setQuery("SELECT `id` FROM `#__cbx_order` WHERE `id` = ".(int) $orderId);

		if (!$db->loadResult()) {
			throw new KenedoNotFoundException('There is no order with ID '.(int) $orderId.'.');
		}

		$order = ConfigboxStorefrontCommerceHelper::projectOrder($orderId);

		$order['quoteId'] = $order['orderId'];
		$order['quoteNumber'] = $order['orderNumber'];
		$order['raisedBy'] = $order['placedBy'];
		$order['validUntil'] = null;

		return $order;
	}

	/**
	 * @param int    $orderId
	 * @param string $copy    See getOrderView()
	 * @return string The order confirmation's HTML.
	 */
	public static function getOrderHtml($orderId, $copy = '') {
		return self::inCustomerLanguage('order', $orderId, function() use ($orderId, $copy) {
			return self::getOrderView($orderId, $copy)->getViewOutput('order');
		});
	}

	/**
	 * @param int    $orderId
	 * @param string $copy    '' the copy for whoever reads it (a sales partner's customer gets the partner's prices);
	 *                        'store' the confirmation as the store's buyer got it (the back office); 'customer' a sales
	 *                        partner's order at the partner's prices to its customer (the back office)
	 * @return ConfigboxViewCommerce2Quotepdf The order confirmation's view, prepared.
	 */
	public static function getOrderView($orderId, $copy = '') {

		/** @var ConfigboxViewCommerce2Quotepdf $view */
		$view = KenedoView::getView('ConfigboxViewCommerce2Quotepdf');
		$view->quote = self::orderAsDocument($orderId);

		// The customer of a sales partner gets the confirmation at the partner's prices (ConfigboxLinePrices).
		$readerId = (int) ConfigboxCommerce2Party::getCurrentPartyId();
		$db = KenedoPlatform::getDb();
		$db->setPreparedQuery("SELECT * FROM `#__cbx_order` WHERE `id` = :id", array('id' => (int) $orderId));
		$row = $db->loadObject();

		// An order the host shop placed (Magento): the shop's number, and its shipping on top of the totals.
		$view->hostOrderRef = ConfigboxStorefrontCommerceHelper::hostOrderRef((int) $orderId);
		$charges = ConfigboxStorefrontCommerceHelper::hostOrderCharges(array($row), array($row->id => $view->hostOrderRef), $readerId ?: null);
		$view->hostCharges = isset($charges[$row->id]) ? $charges[$row->id] : null;

		if ($copy === 'customer') {
			$view->quote = ConfigboxLinePrices::atCustomerPrices($view->quote, 'order');
			$view->quote['isForACustomer'] = false;
		}
		elseif ($copy === '' && $readerId) {
			if (ConfigboxLinePrices::viewerOf($row, $readerId) === ConfigboxLinePrices::VIEWER_PARTNER_CUSTOMER) {
				$view->quote = ConfigboxLinePrices::atCustomerPrices($view->quote, 'order');
				// Addressed to the customer, not to the sales partner the store sold to.
				$view->quote['isForACustomer'] = false;
			}
		}

		$view->layout = 'order';
		$view->prepareTemplateVars();

		return $view;
	}

	/**
	 * @param int    $orderId
	 * @param string $copy    See getOrderView()
	 * @return string The order confirmation's PDF bytes.
	 */
	public static function getOrderPdf($orderId, $copy = '') {
		return self::inCustomerLanguage('order', $orderId, function() use ($orderId, $copy) {
			$view = self::getOrderView($orderId, $copy);
			return ConfigboxDomPdfHelper::render($view->getViewOutput('order'), $view)->output();
		});
	}

	/**
	 * Sends the order confirmation as a PDF (`document_format=html`: its HTML) and ends the request.
	 *
	 * @param int    $orderId
	 * @param string $copy    See getOrderView()
	 */
	public static function sendOrder($orderId, $copy = '') {

		if (KRequest::getString('document_format') === 'html') {
			header('Content-Type: text/html; charset=utf-8');
			echo self::getOrderHtml($orderId, $copy);
			KenedoPlatform::p()->endRequest();
			return;
		}

		$pdf = self::getOrderPdf($orderId, $copy);

		$db = KenedoPlatform::getDb();
		$db->setQuery("SELECT `order_number` FROM `#__cbx_order` WHERE `id` = ".(int) $orderId);
		$fileName = preg_replace('/[^A-Za-z0-9_-]/', '', (string) $db->loadResult()).'.pdf';

		self::sendPdfInline($pdf, $fileName);
	}

	/**
	 * A PDF that is shown in the browser. The task ends here (Kernel::endTask()): the call does not come back.
	 *
	 * @param string $pdf      The PDF's bytes
	 * @param string $fileName
	 */
	protected static function sendPdfInline($pdf, $fileName) {

		$response = Cbx::get(Responses::class)->download($pdf, $fileName, 'application/pdf', FileResponse::INLINE)
			->setHeader('Content-Length', (string) strlen($pdf))
			->setHeader('Cache-Control', 'private, no-store');

		Cbx::get(Kernel::class)->endTask($response);
	}

	/**
	 * @param int  $quoteId
	 * @param bool $forBuyer
	 * @return string The PDF's bytes.
	 */
	public static function getPdf($quoteId, $forBuyer = true, $copy = '') {

		return self::inCustomerLanguage('quote', $quoteId, function() use ($quoteId, $forBuyer, $copy) {
			$view = self::getView($quoteId, $forBuyer, $copy);
			return ConfigboxDomPdfHelper::render($view->getViewOutput($view->layout), $view)->output();
		});
	}

	/**
	 * Sends the PDF as the response and ends the request. `document_format=html` answers the HTML instead, which
	 * is what the layout is developed and tested against.
	 *
	 * @param int  $quoteId
	 * @param bool $forBuyer
	 */
	public static function send($quoteId, $forBuyer = true) {

		// `copy=customer`: the sales partner's copy for its customer (see getHtml()).
		$copy = (KRequest::getString('copy', '') === 'customer') ? 'customer' : '';

		if (KRequest::getString('document_format') === 'html') {
			header('Content-Type: text/html; charset=utf-8');
			echo self::getHtml($quoteId, $forBuyer, $copy);
			KenedoPlatform::p()->endRequest();
			return;
		}

		$quote = Commerce2QuoteService::projectQuote($quoteId, $forBuyer);
		$pdf = self::getPdf($quoteId, $forBuyer, $copy);

		$fileName = preg_replace('/[^A-Za-z0-9_-]/', '', (string) $quote['quoteNumber']).(($copy !== '') ? '-'.$copy : '').'.pdf';

		self::sendPdfInline($pdf, $fileName);
	}

}
