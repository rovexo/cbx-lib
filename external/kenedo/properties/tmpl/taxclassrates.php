<?php
defined('CB_VALID_ENTRY') or die();
/**
 * One rate and one tax code per tax class. An empty rate stays empty - the place has none of its own;
 * a 0 is shown and kept as 0.
 *
 * Under each class, folded: the tax's name (GST, HST, VAT ...) and a second tax (name, rate, whether it is charged on
 * the net plus the first tax: two radio buttons, as on the tax class form) - ConfigboxTaxRates. Open when the place has one; a details.cb-fold with the
 * fold's chevron, admin.js keeps its aria-expanded in step.
 *
 * @var $this KenedoPropertyTaxclassrates
 */
$taxClasses = ConfigboxPrices::getTaxClasses();
$withSecondTax = ConfigboxUpdateHelper::tableFieldExists('#__configbox_tax_class_rates', 'tax2_rate');

?>
<table class="tax-class-rates">
	<?php
	foreach ($taxClasses AS $taxClass) {
		$rateKey = 'tax_rate_tcr_'.$taxClass['id'];
		$codeKey = 'tax_code_tcr_'.$taxClass['id'];
		$rate = isset($this->data->$rateKey) ? $this->data->$rateKey : '';
		$code = isset($this->data->$codeKey) ? $this->data->$codeKey : '';
		$field = function ($name) use ($taxClass) {
			$key = $name.'_tcr_'.$taxClass['id'];
			return array($key, isset($this->data->$key) ? (string) $this->data->$key : '');
		};
		list($nameKey, $name) = $field('tax_name');
		list($name2Key, $name2) = $field('tax2_name');
		list($rate2Key, $rate2) = $field('tax2_rate');
		list($compoundKey, $compound) = $field('tax2_compound');
		?>
		<tr>
			<th scope="row"><label for="<?php echo $rateKey;?>"><?php echo hsc($taxClass['title']);?></label></th>
			<td>
				<div class="input-group">
					<input class="form-control tax-rate-input" type="text" inputmode="decimal" name="<?php echo $rateKey;?>" id="<?php echo $rateKey;?>" value="<?php echo hsc(is_numeric($rate) ? cbtaxrate($rate, false) : $rate);?>" />
					<div class="input-group-text">%</div>
				</div>
			</td>
			<td><label for="<?php echo $codeKey;?>"><?php echo KText::_('Code');?></label></td>
			<td><input class="form-control tax-code-input" type="text" name="<?php echo $codeKey;?>" id="<?php echo $codeKey;?>" value="<?php echo hsc($code);?>" /></td>
		</tr>
		<?php if ($withSecondTax) { ?>
			<tr class="tax-class-rates-more">
				<td></td>
				<td colspan="3">
					<?php $isOpen = ($name !== '' || $rate2 !== ''); ?>
					<details class="cb-fold cb-tax-second" data-tax-class-id="<?php echo (int) $taxClass['id'];?>"<?php echo $isOpen ? ' open' : '';?>>
						<summary class="cb-fold-summary" aria-expanded="<?php echo $isOpen ? 'true' : 'false';?>"><span class="cb-fold-chevron" aria-hidden="true"></span><?php echo hsc(KText::_('TAX2_SUMMARY', 'Name of the tax and a second tax'));?></summary>
						<div class="cb-tax-second-fields">
							<label for="<?php echo $nameKey;?>"><?php echo hsc(KText::_('TAX_NAME_LABEL', 'Name of the tax'));?></label>
							<input class="form-control tax-name-input" type="text" maxlength="64" name="<?php echo $nameKey;?>" id="<?php echo $nameKey;?>" value="<?php echo hsc($name);?>" placeholder="<?php echo hsc(KText::_('TAX_NAME_PLACEHOLDER', 'e.g. GST, HST'));?>" />
							<label for="<?php echo $name2Key;?>"><?php echo hsc(KText::_('TAX2_NAME_FIELD_LABEL', 'Name of the second tax'));?></label>
							<input class="form-control tax-name-input" type="text" maxlength="64" name="<?php echo $name2Key;?>" id="<?php echo $name2Key;?>" value="<?php echo hsc($name2);?>" placeholder="<?php echo hsc(KText::_('TAX2_NAME_PLACEHOLDER', 'e.g. PST, QST'));?>" />
							<label for="<?php echo $rate2Key;?>"><?php echo hsc(KText::_('TAX2_RATE_LABEL', 'Rate of the second tax'));?></label>
							<div class="input-group">
								<input class="form-control tax-rate-input" type="text" inputmode="decimal" name="<?php echo $rate2Key;?>" id="<?php echo $rate2Key;?>" value="<?php echo hsc(is_numeric($rate2) ? cbtaxrate($rate2, false) : $rate2);?>" />
								<div class="input-group-text">%</div>
							</div>
							<span class="cb-tax-second-base-label" id="<?php echo $compoundKey;?>-label"><?php echo hsc(KText::_('TAX2_BASE_LEGEND', 'Second tax calculated on'));?></span>
							<div class="cb-tax-second-base" role="radiogroup" aria-labelledby="<?php echo $compoundKey;?>-label">
								<div class="form-check">
									<input class="form-check-input tax-compound-input" type="radio" name="<?php echo $compoundKey;?>" id="<?php echo $compoundKey;?>-0" value="0"<?php echo $compound ? '' : ' checked';?>>
									<label class="form-check-label" for="<?php echo $compoundKey;?>-0"><?php echo hsc(KText::_('TAX2_BASE_NET', 'The net price'));?></label>
								</div>
								<div class="form-check">
									<input class="form-check-input tax-compound-input" type="radio" name="<?php echo $compoundKey;?>" id="<?php echo $compoundKey;?>-1" value="1"<?php echo $compound ? ' checked' : '';?>>
									<label class="form-check-label" for="<?php echo $compoundKey;?>-1"><?php echo hsc(KText::_('TAX2_BASE_COMPOUNDED', 'The net price plus the first tax (compounded)'));?></label>
								</div>
							</div>
						</div>
					</details>
				</td>
			</tr>
		<?php } ?>
		<?php
	}
	?>
</table>
<div class="form-text">
	<?php echo hsc(KText::_('TAX_RATE_EMPTY_OR_ZERO_HINT', 'Leave a rate empty if this place has none of its own - the rate of the wider area or the tax class default then applies. Enter 0 if customers here pay no tax.'));?>
<?php if ($withSecondTax) { ?>
	<span class="cb-tax-second-hint"><?php echo hsc(KText::_('TAX2_HINT_PLAIN', 'A place may charge two taxes - in British Columbia, Canada, GST and PST: enter the GST rate as the rate, GST as its name, and PST with its rate as the second tax. Documents show each tax on a line of its own. Leave the second tax empty where there is one tax (HST: its rate, name HST).'));?></span>
<?php } ?>
</div>
