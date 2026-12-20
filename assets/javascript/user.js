/**
 * @module configbox/user
 */
define(['cbj', 'configbox/customerform', 'configbox/server', 'configbox/fielderrors'], function(cbj, customerForm, server, fieldErrors) {

    "use strict";

    /**
     * Turns a button busy (its label says what is happening, a second press does nothing) and back.
     *
     * @param {HTMLElement} button
     * @param {boolean} busy
     */
    const setBusy = (button, busy) => {
        button.classList.toggle('is-busy', busy);
        button.setAttribute('aria-busy', busy ? 'true' : 'false');
    };

    /**
     * @exports configbox/user
     */
    const module = {

        initUserPage: function() {

            cbj(document).on('click', '.view-user .trigger-store-customer-form', module.onSaveUserData);
            // The sign-in form is configbox/loginForm's (on this page and in the sign-in modal).
            cbj(document).on('submit', '.cb-register-form', module.onSubmitRegister);

            // A changed field is no longer marked
            cbj(document).on('input change', '.cb-register-form :input', function() {
                fieldErrors.clearMark(this);
                this.form?.querySelector('.cb-register-messages').replaceChildren();
            });

            // The forms of the page are handled from here on. A register form sent before this (a click
            // on a page still loading) posts the plain way and lands on the endpoint's bare answer -
            // browser tests wait for this mark before they send it.
            document.documentElement.dataset.cbUserPage = '1';

        },

        /**
         * Registers over the cbx-api, then goes wherever the form said to go - same shape as
         * configbox/loginForm's sign-in. The fields are checked here first, so the obvious typo never leaves
         * the browser; what the server refuses stands under its field or above the buttons.
         *
         * @param {Event} event
         * @returns {Promise<void>}
         */
        onSubmitRegister: async function(event) {

            event.preventDefault();

            const form = this;
            const button = form.querySelector('button[type="submit"]');

            if (button.classList.contains('is-busy')) {
                return;
            }

            const fields = Array.from(form.querySelectorAll('.cb-form-field input[name]'));
            fields.forEach((field) => fieldErrors.setMark(field, fieldErrors.getProblem(field)));

            if (fieldErrors.focusFirstInvalid(form)) {
                return;
            }

            const messages = form.querySelector('.cb-register-messages');
            messages.replaceChildren();
            setBusy(button, true);

            let response;

            try {
                // The bare answer: without it the host puts its page around the JSON, and no refusal can be read
                response = await server.submitForm(form, {output_mode: 'view_only'});
            }
            catch (e) {
                setBusy(button, false);
                messages.textContent = e.message;
                return;
            }

            if (!response.ok) {

                setBusy(button, false);

                response.validationIssues.forEach((issue) => {
                    const field = fields.find((candidate) => candidate.name === issue.field);
                    if (field) {
                        fieldErrors.setMark(field, issue.message);
                    }
                });

                if (!fieldErrors.focusFirstInvalid(form)) {
                    messages.textContent = response.errors.join(' ');
                }
                return;
            }

            // Registered but not signed in (rare): the login page makes more sense than the account page.
            // The button stays busy, the page is on its way.
            const target = (response.data?.loggedIn === false)
                ? form.querySelector('input[name=return_failure]').value
                : form.querySelector('input[name=return_success]').value;

            window.location.href = target ? decodeURIComponent(target) : window.location.href;

        },

        /**
         * Saves the customer form over the choke point. The endpoint answers the envelope now -
         * a refused save is a 422 whose validationIssues name their fields - so the outcome is
         * read from `ok`, never from a `success` key.
         *
         * @returns {Promise<void>}
         */
        onSaveUserData: async function() {

            const button = this;

            if (button.classList.contains('is-busy') || !customerForm.validate()) {
                return;
            }

            setBusy(button, true);

            let response;

            try {
                response = await server.request('user', 'store', customerForm.getCustomerFormData());
            }
            catch (e) {
                setBusy(button, false);
                window.alert(e.message);
                return;
            }

            if (!response.ok) {

                setBusy(button, false);

                if (response.validationIssues.length) {
                    customerForm.displayValidationIssues(response.validationIssues);
                }
                else {
                    window.alert(response.errors.join('\n'));
                }
                return;

            }

            // Saved: the button stays busy while the account page loads
            const url = button.closest('.view-user').dataset.urlAfterStore;

            if (url) {
                window.location.href = url;
            }
            else {
                setBusy(button, false);
            }

        }

    };

    return module;

});
