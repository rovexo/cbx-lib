<?php
defined('CB_VALID_ENTRY') or die();
/**
 * The styles of the dispatch papers: those every store PDF has, then their own. Inline, because the PDF writer loads no
 * style sheet of the site. `body.small`: pages of 10 x 15 cm for label printers.
 *
 * @var $this ConfigboxViewAdmindispatchpapers
 */
echo $this->pdfDocument->getViewOutput('styles');
?>
<style>
	@page { size: <?php echo $this->isSmall ? '102mm 152mm' : 'A4 portrait';?>; margin: <?php echo $this->isSmall ? '0' : (($this->paper === 'labels') ? '10mm' : '15mm');?>; }
	.page-next { page-break-before: always; }
	.title-row, .items { border-collapse: collapse; width: 100%; }
	.letterhead + .title-row { margin-top: 5mm; }
	.title-row td { vertical-align: top; padding: 0; }
	.title-row .right { text-align: right; }
	.title-row h1 { margin: 0; }
	.barcode { margin-left: auto; }
	.items { margin-top: 5mm; }
	.items th { text-align: left; font-size: 8.5pt; padding: 2mm 2mm 2mm 0; border-bottom: 0.5mm solid #12161C; }
	.items td { padding: 2.2mm 2mm 2.2mm 0; border-bottom: 0.2mm solid #D5D8CF; vertical-align: top; font-size: 9.5pt; }
	.items tr { page-break-inside: avoid; }
	.items .num { text-align: right; padding-right: 5mm; font-weight: bold; }
	.box { width: 4mm; height: 4mm; border: 0.35mm solid #12161C; }
	.muted { color: #454C57; font-size: 8.5pt; }
	.others { margin-top: 4mm; }
	.store-text { margin-top: 8mm; color: #454C57; font-size: 9pt; }
	.sign td { padding-top: 16mm; width: 50%; }
	.sign .line { border-top: 0.3mm solid #12161C; margin-right: 10mm; padding-top: 1mm; font-size: 8.5pt; }
	.label-picture { text-align: center; }
	.small .label-picture img { width: 101mm; height: 151mm; }
	.sheet .label-picture img { width: 102mm; }
	.small .slip { padding: 5mm; font-size: 8pt; }
	.small .slip h1 { font-size: 11pt; }
	.small .items { margin-top: 3mm; }
	.small .items td { font-size: 8pt; padding: 1.2mm 1mm 1.2mm 0; }
	.small .muted, .small .party-block { font-size: 7.5pt; }
	.small table.parties { margin-top: 3mm; }
	.small .parties td.parties-col { padding: 1.5mm 2mm; }
	.small .store-text { margin-top: 3mm; font-size: 7.5pt; }
</style>
