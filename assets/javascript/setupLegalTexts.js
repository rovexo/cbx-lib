/**
 * The setup assistant's legal-text editor: the dialog over the legal step (part legaltext_dialog) that writes and
 * edits one legal text in every language. configbox/setupAssistant calls open() from a row's button
 * (.cb-sa-legal-edit[data-legal-text]).
 *
 * Tasks of adminsetupassistant: getLegalText (key) fills the dialog, storeLegalText (key, text_<tag> per language)
 * saves it and answers the step's rows again (rowsHtml).
 *
 * Events, on the step's page element (bubbling CustomEvents):
 *   cbx:legal-text-opened  detail {key}         the dialog shows the text
 *   cbx:legal-text-saved   detail {key, texts, gaps}  the text is saved, the rows are new; gaps: places still to fill
 *                                              in - the dialog then stays open with the warning (.cb-sa-legal-gaps)
 */
define(['cbj', 'configbox/server', 'bootstrap'], function(cbj, server, bootstrap) {

	'use strict';

	const module = {

		/**
		 * @param {jQuery} page The setup assistant's page element
		 * @param {string} key The text's key (terms, privacy, withdrawal, withdrawalform, deliveryinfo, accessibility, …)
		 * @param {HTMLElement} [opener] Gets the focus back when the dialog closes
		 */
		open: async function(page, key, opener) {

			const dialog = page.find('.cb-sa-legal-dialog');
			if (!dialog.length) {
				return;
			}

			module.bindOnce(page, dialog);
			dialog.data('key', key).data('opener', opener || null);
			// Readable outside jQuery: the assistant's draft goes into this dialog when it already shows the text
			dialog.attr('data-legal-text', key);
			dialog.find('.cb-sa-legal-loading').prop('hidden', false);
			dialog.find('.cb-sa-legal-body').prop('hidden', true);
			dialog.find('.cb-sa-legal-error').prop('hidden', true).empty();
			dialog.find('.cb-sa-legal-gaps').prop('hidden', true).empty();
			dialog.find('.cb-sa-legal-save').prop('disabled', true);
			// Nothing saved in this opening yet: the secondary button cancels
			dialog.find('.cb-sa-legal-dismiss').text(dialog.data('text-cancel'));
			dialog.find('.modal-title').text(opener?.closest('.cb-sa-legal-row')?.querySelector('.cb-sa-legal-name')?.firstChild?.textContent.trim() ?? '');

			bootstrap.Modal.getOrCreateInstance(dialog.get(0)).show();

			let response;
			try {
				response = await server.request('adminsetupassistant', 'getLegalText', {key: key, cb_form_token: page.data('form-token')});
			}
			catch (error) {
				response = {ok: false, errors: []};
			}

			dialog.find('.cb-sa-legal-loading').prop('hidden', true);

			if (!response.ok) {
				module.showError(page, dialog, response);
				return;
			}

			module.fill(dialog, response.data);
			dialog.find('.cb-sa-legal-body').prop('hidden', false);
			dialog.find('.cb-sa-legal-save').prop('disabled', false);
			dialog.find('.cb-sa-legal-editor:not([hidden])').trigger('focus');
			page.get(0).dispatchEvent(new CustomEvent('cbx:legal-text-opened', {bubbles: true, detail: {key: key}}));
		},

		/**
		 * @param {jQuery} dialog
		 * @param {Object} data What getLegalText answered
		 */
		fill: function(dialog, data) {

			const missing = dialog.data('text-missing');
			const tabs = dialog.find('.cb-sa-legal-tabs').empty();
			const editors = dialog.find('.cb-sa-legal-editors').empty();

			dialog.find('.modal-title').text(data.title);
			dialog.data('languages', data.languages);

			data.languages.forEach(function(language, index) {

				const tab = cbj('<li class="nav-item" role="presentation"><button type="button" class="nav-link cb-sa-legal-tab" role="tab"></button></li>');
				const button = tab.find('button');
				button.attr({'data-lang': language.tag, 'aria-selected': index === 0 ? 'true' : 'false', id: `cb-sa-legal-tab-${language.tag}`, 'aria-controls': `cb-sa-legal-editor-${language.tag}`})
					.toggleClass('active', index === 0)
					.append(cbj('<span>').text(language.label));
				// An optional text (the imprint) is not missing where it is not written
				if (!language.written && !data.optional) {
					button.append(cbj('<span class="badge text-bg-danger cb-sa-legal-tab-missing">').text(missing));
				}
				tabs.append(tab);

				const editor = cbj('<div class="cb-sa-legal-editor" contenteditable="true" role="textbox" aria-multiline="true">');
				editor.attr({'data-lang': language.tag, 'data-version': language.version, id: `cb-sa-legal-editor-${language.tag}`, 'aria-labelledby': `cb-sa-legal-tab-${language.tag}`, lang: language.tag})
					.prop('hidden', index !== 0)
					.html(language.html);
				// The stored text keeps the places to fill in as plain text: they are highlighted again, as the template shows them
				module.markGaps(dialog, editor.get(0));
				editors.append(editor);
			});

			const note = dialog.find('.cb-sa-legal-note');
			note.text(data.note || '').prop('hidden', !data.note);

			const template = dialog.find('.cb-sa-legal-template');
			template.prop('hidden', !data.template);
			if (data.template) {
				template.find('.cb-sa-legal-template-text').text(data.template.text);
				template.find('.cb-sa-legal-use-template').text(data.template.button);
				dialog.data('template', data.template.html);
			}

			const inserts = dialog.find('.cb-sa-legal-inserts');
			const list = inserts.find('.cb-sa-legal-insert-list').empty();
			(data.inserts ?? []).forEach(function(insert) {
				const button = cbj('<button type="button" class="btn btn-sm btn-outline-secondary cb-sa-legal-insert"><span class="fa fa-plus" aria-hidden="true"></span> </button>');
				button.append(cbj('<span>').text(insert.label)).data('html', insert.html);
				list.append(button);
			});
			inserts.prop('hidden', !(data.inserts ?? []).length);

			module.showVersion(dialog);
		},

		/**
		 * The dialog's own handlers, bound once per dialog element (it outlives XHR-injected step content by being
		 * looked up again on every open).
		 *
		 * @param {jQuery} page
		 * @param {jQuery} dialog
		 */
		bindOnce: function(page, dialog) {

			if (dialog.data('cb-bound')) {
				return;
			}
			dialog.data('cb-bound', true);

			dialog.on('click', '.cb-sa-legal-tab', function() {
				const tag = this.dataset.lang;
				dialog.find('.cb-sa-legal-tab').each(function() {
					const active = this.dataset.lang === tag;
					this.classList.toggle('active', active);
					this.setAttribute('aria-selected', active ? 'true' : 'false');
				});
				dialog.find('.cb-sa-legal-editor').each(function() {
					this.hidden = this.dataset.lang !== tag;
				});
				module.showVersion(dialog);
				module.currentEditor(dialog).trigger('focus');
			});

			// Keep the editor's selection while a toolbar or insert button is pressed
			dialog.on('mousedown', '.cb-sa-legal-tool, .cb-sa-legal-insert', function(event) {
				event.preventDefault();
			});

			dialog.on('click', '.cb-sa-legal-tool', function() {
				const editor = module.currentEditor(dialog);
				editor.trigger('focus');
				const command = this.dataset.command;
				if (command === 'heading') {
					const inHeading = cbj(window.getSelection()?.anchorNode).closest('h3').length > 0;
					document.execCommand('formatBlock', false, inHeading ? 'p' : 'h3');
				}
				else if (command === 'createLink') {
					const address = window.prompt(dialog.data('text-link'), 'https://');
					if (address && address !== 'https://') {
						document.execCommand('createLink', false, address);
					}
				}
				else {
					document.execCommand(command, false, null);
				}
				module.markWritten(dialog, editor);
			});

			dialog.on('click', '.cb-sa-legal-insert', function() {
				const editor = module.currentEditor(dialog);
				editor.trigger('focus');
				document.execCommand('insertHTML', false, cbj(this).data('html'));
				module.markWritten(dialog, editor);
			});

			dialog.on('click', '.cb-sa-legal-use-template', function() {
				const editor = module.currentEditor(dialog);
				editor.html(dialog.data('template') || '');
				module.markWritten(dialog, editor);
				editor.trigger('focus');
			});

			dialog.on('input', '.cb-sa-legal-editor', function() {
				module.unmarkFilledGaps(this);
				module.markWritten(dialog, cbj(this));
			});

			// The panel opens beside the dialog, above its backdrop, and the dialog stays open: the draft comes back into
			// this editor as an unsaved draft (configbox/adminassistantpage::insertDraft)
			dialog.on('click', '.cb-sa-legal-draft', function() {
				const active = dialog.find('.cb-sa-legal-tab.active');
				const question = String(dialog.data('text-draft'))
					.replace('%1$s', dialog.find('.modal-title').text())
					.replace('%2$s', active.find('span').first().text());
				cbrequire(['configbox/adminassistant'], function(assistant) {
					assistant.offerMessage(question);
				});
			});

			dialog.on('click', '.cb-sa-legal-save', function() {
				module.save(page, dialog, cbj(this));
			});

			dialog.get(0).addEventListener('hidden.bs.modal', function() {
				const opener = dialog.data('opener');
				if (opener && document.body.contains(opener)) {
					opener.focus();
				}
			});
		},

		/**
		 * @param {jQuery} dialog
		 * @returns {jQuery} The editor of the open language tab
		 */
		currentEditor: function(dialog) {
			return dialog.find('.cb-sa-legal-editor:not([hidden])').first();
		},

		/**
		 * The tab's "Missing" goes once the editor has text, and comes back when it is emptied.
		 *
		 * @param {jQuery} dialog
		 * @param {jQuery} editor
		 */
		markWritten: function(dialog, editor) {
			const tag = editor.attr('data-lang');
			const empty = editor.text().trim() === '';
			dialog.find('.cb-sa-legal-tab').filter(function() { return this.dataset.lang === tag; }).find('.cb-sa-legal-tab-missing').prop('hidden', !empty);
			// Changed after a save: the note says again what the next save makes of it
			editor.removeAttr('data-saved-version');
			module.showVersion(dialog);
		},

		/**
		 * Before saving the note says what saving makes of the text, after saving (until the next change) which version it
		 * was saved as. Only a text with words in it is saved as a version.
		 *
		 * @param {jQuery} dialog
		 */
		showVersion: function(dialog) {
			const editor = module.currentEditor(dialog);
			const saved = editor.attr('data-saved-version');
			const empty = editor.text().trim() === '';
			const text = saved
				? String(dialog.data('text-version-saved')).replace('%s', saved)
				: String(dialog.data('text-version')).replace('%s', editor.attr('data-version') || '1');
			dialog.find('.cb-sa-legal-version').text(empty ? '' : text).prop('hidden', empty);
		},

		/**
		 * @param {jQuery} dialog
		 * @returns {string[]} The texts of a place to fill in ([fill in] in the admin's language, and in English)
		 */
		gapMarkers: function(dialog) {
			const markers = dialog.data('gap-markers');
			return Array.isArray(markers) ? markers.filter((marker) => typeof marker === 'string' && marker.trim() !== '') : [];
		},

		/**
		 * Puts a <mark> around every place to fill in that is plain text in the editor: a saved text has lost its
		 * highlights, so a reopened text shows its places as "Use the template" does.
		 *
		 * @param {jQuery} dialog
		 * @param {HTMLElement} editor
		 */
		markGaps: function(dialog, editor) {

			const markers = module.gapMarkers(dialog).map((marker) => marker.toLowerCase());
			if (!markers.length) {
				return;
			}

			const walker = document.createTreeWalker(editor, NodeFilter.SHOW_TEXT);
			const nodes = [];
			while (walker.nextNode()) {
				if (!walker.currentNode.parentElement?.closest('mark')) {
					nodes.push(walker.currentNode);
				}
			}

			nodes.forEach(function(node) {
				let rest = node;
				while (rest) {
					const lower = rest.nodeValue.toLowerCase();
					let at = -1;
					let length = 0;
					markers.forEach(function(marker) {
						const index = lower.indexOf(marker);
						if (index !== -1 && (at === -1 || index < at)) {
							at = index;
							length = marker.length;
						}
					});
					if (at === -1) {
						break;
					}
					const gap = rest.splitText(at);
					rest = gap.splitText(length);
					const mark = document.createElement('mark');
					gap.parentNode.insertBefore(mark, gap);
					mark.appendChild(gap);
				}
			});
		},

		/**
		 * A highlighted place whose text was typed over is no longer a place to fill in: its highlight goes.
		 *
		 * @param {HTMLElement} editor
		 */
		unmarkFilledGaps: function(editor) {
			const filled = Array.from(editor.querySelectorAll('mark')).filter((mark) => !/^\s*\[[^\]]{1,80}\]\s*$/.test(mark.textContent));
			if (!filled.length) {
				return;
			}
			// The caret stays where it is typed: moving its text node out of the mark would drop it to the start
			const selection = window.getSelection();
			const caretNode = selection?.anchorNode ?? null;
			const caretOffset = selection?.anchorOffset ?? 0;
			filled.forEach(function(mark) {
				const parent = mark.parentNode;
				while (mark.firstChild) {
					parent.insertBefore(mark.firstChild, mark);
				}
				parent.removeChild(mark);
			});
			if (caretNode && caretNode.isConnected && editor.contains(caretNode)) {
				selection.collapse(caretNode, caretOffset);
			}
		},

		/**
		 * @param {jQuery} page
		 * @param {jQuery} dialog
		 * @param {jQuery} button
		 */
		save: async function(page, dialog, button) {

			if (button.hasClass('is-busy')) {
				return;
			}

			const key = dialog.data('key');
			const data = {key: key, cb_form_token: page.data('form-token')};
			const texts = {};

			dialog.find('.cb-sa-legal-editor').each(function() {
				const html = this.textContent.trim() === '' ? '' : this.innerHTML;
				texts[this.dataset.lang] = html;
				data[`text_${this.dataset.lang.replace('-', '_')}`] = html;
			});

			button.addClass('is-busy').prop('disabled', true).attr('aria-busy', 'true');
			dialog.find('.cb-sa-legal-error').prop('hidden', true).empty();
			dialog.find('.cb-sa-legal-gaps').prop('hidden', true).empty();

			let response;
			try {
				response = await server.request('adminsetupassistant', 'storeLegalText', data);
			}
			catch (error) {
				response = {ok: false, errors: []};
			}

			button.removeClass('is-busy').prop('disabled', false).removeAttr('aria-busy');

			if (!response.ok) {
				module.showError(page, dialog, response);
				return;
			}

			page.find('.cb-sa-legal-rows').html(response.data.rowsHtml);

			// Saved: each language says the version it was saved as, the next save makes the one after; nothing to cancel any more
			const versions = response.data.versions ?? {};
			dialog.find('.cb-sa-legal-editor').each(function() {
				const version = Number(versions[this.dataset.lang] ?? 0);
				if (version > 0) {
					this.setAttribute('data-saved-version', String(version));
					this.setAttribute('data-version', String(version + 1));
				}
			});
			module.showVersion(dialog);
			dialog.find('.cb-sa-legal-dismiss').text(dialog.data('text-close'));

			const gaps = response.data.gaps ?? 0;
			const gapsNote = dialog.find('.cb-sa-legal-gaps');

			// Saved with the template's places to fill in still in it: the dialog stays open and says so
			if (gaps > 0) {
				gapsNote.text(response.data.gapsWarning ?? '').prop('hidden', false);
			}
			else {
				gapsNote.prop('hidden', true).empty();
				bootstrap.Modal.getInstance(dialog.get(0))?.hide();
				cbrequire(['configbox/setupAssistant'], function(assistant) {
					assistant.toast(page, response.data.message);
				});
			}

			page.get(0).dispatchEvent(new CustomEvent('cbx:legal-text-saved', {bubbles: true, detail: {key: key, texts: texts, gaps: gaps}}));
		},

		/**
		 * @param {jQuery} page
		 * @param {jQuery} dialog
		 * @param {Object} response
		 */
		showError: function(page, dialog, response) {
			const text = (response.errors ?? []).join(' ') || page.data('text-failed');
			dialog.find('.cb-sa-legal-error').text(text).prop('hidden', false);
		},

	};

	return module;

});
