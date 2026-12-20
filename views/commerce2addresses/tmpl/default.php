<?php
defined('CB_VALID_ENTRY') or die();
/** @var $this ConfigboxViewCommerce2Addresses */
?>
<div <?php echo $this->getViewAttributes();?>>

	<h1 class="page-title"><?php echo hsc($this->getPageTitle());?></h1>

	<?php if (empty($this->addresses)) { ?>
		<p class="commerce2-no-addresses"><?php echo KText::_('COMMERCE2_STORE_NO_ADDRESSES');?></p>
	<?php } else { ?>
		<ul class="commerce2-address-list">
			<?php
			$inCompanyGroup = false;
			foreach ($this->addresses as $a) {
				if ($a->is_company_address && !$inCompanyGroup) {
					$inCompanyGroup = true;
					?>
					</ul>
					<h2 class="commerce2-company-addresses-title"><?php echo KText::_('COMMERCE2_CUSTOMER_COMPANY_ADDRESSES_TITLE', 'Your company\'s addresses');?></h2>
					<ul class="commerce2-address-list commerce2-company-address-list">
				<?php } ?>
				<li class="commerce2-address-item">
					<strong><?php echo hsc($a->label ? $a->label : $a->recipient_name);?></strong><br />
					<?php echo hsc($a->recipient_name);?><br />
					<?php if ($a->organization) { echo hsc($a->organization).'<br />'; } ?>
					<?php echo hsc($a->line1);?><br />
					<?php if ($a->line2) { echo hsc($a->line2).'<br />'; } ?>
					<?php echo hsc(trim($a->postal_code.' '.$a->city));?><br />
					<?php echo hsc(ConfigboxCountryHelper::getRegionLine($a->country_code, $a->subdivision_code));?>
				</li>
			<?php } ?>
		</ul>
	<?php } ?>

	<form method="post" action="<?php echo $this->urlSave;?>" class="commerce2-add-address-form">
		<?php echo ConfigboxFormTokenHelper::getHiddenField();?>
		<h2><?php echo KText::_('COMMERCE2_STORE_ADD_ADDRESS');?></h2>

		<label><?php echo KText::_('COMMERCE2_ADDRESS_LABEL_LABEL');?>
			<input type="text" name="label" value="" /></label>
		<label><?php echo KText::_('COMMERCE2_ADDRESS_LABEL_RECIPIENT');?>
			<input type="text" name="recipient_name" value="" /></label>
		<label><?php echo KText::_('COMMERCE2_ADDRESS_LABEL_ORG');?>
			<input type="text" name="organization" value="" /></label>
		<label><?php echo KText::_('COMMERCE2_ADDRESS_LABEL_LINE1');?>
			<input type="text" name="line1" value="" /></label>
		<label><?php echo KText::_('COMMERCE2_ADDRESS_LABEL_LINE2');?>
			<input type="text" name="line2" value="" /></label>
		<label><?php echo KText::_('COMMERCE2_ADDRESS_LABEL_POSTAL');?>
			<input type="text" name="postal_code" value="" /></label>
		<label><?php echo KText::_('COMMERCE2_ADDRESS_LABEL_CITY');?>
			<input type="text" name="city" value="" /></label>
		<label><?php echo KText::_('COMMERCE2_ADDRESS_LABEL_SUBDIVISION');?>
			<input type="text" name="subdivision_code" value="" placeholder="e.g. US-CA" /></label>
		<?php // Where the store keeps counties: their tax rate can differ from the state's
		if ($this->counties) { ?>
			<label><?php echo KText::_('County');?>
				<select name="county_id">
					<option value="0"><?php echo KText::_('Select county');?></option>
					<?php foreach ($this->counties as $stateCode => $counties) { ?>
						<optgroup label="<?php echo hsc($stateCode);?>">
							<?php foreach ($counties as $county) { ?>
								<option value="<?php echo (int) $county[0];?>"><?php echo hsc($county[1]);?></option>
							<?php } ?>
						</optgroup>
					<?php } ?>
				</select></label>
		<?php } ?>
		<label><?php echo KText::_('COMMERCE2_ADDRESS_LABEL_COUNTRY');?>
			<input type="text" name="country_code" value="" placeholder="e.g. DE" /></label>

		<button type="submit" class="btn btn-primary button-commerce2-save-address"><?php echo KText::_('COMMERCE2_STORE_SAVE_ADDRESS');?></button>
	</form>

	<a class="commerce2-back-link" href="<?php echo $this->urlBack;?>"><?php echo KText::_('COMMERCE2_STORE_BACK');?></a>

</div>
