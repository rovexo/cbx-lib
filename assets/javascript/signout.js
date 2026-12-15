/**
 * @module configbox/signout
 *
 * The Log out button of the "Signed in as" bar (ConfigboxUserHelper::getSignedInBarHtml()). Signs out through
 * the user controller's logoutUser task, which ends the host's session as well, then opens the store's home.
 */
define(['cbj', 'configbox/server'], function(cbj, server) {

	"use strict";

	return {

		initSignOut: function() {

			// Marks the buttons as working - the module loads after the page shows, and tests wait for this.
			cbj('.cb-sign-out').addClass('cb-sign-out-ready');

			cbj(document).on('click', '.cb-sign-out', async function() {

				const button = this;
				if (button.disabled) {
					return;
				}

				button.disabled = true;
				button.setAttribute('aria-busy', 'true');
				button.textContent = button.dataset.busyLabel ?? button.textContent;

				try {
					await server.requestLogout();
				}
				catch (e) {
					// Going home either way: a failed request leaves a signed-in visitor on the home page,
					// where the host's own sign-in state shows, instead of a button that seems to do nothing.
				}

				window.location.href = button.dataset.return || '/';

			});

		}

	};

});
