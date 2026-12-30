<?php
defined('CB_VALID_ENTRY') or die();

use Rovexo\CbxCore\Cbx;
use Rovexo\CbxCore\Framework\Runtime;

/**
 * The scheduled analysis of the assistant's conversations, as the back office sees it: when it last
 * ran, how that ended, and the one-click run that does the same thing by hand.
 *
 * The work itself is ConfigboxChatAdvisorHelper::analyzeIdleConversations() - what the console
 * command `configbox:chatadvisor:analyze` calls on every platform. That method takes the lock and
 * writes the run records kept here, so the command, an agent's call and the button all leave the
 * same trace without knowing about each other.
 *
 * The record keeping and the "does the job run" answer are ConfigboxScheduledJobsHelper's - this job
 * is one entry of its registry (JOB_CHAT_ANALYSIS). What stays here is what only this job has: the
 * lock, the wording of the journal's status line, and the run-now button.
 *
 * WHERE THE RUNS ARE KEPT: two system vars (ConfigboxSystemVars, table #__cbx_system_vars),
 * one per kind of run, each a small JSON object:
 *
 *   chat_analysis_last_run_schedule   the last run from the console (cron)
 *   chat_analysis_last_run_manual     the last run from the back office or over the API
 *
 *   {"started_at": 1797059354, "finished_at": 1797059391, "status": "done",
 *    "analyzed": 3, "failed": 0, "pruned": 0}
 *
 * status is `running` between start and finish, then `done`, or `off` when the store has
 * "Analyze conversations automatically" switched off (the run then only enforced the retention).
 * Times are unix timestamps. Read them with `configbox:sysvar:get <key>`.
 *
 * @see ConfigboxChatAdvisorHelper::analyzeIdleConversations()
 */
class ConfigboxChatAnalysisScheduleHelper {

	/**
	 * A run started from the console - the scheduled job. Any other name a platform's scheduler
	 * passes ('wp-cron') counts as scheduled too; only TRIGGER_MANUAL does not.
	 */
	const TRIGGER_SCHEDULE = 'schedule';

	/** A run somebody asked for: the journal's button, or an agent over the API. */
	const TRIGGER_MANUAL = 'manual';

	const SYSVAR_PREFIX = 'chat_analysis_last_run_';

	/** The guide article on scheduling the job, relative to docs/admin-guide. */
	const HELP_ARTICLE = 'getting-started/schedule-the-recurring-scripts.md';

	/** As the console command's default: a conversation counts as finished after this long. */
	const IDLE_MINUTES = 30;

	/**
	 * Conversations one click analyses. Each is one model call that takes a while, and a request
	 * from the browser must come back before the web server gives up on it.
	 */
	const MANUAL_BATCH = 3;

	/**
	 * The schedule is hourly; from this many seconds without a run the screen says so.
	 * @deprecated the registry's staleAfter decides (ConfigboxScheduledJobsHelper::getJobs())
	 */
	const STALE_AFTER = 86400;

	/**
	 * A run that started this long ago and never finished was killed, not still running.
	 * @deprecated ConfigboxScheduledJobsHelper::RUNNING_FOR_AT_MOST decides
	 */
	const RUNNING_FOR_AT_MOST = 1800;

	/**
	 * @return string what kind of run this request makes
	 */
	public static function getDefaultTrigger() {
		return Cbx::get(Runtime::class)->isConsole() ? self::TRIGGER_SCHEDULE : self::TRIGGER_MANUAL;
	}

	/**
	 * One run at a time, across the console and the back office. A named lock of the database
	 * connection: it goes when the connection does, so a run that dies cannot leave it behind.
	 *
	 * @return bool false when another run holds it
	 */
	public static function acquireLock() {
		$db = KenedoPlatform::getDb();
		$db->setQuery("SELECT GET_LOCK(".self::getLockNameSql().", 0)");
		return ((int) $db->loadResult() === 1);
	}

	public static function releaseLock() {
		$db = KenedoPlatform::getDb();
		$db->setQuery("SELECT RELEASE_LOCK(".self::getLockNameSql().")");
		$db->loadResult();
	}

	/**
	 * Either surface being live is enough - the same test the analysis itself applies: a store
	 * running only the product finder still has conversations to review.
	 *
	 * @return bool
	 */
	public static function isAssistantConfigured() {
		return ConfigboxScheduledJobsHelper::isNeeded(ConfigboxScheduledJobsHelper::JOB_CHAT_ANALYSIS);
	}

	/**
	 * Named locks are per server, so the name carries the database and the table prefix.
	 *
	 * @return string SQL expression
	 */
	protected static function getLockNameSql() {
		return "CONCAT('cbx_chat_analysis_', MD5(CONCAT(DATABASE(), '#__')))";
	}

	/**
	 * The name the jobs registry knows a run by. 'schedule' is this class's older word for the
	 * console; everything else passes through, so a platform's 'wp-cron' stays 'wp-cron'.
	 *
	 * @param string $trigger
	 * @return string
	 */
	protected static function getJobTrigger($trigger) {
		return ($trigger === self::TRIGGER_SCHEDULE) ? ConfigboxScheduledJobsHelper::TRIGGER_CONSOLE : (string) $trigger;
	}

	/**
	 * @param string $trigger
	 */
	public static function recordStart($trigger) {
		ConfigboxScheduledJobsHelper::recordStart(ConfigboxScheduledJobsHelper::JOB_CHAT_ANALYSIS, self::getJobTrigger($trigger), array(
			'analyzed' => 0,
			'failed'   => 0,
			'pruned'   => 0,
		));
	}

	/**
	 * @param string $trigger
	 * @param int $startedAt
	 * @param array $result as analyzeIdleConversations() returns it
	 */
	public static function recordFinish($trigger, $startedAt, array $result) {
		ConfigboxScheduledJobsHelper::recordFinish(
			ConfigboxScheduledJobsHelper::JOB_CHAT_ANALYSIS,
			self::getJobTrigger($trigger),
			$startedAt,
			(isset($result['skipped']) && $result['skipped'] === 'auto-analyze-off') ? 'off' : 'done',
			array(
				'analyzed' => isset($result['analyzed']) ? count($result['analyzed']) : 0,
				'failed'   => isset($result['failed']) ? count($result['failed']) : 0,
				'pruned'   => isset($result['pruned']) ? (int) $result['pruned'] : 0,
			)
		);
	}

	/**
	 * @param string $trigger TRIGGER_MANUAL for the last run somebody asked for; anything else for the last scheduled run
	 * @return array|null started_at, finished_at, status, analyzed, failed, pruned; null when there was none
	 */
	public static function getLastRun($trigger) {

		$run = ConfigboxScheduledJobsHelper::getLastRun(ConfigboxScheduledJobsHelper::JOB_CHAT_ANALYSIS, ($trigger !== self::TRIGGER_MANUAL));

		if ($run === null) {
			return null;
		}

		return $run + array('analyzed' => 0, 'failed' => 0, 'pruned' => 0);

	}

	/**
	 * What the screens say about the scheduled job.
	 *
	 * @return array state (not-configured|never|stale|running|ok), warning (bool), text
	 */
	public static function getStatus() {

		// Whether the job matters, and whether it runs, is the registry's answer - the same one the
		// dashboard gives. The wording below is this screen's own.
		$jobStatus = ConfigboxScheduledJobsHelper::getStatus(ConfigboxScheduledJobsHelper::JOB_CHAT_ANALYSIS);

		if ($jobStatus['state'] === 'not-needed') {
			return array(
				'state'   => 'not-configured',
				'warning' => false,
				'text'    => KText::_('CHAT_ANALYSIS_STATUS_NOT_CONFIGURED', 'The AI assistant is switched off or has no API key, so conversations are not analysed.'),
			);
		}

		$run = self::getLastRun(self::TRIGGER_SCHEDULE);

		if ($jobStatus['state'] === 'never' || $run === null) {
			return array(
				'state'   => 'never',
				'warning' => true,
				'text'    => KText::_('CHAT_ANALYSIS_STATUS_NEVER', 'The scheduled analysis has never run on this site. Until it is set up, conversations are only analysed when you do it by hand, and old conversations are not deleted.'),
			);
		}

		if ($jobStatus['state'] === 'running') {
			return array(
				'state'   => 'running',
				'warning' => false,
				'text'    => KText::_('CHAT_ANALYSIS_STATUS_RUNNING', 'The scheduled analysis is running right now.'),
			);
		}

		$age = time() - (int) $run['started_at'];
		$when = self::formatTime((int) $run['started_at']);

		if ($jobStatus['state'] === 'stale') {

			$days = (int) floor($age / 86400);

			return array(
				'state'   => 'stale',
				'warning' => true,
				'text'    => ($days <= 1)
					? sprintf(KText::_('CHAT_ANALYSIS_STATUS_STALE_DAY', 'The scheduled analysis has not run for more than a day. It last ran %s.'), $when)
					: sprintf(KText::_('CHAT_ANALYSIS_STATUS_STALE_DAYS', 'The scheduled analysis has not run for %s days. It last ran %s.'), $days, $when),
			);
		}

		return array(
			'state'   => 'ok',
			'warning' => false,
			'text'    => sprintf(KText::_('CHAT_ANALYSIS_STATUS_OK', 'Scheduled analysis: last ran %s, %s.'), $when, self::describeOutcome($run)),
		);

	}

	/**
	 * @param array $run
	 * @return string "3 conversations analysed", "nothing was due" ...
	 */
	public static function describeOutcome(array $run) {

		if ($run['status'] === 'off') {
			return KText::_('CHAT_ANALYSIS_OUTCOME_OFF', 'automatic analysis is switched off in the settings');
		}

		if ($run['status'] === 'running') {
			return KText::_('CHAT_ANALYSIS_OUTCOME_UNFINISHED', 'it did not finish');
		}

		$analyzed = (int) $run['analyzed'];
		$failed = (int) $run['failed'];

		if ($analyzed === 0 && $failed === 0) {
			return KText::_('CHAT_ANALYSIS_OUTCOME_NOTHING', 'no conversation was waiting');
		}

		$text = ($analyzed === 1)
			? KText::_('CHAT_ANALYSIS_OUTCOME_ONE', '1 conversation analysed')
			: sprintf(KText::_('CHAT_ANALYSIS_OUTCOME_MANY', '%s conversations analysed'), $analyzed);

		if ($failed > 0) {
			$text .= ', '.sprintf(KText::_('CHAT_ANALYSIS_OUTCOME_FAILED', '%s failed'), $failed);
		}

		return $text;

	}

	/**
	 * @param int $timestamp
	 * @return string "12 Dec 2026 08:10", in the site's time zone
	 */
	protected static function formatTime($timestamp) {
		return ConfigboxScheduledJobsHelper::formatTime($timestamp);
	}

	/**
	 * The status line of the Journal, Insights and Recommendations screens: what the scheduled job
	 * did last, a link to the guide article on setting it up, and - on the journal - the button that
	 * runs it once.
	 *
	 * Both labels of the button ship in the markup; the script only toggles .cadv-running.
	 *
	 * @param bool $withRunButton
	 * @return string
	 */
	public static function renderStatusBar($withRunButton = false) {

		$status = self::getStatus();

		$givenUp = $withRunButton ? ConfigboxChatReviewAttemptsHelper::countGivenUp() : 0;

		$helpText = $status['warning']
			? KText::_('CHAT_ANALYSIS_HELP_LINK_SETUP', 'How to set up the scheduled job')
			: KText::_('CHAT_ANALYSIS_HELP_LINK', 'About the scheduled job');

		ob_start();
		?>
		<div class="cadv-schedule<?php echo $status['warning'] ? ' alert alert-warning' : '';?>" data-cadv-schedule data-state="<?php echo hsc($status['state']);?>">
			<span class="cadv-schedule-text"><?php echo hsc($status['text']);?></span>
			<span class="cadv-schedule-help"><?php echo ConfigboxScheduledJobsHelper::getHelpLinkHtml(ConfigboxScheduledJobsHelper::JOB_CHAT_ANALYSIS, $helpText);?></span>
			<?php if ($givenUp > 0) { ?>
				<span class="cadv-schedule-givenup" data-cadv-given-up="<?php echo $givenUp;?>">
					<?php echo hsc(sprintf(KText::_('CHAT_REVIEW_GIVEN_UP_COUNT', 'Reviews given up after several failed attempts: %s.'), $givenUp));?>
					<a href="<?php echo hsc(KLink::getRoute('index.php?option=com_configbox&controller=adminchatconversations&filter_review_given_up=1', false));?>"><?php echo KText::_('CHAT_REVIEW_GIVEN_UP_SHOW', 'Show them');?></a>
				</span>
			<?php } ?>
			<?php if ($withRunButton) { ?>
				<button type="button" class="btn btn-sm btn-outline-secondary cadv-schedule-run" data-cadv-run-analysis
					title="<?php echo hsc(sprintf(KText::_('CHAT_ANALYSIS_RUN_NOW_TITLE', 'Does what the scheduled job does, for up to %s conversations at a time'), self::MANUAL_BATCH));?>">
					<span class="cadv-schedule-run-idle"><?php echo KText::_('CHAT_ANALYSIS_RUN_NOW', 'Run the analysis now');?></span>
					<span class="cadv-schedule-run-busy"><span class="spinner-border spinner-border-sm" aria-hidden="true"></span> <?php echo KText::_('CHAT_ANALYSIS_RUNNING', 'Analysing…');?></span>
				</button>
				<span class="cadv-schedule-result" role="status" hidden="hidden"></span>
			<?php } ?>
		</div>
		<?php
		return ob_get_clean();

	}

	/**
	 * Does once what the scheduled job does, for the journal's button - the same call, with a
	 * smaller batch, and also for reviews that were given up, since a person asked - and says in a sentence how it went.
	 *
	 * @return array ok (bool), message, analyzed (int), failed (int), remaining (int), reload (bool)
	 */
	public static function runNow() {

		$answer = array('ok' => true, 'message' => '', 'analyzed' => 0, 'failed' => 0, 'remaining' => 0, 'reload' => false);

		if (self::isAssistantConfigured() == false) {
			$answer['ok'] = false;
			$answer['message'] = KText::_('CHAT_ANALYSIS_RUN_NOT_CONFIGURED', 'Nothing was analysed: the AI assistant is switched off or has no API key. Set it up in Settings, under AI Configurator Assistant.');
			return $answer;
		}

		$result = ConfigboxChatAdvisorHelper::analyzeIdleConversations(self::IDLE_MINUTES, self::MANUAL_BATCH, self::TRIGGER_MANUAL, 'both', true);

		$skipped = isset($result['skipped']) ? $result['skipped'] : '';

		if ($skipped === 'running') {
			$answer['ok'] = false;
			$answer['message'] = KText::_('CHAT_ANALYSIS_RUN_BUSY', 'The analysis is already running - started by the scheduled job or by someone else. Try again in a few minutes.');
			return $answer;
		}

		if ($skipped === 'auto-analyze-off') {
			$answer['ok'] = false;
			$answer['message'] = KText::_('CHAT_ANALYSIS_RUN_OFF', 'Nothing was analysed: Analyse finished conversations is switched off in Settings, under AI Configurator Assistant. You can still analyse a single conversation from its page.');
			return $answer;
		}

		$answer['analyzed'] = count($result['analyzed']);
		$answer['failed'] = count($result['failed']);
		$answer['remaining'] = ConfigboxChatAdvisorHelper::countIdleConversationsDue(self::IDLE_MINUTES);
		$answer['reload'] = ($answer['analyzed'] > 0);

		if ($answer['analyzed'] === 0 && $answer['failed'] === 0) {
			$answer['message'] = KText::_('CHAT_ANALYSIS_RUN_NOTHING', 'Nothing to do: no conversation is waiting for its analysis. A conversation is analysed once it has been quiet for half an hour.');
			return $answer;
		}

		$parts = array();

		if ($answer['analyzed'] > 0) {
			$parts[] = ($answer['analyzed'] === 1)
				? KText::_('CHAT_ANALYSIS_RUN_DONE_ONE', '1 conversation was analysed.')
				: sprintf(KText::_('CHAT_ANALYSIS_RUN_DONE_MANY', '%s conversations were analysed.'), $answer['analyzed']);
		}

		if ($answer['failed'] > 0) {
			$answer['ok'] = false;
			$parts[] = sprintf(KText::_('CHAT_ANALYSIS_RUN_FAILED', '%s could not be analysed - the error log says why.'), $answer['failed']);
		}

		if ($answer['remaining'] > 0) {
			$parts[] = sprintf(KText::_('CHAT_ANALYSIS_RUN_REMAINING', '%s more are waiting: one run takes up to %s at a time. Run it again, or leave them to the scheduled job.'), $answer['remaining'], self::MANUAL_BATCH);
		}

		$answer['message'] = implode(' ', $parts);

		return $answer;

	}

}
