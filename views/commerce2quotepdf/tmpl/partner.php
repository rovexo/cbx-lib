<?php
defined('CB_VALID_ENTRY') or die();
/** @var $this ConfigboxViewCommerce2Quotepdf */
// A quote a SALES PARTNER raised for one of its customers.
// Addressed to the sales company - the store's counterpart, whose prices these are - with the customer
// the quote is for in a block of its own. The layout for a quote somebody raised for themselves is
// default.php.
?>
<!DOCTYPE html>
<html lang="<?php echo KText::getLanguageCode();?>">
<head>
	<meta charset="UTF-8">
	<meta http-equiv="Content-Type" content="text/html; charset=utf-8" />
	<title><?php echo hsc(KText::_('COMMERCE2_STORE_QUOTE_TITLE').' '.$this->quote['quoteNumber']);?></title>
</head>
<body class="body-pdf body-pdf-commerce2-quote layout-partner">

<?php $this->renderView('head'); ?>

<table class="parties<?php echo $this->deliveryLines ? ' parties-three' : '';?>">
	<tr>
		<td class="parties-col parties-left">
			<div class="party-block recipient">
				<div class="block-label"><?php echo KText::_('COMMERCE2_PDF_SALES_PARTNER', 'Sales partner');?></div>
				<?php foreach ($this->recipientLines as $line) { ?><div><?php echo hsc($line);?></div><?php } ?>
			</div>
			<div class="party-block for-customer">
				<div class="block-label"><?php echo KText::_('COMMERCE2_PDF_FOR_CUSTOMER', 'Quote for customer');?></div>
				<?php foreach ($this->customerLines as $line) { ?><div><?php echo hsc($line);?></div><?php } ?>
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
