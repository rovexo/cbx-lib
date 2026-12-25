<?php
defined('CB_VALID_ENTRY') or die();
/** @var $this ConfigboxViewCommerce2Quotepdf */
// The invoice of a classic-checkout order (fed by ConfigboxInvoiceDocument) or of a Commerce order (fed by
// ConfigboxCommerceInvoice, invoice.kind 'commerce'). Fed by ConfigboxInvoiceDocument (the order record in the
// quote projection's shape, plus $this->invoice), so the letterhead, the address blocks, the lines and
// the totals are the ones the quote and the order confirmation use (head.php, lines.php, header_footer.php).
// What only an invoice has is here: its number and dates, the delivery date, the customer number, the
// note on a tax-exempt supply and how it is paid.
$invoice = $this->invoice;
$shop = $this->shopData;
// How to pay: the bank details are in the footer of every page, so the request to pay does not repeat them.
?>
<!DOCTYPE html>
<html lang="<?php echo KText::getLanguageCode();?>">
<head>
	<meta charset="UTF-8">
	<meta http-equiv="Content-Type" content="text/html; charset=utf-8" />
	<title><?php echo hsc(KText::_('Invoice').' '.$invoice['number']);?></title>
</head>
<body class="body-pdf body-pdf-invoice layout-invoice">

<?php $this->renderView('head'); ?>

<style>
	.invoice-notes { margin-top: 6mm; font-size: 9pt; line-height: 1.5; }
	.invoice-notes > div + div { margin-top: 2.5mm; }
	/* A note or the request to pay is never cut in two at a page break */
	.invoice-notes > div { page-break-inside: avoid; }
</style>

<?php // Two columns: the invoice's details are many rows, too many for a third of the width - the delivery address goes under the customer. ?>
<table class="parties">
	<tr>
		<td class="parties-col parties-left">
			<div class="party-block recipient">
				<div class="block-label"><?php echo KText::_('COMMERCE2_PDF_CUSTOMER', 'Customer');?></div>
				<?php foreach ($this->recipientLines as $line) { ?><div><?php echo hsc($line);?></div><?php } ?>
			</div>
			<?php if ($this->deliveryLines) { ?>
				<div class="party-block delivery">
					<div class="block-label"><?php echo KText::_('COMMERCE2_STORE_SHIPPING_ADDRESS');?></div>
					<?php foreach ($this->deliveryLines as $line) { ?><div><?php echo hsc($line);?></div><?php } ?>
				</div>
			<?php } ?>
		</td>
		<td class="parties-gap"></td>
		<td class="parties-col parties-right">
			<div class="party-block data-block">
				<div class="block-label"><?php echo KText::_('Details');?></div>
				<table class="meta">
					<tr><td class="key"><?php echo KText::_('Invoice no.');?></td><td class="invoice-number"><?php echo hsc($invoice['number']);?></td></tr>
					<tr><td class="key"><?php echo KText::_('COMMERCE2_PDF_ISSUE_DATE', 'Issue date');?></td><td class="invoice-date issue-date"><?php echo hsc($this->documentDate($invoice['date']));?></td></tr>
					<tr><td class="key"><?php echo KText::_('INVOICE_PDF_DELIVERY_DATE', 'Delivery date');?></td><td class="delivery-date"><?php echo hsc($this->documentDate($invoice['deliveryDate']));?></td></tr>
					<tr><td class="key"><?php echo KText::_('COMMERCE2_PDF_ORDER_NO', 'Order no.');?></td><td class="order-number"><?php echo hsc(isset($invoice['orderNumber']) ? $invoice['orderNumber'] : (string) (int) $invoice['orderId']);?></td></tr>
					<tr><td class="key"><?php echo KText::_('INVOICE_PDF_ORDER_DATE', 'Order date');?></td><td class="order-date"><?php echo hsc(KenedoTimeHelper::getFormattedIn($invoice['orderDate'], '', $this->documentTimeZone, true));?></td></tr>
					<tr><td class="key"><?php echo KText::_('INVOICE_PDF_CUSTOMER_NO', 'Customer no.');?></td><td class="customer-number"><?php echo (int) $invoice['customerNumber'];?></td></tr>
					<?php if (!empty($invoice['buyerReference'])) { ?>
						<tr><td class="key"><?php echo KText::_('INVOICE_PDF_BUYER_REFERENCE', 'Buyer reference');?></td><td class="buyer-reference"><?php echo hsc($invoice['buyerReference']);?></td></tr>
					<?php } ?>
					<?php if (!empty($invoice['customerReference'])) { ?>
						<tr><td class="key"><?php echo KText::_('INVOICE_PDF_YOUR_REFERENCE', 'Your reference');?></td><td class="customer-reference"><?php echo hsc($invoice['customerReference']);?></td></tr>
					<?php } ?>
					<?php if ($invoice['paymentMethod'] !== '') { ?>
						<tr><td class="key"><?php echo KText::_('Payment method');?></td><td class="payment-method"><?php echo hsc($invoice['paymentMethod']);?></td></tr>
					<?php } ?>
					<?php if ($invoice['dueDate'] !== '') { ?>
						<tr><td class="key"><?php echo KText::_('INVOICE_PDF_DUE_DATE', 'Due date');?></td><td class="due-date"><?php echo hsc($this->documentDate($invoice['dueDate']));?></td></tr>
					<?php } ?>
				</table>
			</div>
		</td>
	</tr>
</table>

<h1 class="document-title"><?php echo KText::_('Invoice');?> <?php echo hsc($invoice['number']);?></h1>

<?php $this->renderView('lines'); ?>

<div class="invoice-notes">

	<?php if (!empty($invoice['taxNote'])) { ?>
		<div class="tax-exempt-note <?php echo hsc($invoice['taxExempt']);?>">
			<?php echo hsc($invoice['taxNote']);?>
			<?php if ($invoice['customerVatId'] !== '') { ?><br /><?php echo hsc(sprintf(KText::_('TAX_TREATMENT_CUSTOMER_VAT_ID', 'Customer VAT ID %s'), $invoice['customerVatId']));?><?php } ?>
			<?php $proof = !empty($invoice['vatIdCheck']) ? $this->vatIdProofLine($invoice['vatIdCheck']['status'], $invoice['vatIdCheck']['checkedAt'], $invoice['vatIdCheck']['ref']) : ''; ?>
			<?php if ($proof !== '') { ?><br /><span class="cb-vat-id-check-line"><?php echo hsc($proof);?></span><?php } ?>
			<?php if ($invoice['sellerVatId'] !== '') { ?><br /><?php echo hsc(sprintf(KText::_('TAX_TREATMENT_SELLER_VAT_ID', 'Our VAT ID %s'), $invoice['sellerVatId']));?><?php } ?>
		</div>
	<?php } elseif ($invoice['taxExempt'] === 'intra-eu') { ?>
		<div class="tax-exempt-note intra-eu"><?php echo hsc(sprintf(KText::_('INVOICE_PDF_NOTE_INTRA_EU', 'Tax-exempt intra-Community supply under Article 138 of Directive 2006/112/EC. VAT ID of the customer %s, VAT ID of the supplier %s.'), $invoice['customerVatId'], (string) $shop->shopuid));?></div>
	<?php } elseif ($invoice['taxExempt'] === 'export') { ?>
		<div class="tax-exempt-note export"><?php echo hsc(KText::_('INVOICE_PDF_NOTE_EXPORT', 'Tax-exempt export supply under Article 146 of Directive 2006/112/EC.'));?></div>
	<?php } ?>

	<?php
	// How to pay follows the order's payment state and method (ConfigboxInvoiceDocument::paymentKind()):
	// a paid order says so, cash on delivery is paid to the carrier, only a bank transfer order is asked
	// to transfer - with the payment terms and the account - and anything else gets a neutral sentence.
	$amountDue = ConfigboxCurrencyHelper::getFormatted((float) $this->quote['totals']['gross'], false).' '.$this->quote['currency'];
	$paymentKind = isset($invoice['paymentKind']) ? $invoice['paymentKind'] : (($invoice['paidOn'] !== '') ? 'paid' : 'transfer');
	?>
	<?php if ($paymentKind === 'paid') { ?>
		<div class="payment-status paid">
			<?php if ($invoice['paymentMethod'] !== '') { ?>
				<?php echo hsc(sprintf(KText::_('INVOICE_PDF_PAID_BY', 'Paid in full on %s by %s. Thank you.'), $this->documentDate($invoice['paidOn']), $invoice['paymentMethod']));?>
			<?php } else { ?>
				<?php echo hsc(sprintf(KText::_('INVOICE_PDF_PAID', 'Paid in full on %s. Thank you.'), $this->documentDate($invoice['paidOn'])));?>
			<?php } ?>
		</div>
	<?php } elseif ($paymentKind === 'cash_on_delivery') { ?>
		<div class="payment-status open cash-on-delivery">
			<?php echo hsc(sprintf(KText::_('INVOICE_PDF_PAY_CASH_ON_DELIVERY', 'Payable in cash on delivery: %s.'), $amountDue));?>
		</div>
	<?php } elseif ($paymentKind === 'transfer') { ?>
		<div class="payment-status open transfer">
			<?php if ($invoice['dueDate'] !== '') { ?>
				<?php echo hsc(sprintf(KText::_('INVOICE_PDF_PAY_BY', 'Please transfer %s by %s without deduction, quoting the invoice number %s.'), $amountDue, $this->documentDate($invoice['dueDate']), $invoice['number']));?>
				<?php echo hsc(sprintf(KText::_('INVOICE_PDF_PAYMENT_TERMS_DAYS', 'Payment terms: %s days net.'), (int) $invoice['paymentDays']));?>
			<?php } else { ?>
				<?php echo hsc(sprintf(KText::_('INVOICE_PDF_PAY_ON_RECEIPT', 'Please transfer %s on receipt without deduction, quoting the invoice number %s.'), $amountDue, $invoice['number']));?>
			<?php } ?>
			<?php
			$bank = array_filter(array(
				trim((string) $shop->shopbankaccountholder) !== '' ? sprintf(KText::_('INVOICE_PDF_BANK_HOLDER', 'Account holder %s'), trim((string) $shop->shopbankaccountholder)) : '',
				trim((string) $shop->shopbankname),
				trim((string) $shop->shopiban) !== '' ? 'IBAN '.trim((string) $shop->shopiban) : '',
				trim((string) $shop->shopbic) !== '' ? 'BIC '.trim((string) $shop->shopbic) : '',
			), 'strlen');
			?>
			<?php if (trim((string) $shop->shopiban) !== '' || trim((string) $shop->shopbankaccount) !== '') { ?>
				<?php if (trim((string) $shop->shopiban) === '') { $bank[] = trim((string) $shop->shopbankaccount); } ?>
				<br /><span class="bank-details"><?php echo hsc(sprintf(KText::_('INVOICE_PDF_BANK_DETAILS', 'Our bank account: %s'), implode(' · ', $bank)));?></span>
			<?php } ?>
		</div>
	<?php } else { ?>
		<div class="payment-status open neutral">
			<?php echo hsc(sprintf(KText::_('INVOICE_PDF_AMOUNT_DUE', 'Amount due: %s. Please quote the invoice number %s with your payment.'), $amountDue, $invoice['number']));?>
		</div>
	<?php } ?>

	<?php
	// A payment method can add its own block (a payment service's account details, say)
	echo $this->getPaymentMethodInvoiceHtml();
	?>

</div>

</body>
</html>
