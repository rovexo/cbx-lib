<?php
defined('CB_VALID_ENTRY') or die();
/**
 * @var $this ConfigboxViewCheckoutaddress
 *
 * The checkout's address once it is complete: billing, and delivery where it differs, with Change (opens the
 * form again - configbox/checkout). Reloaded on its own after the address is saved.
 */
$address = $this->orderRecord->orderAddress;
$sameDelivery = ($address->shipping_same_as_billing == 1);
?>
<div class="cb-checkout-addresses order-address-blocks <?php echo $sameDelivery ? 'delivery-same' : 'delivery-different';?>">

	<div class="order-address-block order-address-block-billing">
		<p class="cb-eyebrow order-address-block-heading"><?php echo $sameDelivery ? KText::_('Billing and Shipping to:') : KText::_('Billing to:');?></p>
		<address class="cb-checkout-address">
			<?php if ($address->billing_company_name) { ?>
				<span class="order-address-shipping_company_name"><?php echo hsc($address->billing_company_name);?></span>
			<?php } ?>
			<span class="order-address-name"><?php echo hsc(trim($address->billing_salutation.' '.$address->billing_first_name.' '.$address->billing_last_name));?></span>
			<span class="order-address-shipping_address_line_1"><?php echo hsc($address->billing_address_line_1);?></span>
			<?php if ($address->billing_address_line_2) { ?>
				<span class="order-address-shipping_address_line_2"><?php echo hsc($address->billing_address_line_2);?></span>
			<?php } ?>
			<span class="order-address-shipping_postal_code-shipping_city"><?php echo hsc(trim($address->billing_postal_code.' '.$address->billing_city));?></span>
			<span class="order-address-shipping_country_name"><?php echo hsc($address->billing_country_name);?></span>
		</address>
	</div>

	<?php if (!$sameDelivery) { ?>
		<div class="order-address-block order-address-block-delivery">
			<p class="cb-eyebrow order-address-block-heading"><?php echo KText::_('Delivery to:');?></p>
			<address class="cb-checkout-address">
				<?php if ($address->shipping_company_name) { ?>
					<span class="order-address-shipping_company_name"><?php echo hsc($address->shipping_company_name);?></span>
				<?php } ?>
				<span class="order-address-name"><?php echo hsc(trim($address->shipping_salutation.' '.$address->shipping_first_name.' '.$address->shipping_last_name));?></span>
				<span class="order-address-shipping_address_line_1"><?php echo hsc($address->shipping_address_line_1);?></span>
				<?php if ($address->shipping_address_line_2) { ?>
					<span class="order-address-shipping_address_line_2"><?php echo hsc($address->shipping_address_line_2);?></span>
				<?php } ?>
				<span class="order-address-shipping_postal_code-shipping_city"><?php echo hsc(trim($address->shipping_postal_code.' '.$address->shipping_city));?></span>
				<span class="order-address-shipping_country_name"><?php echo hsc($address->shipping_country_name);?></span>
			</address>
		</div>
	<?php } ?>

	<div class="change-order-address-wrapper">
		<button type="button" class="cb-link trigger-show-order-address-form"><?php echo KText::_('Change');?></button>
	</div>

</div>
