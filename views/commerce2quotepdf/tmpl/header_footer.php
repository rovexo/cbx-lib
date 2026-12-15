<?php
defined('CB_VALID_ENTRY') or die();
/**
 * The page decoration of the Commerce 2 documents (quotes, the partner's copy, order confirmations):
 * the footer with the store's address, contact, company and bank details and the page number, on
 * EVERY page. The letterhead is part of the HTML (head.php), so it is not drawn here.
 *
 * PHP drawing code run once per page after the document is laid out
 * (ConfigboxDomPdfHelper::addPageDecoration()); what it prints is discarded. Override it in the
 * customization folder as templates/commerce2quotepdf/header_footer.php.
 *
 * @var $this ConfigboxViewCommerce2Quotepdf
 */
if (empty($this->pdfPage)) {
	return;
}

$this->pdfPage->drawStoreDecoration($this->shopData, (string) $this->shopCountryName, '', false);
