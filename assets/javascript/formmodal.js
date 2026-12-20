/* global define: false */
/**
 * @module configbox/formmodal
 *
 * A storefront area's form, opened in a dialog instead of on the page: the customer area's "Edit"
 * of a colleague (Company tab) and the partner area's "Add a customer" / "Edit" (Customers tab).
 *
 * A link takes part with `data-form-modal="<the form's id>"`. Its address is the page that holds the
 * form, filled in (what the link led to before - and still does without this script, or with a
 * modifier key). Pressing it:
 *  - fetches that page's view (output_mode=view_only) - the link shows its spinner meanwhile - and
 *    takes the form out of it: the server renders the form exactly as on the page, nothing is built
 *    here;
 *  - shows it in a Bootstrap 5 modal inside the same view (so the area's styles and tokens apply,
 *    and configbox/xhrforms finds the view it puts the saved page into). The form's heading becomes
 *    the dialog's title; its ids get a suffix, so they never clash with the form the page itself
 *    holds (the empty "Add" form);
 *  - sending is configbox/xhrforms' as on the page: the busy button, what the server refused under
 *    each field, inside the dialog. Once saved, xhrforms asks (event `cb:xhrform-saved`) and the
 *    dialog closes before the fresh view takes the old one's place - no backdrop is left behind;
 *  - Escape, the close button and Cancel close it; the focus goes to the first field when it opens
 *    and back to the link when it closes.
 *
 * Bootstrap is the component's own (AMD), never the host's global; its events are native ones,
 * heard with addEventListener.
 */
define(['bootstrap', 'configbox/customerform', 'configbox/formissues', 'configbox/phonefield'], function(bootstrap, customerform, formissues, phonefield) {

	"use strict";

	/** Numbers the dialogs, for their title ids. */
	let counter = 0;

	/** Where the focus goes once a saved form's fresh view is in place: a selector, or ''. */
	let pendingFocus = '';

	/**
	 * @param {HTMLAnchorElement} link
	 * @returns {string} a selector that finds the same link in a fresh view of the page
	 */
	const focusKeyOf = (link) => {
		const row = link.closest('[data-member-id], [data-customer-id]');
		const target = `a[data-form-modal="${link.dataset.formModal}"]`;
		if (!row) {
			return target;
		}
		const attribute = row.hasAttribute('data-member-id') ? 'data-member-id' : 'data-customer-id';
		return `[${attribute}="${row.getAttribute(attribute)}"] ${target}`;
	};

	/**
	 * @param {string} url
	 * @returns {string} the same page, answering with the view alone (and without the #form part)
	 */
	const viewOnly = (url) => {
		const bare = url.split('#')[0];
		return `${bare}${bare.includes('?') ? '&' : '?'}output_mode=view_only`;
	};

	/**
	 * @param {HTMLAnchorElement} link
	 * @param {boolean} busy
	 */
	const setBusy = (link, busy) => {
		link.classList.toggle('is-busy', busy);
		if (busy) {
			link.setAttribute('aria-busy', 'true');
		}
		else {
			link.removeAttribute('aria-busy');
		}
	};

	/**
	 * Gives every id in the form a suffix, and every reference to one (label for, aria-*, the address
	 * cascade's data-*-select-id) the same - so the copy in the dialog and the page's own form never
	 * share an id.
	 *
	 * @param {HTMLFormElement} form
	 * @param {string} suffix
	 */
	const renameIds = (form, suffix) => {

		const elements = [form, ...form.querySelectorAll('*')];
		const renamed = new Map();

		elements.forEach((element) => {
			if (element.id) {
				renamed.set(element.id, element.id + suffix);
				element.id += suffix;
			}
		});

		elements.forEach((element) => {
			Array.from(element.attributes).forEach((attribute) => {
				const name = attribute.name;
				if (name !== 'for' && !name.startsWith('aria-') && !name.startsWith('data-')) {
					return;
				}
				// A phone field names its country select by name, which can be the same word as an id
				if (name === 'data-country-field') {
					return;
				}
				let changed = false;
				const value = attribute.value.split(/\s+/).map((token) => {
					if (renamed.has(token)) {
						changed = true;
						return renamed.get(token);
					}
					return token;
				}).join(' ');
				if (changed) {
					element.setAttribute(name, value);
				}
			});
		});
	};

	/**
	 * @param {HTMLFormElement} form
	 * @returns {HTMLElement|null} the first field a person would fill in
	 */
	const firstField = (form) => Array.from(form.querySelectorAll('.c2p-field input:not([type="hidden"]), .c2p-field select, .c2p-field textarea'))
		.find((field) => !field.disabled && field.offsetParent !== null) || null;

	/**
	 * Shows the form in a dialog.
	 *
	 * @param {HTMLElement} view The view (.cb-content) the link is in
	 * @param {HTMLAnchorElement} link
	 * @param {HTMLFormElement} form A copy of the server's form, not yet on the page
	 */
	const show = (view, link, form) => {

		counter += 1;
		const titleId = `c2p-form-modal-title-${counter}`;

		// The form's heading is the dialog's title.
		const heading = form.querySelector('h2');
		const title = heading ? heading.textContent.trim() : '';
		heading?.remove();

		form.querySelectorAll('script').forEach((script) => script.remove());
		form.classList.remove('cb-card', 'c2p-card', 'is-wanted');
		form.classList.add('c2p-modal-form');
		renameIds(form, `-m${counter}`);

		// Cancel closes the dialog (on the page it was a link back to the list).
		const actions = form.querySelector('.c2p-form-actions');
		actions?.querySelectorAll('a').forEach((anchor) => anchor.remove());
		if (actions) {
			const cancel = document.createElement('button');
			cancel.type = 'button';
			cancel.className = 'cb-btn cb-btn-outline c2p-modal-cancel';
			cancel.setAttribute('data-bs-dismiss', 'modal');
			cancel.textContent = link.dataset.modalCancel || '';
			actions.appendChild(cancel);
		}

		const modal = document.createElement('div');
		modal.className = 'modal fade c2p-modal';
		modal.tabIndex = -1;
		modal.setAttribute('aria-labelledby', titleId);
		modal.innerHTML = `
			<div class="modal-dialog modal-lg modal-dialog-centered modal-fullscreen-sm-down">
				<div class="modal-content">
					<div class="modal-header">
						<h2 class="modal-title" id="${titleId}"></h2>
						<button type="button" class="cb-icon-btn" data-bs-dismiss="modal">
							<svg class="cb-icon" viewBox="0 0 20 20" aria-hidden="true"><path d="M5 5l10 10M15 5L5 15"/></svg>
						</button>
					</div>
					<div class="modal-body"></div>
				</div>
			</div>`;
		modal.querySelector('.modal-title').textContent = title;
		modal.querySelector('.cb-icon-btn').setAttribute('aria-label', link.dataset.modalClose || link.dataset.modalCancel || '');
		modal.querySelector('.modal-body').appendChild(form);
		modal.dataset.formModalFor = link.dataset.formModal;

		view.appendChild(modal);

		// A notice of the last save would stand over the dialog.
		const notice = view.querySelector(':scope > .c2p-toast');
		if (notice) {
			notice.hidden = true;
		}

		// A click beside the dialog does not throw away what was typed (Escape and Cancel still close it).
		const instance = new bootstrap.Modal(modal, { backdrop: 'static' });

		modal.addEventListener('shown.bs.modal', () => {
			firstField(form)?.focus();
		});

		modal.addEventListener('hidden.bs.modal', () => {
			instance.dispose();
			modal.remove();
			if (link.isConnected) {
				link.focus();
			}
		});

		// Saved: configbox/xhrforms waits for the dialog to be gone before it puts the fresh view in.
		modal.addEventListener('cb:xhrform-saved', (event) => {
			// The fresh view replaces the link: the focus goes to the same row's link in it.
			pendingFocus = focusKeyOf(link);
			event.detail.settle.push(new Promise((resolve) => {
				modal.addEventListener('hidden.bs.modal', () => resolve(), { once: true });
				instance.hide();
			}));
		});

		// The area's selects (Tom Select; the address cascade is bound to the document), the phone fields and
		// the field checks, as on a page load - the view's own init calls ran already and do not run again.
		customerform.initAddressSelectsEach();
		phonefield.init(form);
		formissues.watch(form);

		instance.show();
	};

	/**
	 * @param {MouseEvent} event
	 */
	const onClick = async (event) => {

		const link = event.target.closest ? event.target.closest('a[data-form-modal]') : null;

		if (!link || event.button !== 0 || event.ctrlKey || event.metaKey || event.shiftKey || event.altKey) {
			return;
		}

		const view = link.closest('.cb-content');

		if (!view) {
			return;
		}

		event.preventDefault();

		if (link.getAttribute('aria-busy') === 'true') {
			return;
		}

		setBusy(link, true);

		let form = null;

		try {
			const response = await fetch(viewOnly(link.href), { credentials: 'same-origin', headers: { 'X-Requested-With': 'XMLHttpRequest' } });
			const html = await response.text();
			const page = new DOMParser().parseFromString(html, 'text/html');
			const found = response.ok ? page.getElementById(link.dataset.formModal) : null;
			form = found ? document.importNode(found, true) : null;
		}
		catch (error) {
			form = null;
		}

		setBusy(link, false);

		// No form in the answer (the session ended, the record is gone): the page it leads to says why.
		if (!form) {
			window.location.assign(link.href);
			return;
		}

		show(view, link, form);
	};

	return {

		/** Once per document: the handler is bound to the document, so a view put in place keeps it. */
		initFormModals: function() {

			if (document.documentElement.dataset.cbFormModals === '1') {
				return;
			}

			document.documentElement.dataset.cbFormModals = '1';
			document.addEventListener('click', onClick);
			document.addEventListener('cb:xhrform-replaced', (event) => {
				if (pendingFocus !== '') {
					event.detail.view?.querySelector(pendingFocus)?.focus();
					pendingFocus = '';
				}
			});
		},

	};

});
