<?php
defined('CB_VALID_ENTRY') or die();

use Rovexo\CbxCore\Cbx;
use Rovexo\CbxCore\Store\ScheduledJobs\JobNeeds;
use Rovexo\CbxCore\Store\ScheduledJobs\JobRunner;
use Rovexo\CbxCore\Store\ScheduledJobs\JobRuns;
use Rovexo\CbxCore\Store\ScheduledJobs\JobStatus;
use Rovexo\CbxCore\Store\ScheduledJobs\JobTexts;
use Rovexo\CbxCore\Store\ScheduledJobs\JobTriggers;
use Rovexo\CbxCore\Store\ScheduledJobs\ScheduledJobs;

/**
 * ConfigboxScheduledJobsHelper - the name from before the namespaces: the jobs a store's server is meant to run
 * on a schedule: which there are, whether each matters on this site, when each last ran, and what the back office
 * says about it. Every method forwards to a service; new code asks for that.
 *
 * Nobody can look into a server's crontab from PHP, so "is the job set up" is answered from the
 * other end: every run of a job's work writes a record, and a job that matters but has no recent
 * record of a SCHEDULED run is reported as missing - on the screen of the feature it serves
 * (renderNotice()) and in the dashboard's health list (getJobsNeedingAttention()).
 *
 * Rovexo\CbxCore\Store\ScheduledJobs:
 *   ScheduledJobs   THE REGISTRY: the jobs and their entries (how to add a job is said there)
 *   JobTriggers     what started a run, and whether that counts as the schedule: any trigger except `manual`
 *                   and `maintenance`
 *   JobRuns         the records of the runs (system variables scheduled_job_<key>_scheduled and _unscheduled),
 *                   recordStart() and recordFinish() around a job's work
 *   JobTexts        each job's name and sentences, the setup assistant's words per platform
 *   JobNeeds        whether a job matters on this site
 *   JobStatus       where a job stands, the notice on a feature's screen, the dashboard's list
 *   JobRunner       runs a job's work as its console command does; a platform's own scheduler calls
 *                   run($jobKey, 'wp-cron') per job, or runDue('wp-cron') on one frequent tick for all of them
 *
 * A job's key and a trigger are taken as callers always passed them (any text, NULL for "the default trigger").
 *
 * @see docs/internal/modernization/old-and-new-names.md
 */
class ConfigboxScheduledJobsHelper {

	/** Marks a class that only forwards */
	const CBX_FACADE = true;

	const JOB_CHAT_ANALYSIS = ScheduledJobs::CHAT_ANALYSIS;
	const JOB_VENDOR_RELAY = ScheduledJobs::VENDOR_RELAY;
	const JOB_MATERIALS_SYNC = ScheduledJobs::MATERIALS_SYNC;
	const JOB_WEBHOOKS_DELIVER = ScheduledJobs::WEBHOOKS_DELIVER;
	const JOB_PAYMENTS_POLL = ScheduledJobs::PAYMENTS_POLL;
	const JOB_LICENCE_REFRESH = ScheduledJobs::LICENCE_REFRESH;
	const JOB_RECOMMENDATION_REMINDERS = ScheduledJobs::RECOMMENDATION_REMINDERS;
	const JOB_VAT_ID_RECHECK = ScheduledJobs::VAT_ID_RECHECK;
	const JOB_TRACKING_SEND = ScheduledJobs::TRACKING_SEND;
	const JOB_TRANSLATION = ScheduledJobs::TRANSLATION;
	const JOB_CONFIGURATION_LINKS_PRUNE = ScheduledJobs::CONFIGURATION_LINKS_PRUNE;
	const JOB_SHIPMENTS_UPDATE = ScheduledJobs::SHIPMENTS_UPDATE;

	/** A platform's console command - what a crontab line runs. */
	const TRIGGER_CONSOLE = JobTriggers::CONSOLE;

	/** WordPress's own scheduler. */
	const TRIGGER_WP_CRON = JobTriggers::WP_CRON;

	/** Magento's own scheduler (the module's every-minute cron job). */
	const TRIGGER_MAGENTO_CRON = JobTriggers::MAGENTO_CRON;

	/** The in-request cleanup. Not a schedule: it only runs while people visit the site. */
	const TRIGGER_MAINTENANCE = JobTriggers::MAINTENANCE;

	/** Somebody asked for the run: a button in the back office, an agent over the API. */
	const TRIGGER_MANUAL = JobTriggers::MANUAL;

	const SYSVAR_PREFIX = JobRuns::VARIABLE_PREFIX;

	/** The guide article on scheduling the jobs, relative to docs/admin-guide. */
	const HELP_ARTICLE = ScheduledJobs::HELP_ARTICLE;

	/** A run that started this long ago and never finished was killed, not still running. */
	const RUNNING_FOR_AT_MOST = JobStatus::RUNNING_FOR_AT_MOST;

	/**
	 * @return array[] keyed by job key: command, interval, staleAfter, helpAnchor, coveredBy, fallback, sysvars
	 * @see ScheduledJobs::getAll()
	 */
	public static function getJobs() {
		return Cbx::get(ScheduledJobs::class)->getAll();
	}

	/**
	 * @param string $jobKey
	 * @return array|null
	 * @see ScheduledJobs::get()
	 */
	public static function getJob($jobKey) {
		return Cbx::get(ScheduledJobs::class)->get((string) $jobKey);
	}

	/**
	 * What the back office says about a job, in the admin's words.
	 *
	 * @param string $jobKey
	 * @return string[] name (what the job is), missing (what does not happen on a schedule),
	 *                  without (what happens instead until the job is set up)
	 * @see JobTexts::getOf()
	 */
	public static function getJobTexts($jobKey) {
		return Cbx::get(JobTexts::class)->getOf((string) $jobKey);
	}

	/**
	 * Whether the job matters on this site at all. A job nobody needs is never reported.
	 *
	 * @param string $jobKey
	 * @return bool
	 * @see JobNeeds::isNeeded()
	 */
	public static function isNeeded($jobKey) {
		return Cbx::get(JobNeeds::class)->isNeeded((string) $jobKey);
	}

	/**
	 * @return string what kind of run this request makes when the caller does not say
	 * @see JobTriggers::getDefault()
	 */
	public static function getDefaultTrigger() {
		return Cbx::get(JobTriggers::class)->getDefault();
	}

	/**
	 * @param string $trigger
	 * @return bool
	 * @see JobTriggers::isScheduled()
	 */
	public static function isScheduledTrigger($trigger) {
		return Cbx::get(JobTriggers::class)->isScheduled((string) $trigger);
	}

	/**
	 * @param string $jobKey
	 * @param bool $scheduled
	 * @return string the system var holding the last run of that kind
	 * @see JobRuns::getVariableKey()
	 */
	public static function getSysvarKey($jobKey, $scheduled = true) {
		return Cbx::get(JobRuns::class)->getVariableKey((string) $jobKey, (bool) $scheduled);
	}

	/**
	 * Notes that a run of the job's work began.
	 *
	 * @param string $jobKey
	 * @param string|null $trigger null: console on the command line, manual otherwise
	 * @param array $outcome fields the record starts out with (counts at zero, say)
	 * @return int the start time, for recordFinish()
	 * @see JobRuns::recordStart()
	 */
	public static function recordStart($jobKey, $trigger = null, array $outcome = array()) {
		return Cbx::get(JobRuns::class)->recordStart((string) $jobKey, ($trigger === null) ? null : (string) $trigger, $outcome);
	}

	/**
	 * Notes how a run ended.
	 *
	 * @param string $jobKey
	 * @param string|null $trigger as given to recordStart()
	 * @param int $startedAt what recordStart() returned
	 * @param string $status done, failed, or a word of the job's own
	 * @param array $outcome what the job reports: a few counts
	 * @see JobRuns::recordFinish()
	 */
	public static function recordFinish($jobKey, $trigger, $startedAt, $status = 'done', array $outcome = array()) {
		Cbx::get(JobRuns::class)->recordFinish((string) $jobKey, ($trigger === null) ? null : (string) $trigger, (int) $startedAt, (string) $status, $outcome);
	}

	/**
	 * @param string $jobKey
	 * @param bool $scheduled the last scheduled run, or the last manual/maintenance one
	 * @return array|null started_at, finished_at, status, trigger and the job's own fields; null when there was none
	 * @see JobRuns::getLast()
	 */
	public static function getLastRun($jobKey, $scheduled = true) {
		return Cbx::get(JobRuns::class)->getLast((string) $jobKey, (bool) $scheduled);
	}

	/**
	 * Where a job stands.
	 *
	 * @param string $jobKey
	 * @return array state (not-needed|never|stale|running|ok), warning (bool - never or stale),
	 *               text (one plain sentence or two), run (the last scheduled run or null)
	 * @see JobStatus::getOf()
	 */
	public static function getStatus($jobKey) {
		return Cbx::get(JobStatus::class)->getOf((string) $jobKey);
	}

	/**
	 * The jobs that matter here and have no recent scheduled run - the dashboard's list.
	 *
	 * @return array[] keyed by job key: name, state, text
	 * @see JobStatus::getJobsNeedingAttention()
	 */
	public static function getJobsNeedingAttention() {
		return Cbx::get(JobStatus::class)->getJobsNeedingAttention();
	}

	/**
	 * The notice for the screen of the feature a job serves: shown when the job matters and has
	 * never run or has stopped, with the link that opens the job's instructions in the help drawer.
	 * Nothing at all when the job is fine or not needed - the screen stays as it was.
	 *
	 * @param string $jobKey
	 * @return string HTML, or ''
	 * @see JobStatus::renderNotice()
	 */
	public static function renderNotice($jobKey) {
		return Cbx::get(JobStatus::class)->renderNotice((string) $jobKey);
	}

	/**
	 * What the setup assistant's jobs step says about the server's scheduler on a platform.
	 *
	 * @param string|null $platform joomla | wordpress | magento2; null = the platform this runs on
	 * @return string[] intro (the step's first paragraph), fallback (the sentence above the lines where
	 *                  they are only a fallback, else ''), helpAnchor (the guide's section for this platform)
	 * @see JobTexts::getOfScheduler()
	 */
	public static function getSchedulerTexts($platform = null) {
		return Cbx::get(JobTexts::class)->getOfScheduler(($platform === null) ? null : (string) $platform);
	}

	/**
	 * @param string $jobKey
	 * @param string $text Link text, plain
	 * @return string a link that opens the job's section of the guide article in the help drawer
	 * @see JobStatus::getHelpLinkHtml()
	 */
	public static function getHelpLinkHtml($jobKey, $text) {
		return Cbx::get(JobStatus::class)->getHelpLinkHtml((string) $jobKey, (string) $text);
	}

	/**
	 * Runs one job's work the way its console command does, recorded under the given trigger.
	 * What a platform's own scheduler calls - WordPress: run($jobKey, 'wp-cron') from the hook.
	 *
	 * @param string $jobKey
	 * @param string|null $trigger null: console on the command line, manual otherwise
	 * @return array|null what the job's work returned; null when the job is not needed here
	 * @throws InvalidArgumentException for a job that is not in the registry
	 * @see JobRunner::run()
	 */
	public static function run($jobKey, $trigger = null) {
		try {
			return Cbx::get(JobRunner::class)->run((string) $jobKey, ($trigger === null) ? null : (string) $trigger);
		}
		finally {
			// What the reminders sent, for whoever reads it at the old name
			ConfigboxRecommendationWorkflow::keepDispatched();
		}
	}

	/**
	 * Sends the due vendor recommendations and records the run - the console command's call, on
	 * every platform, for a real (not --dry-run) run with the relay switched on.
	 *
	 * @param string|null $trigger
	 * @return array as ConfigboxChatVendorRelayHelper::relayPending() returns it
	 * @see JobRunner::runVendorRelay()
	 */
	public static function runVendorRelay($trigger = null) {
		return Cbx::get(JobRunner::class)->runVendorRelay(($trigger === null) ? null : (string) $trigger);
	}

	/**
	 * The reminders about recommendations and the vendor items that wait for review while the relay is
	 * off - recorded as the job's run.
	 *
	 * @param string|null $trigger
	 * @return array{assignees: int, supervisor: int, digest: int}
	 * @see JobRunner::runRecommendationReminders()
	 */
	public static function runRecommendationReminders($trigger = null) {
		try {
			return Cbx::get(JobRunner::class)->runRecommendationReminders(($trigger === null) ? null : (string) $trigger);
		}
		finally {
			ConfigboxRecommendationWorkflow::keepDispatched();
		}
	}

	/**
	 * Runs every job that matters here and whose recommended interval has passed since its last
	 * scheduled run - for a scheduler that has one frequent tick instead of a line per job.
	 * One job failing is logged and does not stop the others.
	 *
	 * @param string $trigger
	 * @return string[] the keys of the jobs that ran
	 * @see JobRunner::runDue()
	 */
	public static function runDue($trigger = self::TRIGGER_WP_CRON) {
		try {
			return Cbx::get(JobRunner::class)->runDue((string) $trigger);
		}
		finally {
			ConfigboxRecommendationWorkflow::keepDispatched();
		}
	}

	/**
	 * @return int the hours between two rounds of the in-request cleanup (Settings, Maintenance Intervals)
	 * @see JobTexts::getMaintenanceIntervalHours()
	 */
	public static function getMaintenanceIntervalHours() {
		return Cbx::get(JobTexts::class)->getMaintenanceIntervalHours();
	}

	/**
	 * @param int $timestamp
	 * @return string "12 Dec 2026 08:10", in the site's time zone
	 * @see JobTexts::formatTime()
	 */
	public static function formatTime($timestamp) {
		return Cbx::get(JobTexts::class)->formatTime((int) $timestamp);
	}

}
