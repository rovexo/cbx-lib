/**
 * @module configbox/adminCalculation
 */
define(['cbj', 'configbox/server', 'kenedo', 'configbox/calcEditor', 'configbox/calcmatrix', 'configbox/calcCode'], function(cbj, server, kenedo, calcFormula, calcMatrix, calcCode) {

	"use strict";

	/**
	 * The type whose editor the form should be showing — i.e. whatever the radio says right now.
	 * @type {string|null}
	 */
	let desiredType = null;

	/**
	 * The type whose editor is being fetched at this moment, or null when nothing is in flight.
	 *
	 * TWO LOADS USED TO RACE, AND THE LOSER COULD LAND LAST. Picking a product fires the checked
	 * type's change handler (Matrix, the default) to load its editor; picking a type fires the same
	 * handler for the type actually wanted. Both replaced `.cb-calc-subview` from their own response,
	 * so when the first request was the slower one it overwrote the second — leaving the Matrix
	 * editor on screen with the Code radio checked, and the store handler bound for Code. Whoever hit
	 * it just saw the wrong editor; picking the type again fixed it, which is why it read as a
	 * glitch. It also made the calculation authoring E2E specs intermittently fail.
	 *
	 * Serialising the loads is what fixes it: only one request is ever in flight, and when it lands
	 * we check whether the radio has moved on since and, if so, fetch again. The last choice always
	 * wins, and no response can overwrite a newer one.
	 *
	 * @type {string|null}
	 */
	let loadingType = null;

	/**
	 * @exports configbox/adminCalculation
	 */
	var module = {

		initCalcViewOnce: function(view) {

			// When the user picks a product, then the system shows type and related props
			cbj(document).on('change', '.view-admincalculation .property-name-product_id select', function() {

				if (!cbj(this).val()) {
					return;
				}

				var view = cbj(this).closest('.view-admincalculation');
				view.find('.property-name-type').show();
				view.find('.property-name-type input:checked').change();

			});

			// When the user switches the calculation type, this handler loads the right view for the type
			// Also it sets the handler for the store/apply button
			cbj(document).on('change', '.view-admincalculation .property-name-type input', function() {

				var selectedType = cbj(this).val();

				// Set the store handler
				module.setRecordStoreHandler(selectedType);

				var view = cbj(this).closest('.view-admincalculation');

				desiredType = selectedType;

				// A fetch is already running. It will pick this up when it finishes rather than
				// starting a second one alongside it — see loadingType.
				if (loadingType !== null) {
					return;
				}

				module.loadSubview(view);

			});

		},

		/**
		 * Fetches the editor for `desiredType` into the subview slot, then converges.
		 *
		 * Converging is the whole point: by the time the response lands the radio may have moved on,
		 * so the callback compares what it just loaded against what is wanted now and fetches again if
		 * they differ. That leaves at most one extra request in the racing case and guarantees the
		 * editor on screen is the one the radio says.
		 *
		 * @param {Object} view The `.view-admincalculation` element, as a cbj collection.
		 */
		loadSubview: function(view) {

			const type = desiredType;
			const controller = view.find('.cb-calc-subview').data('controller-' + type);

			if (!controller) {
				throw('Could not determine controller for calc type "' + type + '"');
			}

			const recordId = view.find('input[name=id]').val();
			let productId = view.find('.property-name-product_id select[name=product_id]').val();

			if (!productId) {
				productId = view.find('.property-name-product_id input[name=product_id]').val();
			}

			const targetWrapper = view.find('.cb-calc-subview');

			targetWrapper.empty().html('<i class="fa fa-spinner fa-spin"></i>');

			loadingType = type;

			// Publish the in-flight state. `loadingType` is a closure variable, so without this the
			// convergence above is invisible from outside: a caller could see the wanted editor in the
			// DOM and have no way to know whether one more fetch is still coming, which leaves it
			// SLEEPING for a guessed interval to find out. The class is removed only once the editor
			// on screen is the one wanted - not merely when a response lands - so its absence means
			// converged, not just quiet for a moment.
			view.addClass('calc-subview-loading');

			server.injectHtml(targetWrapper, controller, 'edit', { id: recordId, productId: productId }, function() {

				loadingType = null;

				// The radio moved while this was in flight - go get the one that is wanted now.
				if (desiredType !== null && desiredType !== type) {
					module.loadSubview(view);
					return;
				}

				view.removeClass('calc-subview-loading');

			});

		},

		initCalcViewEach(view) {

			var form = view.find('.cb-form');
			var selectedType = cbj('.view-admincalculation .property-name-type input:checked').val();
			// kenedo binds its task buttons with delegated listeners now, so there is nothing to wait
			// for - no 'have the default handlers been attached yet?' check, no cbDefaultHandlersAttached.
			module.setRecordStoreHandler(selectedType);

		},

		setRecordStoreHandler(type) {

			var wrapper = cbj('.view-admincalculation');

			var applyBtn = wrapper.find('.trigger-kenedo-form-task[data-task=apply]');
			var storeBtn = wrapper.find('.trigger-kenedo-form-task[data-task=store]');

			applyBtn.off('click');
			storeBtn.off('click');

			switch (type) {
				case 'matrix':
					applyBtn.on('click', calcMatrix.onStoreMatrix);
					storeBtn.on('click', calcMatrix.onStoreMatrix);
					break;
				case 'formula':
					applyBtn.on('click', calcFormula.onStoreCalculation);
					storeBtn.on('click', calcFormula.onStoreCalculation);
					break;
				case 'code':
					applyBtn.on('click', kenedo.onFormTaskButtonClicked);
					storeBtn.on('click', kenedo.onFormTaskButtonClicked);
					break;

			}

		}

	};

	return module;

});