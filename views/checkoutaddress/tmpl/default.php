<?php
defined('CB_VALID_ENTRY') or die();
/** @var $this ConfigboxViewCheckoutaddress */
?>
<div class="order-address-blocks <?php echo ($this->orderRecord->orderAddress->shipping_same_as_billing == 1) ? 'delivery-same':'delivery-different';?>">
	
	<div class="order-address-block order-address-block-billing">
		
		<?php if ($this->orderRecord->orderAddress->shipping_same_as_billing == 1) { ?>
			<div class="order-address-block-heading"><?php echo KText::_('Billing and Shipping to:');?></div>
		<?php } else { ?>
			<div class="order-address-block-heading"><?php echo KText::_('Billing to:');?></div>
		<?php } ?>
		
		<?php if ($this->orderRecord->orderAddress->billing_company_name) { ?>
			<div class="order-address-shipping_company_name"><?php echo hsc($this->orderRecord->orderAddress->billing_company_name);?></div>
		<?php } ?>
		
		<div class="order-address-name">
			<?php echo hsc($this->orderRecord->orderAddress->billing_salutation);?> <?php echo hsc($this->orderRecord->orderAddress->billing_first_name);?> <?php echo hsc($this->orderRecord->orderAddress->billing_last_name);?>
		</div>
		<div class="order-address-shipping_address_line_1">
			<?php echo hsc($this->orderRecord->orderAddress->billing_address_line_1);?>
		</div>
		<?php if ($this->orderRecord->orderAddress->billing_address_line_2) { ?>
			<div class="order-address-shipping_address_line_2"><?php echo hsc($this->orderRecord->orderAddress->billing_address_line_2);?></div>
		<?php } ?>
		
		<div class="order-address-shipping_postal_code-shipping_city">
			<?php echo hsc($this->orderRecord->orderAddress->billing_postal_code);?> <?php echo hsc($this->orderRecord->orderAddress->billing_city);?>
		</div>
		
		<div class="order-address-shipping_country_name">
			<?php echo hsc($this->orderRecord->orderAddress->billing_country_name);?>
		</div>
		
	</div> <!-- .order-address-block-billing -->
	
	<?php if ($this->orderRecord->orderAddress->shipping_same_as_billing == 0) { ?>
		<div class="order-address-block order-address-block-delivery">
			
			<div class="order-address-block-heading"><?php echo KText::_('Delivery to:');?></div>
			
			<?php if ($this->orderRecord->orderAddress->shipping_company_name) { ?>
				<div class="order-address-shipping_company_name"><?php echo hsc($this->orderRecord->orderAddress->shipping_company_name);?></div>
			<?php } ?>
			
			<div class="order-address-name">
				<?php echo hsc($this->orderRecord->orderAddress->shipping_salutation);?> <?php echo hsc($this->orderRecord->orderAddress->shipping_first_name);?> <?php echo hsc($this->orderRecord->orderAddress->shipping_last_name);?>
			</div>
			<div class="order-address-shipping_address_line_1">
				<?php echo hsc($this->orderRecord->orderAddress->shipping_address_line_1);?>
			</div>
			<?php if ($this->orderRecord->orderAddress->shipping_address_line_2) { ?>
				<div class="order-address-shipping_address_line_2"><?php echo hsc($this->orderRecord->orderAddress->shipping_address_line_2);?></div>
			<?php } ?>
			
			<div class="order-address-shipping_postal_code-shipping_city">
				<?php echo hsc($this->orderRecord->orderAddress->shipping_postal_code);?> <?php echo hsc($this->orderRecord->orderAddress->shipping_city);?>
			</div>
			
			<div class="order-address-shipping_country_name">
				<?php echo hsc($this->orderRecord->orderAddress->shipping_country_name);?>
			</div>
			
		</div> <!-- .order-address-block-delivery -->
	<?php } ?>
	
	<div class="clear"></div>
	
</div>

<div class="change-order-address-wrapper">
	<a class="trigger-show-order-address-form"><span class="fa fa-edit"></span><?php echo KText::_('Change');?></a>
</div>
