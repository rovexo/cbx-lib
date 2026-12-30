<?php
defined('CB_VALID_ENTRY') or die();
/**
 * @var $this \Rovexo\CbxCore\Framework\Properties\Types\ArealevelsProperty
 *
 * One row per permission area with its level. The hidden marker makes "nothing anywhere" a choice.
 * A store overrides this template in its customization folder as properties/tmpl/arealevels.php.
 */

$value  = isset($this->data->{$this->propertyName}) ? $this->data->{$this->propertyName} : $this->getPropertyDefinition('default', '');
$chosen = \Rovexo\CbxCore\Framework\Properties\Types\ArealevelsProperty::splitValue($value);
?>
<input type="hidden" name="<?php echo hsc($this->propertyName);?>_submitted" value="1" />

<div class="kenedo-area-levels" role="group" aria-label="<?php echo hsc($this->getPropertyDefinition('label', ''));?>">
	<?php foreach ($this->getAreas() as $area) {
		$fieldId = $this->propertyName.'_'.$area->name; ?>
		<div class="kenedo-area-level row g-2 align-items-center mb-2" data-area="<?php echo hsc($area->name);?>">
			<label class="col-sm-8 form-label mb-0" for="<?php echo hsc($fieldId);?>">
				<?php echo hsc($area->label);?>
				<span class="form-text d-block mt-0"><?php echo hsc($area->covers);?></span>
			</label>
			<div class="col-sm-4">
				<select class="form-select form-select-sm" name="<?php echo hsc($this->propertyName);?>[]" id="<?php echo hsc($fieldId);?>">
					<?php foreach ($this->getLevelsOf($area) as $permission => $label) { ?>
						<option value="<?php echo hsc($permission);?>" <?php echo ($permission !== '' && in_array($permission, $chosen, true)) ? 'selected="selected"' : '';?>><?php echo hsc($label);?></option>
					<?php } ?>
				</select>
			</div>
		</div>
	<?php } ?>
</div>
