<?php
defined('CB_VALID_ENTRY') or die();
/**
 * @var $this ConfigboxViewCommerce2Payment
 *
 * Square's card form: configbox/payments/squarecard attaches it into [data-square-card] with the attempt's application id
 * and location ($this->clientPayload). The card's fields are Square's, in a frame of its own; the bank's check (3-D Secure)
 * opens over the page. A store's script changes the form's options with the event cbx:square-options and the bank's
 * check's details with cbx:square-verification.
 */
?>
<?php if (!empty($this->clientPayload['testMode'])) { ?>
	<p class="cb-notice commerce2-square-testhint"><?php echo KText::_('COMMERCE2_PAYMENT_SQUARE_TESTHINT', 'Test mode: no money moves. Use the test card 4111 1111 1111 1111 with any later date, the code 111 and any postcode; 4000 0000 0000 0002 is declined.');?></p>
<?php } ?>

<div class="commerce2-square-card cb-payment-provider-fields" data-square-card="1"></div>
