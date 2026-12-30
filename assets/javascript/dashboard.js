/**
 * @module configbox/dashboard
 */
import cbj from 'cbj';
import server from 'configbox/server';

/** Whether the queue's handlers are bound (they are delegated: once is enough) */
let queueBound = false;
/**
 * @exports configbox/dashboard
 */
const module = {

	initDashboard: function() {

		// Update news and software update check
		module.addDashboardInfo();

		// The browser put the page back as it was left (Back button): what was done in between shows after a reload.
		window.addEventListener('pageshow', (event) => {
			if (event.persisted && document.querySelector('.view-admindashboard [data-cbr-panel]')) {
				window.location.reload();
			}
		});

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

		// The notice about the new permissions, once read, is gone for everybody
		cbj(document).on('click', '.view-admindashboard [data-cb-permissions-notice-read]', async (event) => {
			const button = event.currentTarget;
			button.disabled = true;
			const answer = await server.request('adminpermissions', 'markNoticeRead', {});
			button.disabled = false;
			if (answer.ok) {
				button.closest('[data-cb-permissions-notice]').remove();
			}
		});

		module.initSetupChecks();

		module.initQueue();

	},

	/**
	 * "Waiting for you" (part queue), the assistant's box (part ask) and the folded figures - delegated, bound once,
	 * so they work on a full page load and after the view is injected again.
	 *
	 * Event: cbx:dashboard-queue-filter (detail: {tab}) bubbles from .cb-dash-queue after a tab was chosen.
	 */
	initQueue: function() {

		if (queueBound) {
			return;
		}
		queueBound = true;

		// A row with a detail opens and closes.
		document.addEventListener('click', (event) => {
			const toggle = event.target.closest('.view-admindashboard .cb-dash-queue-toggle');
			if (!toggle) {
				return;
			}
			const detail = document.getElementById(toggle.getAttribute('aria-controls'));
			const open = toggle.getAttribute('aria-expanded') !== 'true';
			toggle.setAttribute('aria-expanded', open ? 'true' : 'false');
			toggle.closest('.cb-dash-queue-item')?.classList.toggle('is-open', open);
			if (detail) {
				detail.hidden = !open;
			}
		});

		// The tabs: only the rows of one tab; a group with none left disappears.
		document.addEventListener('click', (event) => {
			const tab = event.target.closest('.view-admindashboard .cb-dash-queue-tab');
			if (!tab) {
				return;
			}
			const queue = tab.closest('.cb-dash-queue');
			const key = tab.dataset.tab;
			queue.querySelectorAll('.cb-dash-queue-tab').forEach((other) => {
				other.setAttribute('aria-pressed', (other === tab) ? 'true' : 'false');
			});
			queue.querySelectorAll('.cb-dash-queue-item').forEach((item) => {
				item.hidden = (key !== 'all' && item.dataset.tab !== key);
			});
			queue.querySelectorAll('.cb-dash-queue-group').forEach((group) => {
				const shown = group.querySelectorAll('.cb-dash-queue-item:not([hidden])').length;
				group.hidden = (shown === 0);
				const count = group.querySelector('.cb-dash-queue-group-count');
				if (count) {
					count.textContent = String(shown);
				}
			});
			queue.dispatchEvent(new CustomEvent('cbx:dashboard-queue-filter', {bubbles: true, detail: {tab: key}}));
		});

		// The assistant's box: the question goes to the assistant's panel and is answered there.
		document.addEventListener('submit', (event) => {
			const form = event.target.closest('.view-admindashboard .cb-dash-ask');
			if (!form) {
				return;
			}
			event.preventDefault();
			const input = form.querySelector('.cb-dash-ask-input');
			if (module.askAssistant(input.value)) {
				input.value = '';
			}
		});

		document.addEventListener('click', (event) => {
			const suggestion = event.target.closest('.view-admindashboard .cb-dash-ask-suggestion');
			if (suggestion) {
				module.askAssistant(suggestion.dataset.ask || '');
			}
		});

		// "All figures" beside the queue opens the folded Commerce panel.
		document.addEventListener('click', (event) => {
			const link = event.target.closest('.view-admindashboard .cb-dash-open-allfigures');
			const target = document.getElementById('cb-dash-allfigures');
			if (link && target) {
				event.preventDefault();
				target.open = true;
				target.scrollIntoView({behavior: window.matchMedia('(prefers-reduced-motion: reduce)').matches ? 'auto' : 'smooth', block: 'start'});
			}
		});

	},

	/**
	 * Sends a question to the back-office assistant (its panel opens and answers).
	 * @param {string} text
	 * @returns {boolean} Whether there was a question to send
	 */
	askAssistant: function(text) {
		const question = String(text || '').trim();
		if (question === '') {
			return false;
		}
		cbrequire(['configbox/adminassistant'], (assistant) => {
			assistant.setHistoryOpen?.(false);
			assistant.setOpen(true, true);
			assistant.send(question);
		});
		return true;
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

		const parameters = {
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

export default module;
