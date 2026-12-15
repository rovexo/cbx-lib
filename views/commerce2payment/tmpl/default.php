<?php
defined('CB_VALID_ENTRY') or die();
/** @var $this ConfigboxViewCommerce2Payment */

$config  = isset($this->clientAssets['config']) && is_array($this->clientAssets['config']) ? $this->clientAssets['config'] : array();
$scripts = isset($this->clientAssets['scripts']) && is_array($this->clientAssets['scripts']) ? $this->clientAssets['scripts'] : array();

// `flow` (from the provider's getClientAssets config, or the client payload) tells the JS which handler to
// run: element (client-confirm) | tokenize (token → server charge) | poll (async) | stripe (Payment Element).
$flow = '';
if (isset($config['flow'])) { $flow = (string) $config['flow']; }
if ($flow === '' && is_array($this->clientPayload) && isset($this->clientPayload['flow'])) { $flow = (string) $this->clientPayload['flow']; }
// A Stripe client_secret payload → the stripe (Payment Element) handler.
if ($flow === '' && is_array($this->clientPayload) && isset($this->clientPayload['clientSecret'])) { $flow = 'stripe'; }

$bridgeData = array(
	'providerKey' => (string) $this->order->payment_provider_key,
	'flow'        => $flow,
	'config'      => $config,
	'payload'     => $this->clientPayload,
	'orderId'     => (int) $this->orderId,
	'urlConfirm'  => $this->urlConfirm,
	'urlStatus'   => $this->urlStatus,
	'returnUrl'   => $this->returnUrl,
	'cancelUrl'   => $this->cancelUrl,
);
$showCardForm = in_array($flow, array('element', 'tokenize', 'stripe'), true);
?>
<div <?php echo $this->getViewAttributes();?>>

	<div class="commerce2-payment-bridge">

		<h1 class="commerce2-checkout-title"><?php echo hsc($this->getPageTitle());?></h1>

		<div class="commerce2-bridge-panel">
			<p class="commerce2-bridge-order">
				<?php echo KText::_('COMMERCE2_STORE_ORDER_NUMBER');?>: <strong><?php echo hsc($this->order->order_number);?></strong>
				· <strong><?php echo cbdocprice($this->order->total_gross, $this->order);?></strong>
			</p>

			<?php if ($showCardForm) { ?>
				<?php /* On-page card fields. For a real embedded provider (Stripe) the SDK mounts its own fields
				         into #commerce2-stripe-element and these plain fields stay hidden; for the sandbox the
				         plain fields drive the mock. */ ?>
				<form class="commerce2-card-form" novalidate="novalidate">
					<div id="commerce2-stripe-element" class="commerce2-stripe-element" hidden="hidden"></div>

					<div class="commerce2-card-fields">
						<div class="commerce2-field">
							<label for="cc_number"><?php echo KText::_('COMMERCE2_PAYMENT_CARD_NUMBER');?></label>
							<input type="text" id="cc_number" inputmode="numeric" autocomplete="cc-number" placeholder="4242 4242 4242 4242" data-card="number" />
							<span class="commerce2-field-error"><?php echo KText::_('COMMERCE2_PAYMENT_CARD_NUMBER_INVALID');?></span>
						</div>
						<div class="commerce2-field-row">
							<div class="commerce2-field commerce2-field-sm">
								<label for="cc_exp"><?php echo KText::_('COMMERCE2_PAYMENT_CARD_EXPIRY');?></label>
								<input type="text" id="cc_exp" inputmode="numeric" autocomplete="cc-exp" placeholder="MM/YY" data-card="exp" />
							</div>
							<div class="commerce2-field commerce2-field-sm">
								<label for="cc_cvc"><?php echo KText::_('COMMERCE2_PAYMENT_CARD_CVC');?></label>
								<input type="text" id="cc_cvc" inputmode="numeric" autocomplete="cc-csc" placeholder="123" data-card="cvc" />
							</div>
						</div>
					</div>

					<p class="commerce2-card-testhint"><?php echo KText::_('COMMERCE2_PAYMENT_CARD_TESTHINT');?></p>

					<button type="submit" class="btn btn-primary commerce2-pay-button button-commerce2-pay">
						<span class="commerce2-pay-label"><?php echo KText::sprintf('COMMERCE2_PAYMENT_CARD_PAY_AMOUNT', cbdocprice($this->order->total_gross, $this->order));?></span>
						<span class="commerce2-place-order-spinner" aria-hidden="true"></span>
					</button>
				</form>

				<?php /* Inline 3DS / challenge container — the handler reveals + fills it when a challenge fires. */ ?>
				<div id="commerce2-3ds-container" class="commerce2-3ds-container" hidden="hidden"></div>

			<?php } else { ?>
				<?php /* poll / async: a processing state until the status endpoint reports settled. */ ?>
				<div class="commerce2-bridge-processing">
					<span class="commerce2-place-order-spinner is-shown" aria-hidden="true"></span>
					<span><?php echo KText::_('COMMERCE2_PAYMENT_PROCESSING');?></span>
				</div>
			<?php } ?>

			<div class="commerce2-bridge-error" hidden="hidden" role="alert"></div>

			<a class="commerce2-back-link" href="<?php echo $this->cancelUrl;?>"><?php echo KText::_('COMMERCE2_PAYMENT_BRIDGE_CANCEL');?></a>
		</div>

	</div>

	<script type="application/json" id="commerce2-payment-bridge-data"><?php echo json_encode($bridgeData, JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);?></script>

	<?php /* Provider client SDK scripts (e.g. Stripe.js), loaded only for the chosen provider. */ ?>
	<?php foreach ($scripts as $src) { ?>
		<script src="<?php echo hsc($src);?>"></script>
	<?php } ?>

</div>
