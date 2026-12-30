/**
 * The back office screens of "Permissions" (views/adminpermissions): saving a role, a person's roles and who handles
 * what, and inviting somebody; putting in place what a person needs; copying the rights of another role; opening a person chosen in the picker.
 * Hooks: .cb-permissions, form.cb-permissions-form (data-task), .cb-permissions-copy, .cb-permissions-give, .cb-permissions-who, .cb-permissions-fix (data-fix),
 * .cb-permissions-key-revoke (data-id), .cb-permissions-website-copy (data-text-copied) next to .cb-permissions-website-url.
 * The Save buttons come disabled: sent before this script is there, the browser would send the plain form.
 *
 * Event on the form: cbxPermissionsSaved (bubbles; detail: the answer's data), before the page is left.
 *
 * @module configbox/permissions
 */
import server from 'configbox/server';
import formissues from 'configbox/formissues';
import apiTokens from 'configbox/adminApiTokens';

const CONTROLLER = 'adminpermissions';

/** What was saved is said on the page that follows */
const FEEDBACK_KEY = 'cbxPermissionsFeedback';

let isBound = false;

const keepFeedback = ({feedback, isWarning}) => {
	if (feedback) {
		window.sessionStorage.setItem(FEEDBACK_KEY, JSON.stringify({feedback, isWarning: Boolean(isWarning)}));
	}
};

const say = (feedback, isWarning) => {
	const box = document.querySelector('.cb-permissions-saved');
	box.textContent = feedback;
	box.classList.toggle('alert-warning', isWarning);
	box.classList.toggle('alert-success', !isWarning);
	box.hidden = false;
};

const showFeedback = () => {
	const box = document.querySelector('.cb-permissions-saved');
	const kept = window.sessionStorage.getItem(FEEDBACK_KEY);
	if (!box || !kept) {
		return;
	}
	window.sessionStorage.removeItem(FEEDBACK_KEY);
	const {feedback, isWarning} = JSON.parse(kept);
	say(feedback, Boolean(isWarning));
};

const setBusy = (form, pressed, isBusy) => {
	form.querySelectorAll('.cb-permissions-save').forEach((button) => {
		button.disabled = isBusy;
	});
	pressed.toggleAttribute('aria-busy', isBusy);
	pressed.querySelector('.spinner-border').hidden = !isBusy;
};

const showError = (form, message) => {
	const box = form.querySelector('.cb-permissions-error');
	box.textContent = message;
	box.hidden = message === '';
	if (message !== '') {
		box.scrollIntoView({block: 'nearest'});
	}
};

/** What was refused stands next to its field; what belongs to no field of the form, above the buttons */
const showRefusal = (form, answer) => {
	const left = [];
	answer.validationIssues.forEach(({field, message}) => {
		const control = field ? [...form.elements].find((element) => element.name === field && element.type !== 'hidden') : null;
		if (control) {
			formissues.markField(form, field, message);
		}
		else {
			left.push(message);
		}
	});
	if (!answer.validationIssues.length) {
		left.push(answer.errors.join(' ') || form.closest('.cb-permissions').dataset.textFailed);
	}
	showError(form, left.join(' '));
	form.querySelector('.is-invalid')?.focus();
};

/** Somebody new gets the form, somebody with an account the picker */
const showWho = (radio) => {
	const page = radio.closest('.cb-permissions');
	page.querySelector('.cb-permissions-invite').hidden = radio.value !== 'new';
	page.querySelector('.cb-permissions-give').hidden = radio.value !== 'account';
};

const save = async (form, submitter) => {
	const pressed = submitter ?? form.querySelector('.cb-permissions-save');
	const changed = form.querySelector('.cb-permissions-changed');
	showError(form, '');
	formissues.clear(form);
	setBusy(form, pressed, true);
	let isLeaving = false;
	try {
		const answer = await server.submitForm(form, {option: 'com_configbox', controller: CONTROLLER, task: form.dataset.task, output_mode: 'view_only'});
		if (!answer.ok) {
			showRefusal(form, answer);
		}
		else if (answer.data.changedMeanwhile) {
			// Changed in the host since the page was opened: both versions, and Save again keeps what is chosen here
			changed.innerHTML = answer.data.changedMeanwhile;
			form.querySelector('[name="fingerprint"]').value = answer.data.fingerprint;
			changed.scrollIntoView({block: 'nearest'});
		}
		else {
			form.dispatchEvent(new CustomEvent('cbxPermissionsSaved', {bubbles: true, detail: answer.data}));
			isLeaving = true;
			keepFeedback(answer.data);
			window.location.assign((pressed.dataset.then === 'stay' && answer.data.stayUrl) || answer.data.redirectUrl);
		}
	}
	catch (error) {
		showError(form, form.closest('.cb-permissions').dataset.textFailed);
	}
	if (!isLeaving) {
		setBusy(form, pressed, false);
	}
};

/** Puts one thing in place that the person needs. What is not saved in the form is left alone: the page is loaded again */
const fix = async (button) => {
	const spinner = button.querySelector('.spinner-border');
	const box = button.closest('.cb-permissions-needs').querySelector('.cb-permissions-fix-error');
	const setFixing = (isBusy) => {
		button.disabled = isBusy;
		button.toggleAttribute('aria-busy', isBusy);
		spinner.hidden = !isBusy;
	};
	box.hidden = true;
	setFixing(true);
	const failed = button.closest('.cb-permissions').dataset.textFailed;
	try {
		const answer = await server.request(CONTROLLER, 'fixNeed', {person: button.closest('form').elements.person.value, fix: button.dataset.fix});
		if (answer.ok) {
			keepFeedback(answer.data);
			window.location.assign(answer.data.redirectUrl);
			return;
		}
		box.textContent = answer.errors.join(' ') || failed;
	}
	catch (error) {
		box.textContent = failed;
	}
	box.hidden = false;
	setFixing(false);
};

/** Ends one of the person's keys, after the dialog of the Keys screen. The page stays: something may be ticked and not saved */
const revokeKey = async (button) => {
	const failed = button.closest('.cb-permissions').dataset.textFailed;
	const setRevoking = (isBusy) => {
		button.disabled = isBusy;
		button.toggleAttribute('aria-busy', isBusy);
		button.querySelector('.spinner-border').hidden = !isBusy;
	};
	setRevoking(true);
	try {
		const preview = await server.request('adminapitokens', 'revokePreview', {ids: button.dataset.id});
		const reason = preview.ok ? await apiTokens.askForConfirmation(preview.data) : null;
		if (reason !== null) {
			const answer = await server.request('adminapitokens', 'revokeKeys', {ids: button.dataset.id, reason});
			if (answer.ok) {
				button.closest('.cb-permissions-key').remove();
				say(answer.meta?.feedback ?? '', false);
				document.querySelector('.cb-permissions-saved').scrollIntoView({block: 'nearest'});
				return;
			}
			say(answer.errors.join(' ') || failed, true);
		}
		else if (!preview.ok) {
			say(preview.errors.join(' ') || failed, true);
		}
	}
	catch (error) {
		say(failed, true);
	}
	setRevoking(false);
};

/** Chooses in the form what another role has. What is locked stays as it is. */
const copyRights = (select) => {
	const option = select.selectedOptions[0];
	if (!option || option.value === '') {
		return;
	}
	const wanted = (option.dataset.permissions || '').split(',');
	const form = select.closest('form');
	form.querySelectorAll('[data-permission-row]').forEach((row) => {
		const tick = row.querySelector('input[type="checkbox"]');
		if (tick) {
			tick.checked = tick.disabled ? tick.checked : wanted.includes(tick.value);
			return;
		}
		const choices = [...row.querySelectorAll('input[type="radio"]')];
		const choice = choices.find((radio) => radio.value !== '' && wanted.includes(`${row.dataset.permissionRow}:${radio.value}`))
			?? choices.find((radio) => radio.value === '');
		if (choice && !choice.disabled) {
			choice.checked = true;
		}
	});
};

/** The name and the place are for a role of the store's own */
const showOwnFields = (form) => {
	const own = form.querySelector('.cb-permissions-own');
	const chosen = form.querySelector('[name="ready"]:checked');
	if (own) {
		own.hidden = Boolean(chosen && chosen.value !== '');
	}
	// A role made of others works where they work
	const place = form.querySelector('.cb-permissions-place');
	if (place) {
		place.hidden = form.querySelector('[name="combine[]"]:checked') !== null;
	}
};

/** The address stays selected: where the browser lets no script copy, the person copies it by hand */
const copyWebsiteUrl = async (button) => {
	const field = button.closest('form').querySelector('.cb-permissions-website-url');
	field.focus();
	field.select();
	try {
		await navigator.clipboard.writeText(field.value);
	}
	catch (error) {
		return;
	}
	const label = button.textContent;
	if (label !== button.dataset.textCopied) {
		button.textContent = button.dataset.textCopied;
		window.setTimeout(() => {
			button.textContent = label;
		}, 2000);
	}
};

export default {

	initOnce() {
		if (isBound) {
			return;
		}
		isBound = true;

		document.addEventListener('submit', (event) => {
			if (event.target.matches('.cb-permissions-form')) {
				event.preventDefault();
				save(event.target, event.submitter);
			}
		});

		document.addEventListener('click', (event) => {
			const button = event.target.closest('.cb-permissions-fix');
			if (button) {
				fix(button);
			}
			const copy = event.target.closest('.cb-permissions-website-copy');
			if (copy) {
				copyWebsiteUrl(copy);
			}
			const revoke = event.target.closest('.cb-permissions-key-revoke');
			if (revoke) {
				revokeKey(revoke);
			}
		});

		document.addEventListener('change', (event) => {
			const {target} = event;
			if (target.matches('.cb-permissions-copy')) {
				copyRights(target);
			}
			else if (target.matches('.cb-permissions-form [name="ready"], .cb-permissions-form [name="combine[]"]')) {
				showOwnFields(target.form);
			}
			else if (target.matches('.cb-permissions-who [name="who"]')) {
				showWho(target);
			}
			else if (target.matches('.cb-permissions-give select') && target.value !== '') {
				window.location.assign(target.closest('.cb-permissions-give').dataset.personUrl + encodeURIComponent(target.value));
			}
		});
	},

	initEach() {
		showFeedback();
		document.querySelectorAll('.cb-permissions-save').forEach((button) => {
			if (!button.hasAttribute('aria-busy')) {
				button.disabled = false;
			}
		});
	},

};
