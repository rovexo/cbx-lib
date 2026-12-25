/* global define, window, document, navigator, URL */

/**
 * @module configbox/googleSetup
 *
 * Back office, Conversion tracking > Google set-up. Entries are created one request each, in the order of the page
 * (a tag needs its trigger); what exists is skipped, so an interrupted run goes on where it stopped.
 * The page shows the steps, "Google is set up" or "connection ended". Which one is the server's to say: when a check
 * finds it otherwise, the page loads again.
 */
define(['configbox/server', 'configbox/tomselect'], function(server, tomselect) {

	'use strict';

	const CONTROLLER = 'admingooglesetup';

	/** Google counts requests over 100 seconds */
	const BUSY_WAIT_MS = 15000;
	const BUSY_TRIES = 8;

	let bound = false;
	let existing = {};

	const root = () => document.querySelector('.cb-google-setup');
	const find = (selector) => root().querySelector(selector);
	const text = (key, ...values) => values.reduce((out, value, index) => out.replace(`%${index + 1}$s`, value).replace('%s', value), JSON.parse(root().dataset.texts)[key]);
	const pause = (ms) => new Promise((resolve) => { window.setTimeout(resolve, ms); });

	const showError = (message) => {
		const box = find('.cb-google-setup-error');
		box.textContent = message;
		box.hidden = (message === '');
	};

	const setBusy = (button, busy) => {
		button.disabled = busy;
		const spinner = button.querySelector('.spinner-border');
		if (spinner) {
			spinner.hidden = !busy;
		}
	};

	/** The page without what the last action left in its address, and with a new result if there is one */
	const pageUrl = (result = '') => {
		const url = new URL(window.location.href);
		['google_result', 'change'].forEach((name) => { url.searchParams.delete(name); });
		if (result !== '') {
			url.searchParams.set('google_result', result);
		}
		url.hash = '';
		return url.href;
	};

	const isFinished = () => root().dataset.finished === '1';

	/** Asks the store; waits and repeats while Google wants it slower. onWait hears about it. */
	const ask = async (task, data = {}, onWait = () => {}) => {
		for (let attempt = 1; ; attempt++) {
			const response = await server.request(CONTROLLER, task, data);
			if (response.ok) {
				return response.data;
			}
			if (response.code === 'GOOGLE_CONNECTION_ENDED') {
				// The page then says so and offers to connect again
				window.location.href = pageUrl();
				await new Promise(() => {});
			}
			if (response.status !== 429 || attempt >= BUSY_TRIES) {
				throw new Error(response.errors.join(' '));
			}
			onWait();
			await pause(BUSY_WAIT_MS);
		}
	};

	const allKeys = () => Array.from(root().querySelectorAll('.cb-google-entries [data-keys]')).flatMap((row) => row.dataset.keys.split(' '));
	const missingKeys = () => allKeys().filter((key) => !existing[key]);

	const showStates = (unpublished) => {
		root().querySelectorAll('.cb-google-entries [data-keys]').forEach((row) => {
			const exists = row.dataset.keys.split(' ').every((key) => existing[key]);
			const badge = row.querySelector('.cb-google-state');
			badge.textContent = text(exists ? 'exists' : 'missing');
			badge.classList.toggle('text-bg-success', exists);
			badge.classList.toggle('text-bg-warning', !exists);
		});
		if (isFinished()) {
			return;
		}
		root().querySelectorAll('[data-google-system]').forEach((line) => {
			const keys = Array.from(root().querySelectorAll(`.cb-google-entries [data-system="${line.dataset.googleSystem}"]`)).flatMap((row) => row.dataset.keys.split(' '));
			const missing = keys.filter((key) => !existing[key]).length;
			const badge = line.querySelector('.cb-google-system-state');
			badge.textContent = missing ? text('missingCount', missing) : text('exists');
			badge.classList.toggle('text-bg-success', missing === 0);
			badge.classList.toggle('text-bg-warning', missing !== 0);
		});
		const count = missingKeys().length;
		const create = find('.trigger-google-create');
		create.textContent = text('create', count);
		create.hidden = (count === 0);
		find('.cb-google-complete').hidden = (count !== 0);
		find('.cb-google-entry-buttons').hidden = false;
		find('[data-google-step="entries"]').classList.toggle('is-done', count === 0);
		find('[data-google-step="entries"]').classList.toggle('is-current', count !== 0);
		find('[data-google-step="publish"]').classList.toggle('is-current', count === 0 && unpublished);
		find('.trigger-google-publish').disabled = !(unpublished && count === 0);
	};

	const showChecking = (checking) => {
		if (isFinished()) {
			setBusy(find('.trigger-google-check'), checking);
			return;
		}
		find('.cb-google-checking').hidden = !checking;
		find('.cb-google-entry-buttons').hidden = checking;
		if (checking) {
			find('.cb-google-entry-error').hidden = true;
		}
	};

	const check = async () => {
		showError('');
		showChecking(true);
		try {
			const data = await ask('check');
			if (data.finished !== isFinished() && root().dataset.changing !== '1') {
				window.location.href = pageUrl();
				return;
			}
			existing = data.entries;
			find('.cb-google-open').href = data.url;
			showStates(data.unpublished);
		}
		catch (error) {
			showError(error.message);
		}
		showChecking(false);
	};

	const create = async () => {

		const keys = missingKeys();
		const progress = find('.cb-google-progress');
		const bar = progress.querySelector('.progress');
		const line = progress.querySelector('.cb-google-progress-text');
		const errorBox = find('.cb-google-entry-error');
		let touchedContainer = !find('.trigger-google-publish').disabled;

		const show = (done) => {
			const percent = Math.round(100 * done / keys.length);
			bar.setAttribute('aria-valuenow', String(percent));
			bar.querySelector('.progress-bar').style.width = `${percent}%`;
			line.textContent = text('progress', done, keys.length);
		};

		errorBox.hidden = true;
		find('.cb-google-entry-buttons').hidden = true;
		progress.hidden = false;
		show(0);

		for (const [index, key] of keys.entries()) {
			try {
				const data = await ask('create', { entry: key }, () => { line.textContent = text('waiting'); });
				existing[key] = true;
				touchedContainer = touchedContainer || !!find(`.cb-google-entries [data-keys~="${key}"][data-system="gtm"]`);
				find('.cb-google-open').href = data.url;
				show(index + 1);
			}
			catch (error) {
				const title = find(`.cb-google-entries [data-keys~="${key}"] .cb-google-entry-title`).textContent;
				errorBox.querySelector('strong').textContent = text('refused', title);
				errorBox.querySelector('span').textContent = error.message;
				errorBox.hidden = false;
				break;
			}
		}

		progress.hidden = true;
		showStates(touchedContainer);
		// Only Analytics lacked something: there is nothing to publish, so this may have been the last step
		if (!touchedContainer && missingKeys().length === 0) {
			await check();
		}
	};

	const loadTargets = async () => {
		try {
			const data = await ask('getTargets');
			[['property', data.properties], ['container', data.containers]].forEach(([name, choices]) => {
				const select = find(`select[name="${name}"]`);
				Object.entries(choices).forEach(([value, label]) => {
					select.add(new window.Option(label, value, false, value === select.dataset.current));
				});
				tomselect.enhance(select, { allowEmptyOption: true, sortField: '$order' });
			});
			find('.cb-google-targets-form').hidden = false;
		}
		catch (error) {
			showError(error.message);
		}
		find('.cb-google-targets-loading').hidden = true;
	};

	/** Runs an action behind a button; true when it worked */
	const run = async (button, action) => {
		showError('');
		setBusy(button, true);
		try {
			await action();
			return true;
		}
		catch (error) {
			showError(error.message);
			setBusy(button, false);
			return false;
		}
	};

	const actions = {

		'.trigger-google-copy': async (button) => {
			try {
				await navigator.clipboard.writeText(button.dataset.copy);
				button.textContent = button.dataset.done;
			}
			catch (error) {
				// No clipboard (an insecure page, a refusal): the text is on the screen to copy by hand
			}
		},

		'[data-google-way]': (button) => {
			root().querySelectorAll('[data-google-way]').forEach((other) => {
				const chosen = (other === button);
				other.classList.toggle('btn-primary', chosen);
				other.classList.toggle('btn-outline-primary', !chosen);
				other.setAttribute('aria-pressed', String(chosen));
			});
			root().querySelectorAll('[data-google-panel]').forEach((panel) => {
				panel.hidden = (panel.dataset.googlePanel !== button.dataset.googleWay);
			});
		},

		'.trigger-google-disconnect': async (button) => {
			if (window.confirm(text('confirmDisconnect')) && await run(button, () => ask('disconnect'))) {
				window.location.href = pageUrl();
			}
		},

		'.trigger-google-check': check,
		'.trigger-google-create': create,

		'.trigger-google-publish': async (button) => {
			if (window.confirm(text('confirmPublish')) && await run(button, () => ask('publishWorkspace'))) {
				window.location.href = pageUrl('published');
			}
		}

	};

	const onSubmit = async (event) => {
		const form = event.target;
		const button = form.querySelector('[type="submit"]');
		if (form.matches('.cb-google-connect-form')) {
			event.preventDefault();
			await run(button, async () => {
				const data = await ask('startSignIn', { client_id: form.elements.client_id.value, client_secret: form.elements.client_secret.value, return_url: pageUrl() });
				window.location.href = data.url;
			});
		}
		else if (form.matches('.cb-google-targets-form')) {
			event.preventDefault();
			if (await run(button, () => ask('chooseTargets', { property: form.elements.property.value, container: form.elements.container.value }))) {
				window.location.href = pageUrl();
			}
		}
	};

	return {

		initOnce: function() {
			if (bound) {
				return;
			}
			bound = true;
			document.addEventListener('submit', onSubmit);
			document.addEventListener('click', (event) => {
				Object.entries(actions).forEach(([selector, action]) => {
					const button = event.target.closest(selector);
					if (button && root()?.contains(button)) {
						action(button);
					}
				});
			});
		},

		initEach: function() {
			if (!root()) {
				return;
			}
			root().querySelectorAll('.cb-google-connect-form [type="submit"]').forEach((button) => { button.disabled = false; });
			if (root().dataset.connected === '1' && !isFinished()) {
				loadTargets();
			}
			if (root().dataset.connected === '1' && root().dataset.hasTargets === '1') {
				// What is live lags a little behind the publishing
				if (isFinished() && root().dataset.justPublished === '1') {
					existing = Object.fromEntries(allKeys().map((key) => [key, true]));
					showStates(false);
					return;
				}
				check();
			}
		}

	};

});
