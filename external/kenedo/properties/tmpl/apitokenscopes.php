<?php
defined('CB_VALID_ENTRY') or die();
/**
 * @var $this \Rovexo\CbxCore\Framework\Properties\Types\ApitokenscopesProperty
 *
 * One row per area with its levels, then the separate rights. The marker tells "nothing chosen" from "not sent".
 */
$field = $this->propertyName;
$rows = $this->getRows();
$isPersonal = ($this->getKeyKind() === \Rovexo\CbxCore\Api\Keys\KeyHolder::PERSONAL);
$everything = $this->holdsEverything();
$presets = \Rovexo\CbxCore\Cbx::get(\Rovexo\CbxCore\Api\Tokens\ScopePresets::class);
?>
<input type="hidden" name="<?php echo hsc($field);?>_submitted" value="1" />
<?php foreach ($this->getWithoutRow() as $permission) { ?>
	<input type="hidden" name="<?php echo hsc($field);?>[]" value="<?php echo hsc($permission);?>" />
<?php } ?>

<div class="cb-key-rights" data-everything="<?php echo $everything ? '1' : '0';?>">

	<?php if ($this->offersEverything()) { ?>
		<div class="cb-key-reach cb-radio-stacked mb-3" role="radiogroup" aria-label="<?php echo hsc($this->getPropertyDefinition('label', ''));?>">
			<div class="form-check mb-2">
				<input class="form-check-input cb-key-everything" type="radio" name="holds_everything" id="holds_everything_1" value="1"<?php echo $everything ? ' checked="checked"' : '';?> />
				<label class="form-check-label" for="holds_everything_1"><strong><?php echo hsc($isPersonal ? KText::_('KEY_EVERYTHING_MINE', 'Everything I may do') : KText::_('KEY_MAY_EVERYTHING', 'Everything'));?></strong>
					<?php if ($isPersonal) { ?><span class="form-text d-block mt-0"><?php echo hsc(KText::_('KEY_EVERYTHING_MINE_TEXT', 'The key follows your rights: when yours change, so does the key.'));?></span><?php } ?></label>
			</div>
			<div class="form-check">
				<input class="form-check-input cb-key-everything" type="radio" name="holds_everything" id="holds_everything_0" value="0"<?php echo $everything ? '' : ' checked="checked"';?> />
				<label class="form-check-label" for="holds_everything_0"><strong><?php echo hsc(KText::_('KEY_ONLY_CHOSEN', 'Only what I choose'));?></strong>
					<?php if ($isPersonal) { ?><span class="form-text d-block mt-0"><?php echo hsc(KText::_('KEY_ONLY_CHOSEN_TEXT', 'The key never gets more by itself. If you lose a right, the key loses it too.'));?></span><?php } ?></label>
			</div>
		</div>
	<?php } ?>

	<?php if (!$isPersonal && empty($this->data->id)) { ?>
		<div class="d-flex flex-wrap align-items-center gap-2 mb-3 cb-key-presets">
			<span class="small text-body-secondary"><?php echo hsc(KText::_('KEY_START_FROM', 'Start from'));?></span>
			<?php $all = $presets->getAll(); foreach ($presets->getButtons() as $name => $label) { if (isset($all[$name])) { ?>
				<button type="button" class="btn btn-sm btn-outline-secondary cb-key-preset" data-permissions="<?php echo hsc(implode(',', $all[$name]['scopes']));?>" title="<?php echo hsc($all[$name]['description']);?>"><?php echo hsc($label);?></button>
			<?php } } ?>
		</div>
	<?php } ?>

	<?php $rightsBegan = false; foreach ($rows as $row) {
		$id = $field.'_'.$row['name'];
		$isCode = array_key_exists('code:manage', $row['choices']);
		if ($row['isRight'] && !$rightsBegan) { $rightsBegan = true; ?>
			<div class="cb-key-rights-head">
				<h3 class="h6 mb-1"><?php echo hsc(KText::_('KEY_DECISIONS', 'Decisions and personal data'));?></h3>
				<p class="form-text mt-0"><?php echo hsc(KText::_('KEY_DECISIONS_TEXT', 'In no starting set, so you tick each one yourself. A program with one of these acts without asking a person.'));?></p>
			</div>
		<?php } ?>
		<div class="cb-key-right<?php echo $isCode ? ' cb-key-right--code' : '';?>" data-area="<?php echo hsc($row['name']);?>">
			<div class="cb-key-right-text">
				<div class="fw-semibold" id="<?php echo hsc($id);?>_label"><?php echo hsc($row['label']);?>
					<?php if ($isPersonal && $row['mine'] !== '') { ?><span class="badge rounded-pill bg-body-secondary text-body border ms-1 cb-key-right-mine"><?php echo hsc(sprintf(KText::_('KEY_YOU_MAY', 'You: %s'), $row['mine']));?></span><?php } ?></div>
				<div class="form-text mt-0"><?php echo hsc($row['text']);?></div>
				<?php if ($row['hint'] !== '') { ?><div class="small text-warning-emphasis"><?php echo hsc($row['hint']);?></div><?php } ?>
			</div>
			<div class="cb-key-right-choice">
				<?php if ($row['isLocked']) { ?>
					<input type="hidden" name="<?php echo hsc($field);?>[]" value="<?php echo hsc($row['value']);?>" />
					<span class="badge text-bg-secondary"><?php echo hsc($row['choices'][$row['value']]);?></span>
					<span class="form-text d-block"><?php echo hsc(KText::_('KEY_RIGHT_LOCKED', 'You may not do this yourself, so it stays as it is.'));?></span>
				<?php } elseif ($row['isRight']) { ?>
					<div class="form-check">
						<input class="form-check-input" type="checkbox" name="<?php echo hsc($field);?>[]" id="<?php echo hsc($id);?>" value="<?php echo hsc((string) array_key_first($row['choices']));?>"<?php echo ($row['value'] !== '') ? ' checked="checked"' : '';?> aria-labelledby="<?php echo hsc($id);?>_label" />
					</div>
				<?php } else { ?>
					<div class="btn-group" role="group" aria-labelledby="<?php echo hsc($id);?>_label">
						<?php foreach ($row['choices'] as $permission => $label) { $choiceId = $id.'_'.($permission === '' ? 'none' : str_replace(':', '-', $permission)); ?>
							<input type="radio" class="btn-check" name="<?php echo hsc($field.'['.$row['name'].']');?>" id="<?php echo hsc($choiceId);?>" value="<?php echo hsc($permission);?>" autocomplete="off"<?php echo ($permission === $row['value']) ? ' checked="checked"' : '';?> />
							<label class="btn btn-sm btn-outline-primary" for="<?php echo hsc($choiceId);?>"><?php echo hsc($label);?></label>
						<?php } ?>
					</div>
				<?php } ?>
			</div>
		</div>
	<?php } ?>
</div>
