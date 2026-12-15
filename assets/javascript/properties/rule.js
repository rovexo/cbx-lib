/**
 * Property-specific JS for the Kenedo "rule" property type.
 *
 * This module is declared by KenedoPropertyRule via getJsInitCallsOnce()/getJsInitCallsEach(). The Kenedo view stamps
 * those calls onto the view wrapper's data-init-calls-* attributes and the AMD loader in assets/main.js dispatches them
 * - on the initial page load and after every XHR view injection (cbViewInjected). See KenedoProperty for the contract.
 *
 * @module kenedo/properties/rule
 */
define(['cbj', 'bootstrap', 'kenedo'], function(cbj, bootstrap, kenedo) {

	"use strict";

	let clipboard = {

		hasRule: function() {
			return clipboard.getRule() !== null;
		},

		setRule: function(ruleData) {
			window.sessionStorage.setItem('clipboardRule', JSON.stringify(ruleData));
		},

		getRule: function() {
			let json = window.sessionStorage.getItem('clipboardRule');

			if (json === null) {
				return null;
			}
			else {
				return JSON.parse(json);
			}
		}

	};

	/**
	 * @exports kenedo/properties/rule
	 */
	let rule = {

		/**
		 * Runs once per page load. Registers the document-delegated handlers for the rule property. Delegation means
		 * these survive XHR view injection, so they must only be attached a single time (the AMD loader de-dupes
		 * 'once' calls for us).
		 */
		initOnce: function() {

			cbj(document).on('click', '.trigger-delete-rule', function() {
				cbj(this).closest('.cb-field').find('.data-field').val('').trigger('change');
				cbj(this).closest('.cb-field').find('.rule-wrapper').removeClass('has-rule').addClass('has-no-rule');
			});

			cbj(document).on('click', '.trigger-copy-rule', function() {
				let wrapper = cbj(this).closest('.rule-wrapper');

				let clipboardData = {
					productId: wrapper.find('.data-field').data('product-id'),
					ruleJson: wrapper.find('.data-field').val(),
					ruleHtml: wrapper.find('.rule-html').html()
				};

				clipboard.setRule(clipboardData);
				cbj('.trigger-paste-rule').show();

			});

			cbj(document).on('click', '.trigger-paste-rule', function() {

				if (clipboard.hasRule() === false) {
					return;
				}

				let clipboardData = clipboard.getRule();

				let wrapper = cbj(this).closest('.rule-wrapper');

				let productId = wrapper.find('.data-field').data('product-id');

				if (parseInt(clipboardData.productId) !== parseInt(productId)) {
					window.alert('Rule in clipboard is for another product');
					return;
				}

				wrapper.find('.data-field').val(clipboardData.ruleJson);
				wrapper.find('.rule-html').html(clipboardData.ruleHtml);
				wrapper.removeClass('has-no-rule').addClass('has-rule');

			});

			cbj(document).on('click', '.trigger-edit-rule', function() {

				let btn = cbj(this);
				let dataField = btn.closest('.cb-field').find('.data-field');
				let url = dataField.data('editor-url');

				let modalParent = kenedo.getModalParent();
				let modal = modalParent.children('.rule-editor-modal');

				if (modal.length === 0) {

					modal = btn.closest('.cb-field').find('.rule-editor-modal').appendTo(modalParent);
					let modalsToShowAfterHide;
					let nativeModal = modal.get(0);

					nativeModal.addEventListener('show.bs.modal', function() {
						modalsToShowAfterHide = cbj(this).siblings('.modal:visible');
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

				let data = {
					usageIn: dataField.data('usage-in'),
					productId: dataField.data('product-id'),
					pageId: dataField.data('page-id'),
					headingNormal: dataField.data('heading-normal') || '',
					headingNegated: dataField.data('heading-negated') || '',
					rule: dataField.val()
				};

				modal.find('.modal-content').html('');

				let nativeModal = modal.get(0);

				nativeModal.addEventListener('show.bs.modal', function() {
					modal.find('.modal-content').load(url, data, function() {
						modal.data('form-property', btn.closest('.cb-field'));
						cbj(document).trigger('cbViewInjected');
					});
				}, { once: true });

				new bootstrap.Modal(nativeModal).show();

			});

		},

		/**
		 * Runs each time a view with a rule property is shown (page load and every XHR injection). Sets the paste
		 * button's visibility from the current clipboard state. Scoped to the injected view.
		 * @param {jQuery} view
		 */
		initEach: function(view) {
			if (clipboard.hasRule()) {
				view.find('.rule-wrapper .trigger-paste-rule').show();
			}
			else {
				view.find('.rule-wrapper .trigger-paste-rule').hide();
			}
		}

	};

	return rule;

});
