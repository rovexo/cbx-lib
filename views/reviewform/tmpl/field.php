<?php
defined('CB_VALID_ENTRY') or die();
/**
 * One field of the store's own (model_property_customization/reviews.php, 'askInReviewForm' => true). Uses $this->field,
 * see ConfigboxViewReviewform::$ownFields. For a control that is not here override this part and ask for
 * $this->field->name; the control needs that name, an id, .cb-form-field around it and a .cb-error-text with the id <its id>_error.
 *
 * @var $this ConfigboxViewReviewform
 */
$field = $this->field;
$id = 'review-'.$field->name;
$attributes = 'id="'.hsc($id).'" name="'.hsc($field->name).'" aria-describedby="'.hsc($id).'_error"';
if ($field->isRequired) {
	$attributes .= ' required data-required="1" data-message-missing="'.hsc(KText::sprintf('Field %s cannot be empty.', $field->label)).'"';
}
?>
<div class="cb-form-field" data-review-field="<?php echo hsc($field->name);?>">
	<?php if ($field->control === 'checkbox') { ?>
		<label class="cb-check" for="<?php echo hsc($id);?>">
			<input type="checkbox" value="1" <?php echo $attributes;?><?php if ($field->value === '1') echo ' checked';?> />
			<span><?php echo hsc($field->label);?></span>
		</label>
	<?php } else { ?>
		<label class="cb-label" for="<?php echo hsc($id);?>"><?php echo hsc($field->label);?></label>
		<?php if ($field->control === 'select') { ?>
			<span class="cb-select">
				<select class="cb-field" <?php echo $attributes;?><?php if ($this->isLongSelect($field)) echo ' data-searchable="1"';?>>
					<?php if (!array_key_exists('', $field->choices)) { ?>
						<option value=""></option>
					<?php } ?>
					<?php foreach ($field->choices as $value => $text) { ?>
						<option value="<?php echo hsc($value);?>"<?php if ((string) $value === $field->value) echo ' selected';?>><?php echo hsc($text);?></option>
					<?php } ?>
				</select>
				<?php echo ConfigboxStorefrontIconHelper::get('chevron-down');?>
			</span>
		<?php } elseif ($field->control === 'textarea') { ?>
			<textarea class="cb-field" rows="3" maxlength="<?php echo (int) $field->maxLength;?>" <?php echo $attributes;?>><?php echo hsc($field->value);?></textarea>
		<?php } else { ?>
			<input class="cb-field" type="text" value="<?php echo hsc($field->value);?>" maxlength="<?php echo (int) $field->maxLength;?>" <?php echo $attributes;?> />
		<?php } ?>
	<?php } ?>
	<?php if ($field->hint) { ?><p class="cb-hint"><?php echo hsc(strip_tags($field->hint));?></p><?php } ?>
	<p class="cb-error-text" id="<?php echo hsc($id);?>_error"></p>
</div>
