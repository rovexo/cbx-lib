/**
 * @module configbox/adminTaxClassEuRates
 *
 * The EU rates of a tax class (views/admintaxclasseurates):
 * - the class select shows the chosen class (its GET form is sent);
 * - the "Rate used for this class" select saves at once (task setCategory) with a busy state, then reloads the screen;
 * - an override field saves when it is left or Enter is pressed (task saveOverride): busy while it saves, the row is
 *   replaced by the one the server draws (part row: "shipped N" and the Override / Changes badge), an error is shown
 *   below the field and the old value comes back;
 * - "Find a country..." filters the rows by name or code.
 *
 * Bound on the document; initEach applies the search after the screen is injected by XHR.
 *
 * Events (bubble from the row or the select):
 * - cbTaxClassEuRateSaved (detail {country, row}) - after an override was saved or cleared.
 * - cbTaxClassEuCategorySaved (detail {category}) - after the class's rate was changed, before the reload.
 */
define(['cbj', 'configbox/server'], function(cbj, server) {

	"use strict";

	const VIEW = '[data-cb-taxclass-eurates]';

	/**
	 * @exports configbox/adminTaxClassEuRates
	 */
	const module = {

		initOnce: function() {
			cbj(document).on('change', `${VIEW} [data-cb-eurates-class]`, function() {
				this.form?.requestSubmit();
			});
			cbj(document).on('change', `${VIEW} [data-cb-eurates-category]`, module.onCategoryChange);
			cbj(document).on('change', `${VIEW} [data-cb-eurates-override]`, module.onOverrideChange);
			cbj(document).on('keydown', `${VIEW} [data-cb-eurates-override]`, function(event) {
				if (event.key === 'Enter') {
					event.preventDefault();
					this.blur();
				}
			});
			cbj(document).on('input', `${VIEW} [data-cb-eurates-search]`, function() {
				module.filter(this.closest(VIEW));
			});
		},

		/**
		 * @param {HTMLElement|jQuery} [view]
		 */
		initEach: function(view) {
			cbj(view || document).find(VIEW).addBack(VIEW).each(function() {
				module.filter(this);
			});
		},

		/**
		 * Shows the rows whose name or code contains the search text.
		 *
		 * @param {HTMLElement} view
		 */
		filter: function(view) {
			if (!view) {
				return;
			}
			const text = (view.querySelector('[data-cb-eurates-search]')?.value ?? '').trim().toLowerCase();
			let shown = 0;
			view.querySelectorAll('[data-cb-eurates-row]').forEach((row) => {
				const match = text === '' || row.dataset.name.includes(text) || row.dataset.country.toLowerCase().includes(text);
				row.hidden = !match;
				shown += match ? 1 : 0;
			});
			const none = view.querySelector('[data-cb-eurates-nomatch]');
			if (none) {
				none.hidden = shown > 0;
			}
		},

		/**
		 * @param {Event} event
		 */
		onCategoryChange: async function(event) {
			const select = event.currentTarget;
			const view = select.closest(VIEW);
			const wrap = select.closest('.cb-taxclass-eurates-busy-wrap');
			select.disabled = true;
			wrap?.classList.add('cb-busy');
			const response = await server.request('admintaxclasseurates', 'setCategory', {class_id: view.dataset.classId, category: select.value});
			if (!response.ok) {
				select.disabled = false;
				wrap?.classList.remove('cb-busy');
				module.showError(select, response.errors.join(' '));
				return;
			}
			select.dispatchEvent(new CustomEvent('cbTaxClassEuCategorySaved', {bubbles: true, detail: {category: select.value}}));
			window.location.reload();
		},

		/**
		 * @param {Event} event
		 */
		onOverrideChange: async function(event) {
			const input = event.currentTarget;
			const view = input.closest(VIEW);
			const tableRow = input.closest('[data-cb-eurates-row]');
			const country = tableRow.dataset.country;

			module.showError(input, '');
			input.readOnly = true;
			tableRow.classList.add('cb-busy');
			tableRow.setAttribute('aria-busy', 'true');

			const response = await server.request('admintaxclasseurates', 'saveOverride', {class_id: view.dataset.classId, country, rate: input.value});

			input.readOnly = false;
			tableRow.classList.remove('cb-busy');
			tableRow.removeAttribute('aria-busy');

			if (!response.ok) {
				input.value = input.dataset.saved ?? '';
				module.showError(input, response.errors.join(' '));
				return;
			}

			const row = response.data.row;
			// The server draws the row again (part row): the value, "shipped N" and the badge as after a reload
			const html = response.data.rowHtml ?? '';
			let newRow = tableRow;
			if (html !== '') {
				const holder = document.createElement('tbody');
				holder.innerHTML = html.trim();
				newRow = holder.querySelector('[data-cb-eurates-row]') ?? tableRow;
				tableRow.replaceWith(newRow);
				module.filter(view);
			}
			newRow.dispatchEvent(new CustomEvent('cbTaxClassEuRateSaved', {bubbles: true, detail: {country, row}}));
		},

		/**
		 * Shows (or with '' removes) a message under a field.
		 *
		 * @param {HTMLElement} field
		 * @param {string} message
		 */
		showError: function(field, message) {
			const holder = field.closest('td, .cb-taxclass-eurates-field');
			holder?.querySelector('.cb-taxclass-eurates-error')?.remove();
			field.classList.toggle('is-invalid', message !== '');
			if (message !== '' && holder) {
				const line = document.createElement('div');
				line.className = 'invalid-feedback d-block cb-taxclass-eurates-error';
				line.setAttribute('role', 'alert');
				line.textContent = message;
				holder.append(line);
			}
		},

	};

	return module;

});
