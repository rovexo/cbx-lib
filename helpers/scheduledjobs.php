<?php
defined('CB_VALID_ENTRY') or die();

/**
 * The jobs a store's server is meant to run on a schedule: which there are, whether each matters on
 * this site, when each last ran, and what the back office says about it.
 *
 * Nobody can look into a server's crontab from PHP, so "is the job set up" is answered from the
 * other end: every run of a job's work writes a record, and a job that matters but has no recent
 * record of a SCHEDULED run is reported as missing - on the screen of the feature it serves
 * (renderNotice()) and in the dashboard's health list (getJobsNeedingAttention()).
 *
 * THE REGISTRY is getJobs(). To add a job: add its entry there, call recordStart()/recordFinish()
 * around its work in SHARED code (not in a platform's console wrapper - WordPress and Magento have
 * their own wrappers and would miss it), add its texts, a section with the job's name as the
 * heading in docs/admin-guide/getting-started/schedule-the-recurring-scripts.md, and a case in
 * run().
 *
 * WHAT COUNTS AS SCHEDULED: any trigger except `manual` (a button in the back office, an agent's
 * call) and `maintenance` (the in-request cleanup, ConfigboxModelCleanup - it runs some of the
 * same work every few hours, but only while people visit the site, which is the fallback and not
 * the schedule). `console` is a platform's CLI command, `wp-cron` is WordPress's own scheduler; a
 * platform may pass any other name and it counts as scheduled.
 *
 * WHERE THE RUNS ARE KEPT: system vars (ConfigboxSystemVars, table #__configbox_system_vars), two
 * per job, each a small JSON object:
 *
 *   scheduled_job_<key>_scheduled     the last scheduled run
 *   scheduled_job_<key>_unscheduled   the last manual or maintenance run
 *
 *   {"started_at": 1797059354, "finished_at": 1797059391, "status": "done", "trigger": "console",
 *    ... whatever the job reports about its outcome}
 *
 * The conversation review keeps the two keys it had before this class existed
 * (chat_analysis_last_run_schedule / _manual), so its history carries over. Times are unix
 * timestamps; status is `running` between start and finish. Read one with
 * `configbox:sysvar:get <key>`.
 *
 * A PLATFORM'S OWN SCHEDULER (WP-Cron) calls run($jobKey, 'wp-cron') per job, or runDue('wp-cron')
 * on one frequent tick for all of them.
 */
class ConfigboxScheduledJobsHelper {

	const JOB_CHAT_ANALYSIS = 'chat_analysis';
	const JOB_VENDOR_RELAY = 'vendor_relay';
	const JOB_MATERIALS_SYNC = 'materials_sync';
	const JOB_WEBHOOKS_DELIVER = 'webhooks_deliver';
	const JOB_PAYMENTS_POLL = 'payments_poll';
	const JOB_LICENCE_REFRESH = 'licence_refresh';
	const JOB_RECOMMENDATION_REMINDERS = 'recommendation_reminders';
	const JOB_VAT_ID_RECHECK = 'vat_id_recheck';
	const JOB_TRACKING_SEND = 'tracking_send';
	const JOB_CONFIGURATION_LINKS_PRUNE = 'configuration_links_prune';

	/** A platform's console command - what a crontab line runs. */
	const TRIGGER_CONSOLE = 'console';

	/** WordPress's own scheduler. */
	const TRIGGER_WP_CRON = 'wp-cron';

	/** Magento's own scheduler (the module's every-minute cron job). */
	const TRIGGER_MAGENTO_CRON = 'magento-cron';

	/** The in-request cleanup. Not a schedule: it only runs while people visit the site. */
	const TRIGGER_MAINTENANCE = 'maintenance';

	/** Somebody asked for the run: a button in the back office, an agent over the API. */
	const TRIGGER_MANUAL = 'manual';

	const SYSVAR_PREFIX = 'scheduled_job_';

	/** The guide article on scheduling the jobs, relative to docs/admin-guide. */
	const HELP_ARTICLE = 'getting-started/schedule-the-recurring-scripts.md';

	/** A run that started this long ago and never finished was killed, not still running. */
	const RUNNING_FOR_AT_MOST = 1800;

	/**
	 * The schedulable jobs. Per job:
	 *
	 *   command      the console command without the platform's prefix (Joomla and Magento:
	 *                configbox:<command>; WordPress: wp configbox <command with dashes>)
	 *   interval     seconds between runs the guide recommends
	 *   staleAfter   seconds without a scheduled run from which the job counts as stopped
	 *   helpAnchor   the heading of the job's section in the guide article
	 *   coveredBy    another job whose runs do this job's work too (optional)
	 *   fallback     true when the in-request cleanup does the same work, only less often
	 *   sysvars      the two record keys, where they differ from the default (optional)
	 *
	 * The texts are in getJobTexts(), the conditions in isNeeded(), the work in run().
	 *
	 * @return array[] keyed by job key
	 */
	public static function getJobs() {

		return array(

			self::JOB_CHAT_ANALYSIS => array(
				'command'    => 'chatadvisor:analyze',
				'interval'   => 3600,
				'staleAfter' => 86400,
				'helpAnchor' => 'review-of-the-assistant-conversations',
				'fallback'   => false,
				'sysvars'    => array('scheduled' => 'chat_analysis_last_run_schedule', 'unscheduled' => 'chat_analysis_last_run_manual'),
			),

			self::JOB_VENDOR_RELAY => array(
				'command'    => 'chatadvisor:relay',
				'interval'   => 3600,
				'staleAfter' => 86400,
				'helpAnchor' => 'sending-recommendations-to-the-software-vendor',
				'coveredBy'  => self::JOB_CHAT_ANALYSIS,
				'fallback'   => false,
			),

			self::JOB_MATERIALS_SYNC => array(
				'command'    => 'materials:sync',
				'interval'   => 3600,
				'staleAfter' => 86400,
				'helpAnchor' => 'import-from-the-part-sources',
				'fallback'   => true,
			),

			self::JOB_WEBHOOKS_DELIVER => array(
				'command'    => 'webhooks:deliver',
				'interval'   => 60,
				'staleAfter' => 10800,
				'helpAnchor' => 'webhook-delivery',
				'fallback'   => true,
			),

			self::JOB_PAYMENTS_POLL => array(
				'command'    => 'payments:poll',
				'interval'   => 900,
				'staleAfter' => 21600,
				'helpAnchor' => 'check-on-open-payments',
				'fallback'   => false,
			),

			// The day's licence check (ConfigboxLicense). Requests do it after their response where
			// PHP-FPM lets them; this line is what a site without PHP-FPM needs (isNeeded()).
			self::JOB_LICENCE_REFRESH => array(
				'command'    => 'licence:refresh',
				'interval'   => 3600,
				'staleAfter' => 172800,
				'helpAnchor' => 'licence-check',
				'fallback'   => true,
			),

			// Checked every hour, sent once a day: sendReminders() remembers the day per item and for
			// the digest, so an hourly run e-mails nobody twice - and the reminders go out early in
			// the day rather than whenever a daily run happens to fall.
			self::JOB_RECOMMENDATION_REMINDERS => array(
				'command'    => 'recommendations:remind',
				'interval'   => 3600,
				'staleAfter' => 172800,
				'helpAnchor' => 'reminders-about-recommendations',
				'fallback'   => false,
			),

			// VAT IDs VIES did not answer for when a quote or an order was made (ConfigboxVatIdValidation)
			self::JOB_VAT_ID_RECHECK => array(
				'command'    => 'vatids:recheck',
				'interval'   => 3600,
				'staleAfter' => 86400,
				'helpAnchor' => 'check-of-vat-ids-again',
				'fallback'   => true,
			),

			// Events the server reports to Google Analytics (ConfigboxTracking); Google takes none older than 72 hours
			self::JOB_TRACKING_SEND => array(
				'command'    => 'tracking:send',
				'interval'   => 300,
				'staleAfter' => 21600,
				'helpAnchor' => 'conversion-events',
				'fallback'   => true,
			),

			// Short links to a configuration whose time is up let go of their selections, which frees their files for the
			// upload sweep; a year later their rows go (ConfigboxConfigurationLinks::prune()). Base licence.
			self::JOB_CONFIGURATION_LINKS_PRUNE => array(
				'command'    => 'configurationlinks:prune',
				'interval'   => 3600,
				'staleAfter' => 86400,
				'helpAnchor' => 'expired-short-links',
				'fallback'   => true,
			),

		);

	}

	/**
	 * @param string $jobKey
	 * @return array|null
	 */
	public static function getJob($jobKey) {
		$jobs = self::getJobs();
		return isset($jobs[$jobKey]) ? $jobs[$jobKey] : null;
	}

	/**
	 * What the back office says about a job, in the admin's words.
	 *
	 * @param string $jobKey
	 * @return string[] name (what the job is), missing (what does not happen on a schedule),
	 *                  without (what happens instead until the job is set up)
	 */
	public static function getJobTexts($jobKey) {

		$hours = self::getMaintenanceIntervalHours();

		switch ($jobKey) {

			case self::JOB_CHAT_ANALYSIS:
				return array(
					'name'    => KText::_('SCHEDULED_JOB_CHAT_ANALYSIS_NAME', 'Review of the assistant conversations'),
					'missing' => KText::_('SCHEDULED_JOB_CHAT_ANALYSIS_MISSING', 'The conversations with the AI assistant are not being reviewed on a schedule.'),
					'without' => KText::_('SCHEDULED_JOB_CHAT_ANALYSIS_WITHOUT', 'Until it is set up, conversations are only analysed when you do it by hand, and old conversations are not deleted.'),
				);

			case self::JOB_VENDOR_RELAY:
				return array(
					'name'    => KText::_('SCHEDULED_JOB_VENDOR_RELAY_NAME', 'Sending recommendations to the software vendor'),
					'missing' => KText::_('SCHEDULED_JOB_VENDOR_RELAY_MISSING', 'Recommendations are not being sent to the software vendor on a schedule.'),
					'without' => KText::_('SCHEDULED_JOB_VENDOR_RELAY_WITHOUT', 'They are sent at the end of the review of the assistant conversations, so setting up that job takes care of this one too. Until then they only go out when someone presses Read them now on Conversations.'),
				);

			case self::JOB_MATERIALS_SYNC:
				return array(
					'name'    => KText::_('SCHEDULED_JOB_MATERIALS_SYNC_NAME', 'Import from the part sources'),
					'missing' => KText::_('SCHEDULED_JOB_MATERIALS_SYNC_MISSING', 'The part sources are not being imported on a schedule.'),
					'without' => sprintf(KText::_('SCHEDULED_JOB_MATERIALS_SYNC_WITHOUT', 'Until it is set up, parts are only imported during the routine cleanup - about every %s hours, and only while people visit the site - or when you import a source by hand.'), $hours),
				);

			case self::JOB_WEBHOOKS_DELIVER:
				return array(
					'name'    => KText::_('SCHEDULED_JOB_WEBHOOKS_DELIVER_NAME', 'Webhook delivery'),
					'missing' => KText::_('SCHEDULED_JOB_WEBHOOKS_DELIVER_MISSING', 'Waiting webhooks are not being sent on a schedule.'),
					'without' => sprintf(KText::_('SCHEDULED_JOB_WEBHOOKS_DELIVER_WITHOUT', 'Until it is set up, queued webhooks and new attempts after a failed delivery only go out during the routine cleanup - about every %s hours, and only while people visit the site. The first attempt of a webhook set to At once is not affected.'), $hours),
				);

			case self::JOB_RECOMMENDATION_REMINDERS:
				return array(
					'name'    => KText::_('SCHEDULED_JOB_RECOMMENDATION_REMINDERS_NAME', 'Reminders about recommendations'),
					'missing' => KText::_('SCHEDULED_JOB_RECOMMENDATION_REMINDERS_MISSING', 'The daily reminders about recommendations are not being sent on a schedule.'),
					'without' => KText::_('SCHEDULED_JOB_RECOMMENDATION_REMINDERS_WITHOUT', 'Until it is set up, nobody hears about recommendations past their deadline, and the daily list of new ones is not sent - unless the review of the assistant conversations runs, which sends them too.'),
				);

			case self::JOB_PAYMENTS_POLL:
				return array(
					'name'    => KText::_('SCHEDULED_JOB_PAYMENTS_POLL_NAME', 'Check on open payments'),
					'missing' => KText::_('SCHEDULED_JOB_PAYMENTS_POLL_MISSING', 'Open payments are not being checked on a schedule.'),
					'without' => KText::_('SCHEDULED_JOB_PAYMENTS_POLL_WITHOUT', 'Until it is set up, a payment whose confirmation never reached the store stays open - and its order unpaid - until someone settles it by hand in the payments list.'),
				);

			case self::JOB_VAT_ID_RECHECK:
				return array(
					'name'    => KText::_('SCHEDULED_JOB_VAT_ID_RECHECK_NAME', 'Check of VAT IDs again'),
					'missing' => KText::_('SCHEDULED_JOB_VAT_ID_RECHECK_MISSING', 'VAT IDs that the EU\'s VIES service did not answer for are not checked again on a schedule.'),
					'without' => sprintf(KText::_('SCHEDULED_JOB_VAT_ID_RECHECK_WITHOUT', 'Until it is set up, they are checked again only during the routine cleanup - about every %s hours, and only while people visit the site - or when you press Check the VAT ID again on an order.'), $hours),
				);

			case self::JOB_TRACKING_SEND:
				return array(
					'name'    => KText::_('SCHEDULED_JOB_TRACKING_SEND_NAME', 'Conversion events'),
					'missing' => KText::_('SCHEDULED_JOB_TRACKING_SEND_MISSING', 'Conversion events are not being sent to Google Analytics on a schedule.'),
					'without' => sprintf(KText::_('SCHEDULED_JOB_TRACKING_SEND_WITHOUT', 'Until it is set up, they are sent only during the routine cleanup - about every %s hours, and only while people visit the site. Google refuses events older than 72 hours.'), $hours),
				);

			case self::JOB_CONFIGURATION_LINKS_PRUNE:
				return array(
					'name'    => KText::_('SCHEDULED_JOB_CONFIGURATION_LINKS_PRUNE_NAME', 'Expired short links'),
					'missing' => KText::_('SCHEDULED_JOB_CONFIGURATION_LINKS_PRUNE_MISSING', 'Expired short links to configurations are not being tidied up on a schedule.'),
					'without' => sprintf(KText::_('SCHEDULED_JOB_CONFIGURATION_LINKS_PRUNE_WITHOUT', 'Until it is set up, they are tidied up only during the routine cleanup - about every %s hours, and only while people visit the site. Until then an expired short link keeps its configuration and uploaded files, although it no longer opens them.'), $hours),
				);

			case self::JOB_LICENCE_REFRESH:
				return array(
					'name'    => KText::_('SCHEDULED_JOB_LICENCE_REFRESH_NAME', 'Licence check'),
					'missing' => KText::_('SCHEDULED_JOB_LICENCE_REFRESH_MISSING', 'The licence is not being checked on a schedule.'),
					'without' => KText::_('SCHEDULED_JOB_LICENCE_REFRESH_WITHOUT', 'Until it is set up, the licence is checked only while somebody works in the back office. If nobody does for three days, the add-ons pause until the next check. The shop itself keeps running.'),
				);

		}

		return array('name' => (string) $jobKey, 'missing' => '', 'without' => '');

	}

	/**
	 * Whether the job matters on this site at all. A job nobody needs is never reported.
	 *
	 * @param string $jobKey
	 * @return bool
	 */
	public static function isNeeded($jobKey) {

		try {

			$db = KenedoPlatform::getDb();

			switch ($jobKey) {

				// Either surface being live is enough: a store running only the product finder
				// still has conversations to review.
				// Without the `ai` add-on the run only enforces the retention (spec §5): still needed
				// while there are conversations to delete on time.
				case self::JOB_CHAT_ANALYSIS:
					if (!ConfigboxLicense::has(ConfigboxLicense::ADDON_AI)) {
						$db->setQuery("SELECT COUNT(*) FROM `#__configbox_chat_conversations`");
						return ((int) $db->loadResult() > 0);
					}
					return (ConfigboxChatAdvisorHelper::isConfigured('configurator') || ConfigboxChatAdvisorHelper::isConfigured('productlist'));

				case self::JOB_VENDOR_RELAY:
					return (self::isNeeded(self::JOB_CHAT_ANALYSIS) && ConfigboxChatVendorRelayHelper::isEnabled());

				// An active source that is fetched from. A pushed source is filled from outside.
				case self::JOB_MATERIALS_SYNC:
					if (!ConfigboxLicense::has(ConfigboxLicense::ADDON_BOM)) {
						return false;
					}
					$db->setQuery("SELECT `source_key` FROM `#__configbox_part_sources` WHERE `is_active` = 1");
					foreach ($db->loadResultList() ?: array() as $sourceKey) {
						if (ConfigboxPartSourceRegistry::hasSource((string) $sourceKey) == false || ConfigboxPartSourceRegistry::getSource((string) $sourceKey)->isPushed() == false) {
							return true;
						}
					}
					return false;

				// Any active webhook: a queued one waits for the pass, and one sent at once needs
				// the pass for its retries.
				case self::JOB_WEBHOOKS_DELIVER:
					// Without `ai` no event is queued any more; what was queued while licensed still goes out.
					if (!ConfigboxLicense::has(ConfigboxLicense::ADDON_AI)) {
						return ConfigboxWebhookHelper::countQueuedDeliveries() > 0;
					}
					$db->setQuery("SELECT COUNT(*) FROM `#__configbox_webhooks` WHERE `is_active` = 1");
					return ((int) $db->loadResult() > 0);

				// Only where requests cannot check after their response (no PHP-FPM) - see ConfigboxLicense.
				case self::JOB_LICENCE_REFRESH:
					return (ConfigboxLicense::getServerUrl() !== '' && !function_exists('fastcgi_finish_request'));

				// Recommendations somebody works on: their deadlines and the new ones are what the
				// reminders are about - with or without the AI assistant switched on.
				case self::JOB_RECOMMENDATION_REMINDERS:
					// The recommendations are the `ai` add-on (conversation insights): without it their
					// screens are hidden, so nobody is reminded of them.
					if (!ConfigboxLicense::has(ConfigboxLicense::ADDON_AI)) {
						return false;
					}
					$db->setPreparedQuery("SELECT COUNT(*) FROM `#__configbox_chat_recommendations` WHERE `status` IN (:statuses)", array('statuses' => ConfigboxRecommendationWorkflow::ACTIVE_STATUSES));
					return ((int) $db->loadResult() > 0);

				// Quotes or orders whose VAT ID check got no answer, under the EU rules
				case self::JOB_TRACKING_SEND:
					return ConfigboxTracking::isEnabled() && ConfigboxTracking::getGa4Sender() === 'server';

				case self::JOB_VAT_ID_RECHECK:
					if (!ConfigboxTaxTreatment::storeAppliesEuRules()) {
						return false;
					}
					return count(ConfigboxVatIdValidation::getPendingDocuments(gmdate('Y-m-d H:i:s', time() - ConfigboxVatIdValidation::RECHECK_DAYS * 86400))) > 0;

				// Short links in use: a working one expires some day, an expired one is removed a year later.
				// Links made before short links were switched off still expire, so the setting does not count.
				case self::JOB_CONFIGURATION_LINKS_PRUNE:
					if (ConfigboxUpdateHelper::tableExists('#__configbox_configuration_links') == false) {
						return false;
					}
					$db->setQuery("SELECT COUNT(*) FROM (SELECT 1 FROM `#__configbox_configuration_links` LIMIT 1) AS `l`");
					return ((int) $db->loadResult() > 0);

				// A published payment method on a provider that can be asked about a payment.
				// Or a method of the Commerce checkout whose provider says a payment can be complete without the store
				// hearing of it (needsScheduledCheck(): PayPal's card fields).
				case self::JOB_PAYMENTS_POLL:
					$db->setQuery("SELECT DISTINCT `provider` FROM `#__configbox_payment_methods` WHERE `published` = '1' AND `provider` != ''");
					foreach ($db->loadResultList() ?: array() as $providerKey) {
						if (ConfigboxPaymentRegistry::hasProvider((string) $providerKey) && ConfigboxPaymentRegistry::getProvider((string) $providerKey)->supportsPolling()) {
							return true;
						}
					}
					$db->setQuery("SELECT * FROM `#__cbx_payment_provider` WHERE `published` = 1");
					foreach ($db->loadObjectList() ?: array() as $row) {
						$provider = Commerce2PaymentProviderRegistry::getProvider((string) $row->provider_key);
						if ($provider && method_exists($provider, 'needsScheduledCheck') && $provider->needsScheduledCheck(Commerce2PaymentService::settingsOf($row))) {
							return true;
						}
					}
					return false;

			}

		}
		catch (Throwable $e) {
			// A table that is not there yet (an update in between) is "not needed", not an error page.
			KLog::log('Scheduled jobs: could not tell whether "'.$jobKey.'" is needed: '.$e->getMessage(), 'error');
		}

		return false;

	}

	/**
	 * @return string what kind of run this request makes when the caller does not say
	 */
	public static function getDefaultTrigger() {
		return (PHP_SAPI === 'cli') ? self::TRIGGER_CONSOLE : self::TRIGGER_MANUAL;
	}

	/**
	 * @param string $trigger
	 * @return bool
	 */
	public static function isScheduledTrigger($trigger) {
		return in_array((string) $trigger, array(self::TRIGGER_MANUAL, self::TRIGGER_MAINTENANCE), true) == false;
	}

	/**
	 * @param string $jobKey
	 * @param bool $scheduled
	 * @return string the system var holding the last run of that kind
	 */
	public static function getSysvarKey($jobKey, $scheduled = true) {

		$job = self::getJob($jobKey);
		$slot = $scheduled ? 'scheduled' : 'unscheduled';

		if ($job !== null && isset($job['sysvars'][$slot])) {
			return $job['sysvars'][$slot];
		}

		return self::SYSVAR_PREFIX.$jobKey.'_'.$slot;

	}

	/**
	 * Notes that a run of the job's work began.
	 *
	 * @param string $jobKey
	 * @param string|null $trigger null: console on the command line, manual otherwise
	 * @param array $outcome fields the record starts out with (counts at zero, say)
	 * @return int the start time, for recordFinish()
	 */
	public static function recordStart($jobKey, $trigger = null, array $outcome = array()) {

		$trigger = ($trigger === null) ? self::getDefaultTrigger() : (string) $trigger;
		$startedAt = time();

		self::writeRun($jobKey, $trigger, array(
			'started_at'  => $startedAt,
			'finished_at' => null,
			'status'      => 'running',
			'trigger'     => $trigger,
		) + $outcome);

		return $startedAt;

	}

	/**
	 * Notes how a run ended.
	 *
	 * @param string $jobKey
	 * @param string|null $trigger as given to recordStart()
	 * @param int $startedAt what recordStart() returned
	 * @param string $status done, failed, or a word of the job's own
	 * @param array $outcome what the job reports: a few counts
	 */
	public static function recordFinish($jobKey, $trigger, $startedAt, $status = 'done', array $outcome = array()) {

		$trigger = ($trigger === null) ? self::getDefaultTrigger() : (string) $trigger;

		self::writeRun($jobKey, $trigger, array(
			'started_at'  => (int) $startedAt,
			'finished_at' => time(),
			'status'      => (string) $status,
			'trigger'     => $trigger,
		) + $outcome);

	}

	/**
	 * @param string $jobKey
	 * @param string $trigger
	 * @param array $run
	 */
	protected static function writeRun($jobKey, $trigger, array $run) {
		try {
			ConfigboxSystemVars::setVar(self::getSysvarKey($jobKey, self::isScheduledTrigger($trigger)), json_encode($run));
		}
		catch (Throwable $e) {
			// The record is for the screens. Not being able to write it must not stop the run.
			KLog::log('Scheduled jobs: the run of "'.$jobKey.'" could not be recorded: '.$e->getMessage(), 'error');
		}
	}

	/**
	 * @param string $jobKey
	 * @param bool $scheduled the last scheduled run, or the last manual/maintenance one
	 * @return array|null started_at, finished_at, status, trigger and the job's own fields; null when there was none
	 */
	public static function getLastRun($jobKey, $scheduled = true) {

		try {
			$run = json_decode((string) ConfigboxSystemVars::getVar(self::getSysvarKey($jobKey, $scheduled)), true);
		}
		catch (Throwable $e) {
			return null;
		}

		if (!is_array($run) || empty($run['started_at'])) {
			return null;
		}

		return $run + array('finished_at' => null, 'status' => 'done', 'trigger' => $scheduled ? self::TRIGGER_CONSOLE : self::TRIGGER_MANUAL);

	}

	/**
	 * Where a job stands.
	 *
	 * @param string $jobKey
	 * @return array state (not-needed|never|stale|running|ok), warning (bool - never or stale),
	 *               text (one plain sentence or two), run (the last scheduled run or null)
	 */
	public static function getStatus($jobKey) {

		$job = self::getJob($jobKey);
		$texts = self::getJobTexts($jobKey);

		if ($job === null || self::isNeeded($jobKey) == false) {
			return array(
				'state'   => 'not-needed',
				'warning' => false,
				'text'    => sprintf(KText::_('SCHEDULED_JOB_STATE_NOT_NEEDED', '%s - not needed on this site.'), $texts['name']),
				'run'     => null,
			);
		}

		$run = self::getLastRun($jobKey, true);
		$age = ($run === null) ? null : (time() - (int) $run['started_at']);

		if ($run !== null && $run['status'] === 'running' && $age < self::RUNNING_FOR_AT_MOST) {
			return array(
				'state'   => 'running',
				'warning' => false,
				'text'    => sprintf(KText::_('SCHEDULED_JOB_STATE_RUNNING', '%s - running right now.'), $texts['name']),
				'run'     => $run,
			);
		}

		if ($run !== null && $age < $job['staleAfter']) {
			return array(
				'state'   => 'ok',
				'warning' => false,
				'text'    => sprintf(KText::_('SCHEDULED_JOB_STATE_OK', '%s - last ran %s.'), $texts['name'], self::formatTime((int) $run['started_at'])),
				'run'     => $run,
			);
		}

		// A job whose work another job does is fine for as long as that one runs.
		if (!empty($job['coveredBy'])) {
			$covering = self::getStatus($job['coveredBy']);
			if (in_array($covering['state'], array('ok', 'running'), true)) {
				return array('state' => 'ok', 'warning' => false, 'text' => $covering['text'], 'run' => $covering['run']);
			}
		}

		$state = ($run === null)
			? KText::_('SCHEDULED_JOB_STATE_NEVER', 'The job for it has never run on this site.')
			: sprintf(KText::_('SCHEDULED_JOB_STATE_STALE', 'The job for it last ran %s and has not run since.'), self::formatTime((int) $run['started_at']));

		return array(
			'state'   => ($run === null) ? 'never' : 'stale',
			'warning' => true,
			'text'    => trim($texts['missing'].' '.$state.' '.$texts['without']),
			'run'     => $run,
		);

	}

	/**
	 * The jobs that matter here and have no recent scheduled run - the dashboard's list.
	 *
	 * @return array[] keyed by job key: name, state, text
	 */
	public static function getJobsNeedingAttention() {

		$found = array();

		foreach (array_keys(self::getJobs()) as $jobKey) {

			$status = self::getStatus($jobKey);

			if ($status['warning']) {
				$texts = self::getJobTexts($jobKey);
				$found[$jobKey] = array('name' => $texts['name'], 'state' => $status['state'], 'text' => $status['text']);
			}

		}

		return $found;

	}

	/**
	 * The notice for the screen of the feature a job serves: shown when the job matters and has
	 * never run or has stopped, with the link that opens the job's instructions in the help drawer.
	 * Nothing at all when the job is fine or not needed - the screen stays as it was.
	 *
	 * Markup of the same family as the journal's .cadv-schedule line; styled in admin.css.
	 *
	 * @param string $jobKey
	 * @return string HTML, or ''
	 */
	public static function renderNotice($jobKey) {

		$status = self::getStatus($jobKey);

		if ($status['warning'] == false) {
			return '';
		}

		return '<div class="cb-job-notice alert alert-warning" role="status" data-scheduled-job="'.hsc($jobKey).'" data-state="'.hsc($status['state']).'">'
			.'<span class="cb-job-notice-text">'.hsc($status['text']).'</span> '
			.'<span class="cb-job-notice-help">'.self::getHelpLinkHtml($jobKey, KText::_('SCHEDULED_JOB_HELP_LINK_SETUP', 'How to set it up')).'</span>'
			.'</div>';

	}

	/**
	 * What the setup assistant's jobs step says about the server's scheduler on a platform - the
	 * platforms differ in what runs the jobs:
	 *
	 *   joomla     nothing of its own: every job needs a line in the server's scheduler (cron).
	 *   wordpress  WP-Cron, WordPress's own scheduler, runs them (the plugin's
	 *              configbox_scheduled_jobs_tick event calls runDue('wp-cron') every minute) - as long
	 *              as the site gets visits and the host has not switched WP-Cron off.
	 *   magento2   Magento's own cron runs them: the module's etc/crontab.xml registers one job in the
	 *              `default` group (rovexo_cbx_run_due_jobs, every minute, Cron/RunDueJobs.php)
	 *              that calls runDue('magento-cron'). A store runs Magento's cron anyway
	 *              (bin/magento cron:run in the system crontab), so the lines are only for one that
	 *              does not.
	 *
	 * The vendor relay rides on the conversation review on every platform (it has no line of its own).
	 *
	 * @param string|null $platform joomla | wordpress | magento2; null = the platform this runs on
	 * @return string[] intro (the step's first paragraph), fallback (the sentence above the lines where
	 *                  they are only a fallback, else ''), helpAnchor (the guide's section for this platform)
	 */
	public static function getSchedulerTexts($platform = null) {

		$platform = ($platform === null) ? (string) KenedoPlatform::getName() : (string) $platform;

		switch ($platform) {

			case 'magento2':
				return array(
					'intro'      => KText::_('SCHEDULED_JOBS_INTRO_MAGENTO', 'A few things should happen at fixed times, whether or not anybody visits the site. On Magento, Magento\'s own cron takes care of that: ConfigBox adds one job to it that runs each of the jobs below when it is due. Every Magento store runs that cron anyway - bin/magento cron:run in the server\'s crontab - so there is nothing to add here.'),
					'fallback'   => KText::_('SCHEDULED_JOBS_FALLBACK_MAGENTO', 'Only if your store does not run Magento\'s cron: add these lines to the server\'s scheduler instead. Whoever administers the server adds them.'),
					'helpAnchor' => 'magento-2',
				);

			case 'wordpress':
				return array(
					'intro'      => KText::_('SCHEDULED_JOBS_INTRO_WORDPRESS', 'A few things should happen at fixed times, whether or not anybody visits the site. On WordPress, WP-Cron - WordPress\'s own scheduler - runs ConfigBox\'s jobs, so in most cases there is nothing to add. WP-Cron only runs while the site gets visits, though.'),
					'fallback'   => KText::_('SCHEDULED_JOBS_FALLBACK_WORDPRESS', 'Only if your site is quiet or your host switched WP-Cron off: add these lines to the server\'s scheduler instead. Whoever administers the server adds them.'),
					'helpAnchor' => 'wordpress',
				);

		}

		return array(
			'intro'      => KText::_('SETUP_ASSISTANT_STEP_JOBS_INTRO', 'A few things should happen at fixed times, whether or not anybody visits the site. That needs lines in the server\'s scheduler (cron) - here are the ones your store needs, ready to copy. Whoever administers the server adds them.'),
			'fallback'   => '',
			'helpAnchor' => 'set-it-up',
		);

	}

	/**
	 * @param string $jobKey
	 * @param string $text Link text, plain
	 * @return string a link that opens the job's section of the guide article in the help drawer
	 */
	public static function getHelpLinkHtml($jobKey, $text) {
		$job = self::getJob($jobKey);
		return ConfigboxHelpHelper::getArticleLinkHtml(self::HELP_ARTICLE, $text, ($job !== null) ? $job['helpAnchor'] : '');
	}

	/**
	 * Runs one job's work the way its console command does, recorded under the given trigger.
	 * What a platform's own scheduler calls - WordPress: run($jobKey, 'wp-cron') from the hook.
	 *
	 * @param string $jobKey
	 * @param string|null $trigger null: console on the command line, manual otherwise
	 * @return array|null what the job's work returned; null when the job is not needed here
	 * @throws InvalidArgumentException for a job that is not in the registry
	 */
	public static function run($jobKey, $trigger = null) {

		if (self::getJob($jobKey) === null) {
			throw new InvalidArgumentException('There is no scheduled job "'.$jobKey.'".');
		}

		if (self::isNeeded($jobKey) == false) {
			return null;
		}

		$trigger = ($trigger === null) ? self::getDefaultTrigger() : (string) $trigger;

		switch ($jobKey) {

			case self::JOB_CHAT_ANALYSIS:
				return ConfigboxChatAdvisorHelper::analyzeIdleConversations(ConfigboxChatAnalysisScheduleHelper::IDLE_MINUTES, 20, $trigger);

			case self::JOB_MATERIALS_SYNC:
				return ConfigboxPartSyncHelper::runScheduled($trigger);

			case self::JOB_WEBHOOKS_DELIVER:
				return ConfigboxWebhookHelper::deliverDue(200, false, $trigger);

			case self::JOB_PAYMENTS_POLL:
				return ConfigboxPaymentService::pollPending(30, 50, $trigger);

			case self::JOB_LICENCE_REFRESH:
				$startedAt = self::recordStart(self::JOB_LICENCE_REFRESH, $trigger);
				$result = ConfigboxCliHelper::refreshLicence(false);
				// Not ready (no site address or key yet) is no failed run: nothing was sent.
				self::recordFinish(self::JOB_LICENCE_REFRESH, $trigger, $startedAt, ($result['ok'] || $result['code'] === 'NOT_READY') ? 'done' : 'failed');
				return $result;

			// The relay keeps no record of its own runs, so the record is written around it here.
			case self::JOB_VENDOR_RELAY:
				return self::runVendorRelay($trigger);

			case self::JOB_RECOMMENDATION_REMINDERS:
				return self::runRecommendationReminders($trigger);

			case self::JOB_TRACKING_SEND:
				return ConfigboxTracking::sendQueued(200, $trigger);

			case self::JOB_VAT_ID_RECHECK:
				return ConfigboxVatIdValidation::recheckPending(50, $trigger);

			case self::JOB_CONFIGURATION_LINKS_PRUNE:
				return ConfigboxConfigurationLinks::prune($trigger);

		}

		return null;

	}

	/**
	 * Sends the due vendor recommendations and records the run - the console command's call, on
	 * every platform, for a real (not --dry-run) run with the relay switched on.
	 *
	 * @param string|null $trigger
	 * @return array as ConfigboxChatVendorRelayHelper::relayPending() returns it
	 */
	public static function runVendorRelay($trigger = null) {

		$startedAt = self::recordStart(self::JOB_VENDOR_RELAY, $trigger);

		try {
			$result = ConfigboxChatVendorRelayHelper::relayPending();
		}
		catch (Throwable $e) {
			self::recordFinish(self::JOB_VENDOR_RELAY, $trigger, $startedAt, 'failed');
			throw $e;
		}

		self::recordFinish(self::JOB_VENDOR_RELAY, $trigger, $startedAt, empty($result['error']) ? 'done' : 'failed', array(
			'sent' => isset($result['sent']) ? (int) $result['sent'] : 0,
			'due'  => isset($result['due']) ? (int) $result['due'] : 0,
		));

		return $result;

	}

	/**
	 * The reminders about recommendations (ConfigboxRecommendationWorkflow::sendReminders(): overdue
	 * items to whoever works on them and to the supervisor, the new ones as a daily list), and the
	 * vendor items that wait for review while the relay is off - recorded as the job's run. A job of
	 * its own since the reminders used to ride only on the review of the assistant conversations, so a
	 * store without the assistant switched on sent none. Idempotent: an item is reminded of once a day,
	 * the list goes out once a day.
	 *
	 * @param string|null $trigger
	 * @return array{assignees: int, supervisor: int, digest: int}
	 */
	public static function runRecommendationReminders($trigger = null) {

		$startedAt = self::recordStart(self::JOB_RECOMMENDATION_REMINDERS, $trigger);

		try {
			ConfigboxRecommendationWorkflow::markVendorReviewDue();
			$result = ConfigboxRecommendationWorkflow::sendReminders();
		}
		catch (Throwable $e) {
			self::recordFinish(self::JOB_RECOMMENDATION_REMINDERS, $trigger, $startedAt, 'failed');
			throw $e;
		}

		self::recordFinish(self::JOB_RECOMMENDATION_REMINDERS, $trigger, $startedAt, 'done', array(
			'assignees'  => (int) $result['assignees'],
			'supervisor' => (int) $result['supervisor'],
			'digest'     => (int) $result['digest'],
		));

		return $result;
	}

	/**
	 * Runs every job that matters here and whose recommended interval has passed since its last
	 * scheduled run - for a scheduler that has one frequent tick instead of a line per job.
	 * One job failing is logged and does not stop the others.
	 *
	 * @param string $trigger
	 * @return string[] the keys of the jobs that ran
	 */
	public static function runDue($trigger = self::TRIGGER_WP_CRON) {

		$ran = array();

		foreach (self::getJobs() as $jobKey => $job) {

			// Done by the job that covers it.
			if (!empty($job['coveredBy'])) {
				continue;
			}

			if (self::isNeeded($jobKey) == false) {
				continue;
			}

			$run = self::getLastRun($jobKey, true);

			if ($run !== null && (time() - (int) $run['started_at']) < $job['interval']) {
				continue;
			}

			try {
				self::run($jobKey, $trigger);
				$ran[] = $jobKey;
			}
			catch (Throwable $e) {
				KLog::log('Scheduled jobs: "'.$jobKey.'" failed: '.$e->getMessage(), 'error');
			}

		}

		return $ran;

	}

	/**
	 * @return int the hours between two rounds of the in-request cleanup (Settings, Maintenance Intervals)
	 */
	public static function getMaintenanceIntervalHours() {
		return max(1, (int) CbSettings::getInstance()->get('intervals', 24));
	}

	/**
	 * @param int $timestamp
	 * @return string "12 Dec 2026 08:10", in the site's time zone
	 */
	public static function formatTime($timestamp) {
		return date('j M Y H:i', (int) $timestamp);
	}

}
