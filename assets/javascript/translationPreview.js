/**
 * Checking a translation in the shop: the bar at the top, the panel beside the page, and the page's texts, which are
 * marked and can be clicked.
 *
 * A text is found by what it says, within the element of its record (`#question-12`, `#answer-34`, `#cb-product-5`)
 * where the page has one, so a store's own templates need nothing for it. What is not on the page, or not visible
 * (help texts), is in the panel's list all the same.
 *
 * Events on document, bubbling: `cbTranslationPreviewReady`; from an editor `cbTranslationChanged`.
 *
 * @module configbox/translationPreview
 * @see configbox/translationTexts  one text with its buttons
 */
import cbj from 'cbj';
import server from 'configbox/server';
import translation from 'configbox/translationTexts';

const MODE_KEY = 'cbTranslationPreviewMode';
const MARK = 'cb-translation-mark';

let mount = null;
let panel = null;
/** @type {Object[]} The page's texts, as ReviewText::toArray() */
let texts = [];
/** @type {Map<string, HTMLElement>} Text id => where it stands on the page */
let places = new Map();
let currentId = '';
let currentEditor = null;
let isStarted = false;
/** Only the newest of several requests for a page's texts counts */
let request = 0;

const page = {productId: 0, pageId: 0, listId: 0};

const isChecking = () => document.body.classList.contains('cb-translation-checking');
const isDone = (text) => text.state === 'approved' || text.state === 'missing' || text.state === 'again';
const isVisible = (element) => Boolean(element?.isConnected && element.getClientRects().length);

const showError = (message) => {
	const box = panel.querySelector('.cb-translation-error');
	box.textContent = message;
	box.hidden = message === '';
};

const normalize = (text) => text.replace(/\u00AD/g, '').replace(/\s+/g, ' ').trim();

/** What a stored text says on the page */
const plain = (text) => normalize(/[<&]/.test(text) ? new DOMParser().parseFromString(text, 'text/html').body.textContent : text);

// ---- The page's texts ---------------------------------------------------------------------------------

/** Every wording of the page => the innermost elements that say exactly this */
const readPage = () => {
	const found = new Map();
	document.querySelectorAll('body *').forEach((element) => {
		if (mount.contains(element) || element.closest('.cb-translation-panel, script, style, template, noscript')) {
			return;
		}
		const wording = normalize(element.textContent);
		if (wording === '' || wording.length > 20000) {
			return;
		}
		const same = found.get(wording) ?? [];
		// Parents come first: the one inside takes their place
		found.set(wording, [...same.filter((other) => !other.contains(element)), element]);
	});
	return found;
};

const mark = () => {

	document.querySelectorAll('.' + MARK).forEach((element) => {
		element.classList.remove(MARK, 'is-look', 'is-current', 'is-done');
		delete element.dataset.translationId;
	});

	const onPage = readPage();
	const showsOriginal = panel.dataset.showsOriginal === '1';
	places = new Map();

	texts.forEach((text) => {
		const wording = plain(showsOriginal || text.translation === '' ? text.source : text.translation);
		const candidates = onPage.get(wording) ?? [];
		const container = text.element ? document.getElementById(text.element) : null;
		const inside = container ? candidates.filter((element) => container.contains(element)) : candidates;
		const free = (inside.length ? inside : (container ? [] : candidates)).filter((element) => !element.dataset.translationId);
		const element = free.find(isVisible) ?? free[0];
		if (!element) {
			return;
		}
		places.set(text.id, element);
		element.dataset.translationId = text.id;
		element.classList.add(MARK);
		element.classList.toggle('is-look', text.state === 'look');
		element.classList.toggle('is-done', isDone(text));
		element.classList.toggle('is-current', text.id === currentId);
	});
};

/** Those to check first, each in the order of the page */
const sorted = () => {
	const position = (text) => {
		const element = places.get(text.id);
		if (!isVisible(element)) {
			return Number.MAX_SAFE_INTEGER;
		}
		const box = element.getBoundingClientRect();
		return (box.top + window.scrollY) * 10000 + box.left;
	};
	return [...texts].map((text) => ({text, position: position(text)}))
		.sort((a, b) => (Number(isDone(a.text)) - Number(isDone(b.text))) || (a.position - b.position))
		.map((entry) => entry.text);
};

const renderList = () => {

	const list = panel.querySelector('[data-translation-list]');

	list.replaceChildren(...sorted().map((text) => {
		const item = document.createElement('li');
		const button = document.createElement('button');
		const state = document.createElement('span');
		const words = document.createElement('span');
		const what = document.createElement('small');
		const stateName = list.dataset['state' + text.state[0].toUpperCase() + text.state.slice(1)];

		button.type = 'button';
		button.dataset.translationOpen = text.id;
		button.toggleAttribute('aria-current', text.id === currentId);
		state.className = 'cb-translation-dot is-' + text.state;
		state.setAttribute('role', 'img');
		state.setAttribute('aria-label', stateName);
		words.textContent = translation.short(text.translation || text.source);
		what.textContent = [text.place, text.state === 'again' ? (text.wish ? '“' + text.wish + '”' : stateName) : text.why, isVisible(places.get(text.id)) ? '' : list.dataset.notVisible]
			.filter(Boolean).join(' · ');
		words.append(what);
		button.append(state, words);
		item.append(button);
		return item;
	}));

	const approved = texts.filter((text) => text.state === 'approved').length;
	translation.fillElement(panel.querySelector('[data-translation-count]'), approved, texts.length);

	const collected = panel.querySelector('[data-translation-collected]');
	const again = texts.filter((text) => text.state === 'again').length;
	collected.hidden = again === 0 || panel.dataset.agentTranslates !== '1';
	translation.fillElement(collected.querySelector('h2'), again);
	collected.querySelector('.cb-translation-message').textContent = JSON.parse(panel.dataset.texts).message;
};

// ---- One text ----------------------------------------------------------------------------------------

const line = (label, text) => {
	const row = document.createElement('div');
	const name = document.createElement('dt');
	const value = document.createElement('dd');
	name.textContent = label;
	value.textContent = translation.short(text).length < 80 ? translation.short(text) : plain(text);
	row.append(name, value);
	return row;
};

const languageName = (tag) => JSON.parse(panel.dataset.names)[tag] ?? tag;

const next = () => {
	const order = sorted();
	return order.find((text) => !isDone(text) && text.id !== currentId) ?? null;
};

const showDone = async () => {

	const box = panel.querySelector('[data-translation-current]');
	currentId = '';
	box.replaceChildren(translation.copyOf('cb-translation-page-done'));
	mark();
	renderList();

	try {
		const way = await translation.ask('getNext', {productId: page.productId, pageId: page.pageId});
		const hint = box.querySelector('p[data-text]');
		if (!hint) {
			return;
		}
		translation.fillElement(hint, way.openCount);
		const toPage = box.querySelector('[data-translation-next-page]');
		const toProduct = box.querySelector('[data-translation-next-product]');
		toPage.hidden = way.pageUrl === '';
		toPage.href = way.pageUrl;
		toProduct.hidden = way.open === '' || way.pageUrl !== '';
		toProduct.href = way.open;
		translation.fillElement(toProduct, way.openTitle);
	}
	catch (error) {
		showError(error.message);
	}
};

const goOn = () => {
	const text = next();
	if (text) {
		open(text.id, true);
	}
	else {
		showDone();
	}
};

const open = (id, focuses) => {

	const text = texts.find((entry) => entry.id === id);
	if (!text) {
		return;
	}

	currentId = id;
	showError('');

	const box = panel.querySelector('[data-translation-current]');
	const section = document.createElement('section');
	const title = document.createElement('h2');
	const product = document.createElement('p');
	const originals = document.createElement('dl');
	const editor = document.createElement('div');
	const actions = document.createElement('div');

	section.className = 'cb-translation-box';
	title.textContent = text.place;
	product.className = 'cb-translation-hint';
	product.textContent = text.title;
	originals.append(line(languageName(text.from), text.source), ...Object.entries(text.others).filter(([, other]) => other !== '').map(([tag, other]) => line(languageName(tag), other)));
	section.append(title, product, originals, editor, actions);
	box.replaceChildren(section);

	currentEditor = translation.mount({
		editor,
		actions,
		text,
		language: panel.dataset.language,
		label: languageName(panel.dataset.language),
		fieldId: 'cb-translation-field',
		onError: showError,
		onSkip: () => {
			// Behind the others that are open
			texts.push(...texts.splice(texts.findIndex((entry) => entry.id === id), 1));
			const order = sorted().filter((entry) => !isDone(entry));
			const at = order.findIndex((entry) => entry.id === id);
			const following = order[(at + 1) % order.length];
			if (following && following.id !== id) {
				open(following.id, true);
			}
		},
		onChange: (changed, what) => {
			const index = texts.findIndex((entry) => entry.id === id);
			const was = texts[index];
			texts[index] = changed;
			showOnPage(was, changed);
			mark();
			renderList();
			if (['approved', 'written', 'writtenElsewhere', 'sentBack'].includes(what)) {
				goOn();
			}
		}
	});

	mark();
	renderList();
	const element = places.get(id);

	if (isVisible(element)) {
		element.scrollIntoView({behavior: window.matchMedia('(prefers-reduced-motion: reduce)').matches ? 'auto' : 'smooth', block: 'center'});
	}
	if (focuses) {
		currentEditor.focus();
	}
};

/** The new wording at once: the page itself has it with its next load */
const showOnPage = (was, now) => {
	const element = places.get(now.id);
	if (!element || was.translation === now.translation || panel.dataset.showsOriginal === '1') {
		return;
	}
	if (now.isRich) {
		// The server has cleaned it, and it is what the page would show
		element.innerHTML = now.translation;
	}
	else {
		element.textContent = now.translation;
	}
};

const load = async () => {

	const own = ++request;
	panel.querySelector('[data-translation-list]').setAttribute('aria-busy', 'true');

	try {
		const answer = await translation.ask('getTexts', {...page});
		if (own !== request) {
			return;
		}
		({texts} = answer);
	}
	catch (error) {
		showError(error.message);
		return;
	}
	finally {
		panel.querySelector('[data-translation-list]').removeAttribute('aria-busy');
	}

	currentId = '';
	mark();

	if (texts.length === 0) {
		showDone();
	}
	else if (next()) {
		open(next().id, false);
	}
	else {
		showDone();
	}
};

// ---- The bar -----------------------------------------------------------------------------------------

const setMode = (checks) => {
	document.body.classList.toggle('cb-translation-checking', checks);
	mount.querySelectorAll('[data-translation-mode]').forEach((button) => {
		button.setAttribute('aria-pressed', String((button.dataset.translationMode === 'check') === checks));
	});
	try {
		sessionStorage.setItem(MODE_KEY, checks ? 'check' : 'use');
	}
	catch (error) {
		// Without storage the next page begins with checking
	}
};

const askToApprove = () => {
	const open = texts.filter((text) => !isDone(text));
	if (open.length === 0) {
		showDone();
		return;
	}
	const box = translation.copyOf('cb-translation-approve-page');
	const hidden = open.filter((text) => !isVisible(places.get(text.id))).length;
	const look = open.filter((text) => text.state === 'look').length;
	translation.fillElement(box.querySelector('h2'), open.length);
	translation.fillElement(box.querySelector('p'), look, hidden);
	box.querySelector('p').hidden = look + hidden === 0;
	translation.fillElement(box.querySelector('[data-translation-approve-all]'), open.length);
	panel.querySelector('[data-translation-current]').replaceChildren(box);
	box.querySelector('[data-translation-approve-all]').focus();
};

const approvePage = async (button) => {
	const open = texts.filter((text) => !isDone(text));
	button.disabled = true;
	button.setAttribute('aria-busy', 'true');
	await translation.ask('approve', {ids: open.map((text) => text.id).join(',')});
	texts = texts.map((text) => (isDone(text) ? text : {...text, state: 'approved', why: ''}));
	showDone();
};

const onClick = (event) => {

	const find = (name) => event.target.closest('[data-translation-' + name + ']');

	if (mount.contains(event.target)) {
		let button;
		const run = (work) => {
			showError('');
			work().catch((error) => {
				button.disabled = false;
				button.removeAttribute('aria-busy');
				showError(error.message);
			});
		};
		if ((button = find('open'))) {
			open(button.dataset.translationOpen, true);
		}
		else if ((button = find('mode'))) {
			setMode(button.dataset.translationMode === 'check');
		}
		else if (find('approve-page')) {
			askToApprove();
		}
		else if ((button = find('approve-all'))) {
			run(() => approvePage(button));
		}
		else if (find('look-first')) {
			goOn();
		}
		else if ((button = find('original'))) {
			button.disabled = true;
			run(async () => {
				await translation.ask('showOriginal', {on: button.dataset.translationOriginal});
				window.location.reload();
			});
		}
		else if ((button = find('copy'))) {
			run(async () => {
				await navigator.clipboard.writeText(panel.querySelector('.cb-translation-message').textContent);
				button.textContent = button.dataset.done;
			});
		}
		else if ((button = find('close'))) {
			button.disabled = true;
			run(async () => {
				await translation.ask('close', {}, 'translationpreview');
				window.location.reload();
			});
		}
		return;
	}

	const marked = isChecking() ? event.target.closest('.' + MARK) : null;
	if (marked) {
		event.preventDefault();
		event.stopPropagation();
		open(marked.dataset.translationId, true);
	}
};

export default {

	init: async function() {

		const found = document.querySelector('[data-cb-translation-preview]');
		if (!found || isStarted) {
			return;
		}
		isStarted = true;
		mount = found;
		// The template's own containers may be narrow, or cut off what stands out
		document.body.append(mount);
		page.productId = Number(mount.dataset.productId) || 0;
		page.pageId = Number(mount.dataset.pageId) || 0;
		page.listId = Number(mount.dataset.listId) || 0;

		try {
			mount.innerHTML = await server.fetchHtml('admintranslationtexts', 'getPanel', {productId: page.productId});
		}
		catch (error) {
			mount.remove();
			return;
		}

		panel = mount.querySelector('.cb-translation-panel');
		if (!panel) {
			// The session has ended
			mount.remove();
			return;
		}

		document.body.classList.add('cb-translation-on');
		let mode = 'check';
		try {
			mode = sessionStorage.getItem(MODE_KEY) ?? mode;
		}
		catch (error) {
			// As above
		}
		setMode(mode === 'check');

		// First of all: the shop's own handlers must not choose the answer that is clicked
		document.addEventListener('click', onClick, true);
		mount.addEventListener('change', (event) => {
			if (event.target.matches('[data-translation-product]') && event.target.value) {
				window.location.href = event.target.value;
			}
		});

		cbj(document).on('cbPageSwitchEnd', (event, pageId) => {
			page.pageId = Number(pageId) || page.pageId;
			load();
		});

		await load();
		document.dispatchEvent(new CustomEvent('cbTranslationPreviewReady', {bubbles: true}));
	}

};
