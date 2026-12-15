<?php
defined('CB_VALID_ENTRY') or die();
/** @var $this ConfigboxViewCommerce2Quotepdf */
// An order confirmation. Fed with an order shaped like a quote projection (Commerce2QuoteDocument::
// orderAsDocument), so the letterhead and the lines are the ones the quote uses.
?>
<!DOCTYPE html>
<html lang="<?php echo KText::getLanguageCode();?>">
<head>
	<meta charset="UTF-8">
	<meta http-equiv="Content-Type" content="text/html; charset=utf-8" />
	<title><?php echo hsc(KText::_('COMMERCE2_PDF_ORDER_TITLE', 'Order confirmation').' '.$this->quote['quoteNumber']);?></title>
</head>
<body class="body-pdf body-pdf-commerce2-order layout-order">

<?php $this->renderView('head'); ?>

<table class="parties<?php echo $this->deliveryLines ? ' parties-three' : '';?>">
	<tr>
		<td class="parties-col parties-left">
			<div class="party-block recipient">
				<div class="block-label"><?php echo ($this->customerLines ? KText::_('COMMERCE2_PDF_SALES_PARTNER', 'Sales partner') : KText::_('COMMERCE2_PDF_CUSTOMER', 'Customer'));?></div>
				<?php foreach ($this->recipientLines as $line) { ?><div><?php echo hsc($line);?></div><?php } ?>
			</div>
			<?php if ($this->customerLines) { ?>
				<div class="party-block for-customer">
					<div class="block-label"><?php echo KText::_('COMMERCE2_STORE_QUOTE_FOR_CUSTOMER', 'For customer');?></div>
					<?php foreach ($this->customerLines as $line) { ?><div><?php echo hsc($line);?></div><?php } ?>
				</div>
			<?php } ?>
		</td>
		<?php $this->renderView('delivery'); ?>
		<td class="parties-gap"></td>
		<td class="parties-col parties-right">
			<?php $this->renderView('meta'); ?>
		</td>
	</tr>
</table>

<h1 class="document-title"><?php echo KText::_('COMMERCE2_PDF_ORDER_TITLE', 'Order confirmation');?> <?php echo hsc($this->quote['quoteNumber']);?></h1>

<?php $this->renderView('lines'); ?>

</body>
</html>
