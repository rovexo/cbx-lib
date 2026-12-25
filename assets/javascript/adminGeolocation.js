/**
 * @module configbox/adminGeolocation
 *
 * Settings > IP Geolocation tracking:
 *
 * - The database file ([data-cb-geo-db]): sends a chosen file in pieces (it is bigger than many servers take at once),
 *   or has the server fetch it from MaxMind with the account data as they are typed.
 * - "Try it" ([data-cb-geo-test]): looks one address up with the settings as they are typed.
 *
 * Handlers are delegated from the document, so they survive the form being drawn again after a save.
 *
 * Events (bubbling):
 * - cbGeolocationDatabaseInstalled   on [data-cb-geo-db], a new database is in use
 * - cbGeolocationTried               on [data-cb-geo-test], detail {ok, found, message, place}
 */
define(['cbj', 'configbox/server'], function(cbj, server) {

	"use strict";

	const DATABASE = '[data-cb-geo-db]';
	const TEST = '[data-cb-geo-test]';

	/**
	 * @exports configbox/adminGeolocation
	 */
	const module = {

		initOnce: function() {

			cbj(document).on('change', DATABASE + ' .cb-geo-db-file', function() {
				const file = this.files[0];
				// So that choosing the same file again is a change
				const box = this.closest(DATABASE);
				if (file) {
					module.upload(box, file).finally(() => { this.value = ''; });
				}
			});

			cbj(document).on('click', DATABASE + ' .cb-geo-db-download', function() {
				module.download(this.closest(DATABASE));
			});

			cbj(document).on('click', TEST + ' .cb-geo-test-run', function() {
				module.tryOut(this.closest(TEST));
			});

			// Enter would send the whole Settings form
			cbj(document).on('keydown', TEST + ' .cb-geo-test-ip', function(event) {
				if (event.key === 'Enter') {
					event.preventDefault();
					module.tryOut(this.closest(TEST));
				}
			});

			cbj(document).on('change', 'select[name="geolocation_type"]', function() {
				const form = this.closest('form, .cb-form');
				form?.querySelector('.cb-geo-test-result')?.replaceChildren();
				form?.querySelector('.cb-geo-last-problem')?.remove();
				module.updateAddressField(form);
			});

			cbj(document).on('cbViewInjected', () => module.updateAddressField(document));
			module.updateAddressField(document);
		},

		/**
		 * A service that only knows the visitor of the request itself takes no other address.
		 *
		 * @param {Document|HTMLElement|null} root
		 */
		updateAddressField: function(root) {
			const test = root?.querySelector(TEST);
			const service = root?.querySelector('select[name="geolocation_type"]')?.value;
			if (test && service) {
				test.querySelector('.cb-geo-test-ip').hidden = test.dataset.onlyThisVisitor.split(',').includes(service);
			}
		},

		/**
		 * @param {HTMLElement} element Anything in the form
		 * @returns {{service: string, settings: Object, account: Object}} The geolocation fields as they are typed
		 */
		readForm: function(element) {

			const form = element.closest('form, .cb-form');
			const value = (name) => form?.querySelector(`[name="${name}"]`)?.value ?? '';
			const service = value('geolocation_type');
			const prefix = `gsetting_${service}_`;
			const settings = {};

			form?.querySelectorAll(`[name^="${prefix}"]`).forEach((field) => {
				settings[field.name.slice(prefix.length)] = field.value;
			});

			return {
				service,
				settings,
				account: {maxmind_user_id: value('maxmind_user_id'), maxmind_license_key: value('maxmind_license_key')}
			};
		},

		/**
		 * @param {HTMLElement} box
		 * @param {File} file
		 */
		upload: async function(box, file) {

			const pieceBytes = Number(box.dataset.pieceBytes);
			const uploadId = Array.from(crypto.getRandomValues(new Uint8Array(16)), (byte) => byte.toString(16).padStart(2, '0')).join('');

			module.showProgress(box, box.dataset.textUploading.replace('%s', '0'), 0);

			let response = {ok: false, errors: []};

			for (let offset = 0; offset < file.size; offset += pieceBytes) {

				const isLast = offset + pieceBytes >= file.size;

				if (isLast) {
					module.showProgress(box, box.dataset.textChecking, 100);
				}

				response = await module.send('uploadGeolocationDatabase', {
					upload_id: uploadId,
					offset: offset,
					total: file.size,
					piece: new File([file.slice(offset, offset + pieceBytes)], 'piece')
				});

				if (!response.ok) {
					break;
				}

				if (!isLast) {
					const percent = Math.floor((offset + pieceBytes) / file.size * 100);
					module.showProgress(box, box.dataset.textUploading.replace('%s', String(percent)), percent);
				}
			}

			module.showResult(box, response);
		},

		/**
		 * @param {HTMLElement} box
		 */
		download: async function(box) {

			const {settings, account} = module.readForm(box);

			module.showProgress(box, box.dataset.textDownloading, null);
			module.showResult(box, await module.send('downloadGeolocationDatabase', {edition: settings.maxmind_edition ?? '', ...account}));
		},

		/**
		 * One request; a lost connection is an answer that is not ok.
		 *
		 * @param {string} task
		 * @param {Object} data
		 * @returns {Promise<{ok: boolean, data: Object, errors: string[]}>}
		 */
		send: async function(task, data) {

			const payload = {...data, cb_form_token: server.config.formToken};

			try {
				if (!(payload.piece instanceof File)) {
					return await server.request('adminconfig', task, payload);
				}
				return await new Promise((resolve) => {
					server.makeRequest('adminconfig', task, payload)
						.done((body, textStatus, jqXhr) => resolve(server.normaliseResponse(jqXhr.status, jqXhr.responseText)))
						.fail((jqXhr) => resolve(jqXhr.status ? server.normaliseResponse(jqXhr.status, jqXhr.responseText) : {ok: false, errors: []}));
				});
			}
			catch (error) {
				window.console.error(error);
				return {ok: false, errors: []};
			}
		},

		/**
		 * @param {HTMLElement} box
		 * @param {string} text
		 * @param {number|null} percent null: how far it is, is not known - no bar
		 */
		showProgress: function(box, text, percent) {

			const progress = box.querySelector('.cb-geo-db-progress');
			const bar = progress.querySelector('.progress-bar');

			box.querySelector('.cb-geo-db-actions').hidden = true;
			box.querySelector('.cb-geo-db-result').replaceChildren();
			box.setAttribute('aria-busy', 'true');
			progress.hidden = false;
			progress.querySelector('.progress').hidden = percent === null;
			bar.style.width = `${percent ?? 0}%`;
			bar.setAttribute('aria-valuenow', String(percent ?? 0));

			const line = progress.querySelector('.cb-geo-db-progress-text');
			if (line.textContent !== text) {
				line.textContent = text;
			}
		},

		/**
		 * @param {HTMLElement} box
		 * @param {{ok: boolean, data: Object, errors: string[]}} response
		 */
		showResult: function(box, response) {

			const done = response.ok && response.data?.done;

			box.querySelector('.cb-geo-db-progress').hidden = true;
			box.querySelector('.cb-geo-db-actions').hidden = false;
			box.removeAttribute('aria-busy');

			if (done) {
				box.querySelector('.cb-geo-db-state').innerHTML = response.data.html;
			}

			module.showMessage(box.querySelector('.cb-geo-db-result'), done, done ? box.dataset.textDone : (response.errors?.join(' ') || box.dataset.textFailed));

			if (done) {
				box.dispatchEvent(new CustomEvent('cbGeolocationDatabaseInstalled', {bubbles: true}));
			}
		},

		/**
		 * @param {HTMLElement} test
		 */
		tryOut: async function(test) {

			const button = test.querySelector('.cb-geo-test-run');
			const result = test.querySelector('.cb-geo-test-result');

			if (button.disabled) {
				return;
			}

			const {service, settings, account} = module.readForm(test);

			button.disabled = true;
			button.classList.add('cb-busy');
			result.replaceChildren();

			const response = await module.send('tryGeolocation', {
				service: service,
				ip: test.querySelector('.cb-geo-test-ip').value,
				settings: JSON.stringify(settings),
				...account
			});

			button.disabled = false;
			button.classList.remove('cb-busy');

			const detail = {
				ok: response.ok,
				found: response.data?.found ?? false,
				message: response.ok ? response.data.message : (response.errors?.join(' ') || test.dataset.textFailed),
				place: response.data?.place ?? {}
			};

			module.showMessage(result, detail.ok, detail.message);
			test.dispatchEvent(new CustomEvent('cbGeolocationTried', {bubbles: true, detail: detail}));
		},

		/**
		 * @param {HTMLElement} target
		 * @param {boolean} isGood
		 * @param {string} text
		 */
		showMessage: function(target, isGood, text) {
			const message = document.createElement('div');
			message.className = `alert alert-${isGood ? 'success' : 'warning'}`;
			message.textContent = text;
			target.replaceChildren(message);
		}

	};

	return module;

});
