<?php
defined('CB_VALID_ENTRY') or die();
/**
 * A number field: the value in the admin's notation (decimal mark and thousands separator of the
 * language), typed back in either notation - KenedoPropertyNumber::readLocalizedNumber() reads it.
 * A text input with inputmode decimal, because type=number shows nothing for a grouped value.
 *
 * @var $this KenedoPropertyNumber
 */
$value = $this->getFormValue();

$style = $this->getPropertyDefinition('style');
$styleAttribute = ($style) ? ' style="'.hsc($style).'"' : '';

$inherited = $this->getInheritedValue();
$placeholderAttribute = (isset($inherited['placeholder']) && (string) $inherited['placeholder'] !== '') ? ' placeholder="'.hsc($inherited['placeholder']).'"' : '';

$unit = $this->getPropertyDefinition('unit');
?>
<div class="string-type-number<?php echo ($unit) ? ' input-group' : '';?>">
	<input class="form-control"
	       type="text"
	       inputmode="decimal"
	       name="<?php echo $this->propertyName;?>"
	       id="<?php echo $this->propertyName;?>"
	       value="<?php echo hsc($value);?>"<?php echo $styleAttribute.$placeholderAttribute;?> />
	<?php if ($unit) { ?>
		<div class="input-group-text"><?php echo hsc($unit);?></div>
	<?php } ?>
</div>
