/**
 * @module configbox/agentActivity
 *
 * The agent activity list - the back office's "Agent activity" screen and the customer's own list
 * in their account. The page comes with the first entries; this module asks for the list again when
 * a filter changes, appends the earlier ones on "Show earlier entries", and unfolds an entry's
 * details. The "Show" and "Agents" filters are menus of checkboxes (Bootstrap 5 dropdowns, ticked
 * values kept in one hidden field each - see views/agentactivity/tmpl/checkmenu.php).
 *
 * Markup: views/agentactivity/tmpl/default.php (back office), views/accountagentactivity/tmpl/default.php
 * (storefront), and tmpl/entries.php for the entries both share. Look: assets/css/agent-activity.css.
 */
define(['require', 'configbox/periodPicker', 'bootstrap'], function(require, periodPicker, bootstrap) {

	"use strict";

	/**
	 * One list on the page.
	 *
	 * @param {HTMLElement} root the .cb-agentlog element
	 */
	const start = (root) => {

		const form = root.querySelector('.cb-agentlog-filters');
		const entries = root.querySelector('.cb-agentlog-entries');
		const count = root.querySelector('.cb-agentlog-count');
		const busy = root.querySelector('.cb-agentlog-busy');
		const problem = root.querySelector('.cb-agentlog-problem');
		const moreRow = root.querySelector('.cb-agentlog-more-row');
		const moreButton = root.querySelector('.cb-agentlog-load-more');
		const moreBusy = root.querySelector('.cb-agentlog-more-busy');
		const clear = root.querySelector('.cb-agentlog-clear');
		const period = form ? form.querySelector('.cb-period') : null;

		let shown = parseInt(root.dataset.shown || '0', 10);
		// Opened by a link about one thing: what is shown is not remembered, until the reader clears.
		let transient = (root.dataset.link === '1');
		let lastDay = root.dataset.lastDay || '';
		let latest = 0;
		let typing = null;

		const filterNames = ['period', 'outcome', 'tool', 'actor', 'subject', 'ledto', 'q'];
		const menus = form ? Array.from(form.querySelectorAll('.cb-agentlog-menu')) : [];
		const notable = form ? form.elements.notable : null;

		/** The filters as the form holds them. The menus and the switch always go along: they are remembered. */
		const readFilters = () => {

			const filters = {};

			if (!form) {
				return filters;
			}

			filterNames.forEach((name) => {
				const field = form.elements[name];
				if (field && field.value !== '') {
					filters[name] = field.value;
				}
			});

			menus.forEach((menu) => {
				filters[menu.dataset.name] = menu.querySelector('input[type="hidden"]').value;
			});

			if (notable) {
				filters.notable = notable.checked ? '1' : '0';
			}

			return filters;
		};

		/** Whether anything differs from the untouched list - "Clear filters" shows then. */
		const isFiltered = () => {

			const filters = readFilters();

			if (filterNames.some((name) => filters[name] !== undefined)) {
				return true;
			}

			if (filters.notable === '1') {
				return true;
			}

			return menus.some((menu) => [...ticked(menu)].sort().join(',') !== menu.dataset.default.split(',').filter(Boolean).sort().join(','));
		};

		// --- The menus of checkboxes -------------------------------------------------------------

		/** @returns {string[]} the values ticked, in the menu's order */
		const ticked = (menu) => Array.from(menu.querySelectorAll('.cb-agentlog-menu-check:checked')).map((box) => box.value);

		/** @returns {boolean} whether the menu holds this value but has put it aside (another customer's agent) */
		const isOut = (menu, value) => Boolean(menu.querySelector(`.cb-agentlog-menu-check[value="${CSS.escape(value)}"]`)?.closest('.cb-agentlog-menu-out'));

		/** Puts the ticked values into the hidden field and says on the button what is shown. */
		const syncMenu = (menu) => {

			// What is put aside for the chosen customer does not count: "All agents" means all of theirs.
			const all = menu.dataset.all.split(',').filter(Boolean).filter((value) => !isOut(menu, value));
			const values = ticked(menu);
			const missing = all.filter((value) => !values.includes(value));
			const label = (value) => menu.querySelector(`.cb-agentlog-menu-check[value="${CSS.escape(value)}"]`)?.nextElementSibling?.textContent ?? value;

			menu.querySelector('input[type="hidden"]').value = (missing.length === 0 && menu.dataset.emptyWhenAll === '1')
				? ''
				: (values.length ? values.join(',') : 'none');

			let text;

			if (missing.length === 0) {
				text = menu.dataset.textAll;
			}
			else if (values.length === 0) {
				text = menu.dataset.textNothing;
			}
			else if (missing.length === 1) {
				text = menu.dataset.textAllBut.replace('%s', label(missing[0]));
			}
			else if (values.length === 1) {
				text = label(values[0]);
			}
			else {
				text = menu.dataset.textSome.replace('%1$s', String(values.length)).replace('%2$s', String(all.length));
			}

			menu.querySelector('.cb-agentlog-menu-toggle-text').textContent = text;

			// A group with sub-items: ticked when all are, half when some are.
			menu.querySelectorAll('.cb-agentlog-menu-group').forEach((parent) => {
				const children = Array.from(menu.querySelectorAll(`.cb-agentlog-menu-check[data-in-group="${parent.dataset.group}"]`));
				const on = children.filter((box) => box.checked).length;
				parent.checked = (on === children.length);
				parent.indeterminate = (on > 0 && on < children.length);
			});
		};

		/** Ticks exactly these values. */
		const pick = (menu, values) => {
			menu.querySelectorAll('.cb-agentlog-menu-check').forEach((box) => {
				box.checked = values.includes(box.value);
			});
			syncMenu(menu);
		};

		/**
		 * The back office's Agents menu follows "For whom": only the chosen customer's (or company's)
		 * agents are offered, and one of another customer that was ticked is unticked.
		 */
		const narrowAgents = () => {

			const actor = root.querySelector('.cb-agentlog-filters select[name="actor"]')?.value ?? '';
			const menu = menus.find((candidate) => candidate.dataset.name === 'agents');

			if (!menu) {
				return;
			}

			menu.querySelectorAll('.cb-agentlog-menu-item[data-actors]').forEach((item) => {
				const out = (actor !== '' && !item.dataset.actors.split(' ').includes(actor));
				item.classList.toggle('cb-agentlog-menu-out', out);
				item.hidden = out;
				if (out) {
					item.querySelector('.cb-agentlog-menu-check').checked = false;
				}
			});

			syncMenu(menu);
		};

		menus.forEach((menu) => {

			const toggle = menu.querySelector('.cb-agentlog-menu-toggle');

			// No data-bs-toggle: the host page may bring a Bootstrap of its own, whose click handler
			// would toggle the menu a second time. This copy is the component's (AMD), and only it acts.
			const dropdown = bootstrap.Dropdown.getOrCreateInstance(toggle, {autoClose: 'outside'});

			toggle.addEventListener('click', (event) => {
				event.preventDefault();
				// One menu open at a time.
				menus.forEach((other) => {
					if (other !== menu) {
						bootstrap.Dropdown.getInstance(other.querySelector('.cb-agentlog-menu-toggle'))?.hide();
					}
				});
				dropdown.toggle();
			});

			// A click anywhere else closes it. Bootstrap's own outside-click handling only looks at
			// toggles with data-bs-toggle, which these deliberately do not have.
			document.addEventListener('click', (event) => {
				if (!menu.contains(event.target) && toggle.classList.contains('show')) {
					dropdown.hide();
				}
			});

			menu.addEventListener('keydown', (event) => {
				if (event.key === 'Escape') {
					dropdown.hide();
					toggle.focus();
				}
			});

			menu.querySelectorAll('.cb-agentlog-menu-group[data-indeterminate="1"]').forEach((parent) => {
				parent.indeterminate = true;
			});

			menu.addEventListener('change', (event) => {

				const box = event.target;

				if (box.classList.contains('cb-agentlog-menu-group')) {
					menu.querySelectorAll(`.cb-agentlog-menu-check[data-in-group="${box.dataset.group}"]`).forEach((child) => {
						child.checked = box.checked;
					});
				}

				if (box.classList.contains('cb-agentlog-menu-group') || box.classList.contains('cb-agentlog-menu-check')) {
					syncMenu(menu);
					load(false);
				}
			});

			// A long menu (many agents) has a field to find one: what does not match is put aside.
			const find = menu.querySelector('.cb-agentlog-menu-search');

			if (find) {
				find.addEventListener('input', () => {
					const words = find.value.trim().toLowerCase();
					menu.querySelectorAll('.cb-agentlog-menu-item').forEach((item) => {
						item.hidden = item.classList.contains('cb-agentlog-menu-out')
							|| (words !== '' && !item.textContent.toLowerCase().includes(words));
					});
				});

				find.addEventListener('keydown', (event) => {
					if (event.key === 'Enter') {
						event.preventDefault();
					}
				});
			}

			menu.querySelectorAll('.cb-agentlog-menu-pick').forEach((button) => {
				button.addEventListener('click', () => {
					pick(menu, button.dataset.values.split(',').filter(Boolean));
					load(false);
				});
			});
		});

		// Opened with a customer chosen (a link): offer only their agents from the start.
		if (root.querySelector('.cb-agentlog-filters select[name="actor"]')?.value) {
			narrowAgents();
		}

		const setBusy = (isBusy, appending) => {

			root.classList.toggle('cb-agentlog-loading', isBusy && !appending);

			if (busy) {
				busy.hidden = !isBusy || appending;
			}

			if (moreBusy) {
				moreBusy.hidden = !isBusy || !appending;
			}

			if (moreButton) {
				moreButton.disabled = isBusy;
			}

			if (period && !appending) {
				periodPicker.setBusy(period, isBusy);
			}
		};

		/**
		 * Asks for entries and puts them on the page.
		 *
		 * @param {boolean} appending the earlier ones after those on show, instead of the list anew
		 */
		const load = async (appending) => {

			const request = ++latest;
			const params = new URLSearchParams(readFilters());

			if (transient) {
				params.set('transient', '1');
			}

			if (appending) {
				params.set('offset', String(shown));
				params.set('after_day', lastDay);
			}

			const url = root.dataset.urlEntries + (root.dataset.urlEntries.indexOf('?') === -1 ? '?' : '&') + params.toString();

			setBusy(true, appending);
			problem.hidden = true;

			try {

				const response = await fetch(url, {credentials: 'same-origin', headers: {'Accept': 'application/json'}});

				if (!response.ok) {
					throw new Error(`HTTP ${response.status}`);
				}

				const data = await response.json();

				// A later request was sent meanwhile: its answer is the one that counts.
				if (request !== latest) {
					return;
				}

				if (appending) {
					entries.insertAdjacentHTML('beforeend', data.html);

					// A day runs oldest to newest, top to bottom. The earlier part of a day the last
					// page ended in arrives as a section of its own: its entries go on top of that
					// day's list, and the section goes.
					entries.querySelectorAll('.cb-agentlog-day-continued').forEach((section) => {
						const day = entries.querySelector(`.cb-agentlog-day[data-day="${section.dataset.day}"]:not(.cb-agentlog-day-continued)`);
						const list = day?.querySelector('.cb-agentlog-list');
						const earlier = section.querySelector('.cb-agentlog-list');
						if (list && earlier) {
							list.prepend(...earlier.children);
							section.remove();
						}
					});
				}
				else {
					entries.innerHTML = data.html;
				}

				shown = data.shown;
				lastDay = data.lastDay;

				count.textContent = data.summary;
				moreRow.hidden = (data.shown >= data.total);

				if (clear) {
					clear.hidden = !isFiltered();
				}

				if (period && !appending) {
					periodPicker.mark(period, (form.elements.period.value === '') ? 'all' : form.elements.period.value, data.periodLabel || undefined);
				}
			}
			catch (error) {

				if (request !== latest) {
					return;
				}

				problem.textContent = root.dataset.textFailed;
				problem.hidden = false;
			}
			finally {
				if (request === latest) {
					setBusy(false, appending);
				}
			}
		};

		// --- The filters -------------------------------------------------------------------------

		if (form) {

			// The Company filter can be long: searchable (data-cb-searchable). Loaded only where a list has one -
			// the customer's own list has none. Its changes reach the form as the select's own change event.
			const searchable = Array.from(form.querySelectorAll('select[data-cb-searchable]'));
			if (searchable.length) {
				require(['configbox/tomselect'], (tomselect) => {
					searchable.forEach((select) => tomselect.enhance(select, { allowEmptyOption: true }));
				});
			}

			form.addEventListener('submit', (event) => {
				event.preventDefault();
				load(false);
			});

			form.addEventListener('change', (event) => {

				const field = event.target;

				if (field.name === 'actor') {
					narrowAgents();
				}

				// The customer's two day fields make one period, once both are there.
				if (field.classList.contains('cb-agentlog-day-from') || field.classList.contains('cb-agentlog-day-to')) {

					const from = form.querySelector('.cb-agentlog-day-from').value;
					const to = form.querySelector('.cb-agentlog-day-to').value;

					if ((from === '') !== (to === '')) {
						return;
					}

					form.elements.period.value = (from !== '' && from <= to) ? `${from}..${to}` : '';
					load(false);
					return;
				}

				if (field.name && field.type !== 'search') {
					load(false);
				}
			});

			const search = form.elements.q;

			if (search) {
				search.addEventListener('input', () => {
					window.clearTimeout(typing);
					typing = window.setTimeout(() => load(false), 350);
				});
			}

			if (period) {
				periodPicker.bind(period, (chosen) => {
					form.elements.period.value = (chosen === 'all') ? '' : chosen;
					load(false);
				});
			}

			if (clear) {
				clear.addEventListener('click', () => {

					filterNames.forEach((name) => {
						if (form.elements[name]) {
							form.elements[name].value = '';
							// A searchable picker shows what its select holds only when told (silently: no load per field)
							form.elements[name].tomselect?.clear(true);
						}
					});

					form.querySelectorAll('.cb-agentlog-day-from, .cb-agentlog-day-to').forEach((field) => {
						field.value = '';
					});

					root.querySelectorAll('.cb-agentlog-chip').forEach((chip) => chip.remove());

					narrowAgents();
					menus.forEach((menu) => pick(menu, menu.dataset.default.split(',').filter(Boolean)));
					transient = false;

					if (notable) {
						notable.checked = false;
					}

					load(false);
				});
			}
		}

		// A filter that came with the link (one quote, one tool) shows as a chip, and goes with it.
		root.addEventListener('click', (event) => {

			const remove = event.target.closest('.cb-agentlog-chip-remove');

			if (remove && form) {
				const chip = remove.closest('.cb-agentlog-chip');
				form.elements[chip.dataset.clears].value = '';
				chip.remove();
				load(false);
				return;
			}

			// An entry's details, unfolded where it stands.
			const more = event.target.closest('.cb-agentlog-more');

			if (more) {
				const detail = document.getElementById(more.getAttribute('aria-controls'));
				const open = (more.getAttribute('aria-expanded') !== 'true');
				more.setAttribute('aria-expanded', open ? 'true' : 'false');
				detail.hidden = !open;
				more.closest('.cb-agentlog-entry').classList.toggle('cb-agentlog-entry-open', open);
			}
		});

		if (moreButton) {
			moreButton.addEventListener('click', () => load(true));
		}
	};

	/**
	 * @exports configbox/agentActivity
	 */
	const module = {

		/**
		 * Starts every list on the page that is not running yet.
		 */
		initEach: function() {

			document.querySelectorAll('.cb-agentlog').forEach((root) => {

				if (root.dataset.agentlogStarted === '1') {
					return;
				}

				root.dataset.agentlogStarted = '1';
				start(root);
			});
		},

	};

	return module;

});
