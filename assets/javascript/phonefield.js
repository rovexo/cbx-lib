/**
 * The phone number field: one frame with the country code to choose and the number.
 *
 * The server renders a frame with one plain phone input that takes the whole number
 * (ConfigboxPhoneHelper::renderField()); this module puts the country code in front of it. What is posted
 * stays one text under the field's name, "+43 660 1234567": a hidden input takes the name over, and the two
 * visible parts have none. Code that reads or sets the field by its name - jQuery's .val(), FormData, a
 * module filling a form - works on the whole number and the visible parts follow.
 *
 *  - The list is found by country name (the page's language and English), ISO code and calling code.
 *  - A number typed, pasted or filled in with its country code ("+43 660 ...", "0043 660 ...") sets the
 *    country and leaves the rest.
 *  - The country starts as the number's own, else the address's (the select data-country-field names, in the same
 *    form or view), else the one the server named (data-country). It follows the address's country until somebody
 *    chooses one or there is a number.
 *  - A stored number is never rewritten by opening the form: the text only changes when somebody changes a
 *    part. How a number is finally written is the server's business (ConfigboxPhoneHelper::normalize()).
 *
 * main.js calls init() for the page and for every view that arrives later; a module that puts a form into the
 * page by itself calls init(form).
 *
 * @module configbox/phonefield
 */
define(['configbox/tomselect', 'configbox/phonecountries'], function(tomselect, countries) {

	"use strict";

	const valueProperty = Object.getOwnPropertyDescriptor(HTMLInputElement.prototype, 'value');

	/** Letters as they are typed without their marks: "o" for "ö" */
	const fold = (text) => text.normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLowerCase();

	const byIso = new Map();
	const mainByDial = new Map();

	countries.forEach(([iso, dial, english, aliases, isMain, abroad, longest]) => {
		const country = { iso, dial, english, aliases, abroad, longest };
		byIso.set(iso, country);
		if (isMain) {
			mainByDial.set(dial, country);
		}
	});

	/** Names per language: an account page has several phone fields. */
	const listsByLanguage = new Map();

	/**
	 * @param {string} language e.g. de-DE
	 * @returns {Array<{country: Object, name: string}>} sorted the way the language sorts
	 */
	const getList = (language) => {
		if (!listsByLanguage.has(language)) {
			let names = null;
			let locale = language;
			try {
				names = new Intl.DisplayNames([language], { type: 'region' });
			}
			catch (e) {
				locale = 'en';
			}
			const isEnglish = /^en/i.test(language);
			const list = Array.from(byIso.values()).map((country) => ({
				country: country,
				name: (!isEnglish && names?.of(country.iso)) || country.english
			}));
			list.sort((a, b) => a.name.localeCompare(b.name, locale));
			listsByLanguage.set(language, list);
		}
		return listsByLanguage.get(language);
	};

	/**
	 * Splits a number that starts with its country code.
	 *
	 * @param {string} text
	 * @param {Object|null} country the chosen country: what is dialled for abroad depends on it
	 * @returns {{dial: string, rest: string}|null} null when it starts with none
	 */
	const splitInternational = (text, country) => {

		const typed = text.trim().replace(/^\(?[+\uFF0B]/, '+');
		let rest = null;

		if (typed.startsWith('+')) {
			rest = typed.slice(1);
		}
		else {
			const own = country ? country.abroad : '00';
			const prefix = (own === '-') ? undefined : [own, '00'].find((candidate) => typed.startsWith(candidate));
			if (prefix) {
				rest = typed.slice(prefix.length);
			}
		}

		if (rest === null) {
			return null;
		}

		let digits = '';
		for (let i = 0; i < rest.length && digits.length < 3; i++) {
			if (/\d/.test(rest[i])) {
				digits += rest[i];
				// No calling code is the beginning of another one
				if (mainByDial.has(digits)) {
					return { dial: digits, rest: rest.slice(i + 1).replace(/^[\s\-./]+/, '') };
				}
			}
			else if (!/[\s\-./(]/.test(rest[i])) {
				return null;
			}
		}

		return null;
	};

	/**
	 * "43 1 5550116" typed beside a visible +43: the code once more, without its plus. Told from an area code
	 * typed without its 0 ("41 555 01 99" beside +41 is Lucerne) by what is left without it: a whole number.
	 *
	 * @param {string} text
	 * @param {Object|null} country the chosen country
	 * @returns {string} the text without the second code
	 */
	const dropRepeatedCode = (text, country) => {
		const match = country ? new RegExp(`^\\s*${country.dial}(?=(\\D?))[\\s\\-./]*(?=\\(?\\d)`).exec(text) : null;
		if (!match) {
			return text;
		}
		// The number alone, without an extension or a second one behind it
		const digits = /^[\d ().\-]*/.exec(text.trim())[0].replace(/\D/g, '').length;
		const isRepeated = country.longest > 0
			? digits > Math.min(10, country.longest)
			: digits - country.dial.length >= 8 && (match[1] !== '' || digits >= 12);
		return isRepeated ? text.slice(match[0].length) : text;
	};

	/**
	 * What a country gets on top of Tom Select's own score, so that what was meant stands first: "43" and
	 * "+43" Austria, "1" the United States before the islands that share the code, "DE" Germany, "UK" the
	 * United Kingdom before Ukraine, "ger" Germany before Algeria.
	 *
	 * @param {string} query folded
	 * @param {Object} data the option
	 * @returns {number}
	 */
	const getHeadStart = (query, data) => {
		const country = byIso.get(data.iso);
		if (!country) {
			return 0;
		}
		const code = query.replace(/^(?:\+|00)/, '').trim();
		if (/^\d+$/.test(code)) {
			if (country.dial === code) {
				return (mainByDial.get(code) === country) ? 4 : 3;
			}
			return country.dial.startsWith(code) ? 1 : 0;
		}
		if (query === country.iso.toLowerCase() || fold(country.aliases).split(' ').includes(query)) {
			return 2;
		}
		return (fold(data.text).startsWith(query) || fold(country.english).startsWith(query)) ? 1 : 0;
	};

	const escapeHtml = (text) => String(text).replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;');

	/** @returns {HTMLOptionElement} */
	const buildOption = (value, text, data) => {
		const option = document.createElement('option');
		option.value = value;
		option.textContent = text;
		Object.assign(option.dataset, data);
		return option;
	};

	const enhance = function(frame) {

		const number = frame.querySelector('input.cb-phone-number');

		if (!number || !number.name || frame.dataset.cbPhoneReady === '1') {
			return;
		}

		frame.dataset.cbPhoneReady = '1';

		const form = number.form;
		const initial = number.value;

		// The country of the address the number belongs to. The customer form is a view without a <form>.
		const scope = form ?? frame.closest('.kenedo-view') ?? document;
		const countryField = frame.dataset.countryField;
		const countryIds = JSON.parse(frame.dataset.countryIds || '{}');

		const getAddressCountry = () => {
			const value = countryField ? scope.querySelector(`select[name="${CSS.escape(countryField)}"]`)?.value : '';
			return byIso.get(String(countryIds[value] ?? value ?? '').toUpperCase()) ?? null;
		};

		/** @returns {Object|null} what a number without its country code goes by */
		const getDefaultCountry = () => getAddressCountry() ?? byIso.get((frame.dataset.country || '').toUpperCase()) ?? null;

		let country = getDefaultCountry();
		let isChosen = false;

		// The field as everybody else knows it: its name and the whole number
		const field = document.createElement('input');
		field.type = 'hidden';
		field.name = number.name;
		field.autocomplete = 'off';
		field.disabled = number.disabled;
		field.className = 'cb-phone-value';
		// configbox/formissues marks this one for it
		field.cbPhoneNumber = number;
		number.cbPhoneValue = field;
		number.removeAttribute('name');

		// The country codes
		const select = document.createElement('select');
		select.className = 'cb-phone-country';
		select.id = `${number.id}-country`;
		select.disabled = number.disabled;
		select.autocomplete = 'off';
		getList(frame.dataset.lang || document.documentElement.lang || 'en').forEach(({ country: entry, name }) => {
			select.appendChild(buildOption(entry.iso, name, {
				iso: entry.iso,
				dial: `+${entry.dial}`,
				abroad: `00${entry.dial}`,
				english: entry.english,
				aliases: entry.aliases
			}));
		});

		const write = (value) => valueProperty.set.call(field, value);

		// A number whose country nobody knows: said under the field, and nothing is held up by it
		const hint = document.createElement('div');
		hint.className = 'cb-phone-hint';
		hint.id = `${number.id}-country-hint`;
		hint.textContent = frame.dataset.textChoose || '';
		hint.hidden = true;
		frame.after(hint);

		const updateHint = () => {
			const isMissing = !country && number.value.replace(/\D/g, '').length > 3;
			if (hint.hidden === isMissing) {
				hint.hidden = !isMissing;
				const others = (number.getAttribute('aria-describedby') || '').split(' ').filter((id) => id && id !== hint.id);
				number.setAttribute('aria-describedby', (isMissing ? others.concat(hint.id) : others).join(' '));
			}
		};

		/** Shows a country in the closed list without that counting as somebody's choice. */
		const showCountry = (entry) => {
			country = entry;
			if (!entry && !select.tomselect.options['']) {
				// Only a text that cannot be read has no country; the list itself does not offer "none"
				select.tomselect.addOption({ value: '', text: '' });
			}
			select.tomselect.setValue(entry ? entry.iso : '', true);
		};

		/** Shows a whole number in the two parts. */
		const show = (value) => {
			const parts = splitInternational(value, null);
			const byDefault = getDefaultCountry();
			if (parts) {
				showCountry((byDefault?.dial === parts.dial) ? byDefault : mainByDial.get(parts.dial));
				number.value = parts.rest;
			}
			else {
				showCountry(value.trim() === '' ? byDefault : null);
				number.value = value;
			}
			updateHint();
		};

		/** Puts the two parts together. */
		const compose = () => {
			const typed = number.value.trim();
			// "n/a" and "110" get no country code: they are no numbers one could dial from abroad
			const isNumber = /^\(?\d/.test(typed) && typed.replace(/\D/g, '').length > 3;
			write((isNumber && country) ? `+${country.dial} ${typed}` : typed);
			updateHint();
		};

		const announce = () => field.dispatchEvent(new Event('change', { bubbles: true }));

		/** Takes a country code out of the number and chooses its country. */
		const takeCountryCode = () => {
			const parts = splitInternational(number.value, country);
			if (parts) {
				if (country?.dial !== parts.dial) {
					showCountry(mainByDial.get(parts.dial));
				}
				isChosen = true;
				number.value = parts.rest;
			}
		};

		/** Once the number is complete: while it is typed, its first digits say nothing yet. */
		const takeRepeatedCode = () => {
			const without = dropRepeatedCode(number.value, country);
			if (without !== number.value) {
				number.value = without;
			}
		};

		frame.prepend(select);
		frame.append(field);

		tomselect.enhance(select, {
			allowEmptyOption: true,
			searchField: ['text', 'english', 'aliases', 'dial', 'abroad', 'iso'],
			score: function(search) {
				const getScore = this.getScoreFunction(search);
				const query = fold(search.trim());
				return (data) => {
					const score = getScore(data);
					return (score > 0 && query !== '') ? score + getHeadStart(query, data) : score;
				};
			},
			render: {
				item: (data, escape) => `<div>${data.dial ? escape(data.dial) : '–'}</div>`,
				option: (data, escape) => (data.dial
					? `<div><span class="cb-phone-option-name">${escape(data.text)}</span> <span class="cb-phone-option-code">${escape(data.dial)}</span></div>`
					: '<div hidden></div>'),
				no_results: () => `<div class="no-results">${escapeHtml(frame.dataset.textNoResults || '')}</div>`
			},
			onDropdownOpen: function() {
				frame.classList.add('is-open');
				// The chosen country in the middle of the list, not cut off at its edge. After Tom Select's
				// own turn: it takes the focus, and scrolls, in a timer it set before this one.
				window.setTimeout(() => {
					const list = this.dropdown_content;
					const chosen = this.getOption(this.getValue());
					if (chosen) {
						const distance = chosen.getBoundingClientRect().top - list.getBoundingClientRect().top - (list.clientHeight - chosen.offsetHeight) / 2;
						// At once: Tom Select's stylesheet would roll through the countries before it
						list.scrollTo({ top: list.scrollTop + distance, behavior: 'instant' });
					}
					// In a dialog whose content scrolls, the list may end below what is in view.
					if (frame.closest('.modal')) {
						this.dropdown.scrollIntoView({ block: 'nearest' });
					}
				}, 0);
			},
			onDropdownClose: () => frame.classList.remove('is-open'),
			onChange: (iso) => {
				const hadNone = !country;
				country = byIso.get(iso) ?? null;
				isChosen = true;
				// "43 1 5550116" gets its Austria: the code is there already
				const digits = number.value.replace(/\D/g, '');
				if (hadNone && country && digits.startsWith(country.dial) && digits.length - country.dial.length > 5) {
					number.value = number.value.replace(new RegExp(`^(?:\\D*\\d){${country.dial.length}}[\\s\\-./]*`), '');
				}
				compose();
				announce();
			}
		});

		// Names for both parts, in one group
		const label = number.id ? document.querySelector(`label[for="${CSS.escape(number.id)}"]`) : null;
		frame.setAttribute('role', 'group');
		if (label) {
			label.id = label.id || `${number.id}-label`;
			frame.setAttribute('aria-labelledby', label.id);
		}
		[select.tomselect.focus_node, select.tomselect.control_input].forEach((node) => {
			node?.removeAttribute('aria-labelledby');
			node?.setAttribute('aria-label', frame.dataset.labelCountry || '');
		});

		// Whoever sets the field by its name sets the whole number
		Object.defineProperty(field, 'value', {
			configurable: true,
			get: () => valueProperty.get.call(field),
			set: (value) => {
				write(value ?? '');
				show(valueProperty.get.call(field));
			}
		});

		// ... and whoever asks for it, or takes it out of use, means the parts one sees
		Object.defineProperty(field, 'required', {
			configurable: true,
			get: () => number.required,
			set: (required) => { number.required = required; }
		});
		const disabledProperty = Object.getOwnPropertyDescriptor(HTMLInputElement.prototype, 'disabled');
		Object.defineProperty(field, 'disabled', {
			configurable: true,
			get: () => disabledProperty.get.call(field),
			set: (disabled) => {
				disabledProperty.set.call(field, disabled);
				number.disabled = disabled;
				select.tomselect[disabled ? 'disable' : 'enable']();
			}
		});

		field.value = initial;
		if (initial.trim() !== '') {
			isChosen = true;
		}

		number.addEventListener('input', () => {
			// "+43" is complete as soon as it is typed; 0043 is looked at when the field is left, or when
			// the whole number arrives at once (pasted, filled in by the browser).
			if (/^\s*\(?[+\uFF0B]/.test(number.value) || number.value.replace(/\D/g, '').length > 7) {
				takeCountryCode();
			}
			compose();
		});

		number.addEventListener('change', () => {
			takeCountryCode();
			takeRepeatedCode();
			compose();
			announce();
		});

		// The parts' own changes are nobody else's business: the page hears of one change, of the field
		frame.addEventListener('change', (event) => {
			if (event.target !== field) {
				event.stopPropagation();
			}
		});

		form?.addEventListener('reset', () => {
			window.setTimeout(() => {
				isChosen = (initial.trim() !== '');
				field.value = initial;
			}, 0);
		});

		// The address's country says which code the number starts with - as long as nobody said otherwise
		if (countryField) {
			scope.addEventListener('change', (event) => {
				if (event.target.name !== countryField || isChosen || number.value.trim() !== '') {
					return;
				}
				const entry = getAddressCountry();
				if (entry) {
					showCountry(entry);
				}
			});
		}

	};

	/**
	 * @exports configbox/phonefield
	 */
	return {

		/**
		 * Completes the phone fields within an element. One that is complete is left alone.
		 *
		 * @param {Element|Document} [root]
		 */
		init: function(root) {
			(root || document).querySelectorAll('[data-cb-phone]').forEach(enhance);
		},

		/**
		 * For the property type `phone` (KenedoPropertyPhone::getJsInitCallsEach()).
		 *
		 * @param {jQuery} view
		 */
		initEach: function(view) {
			view.get().forEach((element) => this.init(element));
		}

	};

});
