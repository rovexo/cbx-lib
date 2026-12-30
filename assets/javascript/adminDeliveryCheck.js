/**
 * @module configbox/adminDeliveryCheck
 *
 * "Ready to go?" in Settings, Shipping (property template deliverycheck, [data-cbx-delivery-check]): the small
 * button after a sentence ("Show them", [data-cbx-delivery-check-toggle]) opens the list below it, and the search
 * box of a long list ([data-cbx-delivery-check-search]) narrows it to the names that hold what was typed. The rows
 * that are buttons themselves are opened by configbox/disclosure.
 *
 * One document-delegated binding, so a form injected later needs no set-up.
 *
 * Hooks: [data-cbx-delivery-check] (the block), [data-cbx-delivery-check-line="<key>"] (a line),
 * [data-cbx-delivery-check-panel], [data-cbx-delivery-check-item], [data-cbx-delivery-check-no-match].
 */
import disclosure from 'configbox/disclosure';

let bound = false;

const module = {

	/** Binds once per page, whoever calls first. */
	initOnce: function() {
		if (bound) {
			return;
		}
		bound = true;

		document.addEventListener('click', (event) => {
			const toggle = event.target.closest?.('[data-cbx-delivery-check-toggle]');
			if (toggle) {
				disclosure.toggle(toggle);
			}
		});

		document.addEventListener('input', (event) => {
			if (event.target.matches?.('[data-cbx-delivery-check-search]')) {
				module.search(event.target);
			}
		});

		// Enter in the search box must not send the settings form
		document.addEventListener('keydown', (event) => {
			if (event.key === 'Enter' && event.target.matches?.('[data-cbx-delivery-check-search]')) {
				event.preventDefault();
			}
		});
	},

	/**
	 * Shows the names of a list that hold what was typed, whatever the case, and says so when none does.
	 * @param {HTMLInputElement} input
	 */
	search: function(input) {
		const panel = input.closest('[data-cbx-delivery-check-panel]');
		if (!panel) {
			return;
		}
		const wanted = input.value.trim().toLocaleLowerCase();
		let shown = 0;
		panel.querySelectorAll('[data-cbx-delivery-check-item]').forEach((item) => {
			const matches = wanted === '' || item.textContent.toLocaleLowerCase().includes(wanted);
			item.hidden = !matches;
			shown += matches ? 1 : 0;
		});
		const none = panel.querySelector('[data-cbx-delivery-check-no-match]');
		if (none) {
			none.hidden = shown !== 0;
		}
	},

};

export default module;
