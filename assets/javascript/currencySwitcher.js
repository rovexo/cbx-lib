/**
 * @module configbox/currencySwitcher
 *
 * The currency block (view blockcurrencies): choosing a currency sends its form, so the page comes back in
 * that currency. A module of its own because the block stands on any page of the site, also where the
 * configurator's script - which used to be the only one to listen - is not loaded.
 */
import cbj from 'cbj';

const module = {

	initCurrencySwitcher() {
		cbj(document).on('change', '.block-currencies select[name="currency_id"]', (event) => {
			// requestSubmit(), not submit(): a submit event, so that a page without its form token yet can hold the
			// form back until it has one (configbox/configurationsession)
			const form = event.currentTarget.form;
			if (typeof form?.requestSubmit === 'function') {
				form.requestSubmit();
			}
			else {
				form?.submit();
			}
		});
	},

};

export default module;
