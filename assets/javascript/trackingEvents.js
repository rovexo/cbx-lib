/* global define, window, document */

/**
 * @module configbox/trackingEvents
 *
 * Back office, Conversion tracking > Events: search, period and "More filters", and "Send again" on one event.
 * Hooks: .cb-tracking-filter-form, .trigger-tracking-more, .cb-tracking-more, [data-cb-tracking-filter],
 * .cb-tracking-filter-apply, .trigger-tracking-send-again, .cb-tracking-send-error.
 */
define(['configbox/server', 'configbox/tomselect'], function(server, tomselect) {

	'use strict';

	let bound = false;

	const showMore = function(form, open) {
		form.querySelector('.trigger-tracking-more').setAttribute('aria-expanded', String(open));
		form.querySelector('.cb-tracking-more').hidden = !open;
	};

	/** A ready-made period applies at once; days of one's own have to be entered first */
	const changePeriod = function(select) {
		const form = select.form;
		if (select.value === 'custom') {
			showMore(form, true);
			form.querySelector('[name="te[from]"]').focus();
			return;
		}
		form.querySelectorAll('[name="te[from]"], [name="te[to]"]').forEach((day) => { day.value = ''; });
		form.requestSubmit();
	};

	const setBusy = function(button, busy) {
		button.disabled = busy;
		button.querySelector('.cb-tracking-idle').hidden = busy;
		button.querySelector('.cb-tracking-busy').hidden = !busy;
	};

	const sendAgain = async function(button) {
		const box = document.querySelector('.cb-tracking-send-error');
		box.hidden = true;
		setBusy(button, true);
		try {
			const response = await server.request('admintrackingevents', 'sendAgain', { id: button.dataset.id });
			if (response.ok) {
				window.location.reload();
				return;
			}
			box.textContent = response.errors.join(' ');
			box.hidden = false;
		}
		catch (error) {
			box.textContent = error.message;
			box.hidden = false;
		}
		setBusy(button, false);
	};

	return {

		initOnce: function() {
			if (bound) {
				return;
			}
			bound = true;

			document.addEventListener('submit', (event) => {
				if (!event.target.matches('.cb-tracking-filter-form')) {
					return;
				}
				const button = event.target.querySelector('.cb-tracking-filter-apply');
				button?.querySelector('.spinner-border')?.classList.remove('d-none');
				// After the submit took its values
				window.setTimeout(() => {
					if (button) {
						button.disabled = true;
					}
				}, 0);
			});

			// Back in the browser's history shows the page as it was left
			window.addEventListener('pageshow', (event) => {
				if (event.persisted) {
					document.querySelectorAll('.cb-tracking-filter-apply').forEach((button) => {
						button.disabled = false;
						button.querySelector('.spinner-border')?.classList.add('d-none');
					});
				}
			});

			document.addEventListener('change', (event) => {
				if (event.target.matches('.cb-tracking-filter-form [name="te[period]"]')) {
					changePeriod(event.target);
				}
			});

			document.addEventListener('click', (event) => {
				const more = event.target.closest('.trigger-tracking-more');
				if (more) {
					showMore(more.closest('form'), more.getAttribute('aria-expanded') !== 'true');
				}
				const button = event.target.closest('.trigger-tracking-send-again');
				if (button) {
					sendAgain(button);
				}
			});
		},

		initEach: function() {
			document.querySelectorAll('.cb-tracking-filter-form select[data-cb-tracking-filter]').forEach((select) => {
				tomselect.enhance(select, { allowEmptyOption: true, sortField: '$order' });
			});
		}

	};

});
