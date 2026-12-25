<?php
defined('CB_VALID_ENTRY') or die();

/**
 * One page of a PDF being decorated: what a `header_footer` template draws with.
 *
 * @see ConfigboxDomPdfHelper::addPageDecoration()
 */
class ConfigboxPdfPage {

	/**
	 * @var Dompdf\Canvas $canvas The page to draw on (line(), filled_rectangle(), text(), image() ...)
	 */
	public $canvas;

	/**
	 * @var Dompdf\FontMetrics $fontMetrics For getFont() and getTextWidth()
	 */
	public $fontMetrics;

	/**
	 * @var int $number This page's number, from 1
	 */
	public $number;

	/**
	 * @var int $count How many pages the document has
	 */
	public $count;

	function __construct($canvas, $fontMetrics, $number, $count) {
		$this->canvas = $canvas;
		$this->fontMetrics = $fontMetrics;
		$this->number = $number;
		$this->count = $count;
	}


	// ============================================================================================
	// The store's page decoration - what the documents' `header_footer` templates draw
	// ============================================================================================

	/** @var float[] Text colour of values */
	public $ink = array(0.07, 0.09, 0.11);

	/** @var float[] Text colour of labels and the page number */
	public $muted = array(0.27, 0.30, 0.34);

	/**
	 * Draws the store's decoration on this page: fold marks, the letterhead (logo, else the store's
	 * name) with its rule, the page number and the footer with the store's address, contact, company
	 * and bank details. Lines whose value is not set in Store information are left out.
	 *
	 * @param object $shopData    The store record (ConfigboxStoreHelper::getStoreRecord())
	 * @param string $countryName The store's country
	 * @param string $logoPath    The logo file, '' for none
	 * @param bool   $letterhead  false: footer and page number only (the document draws its own head)
	 */
	function drawStoreDecoration($shopData, $countryName, $logoPath, $letterhead = true) {

		$pdf = $this->canvas;
		$h = $pdf->get_height();
		$w = $pdf->get_width();
		$margin = 43;
		$line = array(0.84, 0.85, 0.81);

		// The documents' own type family, so the footer reads as part of the page.
		$regular = $this->fontMetrics->getFont('DejaVu Sans', 'normal') ?: $this->fontMetrics->getFont('Helvetica', 'normal');
		$bold = $this->fontMetrics->getFont('DejaVu Sans', 'bold') ?: $this->fontMetrics->getFont('Helvetica', 'bold');

		// Fold and punch marks
		foreach (array($h / 3, $h / 2, $h / 3 * 2) as $y) {
			$pdf->line(0, $y, 10, $y, $line, 0.6);
		}

		if ($letterhead) {

			$drawn = false;

			if ($logoPath !== '' && is_file($logoPath)) {
				$size = @getimagesize($logoPath);
				if ($size && $size[0] > 0 && $size[1] > 0) {
					// Fitted into 200 x 44 pt; never drawn larger than it is (at 72 dpi)
					$scale = min(200 / $size[0], 44 / $size[1], 1);
					$logoWidth = $size[0] * $scale;
					$logoHeight = $size[1] * $scale;
					$pdf->image($logoPath, $w - $margin - $logoWidth, (96 - $logoHeight) / 2 + 2, $logoWidth, $logoHeight);
					$drawn = true;
				}
			}

			if (!$drawn && trim((string) $shopData->shopname) !== '') {
				$name = (string) $shopData->shopname;
				$size = 15;
				$pdf->text($w - $margin - $this->fontMetrics->getTextWidth($name, $bold, $size), 40, $name, $bold, $size, $this->ink);
			}

			$pdf->line($margin, 96, $w - $margin, 96, $line, 0.8);
		}

		// Footer: a rule across the text width, then up to four columns under small headings - the
		// store, how to reach it, the company's legal details, the bank - and the page number at the
		// right end of the rule. The page margin of the documents clears it (36 mm, see the pdfdocument
		// view's styles).
		$right = $w - $margin;
		$ruleY = $h - 78;
		$pdf->line($margin, $ruleY, $right, $ruleY, array(0.27, 0.27, 0.27), 0.8);

		$pageText = KText::_('PAGINATION_PAGE').' '.$this->number.' '.KText::_('PAGINATION_OF').' '.$this->count;
		$pdf->text($right - $this->fontMetrics->getTextWidth($pageText, $regular, 7), $ruleY - 13, $pageText, $regular, 7, $this->muted);

		$website = preg_replace('#^https?://#i', '', rtrim(trim((string) $shopData->shopwebsite), '/'));

		// Each column: a heading, then its lines as [label, value]
		$columns = array(
			array(ConfigboxStoreHelper::getLegalName($shopData), array(
				array('', $shopData->shopaddress1),
				array('', $shopData->shopaddress2),
				array('', trim($shopData->shopzipcode.' '.$shopData->shopcity)),
				array('', $countryName),
			)),
			array(KText::_('PDF_FOOTER_CONTACT', 'Contact'), array(
				array(KText::_('Phone'), $shopData->shopphonesales),
				array(KText::_('Fax'), $shopData->shopfax),
				array('', $shopData->shopemailsales),
				array('', $website),
			)),
			array(KText::_('PDF_FOOTER_COMPANY', 'Company'), array(
				array(KText::_('SELLER_MANAGING_DIRECTOR', 'Managing director'), $shopData->shopowner),
				array(KText::_('SELLER_COMPANY_REGISTER', 'Company register'), $shopData->shopcomreg),
				array(KText::_('VAT IN'), $shopData->shopuid),
				array(KText::_('Legal Venue'), $shopData->shoplegalvenue),
			)),
			array(KText::_('PDF_FOOTER_BANK', 'Bank details'), array(
				array('', $shopData->shopbankname),
				array('IBAN', $shopData->shopiban),
				array('BIC', $shopData->shopbic),
				array(KText::_('Bank account number'), (trim((string) $shopData->shopiban) === '') ? $shopData->shopbankaccount : ''),
				array(KText::_('Bank code'), (trim((string) $shopData->shopbic) === '') ? $shopData->shopbankcode : ''),
			)),
		);

		// The columns that have something to say share the width.
		$columns = array_values(array_filter($columns, function($column) {
			foreach ($column[1] as $entry) {
				if (trim((string) $entry[1]) !== '') {
					return true;
				}
			}
			return false;
		}));

		if (!$columns) {
			return;
		}

		$gap = 10;
		$columnWidth = ($right - $margin + $gap) / count($columns) - $gap;
		$size = 6.8;
		$lineHeight = 9.4;

		foreach ($columns as $index => $column) {

			list($heading, $entries) = $column;
			$x = $margin + $index * ($columnWidth + $gap);
			$y = $ruleY + 9;

			// The heading: the store's name in bold, the others as small capitals like the documents' block labels
			if ($index === 0) {
				$pdf->text($x, $y, $this->fitText($heading, $bold, 7.2, $columnWidth), $bold, 7.2, $this->ink);
			}
			else {
				$pdf->text($x, $y + 0.6, $this->fitText(mb_strtoupper($heading), $regular, 6, $columnWidth), $regular, 6, $this->muted, 0.0, 0.5);
			}
			$y += $lineHeight + 2;

			foreach ($entries as $entry) {

				list($label, $value) = $entry;
				$value = trim((string) $value);

				if ($value === '') {
					continue;
				}

				$labelWidth = 0;
				if ($label !== '') {
					$labelWidth = $this->fontMetrics->getTextWidth($label, $regular, $size) + 3.5;
					$pdf->text($x, $y, $label, $regular, $size, $this->muted);
					// A value that does not fit beside its label goes below it.
					if ($labelWidth + $this->fontMetrics->getTextWidth($value, $regular, $size) > $columnWidth) {
						$y += $lineHeight;
						$labelWidth = 0;
					}
				}

				$pdf->text($x + $labelWidth, $y, $this->fitText($value, $regular, $size, $columnWidth - $labelWidth), $regular, $size, $this->ink);
				$y += $lineHeight;
			}
		}
	}

	/**
	 * The text, shortened with an ellipsis where it would run past the width.
	 *
	 * @param string $text
	 * @param string $font
	 * @param float  $size
	 * @param float  $width
	 * @return string
	 */
	protected function fitText($text, $font, $size, $width) {
		if ($this->fontMetrics->getTextWidth($text, $font, $size) <= $width) {
			return $text;
		}
		while (mb_strlen($text) > 1 && $this->fontMetrics->getTextWidth($text.'…', $font, $size) > $width) {
			$text = mb_substr($text, 0, -1);
		}
		return rtrim($text).'…';
	}

}
