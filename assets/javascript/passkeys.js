/**
 * @module configbox/passkeys
 *
 * The browser half of passkeys (WebAuthn): turns the options the server made (JSON text, binary
 * values base64 or base64url) into what navigator.credentials wants, and the browser's answer back
 * into base64 of a JSON text - the encoding the platform's own passkey pages send (Joomla:
 * plg_system_webauthn's login.js and management.js), so the platform checks it unchanged.
 *
 * Used by the sign-in card (configbox/loginForm) and the account security section
 * (configbox/accountSecurity).
 */
define([], function() {

	"use strict";

	/**
	 * base64 or base64url (with or without padding) to bytes.
	 * @param {string} text
	 * @returns {Uint8Array}
	 */
	const toBytes = (text) => {
		let base64 = String(text).replace(/-/g, '+').replace(/_/g, '/');
		while (base64.length % 4) {
			base64 += '=';
		}
		return Uint8Array.from(window.atob(base64), (char) => char.charCodeAt(0));
	};

	/**
	 * @param {ArrayBuffer|Uint8Array} buffer
	 * @returns {string} base64
	 */
	const toBase64 = (buffer) => {
		const bytes = new Uint8Array(buffer);
		let binary = '';
		bytes.forEach((byte) => {
			binary += String.fromCharCode(byte);
		});
		return window.btoa(binary);
	};

	/**
	 * @param {string} optionsJson
	 * @returns {Object}
	 */
	const parse = (optionsJson) => (typeof optionsJson === 'string') ? JSON.parse(optionsJson) : optionsJson;

	const module = {

		/** @returns {boolean} Whether this browser can use passkeys at all */
		isSupported: () => Boolean(window.PublicKeyCredential && navigator.credentials && window.isSecureContext),

		/**
		 * Asks the browser to sign in with a passkey.
		 * @param {string} optionsJson PublicKeyCredentialRequestOptions from the server
		 * @returns {Promise<string>} The answer for the server
		 */
		getAssertion: async (optionsJson) => {

			const publicKey = parse(optionsJson);
			publicKey.challenge = toBytes(publicKey.challenge);
			publicKey.allowCredentials = (publicKey.allowCredentials || []).map((credential) => Object.assign({}, credential, {id: toBytes(credential.id)}));

			const credential = await navigator.credentials.get({publicKey});

			return window.btoa(JSON.stringify({
				id: credential.id,
				type: credential.type,
				rawId: toBase64(credential.rawId),
				response: {
					authenticatorData: toBase64(credential.response.authenticatorData),
					clientDataJSON: toBase64(credential.response.clientDataJSON),
					signature: toBase64(credential.response.signature),
					userHandle: credential.response.userHandle ? toBase64(credential.response.userHandle) : null
				}
			}));
		},

		/**
		 * Asks the browser to make a new passkey.
		 * @param {string} optionsJson PublicKeyCredentialCreationOptions from the server
		 * @returns {Promise<string>} The answer for the server
		 */
		createCredential: async (optionsJson) => {

			const publicKey = parse(optionsJson);
			publicKey.challenge = toBytes(publicKey.challenge);
			publicKey.user.id = toBytes(publicKey.user.id);
			publicKey.excludeCredentials = (publicKey.excludeCredentials || []).map((credential) => Object.assign({}, credential, {id: toBytes(credential.id)}));

			const credential = await navigator.credentials.create({publicKey});

			return window.btoa(JSON.stringify({
				id: credential.id,
				type: credential.type,
				rawId: toBase64(credential.rawId),
				response: {
					clientDataJSON: toBase64(credential.response.clientDataJSON),
					attestationObject: toBase64(credential.response.attestationObject)
				}
			}));
		},

		/**
		 * @param {Error} error What navigator.credentials threw
		 * @returns {boolean} Whether the person cancelled (no message needed beyond "cancelled")
		 */
		isCancelled: (error) => Boolean(error && (error.name === 'NotAllowedError' || error.name === 'AbortError'))
	};

	return module;

});
