/**
 * @module configbox/periodPicker
 *
 * The back office's period picker: shortcut buttons and "Custom", which opens a small box for a
 * first and a last day. Markup: ConfigboxPeriodPickerHelper::render(); look: period-picker.css.
 *
 * The module knows nothing about what a period is FOR. A screen binds a control and is told the
 * chosen period - a shortcut's key, or a range of days as `2026-01-01..2026-03-31` - and does with
 * it what it does: the sales territories map fetches figures, the conversation journal submits its
 * filter form. The screen then says what is on show with mark().
 */
define([], function() {

	"use strict";

	const iso = (date) => date.toISOString().slice(0, 10);

	/**
	 * @exports configbox/periodPicker
	 */
	const module = {

		/**
		 * Wires one picker.
		 *
		 * @param {HTMLElement} control the .cb-period element
		 * @param {function(string)} onChoose called with the chosen period
		 */
		bind: function(control, onChoose) {

			if (!control || control.dataset.periodBound === '1') {
				return;
			}

			control.dataset.periodBound = '1';

			const custom = control.querySelector('.cb-period-custom');
			const popover = control.querySelector('.cb-period-popover');
			const from = popover.querySelector('.cb-period-from');
			const to = popover.querySelector('.cb-period-to');
			const problem = popover.querySelector('.cb-period-problem');

			const close = () => {
				popover.hidden = true;
				custom.setAttribute('aria-expanded', 'false');
			};

			const open = () => {

				const period = control.dataset.period || '';
				const today = new Date();

				// Starts from the days on show, or the last 30.
				if (period.indexOf('..') !== -1) {
					[from.value, to.value] = period.split('..');
				}
				else if (!from.value || !to.value) {
					to.value = iso(today);
					from.value = iso(new Date(today.getTime() - 29 * 86400000));
				}

				from.max = iso(today);
				to.max = iso(today);
				problem.hidden = true;
				popover.hidden = false;
				custom.setAttribute('aria-expanded', 'true');
				from.focus();
			};

			const apply = () => {

				const wrong = (!from.value || !to.value)
					? control.dataset.textIncomplete
					: ((from.value > to.value) ? control.dataset.textBackwards : '');

				if (wrong) {
					problem.textContent = wrong;
					problem.hidden = false;
					return;
				}

				close();
				onChoose(`${from.value}..${to.value}`);
			};

			control.querySelectorAll('.cb-period-option').forEach((button) => {
				button.addEventListener('click', () => {
					close();
					onChoose(button.dataset.period);
				});
			});

			custom.addEventListener('click', () => (popover.hidden ? open() : close()));
			popover.querySelector('.cb-period-apply').addEventListener('click', apply);
			popover.querySelector('.cb-period-cancel').addEventListener('click', () => { close(); custom.focus(); });

			popover.addEventListener('keydown', (event) => {
				if (event.key === 'Escape') {
					close();
					custom.focus();
				}
				else if (event.key === 'Enter' && event.target.tagName === 'INPUT') {
					event.preventDefault();
					apply();
				}
			});

			document.addEventListener('pointerdown', (event) => {
				if (!popover.hidden && !control.contains(event.target)) {
					close();
				}
			});
		},

		/**
		 * Shows which period is on show - a shortcut, or the days chosen.
		 *
		 * @param {HTMLElement} control
		 * @param {string} period
		 * @param {string=} rangeLabel how a range of days reads on the Custom button
		 */
		mark: function(control, period, rangeLabel) {

			const isRange = (period.indexOf('..') !== -1);

			control.querySelectorAll('.cb-period-option').forEach((button) => {
				const active = (button.dataset.period === period);
				button.classList.toggle('active', active);
				button.setAttribute('aria-pressed', active ? 'true' : 'false');
			});

			const custom = control.querySelector('.cb-period-custom');
			custom.classList.toggle('active', isRange);
			custom.setAttribute('aria-pressed', isRange ? 'true' : 'false');
			custom.textContent = isRange ? (rangeLabel || period) : control.dataset.textCustom;

			control.dataset.period = period;
		},

		/**
		 * The spinner next to the buttons, and the buttons out of reach while a choice loads.
		 *
		 * @param {HTMLElement} control
		 * @param {boolean} busy
		 */
		setBusy: function(control, busy) {
			control.querySelector('.cb-period-busy').hidden = !busy;
			control.querySelectorAll('.cb-period-option, .cb-period-custom').forEach((button) => {
				button.disabled = busy;
			});
		}

	};

	return module;

});
