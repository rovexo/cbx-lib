<?php
defined('CB_VALID_ENTRY') or die();
/** @var $this ConfigboxViewQuotation */
?>
<!DOCTYPE html>
<html lang="<?php echo KText::getLanguageCode();?>">
<head>
	<meta charset="UTF-8">
	<meta http-equiv="Content-Type" content="text/html; charset=utf-8" />
	<?php echo $this->pdfDocument->getViewOutput('styles');?>
	<link type="text/css" rel="stylesheet" href="<?php echo $this->hrefCssSystem;?>" />
	<link type="text/css" rel="stylesheet" href="<?php echo $this->hrefCssCustom;?>" />
	<title><?php echo KText::sprintf( 'Quotation for order %s', intval($this->orderRecord->id) );?></title>
</head>

<body class="body-pdf body-pdf-quotation">

<?php
// The letterhead is the one every store PDF has (the pdfdocument view). The footer, fold lines and page
// numbers are not part of this HTML: they are drawn on every page by the 'header_footer' template once
// the document is laid out (ConfigboxDomPdfHelper::render()).
echo $this->pdfDocument->getViewOutput('letterhead');
?>

<div id="com_configbox" class="cb-content">
<div class="view-quotation">

<table class="layout-table customer-information parties">
	<tr>
		<td class="left-column parties-col parties-left">
			<div class="wrapper party-block">
				<div class="block-label"><?php echo KText::_('COMMERCE2_PDF_CUSTOMER', 'Customer');?></div>
				<?php
				// The recipient, then the company - each once (a company address often names the company as
				// its recipient too). The salutation goes with the person's name.
				$address = $this->orderRecord->orderAddress;
				$personName = trim($address->billing_first_name.' '.$address->billing_last_name);
				foreach (ConfigboxCountryHelper::getAddressNameLines($personName, $address->billing_company_name) as $nameLine) {
					if ($nameLine === $personName) { ?>
						<div class="name"><?php if ($address->billing_salutation) { ?><span class="salutation"><?php echo hsc($address->billing_salutation);?></span> <?php } ?><span class="firstname"><?php echo hsc($personName);?></span></div>
					<?php } else { ?>
						<div class="company-name"><?php echo hsc($nameLine);?></div>
					<?php }
				} ?>
				<div class="address1"><?php echo hsc($address->billing_address_line_1);?></div>
				<?php if ($address->billing_address_line_2) { ?>
					<div class="address2"><?php echo hsc($address->billing_address_line_2);?></div>
				<?php } ?>
				<div class="city"><span class="zipcode"><?php echo hsc($address->billing_postal_code);?></span> <span class="city"><?php echo hsc($address->billing_city);?></span></div>
				<div class="country"><?php echo hsc($address->billing_country_name);?></div>
			</div>
		</td>
		<td class="parties-gap"></td>
		<td class="right-column parties-col parties-right">
			<div class="wrapper party-block data-block">
				<div class="block-label"><?php echo KText::_('Details');?></div>
				
				<table class="order-data meta">
					<tr class="order-id">
						<td class="key"><?php echo KText::_('Quotation no.')?></td>
						<td class="value"><?php echo intval($this->orderRecord->id);?></td>
					</tr>
					<tr class="order-date">
						<td class="key"><?php echo KText::_('COMMERCE2_PDF_ISSUE_DATE', 'Issue date')?></td>
						<td class="value"><?php echo hsc( KenedoTimeHelper::getFormatted(($this->issuedOn !== '') ? $this->issuedOn : 'NOW', 'date') );?></td>
					</tr>
					<tr class="customer-email">
						<td class="key"><?php echo KText::_('Email')?></td>
						<td class="value"><?php echo hsc($this->orderRecord->orderAddress->billing_email);?></td>
					</tr>
					<?php if ($this->orderRecord->orderAddress->billing_phone) { ?>
						<tr class="customer-phone">
							<td class="key"><?php echo KText::_('Phone')?></td>
							<td class="value"><?php echo hsc($this->orderRecord->orderAddress->billing_phone);?></td>
						</tr>
					<?php } ?>
					<?php if ($this->orderRecord->orderAddress->vat_number) { ?>
						<tr class="customer-vat_number">
							<td class="key"><?php echo KText::_('VAT IN')?></td>
							<td class="value"><?php echo hsc($this->orderRecord->orderAddress->vat_number);?></td>
						</tr>
					<?php } ?>
				</table>
				
			</div>
		</td>
	</tr>
</table>


<h1 class="document-title"><?php echo KText::_( 'Your non-binding quotation' );?></h1>


<div class="wrapper-order-overview">
	<h2><?php echo KText::_('Overview');?></h2>
	<?php 
	// The order record HTML comes from the view 'record'
	echo $this->orderRecordHtml;
	?>
</div>

<?php if ($this->orderRecord->comment) { ?>
	<div class="customer-comment">
		<div class="comment-heading"><?php echo KText::_('Comment from customer');?>:</div>
		<?php echo nl2br(hsc($this->orderRecord->comment));?>
	</div>
<?php } ?>

<?php
$showOverviews = false; 
foreach ($this->orderRecord->positions as $position) {
	if (count($position->configuration)) {
		$showOverviews = true;
	}
	if ($position->productDescription) {
		$showOverviews = true;
	}
}
?>


<?php if ($showOverviews) { ?>

<div class="note-details-next-page">
	<?php echo KText::_('You find detailed information on the configuration of your products on the following pages.');?>
</div>

<div class="products-overview">
	<h2><?php echo KText::_('Product Configuration');?></h2>
	<div class="positions">
		<?php
		foreach ($this->orderRecord->positions as $position) {
			echo ConfigboxPositionHelper::getPositionHtml($this->orderRecord, $position, 'quotation');
		}
		?>
		<div class="clear"></div>
	</div>
</div>

<?php } ?>


</div>
</div>
</body>
</html>
