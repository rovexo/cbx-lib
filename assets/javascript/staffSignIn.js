/**
 * The staff sign-in on the page Approvals of the website (views/staffsignin): the second step with a security key.
 * Hooks: .cb-staff-key-form (data-options: what the server made for the browser), .cb-staff-key, .cb-staff-key-error.
 * The other forms are plain ones; configbox/invitation shows that they are on their way.
 *
 * @module configbox/staffSignIn
 */
import passkeys from 'configbox/passkeys';

const bindKeyForm = (form) => {

	if (form.dataset.bound === '1') {
		return;
	}
	form.dataset.bound = '1';

	const button = form.querySelector('.cb-staff-key');
	const error = form.querySelector('.cb-staff-key-error');
	const answer = form.querySelector('input[name="staff_answer"]');

	const setBusy = (isBusy) => {
		button.classList.toggle('is-busy', isBusy);
		button.toggleAttribute('aria-busy', isBusy);
	};

	const say = (message) => {
		error.textContent = message;
		error.hidden = message === '';
	};

	form.addEventListener('submit', async (event) => {
		event.preventDefault();

		if (button.classList.contains('is-busy')) {
			return;
		}
		if (!passkeys.isSupported()) {
			say(error.dataset.textUnsupported);
			return;
		}

		say('');
		setBusy(true);

		try {
			answer.value = await passkeys.getAssertion(form.dataset.options);
		}
		catch (reason) {
			setBusy(false);
			say(error.dataset.textCancelled);
			return;
		}

		// Past this listener: the answer is there
		HTMLFormElement.prototype.submit.call(form);
	});
};

export default {

	/** Each time the view is on the page. */
	initEach: () => {
		document.querySelectorAll('.cb-staff-key-form').forEach(bindKeyForm);
	},
};
