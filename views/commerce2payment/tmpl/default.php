<?php
defined('CB_VALID_ENTRY') or die();
/** @var $this ConfigboxViewCommerce2Payment */

$bridgeData = array(
	'providerKey' => (string) $this->order->payment_provider_key,
	'flow'        => $this->flow,
	'config'      => $this->clientAssets['config'] ?? array(),
	'payload'     => $this->clientPayload,
	'orderId'     => (int) $this->orderId,
	'urlConfirm'  => $this->urlConfirm,
	'urlStatus'   => $this->urlStatus,
	'returnUrl'   => $this->returnUrl,
	'cancelUrl'   => $this->cancelUrl,
	// The full tag: Stripe knows English and British English
	'locale'      => KText::getLanguageTag(),
	// The provider's fields start with the order's billing address
	'billingDetails' => $this->billingDetails ? $this->billingDetails : new stdClass(),
	'texts'       => array(
		'declinedTitle'   => $this->showCardForm ? KText::_('COMMERCE2_PAYMENT_DECLINED_TITLE', 'The card was declined.') : KText::_('PAYMENTS_RESULT_NOT_COMPLETED_TITLE'),
		'declinedText'    => $this->showCardForm ? KText::_('COMMERCE2_PAYMENT_DECLINED_TEXT', 'No money was taken. Check the details or use another card.') : KText::_('PAYMENTS_RESULT_NO_MONEY', 'No money was taken.'),
		'notStartedTitle' => KText::_('COMMERCE2_PAYMENT_NOT_STARTED_TITLE', 'The payment could not be started.'),
		'notStartedText'  => KText::_('COMMERCE2_PAYMENT_NOT_STARTED_TEXT', 'No money was taken. Try again later or contact us.'),
		'unknownTitle'    => KText::_('COMMERCE2_PAYMENT_UNKNOWN_TITLE', 'We do not know yet whether the payment went through'),
		'unknownText'     => KText::_('COMMERCE2_PAYMENT_UNKNOWN_TEXT', 'Please do not pay again. We keep asking the payment provider, and this page tells you as soon as we know.'),
		'late'            => KText::_('COMMERCE2_PAYMENT_TIMEOUT'),
	),
);
?>
<div <?php echo $this->getViewAttributes();?>>

	<?php // Leads to the order's page and ends nothing: a payment that is under way goes on ?>
	<a class="cb-link commerce2-back-link" href="<?php echo hsc($this->cancelUrl);?>"><?php echo ConfigboxStorefrontIconHelper::get('chevron-left');?><?php echo hsc($this->cancelLabel);?></a>

	<h1 class="cb-payment-title"><?php echo hsc($this->getPageTitle());?></h1>

	<div class="commerce2-checkout-grid">

		<div class="commerce2-checkout-main">

			<?php if ($this->showCardForm) { ?>

				<section class="cb-card cb-payment-card commerce2-payment-form-card">

					<h2 class="cb-title"><?php echo KText::_('COMMERCE2_PAYMENT_CARD_FORM_TITLE', 'Card details');?></h2>

					<form class="commerce2-card-form cb-payment-form" method="post" novalidate="novalidate">

						<?php if ($this->isTestMode) { ?>
							<p class="cb-notice commerce2-card-testhint"><?php echo KText::_('COMMERCE2_PAYMENT_CARD_TESTHINT');?></p>
						<?php } ?>

						<?php $this->renderView('message');?>

						<?php // The script shows it and the provider mounts its own fields into it ?>
						<div id="commerce2-stripe-element" class="commerce2-stripe-element cb-payment-provider-fields" hidden="hidden"></div>

						<?php if ($this->providerDrawsFields === false) { ?>
							<?php $this->renderView('cardfields');?>
						<?php } ?>

						<?php // Disabled until commerce2payment.js has bound its handler: pressed before that, the browser
						// itself would send the form and leave the page without a payment ?>
						<button type="submit" class="cb-btn cb-btn-primary cb-btn-lg cb-btn-block is-waiting commerce2-pay-button button-commerce2-pay" disabled="disabled">
							<span class="cb-btn-label-idle"><?php echo KText::sprintf('COMMERCE2_PAYMENT_CARD_PAY_AMOUNT', cbdocprice($this->order->total_gross, $this->order));?></span>
							<span class="cb-btn-label-busy" data-label="<?php echo hsc(KText::_('COMMERCE2_PAYMENT_CARD_PROCESSING'));?>"></span>
						</button>

					</form>

					<?php if ($this->providerDrawsFields) { ?>
						<p class="cb-hint cb-payment-trust"><?php echo ConfigboxStorefrontIconHelper::get('lock');?><span><?php echo KText::_('COMMERCE2_PAYMENT_CARD_DIRECT', 'Your card details go straight to the payment provider.');?></span></p>
					<?php } ?>

				</section>

				<?php // The bank's check (3DS): a connector fills the container and takes `hidden` off it ?>
				<section class="cb-card cb-payment-card commerce2-bank-check">
					<h2 class="cb-title"><?php echo KText::_('COMMERCE2_PAYMENT_BANK_CHECK_TITLE', 'Confirm with your bank');?></h2>
					<p class="cb-hint"><?php echo KText::_('COMMERCE2_PAYMENT_BANK_CHECK_TEXT', 'Your bank wants to be sure it is you. Follow the steps below.');?></p>
					<div id="commerce2-3ds-container" class="commerce2-3ds-container" hidden="hidden"></div>
				</section>

			<?php } else {
				$this->renderView('message');
			} ?>

			<?php $this->renderView('waiting');?>

		</div>

		<?php $this->renderView('order');?>

	</div>

	<script type="application/json" id="commerce2-payment-bridge-data"><?php echo json_encode($bridgeData, JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);?></script>

	<?php /* Provider client SDK scripts (e.g. Stripe.js), loaded only for the chosen provider. */ ?>
	<?php foreach (($this->clientAssets['scripts'] ?? array()) as $src) { ?>
		<script src="<?php echo hsc($src);?>"></script>
	<?php } ?>

</div>
