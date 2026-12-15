/**
 * @module configbox/user
 */
define(['cbj', 'configbox/customerform', 'configbox/server'], function(cbj, customerForm, server) {

    "use strict";

    /**
     * @exports configbox/user
     */
    var module = {

        initUserPage: function() {

            cbj(document).on('click', '.view-user .trigger-store-customer-form', module.onSaveUserData);
            // The sign-in form is configbox/loginForm's (on this page and in the sign-in modal).
            cbj(document).on('submit', '.cb-register-form', module.onSubmitRegister);

            // Typing again clears a failed attempt's invalid marks and message
            cbj(document).on('keyup', '.cb-register-form .form-control', function() {
                const form = cbj(this).closest('form');
                form.find('.is-invalid').removeClass('is-invalid');
                form.find('.cb-register-messages').removeClass('alert alert-danger').text('');
                form.find('.invalid-feedback').text('');
            });

            // The forms of the page are handled from here on. A register form sent before this (a click
            // on a page still loading) posts the plain way and lands on the endpoint's bare answer -
            // browser tests wait for this mark before they send it.
            document.documentElement.dataset.cbUserPage = '1';

        },

        /**
         * Registers over the cbx-api, then goes wherever the form said to go - same shape as
         * configbox/loginForm's sign-in. The password confirmation is checked here first so the obvious typo
         * never leaves the browser.
         *
         * @param {Event} event
         * @returns {Promise<void>}
         */
        onSubmitRegister: async function(event) {

            event.preventDefault();

            const form = cbj(this);
            const box = form.find('.cb-register-messages').first();

            const password = form.find('input[name=password]').val();
            const passwordConf = form.find('input[name=passwordconf]');

            if (password !== passwordConf.val()) {
                passwordConf.addClass('is-invalid');
                passwordConf.closest('.form-floating').find('.invalid-feedback').text(
                    box.data('mismatch-text') || 'The password confirmation does not match the password.'
                );
                return;
            }

            const response = await server.submitForm(form.get(0));

            if (!response.ok) {
                form.find('.form-control').addClass('is-invalid');
                if (box.length) {
                    box.addClass('alert alert-danger').text(response.errors.join(' '));
                }
                else {
                    window.alert(response.errors.join('\n'));
                }
                return;
            }

            // Registered but not signed in (rare): the login page makes more sense than the account page
            const target = (response.data && response.data.loggedIn === false)
                ? form.find('input[name=return_failure]').val()
                : form.find('input[name=return_success]').val();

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

            const button = cbj(this);

            // Deal with multiple clicks
            if (button.hasClass('processing')) {
                return;
            }

            // Add the spinner to the button
            button.addClass('processing');

            const data = customerForm.getCustomerFormData();
            const response = await server.request('user', 'store', data);

            button.removeClass('processing');

            if (!response.ok) {

                if (response.validationIssues.length) {
                    customerForm.displayValidationIssues(response.validationIssues);
                }
                else {
                    window.alert(response.errors.join('\n'));
                }
                return;

            }

            // Remove any validation issues
            customerForm.removeValidationIssues();

            const url = button.closest('.view-user').data('url-after-store');

            if (!url) {
                console.log('No redirect URL defined for after storing user data.');
            }
            else {
                window.location.href = url;
            }

        }

    };

    return module;

});
