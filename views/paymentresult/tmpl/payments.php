<?php
defined('CB_VALID_ENTRY') or die();
/**
 * @var $this ConfigboxViewPaymentresult
 * The state-aware payment result page of the payments subsystem. One template, four states —
 * the customer always lands HERE, and the page tells the truth about the money.
 */
$state = $this->payment->state;
?>
<div <?php echo $this->getViewAttributes();?>>
<?php /* The data-* set is the tracking surface of docs §15: selector-based GTM triggers read the
         journey step (and provider/flow/attempt) here without parsing anything. PII-free. */ ?>
<div class="cbx-payment-result state-<?php echo hsc($state);?>" data-payment-state="<?php echo hsc($state);?>"
     data-outcome="<?php echo hsc($this->outcome);?>"
     data-order-id="<?php echo (int) $this->orderRecord->id;?>"
     data-provider="<?php echo hsc($this->payment->provider);?>"
     data-flow="<?php echo hsc($this->payment->flow);?>"
     data-attempt="<?php echo (int) $this->attempt;?>"
     data-test-mode="<?php echo (int) $this->payment->test_mode;?>"
     <?php if ($this->pollEnabled) { ?>data-poll="1" data-status-url="<?php echo hsc($this->statusUrl);?>"<?php } ?>>

	<?php if ($state == ConfigboxPaymentState::SETTLED) { ?>

		<h1 class="payment-result-title"><?php echo KText::_('Thank you for your order.');?></h1>
		<p class="payment-result-paid"><?php echo KText::sprintf('PAYMENTS_RESULT_PAID_INTRO', $this->orderRecord->order_number);?></p>

	<?php } elseif ($state == ConfigboxPaymentState::PENDING && !empty($this->instructions)) { ?>

		<h1 class="payment-result-title"><?php echo KText::_('Thank you for your order.');?></h1>
		<p class="payment-result-instructions-intro"><?php echo KText::_('PAYMENTS_RESULT_TRANSFER_INTRO');?></p>

		<div class="cbx-transfer-instructions">
			<h2><?php echo hsc($this->instructions['headline'] ?? KText::_('PAYMENTS_RESULT_TRANSFER_HEADLINE'));?></h2>

			<?php if (($this->instructions['kind'] ?? '') == 'swissqrbill') { ?>
				<?php if ($this->qrSvg !== '') { ?>
					<?php /* Our own renderer's output from our own payload — raw on purpose; the
					         data-payload attribute is what integrations and the E2E read. */ ?>
					<div class="cbx-transfer-qr" style="width: 220px; max-width: 100%"
					     data-payload="<?php echo hsc($this->instructions['qrPayload']);?>"><?php echo $this->qrSvg;?></div>
				<?php } ?>
				<table class="cbx-transfer-table">
					<tr><th><?php echo KText::_('Account holder');?></th><td><?php echo hsc($this->instructions['creditor']['name']);?></td></tr>
					<tr><th>IBAN</th><td><?php echo hsc($this->instructions['creditor']['iban']);?></td></tr>
					<tr><th><?php echo KText::_('Amount');?></th><td><?php echo hsc($this->instructions['currency'].' '.$this->instructions['amount']);?></td></tr>
					<tr><th><?php echo KText::_('Reference');?></th><td class="cbx-transfer-reference"><?php echo hsc($this->instructions['reference']);?></td></tr>
				</table>
				<p class="cbx-transfer-reference-note"><?php echo KText::_('PAYMENTS_RESULT_REFERENCE_NOTE');?></p>
			<?php } else { ?>
				<?php foreach ((array) ($this->instructions['lines'] ?? array()) as $line) { ?>
					<p class="cbx-transfer-line"><?php echo hsc($line);?></p>
				<?php } ?>
				<?php if (!empty($this->instructions['reference'])) { ?>
					<p class="cbx-transfer-reference"><?php echo hsc($this->instructions['reference']);?></p>
				<?php } ?>
			<?php } ?>
		</div>

	<?php } elseif ($state == ConfigboxPaymentState::PENDING && !empty($this->clientConfig)) { ?>

		<h1 class="payment-result-title"><?php echo KText::_('PAYMENTS_RESULT_ONSITE_TITLE');?></h1>
		<div class="cbx-onsite-payment"
		     data-client-module="<?php echo hsc($this->clientModuleId);?>"
		     data-client-config="<?php echo hsc(json_encode($this->clientConfig));?>"
		     data-return-url="<?php echo hsc($this->onsiteReturnUrl);?>"></div>
		<div class="cbx-onsite-messages" aria-live="polite"></div>

	<?php } elseif ($state == ConfigboxPaymentState::PENDING) { ?>

		<h1 class="payment-result-title"><?php echo KText::_('PAYMENTS_RESULT_PENDING_TITLE');?></h1>
		<p class="payment-result-pending"><?php echo KText::_('PAYMENTS_RESULT_PENDING_INTRO');?></p>

	<?php } else { ?>

		<h1 class="payment-result-title"><?php echo KText::_('PAYMENTS_RESULT_NOT_COMPLETED_TITLE');?></h1>
		<p class="payment-result-failed"><?php echo KText::_('PAYMENTS_RESULT_NOT_COMPLETED_INTRO');?></p>

		<?php /* The fork instead of the wall (docs §15): back to the checkout in the state the
		         customer left it — address saved, selections stored — to retry or switch the
		         payment method. The cart page reopens the checkout for this order on arrival. */ ?>
		<p><a class="btn trigger-back-to-checkout" href="<?php echo hsc($this->backToCheckoutUrl);?>"><?php echo KText::_('PAYMENTS_RESULT_BACK_TO_CHECKOUT');?></a></p>
		<p><a href="<?php echo hsc($this->linkToOrder);?>"><?php echo KText::_('PAYMENTS_RESULT_VIEW_ORDER');?></a></p>

	<?php } ?>

	<?php if ($this->purchaseData !== null) { ?>
		<?php /* The ecommerce tracking contract (docs §6): emitted ONCE per order, only when paid.
		         Integrations read this blob — GA4's purchase event maps 1:1 — and never scrape markup. */ ?>
		<script type="application/json" id="cbx-purchase-data"><?php echo json_encode($this->purchaseData);?></script>
	<?php } ?>

	<div class="payment-result-links">
		<a href="<?php echo hsc($this->linkToOrder);?>"><?php echo KText::_('PAYMENTS_RESULT_ORDER_DETAILS');?></a>
		<?php if ($this->showContinueButton) { ?>
			<a href="<?php echo hsc($this->urlContinueShopping);?>"><?php echo KText::_('Continue shopping');?></a>
		<?php } ?>
	</div>

</div>
</div>
