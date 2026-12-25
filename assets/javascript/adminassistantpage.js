/**
 * What the back-office assistant does ON THE PAGE beside its panel: reads the screen for it (what the admin looks at,
 * its parts and its fields), outlines a part it explains, puts proposed values into the form with Accept and Undo,
 * and inserts a drafted legal text into the legal text editor.
 *
 * NOTHING HERE SAVES. A proposal changes a field the way typing would, and the admin saves the form; a draft goes into
 * the editor, and the admin saves the text. That is the promise the panel makes ("not saved yet"), and it is why
 * these live in the browser and not in a tool that writes records.
 *
 * Hooks for a store's own script (all bubble, dispatched on the element named):
 *   cbx:assistant-proposal         on the field's wrapper  detail {field, value, action: proposed|accepted|undone}
 *   cbx:assistant-pointed          on the part             detail {part, label}
 *   cbx:assistant-draft-inserted   on the legal dialog     detail {text, language, gaps}
 * A field or part is found by stable markers: Kenedo's `.cb-field.property-name-<name>`, the setup assistant's
 * `.cb-sa-field[data-property]`, or `[data-cb-assistant-field="<name>"]` on anything of a store's own; a part is any
 * element with `data-cb-assistant-part="<label>"` and, failing those, the screen's headings.
 *
 * @module configbox/adminassistantpage
 * @see helpers/adminassistantscreen.php  the tools that ask for these
 */
define(['cbj'], function(cbj) {
	"use strict";

	/** How many fields and parts are read, at most - the server cuts there too. */
	const maxFields = 120;
	const maxParts = 40;

	/** Proposals on the current screen: field name => {wrapper, input, before, value, accepted} */
	let proposals = {};

	/** The draft that went into the editor, for "Take it out again": {dialog, editor, before, text, language} */
	let inserted = null;

	/**
	 * @exports configbox/adminassistantpage
	 */
	const module = {

		/**
		 * The element the screen is in: the admin's content area, or the page itself where there is none.
		 *
		 * @returns {HTMLElement}
		 */
		getRoot: function() {
			return document.querySelector('.configbox-ajax-target') ?? document.body;
		},

		/**
		 * What the admin looks at, as a breadcrumb: the screen's title, the open tab or step, the guide page.
		 *
		 * @returns {string[]}
		 */
		/**
		 * The heading of the section the admin is looking at: the last section or group heading that has scrolled to the
		 * upper third of the window. Screens mark their own with data-cb-assistant-section.
		 *
		 * @param {Element} root
		 * @returns {Element|null}
		 */
		getSectionInView: function(root) {

			const headings = Array.from(root.querySelectorAll('[data-cb-assistant-section], .cb-form-section-title, .cb-field-group-legend'))
				.filter((heading) => !heading.closest('.cb-assistant, .modal, dialog') && module.isShown(heading));

			const line = Math.max(window.innerHeight / 3, 160);
			let current = null;

			headings.forEach(function(heading) {
				if (heading.getBoundingClientRect().top <= line) {
					current = heading;
				}
			});

			return current;

		},

		/**
		 * @returns {string} The heading text of the section in view ('' when there is none or a tab names the place)
		 */
		getSectionLabel: function() {
			const root = module.getRoot();
			const hasTab = Array.from(root.querySelectorAll('.nav-tabs .nav-link.active, .cb-tabs .active, [role="tab"][aria-selected="true"]'))
				.some((element) => !element.closest('.cb-assistant, .modal, dialog'));
			const section = hasTab ? null : module.getSectionInView(root);
			return section ? module.textOf(section).replace(/\s+-\s+/g, ' – ') : '';
		},

		getCrumb: function() {

			const root = module.getRoot();
			const crumb = [];
			const title = root.querySelector('h1.cb-title, .cb-sa-step-title, h1');

			if (title) {
				crumb.push(module.textOf(title));
			}

			// The screen's own tab, not one inside a dialog (the legal editor's language tabs)
			const tab = Array.from(root.querySelectorAll('.nav-tabs .nav-link.active, .cb-tabs .active, [role="tab"][aria-selected="true"]'))
				.find((element) => !element.closest('.cb-assistant, .modal, dialog'));
			if (tab) {
				crumb.push(module.textOf(tab));
			}
			else {
				// No tab: the section the admin is in, as on the board ("Settings › Legal and tax")
				const section = module.getSectionInView(root);
				if (section) {
					crumb.push(module.textOf(section));
				}
			}

			// An open dialog is what the admin looks at: its title ends the crumb
			const dialogTitle = document.querySelector('.modal.show .modal-title');
			if (dialogTitle && !dialogTitle.closest('.cb-assistant')) {
				crumb.push(module.textOf(dialogTitle));
			}

			const article = root.querySelector('.cb-help-article h1, .cb-help-article h2');
			if (article && article !== title) {
				crumb.push(module.textOf(article));
			}

			// "Orders - Legacy checkout" reads as a minus: an en dash, as in running text
			return crumb.map((part) => part.replace(/\s+-\s+/g, ' – '))
				.filter((part, index, all) => part !== '' && all.indexOf(part) === index).slice(0, 3);

		},

		/**
		 * Reads the screen for the assistant: sent with every message, so the model knows what "this" is.
		 *
		 * @returns {{screen: string, label: string[], parts: Object[], fields: Object[]}}
		 */
		readScreen: function() {

			const root = module.getRoot();
			const view = root.querySelector('[data-view-id]');
			const step = view?.dataset.step ?? '';

			return {
				screen: String(view?.dataset.viewId ?? '') + (step !== '' ? ':' + step : ''),
				label: module.getCrumb(),
				parts: module.readParts(root),
				fields: module.readFields(root),
			};

		},

		/**
		 * The screen's parts - what the assistant can point at. Each gets an id (data-cb-part) that its link
		 * `#cb-part-<id>` and the tool point_at name.
		 *
		 * @param {HTMLElement} root
		 * @returns {{id: string, label: string}[]}
		 */
		readParts: function(root) {

			const parts = [];
			const seen = new Set();
			let counter = 0;

			const add = function(element, label) {
				if (!element || seen.has(element) || parts.length >= maxParts || label === '' || !module.isShown(element)) {
					return;
				}
				seen.add(element);
				if (!element.dataset.cbPart) {
					element.dataset.cbPart = 'p' + (++counter);
				}
				else {
					counter = Math.max(counter, parseInt(element.dataset.cbPart.slice(1), 10) || 0);
				}
				parts.push({id: element.dataset.cbPart, label: label});
			};

			root.querySelectorAll('[data-cb-part]').forEach(function(element) {
				counter = Math.max(counter, parseInt(String(element.dataset.cbPart).slice(1), 10) || 0);
			});

			root.querySelectorAll('[data-cb-assistant-part]').forEach(function(element) {
				add(element, element.dataset.cbAssistantPart);
			});

			root.querySelectorAll('h2, h3, legend, .cb-sa-card-title, .property-group-title').forEach(function(heading) {
				if (heading.closest('.cb-assistant, .modal, dialog')) {
					return;
				}
				// The part's box stays inside the screen: closest() would climb into the host's own layout (Joomla's
				// <section id="content">) and make the whole page one part the screen cannot point at
				let box = heading.closest('fieldset, section, .card, .cb-sa-card, .property-group, .cb-sa-legal-row');
				if (!box || box === root || !root.contains(box) || seen.has(box)) {
					box = (heading.parentElement && heading.parentElement !== root && !seen.has(heading.parentElement)) ? heading.parentElement : heading;
				}
				add(box, module.textOf(heading));
			});

			return parts;

		},

		/**
		 * The form's fields with their values, so the assistant can say what is filled and propose the rest.
		 *
		 * @param {HTMLElement} root
		 * @returns {Object[]}
		 */
		readFields: function(root) {

			const fields = [];

			module.findWrappers(root).forEach(function(found) {

				if (fields.length >= maxFields || !module.isShown(found.wrapper)) {
					return;
				}

				const input = module.findInput(found.wrapper, found.name);
				if (!input) {
					return;
				}

				const field = {
					name: found.name,
					label: module.labelOf(found.wrapper, input),
					type: module.typeOf(input),
					value: module.valueOf(found.wrapper, input),
					part: input.closest('[data-cb-part]')?.dataset.cbPart ?? '',
				};

				// A field nobody can name (a feature switch's hidden twin, a subview's toggle) is no field to the admin either
				if (field.label === '') {
					return;
				}

				if (input.tagName === 'SELECT') {
					field.options = Array.from(input.options).slice(0, 40).map((option) => ({value: option.value, label: option.textContent.trim()}));
				}
				else if (input.type === 'radio') {
					field.options = Array.from(found.wrapper.querySelectorAll('input[type="radio"]')).slice(0, 40).map((radio) => ({
						value: radio.value,
						label: module.textOf(radio.closest('label') ?? radio.parentElement),
					}));
				}

				fields.push(field);

			});

			return fields;

		},

		/**
		 * @param {HTMLElement} root
		 * @returns {{wrapper: HTMLElement, name: string}[]}
		 */
		findWrappers: function(root) {

			const found = [];
			const names = new Set();

			root.querySelectorAll('[data-cb-assistant-field], .cb-sa-field[data-property], .cb-field').forEach(function(wrapper) {

				if (wrapper.closest('.cb-assistant')) {
					return;
				}

				let name = wrapper.dataset.cbAssistantField || wrapper.dataset.property || '';

				if (name === '') {
					const match = /(?:^|\s)property-name-(\S+)/.exec(wrapper.className);
					name = match ? match[1] : '';
				}

				if (name !== '' && !names.has(name)) {
					names.add(name);
					found.push({wrapper: wrapper, name: name});
				}

			});

			return found;

		},

		/**
		 * @param {string} name
		 * @returns {HTMLElement|null}
		 */
		findWrapper: function(name) {
			return module.findWrappers(module.getRoot()).find((found) => found.name === name)?.wrapper ?? null;
		},

		/**
		 * The input of a field: the one named after it, else the first that can be typed into.
		 *
		 * @param {HTMLElement} wrapper
		 * @param {string} name
		 * @returns {HTMLElement|null}
		 */
		findInput: function(wrapper, name) {
			const candidates = Array.from(wrapper.querySelectorAll('input:not([type="hidden"]):not([type="file"]):not([type="button"]):not([type="submit"]), select, textarea'));
			return candidates.find((input) => input.name === name || input.name === name + '[]')
				?? candidates.find((input) => input.name && input.name.indexOf(name) === 0)
				?? candidates[0]
				?? null;
		},

		labelOf: function(wrapper, input) {
			const label = wrapper.dataset.label
				|| module.textOf(wrapper.querySelector('.property-label'))
				|| (input.id ? module.textOf(document.querySelector(`label[for="${CSS.escape(input.id)}"]`)) : '')
				|| input.getAttribute('aria-label')
				|| input.getAttribute('placeholder')
				|| '';
			return label.replace(/\s*\*$/, '');
		},

		typeOf: function(input) {
			if (input.tagName === 'SELECT') {
				return 'choice';
			}
			if (input.tagName === 'TEXTAREA') {
				return 'text';
			}
			return ({radio: 'choice', checkbox: 'yesno', number: 'number', email: 'email', url: 'url', tel: 'phone', date: 'date'})[input.type] ?? 'text';
		},

		valueOf: function(wrapper, input) {
			if (input.type === 'radio') {
				return wrapper.querySelector('input[type="radio"]:checked')?.value ?? '';
			}
			if (input.type === 'checkbox') {
				return input.checked ? '1' : '0';
			}
			if (input.type === 'password') {
				return input.value ? '••••' : '';
			}
			return String(input.value ?? '');
		},

		/**
		 * What the panel's header says the assistant sees: "Settings › Legal and tax".
		 *
		 * @returns {string}
		 */
		getSeesLabel: function() {
			return module.getCrumb().join(' › ');
		},

		/**
		 * Outlines a part of the screen and scrolls it into view, with the label "Shown by the assistant".
		 *
		 * @param {string} part The part's id (data-cb-part)
		 * @param {HTMLTemplateElement|null} labelTemplate The panel's part cards, template .cb-assistant-tpl-pointed
		 * @returns {boolean} Whether the part is on the screen
		 */
		point: function(part, labelTemplate) {

			module.clearPointed();

			const element = module.getRoot().querySelector(`[data-cb-part="${CSS.escape(String(part))}"]`);

			if (!element) {
				return false;
			}

			// A part inside a folded section (the dashboard's "All figures", a guide's <details>) is listed to the assistant
			// like any other, but outlined while folded it is outlined out of sight: the link seemed to do nothing. Unfold
			// every closed <details> around it first; their own toggle handlers run as for a click.
			for (let folded = element.closest('details:not([open])'); folded; folded = folded.parentElement?.closest('details:not([open])')) {
				folded.open = true;
			}
			if (element.tagName === 'DETAILS' && !element.open) {
				element.open = true;
			}

			if (!module.isVisible(element)) {
				return false;
			}

			element.classList.add('cb-assistant-pointed');

			if (labelTemplate) {
				const label = labelTemplate.content.firstElementChild.cloneNode(true);
				element.prepend(label);
			}

			// A part taller than most of the window is shown from its top, where its label is (scroll-margin-top leaves
			// room for the label and a sticky host header)
			const tall = element.getBoundingClientRect().height > window.innerHeight * 0.6;
			element.scrollIntoView({behavior: 'smooth', block: tall ? 'start' : 'center'});
			element.dispatchEvent(new CustomEvent('cbx:assistant-pointed', {bubbles: true, detail: {part: part, label: module.textOf(element.querySelector('h2, h3, legend'))}}));

			return true;

		},

		clearPointed: function() {
			document.querySelectorAll('.cb-assistant-pointed').forEach(function(element) {
				element.classList.remove('cb-assistant-pointed');
				element.querySelector(':scope > .cb-assistant-pointed-label')?.remove();
			});
		},

		/**
		 * Puts proposed values into the form: each field gets the value and a frame with Accept and Undo. Fields not
		 * on this screen are left out (the answer names them).
		 *
		 * @param {Object[]} list {field, label, value, valueLabel, was, source}
		 * @param {Object} templates {frame, was, pending} - the panel's <template>s
		 * @returns {number} How many went into the form
		 */
		propose: function(list, templates) {

			let count = 0;

			(list || []).forEach(function(proposal) {

				const wrapper = module.findWrapper(proposal.field);
				const input = wrapper ? module.findInput(wrapper, proposal.field) : null;

				if (!input) {
					return;
				}

				const existing = proposals[proposal.field];
				const before = existing ? existing.before : module.valueOf(wrapper, input);

				proposals[proposal.field] = {wrapper: wrapper, input: input, before: before, value: String(proposal.value), accepted: false};

				module.setValue(wrapper, input, String(proposal.value));

				wrapper.classList.add('cb-assistant-proposal');
				wrapper.classList.remove('cb-assistant-proposal-is-accepted');

				if (!wrapper.querySelector(':scope > .cb-assistant-proposal-head') && templates.frame) {
					wrapper.prepend(templates.frame.content.firstElementChild.cloneNode(true));
				}

				wrapper.querySelector(':scope > .cb-assistant-proposal-was')?.remove();

				if (templates.was) {
					const was = templates.was.content.firstElementChild.cloneNode(true);
					const parts = [];
					// What the field held before, read from the field itself ("Was: empty" too): the admin compares
					let shown = String(before ?? '');
					if (input.tagName === 'SELECT') {
						shown = Array.from(input.options).find((option) => option.value === shown)?.textContent.trim() ?? shown;
					}
					parts.push(was.dataset.labelWas.replace('%s', shown.trim() === '' ? (was.dataset.labelEmpty || '') : shown));
					if (proposal.source) {
						parts.push(was.dataset.labelFrom.replace('%s', proposal.source));
					}
					was.textContent = parts.join(' · ');
					if (parts.length) {
						wrapper.append(was);
					}
				}

				wrapper.dataset.cbAssistantProposed = proposal.field;
				wrapper.dispatchEvent(new CustomEvent('cbx:assistant-proposal', {bubbles: true, detail: {field: proposal.field, value: proposal.value, action: 'proposed'}}));
				count++;

			});

			module.updatePending(templates.pending);

			const first = Object.values(proposals).find((item) => !item.accepted);
			first?.wrapper.scrollIntoView({behavior: 'smooth', block: 'center'});

			return count;

		},

		/**
		 * @param {string} field
		 * @param {HTMLTemplateElement|null} pendingTemplate
		 */
		accept: function(field, pendingTemplate) {

			const item = proposals[field];
			if (!item) {
				return;
			}

			item.accepted = true;
			item.wrapper.classList.add('cb-assistant-proposal-is-accepted');
			item.wrapper.dispatchEvent(new CustomEvent('cbx:assistant-proposal', {bubbles: true, detail: {field: field, value: item.value, action: 'accepted'}}));

			module.updatePending(pendingTemplate);

		},

		/**
		 * Puts the field back to what it held before the proposal.
		 *
		 * @param {string} field
		 * @param {HTMLTemplateElement|null} pendingTemplate
		 */
		undo: function(field, pendingTemplate) {

			const item = proposals[field];
			if (!item) {
				return;
			}

			module.setValue(item.wrapper, item.input, item.before);
			module.unframe(item.wrapper);
			delete proposals[field];

			item.wrapper.dispatchEvent(new CustomEvent('cbx:assistant-proposal', {bubbles: true, detail: {field: field, value: item.before, action: 'undone'}}));

			module.updatePending(pendingTemplate);

		},

		acceptAll: function(pendingTemplate) {
			Object.keys(proposals).forEach((field) => module.accept(field, pendingTemplate));
		},

		undoAll: function(pendingTemplate) {
			Object.keys(proposals).forEach((field) => module.undo(field, pendingTemplate));
		},

		/**
		 * @returns {{waiting: number, accepted: number}}
		 */
		countProposals: function() {
			const items = Object.values(proposals).filter((item) => document.contains(item.wrapper));
			return {
				waiting: items.filter((item) => !item.accepted).length,
				accepted: items.filter((item) => item.accepted).length,
			};
		},

		/**
		 * Forgets the proposals once the screen they were on is gone (another screen, or the form was saved).
		 */
		forgetGone: function() {
			Object.keys(proposals).forEach(function(field) {
				if (!document.contains(proposals[field].wrapper)) {
					delete proposals[field];
				}
			});
		},

		/**
		 * "3 proposals waiting" / "2 changes not saved" at the start of the screen's toolbar.
		 *
		 * @param {HTMLTemplateElement|null} template
		 */
		updatePending: function(template) {

			const root = module.getRoot();
			let note = root.querySelector('.cb-assistant-pending');
			const count = module.countProposals();

			if (count.waiting === 0 && count.accepted === 0) {
				note?.remove();
				return;
			}

			if (!note && template) {
				note = template.content.firstElementChild.cloneNode(true);
				const toolbar = root.querySelector('.cb-task-buttons, .cb-sa-actions, .cb-sa-footer');
				if (toolbar) {
					toolbar.prepend(note);
				}
				else {
					return;
				}
			}

			const labels = document.querySelector('.cb-assistant')?.dataset ?? {};
			note.textContent = count.waiting
				? String(labels.labelProposalsWaiting ?? '%s').replace('%s', count.waiting)
				: String(labels.labelChangesUnsaved ?? '%s').replace('%s', count.accepted);
			note.classList.toggle('cb-assistant-pending-accepted', count.waiting === 0);

		},

		unframe: function(wrapper) {
			wrapper.classList.remove('cb-assistant-proposal', 'cb-assistant-proposal-is-accepted');
			wrapper.querySelector(':scope > .cb-assistant-proposal-head')?.remove();
			wrapper.querySelector(':scope > .cb-assistant-proposal-was')?.remove();
			delete wrapper.dataset.cbAssistantProposed;
		},

		/**
		 * Changes a field the way the admin would, so the form's own handlers (dependent fields, "unsaved") run.
		 *
		 * @param {HTMLElement} wrapper
		 * @param {HTMLElement} input
		 * @param {string} value
		 */
		setValue: function(wrapper, input, value) {

			let target = input;

			if (input.type === 'radio') {
				target = Array.from(wrapper.querySelectorAll('input[type="radio"]')).find((radio) => radio.value === value) ?? null;
				if (target) {
					target.checked = true;
				}
			}
			else if (input.type === 'checkbox') {
				input.checked = (value === '1' || value === 'true');
			}
			else {
				input.value = value;
			}

			if (target) {
				target.dispatchEvent(new Event('input', {bubbles: true}));
				target.dispatchEvent(new Event('change', {bubbles: true}));
				// Selects that are Tom Select pickers keep their own copy of the value
				target.tomselect?.setValue(value, true);
			}

		},

		/**
		 * Inserts a draft into the legal text editor: on the legal step, the text's dialog, the language's tab. The
		 * editor's own content is kept for "Take it out again". Nothing is saved.
		 *
		 * @param {Object} draft The draft event's data: text, language, html, gaps
		 * @param {Object} options {stepUrl, banner: HTMLTemplateElement, navigate(url), otherLanguage: {tag, label}|null, onOther()}
		 * @returns {Promise<boolean>}
		 */
		insertDraft: async function(draft, options) {

			// The dialog is already open on this text (the admin asked from inside it): the draft goes straight in
			const open = document.querySelector(`.cb-sa-legal-dialog.show[data-legal-text="${CSS.escape(draft.text)}"]`);
			if (open && !open.querySelector('.cb-sa-legal-body')?.hidden) {
				return module.putDraft(open, draft, options);
			}

			let opener = document.querySelector(`.cb-sa-legal-edit[data-legal-text="${CSS.escape(draft.text)}"]`);

			if (!opener && options.stepUrl) {
				options.navigate(options.stepUrl);
				opener = await module.waitFor(() => document.querySelector(`.cb-sa-legal-edit[data-legal-text="${CSS.escape(draft.text)}"]`), 15000);
			}

			if (!opener) {
				return false;
			}

			const opened = new Promise(function(resolve) {
				const listener = function(event) {
					if (event.detail?.key === draft.text) {
						document.removeEventListener('cbx:legal-text-opened', listener);
						resolve(true);
					}
				};
				document.addEventListener('cbx:legal-text-opened', listener);
				window.setTimeout(() => {
					document.removeEventListener('cbx:legal-text-opened', listener);
					resolve(false);
				}, 15000);
			});

			opener.click();

			if (!await opened) {
				return false;
			}

			return module.putDraft(document.querySelector('.cb-sa-legal-dialog'), draft, options);

		},

		/**
		 * The draft into the open dialog's editor of its language, with the banner. Nothing is saved.
		 *
		 * @param {HTMLElement|null} dialog
		 * @param {Object} draft
		 * @param {Object} options
		 * @returns {boolean}
		 */
		putDraft: function(dialog, draft, options) {

			const tab = dialog?.querySelector(`.cb-sa-legal-tab[data-lang="${CSS.escape(draft.language)}"]`);
			tab?.click();

			const editor = dialog?.querySelector(`.cb-sa-legal-editor[data-lang="${CSS.escape(draft.language)}"]`)
				?? dialog?.querySelector('.cb-sa-legal-editor:not([hidden])');

			if (!editor) {
				return false;
			}

			inserted = {dialog: dialog, editor: editor, before: editor.innerHTML, text: draft.text, language: draft.language};

			editor.innerHTML = draft.html;
			editor.dispatchEvent(new Event('input', {bubbles: true}));

			module.showBanner(dialog, draft, options);

			dialog.dispatchEvent(new CustomEvent('cbx:assistant-draft-inserted', {bubbles: true, detail: {text: draft.text, language: draft.language, gaps: (draft.gaps || []).length}}));

			editor.querySelector('.cb-legal-gap')?.scrollIntoView({block: 'center'});

			return true;

		},

		/**
		 * The note over the inserted draft: what to do next, the gaps left, take it out, draft the other language.
		 */
		showBanner: function(dialog, draft, options) {

			dialog.querySelector('.cb-assistant-legal-banner')?.remove();

			if (!options.banner) {
				return;
			}

			const banner = options.banner.content.firstElementChild.cloneNode(true);
			const text = banner.querySelector('.cb-assistant-legal-banner-text');
			const editors = dialog.querySelector('.cb-sa-legal-editors');

			const update = function() {
				const left = inserted?.editor.querySelectorAll('.cb-legal-gap').length ?? 0;
				text.textContent = left ? text.dataset.label.replace('%s', left) : text.dataset.labelNone;
			};

			update();
			inserted.editor.addEventListener('input', update);

			const other = banner.querySelector('.cb-assistant-legal-other');
			if (options.otherLanguage) {
				other.querySelector('span').textContent = other.dataset.label.replace('%s', options.otherLanguage.label);
				other.addEventListener('click', () => options.onOther(options.otherLanguage));
			}
			else {
				other.hidden = true;
			}

			banner.querySelector('.cb-assistant-legal-remove').addEventListener('click', function() {
				module.takeOut();
				banner.remove();
			});

			editors.before(banner);

		},

		/**
		 * Puts back what the editor held before the draft went in.
		 */
		takeOut: function() {
			if (!inserted) {
				return;
			}
			inserted.editor.innerHTML = inserted.before;
			inserted.editor.dispatchEvent(new Event('input', {bubbles: true}));
			inserted = null;
		},

		/**
		 * @param {Function} find
		 * @param {number} timeout ms
		 * @returns {Promise<*>} What find() returned, or null after the timeout
		 */
		waitFor: function(find, timeout) {
			return new Promise(function(resolve) {
				const started = Date.now();
				const tick = function() {
					const found = find();
					if (found) {
						resolve(found);
					}
					else if (Date.now() - started > timeout) {
						resolve(null);
					}
					else {
						window.setTimeout(tick, 150);
					}
				};
				tick();
			});
		},

		isShown: function(element) {
			return !!(element.offsetWidth || element.offsetHeight || element.getClientRects().length);
		},

		/**
		 * Whether the admin can actually see the element. Stricter than isShown(): content of a closed <details> still has
		 * boxes (isShown says yes) but is not rendered.
		 *
		 * @param {HTMLElement} element
		 * @returns {boolean}
		 */
		isVisible: function(element) {
			if (typeof element.checkVisibility === 'function') {
				return element.checkVisibility();
			}
			return module.isShown(element) && !element.closest('details:not([open]) > :not(summary)');
		},

		textOf: function(element) {
			return element ? String(element.textContent || '').replace(/\s+/g, ' ').trim().slice(0, 120) : '';
		},

	};

	return module;

});
