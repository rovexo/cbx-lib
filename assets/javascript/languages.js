/**
 * The back office screens of "Languages": adding one, its progress, the list of its texts, the store's words.
 * Hooks: .cb-languages (data-screen, data-language, data-is-ready once clicks are heard), data-languages-*.
 * A form's buttons come disabled, with data-languages-once-ready: sent before this script is there, the browser
 * would send the plain form and what was entered would be gone.
 *
 * @module configbox/languages
 * @see configbox/translationTexts  one text with its buttons
 */
import server from 'configbox/server';
import tomselect from 'configbox/tomselect';
import texts from 'configbox/translationTexts';

const CONTROLLER = 'adminlanguages';

/** How often the page looks what an agent, or the job of the server, has done meanwhile */
const LOOK_EVERY_MS = 8000;

/** How long the page waits when the AI provider does not answer at the moment */
const ASK_AGAIN_MS = 30000;

let isBound = false;

const root = () => document.querySelector('.cb-languages');
const language = () => root()?.dataset.language ?? '';
const wordings = () => JSON.parse(root().dataset.texts);
const format = (number) => number.toLocaleString(server.config.languageTag || undefined);
const wait = (milliseconds) => new Promise((resolve) => { window.setTimeout(resolve, milliseconds); });

const showError = (message) => {
	const box = root()?.querySelector('.cb-languages-error');
	if (box) {
		box.textContent = message;
		box.hidden = message === '';
		if (message !== '') {
			box.scrollIntoView({block: 'nearest'});
		}
	}
};

const ask = (task, data = {}) => texts.ask(task, {language: language(), ...data}, CONTROLLER);

const setBusy = (button, isBusy) => {
	button.disabled = isBusy;
	button.toggleAttribute('aria-busy', isBusy);
	let spinner = button.querySelector('.spinner-border');
	if (!spinner && isBusy) {
		spinner = document.createElement('span');
		spinner.className = 'spinner-border spinner-border-sm me-1';
		spinner.setAttribute('aria-hidden', 'true');
		button.prepend(spinner);
	}
	if (spinner) {
		spinner.hidden = !isBusy;
	}
};

/** Does something with a button busy meanwhile. Where it leaves the page, the button stays busy. */
const withBusy = async (button, work) => {
	showError('');
	setBusy(button, true);
	try {
		if (await work() !== 'leaves') {
			setBusy(button, false);
		}
	}
	catch (error) {
		setBusy(button, false);
		showError(error.message || wordings().failed);
	}
};

const go = (url) => {
	window.location.href = url;
	return 'leaves';
};

const copy = async (button) => {
	const text = document.querySelector(button.dataset.languagesCopy).textContent.trim();
	await navigator.clipboard.writeText(text);
	const was = button.textContent;
	button.textContent = wordings().copied;
	await wait(2000);
	button.textContent = was;
};

// ---- Add a language ------------------------------------------------------------------------------------

const readForm = (form) => {
	const data = new FormData(form);
	return {
		language: form.elements.language.value,
		from: data.get('from'),
		groups: data.getAll('groups').join(','),
		formal: data.get('formal'),
		about: data.get('about'),
		translator: data.get('translator')
	};
};

const updateForm = (form) => {

	const translator = form.elements.translator.value;
	form.querySelectorAll('[data-languages-for]').forEach((element) => {
		element.hidden = element.dataset.languagesFor !== translator || element.dataset.never === '1';
	});

	const kinds = [...form.querySelectorAll('[name="groups"]:checked')];
	const sum = (name) => kinds.reduce((total, kind) => total + Number(kind.dataset[name]), 0);
	const tokens = sum('characters') * Number(form.dataset.tokensPerCharacter);
	const rounded = tokens < 10000 ? Math.ceil(tokens / 1000) * 1000 : Math.round(tokens / 10000) * 10000;

	texts.fillElement(form.querySelector('[data-languages-sum]'), format(sum('count')), format(sum('characters')));
	texts.fillElement(form.querySelector('[data-languages-tokens]'), format(rounded));
	texts.fillElement(form.querySelector('[data-languages-start-text]'), format(sum('count')));
	form.querySelector('.cb-languages-not-in-website').hidden = form.elements.language.selectedOptions[0]?.dataset.notInWebsite !== '1';
};

/** Another language or source has other texts to translate */
const refreshKinds = async (form) => {
	const place = form.querySelector('[data-languages-kinds]');
	place.setAttribute('aria-busy', 'true');
	try {
		const html = await server.fetchHtml(CONTROLLER, 'getKinds', readForm(form));
		place.outerHTML = html;
	}
	catch (error) {
		place.removeAttribute('aria-busy');
		showError(wordings().failed);
	}
	updateForm(form);
};

const tryTexts = async (form, button) => {
	const round = Number(button.dataset.round ?? 0);
	let answer = await ask('tryTexts', {...readForm(form), round});
	// Through once: from the beginning
	if (answer.texts.length === 0 && round > 0) {
		button.dataset.round = 0;
		answer = await ask('tryTexts', {...readForm(form), round: 0});
	}
	const list = form.querySelector('.cb-languages-sample dl');
	list.replaceChildren(...answer.texts.map((text) => {
		const row = document.createElement('div');
		const source = document.createElement('dt');
		const translation = document.createElement('dd');
		source.textContent = texts.short(text.source);
		translation.textContent = new DOMParser().parseFromString(text.translation, 'text/html').body.textContent;
		row.append(source, translation);
		return row;
	}));
	list.parentElement.hidden = answer.texts.length === 0;
	button.dataset.round = Number(button.dataset.round ?? 0) + 1;
};

// ---- Progress ------------------------------------------------------------------------------------------

const refreshStatus = async () => {
	const status = document.querySelector('[data-languages-status]');
	const html = await server.fetchHtml(CONTROLLER, 'getProgress', {language: language()});
	if (!status?.isConnected) {
		return null;
	}
	status.outerHTML = html;
	const fresh = document.querySelector('[data-languages-status]');
	root().querySelectorAll('[data-languages-when]').forEach((element) => {
		element.hidden = !element.dataset.languagesWhen.split(' ').includes(fresh.dataset.state);
	});
	return fresh;
};

/** CBX translates: one portion after the other while the page is open. An agent does: the page looks. */
const follow = async (status) => {

	if (status.dataset.isFollowed) {
		return;
	}
	status.dataset.isFollowed = '1';
	let current = status;
	let failures = 0;

	while (current?.isConnected && ['working', 'waiting'].includes(current.dataset.state)) {
		try {
			if (current.dataset.translator === 'cbx') {
				const step = await ask('step');
				// Nothing for this page: the server's job has the last ones, or it was paused
				if (step.taken === 0) {
					await wait(step.waits ? ASK_AGAIN_MS : LOOK_EVERY_MS / 2);
				}
			}
			else {
				await wait(LOOK_EVERY_MS);
			}
			current = await refreshStatus();
			if (current) {
				current.dataset.isFollowed = '1';
			}
			failures = 0;
		}
		catch (error) {
			failures++;
			if (failures > 4) {
				showError(error.message || wordings().failed);
				return;
			}
			await wait(LOOK_EVERY_MS);
		}
	}
};

// ---- The store's words ---------------------------------------------------------------------------------

const readWords = (form) => [...form.querySelectorAll('[data-languages-word]')].map((row) => ({
	word: row.querySelector('[data-word]').value,
	stays: row.querySelector('[data-stays]').checked,
	translations: Object.fromEntries([...row.querySelectorAll('[data-tag]')].map((field) => [field.dataset.tag, field.value]))
}));

const saveWords = async (form) => {
	const {changed} = await ask('saveWords', {words: JSON.stringify(readWords(form))});
	form.querySelector('[data-languages-words-status]').textContent = wordings().saved;
	const list = form.querySelector('.cb-languages-changed-words');
	list.replaceChildren(...changed.map((entry) => {
		const line = document.createElement('li');
		const text = document.createElement('span');
		const button = document.createElement('button');
		text.textContent = texts.fill(list.dataset.text, entry.translation, entry.word);
		button.type = 'button';
		button.className = 'btn btn-outline-secondary btn-sm';
		button.textContent = list.dataset.action;
		button.addEventListener('click', () => withBusy(button, async () => {
			const {count} = await ask('translateWordAgain', {language: entry.language, word: entry.word});
			line.textContent = texts.fill(list.dataset.done, format(count));
		}));
		line.append(text, ' ', button);
		return line;
	}));
};

// ---- What a click does --------------------------------------------------------------------------------

const onClick = (event) => {

	const find = (name) => event.target.closest('.cb-languages [data-languages-' + name + ']');
	let button;

	if ((button = find('task'))) {
		event.preventDefault();
		withBusy(button, async () => {
			const answer = await ask(button.dataset.languagesTask, {translator: button.dataset.translator ?? ''});
			if (answer.redirectUrl) {
				return go(answer.redirectUrl);
			}
			window.location.reload();
			return 'leaves';
		});
	}
	else if ((button = find('copy'))) {
		copy(button).catch(() => showError(wordings().failed));
	}
	else if ((button = find('try'))) {
		withBusy(button, () => tryTexts(button.form, button));
	}
	else if ((button = find('shop'))) {
		// Opened now, filled later: a window that opens after the answer is taken for an advertisement
		const shop = window.open('', '_blank');
		withBusy(button, async () => {
			try {
				const productId = document.getElementById('cb-languages-productId')?.value ?? 0;
				const {url} = await ask('openShop', {productId});
				if (shop) {
					shop.opener = null;
					shop.location.href = url;
				}
				else {
					return go(url);
				}
			}
			catch (error) {
				shop?.close();
				throw error;
			}
			return '';
		});
	}
	else if ((button = find('approve-all'))) {
		withBusy(button, async () => {
			const filter = Object.fromEntries(new FormData(document.querySelector('.cb-languages-filters')));
			await texts.ask('approveAll', {language: language(), show: filter.show, group: filter.group, productId: filter.productId, search: filter.search});
			window.location.reload();
			return 'leaves';
		});
	}
	else if (find('add-word')) {
		const form = document.querySelector('.cb-languages-words');
		const row = form.querySelector('[data-languages-word-pattern]').content.querySelector('tr').cloneNode(true);
		form.querySelector('tbody').append(row);
		row.querySelector('[data-word]').focus();
	}
	else if ((button = find('remove-word'))) {
		button.closest('tr').remove();
	}
};

const onChange = (event) => {

	const form = event.target.closest('.cb-languages-form');

	if (form) {
		if (['language', 'from'].includes(event.target.name)) {
			refreshKinds(form);
		}
		else {
			updateForm(form);
		}
	}
	else if (event.target.matches('.cb-languages [data-languages-filter]')) {
		event.target.form.requestSubmit();
	}
	else if (event.target.matches('.cb-languages [data-stays]')) {
		event.target.closest('tr').querySelectorAll('[data-tag]').forEach((field) => {
			field.disabled = event.target.checked;
		});
	}
};

const onSubmit = (event) => {

	if (event.target.matches('.cb-languages-form')) {
		event.preventDefault();
		const form = event.target;
		if (form.elements.language.value === '') {
			showError(wordings().chooseLanguage);
			form.elements.language.scrollIntoView({block: 'center'});
			return;
		}
		withBusy(form.querySelector('[data-languages-start]'), async () => go((await ask('prepare', readForm(form))).redirectUrl));
	}
	else if (event.target.matches('.cb-languages-words')) {
		event.preventDefault();
		withBusy(event.target.querySelector('[type="submit"]'), () => saveWords(event.target));
	}
};

export default {

	initOnce: function() {
		if (isBound) {
			return;
		}
		isBound = true;
		document.addEventListener('click', onClick);
		document.addEventListener('change', onChange);
		document.addEventListener('submit', onSubmit);
	},

	initEach: function() {

		if (!root()) {
			return;
		}

		root().querySelectorAll('select[data-languages-select]').forEach((select) => {
			tomselect.enhance(select, {allowEmptyOption: true, sortField: '$order'});
		});

		const form = root().querySelector('.cb-languages-form');
		if (form) {
			updateForm(form);
		}

		root().querySelectorAll('[data-translation-text]:not([data-is-ready])').forEach((row) => {
			row.dataset.isReady = '1';
			const editor = row.querySelector('[data-translation-editor]');
			texts.mount({
				editor,
				actions: row.querySelector('[data-translation-actions]'),
				text: JSON.parse(row.dataset.translationText),
				language: language(),
				label: editor.dataset.label,
				fieldId: editor.dataset.fieldId,
				onChange: (text) => row.classList.toggle('is-approved', text.state === 'approved'),
				onError: showError
			});
		});

		const status = root().querySelector('[data-languages-status]');
		if (status) {
			follow(status);
		}

		root().querySelectorAll('[data-languages-once-ready]').forEach((button) => { button.disabled = false; });
		root().dataset.isReady = '1';
	}

};
