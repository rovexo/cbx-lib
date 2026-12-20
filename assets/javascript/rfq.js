/* global define: false */

/**
 * @module configbox/rfq
 *
 * The quotation request (views/rfq): the address, a comment, and Get Quote.
 */
define(['cbj', 'configbox/customerformpage'], function(cbj, customerFormPage) {

	"use strict";

	/**
	 * @exports configbox/rfq
	 */
	const module = {

		initRfqPage: function() {
			cbj(document).on('click', '.view-rfq .trigger-request-quotation', module.onQuoteRequested);
		},

		onQuoteRequested: function() {
			const view = this.closest('.view-rfq');
			customerFormPage.submit(this, view, 'rfq', 'processQuotationRequest', {
				comment: view.querySelector('#comment')?.value ?? '',
			});
		}

	};

	return module;

});
