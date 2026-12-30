/**
 * A translatable field of a back office form: folds the languages after the first four, and fills in the translations
 * with the store's own AI. Filling in saves nothing: the texts are saved with the form, or taken back with "Undo".
 *
 * Markup: external/kenedo/properties/tmpl/translatable.php and its parts translatable_fold.php,
 * translatable_translate.php, translatable_billed.php. A part that is not there is not missed.
 *
 * Event on .cb-translatable, bubbling: `cbxFieldTranslated`, detail {languages, error} - after the button is done.
 *
 * @module configbox/translateField
 */
import cbj from 'cbj';
import server from 'configbox/server';
import htmleditor from 'configbox/htmleditor';

const CONTROLLER = 'adminformtranslations';

/** Languages asked for at the same time: each is a request of its own, and fills its field as soon as it is there */
const AT_ONCE = 3;

/** For a longer text the other languages do not help the translator */
const OTHERS_UP_TO = 200;

/** @type {WeakMap<HTMLElement, {filled: Map, isBusy: boolean, hasFailed: boolean}>} filled: field => {before, after} */
const states = new WeakMap();

const stateOf = (root) => {
	if (!states.has(root)) {
		states.set(root, {filled: new Map(), isBusy: false, hasFailed: false});
	}
	return states.get(root);
};

/** %s, %1$s, %2$s */
const fill = (text, ...values) => {
	let next = 0;
	return text.replace(/%(?:(\d+)\$)?s/g, (match, number) => String(values[number ? number - 1 : next++] ?? ''));
};

/** An empty paragraph of the editor is no text, a picture alone is one */
const isEmpty = (text) => text.replace(/<(?!img|iframe|video|audio|hr)[^>]*>/gi, '').replace(/&nbsp;|\s/g, '') === '';

/** @returns {Array<{element: HTMLElement, field: HTMLElement, language: string, isDefault: boolean, isFolded: boolean}>} */
const languagesOf = (root) => [...root.querySelectorAll('.cb-translation')].map((element) => ({
	element,
	field: element.querySelector('input[name], textarea[name]'),
	language: element.dataset.language,
	isDefault: element.classList.contains('is-default'),
	isFolded: element.classList.contains('is-folded')
})).filter((entry) => entry.field);

/** What shows a language's state: its tab, or the place above its input */
const placeOf = (root, entry) => root.querySelector(`.cb-lang-switcher[data-target="${CSS.escape(entry.field.name)}"]`) ?? entry.element;

const setHidden = (element, isHidden) => {
	if (element) {
		element.hidden = isHidden;
	}
};

const showFold = (root, entries) => {

	const button = root.querySelector('.cb-translations-fold');
	if (!button) {
		return;
	}

	const texts = JSON.parse(button.dataset.texts);
	const folded = entries.filter((entry) => entry.isFolded);
	const empty = folded.filter((entry) => isEmpty(htmleditor.getText(entry.field))).length;
	let text = texts.fewer;

	if (!root.classList.contains('is-open')) {
		if (folded.length === 1) {
			text = empty ? texts.oneEmpty : texts.one;
		}
		else {
			text = (empty === 0) ? texts.more : (empty === folded.length ? texts.allEmpty : texts.someEmpty);
		}
	}

	button.setAttribute('aria-expanded', String(root.classList.contains('is-open')));
	button.querySelector('.cb-translations-fold-text').textContent = fill(text, folded.length, empty);
};

const showButton = (root, entries) => {

	const button = root.querySelector('.cb-translate-field');
	if (!button) {
		return;
	}

	const state = stateOf(root);
	const texts = JSON.parse(button.dataset.texts);
	const main = entries.find((entry) => entry.isDefault);
	const isMainEmpty = !main || isEmpty(htmleditor.getText(main.field));
	const hasEmpty = entries.some((entry) => !entry.isDefault && isEmpty(htmleditor.getText(entry.field)));

	button.disabled = state.isBusy || isMainEmpty;
	button.setAttribute('aria-busy', String(state.isBusy));
	button.querySelector('.cb-translate-field-text').textContent = state.isBusy ? texts.busy : (state.hasFailed ? texts.retry : (hasEmpty ? texts.idle : texts.again));
	button.querySelector('.cb-translate-field-icon')?.toggleAttribute('hidden', state.isBusy);
	setHidden(button.querySelector('.cb-translate-field-busy'), !state.isBusy);
	setHidden(root.querySelector('.cb-translate-field-hint'), !isMainEmpty);

	const count = state.filled.size;
	setHidden(root.querySelector('.cb-translate-field-result'), state.isBusy || count === 0);
	if (count > 0) {
		root.querySelector('.cb-translate-field-count').textContent = fill(count === 1 ? texts.one : texts.more, count);
	}
};

const show = (root) => {

	const {filled} = stateOf(root);
	const entries = languagesOf(root);

	entries.forEach((entry) => {
		const place = placeOf(root, entry);
		const isNew = filled.has(entry.field);
		entry.element.classList.toggle('is-new', isNew);
		setHidden(place.querySelector('.cb-translation-new'), !isNew);
		setHidden(place.querySelector('.cb-translation-empty'), isNew || !isEmpty(htmleditor.getText(entry.field)));
	});

	showFold(root, entries);
	showButton(root, entries);
};

const showError = (root, message) => {
	const box = root.querySelector('.cb-translate-field-error');
	if (box) {
		box.querySelector('.cb-translate-field-reason').textContent = message;
		box.hidden = message === '';
	}
};

/** What the record in the form belongs to: tells the translator of a new answer its question and product */
const parentsOf = (form) => Object.fromEntries(['question_id', 'page_id', 'product_id']
	.map((name) => [name, parseInt(form?.querySelector(`[name="${name}"]`)?.value ?? '', 10)])
	.filter(([, id]) => id > 0));

/** @returns {Promise<string>} The translation; what the server says went wrong is thrown */
const ask = async (root, button, entries, source, language) => {

	const form = root.closest('form');
	const others = (source.length > OTHERS_UP_TO) ? {} : Object.fromEntries(entries
		.filter((entry) => !entry.isDefault && entry.language !== language)
		.map((entry) => [entry.language, htmleditor.getText(entry.field)])
		.filter(([, text]) => !isEmpty(text)));

	const response = await server.request(CONTROLLER, 'translate', {
		langType: button.dataset.langType,
		id: form?.querySelector('input[name="id"]')?.value || 0,
		language,
		text: source,
		title: form?.querySelector(`[name="${CSS.escape(button.dataset.titleField)}"]`)?.value ?? '',
		others: JSON.stringify(others),
		parents: JSON.stringify(parentsOf(form))
	});

	if (!response.ok) {
		throw new Error(response.errors.join(' '));
	}
	return response.data.text;
};

/** Fills in the languages that are empty. Where none is, all are translated again. */
const translate = async (root, button) => {

	const state = stateOf(root);
	const entries = languagesOf(root);
	const main = entries.find((entry) => entry.isDefault);

	if (state.isBusy || !main) {
		return;
	}

	const source = htmleditor.getText(main.field);
	const others = entries.filter((entry) => !entry.isDefault);
	const empty = others.filter((entry) => isEmpty(htmleditor.getText(entry.field)));
	const waiting = (empty.length ? empty : others).map((entry) => ({...entry, before: htmleditor.getText(entry.field)}));
	const done = [];
	let error = '';

	state.isBusy = true;
	state.hasFailed = false;
	showError(root, '');
	show(root);

	const work = async () => {
		// After a refusal the rest is not asked for: it would be refused as well
		while (waiting.length && error === '') {
			const entry = waiting.shift();
			try {
				const text = await ask(root, button, entries, source, entry.language);
				// Somebody wrote into the field meanwhile: theirs stays
				if (htmleditor.getText(entry.field) !== entry.before) {
					continue;
				}
				const before = state.filled.get(entry.field)?.before ?? entry.before;
				state.filled.set(entry.field, {before, after: text});
				htmleditor.setText(entry.field, text);
				state.filled.set(entry.field, {before, after: htmleditor.getText(entry.field)});
				done.push(entry.language);
				show(root);
			}
			catch (problem) {
				error = error || problem.message;
			}
		}
	};

	await Promise.all(Array.from({length: AT_ONCE}, work));

	state.isBusy = false;
	state.hasFailed = error !== '';
	showError(root, error);
	show(root);
	root.dispatchEvent(new CustomEvent('cbxFieldTranslated', {bubbles: true, detail: {languages: done, error}}));
};

const undo = (root) => {
	const state = stateOf(root);
	const filled = [...state.filled];
	state.filled.clear();
	filled.forEach(([field, {before}]) => htmleditor.setText(field, before));
	state.hasFailed = false;
	showError(root, '');
	show(root);
	root.querySelector('.cb-translate-field')?.focus();
};

/** A text a person changes is theirs: no mark, and "Undo" leaves it alone */
const onInput = (event) => {
	const root = event.target.closest('.cb-translatable');
	if (!root) {
		return;
	}
	const {filled} = stateOf(root);
	const entry = filled.get(event.target);
	if (entry && htmleditor.getText(event.target) !== entry.after) {
		filled.delete(event.target);
	}
	show(root);
};

const toggleFold = (root) => {
	root.classList.toggle('is-open');
	show(root);
};

/** Once per form, whatever number of fields it has */
const addBilled = (form) => {
	const template = form.querySelector('.cb-translate-field-billed-template');
	if (template && !form.querySelector('.cb-translate-field-billed')) {
		const place = form.querySelector('.cb-fields') ?? template.closest('.cb-field');
		place?.after(template.content.cloneNode(true));
	}
};

/**
 * @exports configbox/translateField
 */
const translateField = {

	initOnce: function() {
		cbj(document).on('click', '.cb-translatable .cb-translations-fold', (event) => toggleFold(event.currentTarget.closest('.cb-translatable')));
		cbj(document).on('click', '.cb-translatable .cb-translate-field', (event) => translate(event.currentTarget.closest('.cb-translatable'), event.currentTarget));
		cbj(document).on('click', '.cb-translatable .cb-translate-field-undo', (event) => undo(event.currentTarget.closest('.cb-translatable')));
		cbj(document).on('input change cbx:editor-input', '.cb-translatable :input', onInput);
	},

	/** @param {jQuery} view */
	initEach: function(view) {
		view.find('.cb-translatable').each((index, root) => show(root));
		view.find('form').addBack('form').each((index, form) => addBilled(form));
	}

};

export default translateField;
