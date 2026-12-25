<?php
defined('CB_VALID_ENTRY') or die();
/**
 * The page decoration of the legal-text PDFs: the store's footer and the page number on every page, like every store
 * document. PHP drawing code run per page (ConfigboxDomPdfHelper::addPageDecoration()); what it prints is discarded.
 *
 * @var $this ConfigboxViewLegaltextpdf
 */
if (empty($this->pdfPage)) {
	return;
}

$this->pdfPage->drawStoreDecoration($this->shopData, (string) $this->shopCountryName, '', false);
