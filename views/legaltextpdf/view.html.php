<?php
defined('CB_VALID_ENTRY') or die();

/**
 * One PDF of the store's legal texts for the order confirmation (ConfigboxLegalPdf): the letterhead, the document's
 * title, then each text (part 'section') - its heading, the version's date and the text. The page footer is the one
 * every store document has (template header_footer, ConfigboxPdfPage::drawStoreDecoration()).
 *
 * Templates (override them in the customization folder, templates/legaltextpdf/<name>.php):
 *   default        the document
 *   section        one text; uses $this->section
 *   header_footer  the decoration of every page
 */
class ConfigboxViewLegaltextpdf extends KenedoView {

	public $component = 'com_configbox';
	public $controllerName = '';

	/** @var array fileName, title, sections (key, title, html, date) */
	public $document = array();

	/** @var array The section part 'section' prints */
	public $section = array();

	/** @var ConfigboxViewPdfdocument The shared styles and letterhead */
	public $pdfDocument;

	/** @var object Store information */
	public $shopData;

	/** @var string */
	public $shopCountryName = '';

	/** @var ConfigboxPdfPage|null The page being decorated, while the `header_footer` template runs */
	public $pdfPage = null;

	function getDefaultModel() {
		return NULL;
	}

	/**
	 * @param array $document
	 * @return $this
	 */
	function setDocument(array $document) {
		$this->document = $document;
		return $this;
	}

	function prepareTemplateVars() {
		$this->pdfDocument = KenedoView::getView('ConfigboxViewPdfdocument')->setStore();
		$this->shopData = $this->pdfDocument->shopData;
		$this->shopCountryName = $this->pdfDocument->shopCountryName;
	}

}
