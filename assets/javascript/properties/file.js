/**
 * Property-specific JS for the Kenedo "file" AND "image" property types (identical upload UI, so the image property
 * declares this same module - the AMD loader de-dupes 'once' calls).
 *
 * Declared by KenedoPropertyFile / KenedoPropertyImage via getJsInitCallsOnce(). The Kenedo view stamps the call onto
 * the view wrapper's data-init-calls-once attribute and the AMD loader in assets/main.js dispatches it - on the initial
 * page load and after every XHR view injection. See KenedoProperty for the contract.
 *
 * All handlers are registered via document delegation, so they survive XHR injection and must only be attached once.
 * The "show uploader" / "cancel" links are .trigger-* hooks (stable, never styled); the rest of the file UI uses
 * cb-file-* classes.
 *
 * @module configbox/properties/file
 */
define(['cbj'], function(cbj) {

	"use strict";

	/**
	 * @exports configbox/properties/file
	 */
	let file = {

		initOnce: function() {

			// Reveal the file input, hide the current-file/delete/upload rows.
			cbj(document).on('click', '.trigger-show-file-uploader', function(event) {

				event.preventDefault();

				// Store a pristine clone of the empty input so 'cancel' can reset it (prevents an unwanted upload).
				let inputField = cbj(this).closest('.property-body').find('.cb-file-upload-field').clone();
				cbj(this).data('inputfield', inputField);

				cbj(this).closest('.property-body').find('.cb-file-uploader').slideDown(300);
				cbj(this).closest('.property-body').find('.cb-file-current, .cb-file-delete, .cb-file-upload').slideUp(300);

			});

			// Hide the file input again and restore the pristine (empty) input.
			cbj(document).on('click', '.trigger-file-upload-cancel', function(event) {

				event.preventDefault();

				cbj(this).closest('.property-body').find('.cb-file-uploader').slideUp(300);
				cbj(this).closest('.property-body').find('.cb-file-current, .cb-file-delete, .cb-file-upload').slideDown(300);

				let inputField = cbj(this).closest('.property-body').find('.trigger-show-file-uploader').data('inputfield');
				cbj(this).closest('.property-body').find('.cb-file-upload-field').replaceWith(inputField);

			});

		}

	};

	return file;

});
