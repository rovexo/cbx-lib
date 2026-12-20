<?php
defined('CB_VALID_ENTRY') or die();
/**
 * @var $this ConfigboxViewCommerce2Order
 *
 * How the unpaid order is paid, beside its addresses: the payment details the method showed when the order was placed
 * ($this->paymentInstructionsHtml, a bank transfer's account), else the method's sentence ($this->paymentNote, the
 * invoice's "You will receive an invoice ..."). Nothing for a paid order or a method with neither.
 */
if ($this->paymentInstructionsHtml) { ?>
	<section class="cb-card commerce2-card commerce2-payment-instructions">
		<h2 class="cb-eyebrow commerce2-card-title"><?php echo KText::_('COMMERCE2_PAYMENT_INSTRUCTIONS_TITLE');?></h2>
		<?php /* Provider-built, already hsc()-escaped inside the provider. */ echo $this->paymentInstructionsHtml; ?>
	</section>
<?php } elseif ($this->paymentNote !== '') { ?>
	<section class="cb-card commerce2-card commerce2-payment-instructions commerce2-payment-note-card">
		<h2 class="cb-eyebrow commerce2-card-title"><?php echo KText::_('COMMERCE2_PAYMENT_INSTRUCTIONS_TITLE');?></h2>
		<p class="commerce2-payment-note"><?php echo hsc($this->paymentNote);?></p>
	</section>
<?php }
