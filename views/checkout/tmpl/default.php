<?php
defined('CB_VALID_ENTRY') or die();
/**
 * @var $this ConfigboxViewCheckout
 *
 * The classic checkout: numbered sections - your address, delivery, payment, review - loaded under the cart's
 * lines (configbox/cart::openCheckout), the cart's summary card beside it. Delivery and payment render
 * nothing when there is no choice to make (one method or none); the section numbers are CSS counters, so they
 * always run 1, 2, 3 over the sections that are there.
 */
?>
<div <?php echo $this->getViewAttributes();?> <?php echo $this->viewAttributes;?>>

	<?php if ($this->canGoBackToCart) { ?>
		<?php // Gives the cart back for changes: the task drops the checkout's order record and leads to the cart ?>
		<a rel="nofollow" class="cb-link cb-checkout-back" href="<?php echo $this->backToCartUrl;?>"><?php echo ConfigboxStorefrontIconHelper::get('chevron-left');?><?php echo KText::_('COMMERCE2_STORE_BACK_TO_CART', 'Back to cart');?></a>
	<?php } ?>

	<div class="cb-checkout-sections">

		<section class="cb-card cb-section cb-checkout-section wrapper-order-address" aria-labelledby="cb-checkout-address-title">

			<div class="cb-section-head">
				<h2 class="cb-section-title" id="cb-checkout-address-title"><span class="cb-section-number" aria-hidden="true"></span><?php echo KText::_('Your address');?></h2>
			</div>

			<div class="order-address-form"<?php echo ($this->orderAddressComplete) ? ' hidden="hidden"' : '';?>>

				<?php echo $this->orderAddressFormHtml; ?>

				<div class="order-address-buttons">
					<button type="button" class="cb-btn cb-btn-primary trigger-save-order-address">
						<span class="cb-btn-label-idle"><?php echo KText::_('CHECKOUT_ADDRESS_USE', 'Use this address');?></span>
						<span class="cb-btn-label-busy" data-label="<?php echo hsc(KText::_('CHECKOUT_ADDRESS_SAVING', 'Saving your address…'));?>"></span>
					</button>
				</div>

			</div>

			<div class="order-address-display"<?php echo ($this->orderAddressComplete) ? '' : ' hidden="hidden"';?>>
				<?php echo $this->orderAddressHtml; ?>
			</div>

		</section>

		<?php if ($this->useDelivery) { ?>
			<div class="wrapper-delivery-options">
				<?php echo $this->deliveryHtml; ?>
			</div>
		<?php } ?>

		<div class="wrapper-payment-options">
			<?php echo $this->paymentHtml; ?>
		</div>

		<section class="cb-card cb-section cb-checkout-section cb-checkout-review" aria-labelledby="cb-checkout-review-title">

			<div class="cb-section-head">
				<h2 class="cb-section-title" id="cb-checkout-review-title"><span class="cb-section-number" aria-hidden="true"></span><?php echo KText::_('Review your order');?></h2>
			</div>

			<div class="wrapper-order-record">
				<?php echo $this->orderRecordHtml; ?>
			</div>

			<div class="wrapper-agreements">
				<?php $this->renderView('default_agreements'); ?>
			</div>

			<div class="wrapper-psp-bridge" hidden="hidden"></div>

			<div class="wrapper-order-buttons">
				<?php $this->renderView('default_orderbuttons'); ?>
			</div>

		</section>

	</div>

	<?php $this->renderView('modals'); ?>

</div>
