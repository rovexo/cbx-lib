/**
 * @module configbox/xhrforms
 *
 * The storefront's forms that save without a page load: the partner area, the customer area and the
 * pages reached from them (the company account, the request for one, the AI agents section). A form
 * takes part with `data-xhr-form` (ConfigboxXhrFormHelper::getFormAttributes() /
 * getActionAttributes() print it); everything else on the page is left alone.
 *
 * Sending a form:
 *  - configbox/formissues checks it first (required, e-mail, amounts) and stops it while a field is
 *    marked; a field that was typed in is checked as it is left, before anything is sent.
 *  - A form with `data-confirm` asks first. The form does so itself where getActionAttributes() printed it, so it also
 *    asks when it is sent before this script is there.
 *  - The button shows its spinner and the form says "Saving..." next to it; the form cannot be sent
 *    twice while it is on its way.
 *  - Refused: what the server said is marked under each field it names (formissues.show); a sentence
 *    without a field goes to the form's summary, or - for a one-button form in a list - to the notice.
 *  - Saved: the server names the page the plain form would have gone back to. That page is fetched
 *    (output_mode=view_only) and its view put in place of this one, so every list, figure and form
 *    shows what the server renders now - nothing is worked out here. The server's sentence ("The
 *    address was saved.") is said in a notice that stays for a few seconds. `cbViewInjected` then
 *    sets the fresh view up as on a page load (Tom Select, formissues, ...). What the server marked
 *    with `data-xhr-focus` in the fresh view (the address just saved) is scrolled to and focused.
 *
 * The server half is ConfigboxXhrFormHelper (helpers/xhrform.php), which describes the answer. Every
 * form carries the session's form token (ConfigboxFormTokenHelper); new FormData(form) sends it along.
 * Without this script each form posts the plain way and the page reloads, as it always did.
 *
 * Every word comes from the page: the forms' data-msg-* attributes and the server's answers.
 */
import cbj from 'cbj';
import server from 'configbox/server';
import formissues from 'configbox/formissues';

/** How long the notice stays. */
const NOTICE_SHOWN_MS = 5000;

/** @returns {HTMLElement|null} the view (.cb-content) a form stands in */
const viewOf = (form) => form.closest('.cb-content');

/**
 * Says what happened, in a notice at the bottom of the window that goes away by itself - a save
 * near the end of a long page is not followed by a jump to its top.
 *
 * @param {HTMLElement} view The view the notice belongs to (it carries the storefront's styles)
 * @param {string} message
 * @param {boolean} isError
 */
const notify = (view, message, isError) => {

	if (!view || !message) {
		return;
	}

	let notice = view.querySelector(':scope > .c2p-toast');

	if (!notice) {
		notice = document.createElement('div');
		notice.className = 'c2p-toast';
		view.appendChild(notice);
	}

	window.clearTimeout(Number(notice.dataset.timer || 0));
	notice.setAttribute('role', isError ? 'alert' : 'status');
	notice.classList.toggle('is-error', isError);
	notice.textContent = message;
	notice.hidden = false;
	notice.dataset.timer = String(window.setTimeout(() => { notice.hidden = true; }, NOTICE_SHOWN_MS));
};

/**
 * What the save changed, where the server marked it with `data-xhr-focus` (the address just added or
 * changed, the list an address was removed from), is brought into view and gets the focus: the form
 * may be far below it, and the change would happen out of sight.
 *
 * @param {HTMLElement} view The fresh view
 */
const showChanged = (view) => {

	const target = view.querySelector('[data-xhr-focus]');

	if (!target) {
		return;
	}

	const still = window.matchMedia?.('(prefers-reduced-motion: reduce)').matches;
	target.scrollIntoView({ block: 'center', behavior: still ? 'instant' : 'smooth' });
	target.focus({ preventScroll: true });
};

/**
 * @param {HTMLFormElement} form
 * @param {HTMLElement|null} button
 * @param {boolean} busy
 */
const setBusy = (form, button, busy) => {

	if (busy) {
		form.dataset.sending = '1';
	}
	else {
		delete form.dataset.sending;
	}

	form.toggleAttribute('aria-busy', busy);
	button?.classList.toggle('is-busy', busy);
	button?.toggleAttribute('aria-busy', busy);

	// "Saving..." next to the button of a form with fields; a one-button form has its spinner.
	const actions = form.querySelector('.c2p-form-actions');
	const text = form.dataset.msgSaving || '';

	if (!actions || !text) {
		return;
	}

	let state = actions.querySelector('.c2p-save-state');

	if (!state) {
		state = document.createElement('span');
		state.className = 'c2p-save-state';
		state.setAttribute('role', 'status');
		actions.appendChild(state);
	}

	state.classList.toggle('is-saving', busy);
	state.textContent = busy ? text : '';
};

/**
 * What the server refused, said where it belongs.
 *
 * @param {HTMLFormElement} form
 * @param {CbResponse|null} result null when the request did not get through at all
 */
const showRefusal = (form, result) => {

	const issues = result?.data?.issues || {};
	const message = result?.errors?.[0] || form.dataset.msgFailed || '';

	if (form.hasAttribute('data-form-issues') && (Object.keys(issues).length > 0 || form.querySelector('[data-form-issues-summary]'))) {
		formissues.show(form, issues, message);
		return;
	}

	notify(viewOf(form), message, true);
};

/**
 * @param {string} url The page the server named
 * @returns {string} the same page, answering with the view alone
 */
const viewOnly = (url) => `${url}${url.includes('?') ? '&' : '?'}output_mode=view_only`;

/**
 * Fetches the page the server named and puts its view in place of this one.
 *
 * @param {HTMLElement} view
 * @param {string} url
 * @returns {Promise<HTMLElement|null>} the view now on the page; null when the answer had none
 */
const replaceView = async (view, url) => {

	const response = await fetch(viewOnly(url), { credentials: 'same-origin', headers: { 'X-Requested-With': 'XMLHttpRequest' } });
	const html = await response.text();
	const fresh = new DOMParser().parseFromString(html, 'text/html');
	const match = fresh.querySelector(`.cb-content[data-view-id="${view.dataset.viewId}"]`) || fresh.querySelector('.cb-content');

	if (!response.ok || !match) {
		return null;
	}

	// Two forms sent one right after the other: the first answer has already put a fresh view in
	// place, so the one this form stood in is gone from the page. The fresh one is replaced instead -
	// otherwise this answer (a connection turned off, say) would never show.
	const current = view.isConnected ? view : document.querySelector(`.cb-content[data-view-id="${view.dataset.viewId}"]`);

	if (!current) {
		return null;
	}

	const imported = document.importNode(match, true);
	current.replaceWith(imported);

	// A script that comes with the page runs as it would on a load (a parsed one never does by
	// itself): the copy buttons of the AI agents section, bringing a wanted form into view.
	imported.querySelectorAll('script').forEach((old) => {
		const script = document.createElement('script');
		Array.from(old.attributes).forEach((attribute) => script.setAttribute(attribute.name, attribute.value));
		script.textContent = old.textContent;
		old.replaceWith(script);
	});

	cbj(document).trigger('cbViewInjected');

	return imported;
};

/**
 * @param {SubmitEvent} event
 */
const onSubmit = async (event) => {

	const form = event.target;

	if (!(form instanceof HTMLFormElement) || !form.matches('form[data-xhr-form]')) {
		return;
	}

	event.preventDefault();

	if (form.dataset.sending === '1') {
		return;
	}

	// The form asks itself (its onsubmit), so that it does before this script is there. One that does not - a template of
	// a store's own, a page that forbids such attributes - is asked for here.
	const answered = form.dataset.confirmed;
	delete form.dataset.confirmed;

	if (answered === '0' || (form.dataset.confirm && answered !== '1' && !window.confirm(form.dataset.confirm))) {
		return;
	}

	const view = viewOf(form);
	const button = event.submitter || form.querySelector('button[type="submit"]');
	const extra = { output_mode: 'view_only' };

	if (button?.name) {
		extra[button.name] = button.value;
	}

	setBusy(form, button, true);

	let result = null;

	try {
		result = await server.submitForm(form, extra);
	}
	catch (error) {
		result = null;
	}

	// An answer without the page to show is no success, whatever it says: a session that ended
	// answers with the sign-in page, and that must not read as "saved".
	if (!result || !result.ok || typeof result.data?.url !== 'string' || result.data.url === '') {
		setBusy(form, button, false);
		showRefusal(form, (result && !result.ok) ? result : null);
		return;
	}

	const message = result.messages[0] || '';

	if (result.data.reload) {
		window.location.assign(result.data.url);
		return;
	}

	// Whoever holds the form gets to tidy up first: a dialog (configbox/formmodal) closes, so the
	// fresh view does not come in under a backdrop that stays.
	const settle = [];
	form.dispatchEvent(new CustomEvent('cb:xhrform-saved', { bubbles: true, detail: { settle } }));
	await Promise.all(settle);

	let fresh = null;

	try {
		fresh = await replaceView(view, result.data.url);
	}
	catch (error) {
		fresh = null;
	}

	if (!fresh) {
		// Saved, but the page could not be brought up to date in place: load it.
		window.location.assign(result.data.url);
		return;
	}

	notify(fresh, message, false);
	showChanged(fresh);

	// For whoever held the form (configbox/formmodal puts the focus back where the person was).
	document.dispatchEvent(new CustomEvent('cb:xhrform-replaced', { detail: { view: fresh } }));
};

export default {

	/** Once per document: the handlers are bound to the document, so a view put in place keeps them. */
	initXhrForms: function() {

		if (document.documentElement.dataset.cbXhrForms === '1') {
			return;
		}

		document.documentElement.dataset.cbXhrForms = '1';
		document.addEventListener('submit', onSubmit);
	},

};
