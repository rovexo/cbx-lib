
/**
 * @module configbox/rfq
 *
 * The quotation request (views/rfq): the address, a comment, and Get Quote.
 */
import cbj from 'cbj';
import customerFormPage from 'configbox/customerformpage';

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

export default module;
