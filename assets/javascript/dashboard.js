/**
 * @module configbox/dashboard
 */
define(['cbj', 'configbox/server'], function(cbj, server) {
	"use strict";
	/**
	 * @exports configbox/dashboard
	 */
	var module = {

		initDashboard: function() {

			// Update news and software update check
			module.addDashboardInfo();

			// Clicks on accordion toggles (in critical issues, health checks etc) toggle detail content
			cbj(document).on('click', '.view-admindashboard .cb-dash-toggle .cb-dash-toggle-handle', function() {
				cbj(this).closest('.cb-dash-toggle').find('.cb-dash-toggle-content').toggle();
				const opened = cbj(this).toggleClass('opened').hasClass('opened');
				cbj(this).find('.cb-dash-toggle-button').attr('aria-expanded', opened ? 'true' : 'false');
			});

			// Health check has a warning that can be permanently ignored, this does the click event on 'ignore'
			cbj(document).on('click', '.view-admindashboard .trigger-remove-file-structure-warning', function() {
				server.request('admindashboard', 'removeFileStructureWarning', {});
				cbj(this).closest('.cb-dash-issue').remove();
			});

			module.initSetupChecks();

		},

		/**
		 * The Store setup card: Show/Hide ignored, Ignore / Show it again, and the one-click fixes.
		 * A change re-renders the dashboard, so counts and the remaining items are the server's.
		 */
		initSetupChecks: function() {

			cbj(document).on('click', '.view-admindashboard .cb-dash-setup-toggle-ignored', function() {
				const card = cbj(this).closest('.cb-dash-setup');
				const showing = !card.hasClass('cb-dash-setup--show-ignored');
				card.toggleClass('cb-dash-setup--show-ignored', showing);
				cbj(this).text(card.data(showing ? 'text-hide-ignored' : 'text-show-ignored')).attr('aria-expanded', showing ? 'true' : 'false');
			});

			cbj(document).on('click', '.view-admindashboard .cb-dash-setup-ignore', async function() {
				const button = cbj(this);
				const item = button.closest('.cb-dash-setup-item');
				button.prop('disabled', true);
				const response = await server.request('admindashboard', 'ignoreSetupCheck', {
					key: item.data('setup-check'),
					ignored: String(button.data('ignored')),
					cb_form_token: item.closest('.cb-dash-setup').data('form-token')
				});
				module.afterSetupAction(item, button, response);
			});

			cbj(document).on('click', '.view-admindashboard .cb-dash-setup-fix', async function() {
				const button = cbj(this);
				const item = button.closest('.cb-dash-setup-item');
				if (button.hasClass('is-busy')) {
					return;
				}
				button.addClass('is-busy').prop('disabled', true);
				item.find('.cb-dash-setup-error').text('');
				const response = await server.request('admindashboard', button.data('task'), {
					cb_form_token: item.closest('.cb-dash-setup').data('form-token')
				});
				module.afterSetupAction(item, button, response);
			});

		},

		/**
		 * @param {jQuery} item
		 * @param {jQuery} button
		 * @param {CbResponse} response
		 */
		afterSetupAction: function(item, button, response) {
			if (response?.ok) {
				window.location.reload();
				return;
			}
			button.removeClass('is-busy').prop('disabled', false);
			const errors = response?.errors ?? [];
			item.find('.cb-dash-setup-error').text(errors.length ? errors.join(' ') : item.closest('.cb-dash-setup').data('text-failed'));
		},

		addDashboardInfo : function() {

			var parameters = {
				'platform': server.config.platformName,
				'lang': server.config.languageCode,
				'version': cbj('.kenedo-view.view-admindashboard').data('configbox-version')
			};

			cbj.ajax({
				url: cbj('.kenedo-view.view-admindashboard').data('endpoint-url-dashboard-info'),
				dataType: 'jsonp',
				crossDomain: true,
				data: parameters,
				success: function(data){
					module.injectDataDashboardInfo(data);
				},
				error: function() {
					const news = cbj('.view-admindashboard .cb-dash-news');
					news.find('.cb-dash-news-target').text(news.data('text-failed') || 'The news cannot be loaded right now.');
				}

			});

		},

		/**
		 * Shows the newest `count` news items and puts the rest behind a "Show older news" button. The
		 * news is remote HTML: anything that is not a .kenedo-news-item list is left as it came.
		 * @param {number} count
		 */
		capNews: function(count) {
			const card = cbj('.view-admindashboard .cb-dash-news');
			const items = card.find('.cb-dash-news-target > .kenedo-news-item');
			if (items.length <= count) {
				return;
			}
			items.slice(count).addClass('cb-dash-news-older');
			card.addClass('cb-dash-news--capped');
			const button = cbj('<button type="button" class="cb-dash-news-more"></button>').text(card.data('text-more'));
			button.on('click', function() {
				const capped = !card.hasClass('cb-dash-news--capped');
				card.toggleClass('cb-dash-news--capped', capped);
				button.text(card.data(capped ? 'text-more' : 'text-less'));
			});
			card.append(button);
		},

		/**
		 * Inserts json-derived data into the dashboard
		 * @param {JsonResponses.dashboardData} data
		 */
		injectDataDashboardInfo: function(data) {
			cbj('.view-admindashboard .cb-dash-news .cb-dash-news-target').html(data.news);
			cbj('.view-admindashboard .cb-dash-news').css('visibility','visible');
			module.capNews(5);

			cbj('.cb-dash-update-checking').hide();

			if (data.softwareUpdate.url) {
				cbj('.cb-dash-update-link').attr('href',data.softwareUpdate.url);
			}

			if (data.softwareUpdate.patchLevel) {
				cbj('.cb-dash-version-patchlevel').text(data.softwareUpdate.patchLevel);
				cbj('.cb-dash-update-patchlevel').show();
			}

			if (data.softwareUpdate.major) {
				cbj('.cb-dash-version-major').text(data.softwareUpdate.major);
				cbj('.cb-dash-update-major').show();
			}

			if (!data.softwareUpdate.major && !data.softwareUpdate.patchLevel) {
				cbj('.cb-dash-update-none').show();
			}

		}

	};

	return module;

});
