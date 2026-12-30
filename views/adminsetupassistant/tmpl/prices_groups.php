<?php
defined('CB_VALID_ENTRY') or die();
/**
 * Languages, currencies and prices: how prices are shown, per customer group ($this->stepData['groups'],
 * ConfigboxSetupStepPrices::getGroups()) - with VAT (the group form's Tax display mode B2C) or without (B2B). A store
 * with only its default group gets one question; more groups get a row each, the default group (guests and new
 * customers) first, each row a radio group in a grid (not a table: the back-office assistant frames a field it fills,
 * and a frame cannot go into a table row). The customer groups list opens in a dialog over the step
 * (.cb-sa-list-dialog); closing it loads the step again.
 *
 * Posted: price_display[<group id>] = b2c | b2b.
 * Hooks: .cb-sa-price-display (the part), .cb-sa-price-group[data-group-id] (a group's row), each group a
 * .cb-sa-field with data-property "price_display_<id>" - what the back-office assistant reads and fills.
 *
 * @var $this ConfigboxViewAdminsetupassistant
 */
$data = $this->stepData;
$groups = $data['groups'];
$disabled = $this->mayAct ? '' : ' disabled';
$shown = KText::_('SETUP_STEP_PRICES_SHOWN', 'How prices are shown');
$withVat = KText::_('SETUP_STEP_PRICES_WITH_VAT', 'With VAT');
$withoutVat = KText::_('SETUP_STEP_PRICES_WITHOUT_VAT', 'Without VAT');
$defaultLabel = KText::_('SETUP_STEP_PRICES_DEFAULT_GROUP', 'Guests and new customers');

if (!$groups) {
	return;
}

$groupsButton = function () {
	if (!$this->mayAct) {
		return;
	}
	?>
	<button type="button" class="btn btn-outline-primary btn-sm cb-sa-list-dialog cb-sa-price-groups-edit" data-list-controller="admincustomergroups" data-dialog-title="<?php echo hsc(KText::_('SETUP_CUSTOMER_GROUPS_TITLE', 'Customer groups'));?>" data-dialog-intro="<?php echo hsc(KText::_('SETUP_STEP_PRICES_GROUPS_DIALOG_INTRO', 'Add a customer group with Add, or click one to change it. When you close this list, the step loads again with your groups – choices you have not saved yet are lost.'));?>">
		<span class="fa fa-pencil-alt" aria-hidden="true"></span> <?php echo KText::_('SETUP_STEP_PRICES_GROUPS_EDIT', 'Add or change customer groups');?>
	</button>
	<?php
};
?>
<?php if (count($groups) === 1) { ?>
	<?php $group = $groups[0]; $prefix = 'cb-sa-price-'.$group['id']; ?>
	<fieldset class="cb-sa-field cb-radio-stacked cb-sa-price-display cb-sa-price-group" data-group-id="<?php echo (int) $group['id'];?>"<?php echo $group['isDefault'] ? ' data-default="1"' : '';?> data-property="price_display_<?php echo (int) $group['id'];?>" data-label="<?php echo hsc($shown);?>">
		<legend class="property-label"><?php echo hsc($shown);?></legend>
		<div class="form-check">
			<input class="form-check-input" type="radio" name="price_display[<?php echo (int) $group['id'];?>]" value="b2c" id="<?php echo $prefix;?>-b2c"<?php echo $group['b2b'] ? '' : ' checked';?><?php echo $disabled;?>>
			<label class="form-check-label" for="<?php echo $prefix;?>-b2c"><strong><?php echo hsc($withVat);?></strong> – <?php echo KText::_('SETUP_STEP_PRICES_WITH_VAT_TEXT', 'for consumers, the price they pay');?></label>
		</div>
		<div class="form-check">
			<input class="form-check-input" type="radio" name="price_display[<?php echo (int) $group['id'];?>]" value="b2b" id="<?php echo $prefix;?>-b2b"<?php echo $group['b2b'] ? ' checked' : '';?><?php echo $disabled;?>>
			<label class="form-check-label" for="<?php echo $prefix;?>-b2b"><strong><?php echo hsc($withoutVat);?></strong> – <?php echo KText::_('SETUP_STEP_PRICES_WITHOUT_VAT_TEXT', 'for businesses, VAT is added at checkout');?></label>
		</div>
		<p class="form-text cb-sa-price-groups-help"><?php echo hsc(sprintf(KText::_('SETUP_STEP_PRICES_ONE_GROUP_HELP', 'For all your customers – they are in the customer group “%s”. A customer group you add later, for trade customers for example, gets a setting of its own.'), $group['title']));?></p>
		<?php if ($data['groupsShowGrossToo']) { ?>
			<p class="form-text cb-sa-price-gross-too"><?php echo KText::_('CUSTOMERGROUP_B2B_STORE_GROSS_ON', 'B2B: gross prices as well, because the store setting Show gross prices to B2B customers too is Yes. B2C: gross prices, tax included.');?></p>
		<?php } ?>
		<div class="cb-sa-field-error text-danger" id="cb-sa-error-price_display_<?php echo (int) $group['id'];?>" role="alert"></div>
		<?php $groupsButton(); ?>
	</fieldset>
<?php } else { ?>
	<fieldset class="cb-sa-field cb-sa-price-display cb-sa-price-groups" aria-describedby="cb-sa-price-groups-help">
		<legend class="property-label"><?php echo hsc($shown);?></legend>
		<p class="form-text cb-sa-price-groups-help" id="cb-sa-price-groups-help"><?php echo KText::_('SETUP_STEP_PRICES_GROUPS_HELP', 'Each customer group has its own setting – with VAT for consumers, without VAT for a group of trade customers, for example.');?></p>
		<div class="cb-sa-price-groups-list">
			<div class="cb-sa-price-groups-head" aria-hidden="true">
				<span><?php echo KText::_('SETUP_STEP_PRICES_GROUP', 'Customer group');?></span>
				<span class="cb-sa-price-choice-col"><?php echo hsc($withVat);?> <span class="cb-sa-price-mode"><?php echo KText::_('B2C');?></span></span>
				<span class="cb-sa-price-choice-col"><?php echo hsc($withoutVat);?> <span class="cb-sa-price-mode"><?php echo KText::_('B2B');?></span></span>
			</div>
			<?php foreach ($groups as $group) { ?>
				<?php $prefix = 'cb-sa-price-'.$group['id']; ?>
				<div class="cb-sa-field cb-sa-price-group" role="radiogroup" aria-labelledby="<?php echo $prefix;?>-title" data-group-id="<?php echo (int) $group['id'];?>" data-property="price_display_<?php echo (int) $group['id'];?>" data-label="<?php echo hsc($group['title'].' – '.$shown);?>"<?php echo $group['isDefault'] ? ' data-default="1"' : '';?>>
					<div class="cb-sa-price-group-name">
						<span class="cb-sa-price-group-title" id="<?php echo $prefix;?>-title"><?php echo hsc($group['title']);?></span>
						<?php if ($group['isDefault']) { ?>
							<span class="cb-sa-price-group-default"><?php echo hsc($defaultLabel);?></span>
						<?php } ?>
						<span class="cb-sa-field-error text-danger" id="cb-sa-error-price_display_<?php echo (int) $group['id'];?>" role="alert"></span>
					</div>
					<label class="cb-sa-price-choice cb-sa-price-choice-col" for="<?php echo $prefix;?>-b2c">
						<input class="form-check-input" type="radio" name="price_display[<?php echo (int) $group['id'];?>]" value="b2c" id="<?php echo $prefix;?>-b2c"<?php echo $group['b2b'] ? '' : ' checked';?><?php echo $disabled;?>>
						<span class="visually-hidden"><?php echo hsc($withVat);?></span>
					</label>
					<label class="cb-sa-price-choice cb-sa-price-choice-col" for="<?php echo $prefix;?>-b2b">
						<input class="form-check-input" type="radio" name="price_display[<?php echo (int) $group['id'];?>]" value="b2b" id="<?php echo $prefix;?>-b2b"<?php echo $group['b2b'] ? ' checked' : '';?><?php echo $disabled;?>>
						<span class="visually-hidden"><?php echo hsc($withoutVat);?></span>
					</label>
				</div>
			<?php } ?>
		</div>
		<?php if ($data['groupsShowGrossToo']) { ?>
			<p class="form-text cb-sa-price-gross-too"><?php echo KText::_('CUSTOMERGROUP_B2B_STORE_GROSS_ON', 'B2B: gross prices as well, because the store setting Show gross prices to B2B customers too is Yes. B2C: gross prices, tax included.');?></p>
		<?php } ?>
		<?php $groupsButton(); ?>
	</fieldset>
<?php } ?>
