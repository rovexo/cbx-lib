<?php
defined('CB_VALID_ENTRY') or die();
/**
 * @var $this ConfigboxViewCommerce2Payment
 *
 * TWINT on our page (Worldline Direct). Before Pay: what will happen. After Pay: Worldline's QR code and pairing code,
 * which the customer scans or types into the TWINT app, and the wait for the approval there. configbox/payments/worldlinetwint
 * switches between the two panels ([data-twint-step]) and fills the code in; a reload while a code is open shows it
 * again ($this->clientPayload['twint']).
 */
$twint = (array) ($this->clientPayload['twint'] ?? array());
$hasCode = !empty($twint['qrCode']) || !empty($twint['pairingToken']);
?>
<?php if (!empty($this->clientPayload['testMode'])) { ?>
	<p class="cb-notice commerce2-twint-testhint"><?php echo KText::_('COMMERCE2_PAYMENT_TWINT_TESTHINT', 'Test mode: no money moves. Worldline\'s TWINT simulator approves the payment by itself after a short while.');?></p>
<?php } ?>

<div class="commerce2-twint" data-twint-root="1">

	<div class="commerce2-twint-step commerce2-twint-start" data-twint-step="start"<?php echo $hasCode ? ' hidden="hidden"' : '';?>>
		<span class="commerce2-twint-mark" aria-hidden="true">TWINT</span>
		<p class="cb-hint"><?php echo KText::_('COMMERCE2_PAYMENT_TWINT_INTRO', 'Press Pay and a code appears here. Scan it with the TWINT app, or type the code in, and confirm the payment in the app. You stay on this page.');?></p>
	</div>

	<div class="commerce2-twint-step commerce2-twint-code" data-twint-step="code"<?php echo $hasCode ? '' : ' hidden="hidden"';?>>

		<figure class="commerce2-twint-qr">
			<img class="commerce2-twint-qr-image" data-twint-qr="1" src="<?php echo hsc((string) ($twint['qrCode'] ?? ''));?>" alt="<?php echo hsc(KText::_('COMMERCE2_PAYMENT_TWINT_QR_ALT', 'QR code for the TWINT app'));?>" width="200" height="200"<?php echo empty($twint['qrCode']) ? ' hidden="hidden"' : '';?> />
		</figure>

		<div class="commerce2-twint-instructions">
			<ol class="commerce2-twint-steps">
				<li><?php echo KText::_('COMMERCE2_PAYMENT_TWINT_STEP_OPEN', 'Open the TWINT app on your phone.');?></li>
				<li><?php echo KText::_('COMMERCE2_PAYMENT_TWINT_STEP_SCAN', 'Scan the QR code, or enter the code below.');?></li>
				<li><?php echo KText::_('COMMERCE2_PAYMENT_TWINT_STEP_CONFIRM', 'Confirm the payment in the app.');?></li>
			</ol>
			<p class="commerce2-twint-token-label"><?php echo KText::_('COMMERCE2_PAYMENT_TWINT_TOKEN_LABEL', 'Code to enter in the app');?></p>
			<p class="commerce2-twint-token" data-twint-token="1"><?php echo hsc((string) ($twint['pairingToken'] ?? ''));?></p>
		</div>

		<p class="commerce2-twint-status" role="status" aria-live="polite">
			<span class="cb-payment-state-icon is-waiting commerce2-twint-waiting-icon" aria-hidden="true"><?php echo ConfigboxStorefrontIconHelper::get('clock');?></span>
			<span class="commerce2-twint-status-text" data-twint-status="1"><?php echo KText::_('COMMERCE2_PAYMENT_TWINT_WAITING', 'Waiting for your confirmation in the TWINT app...');?></span>
		</p>

		<button type="button" class="cb-btn cb-btn-outline commerce2-twint-renew" data-twint-renew="1" hidden="hidden"><?php echo KText::_('COMMERCE2_PAYMENT_TWINT_RENEW', 'Show a new code');?></button>

	</div>

</div>

<script type="application/json" class="commerce2-twint-texts"><?php echo json_encode(array(
	'expired'       => KText::_('COMMERCE2_PAYMENT_TWINT_EXPIRED', 'The code has expired. Show a new code to pay.'),
	'declinedTitle' => KText::_('PAYMENTS_RESULT_NOT_COMPLETED_TITLE'),
	'declinedText'  => KText::_('COMMERCE2_PAYMENT_TWINT_DECLINED', 'No money was taken. Press Pay for a new code, or choose another way to pay.'),
	'waiting'       => KText::_('COMMERCE2_PAYMENT_TWINT_WAITING', 'Waiting for your confirmation in the TWINT app...'),
), JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);?></script>
