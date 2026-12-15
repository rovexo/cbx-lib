/**
 * @module configbox/properties/accountList
 *
 * The lists of user accounts in Settings › Approvals (who decides each kind of request) and Settings ›
 * Quotes (who prices quotes) - external/kenedo/properties/tmpl/accountlist.php.
 *
 * Choosing an account in the Add picker (a remote Tom Select over the site's accounts, made by
 * admin.js for any select with data-picker-search-url) puts it on the list at once; Remove takes it
 * off. Both change the form only - every listed account carries a hidden input, so Save writes the
 * list and Cancel leaves it as it was.
 *
 * Everything is delegated from the document: the settings form comes and goes with the admin's
 * navigation. Names are written with textContent.
 */
define([], function() {

	"use strict";

	let bound = false;

	/**
	 * Splits a picker label "Name (e-mail)" into its parts.
	 *
	 * @param {string} label
	 * @returns {{name: string, email: string}}
	 */
	const splitLabel = (label) => {
		const match = /^(.*) \(([^()]+)\)$/.exec(label);
		return match ? { name: match[1], email: match[2] } : { name: label, email: '' };
	};

	/**
	 * @param {HTMLElement} root .cb-account-list
	 */
	const updateEmpty = (root) => {
		const empty = root.querySelector('.cb-account-list-empty');
		if (empty) {
			empty.hidden = root.querySelectorAll('.cb-account-list-item').length > 0;
		}
	};

	/**
	 * @param {HTMLElement} root
	 * @param {string} id
	 * @param {string} label
	 */
	const addAccount = (root, id, label) => {

		const existing = Array.from(root.querySelectorAll('.cb-account-list-item')).find((item) => item.dataset.id === id);

		if (existing) {
			existing.classList.add('cb-account-list-item--flash');
			setTimeout(() => existing.classList.remove('cb-account-list-item--flash'), 1200);
			return;
		}

		const { name, email } = splitLabel(label);
		const removeText = root.dataset.textRemove || 'Remove';

		const item = document.createElement('li');
		item.className = 'list-group-item cb-account-list-item';
		item.dataset.id = id;

		const input = document.createElement('input');
		input.type = 'hidden';
		input.name = root.dataset.inputName;
		input.value = id;
		item.appendChild(input);

		const who = document.createElement('span');
		who.className = 'cb-account-list-who';
		const nameNode = document.createElement('span');
		nameNode.className = 'cb-account-list-name';
		nameNode.textContent = name;
		who.appendChild(nameNode);
		if (email !== '') {
			const emailNode = document.createElement('span');
			emailNode.className = 'cb-account-list-email';
			emailNode.textContent = email;
			who.appendChild(emailNode);
		}
		item.appendChild(who);

		const button = document.createElement('button');
		button.type = 'button';
		button.className = 'btn btn-sm btn-outline-danger cb-account-list-remove';
		button.setAttribute('aria-label', `${removeText}: ${name}`);
		const icon = document.createElement('span');
		icon.className = 'fa fa-times';
		icon.setAttribute('aria-hidden', 'true');
		button.appendChild(icon);
		button.appendChild(document.createTextNode(` ${removeText}`));
		item.appendChild(button);

		root.querySelector('.cb-account-list-items').appendChild(item);
		updateEmpty(root);
	};

	return {

		initOnce: function() {

			if (bound) {
				return;
			}

			bound = true;

			document.addEventListener('change', (event) => {

				const picker = event.target;

				if (!picker.matches || !picker.matches('.cb-account-list .cb-account-list-picker')) {
					return;
				}

				const id = picker.value;

				if (!id) {
					return;
				}

				const ts = picker.tomselect;
				const option = ts?.options?.[id];
				const label = option ? String(option.text) : (picker.selectedOptions[0]?.textContent ?? id);

				addAccount(picker.closest('.cb-account-list'), String(id), label);

				// Ready for the next one.
				if (ts) {
					ts.clear(true);
					ts.blur();
				}
				else {
					picker.value = '';
				}
			});

			document.addEventListener('click', (event) => {

				const button = event.target.closest?.('.cb-account-list-remove');

				if (!button) {
					return;
				}

				const root = button.closest('.cb-account-list');
				const item = button.closest('.cb-account-list-item');
				const next = item.nextElementSibling?.querySelector('.cb-account-list-remove') ?? root.querySelector('.cb-account-list-picker');

				item.remove();
				updateEmpty(root);

				// Keep the keyboard where it was.
				const focusTarget = (next && next.tomselect) ? next.tomselect.control_input : next;
				focusTarget?.focus?.();
			});
		}

	};

});
