<?php
defined('CB_VALID_ENTRY') or die();
/** @var $this ConfigboxViewCommerce2Exit */

/**
 * Renders a billing/shipping address <select> pair from the current party's address book. Shared by the
 * self-checkout and self-quote forms. No addresses => a link to add one (the freeze engine tolerates a
 * document with no address, but the customer will usually want one).
 * Fields as the checkout has them (commerce2-field: the label above, the control full width).
 */
$renderAddressFields = function($addresses, $addUrl, $billingId = 0, $shippingId = 0) {
	?>
	<div class="commerce2-address-fields">
		<?php if (empty($addresses)) { ?>
			<p class="commerce2-no-addresses"><?php echo KText::_('COMMERCE2_STORE_NO_ADDRESSES');?>
				<a href="<?php echo $addUrl;?>"><?php echo KText::_('COMMERCE2_STORE_ADD_ADDRESS');?></a></p>
		<?php } else { ?>
			<div class="commerce2-field-row">
				<div class="commerce2-field">
					<label for="commerce2-exit-billing"><?php echo KText::_('COMMERCE2_STORE_BILLING_ADDRESS');?></label>
					<select id="commerce2-exit-billing" name="billing_address_id">
						<?php foreach ($addresses as $a) { ?>
							<option value="<?php echo (int) $a->id;?>"<?php echo ((int) $a->id === (int) $billingId) ? ' selected="selected"' : '';?>><?php echo hsc($a->label ? $a->label : ($a->line1.', '.$a->city));?></option>
						<?php } ?>
					</select>
				</div>
				<div class="commerce2-field">
					<label for="commerce2-exit-shipping"><?php echo KText::_('COMMERCE2_STORE_SHIPPING_ADDRESS');?></label>
					<select id="commerce2-exit-shipping" name="shipping_address_id">
						<?php foreach ($addresses as $a) { ?>
							<option value="<?php echo (int) $a->id;?>"<?php echo ((int) $a->id === (int) $shippingId) ? ' selected="selected"' : '';?>><?php echo hsc($a->label ? $a->label : ($a->line1.', '.$a->city));?></option>
						<?php } ?>
					</select>
				</div>
			</div>
			<a class="commerce2-manage-addresses" href="<?php echo $addUrl;?>"><?php echo KText::_('COMMERCE2_STORE_MANAGE_ADDRESSES');?></a>
		<?php } ?>
	</div>
	<?php
};

/**
 * The reference and note fields of a quote form. $prefix keeps the ids unique (the self and the agent card
 * both have them on one page).
 */
$renderReferenceFields = function($prefix) {
	?>
	<div class="commerce2-reference-fields">
		<div class="commerce2-field">
			<label for="<?php echo $prefix;?>-reference"><?php echo KText::_('COMMERCE2_STORE_YOUR_REFERENCE_OPTIONAL', 'Your reference (optional)');?></label>
			<input type="text" id="<?php echo $prefix;?>-reference" name="customer_reference" maxlength="255" />
		</div>
		<div class="commerce2-field">
			<label for="<?php echo $prefix;?>-note"><?php echo KText::_('COMMERCE2_STORE_NOTE_OPTIONAL', 'Note (optional)');?></label>
			<textarea id="<?php echo $prefix;?>-note" name="buyer_note" rows="3"></textarea>
		</div>
	</div>
	<?php
};
?>
<div <?php echo $this->getViewAttributes();?>>

	<h1 class="page-title commerce2-exit-title"><?php echo hsc($this->getPageTitle());?></h1>

	<?php if (!$this->hasItems) { ?>

		<div class="commerce2-exit-empty">
			<p class="commerce2-empty-cart"><?php echo KText::_('COMMERCE2_STORE_CART_EMPTY');?></p>
			<a class="btn btn-outline-secondary" href="<?php echo $this->urlBackToCart;?>"><?php echo KText::_('COMMERCE2_STORE_BACK_TO_CART');?></a>
		</div>

	<?php } else { ?>

		<div class="commerce2-cart-recap">
			<p class="commerce2-cart-recap-count"><?php echo KText::_('COMMERCE2_STORE_ITEMS_IN_CART');?>: <strong><?php echo count($this->cart->positions);?></strong></p>
			<?php if ($this->summaryHtml !== '') { ?>
				<?php // The figures for the addresses chosen below; asked for again when a select changes ?>
				<div class="commerce2-exit-summary" data-summary-url="<?php echo hsc($this->urlSummary);?>"><?php echo $this->summaryHtml;?></div>
			<?php } ?>
		</div>

		<div class="commerce2-exit-paths">

			<?php /* Path 1 + 2 — the buyer's own cart. */ ?>
			<section class="commerce2-exit-card commerce2-exit-self">
				<h2 class="commerce2-exit-card-title"><?php echo KText::_('COMMERCE2_STORE_FOR_YOURSELF');?></h2>

				<?php /* Checkout leads into the streamlined multi-step checkout (which collects addresses itself). */ ?>
				<?php if ($this->mayOrder) { ?>
					<p class="commerce2-exit-checkout">
						<a class="btn btn-primary button-commerce2-checkout" href="<?php echo $this->urlCheckout;?>"><?php echo KText::_('COMMERCE2_STORE_EXIT_CHECKOUT');?></a>
					</p>
				<?php } else { ?>
					<p class="commerce2-exit-prices-on-request cb-prices-on-request"><?php echo hsc(KText::_('PRICES_ON_REQUEST_NOTE', 'Prices on request – you receive them with your quote.'));?></p>
				<?php } ?>

				<form method="post" action="<?php echo $this->urlSelfQuote;?>" class="commerce2-exit-form">
					<?php echo ConfigboxFormTokenHelper::getHiddenField();?>
					<?php $renderAddressFields($this->addresses, $this->urlAddAddress, $this->defaultBillingAddressId, $this->defaultShippingAddressId); ?>
					<?php $renderReferenceFields('commerce2-exit-self'); ?>
					<div class="commerce2-exit-actions">
						<button type="submit" class="btn btn-outline-secondary button-commerce2-self-quote"><span class="commerce2-exit-spinner" aria-hidden="true"></span><?php echo KText::_('COMMERCE2_STORE_EXIT_SELF_QUOTE');?></button>
					</div>
				</form>
			</section>

			<?php /* Path 3 — agent raises a document for a customer they own. */ ?>
			<?php if ($this->isAgent) { ?>
				<section class="commerce2-exit-card commerce2-exit-agent">
					<h2 class="commerce2-exit-card-title"><?php echo KText::_('COMMERCE2_STORE_FOR_A_CUSTOMER');?></h2>

					<?php echo $this->customerPickerHtml; ?>

					<?php if ($this->boundCustomerPartyId) { ?>
						<form method="post" action="<?php echo $this->urlAgentQuote;?>" class="commerce2-exit-form">
							<?php echo ConfigboxFormTokenHelper::getHiddenField();?>
							<input type="hidden" name="target_type" value="quote" />
							<?php $renderReferenceFields('commerce2-exit-agent'); ?>
							<div class="commerce2-exit-actions">
								<button type="submit" class="btn btn-primary button-commerce2-agent-quote"><span class="commerce2-exit-spinner" aria-hidden="true"></span><?php echo KText::_('COMMERCE2_STORE_EXIT_AGENT_QUOTE');?></button>
							</div>
						</form>
						<?php if ($this->mayOrder) { ?>
							<form method="post" action="<?php echo $this->urlAgentQuote;?>" class="commerce2-exit-form commerce2-exit-form-order">
								<?php echo ConfigboxFormTokenHelper::getHiddenField();?>
								<input type="hidden" name="target_type" value="order" />
								<div class="commerce2-exit-actions">
									<button type="submit" class="btn btn-outline-secondary button-commerce2-agent-order"><span class="commerce2-exit-spinner" aria-hidden="true"></span><?php echo KText::_('COMMERCE2_STORE_EXIT_AGENT_ORDER');?></button>
								</div>
							</form>
						<?php } ?>
					<?php } else { ?>
						<p class="commerce2-pick-customer-hint"><?php echo KText::_('COMMERCE2_STORE_PICK_CUSTOMER_FIRST');?></p>
					<?php } ?>
				</section>
			<?php } ?>

		</div>

		<a class="commerce2-back-link" href="<?php echo $this->urlBackToCart;?>"><?php echo KText::_('COMMERCE2_STORE_BACK_TO_CART');?></a>

	<?php } ?>

</div>
