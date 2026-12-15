/**
 * @module configbox/charsetfixer
 *
 * Drives the "Database Character Set" admin page: on the run button it converts the ConfigBox tables
 * to the target collation one request at a time (each request = one table, well under the 60s CDN
 * timeout) and shows a progress bar + "N / M tables done" text, using the reusable configbox/poller.
 */
define(['cbj', 'configbox/server', 'configbox/poller'], function(cbj, server, poller) {
	"use strict";

	var module = {

		init: function() {

			cbj(document).off('click.charsetfixer').on('click.charsetfixer', '.view-admincharsetfixer .trigger-charset-run', function() {
				module.run(cbj(this));
			});

		},

		run: function(button) {

			var root = button.closest('.kenedo-view').find('.cb-charset-fixer');
			var total = parseInt(root.attr('data-total'), 10) || 0;

			if (total === 0) {
				return;
			}

			var progress = root.find('.cb-charset-progress');
			var bar = root.find('.cb-charset-progress-bar');
			var text = root.find('.cb-charset-progress-text');
			var errorBox = root.find('.cb-charset-error');

			button.prop('disabled', true).addClass('disabled');
			errorBox.attr('hidden', true).text('');
			progress.removeAttr('hidden');

			function paint(doneCount, label) {
				var pct = Math.round((doneCount / total) * 100);
				bar.css('width', pct + '%').text(pct + '%');
				var msg = doneCount + ' / ' + total + ' tables done';
				text.text(label ? (msg + ' — ' + label) : msg);
			}

			paint(0, '');

			poller.run({

				step: function() {
					return server.request('admincharsetfixer', 'convertNext', {});
				},

				readState: function(response) {
					// The endpoint answers in the standard envelope now: progress lives under `data`, and
					// a failure is a status rather than an `error` field.
					var payload = response.data || {};
					// Client owns the initial total; derive done from the server's remaining count so
					// it stays correct across any timeout/retry.
					var remaining = (typeof payload.remaining === 'number') ? payload.remaining : total;
					return {
						doneCount: total - remaining,
						total: total,
						label: payload.converted ? ('converted ' + payload.converted) : '',
						finished: payload.done === true,
						error: response.ok ? null : (response.errors[0] || 'The conversion failed.')
					};
				},

				onProgress: function(state) {
					paint(state.doneCount, state.label);
					// Tick the converted table off the list
					if (state.label) {
						var name = state.label.replace(/^converted /, '');
						root.find('.cb-charset-list-item[data-table="' + name + '"]').addClass('cb-charset-list-item--done');
					}
				},

				onDone: function() {
					paint(total, '');
					progress.attr('hidden', true);
					root.find('.cb-charset-alldone').removeAttr('hidden');
					// The intro count, the run button and the to-convert list no longer apply
					root.find('.cb-charset-intro').attr('hidden', true);
					button.closest('.cb-task-buttons').attr('hidden', true);
					root.find('.cb-charset-list-heading, .cb-charset-list').attr('hidden', true);
				},

				onError: function(message) {
					button.prop('disabled', false).removeClass('disabled');
					errorBox.text(message).removeAttr('hidden');
				}

			});

		}

	};

	return module;

});
