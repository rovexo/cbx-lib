/**
 * A month calendar to pick a day from. The date question shows it under its field.
 *
 *     cbrequire(['configbox/calendar'], function(calendar) {
 *
 *         calendar.open(element, {
 *             selected: '2027-01-04',              // YYYY-MM-DD, or nothing
 *             minDate: '2026-12-31',               // earliest and latest day, or no limit
 *             maxDate: null,
 *             firstDay: 1,                         // 0 Sunday, 1 Monday; the locale's when left out
 *             locale: {monthNames: [], ...},       // names and texts, see DEFAULT_LOCALE
 *             isDayAllowed: function(date, iso) {},// return false to grey a day out
 *             onSelect: function(iso) {}           // a day was picked
 *         });
 *
 *         calendar.isOpen(element);
 *         calendar.setDate(element, '2027-01-05'); // or null
 *         calendar.setLimits(element, {minDate: '2027-01-01'});
 *         calendar.close(element);
 *
 *         calendar.formatDate('d.m.yy', calendar.parseIso('2027-01-04'), locale);
 *
 *     });
 *
 * Events, on the element, bubbling:
 * - 'cbx:calendar-options' before the calendar shows. detail.options is what open() got: a listener may
 *   change it (block week-ends with isDayAllowed, set another first day).
 * - 'cbx:calendar-select' when a day is picked (detail.date, YYYY-MM-DD). Can be cancelled.
 * - 'cbx:calendar-month' when another month shows (detail.year, detail.month from 1).
 * - 'cbx:calendar-open' and 'cbx:calendar-close'.
 *
 * Keys: the arrows move by day and week, Home and End to the ends of the week, Page Up and Page Down by
 * month (with Shift by year), Enter or Space picks.
 *
 * Classes start with 'cb-cal'. The names jQuery UI's calendar had ('ui-datepicker', 'ui-datepicker-month',
 * 'ui-datepicker-next', 'ui-state-disabled', 'ui-state-active' ...) are set beside them, and the element
 * has 'hasDatepicker' while the calendar is open: selectors written for the old calendar keep matching.
 * Styles: assets/css/configurator.css.
 *
 * Date formats are jQuery UI's: d dd (day), o oo (day of the year), D DD (day name), m mm (month),
 * M MM (month name), y yy (year), @ (Unix ms), ! (Windows ticks), 'text' and '' for a quote.
 *
 * @module configbox/calendar
 */
const DEFAULT_LOCALE = {
	prevText: 'Previous month',
	nextText: 'Next month',
	monthNames: ['January', 'February', 'March', 'April', 'May', 'June', 'July', 'August', 'September', 'October', 'November', 'December'],
	monthNamesShort: ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'],
	dayNames: ['Sunday', 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday'],
	dayNamesShort: ['Sun', 'Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat'],
	dayNamesMin: ['Su', 'Mo', 'Tu', 'We', 'Th', 'Fr', 'Sa'],
	firstDay: 0,
	isRTL: false,
	showMonthAfterYear: false,
	yearSuffix: ''
};

/** Rows of days a month always gets: the calendar keeps its height from month to month */
const WEEK_ROWS = 6;

/** How many days a key press looks ahead for a day that can be picked */
const SEARCH_DAYS = 366;

const instances = new WeakMap();

const module = {

	/**
	 * Shows the calendar in an element. An element that shows one already gets the new options.
	 *
	 * @param {Element|jQuery} element
	 * @param {Object} [options] See the head of this file
	 */
	open: function(element, options = {}) {

		const container = privateMethods.toElement(element);

		if (!container) {
			return;
		}

		module.close(container);

		options = Object.assign({}, options);

		container.dispatchEvent(new CustomEvent('cbx:calendar-options', {bubbles: true, detail: {options: options}}));

		const locale = Object.assign({}, DEFAULT_LOCALE, options.locale || {});
		const firstDay = Number.isInteger(options.firstDay) ? options.firstDay : (parseInt(locale.firstDay) || 0);

		const instance = {
			container: container,
			options: options,
			locale: locale,
			firstDay: ((firstDay % 7) + 7) % 7,
			minDate: options.minDate || '',
			maxDate: options.maxDate || '',
			selected: options.selected || '',
			year: 0,
			month: 0,
			focusDate: '',
			root: null
		};

		instance.onClick = function(event) {
			privateMethods.onClick(instance, event);
		};
		instance.onKeyDown = function(event) {
			privateMethods.onKeyDown(instance, event);
		};

		instances.set(container, instance);

		privateMethods.showMonthOf(instance, instance.selected || privateMethods.clamp(instance, module.toIso(new Date())));

		container.addEventListener('click', instance.onClick);
		container.addEventListener('keydown', instance.onKeyDown);
		container.classList.add('cb-cal-open', 'hasDatepicker');

		privateMethods.render(instance);

		container.dispatchEvent(new CustomEvent('cbx:calendar-open', {bubbles: true}));

	},

	/**
	 * @param {Element|jQuery} element
	 */
	close: function(element) {

		const container = privateMethods.toElement(element);
		const instance = container ? instances.get(container) : null;

		if (!instance) {
			return;
		}

		container.removeEventListener('click', instance.onClick);
		container.removeEventListener('keydown', instance.onKeyDown);
		container.classList.remove('cb-cal-open', 'hasDatepicker');
		instance.root?.remove();
		instances.delete(container);

		container.dispatchEvent(new CustomEvent('cbx:calendar-close', {bubbles: true}));

	},

	/**
	 * @param {Element|jQuery} element
	 * @returns {boolean}
	 */
	isOpen: function(element) {
		const container = privateMethods.toElement(element);
		return container !== null && instances.has(container);
	},

	/**
	 * Marks a day as the picked one and shows its month. Tells nobody: it is for a date that was set
	 * elsewhere.
	 *
	 * @param {Element|jQuery} element
	 * @param {?string} date YYYY-MM-DD, empty for none
	 */
	setDate: function(element, date) {

		const instance = instances.get(privateMethods.toElement(element));

		if (!instance) {
			return;
		}

		instance.selected = date || '';

		if (instance.selected) {
			privateMethods.showMonthOf(instance, instance.selected);
		}

		privateMethods.render(instance);

	},

	/**
	 * @param {Element|jQuery} element
	 * @param {{minDate?: ?string, maxDate?: ?string}} limits YYYY-MM-DD each, empty for no limit; a side left out stays
	 */
	setLimits: function(element, limits) {

		const instance = instances.get(privateMethods.toElement(element));

		if (!instance) {
			return;
		}

		if ('minDate' in limits) {
			instance.minDate = limits.minDate || '';
		}
		if ('maxDate' in limits) {
			instance.maxDate = limits.maxDate || '';
		}

		privateMethods.render(instance);

	},

	/**
	 * @param {string} iso YYYY-MM-DD
	 * @returns {?Date} The day at midnight, local time; null for anything that is no date
	 */
	parseIso: function(iso) {

		const parts = /^(\d{4})-(\d{2})-(\d{2})/.exec(String(iso ?? ''));

		if (!parts) {
			return null;
		}

		const date = new Date(Number(parts[1]), Number(parts[2]) - 1, Number(parts[3]));

		// The 31st of February is no date
		return (date.getMonth() === Number(parts[2]) - 1) ? date : null;

	},

	/**
	 * @param {Date} date
	 * @returns {string} YYYY-MM-DD
	 */
	toIso: function(date) {
		return String(date.getFullYear()).padStart(4, '0') + '-' + String(date.getMonth() + 1).padStart(2, '0') + '-' + String(date.getDate()).padStart(2, '0');
	},

	/**
	 * @param {string} format In jQuery UI's letters, see the head of this file
	 * @param {?Date} date
	 * @param {Object} [locale] Names of months and days
	 * @returns {string} Empty for no date
	 */
	formatDate: function(format, date, locale) {

		if (!date) {
			return '';
		}

		const names = Object.assign({}, DEFAULT_LOCALE, locale || {});
		let output = '';
		let literal = false;

		for (let i = 0; i < format.length; i++) {

			const letter = format.charAt(i);

			// Whether the letter comes twice (and skips the second one)
			const isDoubled = function() {
				const doubled = format.charAt(i + 1) === letter;
				if (doubled) {
					i++;
				}
				return doubled;
			};

			if (literal) {
				if (letter === "'" && !isDoubled()) {
					literal = false;
				}
				else {
					output += letter;
				}
				continue;
			}

			switch (letter) {
				case 'd':
					output += String(date.getDate()).padStart(isDoubled() ? 2 : 1, '0');
					break;
				case 'D':
					output += (isDoubled() ? names.dayNames : names.dayNamesShort)[date.getDay()];
					break;
				case 'o':
					output += String(Math.round((new Date(date.getFullYear(), date.getMonth(), date.getDate()).getTime() - new Date(date.getFullYear(), 0, 0).getTime()) / 86400000)).padStart(isDoubled() ? 3 : 1, '0');
					break;
				case 'm':
					output += String(date.getMonth() + 1).padStart(isDoubled() ? 2 : 1, '0');
					break;
				case 'M':
					output += (isDoubled() ? names.monthNames : names.monthNamesShort)[date.getMonth()];
					break;
				case 'y':
					output += isDoubled() ? String(date.getFullYear()) : String(date.getFullYear() % 100).padStart(2, '0');
					break;
				case '@':
					output += date.getTime();
					break;
				case '!':
					output += date.getTime() * 10000 + 621355968000000000;
					break;
				case "'":
					if (isDoubled()) {
						output += "'";
					}
					else {
						literal = true;
					}
					break;
				default:
					output += letter;
			}

		}

		return output;

	}

};

const privateMethods = {

	toElement: function(element) {
		return ((element && element.jquery) ? element[0] : element) || null;
	},

	/**
	 * @returns {string} The day itself, or the nearest one within the limits
	 */
	clamp: function(instance, iso) {
		if (instance.minDate && iso < instance.minDate) {
			return instance.minDate;
		}
		if (instance.maxDate && iso > instance.maxDate) {
			return instance.maxDate;
		}
		return iso;
	},

	showMonthOf: function(instance, iso) {
		const date = module.parseIso(iso) || new Date();
		instance.year = date.getFullYear();
		instance.month = date.getMonth();
	},

	isAllowed: function(instance, date, iso) {
		if (instance.minDate && iso < instance.minDate) {
			return false;
		}
		if (instance.maxDate && iso > instance.maxDate) {
			return false;
		}
		return !instance.options.isDayAllowed || instance.options.isDayAllowed(date, iso) !== false;
	},

	make: function(tag, classes, text) {
		const node = document.createElement(tag);
		if (classes) {
			node.className = classes;
		}
		if (text !== undefined) {
			node.textContent = text;
		}
		return node;
	},

	/**
	 * Builds the month anew. The day that had the focus has it again.
	 */
	render: function(instance) {

		const make = privateMethods.make;
		const locale = instance.locale;
		const year = instance.year;
		const month = instance.month;
		const today = module.toIso(new Date());
		const hadFocus = instance.root !== null && instance.root.contains(document.activeElement);
		const focusWasOnDay = hadFocus && document.activeElement.classList.contains('cb-cal-day');
		const focusWasOn = hadFocus ? (document.activeElement.classList.contains('cb-cal-prev') ? 'prev' : (document.activeElement.classList.contains('cb-cal-next') ? 'next' : '')) : '';

		const root = make('div', 'cb-cal ui-datepicker ui-datepicker-inline' + (locale.isRTL ? ' cb-cal-rtl ui-datepicker-rtl' : ''));
		root.setAttribute('role', 'group');
		root.setAttribute('dir', locale.isRTL ? 'rtl' : 'ltr');

		// ---- Head: the month, and the two buttons to the months around it
		const header = make('div', 'cb-cal-header ui-datepicker-header');

		const title = make('div', 'cb-cal-title ui-datepicker-title');
		title.setAttribute('aria-live', 'polite');
		const monthName = make('span', 'cb-cal-month ui-datepicker-month', locale.monthNames[month]);
		const yearName = make('span', 'cb-cal-year ui-datepicker-year', year + (locale.yearSuffix || ''));
		title.append(...(locale.showMonthAfterYear ? [yearName, ' ', monthName] : [monthName, ' ', yearName]));

		const lastOfPrevious = module.toIso(new Date(year, month, 0));
		const firstOfNext = module.toIso(new Date(year, month + 1, 1));

		const navigation = make('div', 'cb-cal-nav');
		navigation.append(
			privateMethods.makeTurnButton('prev', locale.prevText, instance.minDate !== '' && lastOfPrevious < instance.minDate),
			privateMethods.makeTurnButton('next', locale.nextText, instance.maxDate !== '' && firstOfNext > instance.maxDate)
		);

		header.append(title, navigation);
		root.setAttribute('aria-label', title.textContent);

		// ---- The days
		const table = make('table', 'cb-cal-grid ui-datepicker-calendar');
		table.setAttribute('role', 'grid');

		const headRow = make('tr');
		for (let column = 0; column < 7; column++) {
			const day = (instance.firstDay + column) % 7;
			const cell = make('th', (day === 0 || day === 6) ? 'ui-datepicker-week-end' : '');
			cell.setAttribute('scope', 'col');
			cell.setAttribute('abbr', locale.dayNames[day]);
			const short = make('span', '', locale.dayNamesMin[day]);
			short.title = locale.dayNames[day];
			cell.append(short);
			headRow.append(cell);
		}
		const head = make('thead');
		head.append(headRow);

		const daysInMonth = new Date(year, month + 1, 0).getDate();
		const lead = (new Date(year, month, 1).getDay() - instance.firstDay + 7) % 7;

		// The day the Tab key lands on: the one that had the focus, the picked one, today, the first that can be picked
		const allowedDays = [];
		for (let dayNumber = 1; dayNumber <= daysInMonth; dayNumber++) {
			const date = new Date(year, month, dayNumber);
			const iso = module.toIso(date);
			if (privateMethods.isAllowed(instance, date, iso)) {
				allowedDays.push(iso);
			}
		}
		const tabStop = [instance.focusDate, instance.selected, today].find((iso) => allowedDays.includes(iso)) || allowedDays[0] || '';

		const body = make('tbody');

		for (let row = 0; row < WEEK_ROWS; row++) {

			const tableRow = make('tr');

			for (let column = 0; column < 7; column++) {

				const dayNumber = row * 7 + column - lead + 1;
				const weekDay = (instance.firstDay + column) % 7;
				const classes = ['cb-cal-cell'];

				if (weekDay === 0 || weekDay === 6) {
					classes.push('ui-datepicker-week-end');
				}

				if (dayNumber < 1 || dayNumber > daysInMonth) {
					classes.push('cb-cal-cell-empty', 'ui-datepicker-other-month', 'ui-datepicker-unselectable', 'ui-state-disabled');
					tableRow.append(make('td', classes.join(' ')));
					continue;
				}

				const date = new Date(year, month, dayNumber);
				const iso = module.toIso(date);
				const allowed = allowedDays.includes(iso);
				const dayClasses = ['cb-cal-day', 'ui-state-default'];

				if (iso === today) {
					classes.push('cb-cal-cell-today', 'ui-datepicker-today');
					dayClasses.push('cb-cal-day-today', 'ui-state-highlight');
				}
				if (iso === instance.selected) {
					classes.push('cb-cal-cell-selected', 'ui-datepicker-current-day');
					dayClasses.push('cb-cal-day-selected', 'ui-state-active');
				}
				if (!allowed) {
					classes.push('cb-cal-cell-disabled', 'ui-datepicker-unselectable', 'ui-state-disabled');
				}

				const cell = make('td', classes.join(' '));
				cell.dataset.date = iso;

				const day = make(allowed ? 'a' : 'span', dayClasses.join(' '), String(dayNumber));
				day.setAttribute('aria-label', module.formatDate('DD, d MM yy', date, locale));

				if (allowed) {
					day.href = '#';
					day.setAttribute('role', 'button');
					day.tabIndex = (iso === tabStop) ? 0 : -1;
					if (iso === instance.selected) {
						day.setAttribute('aria-pressed', 'true');
					}
				}
				else {
					day.setAttribute('aria-disabled', 'true');
				}

				if (iso === today) {
					day.setAttribute('aria-current', 'date');
				}

				cell.append(day);
				tableRow.append(cell);

			}

			body.append(tableRow);

		}

		table.append(head, body);
		root.append(header, table);

		if (instance.root) {
			instance.root.replaceWith(root);
		}
		else {
			instance.container.append(root);
		}

		instance.root = root;

		if (focusWasOnDay) {
			root.querySelector('a.cb-cal-day[tabindex="0"]')?.focus();
		}
		else if (focusWasOn) {
			// A button that turned to the last month there is cannot keep the focus: the other one takes it
			(root.querySelector('.cb-cal-' + focusWasOn + ':not(:disabled)') || root.querySelector('.cb-cal-nav button:not(:disabled)'))?.focus();
		}

	},

	makeTurnButton: function(direction, label, disabled) {
		const button = privateMethods.make('button', 'cb-cal-' + direction + ' ui-datepicker-' + direction + (disabled ? ' ui-state-disabled' : ''));
		button.type = 'button';
		button.title = label;
		button.setAttribute('aria-label', label);
		button.disabled = disabled;
		button.dataset.turn = (direction === 'prev') ? '-1' : '1';
		const icon = privateMethods.make('span', 'cb-cal-chevron');
		icon.setAttribute('aria-hidden', 'true');
		button.append(icon);
		return button;
	},

	/**
	 * @param {Object} instance
	 * @param {number} months How many months on (or back, when negative)
	 */
	turn: function(instance, months) {
		const first = new Date(instance.year, instance.month + months, 1);
		instance.year = first.getFullYear();
		instance.month = first.getMonth();
		privateMethods.render(instance);
		instance.container.dispatchEvent(new CustomEvent('cbx:calendar-month', {bubbles: true, detail: {year: instance.year, month: instance.month + 1}}));
	},

	select: function(instance, iso) {

		const selectEvent = new CustomEvent('cbx:calendar-select', {bubbles: true, cancelable: true, detail: {date: iso}});

		if (!instance.container.dispatchEvent(selectEvent)) {
			return;
		}

		instance.selected = iso;
		instance.focusDate = iso;
		privateMethods.render(instance);

		if (instance.options.onSelect) {
			instance.options.onSelect(iso);
		}

	},

	onClick: function(instance, event) {

		const button = event.target.closest('.cb-cal-nav button');

		if (button && instance.root.contains(button)) {
			if (!button.disabled) {
				privateMethods.turn(instance, Number(button.dataset.turn));
			}
			return;
		}

		const day = event.target.closest('.cb-cal-day');

		if (!day || !instance.root.contains(day)) {
			return;
		}

		// The days are links that lead nowhere
		event.preventDefault();

		if (day.tagName === 'A') {
			privateMethods.select(instance, day.parentElement.dataset.date);
		}

	},

	onKeyDown: function(instance, event) {

		const day = event.target.closest('a.cb-cal-day');

		if (!day || !instance.root.contains(day) || event.altKey || event.ctrlKey || event.metaKey) {
			return;
		}

		const iso = day.parentElement.dataset.date;
		const date = module.parseIso(iso);
		const forward = instance.locale.isRTL ? -1 : 1;
		let target = null;
		let step = 0;

		switch (event.key) {
			case 'Enter':
			case ' ':
				event.preventDefault();
				privateMethods.select(instance, iso);
				return;
			case 'ArrowLeft':
				step = -forward;
				target = new Date(date.getFullYear(), date.getMonth(), date.getDate() + step);
				break;
			case 'ArrowRight':
				step = forward;
				target = new Date(date.getFullYear(), date.getMonth(), date.getDate() + step);
				break;
			case 'ArrowUp':
				step = -7;
				target = new Date(date.getFullYear(), date.getMonth(), date.getDate() + step);
				break;
			case 'ArrowDown':
				step = 7;
				target = new Date(date.getFullYear(), date.getMonth(), date.getDate() + step);
				break;
			case 'Home':
				step = -1;
				target = new Date(date.getFullYear(), date.getMonth(), date.getDate() - ((date.getDay() - instance.firstDay + 7) % 7));
				break;
			case 'End':
				step = 1;
				target = new Date(date.getFullYear(), date.getMonth(), date.getDate() + 6 - ((date.getDay() - instance.firstDay + 7) % 7));
				break;
			case 'PageUp':
			case 'PageDown': {
				const months = ((event.key === 'PageUp') ? -1 : 1) * (event.shiftKey ? 12 : 1);
				const lastDay = new Date(date.getFullYear(), date.getMonth() + months + 1, 0).getDate();
				step = (months < 0) ? -1 : 1;
				// The 31st lands on the last day of a shorter month
				target = new Date(date.getFullYear(), date.getMonth() + months, Math.min(date.getDate(), lastDay));
				break;
			}
			default:
				return;
		}

		event.preventDefault();

		// Home and End stay in their week: a day that cannot be picked is passed towards the day they came from
		if (event.key === 'Home' || event.key === 'End') {
			step = -step;
		}

		// A day beyond the earliest or the latest one: that one, and from there back in
		const wanted = module.toIso(target);
		const within = privateMethods.clamp(instance, wanted);
		if (within !== wanted) {
			target = module.parseIso(within);
			step = (within > wanted) ? 1 : -1;
		}

		// On to the next day that can be picked, in the direction of the key
		for (let tries = 0; tries < SEARCH_DAYS; tries++) {

			const targetIso = module.toIso(target);

			if ((step < 0 && instance.minDate && targetIso < instance.minDate) || (step > 0 && instance.maxDate && targetIso > instance.maxDate)) {
				return;
			}

			if (privateMethods.isAllowed(instance, target, targetIso)) {
				privateMethods.focusDay(instance, target, targetIso);
				return;
			}

			target = new Date(target.getFullYear(), target.getMonth(), target.getDate() + step);

		}

	},

	focusDay: function(instance, date, iso) {

		instance.focusDate = iso;

		if (date.getFullYear() !== instance.year || date.getMonth() !== instance.month) {
			instance.year = date.getFullYear();
			instance.month = date.getMonth();
			privateMethods.render(instance);
			instance.container.dispatchEvent(new CustomEvent('cbx:calendar-month', {bubbles: true, detail: {year: instance.year, month: instance.month + 1}}));
		}
		else {
			instance.root.querySelectorAll('a.cb-cal-day').forEach((day) => {
				day.tabIndex = (day.parentElement.dataset.date === iso) ? 0 : -1;
			});
		}

		instance.root.querySelector('td[data-date="' + iso + '"] a.cb-cal-day')?.focus();

	}

};

export default module;
