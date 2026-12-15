<?php
defined('CB_VALID_ENTRY') or die();
/**
 * The grid of a "chosen by answer" row: one select per cell, the row question's answers down the
 * side, the column question's answers across the top (one column when there is no column question).
 *
 * @var KenedoPropertyBomchoices $this
 */

$rowQuestionId = !empty($this->data->row_question_id) ? (int) $this->data->row_question_id : 0;
$columnQuestionId = !empty($this->data->column_question_id) ? (int) $this->data->column_question_id : 0;
$rowId = !empty($this->data->id) ? (int) $this->data->id : 0;

if (!$rowId || !$rowQuestionId) { ?>
	<div class="form-text"><?php echo KText::_('Save the row with its question first, then say here which part each answer means.');?></div>
	<?php
	return;
}

$rowAnswers = KenedoPropertyBomchoices::getAnswerNamesOfQuestion($rowQuestionId);
$columnAnswers = $columnQuestionId ? KenedoPropertyBomchoices::getAnswerNamesOfQuestion($columnQuestionId) : array(0 => '');

if (!count($rowAnswers)) { ?>
	<div class="form-text"><?php echo KText::_('The row question has no answers yet.');?></div>
	<?php
	return;
}

// The stored cells, keyed for the lookup below.
$cells = array();
foreach ((array) ($this->data->{$this->propertyName} ?? KenedoPropertyBomchoices::getCells($rowId)) as $cell) {
	$cell = (array) $cell;
	$cells[(int) $cell['row_answer_id']][(int) $cell['column_answer_id']] = ($cell['part_id'] === null) ? KenedoPropertyBomchoices::NO_PART : (string) (int) $cell['part_id'];
}

$parts = KenedoModel::getModel('ConfigboxModelParts')->getRecordsForPicker();
$undecided = 0;
?>
<div class="cb-bom-grid-wrap">
	<table class="table table-sm cb-bom-grid">
		<thead>
			<tr>
				<th class="cb-bom-grid-corner"></th>
				<?php foreach ($columnAnswers as $columnAnswerId => $columnAnswerName) { ?>
					<th><?php echo $columnQuestionId ? hsc($columnAnswerName) : KText::_('Part');?></th>
				<?php } ?>
			</tr>
		</thead>
		<tbody>
			<?php foreach ($rowAnswers as $rowAnswerId => $rowAnswerName) { ?>
				<tr>
					<th scope="row"><?php echo hsc($rowAnswerName);?></th>
					<?php foreach ($columnAnswers as $columnAnswerId => $columnAnswerName) {
						$value = isset($cells[$rowAnswerId][$columnAnswerId]) ? $cells[$rowAnswerId][$columnAnswerId] : '';
						if ($value === '') {
							$undecided++;
						}
						?>
						<td class="<?php echo ($value === '') ? 'cb-bom-grid-undecided' : '';?>">
							<select class="form-select form-select-sm" name="choices[<?php echo $rowAnswerId;?>][<?php echo $columnAnswerId;?>]">
								<option value=""<?php echo ($value === '') ? ' selected' : '';?>><?php echo KText::_('Not decided yet');?></option>
								<option value="<?php echo KenedoPropertyBomchoices::NO_PART;?>"<?php echo ($value === KenedoPropertyBomchoices::NO_PART) ? ' selected' : '';?>><?php echo KText::_('No part needed');?></option>
								<?php foreach ($parts as $part) { ?>
									<option value="<?php echo (int) $part->id;?>"<?php echo ($value === (string) $part->id) ? ' selected' : '';?>><?php echo hsc($part->part_number.' - '.$part->title);?></option>
								<?php } ?>
							</select>
						</td>
					<?php } ?>
				</tr>
			<?php } ?>
		</tbody>
	</table>
</div>
<div class="form-text">
	<?php if ($undecided) {
		echo hsc(KText::sprintf('%s cells are not decided yet. The materials check lists them, and a configuration that lands on one gets a problem line instead of a part.', $undecided));
	}
	else {
		echo KText::_('Every cell is decided.');
	} ?>
</div>
