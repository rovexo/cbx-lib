<?php
defined('CB_VALID_ENTRY') or die();
/**
 * @var $this ConfigboxViewCommerce2Payment
 *
 * "Pay" of a card form or of Klarna's widget, with the amount and its busy state.
 */
?>
<?php // Disabled until commerce2payment.js has bound its handler: pressed before that, the browser
// itself would send the form and leave the page without a payment ?>
<button type="submit" class="cb-btn cb-btn-primary cb-btn-lg cb-btn-block is-waiting commerce2-pay-button button-commerce2-pay" disabled="disabled">
	<span class="cb-btn-label-idle"><?php echo KText::sprintf('COMMERCE2_PAYMENT_CARD_PAY_AMOUNT', cbdocprice($this->order->total_gross, $this->order));?></span>
	<span class="cb-btn-label-busy" data-label="<?php echo hsc($this->showCardForm ? KText::_('COMMERCE2_PAYMENT_CARD_PROCESSING') : KText::_('COMMERCE2_PAYMENT_KLARNA_BUSY', 'Waiting for Klarna…'));?>"></span>
</button>
