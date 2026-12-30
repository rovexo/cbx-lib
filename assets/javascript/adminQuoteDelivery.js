/**
 * @module configbox/adminQuoteDelivery
 *
 * The delivery of a quote on its back-office page (part 'delivery' of the view quote, [data-cbx-quote-delivery]):
 * the two fields of "Another delivery, in my own words" ([data-cbx-quote-delivery-custom]) show while that entry is
 * chosen in the list ([data-cbx-quote-delivery-key]), and the button says "Saving…" (its data-cbx-busy-label) once
 * the form is sent. One document-delegated binding, so a page injected later needs no set-up.
 */
let bound = false;

const module = {

	/** Binds once per page and puts every block on the page in its state. */
	initOnce: function() {
		if (!bound) {
			bound = true;
			document.addEventListener('change', (event) => {
				if (event.target.matches?.('[data-cbx-quote-delivery-key]')) {
					module.apply(event.target.closest('[data-cbx-quote-delivery]'));
				}
			});
			document.addEventListener('submit', (event) => {
				const button = event.target.matches?.('.cb-quote-delivery-form') ? event.target.querySelector('.cb-quote-delivery-save') : null;
				if (!button) {
					return;
				}
				if (button.getAttribute('aria-busy') === 'true') {
					event.preventDefault();
					return;
				}
				button.setAttribute('aria-busy', 'true');
				button.textContent = button.dataset.cbxBusyLabel ?? button.textContent;
			});
		}
		document.querySelectorAll('[data-cbx-quote-delivery]').forEach((block) => module.apply(block));
	},

	/**
	 * @param {Element|null} block
	 */
	apply: function(block) {
		const custom = block?.querySelector('[data-cbx-quote-delivery-key]')?.value === 'custom';
		block?.querySelectorAll('[data-cbx-quote-delivery-custom]').forEach((field) => { field.hidden = !custom; });
	},

};

export default module;
