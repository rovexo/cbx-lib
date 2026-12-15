/**
 * The calculation matrix editor (views/admincalcmatrix): the axis pickers, the grid, its keyboard and
 * paste handling, and the 'Import from spreadsheet' dialog.
 *
 * Bootstrap is the injected AMD module (never window.bootstrap) and its events are native ones
 * (addEventListener). 'bootstrap' stands before the plugins in the dependency list on purpose: the
 * plugins export nothing, and a parameter after them would receive the wrong module.
 *
 * @module configbox/calcmatrix
 */
define(['cbj', 'kenedo', 'configbox/server', 'bootstrap', 'cbj.ui', 'cbj.dragtable'], function(cbj, kenedo, server, bootstrap) {
	"use strict";

	/**
	 * @exports configbox/calcmatrix
	 */
	const module = {

		/**
		 * The matrix view the open import dialog belongs to
		 * @type {jQuery|null}
		 */
		importView: null,

		/**
		 * What the dialog would import right now - see analyseRows()
		 * @type {Object|null}
		 */
		importAnalysis: null,

		/**
		 * @type {number|null}
		 */
		importTimer: null,

		initMatrixViewEach: function() {

			// Go through each matrix view that wasn't done yet
			cbj('.view-admincalcmatrix:not(.each-processing-done)').each(function() {

				const view = cbj(this);

				// Make columns sortable (using dragtable)
				view.find('.cb-matrix-table').dragtable({
					items: '.cb-matrix-column .cb-matrix-column-sort',
					boundary: ':not(.cb-matrix-column)'
				});

				// Make rows sortable (using jQueryUI sortable)
				view.find('.cb-matrix-table tbody').sortable({
					appendTo	: 'parent',
					items		: 'tr:not(.cb-matrix-column-header)',
					helper		: 'clone',
					handle		: '.cb-matrix-row-sort',
					placeholder	: 'ui-state-highlight',
					axis		: 'y',
					start		: function(event, ui) {
						cbj(ui.helper).find('td').each(function(){
							const index = cbj(this).index();
							const width = cbj(this).closest('.cb-matrix-table').find('.cb-matrix-column-header th').eq(index).outerWidth();
							cbj(this).outerWidth(width);
						});
					}
				});

				module.refreshAxisSettings();

				// Mark the view to avoid multiple processing (for edge-cases)
				view.addClass('each-processing-done');

			});

		},

		initMatrixViewOnce: function() {

			// The toolbar toggle shows the drag handles and the remove icons
			cbj(document).on('click', '.view-admincalcmatrix .cb-matrix-toggle-tools', module.onShowMatrixTools);

			// The import dialog
			cbj(document).on('click', '.view-admincalcmatrix .cb-matrix-import-button', module.onOpenImport);
			cbj(document).on('input', '.cb-matrix-import-modal .cb-matrix-import-text', module.onImportTextChanged);
			cbj(document).on('click', '.cb-matrix-import-modal .cb-matrix-import-file-button', module.onShowFileBrowser);
			cbj(document).on('change', '.cb-matrix-import-modal .cb-matrix-upload-input', module.onUploadSpreadsheet);
			cbj(document).on('click', '.cb-matrix-import-modal .cb-matrix-import-confirm', module.onConfirmImport);
			cbj(document).on('click', '.cb-matrix-import-modal .cb-matrix-import-notation-button', module.onImportNotationChanged);

			// The grid: keyboard moves, pasting a block, the row and column being edited
			cbj(document).on('keydown', '.view-admincalcmatrix .cb-matrix-table input[type=text], .view-admincalcmatrix .cb-matrix-table select', module.onGridKeydown);
			cbj(document).on('paste', '.view-admincalcmatrix .cb-matrix-table input[type=text]', module.onGridPaste);
			cbj(document).on('focusin', '.view-admincalcmatrix .cb-matrix-table th, .view-admincalcmatrix .cb-matrix-table td', function() {
				module.markCross(cbj(this), 'cb-matrix-cross');
			});
			cbj(document).on('focusout', '.view-admincalcmatrix .cb-matrix-table', function() {
				cbj(this).find('.cb-matrix-cross').removeClass('cb-matrix-cross');
			});
			cbj(document).on('mouseover', '.view-admincalcmatrix .cb-matrix-table th, .view-admincalcmatrix .cb-matrix-table td', function() {
				module.markCross(cbj(this), 'cb-matrix-hover');
			});
			cbj(document).on('mouseleave', '.view-admincalcmatrix .cb-matrix-table', function() {
				cbj(this).find('.cb-matrix-hover').removeClass('cb-matrix-hover');
			});
			// A value typed into an empty cell or emptied again: the hatching follows the placeholder. A
			// number the admin types over is theirs - no longer a mark to check.
			cbj(document).on('input', '.view-admincalcmatrix .cb-matrix-table input[type=text]', function() {
				module.clearCheck(cbj(this).removeClass('invalid'));
			});

			// Tab clicks in the axis picker popup
			cbj(document).on('click', '.cb-matrix-axis-picker .cb-matrix-tab', module.onAxisPickerTabClick);

			// Handlers for picking a question or calculation in the axis parameter picker
			cbj(document).on('change', '.cb-matrix-axis-picker .cb-matrix-question-picker', module.onQuestionPicked);
			cbj(document).on('change', '.cb-matrix-axis-picker .cb-matrix-calculation-picker', module.onCalculationPicked);

			// In the axis parameter picker you can disable an axis completely
			cbj(document).on('click', '.cb-matrix-axis-picker .trigger-disable-axis', module.onDisableAxis);

			// The lookup mode and the rounding decide what the hints next to the axes say
			cbj(document).on('change', '.view-admincalcmatrix #lookup_value', module.refreshAxisSettings);
			cbj(document).on('input change', '.view-admincalcmatrix #round', module.refreshAxisSettings);

			// Add a row in the matrix
			cbj(document).on('click', '.view-admincalcmatrix .trigger-add-row', module.addRow);

			// Add a column in the matrix
			cbj(document).on('click', '.view-admincalcmatrix .trigger-add-column', module.addColumn);

			// Removing a row or a column in the matrix
			cbj(document).on('click', '.view-admincalcmatrix .trigger-remove', module.onColumnOrRowRemove);

		},

		onShowMatrixTools: function() {
			const button = cbj(this);
			const on = button.attr('aria-pressed') !== 'true';
			button.attr('aria-pressed', on ? 'true' : 'false').toggleClass('active', on);
			button.closest('.cb-matrix-area').toggleClass('show-matrix-tools', on);
		},

		onAxisPickerTabClick: function() {
			cbj(this).addClass('cb-matrix-tab--open').removeClass('cb-matrix-tab--closed')
				.siblings('.cb-matrix-tab').removeClass('cb-matrix-tab--open').addClass('cb-matrix-tab--closed');
			const id = cbj(this).attr('id').replace('tab-', '');
			cbj(this).closest('.cb-matrix-axis-picker').find('#pane-' + id).addClass('cb-matrix-pane--open').siblings().removeClass('cb-matrix-pane--open');
		},

		/**
		 * Makes an axis picker open next time on what was just chosen in it.
		 *
		 * The picker on screen is a copy: Kenedo builds a popup from a hidden original every time it
		 * opens and throws the copy away when it closes. So a choice made in the copy is written back
		 * into the original - as markup (the selected attribute, the tab classes), because that is what
		 * the next copy starts from; a property set on the original would not come along.
		 *
		 * @param {jQuery} control anything inside the open axis picker
		 */
		rememberPickerState: function(control) {

			const popup = control.closest('.kenedo-popup');

			if (popup.length === 0) {
				return;
			}

			const original = cbj('#' + popup.attr('id').replace('kenedo-popup-', 'kenedo-popup-original-'));

			popup.find('select').each(function(index) {

				const value = this.value;

				original.find('select').eq(index).find('option').each(function() {
					if (this.value === value) {
						this.setAttribute('selected', 'selected');
					}
					else {
						this.removeAttribute('selected');
					}
				});

			});

			popup.find('.cb-matrix-tab, .cb-matrix-pane').each(function(index) {
				original.find('.cb-matrix-tab, .cb-matrix-pane').eq(index).attr('class', this.className);
			});

		},

		onColumnOrRowRemove: function() {
			if (cbj(this).closest('.cb-matrix-column').length) {

				const num = cbj(this).closest('th').index();

				cbj('.cb-matrix-table tr').each(function(){
					cbj(this).find('th:nth-child(' + (num + 1) + ')').remove();
					cbj(this).find('td:nth-child(' + (num + 1) + ')').remove();
				});

			}
			else {
				cbj(this).closest('tr').remove();
			}
		},

		/**
		 * What an axis is keyed on, read off the form as it stands (the axis can be re-picked without a
		 * reload): 'answers' (answer ids), 'value' (an entry or a calculation's result) or 'none'.
		 *
		 * @param {jQuery} view
		 * @param {string} axis row|column
		 * @returns {string}
		 */
		getAxisKind: function(view, axis) {

			const type = cbj('#' + axis + '_type').val();

			if (type === 'calculation') {
				return 'value';
			}

			if (type === 'question') {
				const selector = (axis === 'row') ? '.cb-matrix-row' : '.cb-matrix-column';
				return (view.find('.cb-matrix-table ' + selector + ' select').length) ? 'answers' : 'value';
			}

			return 'none';
		},

		/**
		 * Re-decides whether the interval settings (lookup value, rounding) apply, and what the hints at
		 * the axes say, and stores the answers on the view wrapper for the stylesheet to act on.
		 *
		 * The settings only apply when an axis is a value on a scale - a question the customer types a
		 * number into, or a calculation's result. An axis made of answer ids has no value between two
		 * coordinates, so there is nothing to look up or round, and offering the settings there only
		 * invites nonsense.
		 *
		 * Kept in JS as well as in PHP because the axis can be re-picked without a reload, and the axis
		 * pickers below are the only place that knows it changed.
		 */
		refreshAxisSettings: function() {

			const view = cbj('.view-admincalcmatrix');

			if (view.length === 0) {
				return;
			}

			// Rounding is only read when the lookup is 'exact' (0) - with next higher/lower the engine
			// moves to a neighbouring coordinate instead, and the rounding never gets a say. Published
			// alongside the axis answer so the stylesheet can hide the field rather than let an admin
			// set a number that does nothing.
			if (cbj('#lookup_value').length) {
				view.attr('data-lookup-mode', cbj('#lookup_value').val() ?? '');
			}

			const roundField = cbj('#round');
			if (roundField.length) {
				const round = parseFloat(String(roundField.val() ?? '').replace(',', '.'));
				view.attr('data-round', (round > 0) ? '1' : '0');
				view.find('.cb-matrix-round-value').text((round > 0) ? String(roundField.val()).trim() : '');
			}

			// Which questions can carry which kind of axis - published by the view, keyed by question id
			const kinds = view.data('question-axis-kinds') || {};

			const usesValueAxis = ['row', 'column'].some(function(axis) {

				const type = cbj('#' + axis + '_type').val();

				if (type === 'calculation') {
					return true;
				}

				if (type === 'question') {
					return kinds[cbj('#' + axis + '_question_id').val()] === 'value';
				}

				return false;

			});

			view.attr('data-uses-value-axis', usesValueAxis ? '1' : '0');
			view.attr('data-row-kind', module.getAxisKind(view, 'row'));
			view.attr('data-column-kind', module.getAxisKind(view, 'column'));

		},

		/**
		 * A question's title as the axis label shows it: with its unit in brackets, if it has one
		 * @param {string|number} questionId
		 * @param {string} title
		 * @returns {string}
		 */
		getAxisTitle: function(questionId, title) {
			const units = cbj('.view-admincalcmatrix').data('question-units') || {};
			return (units[questionId]) ? title + ' (' + units[questionId] + ')' : title;
		},

		onCalculationPicked: function() {

			const calculationId = cbj(this).val();
			const title = cbj(this).find('option[value=' + calculationId + ']').text();
			const picker = cbj(this);

			// First we need to figure out if we deal with the input for rows or columns
			// The picker is either within a div of class .cb-matrix-column-picker or .cb-matrix-row-picker
			const axis = (picker.closest('.cb-matrix-column-picker').length === 0) ? 'row' : 'column';

			// There are hidden Kenedo props in the form where we store the type and ID of question or calculation
			// We set them now so they get stored once the user clicks on 'store'
			if (axis === 'column') {
				cbj('#column_type').val('calculation');
				cbj('#column_question_id').val('0').trigger('chosen:updated').trigger('change');
				cbj('#column_calc_id').val(calculationId).trigger('chosen:updated').trigger('change');

				cbj('.trigger-add-column').show();
			}
			else {
				cbj('#row_type').val('calculation');
				cbj('#row_question_id').val('0').trigger('chosen:updated').trigger('change');
				cbj('#row_calc_id').val(calculationId).trigger('chosen:updated').trigger('change');

				cbj('.trigger-add-row').show();
			}

			// Hide the label for questions and set the title of the calculation in the axis label
			const cell = cbj((axis === 'column') ? '.cb-matrix-column-cell' : '.cb-matrix-row-cell');
			cell.find('.cb-matrix-axis-label').hide();
			cell.find('.cb-matrix-label-calculation').show().find('.cb-matrix-param-title').text(title);

			// Prepare the HTML that goes in each input cell
			let inputHtml = '<i class="dragtable-drag-handle cb-matrix-row-sort fa fa-bars"></i>';
			inputHtml += '<input class="cb-matrix-input" type="text" inputmode="decimal" value="" />';
			inputHtml += '<span class="trigger-remove fa fa-times"></span>';

			// Prepare a selector to get all row or column parameter cells
			const inputTargetSelector = (axis === 'row') ? '.cb-matrix-row' : '.cb-matrix-column';

			// Fill each parameter cell (if they're not text already to preserve data entered already)
			cbj(inputTargetSelector).each(function() {
				if (cbj(this).find('input[type=text]').length === 0) {
					cbj(this).html(inputHtml);
				}
			});

			module.refreshAxisSettings();

			// The axis is a calculation now, so the question picker of this popup has nothing chosen.
			// The popup stays open: it shows what was picked, and closes on a click outside or Escape.
			picker.closest('.cb-matrix-axis-picker').find('.cb-matrix-question-picker').val('0');
			module.rememberPickerState(picker);

		},

		onQuestionPicked: function() {

			const questionId = cbj(this).val();
			const picker = cbj(this);

			// For questions as axis parameter, we need to get additional info about the question from the server
			server.makeRequest('ajaxapi', 'getAnswerDropdownData', {question_id: questionId})

				.done(function(answers) {

					// First we need to figure out if we deal with the input for rows or columns
					// The picker is either within a div of class .cb-matrix-column-picker or .cb-matrix-row-picker
					const axis = (picker.closest('.cb-matrix-column-picker').length === 0) ? 'row' : 'column';

					// There are hidden Kenedo props in the form where we store the type and ID of question or calculation
					// We set them now so they get stored once the user clicks on 'store'
					if (axis === 'column') {
						cbj('#column_type').val('question');
						cbj('#column_calc_id').val('0').trigger('chosen:updated').trigger('change');
						cbj('#column_question_id').val(questionId).trigger('chosen:updated').trigger('change');

						cbj('.trigger-add-column').show();
					}
					else {
						cbj('#row_type').val('question');
						cbj('#row_calc_id').val('0').trigger('chosen:updated').trigger('change');
						cbj('#row_question_id').val(questionId).trigger('chosen:updated').trigger('change');

						cbj('.trigger-add-row').show();
					}

					// Get the selected question's id and title
					const questionTitle = module.getAxisTitle(questionId, picker.find('option[value=' + questionId + ']').text());

					const cell = cbj((axis === 'column') ? '.cb-matrix-column-cell' : '.cb-matrix-row-cell');
					cell.find('.cb-matrix-axis-label').hide();

					// Add drag table handle, later the right label gets unhidden
					let inputHtml = (axis === 'column') ?
						'<i class="dragtable-drag-handle cb-matrix-column-sort fa fa-bars"></i>' :
						'<i class="dragtable-drag-handle cb-matrix-row-sort fa fa-bars"></i>';

					// See how many dropdown answers we get (1 means no answers, there'll be just the 'no selection' item
					const answerCount = Object.keys(answers || {}).length;

					// If the question we use has answers, we add dropdowns
					if (answerCount > 1) {

						cell.find('.cb-matrix-label-answers').show().find('.cb-matrix-param-title').text(questionTitle);

						const select = cbj('<select></select>');
						cbj.each(answers, function(id, title) {
							cbj('<option></option>').attr('value', id).text(title).appendTo(select);
						});
						inputHtml += select.prop('outerHTML');

					}
					// If the question we use has no answers, we add textboxes
					else {
						cell.find('.cb-matrix-label-textfield').show().find('.cb-matrix-param-title').text(questionTitle);
						inputHtml += '<input class="cb-matrix-input" type="text" inputmode="decimal" value="" />';
					}

					// In any case, add the removal trigger HTML
					inputHtml += '<span class="trigger-remove fa fa-times"></span>';

					// The answers to preselect, one per row or column - never the 'No selection' item
					// (id 0), which used to take the first column of every new grid.
					const answerIds = Object.keys(answers || {}).filter((id) => id !== '0');

					const inputTargetSelector = (axis === 'row') ? '.cb-matrix-row' : '.cb-matrix-column';

					// A grid nobody has typed a price into yet gets one row or column per answer: no
					// leftover columns that would have to read 'No selection', none missing.
					if (answerCount > 1 && module.gridIsEmpty()) {
						while (cbj(inputTargetSelector).length < answerIds.length) {
							if (axis === 'row') {
								module.addRow();
							}
							else {
								module.addColumn();
							}
						}
						while (cbj(inputTargetSelector).length > answerIds.length && cbj(inputTargetSelector).length > 1) {
							cbj(inputTargetSelector).last().find('.trigger-remove').each(module.onColumnOrRowRemove);
						}
					}

					// Index of the answer the next axis cell preselects
					let nthAnswer = 0;

					// Insert the inputs for axis parameters one by one
					cbj(inputTargetSelector).each(function(){

						// Replace the parameter input (if we do dropdowns in any case, if textbox only if there are dropdowns currently)
						if (answerCount > 1) {
							cbj(this).html(inputHtml);
						}
						else {
							if (cbj(this).find('input[type=text]').length === 0) {
								cbj(this).html(inputHtml);
							}
						}

						// If we added a dropdown, then preselect 'the next one'
						if (cbj(this).find('select').length !== 0 && nthAnswer < answerIds.length) {
							cbj(this).find('select').val(answerIds[nthAnswer]);
							nthAnswer++;
						}

					});

					module.refreshAxisSettings();

					// The axis is a question now, so the calculation picker of this popup has nothing
					// chosen. The popup stays open: it shows what was picked, and closes on a click
					// outside or Escape.
					picker.closest('.cb-matrix-axis-picker').find('.cb-matrix-calculation-picker').val('0');
					module.rememberPickerState(picker);

				});
		},

		/**
		 * Whether no cell of the grid holds a price yet (a new matrix, or one emptied out).
		 *
		 * @returns {boolean}
		 */
		gridIsEmpty: function() {
			return cbj('.cb-matrix-table .cb-matrix-price').toArray().every((input) => String(input.value).trim() === '');
		},

		addRow: function() {
			const row = cbj('.cb-matrix-table tr:last').clone();
			row.find('.cb-matrix-cross, .cb-matrix-hover, .flash').removeClass('cb-matrix-cross cb-matrix-hover flash');
			row.appendTo('.cb-matrix-table');
			cbj('.cb-matrix-table tr:last input[type=text]').val('').removeClass('invalid');
		},

		addColumn: function() {
			cbj('.cb-matrix-table thead tr:first-child').first().find('th').last().clone().removeClass('cb-matrix-cross cb-matrix-hover flash')
				.appendTo( cbj('.cb-matrix-table thead tr').first() ).find('input[type=text]').val('');

			cbj('.cb-matrix-table tbody tr').each(function(){
				cbj(this).find('td').last().clone().removeClass('cb-matrix-cross cb-matrix-hover flash')
					.appendTo(cbj(this)).find('input').val('').removeClass('invalid');
			});
		},

		onDisableAxis: function() {

			const picker = cbj(this);

			// First we need to figure out if we deal with the input for rows or columns
			// The picker is either within a div of class .cb-matrix-column-picker or .cb-matrix-row-picker
			const axis = (picker.closest('.cb-matrix-column-picker').length === 0) ? 'row' : 'column';

			// There are hidden Kenedo props in the form where we store the type and ID of question or calculation
			// We set them now so they get stored once the user clicks on 'store'
			if (axis === 'column') {
				cbj('#column_type').val('none');
				cbj('#column_calc_id').val('0').trigger('chosen:updated').trigger('change');
				cbj('#column_question_id').val('0').trigger('chosen:updated').trigger('change');

				cbj('.cb-matrix-column-cell .cb-matrix-label-none').show().siblings('.cb-matrix-axis-label').hide();
			}
			else {
				cbj('#row_type').val('none');
				cbj('#row_calc_id').val('0').trigger('chosen:updated').trigger('change');
				cbj('#row_question_id').val('0').trigger('chosen:updated').trigger('change');

				cbj('.cb-matrix-row-cell .cb-matrix-label-none').show().siblings('.cb-matrix-axis-label').hide();
			}

			// Remove excess rows or columns
			if (axis === 'column') {
				cbj('.cb-matrix-table td, .cb-matrix-table th').each(function(){
					if (cbj(this).index() > 1) {
						cbj(this).remove();
					}
				});
			}
			else {
				cbj('.cb-matrix-table tbody tr').each(function(){
					if (cbj(this).index() > 0) {
						cbj(this).remove();
					}
				});
			}

			// Make the input control empty
			if (axis === 'column') {
				cbj('.cb-matrix-column').html('<input class="cb-matrix-input" type="hidden" value="0" />');
				cbj('.trigger-add-column').hide();
			}
			else {
				cbj('.cb-matrix-row').html('<input class="cb-matrix-input" type="hidden" value="0" />');
				cbj('.trigger-add-row').hide();
			}

			module.refreshAxisSettings();

			// An ignored axis has neither a question nor a calculation
			picker.closest('.cb-matrix-axis-picker').find('select').val('0');
			module.rememberPickerState(picker);

		},

		// ---------------------------------------------------------------------------------------------
		// The grid: highlighting, keyboard, paste
		// ---------------------------------------------------------------------------------------------

		/**
		 * Lights up the row and the column of a cell, header cells included.
		 * @param {jQuery} cell th or td of the matrix table
		 * @param {string} className cb-matrix-cross (focus) or cb-matrix-hover (pointer)
		 */
		markCross: function(cell, className) {

			const table = cell.closest('.cb-matrix-table');
			const index = cell.index();

			table.find('.' + className).removeClass(className);

			// The corner belongs to neither
			if (index === 0 && cell.closest('thead').length) {
				return;
			}

			cell.closest('tr').children().addClass(className);

			if (index > 0) {
				table.find('tr').each(function() {
					cbj(this.children[index]).addClass(className);
				});
			}

		},

		/**
		 * The grid as a coordinate system: row 0 is the column headers, column 0 the row headers.
		 * @param {jQuery} table
		 * @param {number} row
		 * @param {number} column
		 * @returns {jQuery} the cell's text input or select (empty when there is none)
		 */
		getControlAt: function(table, row, column) {

			const tr = (row === 0) ? table.find('thead tr').first() : table.find('tbody tr').eq(row - 1);

			if (row < 0 || column < 0 || tr.length === 0) {
				return cbj();
			}

			const cell = tr.children().eq(column);

			return cell.find('input[type=text], select').first();
		},

		/**
		 * @param {jQuery} control
		 * @returns {{row: number, column: number}}
		 */
		getPositionOf: function(control) {
			const cell = control.closest('th, td');
			const inHead = cell.closest('thead').length > 0;
			return {
				row: inHead ? 0 : cell.closest('tr').index() + 1,
				column: cell.index()
			};
		},

		/**
		 * Spreadsheet keys: arrows move between cells (left and right only once the caret is at the
		 * edge of what is typed, so they still work for editing), Enter goes down and Shift+Enter up.
		 * Up and down are left alone on answer drop-downs - they change the answer there.
		 */
		onGridKeydown: function(event) {

			const control = cbj(this);
			const isSelect = this.tagName === 'SELECT';
			let rowStep = 0;
			let columnStep = 0;

			if (event.altKey || event.ctrlKey || event.metaKey) {
				return;
			}

			const length = isSelect ? 0 : this.value.length;
			const start = isSelect ? 0 : this.selectionStart;
			const end = isSelect ? 0 : this.selectionEnd;
			const allSelected = !isSelect && start === 0 && end === length;

			switch (event.key) {
				case 'Enter':
					rowStep = event.shiftKey ? -1 : 1;
					break;
				case 'ArrowDown':
					if (isSelect) return;
					rowStep = 1;
					break;
				case 'ArrowUp':
					if (isSelect) return;
					rowStep = -1;
					break;
				case 'ArrowLeft':
					if (!isSelect && !allSelected && !(start === 0 && end === 0)) return;
					columnStep = -1;
					break;
				case 'ArrowRight':
					if (!isSelect && !allSelected && !(start === length && end === length)) return;
					columnStep = 1;
					break;
				default:
					return;
			}

			// Enter must never reach the form - it would submit it
			event.preventDefault();

			const table = control.closest('.cb-matrix-table');
			const position = module.getPositionOf(control);
			let row = position.row + rowStep;
			let column = position.column + columnStep;
			let target = module.getControlAt(table, row, column);

			// Hidden header inputs (an ignored axis) are no stop: step over them once
			if (target.length === 0 && (row === 0 || column === 0)) {
				row += rowStep;
				column += columnStep;
				target = module.getControlAt(table, row, column);
			}

			if (target.length) {
				target.trigger('focus');
				if (target.is('input')) {
					target[0].select();
				}
			}

		},

		/**
		 * A block of cells pasted into a cell (tabs or line breaks in the clipboard) fills the grid from
		 * that cell on - to the right and down, adding rows and columns where it runs over. A single
		 * value is left to the browser.
		 *
		 * The block's numbers may be in either notation: each column is read with the decimal mark its
		 * numbers show (else the block's, else the admin's language - see chooseNotation()), and they
		 * land in the grid in the admin's notation. A number read on a guess is marked to check.
		 */
		onGridPaste: function(event) {

			const clipboard = event.originalEvent?.clipboardData;
			const text = clipboard ? clipboard.getData('text/plain') : '';

			if (!/[\t\n\r;]/.test(text.replace(/[\r\n]+$/, ''))) {
				return;
			}

			event.preventDefault();

			const control = cbj(this);
			const view = control.closest('.view-admincalcmatrix');
			const table = control.closest('.cb-matrix-table');
			const rows = module.parseText(text);
			const start = module.getPositionOf(control);
			const rowKind = module.getAxisKind(view, 'row');
			const columnKind = module.getAxisKind(view, 'column');

			const neededRows = start.row + rows.length - 1;
			const neededColumns = start.column + Math.max(...rows.map((cells) => cells.length)) - 1;

			// Grow where the axis allows it - an ignored axis keeps its single row or column
			while (rowKind !== 'none' && table.find('tbody tr').length < neededRows) {
				module.addRow();
			}
			while (columnKind !== 'none' && table.find('thead th').length - 1 < neededColumns) {
				module.addColumn();
			}

			const touched = [];

			// The decimal mark of each pasted column
			const blockNotation = module.detectNotation(rows.flat());
			const width = Math.max(...rows.map((cells) => cells.length));
			const columnReadings = [];
			for (let j = 0; j < width; j++) {
				columnReadings.push(module.chooseNotation(rows.map((cells) => cells[j] ?? ''), blockNotation));
			}

			rows.forEach(function(cells, i) {
				cells.forEach(function(text, j) {

					const target = module.getControlAt(table, start.row + i, start.column + j);

					if (target.length === 0) {
						return;
					}

					module.setControlValue(target, text, columnReadings[j]);
					touched.push(target.closest('th, td'));

				});
			});

			module.flash(cbj(touched.map((cell) => cell[0])));

		},

		/**
		 * Writes a pasted text into a grid control: a number, read with the column's decimal mark and
		 * written in the admin's notation; the matching answer for an answer drop-down. What does not
		 * read as a number stays as typed and is marked, so the admin sees it before saving; a number
		 * read on a guess (1,960 in a column that does not show its decimal mark) is marked to check.
		 *
		 * @param {jQuery} control
		 * @param {string} text
		 * @param {{notation: string, guessed: boolean}} reading see chooseNotation()
		 */
		setControlValue: function(control, text, reading) {

			if (control.is('select')) {
				const id = module.findAnswer(module.getAnswers(control), text);
				if (id !== null) {
					control.val(id);
				}
				return;
			}

			const number = module.readNumber(text, reading.notation);

			module.clearCheck(control.removeClass('invalid'));

			if (number.empty) {
				control.val('');
			}
			else if (number.ok) {
				control.val(module.formatCellValue(number.value));
				if (number.conflict || (number.ambiguous && reading.guessed)) {
					const message = control.closest('.cb-matrix-table').attr('data-read-as') || '%s';
					control.addClass('cb-matrix-check').attr('title', module.format(message, module.formatPlain(number.value)));
				}
			}
			else {
				control.val(String(text).trim()).addClass('invalid');
			}

		},

		/**
		 * Takes the 'check this number' mark off a grid control
		 * @param {jQuery} control
		 * @returns {jQuery}
		 */
		clearCheck: function(control) {
			if (control.hasClass('cb-matrix-check')) {
				control.removeClass('cb-matrix-check').attr('title', '');
			}
			return control;
		},

		/**
		 * @param {jQuery} cells
		 */
		flash: function(cells) {
			cells.removeClass('flash');
			window.setTimeout(function() {
				cells.addClass('flash');
			}, 30);
			window.setTimeout(function() {
				cells.removeClass('flash');
			}, 1600);
		},

		// ---------------------------------------------------------------------------------------------
		// Reading spreadsheet text and numbers
		// ---------------------------------------------------------------------------------------------

		/**
		 * Cells copied from Excel, LibreOffice, Numbers or Google Sheets arrive as tab-separated lines; a
		 * CSV export from a German Excel separates with semicolons. Quotes around a cell are dropped.
		 *
		 * @param {string} text
		 * @returns {string[][]}
		 */
		parseText: function(text) {

			const lines = String(text).replace(/\r\n?/g, '\n').replace(/\n+$/, '').split('\n');
			const separator = (text.indexOf('\t') !== -1) ? '\t' : ((text.indexOf(';') !== -1) ? ';' : '\t');

			return lines
				.filter((line, index) => line.trim() !== '' || index === 0)
				.map((line) => line.split(separator).map((cell) => cell.trim().replace(/^"(.*)"$/, '$1').trim()));

		},

		/**
		 * The decimal mark of the admin's language: 'point' (1,234.5) or 'comma' (1.234,5). The grid
		 * shows and takes numbers that way; what is stored is always plain (1234.5).
		 * @returns {string}
		 */
		getLocaleNotation: function() {
			return (server.config.decimalSymbol === ',') ? 'comma' : 'point';
		},

		/**
		 * A number's text without what is never part of the number: spaces (also the no-break and thin
		 * spaces some languages group thousands with), apostrophes, a currency sign or code.
		 * @param {string} text
		 * @returns {string}
		 */
		cleanNumberText: function(text) {
			return String(text ?? '').replace(/[\s  ']/g, '').replace(/^[€$£¥]|[€$£¥]$/g, '').replace(/^(EUR|USD|GBP|CHF)|(EUR|USD|GBP|CHF)$/i, '');
		},

		/**
		 * Reads a cleaned text with one decimal mark: 'point' - '.' decimal, ',' thousands (1,234.50);
		 * 'comma' - ',' decimal, '.' thousands (1.234,50). Thousands come in groups of three after a
		 * first group that does not start with 0, so '0,123' or '1,23' is no thousands number.
		 * @param {string} s
		 * @param {string} notation
		 * @returns {number|null} null when the text is no number with this decimal mark
		 */
		readIn: function(s, notation) {

			const pattern = (notation === 'comma') ?
				/^[-+]?(?:[1-9]\d{0,2}(?:\.\d{3})+|\d*)(?:,\d+)?$/ :
				/^[-+]?(?:[1-9]\d{0,2}(?:,\d{3})+|\d*)(?:\.\d+)?$/;

			if (!pattern.test(s) || !/\d/.test(s)) {
				return null;
			}

			const plain = (notation === 'comma') ? s.replace(/\./g, '').replace(',', '.') : s.replace(/,/g, '');
			const value = parseFloat(plain);

			return isFinite(value) ? value : null;

		},

		/**
		 * What a number's own text says about its decimal mark: 'int' (no separator), 'point' or
		 * 'comma' (it reads only one way: 1.5, 1.234,50, 12,5, 1,234,567), 'either' (it reads both
		 * ways: 1,960 is 1960 or 1.96), 'invalid' or 'empty'.
		 * @param {string} text
		 * @returns {string}
		 */
		classifyNumber: function(text) {

			const s = module.cleanNumberText(text);

			if (s === '') {
				return 'empty';
			}
			if (/^[-+]?\d+$/.test(s)) {
				return 'int';
			}
			// Exponent form (1e-7, 1.5E+3) - a spreadsheet's way, always with a decimal point
			if (/^[-+]?(\d+\.?\d*|\.\d+)e[-+]?\d+$/i.test(s)) {
				return 'point';
			}

			const asPoint = module.readIn(s, 'point');
			const asComma = module.readIn(s, 'comma');

			if (asPoint === null && asComma === null) {
				return 'invalid';
			}
			if (asPoint === null) {
				return 'comma';
			}
			if (asComma === null) {
				return 'point';
			}
			return 'either';

		},

		/**
		 * The decimal mark a set of numbers shows: the one more of them can only be read with. Numbers
		 * that read either way, whole numbers and numbers from a spreadsheet cell do not count.
		 * @param {Array<string|number>} texts
		 * @returns {string|null} 'point', 'comma' or null when they do not show it
		 */
		detectNotation: function(texts) {
			let point = 0;
			let comma = 0;
			texts.forEach(function(text) {
				if (typeof text === 'number') {
					return;
				}
				const kind = module.classifyNumber(text);
				if (kind === 'point') {
					point++;
				}
				else if (kind === 'comma') {
					comma++;
				}
			});
			if (point === comma) {
				return null;
			}
			return (point > comma) ? 'point' : 'comma';
		},

		/**
		 * The decimal mark to read a group of numbers (a column, the header row) with: what the group
		 * shows, else what the whole import shows, else the admin's language - then numbers that read
		 * either way are a guess and get flagged.
		 * @param {Array<string|number>} texts the group's numbers
		 * @param {string|null} importNotation detectNotation() of everything imported together
		 * @returns {{notation: string, guessed: boolean}}
		 */
		chooseNotation: function(texts, importNotation) {
			const own = module.detectNotation(texts);
			if (own) {
				return {notation: own, guessed: false};
			}
			if (importNotation) {
				return {notation: importNotation, guessed: false};
			}
			return {notation: module.getLocaleNotation(), guessed: true};
		},

		/**
		 * Reads a number. A spreadsheet's numeric cell comes as a number and is taken as it is. A text
		 * that reads only one way is read that way - a German admin typing 12.5 means twelve and a half.
		 * One that reads either way (1,960) is read with the notation given and marked `ambiguous`; one
		 * that reads only with the other mark is marked `conflict`. `forced` (the admin chose the mark)
		 * reads strictly with it.
		 *
		 * @param {string|number} text
		 * @param {string} [notation] 'point' or 'comma' - the admin's language when left out
		 * @param {boolean} [forced]
		 * @returns {{ok: boolean, empty: boolean, value: number, ambiguous: boolean, conflict: boolean, wrongNotation: boolean}}
		 */
		readNumber: function(text, notation, forced = false) {

			const result = {ok: false, empty: false, value: 0, ambiguous: false, conflict: false, wrongNotation: false};
			const mark = notation || module.getLocaleNotation();

			if (typeof text === 'number') {
				result.ok = isFinite(text);
				result.value = result.ok ? text : 0;
				return result;
			}

			const kind = module.classifyNumber(text);

			if (kind === 'empty') {
				result.empty = true;
				return result;
			}
			if (kind === 'invalid') {
				return result;
			}

			const s = module.cleanNumberText(text);
			let value;

			if (/e/i.test(s)) {
				value = parseFloat(s);
			}
			else if (forced) {
				value = module.readIn(s, mark);
				result.wrongNotation = (value === null);
			}
			else if (kind === 'point' || kind === 'comma') {
				value = module.readIn(s, kind);
				result.conflict = (kind !== mark);
			}
			else {
				value = module.readIn(s, mark);
				result.ambiguous = (kind === 'either');
			}

			result.ok = (value !== null);
			result.value = result.ok ? value : 0;
			return result;

		},

		/**
		 * A number as the grid shows it: the admin's decimal mark and thousands separator, the decimals
		 * it has (de 1.234,5 - en 1,234.5). The view's formatMatrixNumber() writes the same.
		 * @param {number} value
		 * @returns {string}
		 */
		formatCellValue: function(value) {

			const plain = module.toPlainString(value);
			const negative = plain.startsWith('-');
			const [integer, fraction] = plain.replace(/^-/, '').split('.');
			const grouped = integer.replace(/\B(?=(\d{3})+(?!\d))/g, server.config.thousandsSeparator ?? ',');

			return (negative ? '-' : '') + grouped + ((fraction !== undefined) ? (server.config.decimalSymbol || '.') + fraction : '');

		},

		/**
		 * A number as the import preview and its checks show it: the admin's decimal mark, no thousands
		 * separator - so 'Read as 1960' and 'Read as 1.96' cannot be mistaken for each other.
		 * @param {number} value
		 * @returns {string}
		 */
		formatPlain: function(value) {
			return module.toPlainString(value).replace('.', server.config.decimalSymbol || '.');
		},

		/**
		 * A number as digits with a decimal point - never in exponent form (String(0.0000001) is
		 * '1e-7', which no admin would recognise or type back)
		 * @param {number} value
		 * @returns {string}
		 */
		toPlainString: function(value) {
			const plain = String(value);
			return /e/i.test(plain) ? Number(value).toLocaleString('en-US', {useGrouping: false, maximumFractionDigits: 20}) : plain;
		},

		/**
		 * @param {jQuery} select an answer drop-down of the grid
		 * @returns {Array<{id: string, title: string}>}
		 */
		getAnswers: function(select) {
			return select.find('option').toArray()
				.filter((option) => option.value !== '' && option.value !== '0')
				.map((option) => ({id: option.value, title: option.textContent.trim()}));
		},

		/**
		 * The answer a header names - by its title, any case, or by its id
		 * @param {Array<{id: string, title: string}>} answers
		 * @param {string} text
		 * @returns {string|null} the answer id
		 */
		findAnswer: function(answers, text) {
			const wanted = String(text).trim().toLocaleLowerCase();
			const match = answers.find((answer) => answer.title.toLocaleLowerCase() === wanted) ||
				answers.find((answer) => answer.id === wanted);
			return match ? match.id : null;
		},

		// ---------------------------------------------------------------------------------------------
		// The import dialog
		// ---------------------------------------------------------------------------------------------

		/**
		 * @returns {jQuery} the dialog, created from the view's template on first use
		 */
		getImportModal: function(view) {
			const template = view.find('template.cb-matrix-import-template');
			return kenedo.getReusableModal('cb-matrix-import-modal', template.html());
		},

		/**
		 * @param {jQuery} modal
		 * @returns {Object<string, string>}
		 */
		getTexts: function(modal) {
			return modal.data('texts') || {};
		},

		/**
		 * Fills %s placeholders in order
		 * @param {string} text
		 * @param {...(string|number)} values
		 * @returns {string}
		 */
		format: function(text, ...values) {
			let i = 0;
			return String(text).replace(/%s/g, () => String(values[i++] ?? ''));
		},

		onOpenImport: function() {

			const view = cbj(this).closest('.view-admincalcmatrix');
			const modal = module.getImportModal(view);
			const texts = module.getTexts(modal);

			module.importView = view;
			module.importAnalysis = null;
			module.importNotation = null;
			module.importSheet = null;
			modal.find('.cb-matrix-import-notation-button').removeClass('active').attr('aria-pressed', 'false');
			modal.find('.cb-matrix-import-notation-state').text('');
			modal.find('.cb-matrix-import-notation').addClass('d-none');

			// A fresh start every time - the element outlives any one opening
			modal.find('.cb-matrix-import-text').val('');
			modal.find('.cb-matrix-import-preview, .cb-matrix-import-message').empty();
			modal.find('.cb-matrix-import-confirm').prop('disabled', true);
			module.setBusy(modal.find('.cb-matrix-import-confirm'), false);
			module.setFileBusy(modal, false);

			// What the first row and column have to hold, for this matrix as it is set up right now
			const describe = function(axis) {
				const kind = module.getAxisKind(view, axis);
				const cell = view.find((axis === 'row') ? '.cb-matrix-row-cell' : '.cb-matrix-column-cell');
				const name = cell.find('.cb-matrix-axis-label:visible .cb-matrix-param-title').first().text() || cell.find('.cb-matrix-axis-label:visible').first().text().trim();
				if (axis === 'column') {
					return (kind === 'none') ? texts.noHeaderRow : module.format((kind === 'answers') ? texts.firstRowAnswers : texts.firstRowValues, name);
				}
				return (kind === 'none') ? texts.noHeaderColumn : module.format((kind === 'answers') ? texts.firstColumnAnswers : texts.firstColumnValues, name);
			};

			modal.find('.cb-matrix-import-layout-row').text(describe('column'));
			modal.find('.cb-matrix-import-layout-column').text(describe('row'));

			const nativeModal = modal[0];

			// Opened over the calculation dialog of a question or answer form, closing this one must not
			// unlock the page under the dialog still open: Bootstrap drops body.modal-open on any hide.
			if (!modal.data('cb-stack-guard')) {
				modal.data('cb-stack-guard', true);
				nativeModal.addEventListener('hidden.bs.modal', function() {
					if (document.querySelector('.modal.show')) {
						document.body.classList.add('modal-open');
					}
				});
			}

			// NATIVE listener: Bootstrap 5 events have dots in their names, which jQuery reads as namespaces
			nativeModal.addEventListener('shown.bs.modal', function onShown() {
				nativeModal.removeEventListener('shown.bs.modal', onShown);
				modal.find('.cb-matrix-import-text').trigger('focus');
			});

			bootstrap.Modal.getOrCreateInstance(nativeModal, {keyboard: true}).show();

		},

		/**
		 * The admin chose the decimal mark: every number of the import is read with it, strictly
		 */
		onImportNotationChanged: function() {
			const modal = cbj(this).closest('.cb-matrix-import-modal');
			module.importNotation = (cbj(this).data('notation') === 'comma') ? 'comma' : 'point';
			module.updatePreview(modal);
		},

		onImportTextChanged: function() {
			const modal = cbj(this).closest('.cb-matrix-import-modal');
			window.clearTimeout(module.importTimer);
			module.importTimer = window.setTimeout(function() {
				module.updatePreview(modal);
			}, 150);
		},

		/**
		 * Reads the dialog's text, checks it against the matrix and shows the preview
		 * @param {jQuery} modal
		 */
		updatePreview: function(modal) {

			const text = String(modal.find('.cb-matrix-import-text').val() ?? '');
			const preview = modal.find('.cb-matrix-import-preview');
			const message = modal.find('.cb-matrix-import-message');
			const confirm = modal.find('.cb-matrix-import-confirm');

			preview.empty();
			message.empty();
			module.importAnalysis = null;

			if (text.trim() === '' || !module.importView) {
				confirm.prop('disabled', true);
				modal.find('.cb-matrix-import-notation').addClass('d-none');
				return;
			}

			// The rows of an Excel file keep their numeric cells as numbers - as long as the text read from
			// it is not edited. A copy: the analysis pads short rows.
			const sheet = module.importSheet;
			const rows = (sheet && sheet.text === text) ? sheet.rows.map((cells) => cells.slice()) : module.parseText(text);
			const texts = module.getTexts(modal);

			const analysis = module.analyseRows(module.importView, rows, texts, module.importNotation);
			module.importAnalysis = analysis;

			// The decimal mark it was read with, and where that came from
			const notationBox = modal.find('.cb-matrix-import-notation').removeClass('d-none');
			notationBox.find('.cb-matrix-import-notation-button').each(function() {
				const pressed = (cbj(this).data('notation') === analysis.notation);
				cbj(this).toggleClass('active', pressed).attr('aria-pressed', pressed ? 'true' : 'false');
			});
			notationBox.find('.cb-matrix-import-notation-state').text(
				module.importNotation ? texts.chosen : (analysis.notationGuessed ? texts.guessed : (analysis.notationIrrelevant ? texts.wholeNumbers : texts.detected))
			);

			preview.append(module.renderPreview(analysis));

			if (analysis.problems.length) {
				const box = cbj('<div class="alert alert-danger mb-2"></div>').appendTo(message);
				cbj('<div></div>').text(module.format(module.getTexts(modal).errorCount, analysis.problems.length)).appendTo(box);
				const list = cbj('<ul></ul>').appendTo(box);
				analysis.problems.slice(0, 6).forEach(function(problem) {
					cbj('<li></li>').text(problem).appendTo(list);
				});
			}
			else {
				cbj('<div class="alert alert-success mb-2"></div>')
					.text(module.format(module.getTexts(modal).summary, analysis.cells.length, analysis.cells[0]?.length ?? 0))
					.appendTo(message);
			}

			// Numbers read on a guess: they do not stop the import, but the admin sees them first
			if (analysis.checks.length) {
				const box = cbj('<div class="alert alert-warning mb-2 cb-matrix-import-checks"></div>').appendTo(message);
				cbj('<div></div>').text(module.format(texts.checkCount, analysis.checks.length)).appendTo(box);
				const list = cbj('<ul></ul>').appendTo(box);
				analysis.checks.slice(0, 6).forEach(function(check) {
					cbj('<li></li>').text(check).appendTo(list);
				});
			}

			confirm.prop('disabled', analysis.problems.length > 0 || analysis.cells.length === 0);

		},

		/**
		 * Checks rows read from a spreadsheet against the matrix as it is set up.
		 *
		 * The first row holds the column values and the first column the row values - unless that axis
		 * is ignored, then there is no header row (column) and only one column (row) of values. Value
		 * axes need numbers, answer axes the names of the question's answers; both must not repeat.
		 *
		 * Numbers are read with the decimal mark they show - per column, the header row being one group
		 * of its own; else the whole import's; else the admin's language, and then a number that reads
		 * either way (1,960) is listed in `checks`. With `forcedNotation` (the admin chose) every number
		 * is read strictly with that mark. A spreadsheet's numeric cells are numbers already.
		 *
		 * @param {jQuery} view
		 * @param {Array<Array<string|number>>} rows
		 * @param {Object<string, string>} texts
		 * @param {string|null} [forcedNotation] 'point' or 'comma'
		 * @returns {{columnHeaders: Object[], rowHeaders: Object[], cells: Object[][], problems: string[], checks: string[], notation: string, notationGuessed: boolean, notationIrrelevant: boolean, hasHeaderRow: boolean, hasHeaderColumn: boolean}}
		 */
		analyseRows: function(view, rows, texts, forcedNotation = null) {

			const rowKind = module.getAxisKind(view, 'row');
			const columnKind = module.getAxisKind(view, 'column');
			const hasHeaderRow = columnKind !== 'none';
			const hasHeaderColumn = rowKind !== 'none';
			const problems = [];
			const checks = [];

			const answersOf = function(selector) {
				const select = view.find('.cb-matrix-table ' + selector + ' select').first();
				return select.length ? module.getAnswers(select) : [];
			};

			// Reads one number with its group's decimal mark; a guess or a mark that differs from its
			// column's goes into `checks`
			const readValue = function(text, reading) {
				const number = module.readNumber(text, reading.notation, forcedNotation !== null);
				let error = '';
				let check = '';
				if (!number.empty && !number.ok) {
					error = number.wrongNotation ? texts.notInNotation : texts.notNumber;
				}
				else if (number.ok && forcedNotation === null && (number.conflict || (number.ambiguous && reading.guessed))) {
					check = module.format(texts.readAs, module.formatPlain(number.value));
					checks.push(String(text).trim() + ': ' + check);
				}
				return {number: number, error: error, check: check};
			};

			const readHeader = function(text, kind, answers, seen, reading) {
				const header = {text: text, value: null, label: String(text), error: '', check: ''};
				if (String(text).trim() === '') {
					header.error = texts.missingHeader;
				}
				else if (kind === 'answers') {
					header.value = module.findAnswer(answers, text);
					if (header.value === null) {
						header.error = texts.unknownAnswer;
					}
				}
				else {
					const read = readValue(text, reading);
					if (read.number.ok) {
						header.value = String(read.number.value);
						header.label = module.formatPlain(read.number.value);
						header.check = read.check;
					}
					else {
						header.error = read.error || texts.notNumber;
					}
				}
				if (!header.error) {
					if (seen.has(header.value)) {
						header.error = texts.duplicate;
					}
					seen.add(header.value);
				}
				if (header.error) {
					problems.push(header.error + ': ' + (String(text).trim() || '–'));
				}
				return header;
			};

			const width = Math.max(...rows.map((cells) => cells.length));

			// The decimal mark of each group: the header row, the header column, each column of values
			const bodyStart = hasHeaderRow ? 1 : 0;
			const firstValueColumn = hasHeaderColumn ? 1 : 0;
			const columnOf = (index) => rows.slice(bodyStart).map((cells) => cells[index] ?? '');
			const importNotation = forcedNotation || module.detectNotation(rows.flat());
			// What the texts show about their decimal mark, all together (see classifyNumber)
			const marks = new Set(rows.flat().filter((text) => typeof text !== 'number').map((text) => module.classifyNumber(text)));
			const choose = function(values) {
				return forcedNotation ? {notation: forcedNotation, guessed: false} : module.chooseNotation(values, importNotation);
			};
			const headerRowReading = choose(hasHeaderRow ? rows[0].slice(firstValueColumn) : []);
			const headerColumnReading = choose(hasHeaderColumn ? columnOf(0) : []);
			const columnReadings = [];
			for (let index = firstValueColumn; index < width; index++) {
				columnReadings.push(choose(columnOf(index)));
			}
			const overall = choose([]);

			// Rows shorter than the widest one: a size mismatch, named by its row number. The cells they
			// lack are filled in for the preview and marked there.
			const lengths = rows.map((cells) => cells.length);
			rows.forEach(function(cells, index) {
				if (cells.length !== width) {
					problems.push(module.format(texts.rowLength, index + 1));
				}
				while (cells.length < width) {
					cells.push('');
				}
			});

			const columnHeaders = [];
			if (hasHeaderRow) {
				const seen = new Set();
				const answers = answersOf('.cb-matrix-column');
				rows[0].slice(hasHeaderColumn ? 1 : 0).forEach(function(text) {
					columnHeaders.push(readHeader(text, columnKind, answers, seen, headerRowReading));
				});
			}

			const bodyRows = hasHeaderRow ? rows.slice(1) : rows;
			const rowHeaders = [];
			const cells = [];
			const rowSeen = new Set();
			const rowAnswers = answersOf('.cb-matrix-row');

			bodyRows.forEach(function(row, bodyIndex) {
				const rowIndex = bodyIndex + (hasHeaderRow ? 1 : 0);
				if (hasHeaderColumn) {
					rowHeaders.push(readHeader(row[0], rowKind, rowAnswers, rowSeen, headerColumnReading));
				}
				cells.push(row.slice(hasHeaderColumn ? 1 : 0).map(function(text, columnIndex) {
					const read = readValue(text, columnReadings[columnIndex]);
					const number = read.number;
					const cell = {text: String(text), empty: number.empty, value: number.ok ? number.value : null, error: '', check: ''};
					if (columnIndex + (hasHeaderColumn ? 1 : 0) >= lengths[rowIndex]) {
						// A cell the row lacks - counted once, under the row's own message
						cell.error = module.format(texts.rowLength, rowIndex + 1);
						cell.text = '';
					}
					else if (read.error) {
						cell.error = read.error;
						problems.push(read.error + ': ' + text);
					}
					else {
						cell.check = read.check;
					}
					return cell;
				}));
			});

			if (!hasHeaderRow && (cells[0]?.length ?? 0) > 1) {
				problems.push(texts.oneColumn);
			}
			if (!hasHeaderColumn && cells.length > 1) {
				problems.push(texts.oneRow);
			}

			return {
				columnHeaders: columnHeaders,
				rowHeaders: rowHeaders,
				cells: cells,
				problems: problems,
				checks: checks,
				// The import's decimal mark for the toggle, and whether the numbers showed it. Only a
				// number that reads either way (1,960) makes the mark a guess: whole numbers without a
				// separator (1960) read the same with both and are no reason for a warning.
				notation: overall.notation,
				notationGuessed: overall.guessed && marks.has('either'),
				notationIrrelevant: !marks.has('either') && !marks.has('point') && !marks.has('comma'),
				hasHeaderRow: hasHeaderRow,
				hasHeaderColumn: hasHeaderColumn
			};

		},

		/**
		 * The preview: the table as it would be imported, numbers as they were read, the cells that
		 * cannot be imported marked with the reason as their tooltip.
		 * @param {Object} analysis
		 * @returns {jQuery}
		 */
		renderPreview: function(analysis) {

			const table = cbj('<table></table>');

			const headerCell = function(tag, header) {
				const cell = cbj('<' + tag + '></' + tag + '>').text(header.error ? (String(header.text).trim() || '–') : header.label);
				if (header.error) {
					cell.addClass('is-error').attr('title', header.error);
				}
				else if (header.check) {
					cell.addClass('is-check').attr('title', header.check);
				}
				return cell;
			};

			if (analysis.hasHeaderRow) {
				const tr = cbj('<tr></tr>').appendTo(cbj('<thead></thead>').appendTo(table));
				if (analysis.hasHeaderColumn) {
					cbj('<th></th>').appendTo(tr);
				}
				analysis.columnHeaders.forEach((header) => headerCell('th', header).appendTo(tr));
			}

			const tbody = cbj('<tbody></tbody>').appendTo(table);

			analysis.cells.forEach(function(row, index) {
				const tr = cbj('<tr></tr>').appendTo(tbody);
				if (analysis.hasHeaderColumn) {
					headerCell('th', analysis.rowHeaders[index]).appendTo(tr);
				}
				row.forEach(function(cell) {
					const td = cbj('<td></td>').appendTo(tr);
					if (cell.error) {
						td.text(cell.text || '–').addClass('is-error').attr('title', cell.error);
					}
					else if (cell.empty) {
						td.text('–').addClass('is-empty');
					}
					else {
						// As read: the admin's decimal mark, no thousands separator
						td.text(module.formatPlain(cell.value));
						if (cell.check) {
							td.addClass('is-check').attr('title', cell.check);
						}
					}
				});
			});

			return table;

		},

		onShowFileBrowser: function() {
			cbj(this).closest('.cb-matrix-import-modal').find('.cb-matrix-upload-input').trigger('click');
		},

		/**
		 * @param {jQuery} modal
		 * @param {boolean} busy
		 */
		setFileBusy: function(modal, busy) {
			const button = modal.find('.cb-matrix-import-file-button');
			button.prop('disabled', busy).toggleClass('is-busy', busy).attr('aria-busy', busy ? 'true' : 'false');
			button.find('.spinner-border, .cb-matrix-import-file-busy').toggleClass('d-none', !busy);
			button.find('.cb-matrix-import-file-label').toggleClass('d-none', busy);
		},

		/**
		 * @param {jQuery} button
		 * @param {boolean} busy
		 */
		setBusy: function(button, busy) {
			button.attr('aria-busy', busy ? 'true' : 'false');
			button.find('.spinner-border').toggleClass('d-none', !busy);
			if (busy) {
				button.prop('disabled', true);
			}
		},

		/**
		 * An Excel file is read on the server (as it always was); its rows come back into the dialog's
		 * text box as tab-separated lines, so they go through the same checks and preview as a paste.
		 */
		onUploadSpreadsheet: async function(event) {

			event.preventDefault();
			event.stopPropagation();

			const inputField = cbj(this);
			const modal = inputField.closest('.cb-matrix-import-modal');
			const files = inputField[0].files;

			if (!files || files.length !== 1) {
				return;
			}

			const formData = new FormData();
			formData.append('option', 'com_configbox');
			formData.append('controller', 'admincalcmatrices');
			formData.append('task', 'getMatrixDataFromSpreadsheet');
			formData.append('output_mode', 'view_only');
			formData.append('file', files[0]);

			// Set the file input empty so that the change event fires on a repeated upload
			inputField.val('');

			module.setFileBusy(modal, true);

			try {

				const reply = await fetch(server.config.urlXhr, {method: 'POST', body: formData, credentials: 'same-origin'});

				// The endpoint answers in the standard envelope: the status is the outcome, the rows are
				// under data.rows, and a failure is RFC 9457 problem details.
				const response = server.normaliseResponse(reply.status, await reply.text());

				if (!response.ok) {
					const message = modal.find('.cb-matrix-import-message').empty();
					cbj('<div class="alert alert-danger mb-2"></div>').text(response.errors.join('\n')).appendTo(message);
					return;
				}

				// Numeric cells stay numbers for the analysis (nothing to guess); the text box shows them
				const sheetRows = (response.data.rows || []).map((row) => row.map((value) => ((value === null) ? '' : ((typeof value === 'number') ? value : String(value).trim()))));
				const sheetText = sheetRows.map((row) => row.join('\t')).join('\n');
				module.importSheet = {text: sheetText, rows: sheetRows};
				modal.find('.cb-matrix-import-text').val(sheetText);
				module.updatePreview(modal);

			}
			finally {
				module.setFileBusy(modal, false);
			}

		},

		onConfirmImport: function() {

			const button = cbj(this);
			const modal = button.closest('.cb-matrix-import-modal');
			const analysis = module.importAnalysis;

			if (!analysis || analysis.problems.length || !module.importView) {
				return;
			}

			module.setBusy(button, true);

			// Let the busy state paint before the grid is rebuilt
			window.setTimeout(function() {
				module.applyImport(module.importView, analysis);
				module.setBusy(button, false);
				bootstrap.Modal.getOrCreateInstance(modal[0]).hide();
			}, 30);

		},

		/**
		 * Replaces the grid with what the dialog checked: sized to it, axis values and cells filled in.
		 * @param {jQuery} view
		 * @param {Object} analysis see analyseRows()
		 */
		applyImport: function(view, analysis) {

			const table = view.find('.cb-matrix-table');
			const rowCount = analysis.cells.length;
			const columnCount = analysis.cells[0]?.length ?? 0;

			if (rowCount === 0 || columnCount === 0) {
				return;
			}

			// Rows
			while (table.find('tbody tr').length < rowCount) {
				module.addRow();
			}
			table.find('tbody tr').slice(rowCount).remove();

			// Columns (the first th of a row is its header)
			while (table.find('thead th').length - 1 < columnCount) {
				module.addColumn();
			}
			table.find('tr').each(function() {
				cbj(this).children().slice(columnCount + 1).remove();
			});

			table.find('.cb-matrix-missing, .cb-matrix-duplicate').removeClass('cb-matrix-missing cb-matrix-duplicate');

			// Axis values
			const setHeader = function(cell, header) {
				const select = cell.find('select');
				if (select.length) {
					select.val(header.value);
				}
				else {
					cell.find('input[type=text]').val(module.formatCellValue(Number(header.value))).removeClass('invalid');
				}
			};

			if (analysis.hasHeaderRow) {
				table.find('thead th.cb-matrix-column').each(function(index) {
					setHeader(cbj(this), analysis.columnHeaders[index]);
				});
			}

			table.find('tbody tr').each(function(rowIndex) {
				if (analysis.hasHeaderColumn) {
					setHeader(cbj(this).children('th').first(), analysis.rowHeaders[rowIndex]);
				}
				cbj(this).find('td .cb-matrix-price').each(function(columnIndex) {
					const cell = analysis.cells[rowIndex][columnIndex];
					cbj(this).val(cell.empty ? '' : module.formatCellValue(cell.value)).removeClass('invalid');
				});
			});

			module.flash(table.find('td, th.cb-matrix-row, th.cb-matrix-column'));

		},

		onStoreMatrix: function(event) {

			const btn = cbj(this);
			const task = btn.data('task');
			const form = btn.closest('.cb-form');

			kenedo.setFormParameter(form, 'task', task);

			const matrixView = form.find('.view-admincalcmatrix');
			const matrixJson = module.getMatrixJson(matrixView);

			if (matrixJson === false) {
				return;
			}

			form.find('input[name=matrix]').val(matrixJson);

			// Hand the save back to kenedo directly rather than firing an event and hoping.
			kenedo.runFormTask(form, task, btn);

		},

		/**
		 *
		 * @param {jQuery} matrixView jQuery holding the matrix view
		 * @return {string|boolean} Matrix data JSON or false if data is not right
		 */
		getMatrixJson: function(matrixView) {

			matrixView.find('.cb-matrix-table .cb-matrix-missing, .cb-matrix-table .cb-matrix-duplicate, .cb-matrix-table .invalid')
				.removeClass('cb-matrix-missing')
				.removeClass('cb-matrix-duplicate')
				.removeClass('invalid');

			const columnParameters = [];
			const rowParameters = [];
			let valuesMissing = false;
			let duplicateValues = false;
			let valuesValid = true;

			// The grid shows and takes numbers in the admin's notation; they are posted plain (1234.5)
			const readParameter = function(cell, parameters) {

				let value = '';

				if (cell.find('select').length) {
					value = cell.find('select').val();
				}
				if (cell.find('input').length) {
					const input = cell.find('input');
					value = input.val();
					if (value && input.attr('type') === 'text') {
						const number = module.readNumber(value);
						if (number.ok) {
							value = String(number.value);
						}
						else {
							input.addClass('invalid');
							valuesValid = false;
						}
					}
				}

				if (value) {

					if (parameters.indexOf(value) === -1) {
						parameters.push(value);
					}
					else {
						cell.addClass('cb-matrix-duplicate');
						duplicateValues = true;
					}

				}
				else {
					cell.addClass('cb-matrix-missing');
					valuesMissing = true;
				}

			};

			matrixView.find('.cb-matrix-table .cb-matrix-column').each(function() {
				readParameter(cbj(this), columnParameters);
			});

			matrixView.find('.cb-matrix-table .cb-matrix-row').each(function(){
				readParameter(cbj(this), rowParameters);
			});

			if (duplicateValues) {
				window.alert(matrixView.find('.cb-matrix-table').data('text-duplicates') || 'Some row or column headings appear twice. Please check the headings.');
				return false;
			}

			if (valuesMissing) {
				return false;
			}

			const matrixItems = [];
			let rowCount = 0;
			let ordering = 1;

			matrixView.find('.cb-matrix-table tr:not(.cb-matrix-column-header)').each(function() {
				let columnCount = 0;
				cbj(this).find('.cb-matrix-price').each(function() {

					let value = cbj(this).val();

					if (value) {

						// The admin's notation - or one that can only mean the other (12.5 typed by a German admin)
						const number = module.readNumber(value);

						if (number.ok) {
							value = number.value;
						}
						else {
							cbj(this).addClass('invalid');
							valuesValid = false;
						}

					}
					else {
						value = 0;
					}

					matrixItems.push({
						x 		: columnParameters[columnCount],
						y 		: rowParameters[rowCount],
						value 	: value,
						ordering: ordering
					});
					columnCount++;
					ordering++;
				});
				rowCount++;
			});

			if (valuesValid === false) {
				window.alert(matrixView.find('.cb-matrix-table').data('text-invalid-numbers') || 'Some values are not valid numbers. Please check the marked cells.');
				return false;
			}

			return JSON.stringify(matrixItems);

		}

	};

	return module;

});
