/**
 * Property-specific JS for the Kenedo "dropdown" property type.
 *
 * Declared by KenedoPropertyDropdown via getJsInitCallsEach(). The Kenedo view stamps the call onto the view wrapper's
 * data-init-calls-each attribute and the AMD loader in assets/main.js dispatches it - on the initial page load and after
 * every XHR view injection (cbViewInjected). See KenedoProperty for the contract.
 *
 * Enhances the property's <select> with Tom Select (Bootstrap 5 theme). The list-filter, join and generic
 * .make-me-chosen selects are NOT this property's concern and keep their own init in admin.js. (The frontend still uses
 * Chosen; only the admin was swapped in Slice 5.)
 *
 * @module configbox/properties/dropdown
 */
define(['cbj', 'configbox/tomselect'], function(cbj, tomselect) {

	"use strict";

	/**
	 * @exports configbox/properties/dropdown
	 */
	let dropdown = {

		/**
		 * Runs each time a view containing a dropdown property is shown. Boots Tom Select on the property selects.
		 * Idempotent: Tom Select stores its instance on element.tomselect, so already-enhanced selects are skipped
		 * (matters because 'each' calls can re-run on XHR re-injection).
		 * @param {jQuery} view
		 */
		initEach: function(view) {

			cbj(view).find('.property-type-dropdown select').each(function() {

				if (this.tomselect) {
					return;
				}

				tomselect.enhance(this);

			});

		}

	};

	return dropdown;

});
