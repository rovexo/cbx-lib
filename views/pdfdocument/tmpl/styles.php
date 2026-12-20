<?php
defined('CB_VALID_ENTRY') or die();
/**
 * The styles every store PDF shares: the page (A4, margins that clear the footer), the type scale, the
 * letterhead and the address/details blocks. Inline on purpose - the PDF renderer resolves no host
 * stylesheet, and a document must look the same whichever theme the storefront wears. A document's own
 * stylesheet comes after this and adds what is particular to it.
 *
 * @var $this ConfigboxViewPdfdocument
 */
?>
<style>
	/* A4; the bottom clears the footer band and page number ConfigboxPdfPage::drawStoreDecoration() draws */
	@page { size: A4 portrait; margin: 18mm 15mm 36mm 15mm; }
	body { margin: 0; padding: 0; } /* not html: dompdf gives the @page margin to the html element */
	body { font-family: DejaVu Sans, Helvetica, Arial, sans-serif; font-size: 10pt; color: #12161C; line-height: 1.4; }

	h1, h1.document-title { font-size: 15pt; line-height: 1.2; margin: 6mm 0 2mm 0; color: #12161C; }
	h2 { font-size: 11pt; line-height: 1.3; margin: 6mm 0 2mm 0; color: #12161C; }

	/* The letterhead: the logo left, the store's name and address right - how to reach it, its VAT ID
	   and the rest are in the footer of every page, so they are not said twice. */
	.letterhead { border-collapse: collapse; width: 100%; }
	.letterhead td { vertical-align: top; padding: 0 0 4mm 0; border-bottom: 0.8mm solid <?php echo ConfigboxMailHelper::ACCENT;?>; }
	.letterhead td.logo { width: 50%; }
	.letterhead .store { text-align: right; font-size: 8.5pt; color: #454C57; line-height: 1.25; }
	.letterhead .store .name { font-size: 11pt; color: #12161C; font-weight: bold; line-height: 1.35; }

	/* The address blocks and the document's base data side by side (two columns, or three with a delivery
	   address of its own): the table cells ARE the boxes, so all are as tall as the tallest. A second
	   block in a column (the customer a partner quotes for) sits in the same box under a thin rule. Same
	   label and 9pt lines everywhere, so the labels line up and the lines sit on one baseline. */
	table.parties { border-collapse: separate; border-spacing: 0; width: 100%; table-layout: fixed; margin-top: 7mm; }
	.parties td.parties-col { vertical-align: top; width: 49%; padding: 2.5mm 4mm; background-color: #F3F4EF; }
	.parties td.parties-gap { width: 2%; padding: 0; background-color: transparent; }
	.parties.parties-three td.parties-col { width: 32%; } /* customer | delivery address | details */
	.party-block { font-size: 9pt; line-height: 1.3; }
	.party-block + .party-block { margin-top: 2mm; padding-top: 2mm; border-top: 0.2mm solid #D5D8CF; }
	.block-label { font-size: 8pt; line-height: 1.3; color: #454C57; margin-bottom: 0.8mm; }
	table.meta { border-collapse: collapse; width: 100%; }
	.meta td { padding: 0; font-size: 9pt; line-height: 1.3; vertical-align: top; }
	.meta .key { color: #454C57; padding-right: 4mm; white-space: nowrap; width: 1%; }
</style>
