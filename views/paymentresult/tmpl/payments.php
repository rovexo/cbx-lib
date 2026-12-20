<?php
defined('CB_VALID_ENTRY') or die();
/**
 * @var $this ConfigboxViewPaymentresult
 * The state-aware payment result page of the payments subsystem. One template, one card per state —
 * the customer always lands HERE, and the page tells the truth about the money: it says that none was
 * taken only where the provider said so, and mentions an e-mail only where the store sends one.
 */
$state = $this->payment->state;

/** The state's icon: done, waiting or problem */
$stateIcon = function($kind, $icon) {
	echo '<span class="cb-payment-state-icon is-'.$kind.'">'.ConfigboxStorefrontIconHelper::get($icon).'</span>';
};

$isOnsite = ($state == ConfigboxPaymentState::PENDING && empty($this->instructions) && !empty($this->clientConfig));
$isNotCompleted = in_array($state, array(ConfigboxPaymentState::FAILED, ConfigboxPaymentState::CANCELED, ConfigboxPaymentState::EXPIRED), true) && $this->amountIsWrong === false;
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

	<?php if ($isOnsite) { ?>

		<h1 class="cb-payment-title payment-result-title"><?php echo hsc($this->getPageTitle());?></h1>

		<section class="cb-card cb-payment-card payment-result-card">

			<h2 class="cb-title"><?php echo hsc(KText::sprintf('COMMERCE2_PAYMENT_STRIPE_LINE_NAME', (int) $this->orderRecord->id));?> · <span class="payment-result-amount"><?php echo hsc($this->amountText);?></span></h2>

			<?php $this->renderView('onsite');?>

		</section>

	<?php } else { ?>

		<section class="cb-card cb-payment-state payment-result-card">

			<?php if ($state == ConfigboxPaymentState::SETTLED) { ?>

				<?php $stateIcon('done', 'check');?>
				<h1 class="cb-payment-state-title payment-result-title"><?php echo hsc($this->getPageTitle());?></h1>
				<p class="payment-result-paid"><?php echo KText::sprintf('PAYMENTS_RESULT_PAID_INTRO', (int) $this->orderRecord->id);?><?php if ($this->customerGetsPaidMail) { ?> <?php echo KText::_('PAYMENTS_RESULT_PAID_EMAIL', 'You will receive a confirmation by e-mail.');?><?php } ?></p>

			<?php } elseif ($state == ConfigboxPaymentState::PENDING && !empty($this->instructions)) { ?>

				<?php $stateIcon('done', 'check');?>
				<h1 class="cb-payment-state-title payment-result-title"><?php echo hsc($this->getPageTitle());?></h1>
				<p class="payment-result-instructions-intro"><?php echo KText::_('PAYMENTS_RESULT_TRANSFER_INTRO');?></p>

				<?php $this->renderView('transfer');?>

			<?php } elseif ($state == ConfigboxPaymentState::REFUNDED) { ?>

				<?php $stateIcon('done', 'check');?>
				<h1 class="cb-payment-state-title payment-result-title"><?php echo hsc($this->getPageTitle());?></h1>
				<p class="payment-result-refunded"><?php echo KText::_('PAYMENTS_RESULT_REFUNDED_TEXT', 'It can take a few days until the money is back in your account.');?></p>

			<?php } elseif ($this->amountIsWrong) { ?>

				<?php $stateIcon('problem', 'exclamation');?>
				<h1 class="cb-payment-state-title payment-result-title"><?php echo hsc($this->getPageTitle());?></h1>
				<p class="payment-result-check"><?php echo KText::_('PAYMENTS_RESULT_CHECK_TEXT', 'The amount that arrived is not the amount of your order. Please do not pay again and contact us.');?></p>

			<?php } elseif ($isNotCompleted) { ?>

				<?php $stateIcon('problem', 'exclamation');?>
				<h1 class="cb-payment-state-title payment-result-title"><?php echo hsc($this->getPageTitle());?></h1>
				<p class="payment-result-failed">
					<?php if ($this->noMoneyTaken) { ?><?php echo KText::_('PAYMENTS_RESULT_NO_MONEY', 'No money was taken.');?>
					<?php } elseif ($state == ConfigboxPaymentState::EXPIRED) { ?><?php echo KText::_('PAYMENTS_RESULT_EXPIRED', 'The time to pay has run out.');?>
					<?php } ?><?php echo KText::_('PAYMENTS_RESULT_NOT_COMPLETED_INTRO');?>
				</p>

			<?php } else { ?>

				<?php // Created or pending: nobody knows yet whether the payment goes through ?>
				<?php $stateIcon('waiting', 'clock');?>
				<h1 class="cb-payment-state-title payment-result-title"><?php echo hsc($this->getPageTitle());?></h1>
				<p class="payment-result-pending"><?php echo KText::_('PAYMENTS_RESULT_PENDING_INTRO');?>
					<?php if ($this->pollEnabled) { ?><span class="payment-result-polling"><?php echo KText::_('PAYMENTS_RESULT_PENDING_POLL', 'This page updates by itself.');?></span><?php } ?>
					<?php if ($this->customerGetsPaidMail) { ?><?php echo KText::_('PAYMENTS_RESULT_PENDING_EMAIL', 'We will tell you by e-mail when the payment has arrived.');?><?php } ?>
				</p>

			<?php } ?>

			<div class="cb-payment-actions payment-result-links">
				<?php if ($isNotCompleted) { ?>
					<?php /* The fork instead of the wall (docs §15): back to the checkout in the state the
					         customer left it — address saved, selections stored — to retry or switch the
					         payment method. The cart page reopens the checkout for this order on arrival. */ ?>
					<a class="cb-btn cb-btn-primary trigger-back-to-checkout" href="<?php echo hsc($this->backToCheckoutUrl);?>"><?php echo KText::_('PAYMENTS_RESULT_BACK_TO_CHECKOUT');?></a>
				<?php } ?>
				<a class="cb-btn <?php echo $isNotCompleted ? 'cb-btn-outline' : 'cb-btn-primary';?>" href="<?php echo hsc($this->linkToOrder);?>"><?php echo KText::_('PAYMENTS_RESULT_VIEW_ORDER');?></a>
				<?php if ($this->showContinueButton && $isNotCompleted === false) { ?>
					<a class="cb-btn cb-btn-outline" href="<?php echo hsc($this->urlContinueShopping);?>"><?php echo KText::_('Continue shopping');?></a>
				<?php } ?>
			</div>

		</section>

	<?php } ?>

	<?php if ($isOnsite) { ?>
		<div class="payment-result-links">
			<a class="cb-link" href="<?php echo hsc($this->linkToOrder);?>"><?php echo KText::_('PAYMENTS_RESULT_VIEW_ORDER');?></a>
		</div>
	<?php } ?>

	<?php if ($this->purchaseData !== null) { ?>
		<?php /* The ecommerce tracking contract (docs §6): emitted ONCE per order, only when paid.
		         Integrations read this blob — GA4's purchase event maps 1:1 — and never scrape markup. */ ?>
		<script type="application/json" id="cbx-purchase-data"><?php echo json_encode($this->purchaseData);?></script>
	<?php } ?>

</div>
</div>
