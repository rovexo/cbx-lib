<?php
defined('CB_VALID_ENTRY') or die();
/** @var $this ConfigboxViewAdmincalcmatrix */
?>

<?php
// One picker per axis: each opens on what its axis is set to - the tab of its kind, the question or
// calculation chosen - so the popup shows the state instead of an empty 'Select a question'.
$pickerContent = array();

foreach (array('column', 'row') as $axis) {

	$axisType = ($axis == 'column') ? $this->columnType : $this->rowType;
	$axisQuestionId = ($axisType == 'question') ? intval(($axis == 'column') ? $this->columnQuestionId : $this->rowQuestionId) : 0;
	$axisCalculationId = ($axisType == 'calculation') ? intval(($axis == 'column') ? $this->columnCalculationId : $this->rowCalculationId) : 0;
	$onCalculations = ($axisType == 'calculation');

	ob_start();
	?>
	<div class="cb-matrix-axis-picker">
		<div class="cb-matrix-tabs">
			<div class="cb-matrix-tab <?php echo ($onCalculations) ? 'cb-matrix-tab--closed' : 'cb-matrix-tab--open';?>" id="tab-questions"><?php echo KText::_('Questions');?></div>
			<div class="cb-matrix-tab <?php echo ($onCalculations) ? 'cb-matrix-tab--open' : 'cb-matrix-tab--closed';?>" id="tab-calculations"><?php echo KText::_('Calculations');?></div>
			<a class="trigger-disable-axis"><?php echo KText::_('Ignore this input');?></a>
		</div>
		<div class="cb-matrix-panes">
			<div class="cb-matrix-pane<?php echo ($onCalculations) ? '' : ' cb-matrix-pane--open';?>" id="pane-questions">
				<?php echo KenedoHtml::getSelectField('question_id', $this->questionOptions, $axisQuestionId, 0, false, 'cb-matrix-question-picker form-select','');?>
				<div class="cb-matrix-axis-hint">
					<?php echo KText::_('Some questions cannot be used');?>
					<?php echo KenedoHtml::getTooltip('', KText::_('CALCMATRIX_AXIS_SUITABILITY_INFO'));?>
				</div>
			</div>
			<div class="cb-matrix-pane<?php echo ($onCalculations) ? ' cb-matrix-pane--open' : '';?>" id="pane-calculations">
				<?php echo KenedoHtml::getSelectField('calculation_id', $this->calculations, $axisCalculationId, 0, false, 'cb-matrix-calculation-picker form-select','');?>
			</div>
		</div>
	</div>
	<?php
	$pickerContent[$axis] = ob_get_clean();

}

// The edge label of each axis: what the axis is keyed on, the 'change' link that opens its picker, and
// in plain words how a value between two of its rows or columns is treated. Which of the labels and
// hints shows is decided by the stylesheet, off the view's data attributes - the script keeps those up
// to date when the axis or the lookup settings change.
$edgeLabels = array();

foreach (array('column', 'row') as $axis) {

	$type = ($axis == 'column') ? $this->columnType : $this->rowType;
	$usesAnswers = ($axis == 'column') ? $this->columnUsesAnswers : $this->rowUsesAnswers;
	$questionId = ($axis == 'column') ? $this->columnQuestionId : $this->rowQuestionId;
	$calculationId = ($axis == 'column') ? $this->columnCalculationId : $this->rowCalculationId;
	$questionTitle = '<span class="cb-matrix-param-title">'.hsc($this->getQuestionAxisTitle($questionId)).'</span>';
	$calculationTitle = '<span class="cb-matrix-param-title">'.(($calculationId && isset($this->calculations[$calculationId])) ? hsc($this->calculations[$calculationId]) : '').'</span>';

	ob_start();
	?>
	<div class="cb-matrix-edge-label">
		<span class="cb-matrix-axis-label cb-matrix-label-textfield" style="<?php echo ($type == 'question' && $usesAnswers == false) ? 'display:inline;':'display:none;';?>">
			<?php echo KText::sprintf('Entry in %s', $questionTitle);?>
		</span>
		<span class="cb-matrix-axis-label cb-matrix-label-answers" style="<?php echo ($type == 'question' && $usesAnswers == true) ? 'display:inline;':'display:none;';?>">
			<?php echo KText::sprintf('Selection for %s', $questionTitle);?>
		</span>
		<span class="cb-matrix-axis-label cb-matrix-label-calculation" style="<?php echo ($type == 'calculation') ? 'display:inline;':'display:none;';?>">
			<?php echo KText::sprintf('Result of calculation %s', $calculationTitle);?>
		</span>
		<span class="cb-matrix-axis-label cb-matrix-label-none" style="<?php echo ($this->isNew == false && $type == 'none') ? 'display:inline;':'display:none;';?>">
			<?php echo KText::_('Ignored');?>
		</span>
		<span class="cb-matrix-axis-label cb-matrix-label-not-set" style="<?php echo ($this->isNew == true && $type == 'none') ? 'display:inline;':'display:none;';?>">
			<?php echo KText::_('No input parameter set');?>
		</span>
		<span class="cb-matrix-edge-arrow" aria-hidden="true"><?php echo ($axis == 'column') ? '&rarr;' : '&darr;';?></span>
	</div>
	<?php // Opens BELOW its 'change' link: above it, the column axis' picker covered the Import button ?>
	<?php echo KenedoHtml::getTooltip(KText::_('change'), $pickerContent[$axis], 'bottom', 400, 400, NULL, NULL, 'cb-matrix-'.$axis.'-picker kenedo-popup-pinnable');?>
	<div class="cb-matrix-edge-hints">
		<span class="cb-matrix-hint cb-matrix-hint--higher"><?php echo KText::_('CALCMATRIX_HINT_NEXT_HIGHER', 'A value in between counts as the next higher one.');?></span>
		<span class="cb-matrix-hint cb-matrix-hint--lower"><?php echo KText::_('CALCMATRIX_HINT_NEXT_LOWER', 'A value in between counts as the next lower one.');?></span>
		<span class="cb-matrix-hint cb-matrix-hint--exact"><?php echo KText::_('CALCMATRIX_HINT_EXACT', 'Only exact values match.');?></span>
		<span class="cb-matrix-hint cb-matrix-hint--rounded"><?php echo KText::sprintf('CALCMATRIX_HINT_EXACT_ROUNDED', '<span class="cb-matrix-round-value">'.hsc(floatval($this->record->round)).'</span>');?></span>
		<span class="cb-matrix-hint cb-matrix-hint--answers"><?php echo KText::_('CALCMATRIX_HINT_ANSWERS', 'One for each answer.');?></span>
	</div>
	<?php
	$edgeLabels[$axis] = ob_get_clean();
}

$emptyText = KText::_('CALCMATRIX_EMPTY_CELL', 'Empty - saved as 0');
?>

<div <?php echo $this->getViewAttributes();?> data-uses-value-axis="<?php echo ($this->usesValueAxis) ? '1':'0';?>" data-lookup-mode="<?php echo intval($this->record->lookup_value);?>" data-round="<?php echo (floatval($this->record->round) > 0) ? '1' : '0';?>" data-row-kind="<?php echo hsc($this->rowKind);?>" data-column-kind="<?php echo hsc($this->columnKind);?>" data-question-axis-kinds="<?php echo hsc(json_encode((object)$this->questionAxisKinds));?>" data-question-units="<?php echo hsc(json_encode((object)$this->questionUnits));?>">

	<?php // The matrix and its spreadsheet import, on a box of their own like a form field's ?>
	<div class="cb-matrix-frame">
	<div class="cb-matrix-area">

		<div class="cb-matrix-toolbar">
			<button type="button" class="btn btn-sm btn-outline-primary cb-matrix-import-button" aria-haspopup="dialog">
				<i class="fa fa-file-import" aria-hidden="true"></i>
				<?php echo KText::_('CALCMATRIX_IMPORT_BUTTON', 'Import from spreadsheet…');?>
			</button>
			<button type="button" class="btn btn-sm btn-outline-secondary cb-matrix-toggle-tools" aria-pressed="false">
				<i class="fa fa-arrows-alt" aria-hidden="true"></i>
				<?php echo KText::_('CALCMATRIX_TOGGLE_TOOLS', 'Rearrange rows and columns');?>
			</button>
		</div>

		<div class="cb-matrix-wrapper">

			<div class="cb-matrix-axis-cell cb-matrix-column-cell">
				<?php echo $edgeLabels['column'];?>
			</div>

			<div class="cb-matrix-axis-cell cb-matrix-row-cell">
				<?php echo $edgeLabels['row'];?>
			</div>

			<div class="cb-matrix-scroll">
				<table class="cb-matrix-table" data-read-as="<?php echo hsc(KText::_('CALCMATRIX_IMPORT_READ_AS', 'Read as %s - please check'));?>" data-text-duplicates="<?php echo hsc(KText::_('CALCMATRIX_DUPLICATE_HEADERS', 'Some row or column headings appear twice. Please check the headings.'));?>" data-text-invalid-numbers="<?php echo hsc(KText::_('CALCMATRIX_INVALID_NUMBERS', 'Some values are not valid numbers. Please check the marked cells.'));?>">
					<thead>
						<tr class="cb-matrix-column-header">
							<th class="cb-matrix-corner dragtable-drag-boundary" title="<?php echo hsc(KText::sprintf('CALCMATRIX_CURRENCY_NOTE', $this->currencyCode));?>">
								<?php echo hsc($this->currencyCode);?>
							</th>
							<?php
							foreach ($this->matrixValues as $y => $xValues) {

								foreach ($xValues as $x=>$value) {
									?>
									<th class="cb-matrix-column">
										<i class="dragtable-drag-handle cb-matrix-column-sort fa fa-bars"></i>
										<?php if ($this->columnType == 'question' && $this->columnUsesAnswers) {?>
											<?php echo KenedoHtml::getSelectField('option-picker', $this->columnAnswers, $x, NULL, false, 'no-chosen');?>
										<?php } elseif($this->columnType == 'none') { ?>
											<input class="cb-matrix-input" type="hidden" value="0" />
										<?php } else { ?>
											<input class="cb-matrix-input" type="text" inputmode="decimal" value="<?php echo hsc($this->formatMatrixNumber($x));?>" />
										<?php } ?>
										<span class="trigger-remove fa fa-times"></span>
									</th>
									<?php
								}
								break;
							}
							?>
						</tr>
					</thead>
					<?php foreach ($this->matrixValues as $y=>$xValues) { ?>
						<tr>
							<th class="cb-matrix-row">
								<i class="cb-matrix-row-sort fa fa-bars"></i>
								<?php if ($this->rowType == 'question' && $this->rowUsesAnswers) {?>
									<?php echo KenedoHtml::getSelectField('option-picker', $this->rowAnswers, $y, NULL, false, 'no-chosen');?>
								<?php } elseif($this->rowType == 'none') { ?>
									<input class="cb-matrix-input" type="hidden" value="0" />
								<?php } else { ?>
									<input class="cb-matrix-input" type="text" inputmode="decimal" value="<?php echo hsc($this->formatMatrixNumber($y));?>" />
								<?php } ?>
								<span class="trigger-remove fa fa-times"></span>
							</th>
							<?php foreach ($xValues as $x=>$value) { ?>
								<?php
								// An empty cell stays empty (stored values are always numbers - only a fresh grid has them).
								// Shown in the admin's notation; the script converts it back to a plain number on save.
								$value = ($value === '') ? '' : $this->formatMatrixNumber($value);
								?>
								<td><input class="cb-matrix-price" type="text" inputmode="decimal" value="<?php echo hsc($value);?>" placeholder="–" title="" /></td>
							<?php } ?>
						</tr>
					<?php } ?>

				</table>
			</div>

			<div class="cb-matrix-add-column-cell">
				<button type="button" class="btn btn-sm btn-outline-secondary trigger-add-column" style="display:<?php echo ($this->isNew == true || $this->columnType != 'none') ? 'inline-block':'none';?>" title="<?php echo KText::_('Add a column');?>" aria-label="<?php echo KText::_('Add a column');?>"><i class="fa fa-plus" aria-hidden="true"></i></button>
			</div>

			<div class="cb-matrix-add-row-cell">
				<button type="button" class="btn btn-sm btn-outline-secondary trigger-add-row" style="display:<?php echo ($this->isNew == true || $this->rowType != 'none') ? 'inline-block':'none';?>" title="<?php echo KText::_('Add a row');?>" aria-label="<?php echo KText::_('Add a row');?>"><i class="fa fa-plus" aria-hidden="true"></i></button>
			</div>

		</div>

		<div class="cb-matrix-legend">
			<span class="cb-matrix-legend-item"><span class="cb-matrix-legend-swatch" aria-hidden="true"></span><?php echo hsc($emptyText);?></span>
			<span class="cb-matrix-legend-item"><i class="fa fa-keyboard" aria-hidden="true"></i><?php echo KText::_('CALCMATRIX_KEYBOARD_HINT', 'Arrow keys and Enter move between cells. Cells copied from a spreadsheet can be pasted into any cell.');?></span>
		</div>

		<input type="hidden" id="matrix" name="matrix" value="" />

		<?php
		// The import dialog. A template, not markup in the form: on opening, the script moves a copy into
		// the page's modal container, so its fields are never posted with the calculation form and a
		// reloaded subview does not leave a second dialog behind.
		?>
		<template class="cb-matrix-import-template">
			<div class="modal cb-modal cb-matrix-import-modal" tabindex="-1" role="dialog" aria-labelledby="cb-matrix-import-title" data-texts="<?php echo hsc(json_encode($this->getImportTexts()));?>">
				<div class="modal-dialog modal-lg modal-dialog-scrollable" role="document">
					<div class="modal-content">
						<div class="modal-header">
							<h2 class="modal-title h5" id="cb-matrix-import-title"><?php echo KText::_('Import from a spreadsheet');?></h2>
							<button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="<?php echo KText::_('Close');?>"></button>
						</div>
						<div class="modal-body">
							<p class="cb-matrix-import-intro"><?php echo KText::_('CALCMATRIX_IMPORT_INTRO', 'Copy the cells in your spreadsheet and paste them below - or read an Excel file.');?></p>
							<ul class="cb-matrix-import-layout">
								<li class="cb-matrix-import-layout-row"></li>
								<li class="cb-matrix-import-layout-column"></li>
								<li><?php echo KText::_('CALCMATRIX_IMPORT_NUMBERS_DETECTED', 'Numbers may have a decimal point or a decimal comma - 1,234.50 or 1.234,50 - which one is worked out from your numbers. Where a number could be read either way, the preview says how it was read. Currency signs are left out.');?></li>
							</ul>

							<label class="form-label" for="cb-matrix-import-text"><?php echo KText::_('CALCMATRIX_IMPORT_PASTE_LABEL', 'Cells from your spreadsheet');?></label>
							<textarea id="cb-matrix-import-text" class="form-control cb-matrix-import-text" rows="5" spellcheck="false" placeholder="<?php echo hsc(KText::_('CALCMATRIX_IMPORT_PASTE_PLACEHOLDER', 'Paste here'));?>"></textarea>

							<div class="cb-matrix-import-file">
								<button type="button" class="btn btn-sm btn-outline-secondary cb-matrix-import-file-button">
									<span class="spinner-border spinner-border-sm d-none" aria-hidden="true"></span>
									<i class="fa fa-file-excel" aria-hidden="true"></i>
									<span class="cb-matrix-import-file-label"><?php echo KText::_('CALCMATRIX_IMPORT_FILE_BUTTON', 'Read an Excel file…');?></span>
									<span class="cb-matrix-import-file-busy d-none"><?php echo KText::_('CALCMATRIX_IMPORT_READING', 'Reading the file…');?></span>
								</button>
								<span class="form-text"><?php echo KText::_('CALCMATRIX_IMPORT_FILE_HINT', '.xls or .xlsx - the first sheet is read.');?></span>
								<input type="file" class="cb-matrix-upload-input d-none" accept=".xls,.xlsx" />
							</div>

							<div class="cb-matrix-import-preview-box">
								<h3 class="h6"><?php echo KText::_('CALCMATRIX_IMPORT_PREVIEW', 'Preview');?></h3>
								<div class="cb-matrix-import-notation d-none">
									<span class="form-label" id="cb-matrix-import-notation-label"><?php echo KText::_('CALCMATRIX_IMPORT_NOTATION_LABEL', 'Numbers use');?></span>
									<div class="btn-group btn-group-sm" role="group" aria-labelledby="cb-matrix-import-notation-label">
										<button type="button" class="btn btn-outline-secondary cb-matrix-import-notation-button" data-notation="point" aria-pressed="false"><?php echo KText::_('CALCMATRIX_IMPORT_DECIMAL_POINT', 'A decimal point');?> <span class="cb-matrix-import-notation-example">1,234.50</span></button>
										<button type="button" class="btn btn-outline-secondary cb-matrix-import-notation-button" data-notation="comma" aria-pressed="false"><?php echo KText::_('CALCMATRIX_IMPORT_DECIMAL_COMMA', 'A decimal comma');?> <span class="cb-matrix-import-notation-example">1.234,50</span></button>
									</div>
									<span class="form-text cb-matrix-import-notation-state"></span>
								</div>
								<div class="cb-matrix-import-message" role="status" aria-live="polite"></div>
								<div class="cb-matrix-import-preview"></div>
								<p class="cb-matrix-import-placeholder form-text"><?php echo KText::_('CALCMATRIX_IMPORT_NOTHING_YET', 'The preview appears as soon as there is something to import.');?></p>
							</div>
						</div>
						<div class="modal-footer">
							<button type="button" class="btn btn-secondary" data-bs-dismiss="modal"><?php echo KText::_('Cancel');?></button>
							<button type="button" class="btn btn-primary cb-matrix-import-confirm" disabled>
								<span class="spinner-border spinner-border-sm d-none" aria-hidden="true"></span>
								<?php echo KText::_('CALCMATRIX_IMPORT_CONFIRM', 'Import');?>
							</button>
						</div>
					</div>
				</div>
			</div>
		</template>

	</div>
	</div>

	<div class="cb-fields">

		<?php
		foreach($this->properties as $property) {
			echo $property->getPropertyFormOutput($this->record);
		}
		?>

	</div>
</div>
