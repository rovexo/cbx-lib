/**
 * @module configbox/producttransfer
 *
 * Drives the Product Transfer admin page.
 *
 * BOTH HALVES ARE POLLED, one product per request, through the reusable configbox/poller - so no
 * single request approaches the 60 seconds a CDN or reverse proxy in front of the site will wait,
 * however much there is to move. A request that times out is harmless: the server derives what is
 * left from the database and the poller simply asks again.
 *
 * Export was originally a single form submission that built the whole package and streamed it back.
 * That is quick on a handful of products and a bad bet on a real catalogue, where the operator would
 * get a dead connection with no way to tell whether the export had happened. It now starts a job,
 * advances it, and only then navigates to the download - which by that point is a plain file read.
 * The navigation is still a real one, because a file cannot come back through XHR.
 *
 * The import half is a three-step conversation - upload and check, review and acknowledge, then
 * import - and only the last of those touches the database.
 */
define(['cbj', 'configbox/server', 'configbox/poller'], function(cbj, server, poller) {
	"use strict";

	const CONTROLLER = 'adminproducttransfer';

	const module = {

		init: function() {

			const root = cbj('.view-adminproducttransfer');

			if (root.length === 0) {
				return;
			}

			// Namespaced and re-bound rather than added to: the admin re-initialises a view without
			// tearing down the old DOM, so binding twice would fire every handler twice.
			cbj(document).off('.producttransfer');

			cbj(document)
				.on('change.producttransfer', '.view-adminproducttransfer .cb-pt-product', () => module.refreshSelection())
				.on('change.producttransfer', '.view-adminproducttransfer .trigger-pt-check-all', function() {
					cbj('.view-adminproducttransfer .cb-pt-product').prop('checked', cbj(this).prop('checked'));
					module.refreshSelection();
				})
				.on('click.producttransfer', '.view-adminproducttransfer .trigger-pt-export', () => module.exportSelected())
				.on('click.producttransfer', '.view-adminproducttransfer .trigger-pt-import-open', () => module.openImport())
				.on('click.producttransfer', '.view-adminproducttransfer .trigger-pt-import-close', () => module.closeImport())
				.on('change.producttransfer', '.view-adminproducttransfer .cb-pt-file-input', () => module.refreshFileSelection())
				.on('click.producttransfer', '.view-adminproducttransfer .trigger-pt-check', () => module.checkPackage())
				.on('click.producttransfer', '.view-adminproducttransfer .trigger-pt-start', () => module.startImport())
				.on('click.producttransfer', '.view-adminproducttransfer .trigger-pt-open-builder', function() {
					cbrequire(['configbox/adminassistant'], (assistant) => assistant.openBuilder(cbj(this), cbj(this).data('product-id')));
				})
				.on('click.producttransfer', '.view-adminproducttransfer .trigger-pt-cancel', () => module.resetImport())
				.on('change.producttransfer', '.view-adminproducttransfer .cb-pt-ack', () => module.refreshStartButton())
				.on('change.producttransfer', '.view-adminproducttransfer .trigger-pt-reassign', () => module.toggleReassign());

			module.refreshSelection();
			module.refreshFileSelection();

		},

		// ------------------------------------------------------------------------- the import panel

		/**
		 * Reveals the import panel and puts the cursor where the operator has to act.
		 *
		 * The panel starts hidden because the body of the screen is the product list; the toolbar
		 * button is the way in. Focusing the file input matters for the keyboard path — otherwise
		 * pressing the toolbar button appears to do nothing to anyone not looking at the right place.
		 */
		openImport: function() {

			const panel = cbj('.view-adminproducttransfer .cb-pt-import');

			// After an export the panel still shows that export's progress step, with the upload step
			// hidden - so opening it changed nothing and "Import a package" seemed dead. Unless a job is
			// running, opening it starts a fresh import (an import that just finished keeps its reload).
			if (!module.importRunning && !module.importCompleted) {
				module.resetImport();
			}

			panel.removeAttr('hidden');
			panel[0].scrollIntoView({block: 'nearest'});
			panel.find('.cb-pt-file-input').trigger('focus');

		},

		/** True only while a job is actually being polled — not merely while its progress is on screen. */
		importRunning: false,

		/**
		 * Hides the panel again and throws away whatever was staged in it.
		 *
		 * Refuses ONLY WHILE THE IMPORT IS STILL RUNNING: the progress display lives in this panel, and
		 * closing it mid-run would leave the operator unable to see how far a job that is still going
		 * has got. Cancelling a checked-but-unstarted package is `resetImport`'s job, not this one.
		 *
		 * This used to test whether the progress step was VISIBLE, which is not the same thing — a
		 * finished import leaves its progress on screen on purpose, so from the moment an import
		 * completed the Close button silently did nothing for the rest of the page's life. Hence the
		 * explicit flag: "a job is in flight" is state, not something to infer from the DOM.
		 */
		closeImport: function() {

			if (module.importRunning) {
				return;
			}

			// A completed import added or replaced products, so the table behind the panel is stale.
			// Reloading is what makes the screen tell the truth after closing; the alternative is a
			// product list that silently disagrees with what just happened.
			if (module.importCompleted) {
				window.location.reload();
				return;
			}

			module.resetImport();
			cbj('.view-adminproducttransfer .cb-pt-import').attr('hidden', true);

		},

		/**
		 * Turns the progress bar's motion on and off.
		 *
		 * The stripes and their animation mean "something is happening". Left on at 100% they say a
		 * finished job is still working, which is exactly what was reported — so they come off the
		 * moment the poll ends, whether it ended in success or in an error.
		 */
		setProgressRunning: function(running) {

			module.importRunning = running;

			cbj('.view-adminproducttransfer .cb-pt-progress-bar')
				.toggleClass('progress-bar-striped progress-bar-animated', running);

		},

		// ------------------------------------------------------------------------------------- export

		getSelectedProductIds: function() {
			return cbj('.view-adminproducttransfer .cb-pt-product:checked').map(function() {
				return parseInt(cbj(this).val(), 10);
			}).get();
		},

		refreshSelection: function() {

			const ids = module.getSelectedProductIds();
			const button = cbj('.view-adminproducttransfer .trigger-pt-export');

			button.prop('disabled', ids.length === 0);

			cbj('.view-adminproducttransfer .cb-pt-selected-count')
				.text(ids.length === 0 ? '' : ids.length + ' selected');

		},

		/**
		 * Exports the ticked products: start a job, advance it one product per request, then download.
		 *
		 * WHY NOT ONE REQUEST. Building the package and streaming it back in the same request is quick
		 * on a handful of products and a bad bet on a real catalogue - products, their calculations and
		 * their images can take longer than the 60 seconds a CDN or reverse proxy in front of the site
		 * will wait, and what the operator gets is a dead connection with no way to tell whether the
		 * export happened. Polling keeps every request short regardless of how much there is to do, and
		 * the operator can watch it move.
		 *
		 * The download itself still has to be a real navigation - a file cannot come back through XHR -
		 * but by then it is a plain file read, so it is fast whatever the export cost.
		 */
		exportSelected: function() {

			const ids = module.getSelectedProductIds();

			if (ids.length === 0) {
				return;
			}

			module.openExportProgress(ids.length);

			server.request(CONTROLLER, 'startExport', {'product_ids': ids}).then((response) => {

				if (!response.ok) {
					module.showError(module.readError(response));
					module.setProgressRunning(false);
					return;
				}

				module.runExport((response.data || {}).token, ids.length);

			});

		},

		/**
		 * Shows the import panel's progress step for an export.
		 *
		 * The panel is the screen's one place for "a job is running", so an export borrows it rather
		 * than growing a second progress display that would have to be kept in step with the first.
		 */
		openExportProgress: function(total) {

			const panel = cbj('.view-adminproducttransfer .cb-pt-import');

			panel.removeAttr('hidden');
			module.setPanelTitles('export');
			cbj('.view-adminproducttransfer .cb-pt-step-upload').attr('hidden', true);
			cbj('.view-adminproducttransfer .cb-pt-step-review').attr('hidden', true);
			cbj('.view-adminproducttransfer .cb-pt-step-progress').removeAttr('hidden');
			cbj('.view-adminproducttransfer .cb-pt-steps').empty();

			module.clearError();
			module.importCompleted = false;
			module.setProgressRunning(true);
			module.paint(0, total, 'preparing the package');

		},

		/** Advances the export a product at a time, then hands the finished file to the browser. */
		runExport: function(token, total) {

			poller.run({

				step: function() {
					return server.request(CONTROLLER, 'exportNext', {token: token});
				},

				readState: function(response) {

					if (!response.ok) {
						return {doneCount: 0, total: total, finished: false, error: module.readError(response)};
					}

					const payload = response.data || {};

					return {
						doneCount: payload.done || 0,
						total: payload.total || total,
						label: payload.next ? 'adding product ' + payload.next : '',
						finished: payload.finished === true,
						error: payload.failed ? payload.error : null
					};

				},

				onProgress: function(state) {
					module.paint(state.doneCount, state.total, state.label);
				},

				onDone: function(state) {

					module.setProgressRunning(false);
					module.paint(state.total, state.total, '');
					const progressText = cbj('.view-adminproducttransfer .cb-pt-progress-text');
					progressText.text(String(progressText.data('text-export-done')).split('{total}').join(String(state.total)));

					// A real navigation, because a file cannot arrive through XHR. The export is already
					// built, so this request is a plain file read.
					window.location.href = server.endpointUrl(CONTROLLER, 'downloadExport') + '&token=' + encodeURIComponent(token);

				},

				onError: function(message) {
					module.setProgressRunning(false);
					module.showError(message);
				}

			});

		},

		// ------------------------------------------------------------------------------------- import

		refreshFileSelection: function() {
			const input = cbj('.view-adminproducttransfer .cb-pt-file-input');
			const hasFile = input.length > 0 && input[0].files && input[0].files.length > 0;
			cbj('.view-adminproducttransfer .trigger-pt-check').prop('disabled', !hasFile);
		},

		getMode: function() {
			return cbj('.view-adminproducttransfer input[name="cb-pt-mode"]:checked').val() || 'new';
		},

		showError: function(message) {
			cbj('.view-adminproducttransfer .cb-pt-error').removeAttr('hidden').text(message);
		},

		clearError: function() {
			cbj('.view-adminproducttransfer .cb-pt-error').attr('hidden', true).text('');
		},

		/**
		 * Uploads the package and shows what importing it would do. Nothing is written by this.
		 *
		 * Sent as FormData rather than through configbox/server, which serialises an object - a file
		 * needs a multipart body.
		 */
		checkPackage: function() {

			const input = cbj('.view-adminproducttransfer .cb-pt-file-input')[0];

			if (!input || !input.files || input.files.length === 0) {
				return;
			}

			module.clearError();

			const button = cbj('.view-adminproducttransfer .trigger-pt-check');
			button.prop('disabled', true).addClass('disabled');

			const payload = new FormData();
			payload.append('package', input.files[0]);
			payload.append('option', 'com_configbox');
			payload.append('controller', CONTROLLER);
			payload.append('task', 'checkPackage');
			payload.append('output_mode', 'view_only');
			payload.append('mode', module.getMode());
			module.isHidden = cbj('.view-adminproducttransfer .cb-pt-is-hidden').prop('checked') === true;
			payload.append('is_hidden', module.isHidden ? 1 : 0);

			cbj.ajax({
				url: server.endpointUrl(CONTROLLER, 'checkPackage'),
				data: payload,
				type: 'post',
				dataType: 'text',
				processData: false,
				contentType: false
			})
				.done((text, textStatus, jqXhr) => {
					const response = server.normaliseResponse(jqXhr.status, text);
					button.prop('disabled', false).removeClass('disabled');
					if (!response.ok) {
						module.showError(module.readError(response));
						return;
					}
					module.renderReview(response.data);
				})
				.fail((jqXhr) => {
					button.prop('disabled', false).removeClass('disabled');
					const response = server.normaliseResponse(jqXhr.status, jqXhr.responseText || '');
					module.showError(module.readError(response));
				});

		},

		readError: function(response) {
			if (response.errors && response.errors.length) {
				return response.errors[0];
			}
			if (response.problem && response.problem.detail) {
				return response.problem.detail;
			}
			return 'The request failed (HTTP ' + response.status + ').';
		},

		/**
		 * Shows the findings and, for each KIND of warning, one checkbox to acknowledge it.
		 *
		 * One per kind rather than one per finding: forty answers referring to one missing tax class
		 * is one decision, and forty checkboxes would train the operator to tick without reading.
		 */
		renderReview: function(data) {

			const review = cbj('.view-adminproducttransfer .cb-pt-step-review');

			cbj('.view-adminproducttransfer .cb-pt-step-upload').attr('hidden', true);
			review.removeAttr('hidden');

			review.data('uploadToken', data.uploadToken);
			review.data('packageName', data.packageName);
			review.data('mode', data.mode);
			review.data('canProceed', data.canProceed);
			review.data('reassign', module.reassignConflictingIds ? 1 : 0);

			// EVERYTHING BELOW IS BOOTSTRAP 5, deliberately - see the note in the view template. The
			// first version emitted bespoke `.cb-pt-finding` divs with a hand-styled level chip, which
			// meant the most important thing on the screen (a blocker) looked like the least important
			// (a notice) apart from a border colour. A BS5 alert already carries that meaning.
			const summary = cbj('.view-adminproducttransfer .cb-pt-package-summary').empty();

			const versions = data.sourceVersions || {};

			// `cb-pt-summary`, NOT Bootstrap's `bg-light`. bg-light is a fixed near-white fill that does
			// not flip with the colour scheme, so on a dark admin this card came out as a bright white
			// box with unreadable pale text on it - the "white background" this screen kept being
			// reported for. The class is styled from --cb-* tokens instead.
			summary.append(
				cbj('<div>', {'class': 'card cb-pt-summary mb-3'}).append(
					cbj('<div>', {'class': 'card-body py-2 px-3'})
						.append(cbj('<div>', {'class': 'fw-semibold'}).text(data.packageName))
						.append(cbj('<div>', {'class': 'small text-muted'}).text(
							data.products.length + ' product(s) · exported from ConfigBox ' +
							(versions.core || 'an unrecorded version') +
							(versions.customization ? ' (customization ' + versions.customization + ')' : '')
						))
						.append(cbj('<ul>', {'class': 'cb-pt-product-summary list-unstyled small mb-0 mt-2'}))
				)
			);

			const productList = summary.find('.cb-pt-product-summary');

			data.products.forEach((product) => {

				const counts = Object.keys(product.counts).map((what) => product.counts[what] + ' ' + what);
				const line = cbj('<li>').append(cbj('<span>', {'class': 'fw-semibold'}).text(product.label))
					.append(document.createTextNode(' — ' + counts.join(', ')));

				// The prune count is the destructive half of an exact-mode import, so it does not get to
				// be one more comma-separated fact in the same sentence.
				if (product.willPrune && (product.willPrune.pages || product.willPrune.questions || product.willPrune.answers)) {
					line.append(
						cbj('<span>', {'class': 'badge text-bg-warning ms-2'}).text(
							'removes ' + product.willPrune.pages + ' pages, ' + product.willPrune.questions +
							' questions, ' + product.willPrune.answers + ' answers'
						)
					);
				}

				productList.append(line);

			});

			const findings = cbj('.view-adminproducttransfer .cb-pt-findings').empty();

			const alertClass = {blocker: 'alert-danger', warning: 'alert-warning', notice: 'alert-secondary'};
			const headingFor = {blocker: 'Cannot import', warning: 'Your decision', notice: 'For information'};

			data.findings.forEach((finding) => {
				findings.append(
					cbj('<div>', {'class': 'alert ' + (alertClass[finding.level] || 'alert-secondary') + ' py-2 px-3'})
						.append(cbj('<span>', {'class': 'fw-semibold d-block small text-uppercase'})
							.text(headingFor[finding.level] || finding.level))
						.append(cbj('<span>').text(finding.message))
				);
			});

			// THE CHOICE, when the package's IDs clash with other products here. Offered as a plain
			// question with the consequence spelled out, above the acknowledgements, because it changes
			// what the findings SAY - so it is not one more box to tick, it is the decision they follow
			// from. Toggling it re-checks the package on the server; the browser must not reinterpret a
			// verdict it did not produce.
			const choice = cbj('.view-adminproducttransfer .cb-pt-id-choice').empty();

			if (data.hasIdConflicts) {

				const id = 'cb-pt-reassign';

				// The findings say the items CAN be imported under new IDs; they deliberately do not say
				// "tick the box below", because the CLI and MCP read the same sentences. This is the
				// screen supplying its own half of that.
				//
				// AND IT READS THE STATE. Once the box is ticked the findings above have already flipped
				// from "cannot import" to "will be added under new IDs", so "needs a decision" would be
				// standing over a decision visibly made.
				choice.append(cbj('<p>', {'class': 'fw-semibold mb-2'}).text(module.reassignConflictingIds
					? 'Your decision about the shared IDs:'
					: 'The shared IDs reported above need a decision:'));

				// THE PADDING BELONGS TO A WRAPPER, NOT TO THE .form-check. Bootstrap gives .form-check a
				// 1.5em left padding for the input's -1.5em margin to live in; a `p-3` utility on the SAME
				// element wins (utilities are !important), the gutter drops to 1rem and the checkbox
				// straddles the border by 3px. Measured, not guessed - and it is the same defect as the
				// misaligned radios, so it gets the same fix rather than a nudge.
				choice.append(
					cbj('<div>', {'class': 'border rounded p-3 mb-3'}).append(
						cbj('<div>', {'class': 'form-check'})
							.append(cbj('<input>', {
								type: 'checkbox', 'class': 'form-check-input trigger-pt-reassign', id: id,
								checked: module.reassignConflictingIds
							}))
							.append(
								cbj('<label>', {'class': 'form-check-label', 'for': id})
									.append(cbj('<span>', {'class': 'fw-semibold d-block'}).text('Give those items new IDs'))
									.append(cbj('<span>', {'class': 'form-text d-block mt-0'}).text(
										'Import them alongside what is already here instead of replacing it, so the other ' +
										'products keep their items. Everything inside the imported product that refers to ' +
										'them is updated to match.'
									))
							)
					)
				);

			}

			const acknowledgements = cbj('.view-adminproducttransfer .cb-pt-acknowledgements').empty();

			if (data.warningKinds.length) {
				acknowledgements.append(cbj('<p>', {'class': 'fw-semibold mb-2'})
					.text(data.warningKinds.length === 1
						? 'Confirm you have read the warning:'
						: 'Confirm you have read each warning:'));
			}

			data.warningKinds.forEach((kind, index) => {

				const id = 'cb-pt-ack-' + index;

				acknowledgements.append(
					cbj('<div>', {'class': 'form-check'})
						.append(cbj('<input>', {type: 'checkbox', 'class': 'form-check-input cb-pt-ack', value: kind, id: id}))
						.append(cbj('<label>', {'class': 'form-check-label', 'for': id})
							.text(module.describeAcknowledgement(kind)))
				);

			});

			module.refreshStartButton();

		},

		describeAcknowledgement: function(kind) {

			const labels = {
				version: 'I understand the ConfigBox versions differ.',
				missing_reference: 'I understand some referenced records do not exist here.',
				cart_data_loss: 'I understand saved customer cart data will be deleted, and this cannot be undone.',
				overwrite: 'I understand existing products will be overwritten and records not in the package removed.',
				id_conflict: 'I understand records belonging to other products share these IDs.',
				language: cbj('.view-adminproducttransfer .cb-pt-acknowledgements').attr('data-text-ack-language')
			};

			return labels[kind] || ('I understand: ' + kind);

		},

		refreshStartButton: function() {

			const review = cbj('.view-adminproducttransfer .cb-pt-step-review');
			const total = cbj('.view-adminproducttransfer .cb-pt-ack').length;
			const ticked = cbj('.view-adminproducttransfer .cb-pt-ack:checked').length;

			const ready = review.data('canProceed') === true && ticked === total;

			cbj('.view-adminproducttransfer .trigger-pt-start').prop('disabled', !ready);

		},

		resetImport: function() {
			module.setPanelTitles('import');
			cbj('.view-adminproducttransfer .cb-pt-step-review').attr('hidden', true);
			cbj('.view-adminproducttransfer .cb-pt-step-progress').attr('hidden', true);
			cbj('.view-adminproducttransfer .cb-pt-step-upload').removeAttr('hidden');
			// Back to a panel with no job in it: drop the motion and the "a job finished here" state, or
			// the next open inherits them.
			module.setProgressRunning(false);
			module.importCompleted = false;
			// The ID choice belongs to the package that was checked, not to the screen - a new upload must
			// start from "no" rather than inherit a yes nobody repeated.
			module.reassignConflictingIds = false;
			module.clearError();
		},

		/**
		 * The panel hosts both jobs' progress; its headings say which one it shows.
		 * @param {string} job 'import' or 'export'
		 */
		setPanelTitles: function(job) {
			cbj('.view-adminproducttransfer .cb-pt-panel-title, .view-adminproducttransfer .cb-pt-progress-title').each(function() {
				cbj(this).text(cbj(this).data('title-' + job));
			});
		},

		/** Whether the products stay hidden until they are released in the builder. As it was when the package was checked. */
		isHidden: false,

		/** Whether the operator asked for clashing records to be renumbered. Survives a re-check. */
		reassignConflictingIds: false,

		/**
		 * Re-checks the uploaded package with the ID choice flipped.
		 *
		 * The server decides again from scratch: with the choice taken, the same clash goes from a
		 * blocker to a warning to acknowledge, and `reassignIds` names what will be renumbered. Working
		 * that out in the browser would mean two implementations of the same rule, and the one the
		 * operator sees would be the one that is not enforced.
		 */
		toggleReassign: function() {

			const review = cbj('.view-adminproducttransfer .cb-pt-step-review');

			module.reassignConflictingIds = cbj('.view-adminproducttransfer .trigger-pt-reassign').prop('checked');

			module.clearError();
			cbj('.view-adminproducttransfer .trigger-pt-start').prop('disabled', true).addClass('disabled');

			server.request(CONTROLLER, 'recheckPackage', {
				upload_token: review.data('uploadToken'),
				package_name: review.data('packageName'),
				mode: review.data('mode'),
				is_hidden: module.isHidden ? 1 : 0,
				reassign_conflicting_ids: module.reassignConflictingIds ? 1 : 0
			}).then((response) => {

				if (!response.ok) {
					module.showError(module.readError(response));
					return;
				}

				module.renderReview(response.data);

			});

		},

		startImport: function() {

			const review = cbj('.view-adminproducttransfer .cb-pt-step-review');

			const acknowledged = cbj('.view-adminproducttransfer .cb-pt-ack:checked').map(function() {
				return cbj(this).val();
			}).get();

			module.clearError();
			cbj('.view-adminproducttransfer .trigger-pt-start').prop('disabled', true).addClass('disabled');

			server.request(CONTROLLER, 'startImport', {
				upload_token: review.data('uploadToken'),
				package_name: review.data('packageName'),
				mode: review.data('mode'),
				acknowledged: acknowledged,
				is_hidden: module.isHidden ? 1 : 0,
				reassign_conflicting_ids: module.reassignConflictingIds ? 1 : 0
			}).then(
				(response) => {
					if (!response.ok) {
						module.showError(module.readError(response));
						cbj('.view-adminproducttransfer .trigger-pt-start').prop('disabled', false).removeClass('disabled');
						return;
					}
					module.runImport(response.data);
				},
				() => {
					module.showError('The import could not be started.');
					cbj('.view-adminproducttransfer .trigger-pt-start').prop('disabled', false).removeClass('disabled');
				}
			);

		},

		/**
		 * Advances the job one product per request until it reports itself finished.
		 */
		runImport: function(status) {

			cbj('.view-adminproducttransfer .cb-pt-step-review').attr('hidden', true);
			cbj('.view-adminproducttransfer .cb-pt-step-progress').removeAttr('hidden');

			const token = status.token;
			const total = status.total;

			module.importCompleted = false;
			module.setProgressRunning(true);
			module.paint(0, total, '');
			cbj('.view-adminproducttransfer .cb-pt-steps').empty();

			poller.run({

				step: function() {
					return server.request(CONTROLLER, 'importNext', {token: token});
				},

				readState: function(response) {

					if (!response.ok) {
						return {doneCount: 0, total: total, finished: false, error: module.readError(response)};
					}

					const payload = response.data || {};

					module.paintResults(payload.results || [], payload.isHidden === true);

					return {
						doneCount: payload.done || 0,
						total: payload.total || total,
						label: payload.next ? 'importing product ' + payload.next : '',
						finished: payload.finished === true,
						error: payload.failed ? payload.error : null
					};

				},

				onProgress: function(state) {
					module.paint(state.doneCount, state.total, state.label);
				},

				onDone: function(state) {
					module.setProgressRunning(false);
					module.importCompleted = true;
					module.paint(state.total, state.total, '');
					cbj('.view-adminproducttransfer .cb-pt-progress-text')
						.text(state.total + ' of ' + state.total + ' products imported.');
				},

				onError: function(message) {
					// Stops the motion too: a bar still marching along under an error message reads as
					// "carrying on regardless", and the Close button has to come back either way.
					module.setProgressRunning(false);
					module.showError(message);
				}

			});

		},

		paint: function(done, total, label) {

			const percent = total > 0 ? Math.round((done / total) * 100) : 0;

			cbj('.view-adminproducttransfer .cb-pt-progress-bar').css('width', percent + '%').text(percent + '%');

			const text = done + ' / ' + total + ' products';
			cbj('.view-adminproducttransfer .cb-pt-progress-text').text(label ? (text + ' — ' + label) : text);

		},

		/**
		 * Re-rendered from the server's list each poll rather than appended to, so a retried step
		 * cannot list the same product twice.
		 */
		paintResults: function(results, isHidden) {

			const list = cbj('.view-adminproducttransfer .cb-pt-steps').empty();

			results.forEach((result) => {

				let line = result.label + ' → product ' + result.productId;

				const pruned = result.pruned || {};
				const prunedCount = (pruned.pages || []).length + (pruned.questions || []).length + (pruned.answers || []).length;

				if (prunedCount > 0) {
					line += ' (' + prunedCount + ' record(s) removed)';
				}

				const item = cbj('<li>', {'class': 'cb-pt-step-done'}).text(line);

				// No tax class came with the product: the store's default one, or the warning that the site has none
				if (result.taxNote) {
					item.append(cbj('<div>', {'class': `small cb-pt-step-tax ${result.taxState === 'none' ? 'text-danger' : 'text-body-secondary'}`, 'data-tax-state': result.taxState ?? ''}).text(result.taxNote));
				}

				if (isHidden) {
					item.append(' ', cbj('<button>', {'type': 'button', 'class': 'btn btn-sm btn-outline-secondary trigger-pt-open-builder', 'data-product-id': result.productId}).text(list.data('text-open-builder')));
				}

				list.append(item);

			});

		}

	};

	return module;

});
