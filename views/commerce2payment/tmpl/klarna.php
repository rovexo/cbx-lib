<?php
defined('CB_VALID_ENTRY') or die();
/**
 * @var $this ConfigboxViewCommerce2Payment
 *
 * Where Klarna's widget goes: configbox/payments/klarna loads it. The customer signs in and pays in Klarna's window, which
 * "Pay" opens over the page.
 */
?>
<p class="cb-hint commerce2-klarna-hint"><?php echo KText::_('COMMERCE2_PAYMENT_KLARNA_WINDOW', 'Klarna opens in a window. Choose there how you want to pay - you stay in our shop.');?></p>
<div id="commerce2-klarna-widget" class="commerce2-klarna-widget"></div>
