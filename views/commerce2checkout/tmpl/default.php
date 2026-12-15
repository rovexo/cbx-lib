<?php
defined('CB_VALID_ENTRY') or die();
/** @var $this ConfigboxViewCommerce2Checkout */

/** Render one selectable saved-address radio card. $group is the radio name (shipping/billing). */
$addressCard = function($address, $group, $checked) {
	$id = (int) $address->id;
	$title = $address->label ? $address->label : $address->recipient_name;
	$cityLine = trim($address->postal_code.' '.$address->city);
	$regionLine = ConfigboxCountryHelper::getRegionLine($address->country_code, $address->subdivision_code);
	?>
	<label class="commerce2-address-card<?php echo $checked ? ' is-selected' : '';?>">
		<input type="radio" name="<?php echo hsc($group);?>" value="<?php echo $id;?>" <?php echo $checked ? 'checked="checked"' : '';?> />
		<span class="commerce2-address-card-body">
			<span class="commerce2-address-card-title"><?php echo hsc($title);?></span>
			<span class="commerce2-address-card-lines">
				<?php echo hsc(implode(' · ', ConfigboxCountryHelper::getAddressNameLines($address->recipient_name, $address->organization)));?><br />
				<?php echo hsc($address->line1);?><?php if ($address->line2) { echo ', '.hsc($address->line2); } ?><br />
				<?php echo hsc($cityLine);?><?php if ($regionLine !== '') { echo ' · '.hsc($regionLine); } ?>
			</span>
		</span>
		<span class="commerce2-address-card-check" aria-hidden="true"></span>
	</label>
	<?php
};

/** Render the inline "add a new address" field set for a group prefix (e.g. 'ship' / 'bill'). */
$addressFields = function($prefix) {
	?>
	<div class="commerce2-newaddress-fields">
		<div class="commerce2-field-row">
			<div class="commerce2-field">
				<label for="<?php echo $prefix;?>_recipient_name"><?php echo KText::_('COMMERCE2_ADDRESS_LABEL_RECIPIENT');?></label>
				<input type="text" id="<?php echo $prefix;?>_recipient_name" name="<?php echo $prefix;?>_recipient_name" autocomplete="name" />
			</div>
			<div class="commerce2-field">
				<label for="<?php echo $prefix;?>_organization"><?php echo KText::_('COMMERCE2_ADDRESS_LABEL_ORG');?></label>
				<input type="text" id="<?php echo $prefix;?>_organization" name="<?php echo $prefix;?>_organization" autocomplete="organization" />
			</div>
		</div>
		<div class="commerce2-field">
			<label for="<?php echo $prefix;?>_line1"><?php echo KText::_('COMMERCE2_ADDRESS_LABEL_LINE1');?></label>
			<input type="text" id="<?php echo $prefix;?>_line1" name="<?php echo $prefix;?>_line1" autocomplete="address-line1" data-required="1" />
		</div>
		<div class="commerce2-field">
			<label for="<?php echo $prefix;?>_line2"><?php echo KText::_('COMMERCE2_ADDRESS_LABEL_LINE2');?></label>
			<input type="text" id="<?php echo $prefix;?>_line2" name="<?php echo $prefix;?>_line2" autocomplete="address-line2" />
		</div>
		<div class="commerce2-field-row">
			<div class="commerce2-field commerce2-field-sm">
				<label for="<?php echo $prefix;?>_postal_code"><?php echo KText::_('COMMERCE2_ADDRESS_LABEL_POSTAL');?></label>
				<input type="text" id="<?php echo $prefix;?>_postal_code" name="<?php echo $prefix;?>_postal_code" autocomplete="postal-code" data-required="1" />
			</div>
			<div class="commerce2-field">
				<label for="<?php echo $prefix;?>_city"><?php echo KText::_('COMMERCE2_ADDRESS_LABEL_CITY');?></label>
				<input type="text" id="<?php echo $prefix;?>_city" name="<?php echo $prefix;?>_city" autocomplete="address-level2" data-required="1" />
			</div>
		</div>
		<div class="commerce2-field-row">
			<div class="commerce2-field">
				<label for="<?php echo $prefix;?>_country_code"><?php echo KText::_('COMMERCE2_ADDRESS_LABEL_COUNTRY');?></label>
				<select id="<?php echo $prefix;?>_country_code" name="<?php echo $prefix;?>_country_code" autocomplete="country" data-required="1">
					<option value=""><?php echo KText::_('COMMERCE2_CHECKOUT_SELECT_COUNTRY');?></option>
					<?php foreach ($this->countryList as $c) { ?>
						<option value="<?php echo hsc($c['country_2_code']);?>"><?php echo hsc($c['country_name']);?></option>
					<?php } ?>
				</select>
			</div>
			<div class="commerce2-field commerce2-field-sm">
				<label for="<?php echo $prefix;?>_subdivision_code"><?php echo KText::_('COMMERCE2_ADDRESS_LABEL_SUBDIVISION');?></label>
				<input type="text" id="<?php echo $prefix;?>_subdivision_code" name="<?php echo $prefix;?>_subdivision_code" placeholder="e.g. CA" />
			</div>
		</div>
	</div>
	<?php
};

$positionCount = $this->hasItems ? count($this->cart->positions) : 0;
?>
<div <?php echo $this->getViewAttributes();?>>

	<?php if (!$this->hasItems) { ?>

		<div class="commerce2-checkout-empty">
			<h1 class="page-title"><?php echo hsc($this->getPageTitle());?></h1>
			<p><?php echo KText::_('COMMERCE2_CHECKOUT_CART_EMPTY');?></p>
			<a class="btn btn-primary" href="<?php echo $this->urlBackToCart;?>"><?php echo KText::_('COMMERCE2_STORE_BACK_TO_CART');?></a>
		</div>

	<?php } else { ?>

		<div class="commerce2-checkout-head">
			<h1 class="commerce2-checkout-title"><?php echo hsc($this->getPageTitle());?></h1>
			<span class="commerce2-secure-badge">
				<svg viewBox="0 0 24 24" width="16" height="16" aria-hidden="true"><path fill="currentColor" d="M12 1 4 5v6c0 5 3.4 9.7 8 11 4.6-1.3 8-6 8-11V5l-8-4Zm0 10.9h6.3c-.5 3.8-3 7.2-6.3 8.3V12H5.7V6.3L12 3.5v8.4Z"/></svg>
				<?php echo KText::_('COMMERCE2_CHECKOUT_SECURE_BADGE');?>
			</span>
		</div>

		<button type="button" class="commerce2-summary-toggle" aria-expanded="false">
			<span><?php echo KText::_('COMMERCE2_CHECKOUT_SUMMARY_TOGGLE');?></span>
			<strong class="commerce2-summary-toggle-total"><?php echo cbprice($this->figures->gross);?></strong>
		</button>

		<form method="post" action="<?php echo $this->urlPlaceOrder;?>" class="commerce2-checkout-grid" novalidate="novalidate" data-summary-url="<?php echo hsc($this->urlSummary);?>">
			<?php echo ConfigboxFormTokenHelper::getHiddenField();?>

			<?php /* ============================ LEFT: stepped sections ============================ */ ?>
			<div class="commerce2-checkout-main">

				<?php /* --- Step 1: Shipping address --- */ ?>
				<section class="commerce2-step is-open" data-step="1">
					<header class="commerce2-step-head">
						<span class="commerce2-step-num">1</span>
						<h2 class="commerce2-step-title"><?php echo KText::_('COMMERCE2_CHECKOUT_STEP_SHIPPING');?></h2>
						<button type="button" class="commerce2-step-edit"><?php echo KText::_('COMMERCE2_CHECKOUT_EDIT');?></button>
					</header>
					<div class="commerce2-step-body">

						<div class="commerce2-field">
							<label for="contact_email"><?php echo KText::_('COMMERCE2_CHECKOUT_CONTACT_EMAIL');?></label>
							<input type="email" id="contact_email" name="contact_email" autocomplete="email" value="<?php echo hsc($this->contactEmail);?>" data-required="1" data-validate="email" />
							<span class="commerce2-field-error"><?php echo KText::_('COMMERCE2_CHECKOUT_EMAIL_INVALID');?></span>
						</div>

						<?php if (!empty($this->addresses)) { ?>
							<p class="commerce2-field-legend"><?php echo KText::_('COMMERCE2_CHECKOUT_USE_SAVED_ADDRESS');?></p>
							<div class="commerce2-address-cards" data-address-group="shipping">
								<?php foreach ($this->addresses as $i => $a) { $addressCard($a, 'shipping_address_id', (int) $a->id === (int) $this->defaultAddressId); } ?>
							</div>
						<?php } ?>

						<details class="commerce2-newaddress" <?php echo empty($this->addresses) ? 'open="open"' : '';?>>
							<summary><?php echo KText::_('COMMERCE2_CHECKOUT_ADD_NEW_ADDRESS');?></summary>
							<?php $addressFields('ship'); ?>
						</details>

						<button type="button" class="btn btn-primary commerce2-step-continue"><?php echo KText::_('COMMERCE2_CHECKOUT_CONTINUE');?></button>
					</div>
				</section>

				<?php /* --- Step 2: Billing address --- */ ?>
				<section class="commerce2-step" data-step="2">
					<header class="commerce2-step-head">
						<span class="commerce2-step-num">2</span>
						<h2 class="commerce2-step-title"><?php echo KText::_('COMMERCE2_CHECKOUT_STEP_BILLING');?></h2>
						<button type="button" class="commerce2-step-edit"><?php echo KText::_('COMMERCE2_CHECKOUT_EDIT');?></button>
					</header>
					<div class="commerce2-step-body">

						<label class="commerce2-toggle">
							<input type="checkbox" id="same_as_billing" name="same_as_billing" value="1" checked="checked" />
							<span><?php echo KText::_('COMMERCE2_CHECKOUT_SAME_AS_SHIPPING');?></span>
						</label>

						<div class="commerce2-billing-fields" hidden="hidden">
							<?php if (!empty($this->addresses)) { ?>
								<p class="commerce2-field-legend"><?php echo KText::_('COMMERCE2_CHECKOUT_USE_SAVED_ADDRESS');?></p>
								<div class="commerce2-address-cards" data-address-group="billing">
									<?php foreach ($this->addresses as $i => $a) { $addressCard($a, 'billing_address_id', (int) $a->id === (int) $this->defaultAddressId); } ?>
								</div>
							<?php } ?>
							<details class="commerce2-newaddress" <?php echo empty($this->addresses) ? 'open="open"' : '';?>>
								<summary><?php echo KText::_('COMMERCE2_CHECKOUT_ADD_NEW_ADDRESS');?></summary>
								<?php $addressFields('bill'); ?>
							</details>
						</div>

						<button type="button" class="btn btn-primary commerce2-step-continue"><?php echo KText::_('COMMERCE2_CHECKOUT_CONTINUE');?></button>
					</div>
				</section>

				<?php /* --- Step 3: Payment --- */ ?>
				<section class="commerce2-step" data-step="3">
					<header class="commerce2-step-head">
						<span class="commerce2-step-num">3</span>
						<h2 class="commerce2-step-title"><?php echo KText::_('COMMERCE2_CHECKOUT_STEP_PAYMENT');?></h2>
						<button type="button" class="commerce2-step-edit"><?php echo KText::_('COMMERCE2_CHECKOUT_EDIT');?></button>
					</header>
					<div class="commerce2-step-body">

						<?php if (empty($this->paymentProviders)) { ?>
							<p class="commerce2-no-payment"><?php echo KText::_('COMMERCE2_CHECKOUT_NO_PAYMENT_METHODS');?></p>
						<?php } else { ?>
							<div class="commerce2-payment-methods">
								<?php foreach ($this->paymentProviders as $i => $p) { ?>
									<label class="commerce2-payment-method<?php echo ($i === 0) ? ' is-selected' : '';?>">
										<input type="radio" name="payment_provider_id" value="<?php echo (int) $p->id;?>" <?php echo ($i === 0) ? 'checked="checked"' : '';?> data-required="1" />
										<span class="commerce2-payment-body">
											<span class="commerce2-payment-name"><?php echo hsc($p->title);?></span>
										</span>
										<span class="commerce2-payment-check" aria-hidden="true"></span>
									</label>
								<?php } ?>
							</div>
						<?php } ?>

						<button type="button" class="btn btn-primary commerce2-step-continue"><?php echo KText::_('COMMERCE2_CHECKOUT_CONTINUE');?></button>
					</div>
				</section>

				<?php /* --- Step 4: Review + place order --- */ ?>
				<section class="commerce2-step" data-step="4">
					<header class="commerce2-step-head">
						<span class="commerce2-step-num">4</span>
						<h2 class="commerce2-step-title"><?php echo KText::_('COMMERCE2_CHECKOUT_STEP_REVIEW');?></h2>
					</header>
					<div class="commerce2-step-body">

						<dl class="commerce2-review">
							<div class="commerce2-review-row">
								<dt><?php echo KText::_('COMMERCE2_CHECKOUT_REVIEW_SHIP_TO');?></dt>
								<dd data-review="shipping">—</dd>
							</div>
							<div class="commerce2-review-row">
								<dt><?php echo KText::_('COMMERCE2_CHECKOUT_REVIEW_BILL_TO');?></dt>
								<dd data-review="billing">—</dd>
							</div>
							<div class="commerce2-review-row">
								<dt><?php echo KText::_('COMMERCE2_CHECKOUT_REVIEW_PAYMENT');?></dt>
								<dd data-review="payment"><?php echo KText::_('COMMERCE2_CHECKOUT_PAYMENT_INVOICE');?></dd>
							</div>
						</dl>

						<p class="commerce2-trust-note">
							<svg viewBox="0 0 24 24" width="15" height="15" aria-hidden="true"><path fill="currentColor" d="M12 1 4 5v6c0 5 3.4 9.7 8 11 4.6-1.3 8-6 8-11V5l-8-4Z"/></svg>
							<?php echo KText::_('COMMERCE2_CHECKOUT_TRUST_NOCHARGE');?>
						</p>

						<button type="submit" class="btn btn-primary commerce2-place-order button-commerce2-place-order">
							<span class="commerce2-place-order-label"><?php echo KText::_('COMMERCE2_CHECKOUT_PLACE_ORDER');?></span>
							<span class="commerce2-place-order-spinner" aria-hidden="true"></span>
						</button>
					</div>
				</section>

				<a class="commerce2-back-link" href="<?php echo $this->urlBackToExit;?>"><?php echo KText::_('COMMERCE2_STORE_BACK');?></a>
			</div>

			<?php /* ============================ RIGHT: sticky summary rail ============================ */ ?>
			<aside class="commerce2-summary-rail" aria-label="<?php echo hsc(KText::_('COMMERCE2_CHECKOUT_SUMMARY'));?>">
				<div class="commerce2-summary-inner">
					<h2 class="commerce2-summary-title">
						<?php echo KText::_('COMMERCE2_CHECKOUT_SUMMARY');?>
						<span class="commerce2-summary-count"><?php echo (int) $positionCount;?> <?php echo KText::_('COMMERCE2_CHECKOUT_ITEMS');?></span>
					</h2>

					<?php $this->renderView('summary'); ?>

					<p class="commerce2-summary-trust">
						<svg viewBox="0 0 24 24" width="14" height="14" aria-hidden="true"><path fill="currentColor" d="M12 1 4 5v6c0 5 3.4 9.7 8 11 4.6-1.3 8-6 8-11V5l-8-4Z"/></svg>
						<?php echo KText::_('COMMERCE2_CHECKOUT_TRUST_SECURE');?>
					</p>
				</div>
			</aside>

		</form>

	<?php } ?>

</div>
