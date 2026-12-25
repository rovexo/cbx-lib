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
		'declinedTitle'   => (($this->showCardForm || $this->isWallet) && $this->flow !== 'paypal') ? KText::_('COMMERCE2_PAYMENT_DECLINED_TITLE', 'The card was declined.') : KText::_('PAYMENTS_RESULT_NOT_COMPLETED_TITLE'),
		'declinedText'    => ($this->flow === 'paypal' || $this->isWallet) ? KText::_('COMMERCE2_PAYMENT_PAYPAL_DECLINED_TEXT', 'No money was taken. Try again or choose another way to pay.') : ($this->showCardForm ? KText::_('COMMERCE2_PAYMENT_DECLINED_TEXT', 'No money was taken. Check the details or use another card.') : KText::_('PAYMENTS_RESULT_NO_MONEY', 'No money was taken.')),
		'notStartedTitle' => KText::_('COMMERCE2_PAYMENT_NOT_STARTED_TITLE', 'The payment could not be started.'),
		'notStartedText'  => KText::_('COMMERCE2_PAYMENT_NOT_STARTED_TEXT', 'No money was taken. Try again later or contact us.'),
		'unknownTitle'    => KText::_('COMMERCE2_PAYMENT_UNKNOWN_TITLE', 'We do not know yet whether the payment went through'),
		'unknownText'     => KText::_('COMMERCE2_PAYMENT_UNKNOWN_TEXT', 'Please do not pay again. We keep asking the payment provider, and this page tells you as soon as we know.'),
		'cancelledTitle'  => KText::_('COMMERCE2_PAYMENT_CANCELLED_TITLE', 'You cancelled the payment.'),
		'cancelledText'   => KText::_('PAYMENTS_RESULT_NO_MONEY', 'No money was taken.'),
		'refusedText'     => KText::_('COMMERCE2_PAYMENT_KLARNA_REFUSED', 'Klarna is not available for this order. Please choose another payment method.'),
		'late'            => KText::_('COMMERCE2_PAYMENT_TIMEOUT'),
		// Why a card was declined, by the provider's decline code; any other code gets declinedText
		'declineReasons'  => ($this->showCardForm || $this->isWallet) ? array(
			'incorrect_cvc'           => KText::_('COMMERCE2_PAYMENT_DECLINED_CVC', 'The security code does not match the card. No money was taken. Check it and try again.'),
			'expired_card'            => KText::_('COMMERCE2_PAYMENT_DECLINED_EXPIRED', 'The card has expired or the date is wrong. No money was taken. Check the date or use another card.'),
			'insufficient_funds'      => KText::_('COMMERCE2_PAYMENT_DECLINED_FUNDS', 'The card\'s bank declined the amount. No money was taken. Use another card.'),
			'invalid_card'            => KText::_('COMMERCE2_PAYMENT_DECLINED_INVALID_CARD', 'The card number is not valid. No money was taken. Check it or use another card.'),
			'authentication_required' => KText::_('COMMERCE2_PAYMENT_DECLINED_AUTHENTICATION', 'Your bank could not confirm that it is you. No money was taken. Try again or use another card.'),
			'card_not_supported'      => KText::_('COMMERCE2_PAYMENT_DECLINED_NOT_SUPPORTED', 'This kind of card is not taken here. No money was taken. Use another card.'),
		) : new stdClass(),
	),
);
?>
<div <?php echo $this->getViewAttributes();?>>

	<?php // Leads to the order's page and ends nothing: a payment that is under way goes on ?>
	<a class="cb-link commerce2-back-link" href="<?php echo hsc($this->cancelUrl);?>"><?php echo ConfigboxStorefrontIconHelper::get('chevron-left');?><?php echo hsc($this->cancelLabel);?></a>

	<h1 class="cb-payment-title"><?php echo hsc($this->getPageTitle());?></h1>

	<div class="commerce2-checkout-grid">

		<div class="commerce2-checkout-main">

			<?php if ($this->flow === 'paypal') { ?>

				<?php $this->renderView('paypal');?>

			<?php } elseif ($this->showPayForm) { ?>

				<section class="cb-card cb-payment-card commerce2-payment-form-card">

					<h2 class="cb-title" id="commerce2-payment-form-title"><?php echo hsc($this->formTitle);?></h2>

					<form class="commerce2-card-form cb-payment-form" method="post" novalidate="novalidate">

						<?php if ($this->isTestMode && $this->flow !== 'postfinance') { ?>
							<p class="cb-notice commerce2-card-testhint"><?php echo KText::_('COMMERCE2_PAYMENT_CARD_TESTHINT');?></p>
						<?php } ?>

						<?php $this->renderView('message');?>

						<?php // The script shows it and the provider mounts its own fields into it ?>
						<?php if ($this->flow === 'klarna') { ?>
							<?php $this->renderView('klarna');?>
						<?php } else { ?>
							<div id="commerce2-stripe-element" class="commerce2-stripe-element cb-payment-provider-fields" hidden="hidden"></div>
						<?php } ?>

						<?php if ($this->formPart !== '') { ?>
							<?php $this->renderView($this->formPart);?>
						<?php } elseif ($this->flow === 'postfinance') { ?>
							<?php $this->renderView('postfinance');?>
						<?php } elseif ($this->providerDrawsFields === false) { ?>
							<?php $this->renderView('cardfields');?>
						<?php } ?>

						<?php if ($this->isWallet === false) { ?>
							<?php $this->renderView('paybutton');?>
						<?php } ?>

					</form>

					<?php if ($this->providerDrawsFields && $this->showCardForm) { ?>
						<p class="cb-hint cb-payment-trust commerce2-card-trust"><?php echo ConfigboxStorefrontIconHelper::get('lock');?><span><?php echo KText::_('COMMERCE2_PAYMENT_CARD_DIRECT', 'Your card details go straight to the payment provider.');?></span></p>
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
