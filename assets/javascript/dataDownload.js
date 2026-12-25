/**
 * @module configbox/dataDownload
 *
 * "Download my data" (customer area, Account security) and "Download all data" (back office, the data protection
 * card): the form is sent in the background, so its button can show that it is working while the server builds the
 * ZIP; what comes back is saved as a file, or - when the server answers JSON - its message is shown in the form.
 *
 * Hooks: .cb-data-download-form - a <form> (its submit button sends it), or any element with data-action whose
 * .cb-data-download-button sends the values of its [data-name] fields (for places inside another form, where a
 * <form> would be dropped by the browser); .cb-data-download-busy (spinner, hidden while idle),
 * .cb-data-download-problem (role=alert); inside the button .cb-data-download-label-idle / .cb-data-download-label-busy
 * (the wording while it works, hidden while idle) and in the form .cb-data-download-busy-note (shown while it works). Events (bubbling, on the form): `cbx:data-download-done` and
 * `cbx:data-download-failed` (detail: {message}). Works on a full page load and after an injection (initEach).
 */
define([], function() {

	"use strict";

	/**
	 * @param {HTMLButtonElement|null} button
	 * @param {boolean} busy
	 */
	const setBusy = (button, busy) => {
		if (!button) {
			return;
		}
		const spinner = button.querySelector('.cb-data-download-busy');
		if (spinner) {
			spinner.hidden = !busy;
			spinner.classList.remove('d-none');
		}
		// The button's two wordings ("Download my data" / "Preparing…") and the note shown while it works
		const idle = button.querySelector('.cb-data-download-label-idle');
		const working = button.querySelector('.cb-data-download-label-busy');
		if (idle && working) {
			idle.hidden = busy;
			working.hidden = !busy;
		}
		const note = button.closest('.cb-data-download-form')?.querySelector('.cb-data-download-busy-note');
		if (note) {
			note.hidden = !busy;
		}
		button.disabled = busy;
		button.setAttribute('aria-busy', busy ? 'true' : 'false');
	};

	/**
	 * @param {Response} response
	 * @returns {string}
	 */
	const fileNameOf = (response) => {
		const disposition = response.headers.get('Content-Disposition') || '';
		const match = /filename="?([^";]+)"?/.exec(disposition);
		return match ? match[1] : 'personal-data.zip';
	};

	/**
	 * @param {Response} response
	 * @returns {Promise<string>} The message of a JSON answer, '' when there is none
	 */
	const messageOf = async (response) => {
		try {
			const answer = await response.json();
			return answer?.detail || answer?.errors?.[0]?.message || answer?.message || '';
		}
		catch (e) {
			return '';
		}
	};

	/**
	 * @param {HTMLElement} form A <form>, or an element with data-action and [data-name] fields
	 * @returns {FormData}
	 */
	const dataOf = (form) => {
		if (form instanceof HTMLFormElement) {
			return new FormData(form);
		}
		const data = new FormData();
		form.querySelectorAll('[data-name]').forEach((field) => data.append(field.dataset.name, field.value));
		return data;
	};

	/**
	 * @param {HTMLElement} form
	 */
	const start = (form) => {

		const isForm = form instanceof HTMLFormElement;
		const button = form.querySelector(isForm ? 'button[type="submit"]' : '.cb-data-download-button');
		const problem = form.querySelector('.cb-data-download-problem');
		const action = isForm ? form.action : form.dataset.action;

		const send = async (event) => {

			event.preventDefault();

			setBusy(button, true);
			if (problem) {
				problem.hidden = true;
			}

			try {
				const response = await fetch(action, { method: 'POST', body: dataOf(form), credentials: 'same-origin' });
				const type = response.headers.get('Content-Type') || '';

				if (!response.ok || type.indexOf('application/zip') === -1) {
					throw new Error((await messageOf(response)) || form.dataset.textFailed || response.statusText || 'Error');
				}

				const blob = await response.blob();
				const url = URL.createObjectURL(blob);
				const link = document.createElement('a');
				link.href = url;
				link.download = fileNameOf(response);
				document.body.appendChild(link);
				link.click();
				link.remove();
				setTimeout(() => URL.revokeObjectURL(url), 10000);

				form.dispatchEvent(new CustomEvent('cbx:data-download-done', { bubbles: true }));
			}
			catch (error) {
				if (problem) {
					problem.textContent = error.message;
					problem.hidden = false;
					problem.classList.remove('d-none');
				}
				form.dispatchEvent(new CustomEvent('cbx:data-download-failed', { bubbles: true, detail: { message: error.message } }));
			}
			finally {
				setBusy(button, false);
			}

		};

		if (isForm) {
			form.addEventListener('submit', send);
		}
		else {
			button?.addEventListener('click', send);
		}

	};

	return {

		/**
		 * Starts every download form on the page that is not started yet.
		 */
		initEach: function() {
			document.querySelectorAll('.cb-data-download-form').forEach((form) => {
				if (form.dataset.dataDownloadStarted === '1') {
					return;
				}
				form.dataset.dataDownloadStarted = '1';
				start(form);
			});
		},

	};

});
