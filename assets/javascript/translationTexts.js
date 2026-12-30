/**
 * One translation with its field and its buttons: approve it, write it anew, have it translated again. In the list of
 * the back office and in the preview in the shop. The markup comes from views/admintranslationtexts/tmpl/editor.php.
 *
 * Event on the editor's element, bubbling: `cbTranslationChanged`, detail {text, what}.
 *
 * @module configbox/translationTexts
 */
import server from 'configbox/server';

const CONTROLLER = 'admintranslationtexts';

/** Formatted texts with these are shown as HTML: a browser would run them, or apply them to the page around */
const NOT_FOR_DISPLAY = /<\s*(script|style|html|head|body|iframe|link|meta|form)\b|\son\w+\s*=|javascript:/i;

/** @returns {HTMLElement} A copy of the first element of a template */
const copyOf = (id) => document.getElementById(id).content.firstElementChild.cloneNode(true);

/** Puts values into %s, %1$s, %2$s ... */
const fill = (text, ...values) => {
	let next = 0;
	return text.replace(/%(?:(\d+)\$)?s/g, (match, number) => String(values[number ? number - 1 : next++] ?? ''));
};

/** Sets an element's text from its data-text */
const fillElement = (element, ...values) => {
	element.textContent = fill(element.dataset.text, ...values);
};

/** @returns {Promise<Object>} The answer's data; what the server says went wrong is thrown */
const ask = async (task, data, controller = CONTROLLER) => {
	const response = await server.request(controller, task, data);
	if (!response.ok) {
		throw new Error(response.errors.join(' '));
	}
	return response.data;
};

const short = (text) => {
	const plain = new DOMParser().parseFromString(text, 'text/html').body.textContent.trim().replace(/\s+/g, ' ');
	return plain.length > 80 ? plain.slice(0, 79) + '…' : plain;
};

/** The field: a textarea, or a box with formatting for a text that has some */
const createField = (text, {id, label}) => {

	let isTouched = false;
	const listeners = [];
	const touch = () => {
		isTouched = true;
		listeners.forEach((listener) => listener());
	};

	if (!text.isRich) {
		const area = document.createElement('textarea');
		area.className = 'form-control';
		area.id = id;
		area.setAttribute('aria-label', label);
		area.value = text.translation;
		area.rows = Math.min(8, Math.max(1, text.translation.split('\n').length, Math.ceil(text.translation.length / 32)));
		area.addEventListener('input', touch);
		return {
			element: area,
			isDirty: () => isTouched && area.value.trim() !== text.translation.trim(),
			read: () => area.value,
			focus: () => area.focus({preventScroll: true}),
			onInput: (listener) => listeners.push(listener)
		};
	}

	const element = copyOf('cb-translation-rich');
	const box = element.querySelector('[data-translation-rich]');
	const source = element.querySelector('[data-translation-html]');
	const htmlButton = element.querySelector('[data-format="html"]');
	let showsHtml = false;

	const showHtml = (shows) => {
		if (shows) {
			source.value = isTouched ? box.innerHTML : text.translation;
		}
		else {
			box.innerHTML = source.value;
		}
		showsHtml = shows;
		box.hidden = shows;
		source.hidden = !shows;
		htmlButton.setAttribute('aria-pressed', String(shows));
	};

	box.setAttribute('aria-label', label);
	source.setAttribute('aria-label', label);

	if (NOT_FOR_DISPLAY.test(text.translation) || NOT_FOR_DISPLAY.test(text.source)) {
		source.value = text.translation;
		showsHtml = true;
		box.hidden = true;
		source.hidden = false;
		element.querySelector('[role="toolbar"]').hidden = true;
	}
	else {
		box.innerHTML = text.translation;
	}

	box.addEventListener('input', touch);
	source.addEventListener('input', touch);
	// Pasted from a website it would bring that one's formatting along
	box.addEventListener('paste', (event) => {
		event.preventDefault();
		document.execCommand('insertText', false, event.clipboardData.getData('text/plain'));
	});
	element.querySelector('[role="toolbar"]').addEventListener('mousedown', (event) => event.preventDefault());
	element.querySelector('[role="toolbar"]').addEventListener('click', (event) => {
		const format = event.target.closest('[data-format]')?.dataset.format;
		if (format === 'html') {
			if (showsHtml && NOT_FOR_DISPLAY.test(source.value)) {
				return;
			}
			showHtml(!showsHtml);
		}
		else if (format && !showsHtml) {
			box.focus();
			document.execCommand('styleWithCSS', false, false);
			document.execCommand(format);
		}
	});

	const read = () => (showsHtml ? source.value : (isTouched ? box.innerHTML : text.translation));

	return {
		element,
		isDirty: () => isTouched && read().trim() !== text.translation.trim(),
		read,
		focus: () => (showsHtml ? source : box).focus({preventScroll: true}),
		onInput: (listener) => listeners.push(listener)
	};
};

/**
 * Makes field and buttons of a text.
 *
 * @param {Object} options
 * @param {HTMLElement} options.editor  Where the field goes
 * @param {HTMLElement} options.actions Where the buttons go; may be the same element
 * @param {Object} options.text         As ReviewText::toArray()
 * @param {string} options.language
 * @param {string} options.label        The field's name for a screen reader
 * @param {function(Object, string): void} options.onChange The text as it is now, and what was done
 * @param {function(): void=} options.onSkip With it there is a button "Skip", and Enter approves
 * @param {function(string): void} options.onError
 */
const mount = (options) => {

	const {editor, actions, language, label, onChange, onSkip, onError} = options;
	let {text} = options;
	let field = null;
	/** @type {string|null} What it was before it was translated again */
	let before = null;
	/** @type {string|null} What it was before the person's text, where other places still have that */
	let replaced = null;

	const button = (name) => actions.querySelector('[data-translation-do="' + name + '"]');

	const setBusy = (isBusy) => {
		[editor, actions].forEach((element) => {
			element.toggleAttribute('aria-busy', isBusy);
			element.querySelectorAll('button, textarea').forEach((control) => {
				control.disabled = isBusy;
			});
		});
		const state = actions.querySelector('.cb-translation-state');
		if (isBusy && state) {
			state.textContent = state.dataset.busy;
		}
	};

	const update = () => {
		const isDirty = field.isDirty();
		button('approve').hidden = isDirty || text.translation === '' || text.state === 'approved' || text.state === 'again';
		button('write').hidden = !isDirty;
		button('undo').hidden = !isDirty;
		button('again').hidden = isDirty || text.translation === '' || text.state === 'again';
		button('keep').hidden = isDirty || text.state !== 'again';
		button('skip').hidden = isDirty || !onSkip;
	};

	const render = () => {

		editor.replaceChildren();
		actions.replaceChildren();

		field = createField(text, {id: options.fieldId, label});
		editor.append(field.element);

		if (text.why !== '' && text.state !== 'approved') {
			const why = document.createElement('p');
			why.className = 'cb-translation-why';
			why.textContent = text.why;
			editor.append(why);
		}

		if (text.wish !== '' && text.state === 'again') {
			const wish = document.createElement('p');
			wish.className = 'cb-translation-hint';
			wish.textContent = '“' + text.wish + '”';
			editor.append(wish);
		}

		if (before !== null && before !== text.translation) {
			const line = copyOf('cb-translation-before');
			fillElement(line.querySelector('[data-text]'), short(before));
			editor.append(line);
		}

		actions.append(copyOf('cb-translation-actions'));
		const state = actions.querySelector('.cb-translation-state');
		state.textContent = text.isOwn ? state.dataset.own : (state.dataset[text.state] ?? '');
		field.onInput(update);
		update();

		field.element.addEventListener('keydown', (event) => {
			// One line of text: Enter is "good, next one". In a longer one it is a new line
			if (event.key === 'Enter' && !event.shiftKey && !event.isComposing && onSkip && !text.isRich && !text.translation.includes('\n')) {
				event.preventDefault();
				(field.isDirty() ? run('write') : run('approve'));
			}
		});
	};

	const changed = (what) => {
		onChange(text, what);
		editor.dispatchEvent(new CustomEvent('cbTranslationChanged', {bubbles: true, detail: {text, what}}));
	};

	const askWhatIsWrong = () => {
		const form = copyOf('cb-translation-again');
		actions.replaceChildren(form);
		form.querySelector('[data-translation-wish]').focus();
	};

	const offerElsewhere = (count) => {
		const box = copyOf('cb-translation-elsewhere');
		fillElement(box.querySelector('[data-text]'), short(text.source), short(replaced), count);
		// A sentence is no word to remember
		if (text.source.length > 60 || text.isRich) {
			box.querySelector('label').remove();
		}
		actions.replaceChildren(box);
	};

	const steps = {

		approve: async () => {
			await ask('approve', {language, ids: text.id});
			before = null;
			text = {...text, state: 'approved', why: '', wish: ''};
			return 'approved';
		},

		write: async () => {
			const was = text.translation;
			const answer = await ask('write', {language, id: text.id, translation: field.read()});
			({text} = answer);
			before = null;
			if (answer.elsewhere > 0) {
				replaced = was;
				render();
				offerElsewhere(answer.elsewhere);
				return 'writtenWithMore';
			}
			return 'written';
		},

		writeElsewhere: async () => {
			const remember = actions.querySelector('[data-translation-remember]')?.checked ?? false;
			await ask('writeElsewhere', {language, id: text.id, before: replaced});
			if (remember) {
				await ask('remember', {language, id: text.id});
			}
			replaced = null;
			return 'writtenElsewhere';
		},

		onlyHere: async () => {
			if (actions.querySelector('[data-translation-remember]')?.checked) {
				await ask('remember', {language, id: text.id});
			}
			replaced = null;
			return 'written';
		},

		sendBack: async () => {
			({text} = await ask('sendBack', {language, id: text.id, wish: actions.querySelector('[data-translation-wish]').value}));
			return 'sentBack';
		},

		keep: async () => {
			({text} = await ask('keep', {language, id: text.id}));
			return 'kept';
		},

		translateNow: async () => {
			const was = text.translation;
			({text} = await ask('translateNow', {language, id: text.id, wish: actions.querySelector('[data-translation-wish]').value}));
			before = was;
			return 'translated';
		},

		takeBack: async () => {
			({text} = await ask('write', {language, id: text.id, translation: before}));
			before = null;
			return 'written';
		}
	};

	const run = async (name) => {

		if (name === 'undo' || name === 'cancel') {
			render();
			field.focus();
			return;
		}
		if (name === 'again') {
			askWhatIsWrong();
			return;
		}
		if (name === 'skip') {
			onSkip();
			return;
		}

		onError('');
		setBusy(true);
		try {
			const what = await steps[name]();
			if (what !== 'writtenWithMore') {
				render();
			}
			changed(what);
		}
		catch (error) {
			setBusy(false);
			const state = actions.querySelector('.cb-translation-state');
			if (state) {
				state.textContent = '';
			}
			onError(error.message);
		}
	};

	// Set, not added: the panel in the shop shows one text after the other in the same place
	const click = (event) => {
		const name = event.target.closest('[data-translation-do]')?.dataset.translationDo;
		if (name) {
			event.preventDefault();
			run(name);
		}
	};
	editor.onclick = click;
	actions.onclick = click;
	render();

	return {focus: () => field.focus(), isDirty: () => field.isDirty()};
};

export default {ask, copyOf, fill, fillElement, mount, short};
