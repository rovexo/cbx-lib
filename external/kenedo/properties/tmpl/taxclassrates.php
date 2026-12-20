<?php
defined('CB_VALID_ENTRY') or die();
/**
 * One rate and one tax code per tax class. An empty rate stays empty - the place has none of its own;
 * a 0 is shown and kept as 0.
 *
 * @var $this KenedoPropertyTaxclassrates
 */
$taxClasses = ConfigboxPrices::getTaxClasses();

?>
<table class="tax-class-rates">
	<?php
	foreach ($taxClasses AS $taxClass) {
		$rateKey = 'tax_rate_tcr_'.$taxClass['id'];
		$codeKey = 'tax_code_tcr_'.$taxClass['id'];
		$rate = isset($this->data->$rateKey) ? $this->data->$rateKey : '';
		$code = isset($this->data->$codeKey) ? $this->data->$codeKey : '';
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
		<?php
	}
	?>
</table>
<div class="form-text"><?php echo hsc(KText::_('TAX_RATE_EMPTY_OR_ZERO_HINT', 'Leave a rate empty if this place has none of its own - the rate of the wider area or the tax class default then applies. Enter 0 if customers here pay no tax.'));?></div>
