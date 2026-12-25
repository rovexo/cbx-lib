/* global define, cbrequire: false */
/**
 * @module configbox/questions
 *
 * The built-in question types. Each is made with configurator.defineQuestionType, which supplies the
 * handlers a type does not need and the standard way of showing and clearing a question's error, so
 * a type below states only what is particular to it. The markup they work on is in
 * views/question_<type>/tmpl/default.php.
 */
define(['cbj', 'configbox/configurator'], function(cbj, configurator) {

	"use strict";

	/** How long typing, dragging or stepping waits before the answer is stored */
	const TYPING_DELAY = 400;

	/**
	 * Checks the answer's input and marks the answer selected, its siblings not (stylesheets of
	 * customizations read .selected).
	 * @param {number|string} answerId
	 */
	const markSelectedAnswer = function(answerId) {
		const answer = cbj('#answer-' + answerId);
		answer.closest('.question').find('.answer').not(answer).removeClass('selected');
		answer.addClass('selected');
		cbj('#answer-input-' + answerId).prop('checked', true);
	};

	/**
	 * Unchecks every answer of the question.
	 * @param {number|string} questionId
	 */
	const clearSelectedAnswers = function(questionId) {
		const question = configurator.getQuestionDiv(questionId);
		question.find('.answer').removeClass('selected');
		question.find('.answer input').prop('checked', false);
	};

	/**
	 * Activation handlers for the answer-based types: the inputs follow the question's and the
	 * answers' rule states.
	 */
	const answerStates = {
		onQuestionActivation: function(event, questionId) {
			configurator.getQuestionDiv(questionId).find('.answer input').prop('disabled', false);
		},
		onQuestionDeactivation: function(event, questionId) {
			clearSelectedAnswers(questionId);
			configurator.getQuestionDiv(questionId).find('.answer input').prop('disabled', true);
		},
		onAnswerActivation: function(event, questionId, answerId) {
			cbj('#answer-input-' + answerId).prop('disabled', false);
		},
		onAnswerDeactivation: function(event, questionId, answerId) {
			cbj('#answer-' + answerId).removeClass('selected');
			cbj('#answer-input-' + answerId).prop('disabled', true).prop('checked', false);
		},
	};

	/**
	 * Radio buttons and image tiles: one answer of several (an image question with one answer is a
	 * check box, handled like the checkbox type).
	 * @param {string} type
	 */
	const defineSingleChoiceType = function(type) {

		configurator.defineQuestionType(type, cbj.extend({}, answerStates, {

			init: function() {
				cbj(document).on('change', '.question.type-' + type + ' .answer input', function() {
					const questionId = cbj(this).closest('.question').data('questionId');
					if (this.type === 'checkbox') {
						cbj(this).closest('.answer').toggleClass('selected', this.checked);
						configurator.sendSelectionToServer(questionId, this.checked ? this.value : '');
						return;
					}
					if (this.checked) {
						markSelectedAnswer(this.value);
						configurator.sendSelectionToServer(questionId, parseInt(this.value));
					}
				});
			},

			onSystemSelectionChange: function(event, questionId, selection) {
				if (!configurator.getQuestionDiv(questionId).is('.type-' + type)) {
					return;
				}
				if (selection) {
					markSelectedAnswer(parseInt(selection));
					configurator.clearValidationError(questionId);
				}
				else {
					clearSelectedAnswers(questionId);
				}
			},

		}));

	};

	defineSingleChoiceType('radiobuttons');
	defineSingleChoiceType('images');
	defineSingleChoiceType('checkbox');

	/**
	 * Dropdown: a button that opens the answer list, a listbox (views/question_dropdown): the arrow
	 * keys, Home and End move a highlight, Enter or Space chooses the highlighted answer, Escape
	 * closes without choosing, a letter jumps to the next answer starting with it. The focus stays
	 * on the list (or its search field, from ten answers on), which names the highlighted option in
	 * aria-activedescendant. Choosing checks the option's radio input, as a click does.
	 */
	const questionDropdown = configurator.defineQuestionType('dropdown', cbj.extend({}, answerStates, {

		init: function() {

			cbj(document).on('click', '.question.type-dropdown .configbox-dropdown-trigger', function() {
				questionDropdown.setOpen(cbj(this).closest('.question'), this.getAttribute('aria-expanded') !== 'true');
			});

			cbj(document).on('keydown', '.question.type-dropdown .configbox-dropdown-trigger', function(event) {
				if (event.key === 'ArrowDown' || event.key === 'ArrowUp') {
					event.preventDefault();
					questionDropdown.setOpen(cbj(this).closest('.question'), true);
				}
			});

			// A click anywhere else closes an open list
			cbj(document).on('click', function(event) {
				cbj('.question.type-dropdown').each(function() {
					if (!this.contains(event.target)) {
						questionDropdown.setOpen(cbj(this), false, false);
					}
				});
			});

			cbj(document).on('keydown', '.question.type-dropdown .configbox-dropdown', function(event) {
				questionDropdown.onListKey(cbj(this).closest('.question'), event);
			});

			cbj(document).on('mousemove', '.question.type-dropdown .configbox-dropdown [role=option]', function() {
				if (!this.classList.contains('is-active') && !cbj(this).find('input').prop('disabled')) {
					questionDropdown.highlight(cbj(this).closest('.question'), this, false);
				}
			});

			cbj(document).on('click', '.question.type-dropdown .answer input', function() {
				questionDropdown.setOpen(cbj(this).closest('.question'), false);
			});

			cbj(document).on('input', '.question.type-dropdown .configbox-dropdown-search input', function() {
				const question = cbj(this).closest('.question');
				questionDropdown.filter(question, this.value);
				questionDropdown.highlight(question, questionDropdown.getOptions(question)[0] || null);
			});

			cbj(document).on('change', '.question.type-dropdown .answer input', function() {
				const question = cbj(this).closest('.question');
				markSelectedAnswer(this.value);
				questionDropdown.showSelection(question);
				configurator.sendSelectionToServer(question.data('questionId'), this.value);
			});

		},

		/**
		 * The options the keys move through: shown (not filtered out) and not disabled.
		 * @param {jQuery} question
		 * @returns {HTMLElement[]}
		 */
		getOptions: function(question) {
			return question.find('.configbox-dropdown [role=option]').toArray().filter(function(option) {
				return !option.hidden && !cbj(option).find('input').prop('disabled');
			});
		},

		/**
		 * Marks an option as the highlighted one and tells assistive technology.
		 * @param {jQuery} question
		 * @param {HTMLElement|null} option
		 * @param {boolean=} scroll Bring it into the list's view (default yes; not for the mouse)
		 */
		highlight: function(question, option, scroll) {
			const list = question.find('.configbox-dropdown');
			list.find('[role=option].is-active').removeClass('is-active');
			const owner = list.find('.configbox-dropdown-search input').get(0) || list.get(0);
			if (!option) {
				owner.removeAttribute('aria-activedescendant');
				return;
			}
			option.classList.add('is-active');
			owner.setAttribute('aria-activedescendant', option.id);
			if (scroll !== false) {
				option.scrollIntoView({block: 'nearest'});
			}
		},

		/**
		 * @param {jQuery} question
		 * @param {KeyboardEvent} event
		 */
		onListKey: function(question, event) {

			const options = questionDropdown.getOptions(question);
			const active = question.find('.configbox-dropdown [role=option].is-active').get(0);
			const index = options.indexOf(active);
			const inSearch = (event.target.type === 'search');

			const moveTo = function(option) {
				event.preventDefault();
				questionDropdown.highlight(question, option || null);
			};

			switch (event.key) {
				case 'ArrowDown':
					moveTo(options[Math.min(index + 1, options.length - 1)]);
					break;
				case 'ArrowUp':
					moveTo(options[Math.max(index - 1, 0)]);
					break;
				case 'Home':
				case 'End':
					// In the search field they move the text cursor
					if (!inSearch) {
						moveTo(event.key === 'Home' ? options[0] : options[options.length - 1]);
					}
					break;
				case 'Escape':
					event.preventDefault();
					questionDropdown.setOpen(question, false);
					break;
				case 'Tab':
					questionDropdown.setOpen(question, false, false);
					break;
				case 'Enter':
				case ' ':
					// A space in the search field is part of the search
					if (event.key === ' ' && inSearch) {
						break;
					}
					event.preventDefault();
					if (active) {
						questionDropdown.choose(question, active);
					}
					break;
				default:
					// Typeahead: a letter jumps to the next answer that starts with it
					if (!inSearch && event.key.length === 1 && !event.ctrlKey && !event.metaKey && !event.altKey) {
						const letter = event.key.toLowerCase();
						const ordered = options.slice(index + 1).concat(options.slice(0, index + 1));
						const next = ordered.find(function(option) {
							return cbj(option).find('.answer-title').text().trim().toLowerCase().startsWith(letter);
						});
						if (next) {
							moveTo(next);
						}
					}
			}

		},

		/**
		 * Chooses an option (as a click on it does) and closes the list.
		 * @param {jQuery} question
		 * @param {HTMLElement} option
		 */
		choose: function(question, option) {
			const input = cbj(option).find('input').get(0);
			if (input && !input.disabled && !input.checked) {
				input.checked = true;
				cbj(input).trigger('change');
			}
			questionDropdown.setOpen(question, false);
		},

		// Per render, not once per page: a page switch or the chat advisor brings dropdowns whose
		// answer was chosen on the server, and no change event ever says so.
		initEach: function() {
			cbj('.question.type-dropdown').each(function() {
				questionDropdown.showSelection(cbj(this));
			});
		},

		/**
		 * @param {jQuery} question
		 * @param {boolean} open
		 * @param {boolean=} focusTrigger On closing, give the focus back to the button (default yes)
		 */
		setOpen: function(question, open, focusTrigger) {
			const trigger = question.find('.configbox-dropdown-trigger');
			const list = question.find('.configbox-dropdown');
			if (trigger.attr('aria-expanded') === String(open)) {
				return;
			}
			trigger.attr('aria-expanded', String(open));
			list.prop('hidden', !open);
			if (open) {
				const search = list.find('.configbox-dropdown-search input');
				(search.length ? search : list).trigger('focus');
				const options = questionDropdown.getOptions(question);
				const chosen = list.find('[role=option][aria-selected=true]').get(0);
				questionDropdown.highlight(question, options.includes(chosen) ? chosen : options[0] || null);
				return;
			}
			questionDropdown.highlight(question, null);
			if (focusTrigger !== false) {
				trigger.trigger('focus');
			}
		},

		/**
		 * Shows the answers whose title contains the search text (case and accents ignored).
		 * @param {jQuery} question
		 * @param {string} search
		 */
		filter: function(question, search) {
			const fold = function(text) {
				return text.normalize('NFD').replace(/[̀-ͯ]/g, '').toLowerCase();
			};
			const wanted = fold(search.trim());
			let shown = 0;
			question.find('.configbox-dropdown .answer').each(function() {
				const match = fold(cbj(this).find('.answer-title').text()).includes(wanted);
				this.hidden = !match;
				shown += match ? 1 : 0;
			});
			question.find('.configbox-dropdown-empty').prop('hidden', shown !== 0);
		},

		/**
		 * The options tell assistive technology what their radio inputs know: chosen, disabled.
		 * @param {jQuery} question
		 */
		syncOptionStates: function(question) {
			question.find('.configbox-dropdown [role=option]').each(function() {
				const input = cbj(this).find('input');
				this.setAttribute('aria-selected', input.prop('checked') ? 'true' : 'false');
				if (input.prop('disabled')) {
					this.setAttribute('aria-disabled', 'true');
				}
				else {
					this.removeAttribute('aria-disabled');
				}
			});
		},

		onAnswerActivation: function(event, questionId, answerId) {
			answerStates.onAnswerActivation(event, questionId, answerId);
			questionDropdown.syncOptionStates(configurator.getQuestionDiv(questionId));
		},

		onAnswerDeactivation: function(event, questionId, answerId) {
			answerStates.onAnswerDeactivation(event, questionId, answerId);
			questionDropdown.syncOptionStates(configurator.getQuestionDiv(questionId));
		},

		/**
		 * Writes the chosen answer (title and price) into the button, or the placeholder.
		 * @param {jQuery} question
		 */
		showSelection: function(question) {
			questionDropdown.syncOptionStates(question);
			const value = question.find('.configbox-dropdown-value');
			const price = question.find('.configbox-dropdown-price').empty();
			const answer = question.find('.configbox-dropdown .answer:has(input:checked)');
			if (answer.length === 0) {
				value.text(value.data('placeholder'));
				return;
			}
			value.text(answer.find('.answer-title').text());
			// With answer prices as surcharges the closed field shows the chosen answer only: the open list has the texts
			if (answer.find('.answer-surcharge').length) {
				return;
			}
			// The copy keeps the price classes, so configurator.updateAnswerPrices updates it too
			price.append(answer.find('.answer-price-display').children().clone());
		},

		onSystemSelectionChange: function(event, questionId, selection) {
			const question = configurator.getQuestionDiv(questionId);
			if (!question.is('.type-dropdown')) {
				return;
			}
			if (selection) {
				markSelectedAnswer(parseInt(selection));
				configurator.clearValidationError(questionId);
			}
			else {
				clearSelectedAnswers(questionId);
			}
			questionDropdown.showSelection(question);
		},

		onQuestionActivation: function(event, questionId) {
			answerStates.onQuestionActivation(event, questionId);
			configurator.getQuestionDiv(questionId).find('.configbox-dropdown-trigger').prop('disabled', false);
		},

		onQuestionDeactivation: function(event, questionId) {
			const question = configurator.getQuestionDiv(questionId);
			answerStates.onQuestionDeactivation(event, questionId);
			questionDropdown.setOpen(question, false, false);
			question.find('.configbox-dropdown-trigger').prop('disabled', true);
			questionDropdown.showSelection(question);
		},

	}));

	/**
	 * Choices as chips. The chip "Other" opens a field for the customer's own value; that value,
	 * not the chip, is the selection.
	 */
	configurator.defineQuestionType('choices', {

		init: function() {

			cbj(document).on('change', '.question.type-choices .configbox-choice-field', function() {
				const question = cbj(this).closest('.question');
				const custom = question.find('.configbox-choice-custom');
				if (this.value === 'custom') {
					custom.addClass('is-open').prop('inert', false).find('input').trigger('focus');
					return;
				}
				custom.removeClass('is-open').prop('inert', true).find('input').val('');
				configurator.sendSelectionToServer(question.data('questionId'), this.value);
			});

			cbj(document).on('input', '.question.type-choices .configbox-choice-custom-field', function() {
				const questionId = cbj(this).closest('.question').data('questionId');
				const field = this;
				configurator.scheduleSelectionSend(questionId, function() {
					configurator.sendSelectionToServer(questionId, field.value);
				}, TYPING_DELAY);
			});

		},

		onSystemSelectionChange: function(event, questionId, selection) {
			const question = configurator.getQuestionDiv(questionId);
			if (!question.is('.type-choices')) {
				return;
			}
			const fields = question.find('.configbox-choice-field');
			const chip = fields.filter(function() {
				return this.value === String(selection);
			});
			const isCustom = (selection !== null && selection !== '' && chip.length === 0);
			fields.prop('checked', false);
			(isCustom ? fields.filter('[value="custom"]') : chip).prop('checked', true);
			question.find('.configbox-choice-custom').toggleClass('is-open', isCustom).prop('inert', !isCustom);
			question.find('.configbox-choice-custom-field').val(isCustom ? selection : '');
		},

		onQuestionActivation: function(event, questionId) {
			configurator.getQuestionDiv(questionId).find('input').prop('disabled', false);
		},

		onQuestionDeactivation: function(event, questionId) {
			const question = configurator.getQuestionDiv(questionId);
			question.find('input').prop('disabled', true);
			question.find('.configbox-choice-field').prop('checked', false);
			question.find('.configbox-choice-custom-field').val('');
		},

		onValidationChange: function(event, questionId, minMax) {
			configurator.getQuestionDiv(questionId).find('.configbox-choice-field:not([value="custom"])').each(function() {
				const value = parseFloat(this.value);
				this.disabled = (minMax.minval !== null && value < minMax.minval) || (minMax.maxval !== null && value > minMax.maxval);
			});
		},

	});

	/**
	 * Text box and text area: the answer is stored once the customer stops typing ('input', not
	 * 'keyup': a paste, autofill or an IME commit fires no keyup). A text box that is the cart
	 * quantity has − and + buttons.
	 * @param {string} type
	 */
	const defineTextType = function(type) {

		configurator.defineQuestionType(type, {

			init: function() {

				cbj(document).on('input', '.question.type-' + type + ' .cb-field', function() {
					const questionId = cbj(this).closest('.question').data('questionId');
					const field = this;
					configurator.scheduleSelectionSend(questionId, function() {
						configurator.sendSelectionToServer(questionId, field.value);
					}, TYPING_DELAY);
				});

				cbj(document).on('click', '.question.type-' + type + ' .trigger-step-up, .question.type-' + type + ' .trigger-step-down', function() {
					const field = document.getElementById(this.getAttribute('aria-controls'));
					const step = cbj(this).hasClass('trigger-step-up') ? 1 : -1;
					field.value = Math.max(1, (parseInt(field.value, 10) || 0) + step);
					field.dispatchEvent(new Event('input', {bubbles: true}));
				});

			},

			onSystemSelectionChange: function(event, questionId, selection) {
				if (configurator.getQuestionDiv(questionId).is('.type-' + type)) {
					cbj('#input-question-' + questionId).val(selection);
				}
			},

			onQuestionActivation: function(event, questionId) {
				configurator.getQuestionDiv(questionId).find('.cb-field, .cb-field-btn').prop('disabled', false);
			},

			onQuestionDeactivation: function(event, questionId) {
				configurator.getQuestionDiv(questionId).find('.cb-field, .cb-field-btn').prop('disabled', true);
				cbj('#input-question-' + questionId).val('');
			},

		});

	};

	defineTextType('textbox');
	defineTextType('textarea');

	// Shows a text with calculated values and asks nothing: configurator.processDisplayValues keeps the values current
	configurator.defineQuestionType('calculatedinfo', {});

	/**
	 * Whether a slider's number box holds a number within the range's limits (which rules move).
	 * @param {HTMLInputElement} field .cb-slider-input
	 * @param {HTMLInputElement} range .cb-slider
	 * @returns {boolean}
	 */
	const isInRange = function(field, range) {
		const text = field.value.trim().replace(',', '.');
		const value = Number(text);
		return text !== '' && Number.isFinite(value) && value >= Number(range.min) && value <= Number(range.max);
	};

	/**
	 * Slider: the range and the number box follow each other; the limits under the range follow
	 * the rules. A number outside the limits (or no number) is not sent: leaving the box or
	 * pressing Enter says so under the question, the range stays on the last valid value, and so
	 * do the configuration and its price.
	 */
	const questionSlider = configurator.defineQuestionType('slider', {

		init: function() {

			cbj(document).on('input', '.question.type-slider .cb-slider', function() {
				const question = cbj(this).closest('.question');
				question.find('.cb-slider-input').val(this.value);
				configurator.setEntryRejected(question.data('questionId'), false);
				configurator.clearValidationError(question.data('questionId'));
			});

			cbj(document).on('change', '.question.type-slider .cb-slider', function() {
				const question = cbj(this).closest('.question');
				// Back on the stored value: nothing to send, unless another value may have been stored since
				if (String(question.data('selection')) !== this.value || configurator.hasUnsavedSelections(question.data('questionId'))) {
					configurator.sendSelectionToServer(question.data('questionId'), this.value);
				}
			});

			cbj(document).on('input', '.question.type-slider .cb-slider-input', function() {
				const question = cbj(this).closest('.question');
				const questionId = question.data('questionId');
				const range = question.find('.cb-slider').get(0);
				if (!isInRange(this, range)) {
					// Perhaps on the way to a valid number ("2" of "250"): nothing is sent, and the
					// box is judged when the visitor leaves it
					configurator.cancelScheduledSelectionSend(questionId);
					return;
				}
				const value = this.value.trim().replace(',', '.');
				range.value = value;
				configurator.setEntryRejected(questionId, false);
				configurator.clearValidationError(questionId);
				configurator.scheduleSelectionSend(questionId, function() {
					configurator.sendSelectionToServer(questionId, value);
				}, TYPING_DELAY);
			});

			cbj(document).on('change', '.question.type-slider .cb-slider-input', function() {
				questionSlider.judgeNumberBox(cbj(this).closest('.question'));
			});

			cbj(document).on('keydown', '.question.type-slider .cb-slider-input', function(event) {
				if (event.key === 'Enter') {
					questionSlider.judgeNumberBox(cbj(this).closest('.question'));
				}
			});

		},

		/**
		 * Shows the range error for a number box out of the limits, puts the range back on the value
		 * the configuration holds, and keeps finishing from going ahead on that value
		 * (configurator.prepareToFinish) while the box says something else.
		 * @param {jQuery} question
		 */
		judgeNumberBox: function(question) {
			const field = question.find('.cb-slider-input').get(0);
			const range = question.find('.cb-slider').get(0);
			if (isInRange(field, range)) {
				return;
			}
			const unit = field.getAttribute('data-unit') || '';
			const message = String(field.getAttribute('data-range-error'))
				.replace('{min}', range.min + unit)
				.replace('{max}', range.max + unit);
			const selection = question.data('selection');
			if (selection !== null && selection !== undefined && selection !== '') {
				range.value = selection;
			}
			configurator.setEntryRejected(question.data('questionId'), true);
			configurator.showValidationError(question.data('questionId'), message);
		},

		onSystemSelectionChange: function(event, questionId, selection) {
			const question = configurator.getQuestionDiv(questionId);
			if (question.is('.type-slider')) {
				question.find('.cb-slider, .cb-slider-input').val(selection);
			}
		},

		onQuestionActivation: function(event, questionId) {
			configurator.getQuestionDiv(questionId).find('.cb-slider, .cb-slider-input').prop('disabled', false);
		},

		onQuestionDeactivation: function(event, questionId) {
			configurator.getQuestionDiv(questionId).find('.cb-slider, .cb-slider-input').prop('disabled', true);
		},

		onValidationChange: function(event, questionId, minMax) {
			const question = configurator.getQuestionDiv(questionId);
			if (!question.is('.type-slider')) {
				return;
			}
			if (minMax.minval !== null) {
				question.find('.cb-slider').attr('min', minMax.minval);
				question.find('.cb-slider-min').text(minMax.minval);
			}
			if (minMax.maxval !== null) {
				question.find('.cb-slider').attr('max', minMax.maxval);
				question.find('.cb-slider-max').text(minMax.maxval);
			}
		},

	});

	/**
	 * Calendar: jQuery UI's datepicker, opened under the field by its button.
	 */
	const questionCalendar = configurator.defineQuestionType('calendar', {

		init: function() {

			cbj(document).on('click', '.question.type-calendar .trigger-show-calendar', function() {
				questionCalendar.toggle(cbj(this).closest('.question'));
			});

			// A click outside the field and its calendar closes it; so does Escape, which gives the
			// focus back to the button
			cbj(document).on('click', function(event) {
				cbj('.question.type-calendar').each(function() {
					const field = this.querySelector('.cb-panel-field');
					if (field && !field.contains(event.target) && document.body.contains(event.target)) {
						questionCalendar.close(cbj(this), false);
					}
				});
			});

			cbj(document).on('keydown', '.question.type-calendar .cb-panel-field', function(event) {
				if (event.key === 'Escape') {
					questionCalendar.close(cbj(this).closest('.question'), true);
				}
			});

		},

		/**
		 * @param {jQuery} question
		 * @param {boolean} focusButton
		 */
		close: function(question, focusButton) {
			const picker = question.find('.cb-calendar');
			if (!picker.hasClass('hasDatepicker')) {
				return;
			}
			picker.datepicker('destroy');
			const button = question.find('button.trigger-show-calendar').attr('aria-expanded', 'false');
			if (focusButton) {
				button.trigger('focus');
			}
		},

		/**
		 * Notes an earliest or latest date for the next opening of the calendar, applies it to an open one
		 * and says it in the hint under the field.
		 * @param {jQuery} question
		 * @param {string} side - min or max
		 * @param {?string} date - YYYY-MM-DD, empty for no limit
		 */
		setLimit: function(question, side, date) {

			question.attr('data-' + side + '-date', date || '');

			const picker = question.find('.cb-calendar');
			if (picker.hasClass('hasDatepicker')) {
				// Setting an option writes the picker's date into the field - it keeps what it said
				const display = question.find('input.trigger-show-calendar');
				const shown = display.val();
				picker.datepicker('option', side + 'Date', date || null);
				display.val(shown);
			}

			const hint = question.find((side === 'min') ? '.cb-earliest-date' : '.cb-latest-date');
			hint.prop('hidden', !date);

			if (date) {
				cbrequire(['cbj.ui'], function() {
					const day = cbj.datepicker.parseDate('yy-mm-dd', date);
					hint.find('.cb-limit-date').text(cbj.datepicker.formatDate(configurator.getConfiguratorData('dateFormat'), day, question.data('locale')));
				});
			}

		},

		/**
		 * Opens the calendar, or closes it when it is open.
		 * @param {jQuery} question
		 */
		toggle: function(question) {

			if (question.hasClass('non-applying-question')) {
				return;
			}

			cbrequire(['cbj.ui'], function() {

				const questionId = question.data('questionId');
				const picker = cbj('#input-' + questionId);
				const button = question.find('button.trigger-show-calendar');

				if (picker.hasClass('hasDatepicker')) {
					picker.datepicker('destroy');
					button.attr('aria-expanded', 'false');
					return;
				}

				cbj.datepicker.setDefaults(question.data('locale'));

				const parameters = {
					dateFormat: 'yy-mm-dd',
					altField: '#input-display-' + questionId,
					altFormat: configurator.getConfiguratorData('dateFormat'),
					minDate: question.attr('data-min-date') || null,
					maxDate: question.attr('data-max-date') || null,
					onSelect: function(date) {
						picker.datepicker('destroy');
						button.attr('aria-expanded', 'false').trigger('focus');
						configurator.sendSelectionToServer(questionId, date);
					},
				};

				const firstDay = configurator.getQuestionPropValue(questionId, 'calendar_first_day');
				if (firstDay === 'sunday' || firstDay === 'monday') {
					parameters.firstDay = (firstDay === 'monday') ? 1 : 0;
				}

				// Opening is not choosing: jQuery UI writes the date it shows into the field (altField)
				// as it starts - today's, or none - so the field keeps what it said
				const display = cbj('#input-display-' + questionId);
				const shown = display.val();
				picker.datepicker(parameters);
				if (question.data('selection')) {
					picker.datepicker('setDate', question.data('selection'));
				}
				display.val(shown);
				button.attr('aria-expanded', 'true');

			});

		},

		// The store set a date, or took one out that a limit no longer allows: the field says so, open or not
		onSystemSelectionChange: function(event, questionId, selection, outputValue) {
			const picker = cbj('#question-' + questionId + '.type-calendar #input-' + questionId);
			if (picker.hasClass('hasDatepicker')) {
				picker.datepicker('setDate', selection);
			}
			cbj('#input-display-' + questionId).val(selection ? outputValue : '');
		},

		onQuestionActivation: function(event, questionId) {
			configurator.getQuestionDiv(questionId).find('.trigger-show-calendar').prop('disabled', false);
		},

		onQuestionDeactivation: function(event, questionId) {
			const question = configurator.getQuestionDiv(questionId);
			const picker = cbj('#input-' + questionId);
			if (picker.hasClass('hasDatepicker')) {
				picker.datepicker('destroy');
			}
			question.find('.trigger-show-calendar').prop('disabled', true).filter('button').attr('aria-expanded', 'false');
			cbj('#input-display-' + questionId).val('');
		},

		onValidationChange: function(event, questionId, minMax) {
			const question = configurator.getQuestionDiv(questionId);
			questionCalendar.setLimit(question, 'min', minMax.minval);
			questionCalendar.setLimit(question, 'max', minMax.maxval);
		},

	});

	/** A colour as the hex field takes it: #RRGGBB */
	const HEX_COLOR = /^#[0-9a-f]{6}$/i;

	/**
	 * Colour picker: the swatch opens Spectrum's picker under the field (Escape closes it); the hex
	 * field takes a typed colour - one that is not a colour is not sent: leaving the field or pressing
	 * Enter says so under the question, and the stored colour stays; the eyedropper (where the browser
	 * has one) picks a colour from the screen.
	 */
	const questionColorpicker = configurator.defineQuestionType('colorpicker', {

		init: function() {

			cbrequire(['kenedo', 'configbox/server'], function(kenedo, server) {
				kenedo.addStylesheet(server.config.urlSystemAssets + '/kenedo/external/jquery.spectrum-2.0.10/spectrum.min.css');
			});

			cbj(document).on('click', '.question.type-colorpicker .trigger-show-colorpicker', function() {
				questionColorpicker.setOpen(cbj(this).closest('.question'), this.getAttribute('aria-expanded') !== 'true');
			});

			// Escape closes an open picker from its question's controls - or from nowhere in particular
			// (a drag in the picker leaves the focus on the page) - and the focus goes to its swatch
			cbj(document).on('keydown', function(event) {
				if (event.key !== 'Escape') {
					return;
				}
				cbj('.question.type-colorpicker .trigger-show-colorpicker[aria-expanded="true"]').each(function() {
					const question = cbj(this).closest('.question');
					if (question.get(0).contains(document.activeElement) || document.activeElement === document.body) {
						event.preventDefault();
						questionColorpicker.setOpen(question, false);
						this.focus();
					}
				});
			});

			cbj(document).on('input', '.question.type-colorpicker .color-picker-hex', function() {
				if (HEX_COLOR.test(this.value.trim())) {
					questionColorpicker.setColor(cbj(this).closest('.question'), this.value.trim(), TYPING_DELAY);
				}
				else {
					// Perhaps on the way to a colour ("#0E5"): nothing is sent, and the field is judged
					// when the visitor leaves it
					configurator.cancelScheduledSelectionSend(cbj(this).closest('.question').data('questionId'));
				}
			});

			cbj(document).on('change', '.question.type-colorpicker .color-picker-hex', function() {
				questionColorpicker.judgeHexField(cbj(this).closest('.question'));
			});

			cbj(document).on('keydown', '.question.type-colorpicker .color-picker-hex', function(event) {
				if (event.key === 'Enter') {
					questionColorpicker.judgeHexField(cbj(this).closest('.question'));
				}
			});

			cbj(document).on('click', '.question.type-colorpicker .trigger-pick-screen-color', function() {
				const question = cbj(this).closest('.question');
				new window.EyeDropper().open().then(function(result) {
					questionColorpicker.setColor(question, result.sRGBHex, 0);
				}, function() {
					// Escape: nothing picked
				});
			});

		},

		initEach: function() {

			if ('EyeDropper' in window) {
				cbj('.question.type-colorpicker .trigger-pick-screen-color').prop('hidden', false);
			}

			cbrequire(['cbj.spectrum'], function() {
				cbj('.question.type-colorpicker .spectrum-input:not(.initialized)').addClass('initialized').each(function() {
					const question = cbj(this).closest('.question');
					cbj(this).spectrum({
						flat: true,
						showInput: false,
						showButtons: false,
						showAlpha: false,
						showPalette: false,
						showSelectionPalette: false,
						allowEmpty: false,
						preferredFormat: 'hex',
						containerClassName: 'cb-spectrum',
						change: function(color) {
							questionColorpicker.setColor(question, color.toHexString(), 0, true);
						},
						move: function(color) {
							questionColorpicker.setColor(question, color.toHexString(), TYPING_DELAY, true);
						},
					});
				});
			});

		},

		/**
		 * Shows a colour in the swatch, the hex field and the picker, and stores it.
		 * @param {jQuery} question
		 * @param {string} hex
		 * @param {number} delay ms before storing (0: at once)
		 * @param {boolean=} fromPicker The picker already shows it
		 */
		setColor: function(question, hex, delay, fromPicker) {
			const questionId = question.data('questionId');
			questionColorpicker.clearRejection(question);
			question.find('.color-picker-output').css('background-color', hex);
			question.find('.color-picker-hex').not(':focus').val(hex);
			if (!fromPicker) {
				questionColorpicker.setPickerColor(question, hex);
			}
			configurator.scheduleSelectionSend(questionId, function() {
				configurator.sendSelectionToServer(questionId, hex);
			}, delay);
		},

		/**
		 * Shows a colour in the picker. Its script loads on its own (initEach): until then the colour
		 * waits in the picker's field, which it starts from.
		 * @param {jQuery} question
		 * @param {string} hex
		 */
		setPickerColor: function(question, hex) {
			const input = question.find('.spectrum-input');
			if (input.is('.initialized')) {
				input.spectrum('set', hex);
			}
			else {
				input.val(hex || '');
			}
		},

		/**
		 * @param {jQuery} question
		 * @param {boolean} open
		 */
		setOpen: function(question, open) {
			const swatch = question.find('.trigger-show-colorpicker').attr('aria-expanded', String(open));
			cbj('#' + swatch.attr('aria-controls')).prop('hidden', !open);
			if (open) {
				// A picker set while hidden draws its handles once it has a size
				question.find('.spectrum-input.initialized').spectrum('reflow');
			}
		},

		/**
		 * Judges the hex field when it is left: a colour is fine (it is stored as it is typed); an
		 * emptied field takes the stored colour back; anything else shows the field's data-hex-error
		 * and keeps finishing from going ahead (configurator.prepareToFinish) while the field says
		 * something else than the stored colour. A template without the message takes the stored
		 * colour back instead.
		 * @param {jQuery} question
		 */
		judgeHexField: function(question) {
			const questionId = question.data('questionId');
			const field = question.find('.color-picker-hex').get(0);
			const text = field.value.trim();
			if (HEX_COLOR.test(text)) {
				return;
			}
			const message = field.getAttribute('data-hex-error');
			if (text === '' || !message) {
				field.value = question.data('selection') || '';
				questionColorpicker.clearRejection(question);
				return;
			}
			configurator.setEntryRejected(questionId, true);
			configurator.showValidationError(questionId, message);
		},

		/**
		 * @param {jQuery} question
		 */
		clearRejection: function(question) {
			configurator.setEntryRejected(question.data('questionId'), false);
			configurator.clearValidationError(question.data('questionId'));
		},

		onSystemSelectionChange: function(event, questionId, selection) {
			const question = configurator.getQuestionDiv(questionId);
			if (!question.is('.type-colorpicker')) {
				return;
			}
			// The field shows the stored colour again: nothing of a refused entry is left
			questionColorpicker.clearRejection(question);
			question.find('.color-picker-output').css('background-color', selection || 'transparent');
			question.find('.color-picker-hex').val(selection || '');
			questionColorpicker.setPickerColor(question, selection);
		},

		onQuestionActivation: function(event, questionId) {
			configurator.getQuestionDiv(questionId).find('button, .cb-field').prop('disabled', false);
		},

		onQuestionDeactivation: function(event, questionId) {
			const question = configurator.getQuestionDiv(questionId);
			question.find('button, .cb-field').prop('disabled', true);
			questionColorpicker.setOpen(question, false);
			questionColorpicker.clearRejection(question);
			question.find('.color-picker-output').css('background-color', 'transparent');
			question.find('.color-picker-hex').val('');
		},

	});

	/**
	 * RAL colour picker: a dialog with the colour groups as chips and the colours as swatches.
	 */
	const questionRalColorpicker = configurator.defineQuestionType('ralcolorpicker', {

		init: function() {

			cbj(document).on('click', '.question.type-ralcolorpicker .trigger-show-ralcolorpicker', function() {
				const trigger = this;
				const modalElement = document.getElementById(this.getAttribute('aria-controls'));
				// The focus goes to the chosen colour - or, when it is filtered out or none is chosen,
				// to the chosen group - not to the dialog itself
				modalElement.addEventListener('shown.bs.modal', function() {
					const chosen = modalElement.querySelector('.ral-color[aria-pressed="true"]:not([hidden])');
					(chosen || modalElement.querySelector('.trigger-filter-ral-colors[aria-pressed="true"]') || modalElement.querySelector('.trigger-filter-ral-colors')).focus();
				}, {once: true});
				// Opened from script, so Bootstrap does not know where the focus came from: give it back
				modalElement.addEventListener('hidden.bs.modal', function() {
					trigger.focus();
				}, {once: true});
				cbrequire(['bootstrap'], function(bootstrap) {
					bootstrap.Modal.getOrCreateInstance(modalElement).show();
				});
			});

			cbj(document).on('click', '.question.type-ralcolorpicker .trigger-filter-ral-colors', function() {
				const groupId = parseInt(this.getAttribute('data-group-id'));
				const question = cbj(this).closest('.question');
				question.find('.trigger-filter-ral-colors').attr('aria-pressed', 'false');
				this.setAttribute('aria-pressed', 'true');
				question.find('.ral-color').each(function() {
					this.hidden = (groupId !== 0 && parseInt(this.getAttribute('data-group-id')) !== groupId);
				});
			});

			// The line under the swatches names the colour pointed at or focused, and the chosen one
			// (or "Please choose") otherwise
			cbj(document).on('mouseenter focus', '.question.type-ralcolorpicker .ral-color', function() {
				cbj(this).closest('.modal').find('.ral-color-name').text(this.getAttribute('aria-label'));
			});

			cbj(document).on('mouseleave blur', '.question.type-ralcolorpicker .ral-color', function() {
				const modal = cbj(this).closest('.modal');
				const line = modal.find('.ral-color-name');
				const chosen = modal.find('.ral-color[aria-pressed="true"]');
				line.text(chosen.length ? chosen.attr('aria-label') : line.data('placeholder'));
			});

			cbj(document).on('click', '.question.type-ralcolorpicker .trigger-pick-ral-color', function() {
				const question = cbj(this).closest('.question');
				const modalElement = cbj(this).closest('.modal').get(0);
				// The BARE code is stored - "RAL 1000" would reach the engine as floatval("RAL 1000") = 0,
				// worth nothing in calculations and rules. The prefix is presentation.
				const colorId = String(this.getAttribute('data-color-id'));
				questionRalColorpicker.showColor(question, colorId);
				cbrequire(['bootstrap'], function(bootstrap) {
					bootstrap.Modal.getOrCreateInstance(modalElement).hide();
				});
				configurator.sendSelectionToServer(question.data('questionId'), colorId);
			});

		},

		/**
		 * Shows a RAL colour in the field and marks its swatch.
		 * @param {jQuery} question
		 * @param {string} colorId bare code, e.g. "5010" ('' for none)
		 */
		showColor: function(question, colorId) {
			const swatch = question.find('.ral-color[data-color-id="' + colorId + '"]');
			question.find('.ral-color').attr('aria-pressed', 'false');
			swatch.attr('aria-pressed', 'true');
			question.find('.ral-color-input').val(colorId);
			question.find('.ral-color-picker-output .cb-swatch-preview').css('background-color', swatch.data('hex') || 'transparent');
			const text = question.find('.ral-color-picker-text');
			text.text(swatch.length ? swatch.attr('aria-label') : text.data('placeholder') || '');
			const line = question.find('.ral-color-name');
			line.text(swatch.length ? swatch.attr('aria-label') : line.data('placeholder') || '');
		},

		onSystemSelectionChange: function(event, questionId, selection) {
			const question = configurator.getQuestionDiv(questionId);
			if (question.is('.type-ralcolorpicker')) {
				// The stored selection is the bare code; tolerate the legacy 'RAL 1000' form
				questionRalColorpicker.showColor(question, String(selection || '').replace(/^RAL\s*/i, ''));
			}
		},

		onQuestionActivation: function(event, questionId) {
			configurator.getQuestionDiv(questionId).find('.trigger-show-ralcolorpicker').prop('disabled', false);
		},

		onQuestionDeactivation: function(event, questionId) {
			configurator.getQuestionDiv(questionId).find('.trigger-show-ralcolorpicker').prop('disabled', true);
		},

	});

	/**
	 * Upload: the drop zone is the file field's label, so a click opens the file chooser and a drop
	 * hands the file over. The upload is a selection like any other and goes through the
	 * configurator's selection queue, so it never overlaps another selection for the cart position.
	 */
	const questionUpload = configurator.defineQuestionType('upload', {

		init: function() {

			cbj(document).on('click', '.question.type-upload .trigger-remove-file', function() {
				const question = cbj(this).closest('.question');
				questionUpload.showFile(question, '');
				configurator.sendSelectionToServer(question.data('questionId'), '');
			});

			cbj(document).on('change', '.question.type-upload input[type=file]', function() {
				questionUpload.upload(cbj(this).closest('.question'), this.files);
				this.value = '';
			});

			cbj(document).on('dragover dragenter', '.question.type-upload .upload-drop-zone', function(event) {
				event.preventDefault();
				if (cbj(this).closest('.question').hasClass('applying-question')) {
					cbj(this).addClass('is-dragover');
				}
			});

			cbj(document).on('dragleave dragend', '.question.type-upload .upload-drop-zone', function() {
				cbj(this).removeClass('is-dragover');
			});

			cbj(document).on('drop', '.question.type-upload .upload-drop-zone', function(event) {
				event.preventDefault();
				cbj(this).removeClass('is-dragover');
				questionUpload.upload(cbj(this).closest('.question'), event.originalEvent.dataTransfer.files);
			});

			// The selection is the uploaded file's record, whoever made it
			cbj(document).on('cbSelectionChange', questionUpload.onSystemSelectionChange);

		},

		/**
		 * Shows the stored file's name, or that there is none.
		 * @param {jQuery} question
		 * @param {string} fileName
		 */
		showFile: function(question, fileName) {
			question.find('.upload-current-file').prop('hidden', !fileName).find('.file-name').text(fileName);
		},

		/**
		 * @param {jQuery} question
		 * @param {number} percentage
		 */
		showProgress: function(question, percentage) {
			question.find('.drop-zone-percentage').text(percentage + ' %');
			question.find('.drop-zone-progress').css('width', percentage + '%');
			question.find('.upload-progress [role=progressbar]').attr('aria-valuenow', percentage);
		},

		/**
		 * @param {jQuery} question
		 * @param {FileList} files
		 */
		upload: function(question, files) {

			const questionId = question.data('questionId');

			if (question.hasClass('non-applying-question') || files.length === 0) {
				return;
			}

			// The messages come with the drop zone (the server renders them): the configurator has no
			// translations in JS. A file the server would refuse is not sent at all; the server checks
			// the stored file again all the same.
			const zone = question.find('.upload-drop-zone');

			if (files.length !== 1) {
				configurator.showValidationError(questionId, zone.data('oneFileOnly'));
				return;
			}

			const file = files[0];
			const extensions = String(zone.data('extensions') || '').split(',').filter(Boolean);
			const extension = file.name.includes('.') ? file.name.split('.').pop().toLowerCase() : '';

			if (extensions.length && !extensions.includes(extension)) {
				configurator.showValidationError(questionId, zone.data('typeNotAccepted'));
				return;
			}

			const maxBytes = parseInt(zone.data('maxBytes')) || 0;

			if (maxBytes && file.size > maxBytes) {
				configurator.showValidationError(questionId, zone.data('tooLarge'));
				return;
			}

			configurator.clearValidationError(questionId);
			const progress = question.find('.upload-progress');

			// An answer still waiting for its typing delay is sent first, ahead of the upload
			configurator.flushScheduledSelectionSends();

			// Counted like every other selection round-trip (isSettled, the price bar)
			cbj(document).trigger('serverRequestSent');

			progress.prop('hidden', false).find('.upload-progress-name').text(file.name);
			questionUpload.showProgress(question, 0);

			configurator.enqueueSelectionRequest(function(finish) {

				cbrequire(['configbox/server'], function(server) {

					const formData = new FormData();
					const requestData = {
						option: 'com_configbox',
						controller: 'configuratorpage',
						task: 'makeSelection',
						display_mode: 'view_only',
						questionId: questionId,
						selection: JSON.stringify({name: file.name, size: file.size, type: file.type}),
						confirmed: false,
						cart_position_id: configurator.getCartPositionId(),
						productId: configurator.getProductId(),
						pageId: configurator.getPageId(),
					};

					Object.keys(requestData).forEach(function(key) {
						formData.append(key, requestData[key]);
					});
					formData.append('file', file);

					const xhr = new XMLHttpRequest();

					xhr.upload.addEventListener('progress', function(event) {
						if (event.lengthComputable) {
							questionUpload.showProgress(question, Math.floor(event.loaded / event.total * 100));
						}
					});

					xhr.addEventListener('loadend', function() {

						// Release the queue first, whatever came back (see sendSelectionToServer)
						finish();
						progress.prop('hidden', true);

						let data = null;
						try {
							data = JSON.parse(xhr.responseText);
						}
						catch (e) {
							data = null;
						}

						// No JSON (an error page, a dropped connection): the round-trip is over all the same
						if (data === null || typeof data !== 'object') {
							configurator.requestsInFlight = Math.max(0, configurator.requestsInFlight - 1);
							configurator.requestInProgress = (configurator.requestsInFlight > 0);
							configurator.showValidationError(questionId, zone.data('uploadFailed'));
							cbj(document).trigger('cbSelectionRequestFailed');
							if (window.console) {
								window.console.error('ConfigBox: the upload got no usable answer (HTTP ' + xhr.status + ')');
							}
							return;
						}

						if (!data.error) {
							questionUpload.showFile(question, file.name);
						}

						try {
							cbj(document).trigger('serverResponseReceived', [data]);
						}
						catch (e) {
							if (window.console) {
								window.console.error('ConfigBox: a serverResponseReceived handler threw', e);
							}
						}

					});

					xhr.open('post', server.config.urlXhr, true);
					// Marks the request as the page's own XHR. Magento's CSRF check refuses an upload
					// without it (the form key in urlXhr may come from a full-page-cached page).
					xhr.setRequestHeader('X-Requested-With', 'XMLHttpRequest');
					xhr.send(formData);

				});

			});

		},

		onSystemSelectionChange: function(event, questionId, selection) {
			const question = configurator.getQuestionDiv(questionId);
			if (!question.is('.type-upload')) {
				return;
			}
			if (selection) {
				question.data('selection', (typeof selection === 'string') ? JSON.parse(selection) : selection);
			}
			else {
				questionUpload.showFile(question, '');
			}
		},

		onQuestionActivation: function(event, questionId) {
			configurator.getQuestionDiv(questionId).find('input[type=file], .trigger-remove-file').prop('disabled', false);
		},

		onQuestionDeactivation: function(event, questionId) {
			const question = configurator.getQuestionDiv(questionId);
			question.find('input[type=file], .trigger-remove-file').prop('disabled', true);
			questionUpload.showFile(question, '');
		},

	});

});
