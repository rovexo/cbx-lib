<?php
defined('CB_VALID_ENTRY') or die();
/** @var $this ConfigboxViewCommerce2Quotepdf */
// Shared by the document templates: the styles and the letterhead every store PDF has (the pdfdocument
// view), then what is particular to these documents - the lines and the totals. Inline on purpose:
// the PDF renderer resolves no host stylesheet, and a quote must look the same whichever theme the
// storefront wears.
echo $this->pdfDocument->getViewOutput('styles');
?>
<style>
	table { border-collapse: collapse; width: 100%; }
	.notice { margin: 4mm 0; padding: 3mm 4mm; border: 0.3mm solid #D5D8CF; background: #F3F4EF; }
	.lines { margin-top: 4mm; }
	.lines th { text-align: left; font-size: 8pt; color: #454C57; border-bottom: 0.4mm solid #12161C; padding: 2mm 1.5mm; }
	/* A line is its head row and a row per selection (lines.php); the rule is under its last row */
	.lines td { padding: 0 1.5mm; vertical-align: top; }
	.lines tr.line-head td { padding-top: 2.5mm; }
	.lines tr.line-end td { padding-bottom: 2.5mm; border-bottom: 0.2mm solid #D5D8CF; }
	.lines tr.keep-with-next { page-break-after: avoid; }
	.lines .num { text-align: right; white-space: nowrap; }
	.lines .item-title { font-weight: bold; }
	.lines .sku { color: #454C57; font-size: 8.5pt; }
	.lines td.selection { font-size: 8.5pt; line-height: 1.3; color: #454C57; }
	.lines td.selection .question { color: #454C57; }
	.lines tr.line-head + tr.line-selection td.selection { padding-top: 1mm; }
	/* The product's pages, above their selections (only for a product of more than one) */
	.lines td.selection-page { padding-top: 1.5mm; font-size: 8pt; font-weight: bold; color: #454C57; }
	.lines tr.line-head + tr.line-selection td.selection-page { padding-top: 1mm; }
	.non-binding-note { margin-top: 6mm; font-size: 8.5pt; color: #454C57; }
	/* The totals stay together: never "Total" alone at the top of the next page, away from its sums */
	.totals-block { page-break-inside: avoid; }
	.totals tr { page-break-inside: avoid; }
	.totals { margin-top: 4mm; width: 65%; margin-left: 35%; } /* room for "Plus 19% tax on 12,345.00 EUR" on one line */
	.totals td { padding: 1.2mm 1.5mm; }
	.totals .num { text-align: right; white-space: nowrap; }
	.totals .grand td { border-top: 0.4mm solid #12161C; font-weight: bold; font-size: 11pt; }
	.buyer-note { margin-top: 8mm; }
	.tax-exemption-note { margin-top: 6mm; }
</style>

<?php echo $this->pdfDocument->getViewOutput('letterhead');?>
