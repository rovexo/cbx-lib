<?php
defined('CB_VALID_ENTRY') or die();
/** @var $this ConfigboxViewCheckoutpspbridge */

/**
 * The "hosted payment page" — except there is no PSP to send the buyer to, so this stands in for one.
 *
 * A real bridge auto-submits a form to the provider and the buyer comes back via successUrl while the
 * IPN arrives separately. Here the bridge deliberately does NOT settle anything: it shows what a caller
 * needs to POST to the notification URL and offers the same continue link a real return would use. The
 * order stays unpaid until IpnCallbacktest accepts a callback, which is the whole point — the payment
 * and the browser return are separate events, and this connector exists to make that separation
 * testable.
 */
?>
<div id="checkoutform" class="psp-bridge-callbacktest">

	<p><?php echo KText::_('This is a test payment method. No money moves and no payment provider is contacted.');?></p>

	<p><?php echo KText::_('The order stays unpaid until a notification request confirms it. Send that request to the URL below.');?></p>

	<dl class="callbacktest-details">
		<dt><?php echo KText::_('Notification URL');?></dt>
		<dd><code class="callbacktest-notification-url"><?php echo hsc($this->notificationUrl);?></code></dd>

		<dt><?php echo KText::_('Order ID');?></dt>
		<dd><code class="callbacktest-order-id"><?php echo hsc($this->orderRecord->id);?></code></dd>

		<dt><?php echo KText::_('Amount');?></dt>
		<dd><code class="callbacktest-amount"><?php echo hsc(round($this->orderRecord->payableAmount, 2));?></code></dd>
	</dl>

	<a class="trigger-redirect-to-psp" href="<?php echo hsc($this->successUrl);?>"><?php echo KText::_('Continue');?></a>

</div>
