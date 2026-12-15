/**
 * Property-specific JS for the Kenedo "calculation" property type (the calculation select plus its "join link" that
 * opens a calculation in a modal). The calculationOverride property reuses these handlers, so it declares this module
 * too (the AMD loader de-dupes 'once' calls).
 *
 * Declared by KenedoPropertyCalculation via getJsInitCallsOnce(). The Kenedo view stamps the call onto the view
 * wrapper's data-init-calls-once attribute and the AMD loader in assets/main.js dispatches it - on the initial page
 * load and after every XHR view injection (cbViewInjected). See KenedoProperty for the contract.
 *
 * All handlers are registered via document delegation, so they survive XHR injection and must only be attached once.
 *
 * @module configbox/properties/calculation
 */
define(['cbj', 'configbox/server', 'bootstrap', 'kenedo'], function(cbj, server, bootstrap, kenedo) {

	"use strict";

	/**
	 * @exports configbox/properties/calculation
	 */
	let calculation = {

		initOnce: function() {

			cbj(document).on('change', '.cb-form .calculation-select', function() {

				let select = cbj(this);
				let selectedId = parseInt(select.val());
				let joinLink = select.closest('.select-and-links').find('.trigger-open-join-link-modal');

				joinLink.data('selected-id', selectedId);

				if (selectedId === 0) {
					joinLink.text(joinLink.data('link-text-new'));
				}
				else {
					joinLink.text(joinLink.data('link-text-open'));
				}

			});

			cbj(document).on('click', '.trigger-open-join-link-modal', function() {

				let btn = cbj(this);

				if (btn.hasClass('disabled')) {
					return;
				}
				btn.addClass('disabled');

				let wrapper = btn.closest('.select-and-links');
				let parentForm = btn.closest('.cb-form');

				let modalParent = kenedo.getModalParent();
				let modal = modalParent.children('.join-link-modal');

				if (modal.length === 0) {

					modal = wrapper.find('.join-link-modal').appendTo(modalParent);

					let nativeModal = modal.get(0);

					let modalsToShowAfterHide;

					nativeModal.addEventListener('show.bs.modal', function() {
						modalsToShowAfterHide = cbj(this).siblings('.modal:visible')
						modalsToShowAfterHide.each(function() {
							let native = cbj(this).get(0);
							bootstrap.Modal.getInstance(native).hide();
						});
					});

					nativeModal.addEventListener('hidden.bs.modal', function() {
						modalsToShowAfterHide.each(function() {
							let native = cbj(this).get(0);
							let bsModal = new bootstrap.Modal(native);
							if (bsModal) {
								bsModal.show();
							}
						});
					});

				}

				let requestData = btn.data('request-data');
				requestData.id = btn.data('selected-id');

				// A calculation (its formula editor, matrix or code) takes the viewport less a margin
				// (admin.css .cb-modal--editor); the class follows what this open shows.
				modal.toggleClass('cb-modal--editor', btn.data('controller') === 'admincalculations');

				server.injectHtml(
					modal.find('.modal-content'),
					btn.data('controller'),
					btn.data('task'),
					btn.data('request-data'),
					function() {

						btn.removeClass('disabled');

						let nativeModal = modal.get(0);
						let bsModal = new bootstrap.Modal(nativeModal, {keyboard: false});
						if (bsModal) {
							bsModal.show();
						}

						cbj('html, body').animate({
							scrollTop: 0
						}, 100);

						// Remember which dropdown this modal was opened for. The after-save handler is
						// registered once (below), so the per-open context has to live on the element
						// rather than in a closure - otherwise every modal open would leak a handler.
						modal.data('cb-calc-context', {parentForm: parentForm, btn: btn});
					}
				);

			});

		}

	};

	/**
	 * Runs after any successful form save. When the saved form is a calculation opened from a
	 * calculation-select property, the newly inserted calculation is added to that dropdown and
	 * selected.
	 *
	 * Registered once. This used to bind `cbFormTaskResponseReceived` to each modal's form on every
	 * open, and parse the raw response itself.
	 */
	kenedo.registerAfterFormSave(function(form, task, response) {

		if (task !== 'store' && task !== 'apply') {
			return;
		}

		// data.wasInsert, not a top-level wasInsert: the payload lives under `data` now.
		if (!response.data.wasInsert) {
			return;
		}

		const context = form.closest('.modal').data('cb-calc-context');

		if (!context) {
			return;
		}

		const record = response.data.record || {};

		// Offer the new calculation everywhere this form lists them...
		context.parentForm.find('select.calculation-select').each(function() {
			cbj(this).append('<option value="' + response.data.id + '">' + record.name + '</option>');
			if (this.tomselect) {
				this.tomselect.sync();
			}
		});

		// ...and select it in the one that opened the modal.
		const nameFormControl = context.btn.data('name-form-control');

		if (!nameFormControl) {
			return;
		}

		const targetSelect = context.parentForm.find('select[name=' + nameFormControl + ']');
		targetSelect.val(response.data.id);

		const tsEl = targetSelect.get(0);
		if (tsEl && tsEl.tomselect) {
			tsEl.tomselect.setValue(response.data.id, true);
		}

		targetSelect.trigger('change');

	});

	return calculation;

});
