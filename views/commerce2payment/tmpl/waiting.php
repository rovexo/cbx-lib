<?php
defined('CB_VALID_ENTRY') or die();
/**
 * @var $this ConfigboxViewCommerce2Payment
 *
 * Waiting for the provider's word: at once in the poll flow, else once the card was sent. The script shows the card
 * and writes other words into its title and text while it does not know more.
 */
?>
<section class="cb-card cb-payment-state commerce2-bridge-processing" tabindex="-1"<?php echo $this->showCardForm ? ' hidden="hidden"' : '';?>>
	<span class="cb-payment-state-icon is-waiting"><?php echo ConfigboxStorefrontIconHelper::get('clock');?></span>
	<h2 class="cb-payment-state-title"><?php echo KText::_('COMMERCE2_PAYMENT_WAITING_TITLE', 'We are waiting for the payment to be confirmed');?></h2>
	<p class="cb-payment-state-text" role="status"><?php echo KText::_('COMMERCE2_PAYMENT_WAITING_TEXT', 'This can take a minute. You may close this page or go back to your order, the payment goes on.');?></p>
</section>
