<?php
defined('CB_VALID_ENTRY') or die();
/** @var $this ConfigboxViewCommerce2Quotepdf */
// The copy a SALES PARTNER hands to its customer.
// Addressed to the customer, offered by the sales company, at the prices the PARTNER charges - the
// store's own prices to the partner are not in this document (Commerce2QuoteDocument::atCustomerPrices).
// The partner's own copy is partner.php.
?>
<!DOCTYPE html>
<html lang="<?php echo KText::getLanguageCode();?>">
<head>
	<meta charset="UTF-8">
	<meta http-equiv="Content-Type" content="text/html; charset=utf-8" />
	<title><?php echo hsc(KText::_('COMMERCE2_STORE_QUOTE_TITLE').' '.$this->quote['quoteNumber']);?></title>
</head>
<body class="body-pdf body-pdf-commerce2-quote layout-customer">

<?php $this->renderView('head'); ?>

<table class="parties<?php echo $this->deliveryLines ? ' parties-three' : '';?>">
	<tr>
		<td class="parties-col parties-left">
			<?php if ($this->recipientLines) { ?>
				<div class="party-block recipient">
					<div class="block-label"><?php echo KText::_('COMMERCE2_PDF_CUSTOMER', 'Customer');?></div>
					<?php foreach ($this->recipientLines as $line) { ?><div><?php echo hsc($line);?></div><?php } ?>
				</div>
			<?php } ?>
			<div class="party-block for-customer offered-by">
				<div class="block-label"><?php echo KText::_('COMMERCE2_PDF_OFFERED_BY', 'Offered by');?></div>
				<?php foreach ($this->offeredByLines as $line) { ?><div><?php echo hsc($line);?></div><?php } ?>
			</div>
		</td>
		<?php $this->renderView('delivery'); ?>
		<td class="parties-gap"></td>
		<td class="parties-col parties-right">
			<?php $this->renderView('meta'); ?>
		</td>
	</tr>
</table>

<h1 class="document-title"><?php echo KText::_('COMMERCE2_PDF_TITLE', 'Quote');?> <?php echo hsc($this->quote['quoteNumber']);?></h1>

<?php $this->renderView('lines'); ?>

</body>
</html>
