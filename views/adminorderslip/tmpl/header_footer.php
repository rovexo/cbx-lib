<?php
defined('CB_VALID_ENTRY') or die();
/**
 * The page decoration of the PDF: fold lines, the page number and the footer with the store's details
 * (the letterhead is HTML on the first page, the pdfdocument view's - like every store PDF's). Drawn on EVERY page, after the document is laid out - this is PHP drawing
 * code, not HTML (ConfigboxDomPdfHelper::addPageDecoration() runs it once per page; what it prints is
 * discarded).
 *
 * Until December 2026 this was a `<script type="text/php">` block that dompdf evaluated. dompdf runs
 * no PHP any more (a customer's text could carry such a block), so an override of this template in
 * the old form draws nothing: port it to this form.
 *
 * Values are drawn as text - plain values, never HTML-escaped and never written into code.
 *
 * The drawing itself is ConfigboxPdfPage::drawStoreDecoration(), shared by all store documents. An
 * override can call it and draw more, or draw everything itself with $this->pdfPage->canvas.
 *
 * @var $this ConfigboxViewAdminorderslip
 */
if (empty($this->pdfPage)) {
	return;
}

$this->pdfPage->drawStoreDecoration($this->shopData, (string) $this->shopCountryName, $this->useShopLogo ? (string) $this->shopLogoUrl : '', false);
