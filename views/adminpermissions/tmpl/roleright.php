<?php
defined('CB_VALID_ENTRY') or die();
/**
 * One area or separate right of a role ($this->row, see RoleForm).
 *
 * @var $this \Rovexo\CbxCore\Access\Views\Admin\PermissionsView
 */
$row = $this->row;
$id = 'cb-permission-'.$row['name'];
?>
<div class="cb-key-right" data-permission-row="<?php echo hsc($row['name']);?>">
	<div class="cb-key-right-text">
		<div class="fw-semibold" id="<?php echo hsc($id);?>_label"><?php echo hsc($row['label']);?></div>
		<div class="form-text mt-0"><?php echo hsc($row['text']);?></div>
		<?php if ($row['hint'] !== '') { ?><div class="small text-warning-emphasis"><?php echo hsc($row['hint']);?></div><?php } ?>
		<?php if ($row['note'] !== '') { ?><div class="small cb-permissions-note"><?php echo hsc($row['note']);?></div><?php } ?>
	</div>
	<div class="cb-key-right-choice">
		<?php if ($row['isRight']) { ?>
			<div class="form-check">
				<input class="form-check-input" type="checkbox" name="rights[]" id="<?php echo hsc($id);?>" value="<?php echo hsc($row['permission']);?>"<?php echo ($row['value'] !== '') ? ' checked="checked"' : '';?><?php echo ($row['choices'][$row['permission']]['isOpen'] && $this->mayEditRoles) ? '' : ' disabled="disabled"';?> aria-labelledby="<?php echo hsc($id);?>_label" />
			</div>
		<?php } else { ?>
			<div class="btn-group" role="group" aria-labelledby="<?php echo hsc($id);?>_label">
				<?php foreach ($row['choices'] as $level => $choice) { $choiceId = $id.'_'.($level === '' ? 'none' : $level); ?>
					<input type="radio" class="btn-check" name="area[<?php echo hsc($row['name']);?>]" id="<?php echo hsc($choiceId);?>" value="<?php echo hsc($level);?>" autocomplete="off"<?php echo ((string) $level === $row['value']) ? ' checked="checked"' : '';?><?php echo ($choice['isOpen'] && $this->mayEditRoles) ? '' : ' disabled="disabled"';?> />
					<label class="btn btn-sm btn-outline-primary" for="<?php echo hsc($choiceId);?>"><?php echo hsc($choice['label']);?></label>
				<?php } ?>
			</div>
		<?php } ?>
	</div>
</div>
