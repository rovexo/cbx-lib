/**
 * @module configbox/legalpages
 *
 * The store's legal pages (views withdrawalform, privacypolicy, deliveryinfo, terms, refundpolicy): a button with
 * [data-cb-print] prints the page. Bound once on the document, so a button injected later works too.
 *
 * Event: `cb.legal.print` (bubbling, on the button) before the print dialog opens; preventDefault() stops it.
 *
 * A page opened with [data-cb-autoprint] on its legal page head (?print=1, the checkout dialog's "Print or save as
 * PDF") opens the print dialog by itself.
 *
 * initBusyForms(): a form's submit button with [data-cb-busy-on-submit] turns busy when the form is sent (its
 * .cb-btn-label-busy shows) and cannot be sent twice - the order page's withdrawal confirmation.
 *
 * initDialogLinks(): a link with [data-cb-legal-dialog="KEY"] opens the text in a dialog, copied from the page's
 * <template id="cb-legal-dialog-KEY"> (views/commerce2checkout parts legaldialogs, legaldialog); without the template it
 * keeps opening the page. Event: `cb.legal.dialog` (bubbling, on the link, detail.key) before it opens;
 * preventDefault() lets the link open the page instead.
 */
define(['cbj', 'bootstrap', 'configbox/dialogHost'], function(cbj, bootstrap, dialogHost) {

	"use strict";

	let bound = false;
	let busyBound = false;
	let dialogsBound = false;

	return {

		initPrintButtons: function() {

			if (bound) {
				return;
			}
			bound = true;

			cbj(document).on('click', '[data-cb-print]', function(event) {
				event.preventDefault();
				const printEvent = cbj.Event('cb.legal.print');
				cbj(this).trigger(printEvent);
				if (printEvent.isDefaultPrevented()) {
					return;
				}
				window.print();
			});

			if (document.querySelector('[data-cb-autoprint]')) {
				window.setTimeout(function() { window.print(); }, 300);
			}

		},

		initDialogLinks: function() {

			if (dialogsBound) {
				return;
			}
			dialogsBound = true;

			document.addEventListener('click', function(event) {

				const link = (event.target instanceof Element) ? event.target.closest('[data-cb-legal-dialog]') : null;
				if (!link || event.ctrlKey || event.metaKey || event.shiftKey) {
					return;
				}

				const key = link.getAttribute('data-cb-legal-dialog');
				const template = document.getElementById('cb-legal-dialog-' + key);
				if (!template) {
					return;
				}

				const dialogEvent = new CustomEvent('cb.legal.dialog', { bubbles: true, cancelable: true, detail: { key: key } });
				if (!link.dispatchEvent(dialogEvent)) {
					return;
				}
				// The link sits in the box's label: opening the text must not tick the box
				event.preventDefault();

				const host = template.content.firstElementChild.cloneNode(true);
				const modalElement = host.querySelector('.modal');
				dialogHost.add(host);
				const modal = new bootstrap.Modal(modalElement);
				modalElement.addEventListener('hidden.bs.modal', function() {
					modal.dispose();
					host.remove();
					if (document.contains(link)) {
						link.focus();
					}
				});
				modal.show();
			});

		},

		initBusyForms: function() {

			if (busyBound) {
				return;
			}
			busyBound = true;

			document.addEventListener('submit', function(event) {
				const button = event.target.querySelector('[data-cb-busy-on-submit]');
				if (!button) {
					return;
				}
				if (button.classList.contains('is-busy')) {
					event.preventDefault();
					return;
				}
				button.classList.add('is-busy');
				button.setAttribute('aria-busy', 'true');
			});

			// Back from the next page (the browser's cache): the button is ready again
			window.addEventListener('pageshow', function() {
				document.querySelectorAll('[data-cb-busy-on-submit].is-busy').forEach(function(button) {
					button.classList.remove('is-busy');
					button.removeAttribute('aria-busy');
				});
			});

		}

	};

});
