/**
 * @module configbox/currencySwitcher
 *
 * The currency block (view blockcurrencies): choosing a currency sends its form, so the page comes back in
 * that currency. A module of its own because the block stands on any page of the site, also where the
 * configurator's script - which used to be the only one to listen - is not loaded.
 */
define(['cbj'], function(cbj) {
	'use strict';

	const module = {

		initCurrencySwitcher() {
			cbj(document).on('change', '.block-currencies select[name="currency_id"]', (event) => {
				event.currentTarget.form?.submit();
			});
		},

	};

	return module;
});
