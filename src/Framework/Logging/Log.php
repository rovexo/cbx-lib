<?php

namespace Rovexo\CbxCore\Framework\Logging;

use Exception;
use KenedoPlatform;
use Rovexo\CbxCore\Cbx;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Logging\Log as KLog;
use Rovexo\CbxCore\Framework\Time\Times as KenedoTimeHelper;
use Throwable;

use function call_user_func;
use function debug_backtrace;
use function debug_print_backtrace;
use function error_get_last;
use function file_put_contents;
use function filemtime;
use function filesize;
use function gmdate;
use function in_array;
use function is_array;
use function is_callable;
use function is_dir;
use function is_file;
use function max;
use function microtime;
use function mkdir;
use function ob_end_clean;
use function ob_get_clean;
use function ob_get_contents;
use function ob_start;
use function preg_match;
use function preg_replace;
use function rand;
use function rename;
use function scandir;
use function str_replace;
use function strlen;
use function strpos;
use function strstr;
use function strtolower;
use function substr;
use function time;
use function touch;
use function unlink;

#[LegacyName('KLog')]
class Log {

	static $starttime;
	static $takes = array();
	static $timings = array();
	static $counts = array();
	// 2048 is E_STRICT. The number, not the constant: PHP 8.4 deprecates the constant itself, and this
	// initializer runs the moment the class loads - so on any install with display_errors on, PHP prints
	// "Constant E_STRICT is deprecated" BEFORE the page's doctype. That drops the document into quirks
	// mode, and TinyMCE refuses to start in quirks mode, which takes out every rich-text field in the
	// admin. A cosmetic notice with a non-cosmetic consequence. The value is stable across PHP 7.1-8.4
	// (nothing has raised E_STRICT since 8.0, but keep ignoring it for the older end of that range), and
	// $typesNotLogged below already uses the same literal for the same reason.
	static $ignoredErrorNumbers = array(2048);

	// Deprecations are not dropped, they are filed apart - configbox_deprecated.log, a channel KLog
	// always declared and nothing ever wrote to. They do not belong in the error log a support case
	// reads (a deprecation is not a fault of this request), but silently discarding them is how a
	// codebase arrives at the next PHP major with a list of removals nobody was keeping.
	static $deprecationErrorNumbers = array(E_USER_DEPRECATED, E_DEPRECATED);

	// A level missing from this map is logged as a bare number, which is the least useful thing a log
	// line can say about what went wrong. E_RECOVERABLE_ERROR read 5096 here for years - it is 4096,
	// so the one level that means "about to become fatal" was the one that never printed its name.
	static $errorCodes = array(
		1	=> 'E_ERROR',
		2	=> 'E_WARNING',
		4	=> 'E_PARSE',
		8	=> 'E_NOTICE',
		256	=> 'E_USER_ERROR',
		512	=> 'E_USER_WARNING',
		1024=> 'E_USER_NOTICE',
		2048=> 'E_STRICT',
		4096=> 'E_RECOVERABLE_ERROR',
		8192=> 'E_DEPRECATED',
		16384=> 'E_USER_DEPRECATED',
	);

	/**
	 * Start or reset the timer for time profiling
	 * @param string $task task keyword
	 */
	static function start($task = 'default') {
		self::$starttime[$task] = microtime(true)*1000;
	}

	/**
	 * Tells if there is a timer for the given task already
	 * @param string $task Defaults to 'default'
	 * @return bool
	 */
	static function timerExists($task = 'default') {
		return (isset(self::$starttime[$task]));
	}

	/**
	 * Get the time since start was called in ms
	 * @param string $task task keyword
	 * @return int Time in ms
	 */
	static function time($task = 'default') {
		if (!isset(self::$starttime[$task])) {
			return 0;
		}
		$time =  (int) ((microtime(true)*1000) - self::$starttime[$task]);
		self::$takes[$task][] = $time;
		return $time;
	}

	/**
	 * Get the time since start was called in ms
	 * @param string $task task keyword
	 * @return int Time in ms
	 */
	static function stop($task = 'default') {

		if (!isset(self::$starttime[$task])) {
			return false;
		}

		$time =  (int) ((microtime(true)*1000) - self::$starttime[$task]);
		self::$timings[$task] = $time;
		return $time;
	}

	/**
	 * Store the timing for any given task. See getTimings
	 * @param string $task
	 * @param float $milliSeconds
	 * @return void
	 */
	static function setTiming($task, $milliSeconds) {
		self::$timings[$task] = $milliSeconds;
	}

	static function getTakes() {
		return self::$takes;
	}

	static function getTimings() {
		return self::$timings;
	}

	static function getTiming($task = 'default') {
		return self::$timings[$task] ?? null;
	}

	/**
	 * Increment the counter for any task
	 * @param string $task
	 * @return void
	 */
	static function count($task) {
		if (!isset(self::$counts[$task])) {
			self::$counts[$task] = 0;
		}
		self::$counts[$task]++;
	}

	/**
	 * Get the count for a given task
	 * @param string $task
	 * @return int|mixed
	 */
	static function getCount($task) {
		if (!isset(self::$counts[$task])) {
			self::$counts[$task] = 0;
		}
		return self::$counts[$task];
	}

	/**
	 * Get counts of all tasks
	 * @return int[]
	 */
	static function getCounts() {
		return self::$counts;
	}

	/**
	 * Log anything that is deprecated in CB
	 * @param string $info
	 * @param int $stackLevelsBack
	 * @return void
	 */
	static function logLegacyCall($info = '', $stackLevelsBack = 0) {

		$caller = self::getCallerInfo(1 + $stackLevelsBack);

		$logMessage = 'Deprecated call in file "'.$caller['file'].'", line "'.$caller['line'].'".';
		if ($info) {
			$logMessage .= 'Info: '.$info;
		}

		self::log($logMessage, 'deprecated');
	}

	/**
	 * Logs a message to the log file and optionally triggers a platform exception
	 * @param string $messageInternal The internal log message, only shown in the log file (or on the website if debug mode is on and a JError is triggered)
	 * @param string $logLevel The log level of the message (debug, notice, warning, error etc). Controls which file is used for logging, debug is ignored unless debug mode is on.
	 * @param string $messagePublic This triggers a platform exception and uses the text to display
	 *
	 * @return string|bool|null $identifier String that identifies the log message, false on error, null if ignored because of debug setting
	 */
	static function log($messageInternal, $logLevel = 'debug', $messagePublic = '') {

		// Sanitize log level string
		$logLevel = strtolower($logLevel);

		// Ignore debug messages if not in debug mode
		if (($logLevel == 'debug' || $logLevel == 'inconsistencies') && KenedoPlatform::p()->getDebug() == 0) {
			return NULL;
		}

		// Determine which log file to use
		switch ($logLevel) {

			case 'debug':
				$logFile = 'configbox_debug.log';
				break;

			case 'warning':
				$logFile = 'configbox_warnings.log';
				break;

			case 'error':
			case 'exception':
				$logFile = 'configbox_errors.log';
				break;

			case 'payment':
				$logFile = 'configbox_payment.log';
				break;

			case 'payment_tracking':
				$logFile = 'configbox_payment_tracking.log';
				break;

			case 'calculation_code_error':
				$logFile = 'configbox_calculation_code_errors.log';
				break;

			case 'permissions':
				$logFile = 'configbox_permissions.log';
				break;

			case 'php_error':
				$logFile = 'configbox_php_messages.log';
				break;

			case 'php_platform_errors':
				$logFile = 'configbox_php_platform_errors.log';
				break;

			case 'deprecated':
				$logFile = 'configbox_deprecated.log';
				break;

			case 'external_apis':
				$logFile = 'configbox_external_apis.log';
				break;

			case 'db_error':
				$logFile = 'configbox_db_errors.log';
				break;

			// What the updates did, in one file with what went wrong
			case 'upgrade':
			case 'upgrade_errors':
				$logFile = 'configbox_upgrade_errors.log';
				break;

			case 'authorization':
				$logFile = 'configbox_authorization.log';
				break;

			case 'inconsistencies':
				$logFile = 'configbox_inconsistencies.log';
				break;

			case 'cleanup':
				$logFile = 'configbox_cleanup.log';
				break;

			default:

				// Custom log files (log level starts with custom_)
				if (strpos($logLevel, 'custom_') === 0) {
					// Clear out any nastiness
					$logFile = str_replace(array('/', '\\', '.'), '', $logLevel);
					$logFile = strtolower($logFile).'.log';

				}
				else {
					$logFile = 'configbox_general.log';
				}

		}

		$backTrace = self::getCallerInfo();
		$timeString = KenedoTimeHelper::getFormattedOnly('NOW', 'datetime');
		$identifier = self::getRandomString();

		$line = "\n". $timeString ."\t". $logLevel ."\t". $identifier ."\t".  ((string) $backTrace['class']).'->'.$backTrace['method'].' (Line '.$backTrace['line'].')' ."\t". $messageInternal;

		$trace = '';

		if (in_array($logLevel, array('error', 'db_error'))) {

			ob_start();
			debug_print_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS);
			$trace = ob_get_contents();
			ob_end_clean();

			// Remove first item from backtrace as it's this function which is redundant.
			$trace = preg_replace ('/^#0\s+' . __FUNCTION__ . "[^\n]*\n/", '', $trace, 1);

		}

		// A host with a log of its own may take the line; then there is nothing to write here
		$response = self::handOver(new LogLine($logLevel, (string) $messageInternal, $logFile, $identifier, ((string) $backTrace['class']).'->'.$backTrace['method'].' (Line '.$backTrace['line'].')', $trace));

		if ($response == false) {

			$logPath = KenedoPlatform::p()->getLogPath().'/configbox';
			if (!is_dir($logPath)) {
				mkdir($logPath,0777,true);
			}

			// A file past the size limit is put aside under a dated name and this line starts a new one.
			self::rotateIfTooBig($logPath, $logFile);

			if (!is_file($logPath.'/'.$logFile)) {
				touch($logPath.'/'.$logFile);
			}

			$response = file_put_contents($logPath.'/'.$logFile, $line, FILE_APPEND);

			if ($trace !== '') {
				file_put_contents($logPath.'/'.$logFile, "\nBacktrace:\n". $trace, FILE_APPEND);
			}

			if ($response !== false) {
				$response = true;
			}

		}

		if ( KenedoPlatform::p()->getDebug() ) {
			if (!empty($messagePublic)) {
				KenedoPlatform::p()->raiseError(500, $messagePublic . ' '. $messageInternal. '(identifier: '.$identifier.')');
			}
		}
		else {
			if (!empty($messagePublic)) {
				KenedoPlatform::p()->raiseError(500, $messagePublic . '(identifier: '.$identifier.')');
			}
		}

		if ($response == true) {
			return $identifier;
		}
		else {
			return false;
		}

	}

	/**
	 * @param LogLine $line
	 * @return bool Whether the host has kept the line (Platform\HostLog)
	 */
	static protected function handOver($line) {
		try {
			return Cbx::get(LogHandover::class)->handOver($line);
		}
		catch (Throwable $e) {
			// The host's class cannot be made, or CBX is not started yet
			return false;
		}
	}

	// =============================================================================================
	// ROTATION. Log files can hold e-mail and IP addresses, so they must not grow and stay forever.
	// A file that reaches the size limit is renamed to <name>.<YYYY-mm-dd-HHii>.log and the next line
	// starts a new one; removeRotatedFiles() (the daily clean-up, ConfigboxModelCleanup::pruneLogFiles())
	// deletes put-aside files older than the retention. Only put-aside files are ever deleted - the
	// file being written stays, however old.
	//
	// The limits come from the store settings (log_max_size_mb, log_retention_days - "Data protection")
	// through a provider, so Kenedo does not read CBX settings itself: the component sets the provider
	// (KLog::setLimitProvider()) at init. KLog runs in the oddest moments - during the settings' own
	// query, in error handlers, before the DB exists - so the limits are asked for once per request, a
	// call from inside that question gets the defaults, and any failure there means the defaults too.
	// =============================================================================================

	/** Default size limit in MB when no setting can be read. */
	const DEFAULT_MAX_SIZE_MB = 20;

	/** Default age in days of put-aside files when no setting can be read. */
	const DEFAULT_RETENTION_DAYS = 90;

	/** @var callable|null Returns array('maxSizeMb' => int, 'retentionDays' => int) */
	static protected $limitProvider = null;

	/** @var array|null The limits, once asked for in this request */
	static protected $limits = null;

	/** @var bool True while the provider is being asked (a log line from inside it gets the defaults) */
	static protected $resolvingLimits = false;

	/** @var bool[] Files already checked for size in this request, by name */
	static protected $sizeChecked = array();

	/**
	 * @param callable|null $provider Returns array('maxSizeMb' => int, 'retentionDays' => int); 0 = no limit
	 */
	static public function setLimitProvider($provider) {
		self::$limitProvider = $provider;
		self::$limits = null;
	}

	/**
	 * @return int[] maxSizeMb, retentionDays (0 = no limit)
	 */
	static public function getLimits() {

		if (self::$limits !== null) {
			return self::$limits;
		}

		$defaults = array('maxSizeMb' => self::DEFAULT_MAX_SIZE_MB, 'retentionDays' => self::DEFAULT_RETENTION_DAYS);

		if (self::$resolvingLimits || !self::$limitProvider) {
			return $defaults;
		}

		self::$resolvingLimits = true;

		try {
			$limits = call_user_func(self::$limitProvider);
			self::$limits = array(
				'maxSizeMb' => isset($limits['maxSizeMb']) ? max(0, (int) $limits['maxSizeMb']) : $defaults['maxSizeMb'],
				'retentionDays' => isset($limits['retentionDays']) ? max(0, (int) $limits['retentionDays']) : $defaults['retentionDays'],
			);
		}
		catch (Throwable $e) {
			self::$limits = $defaults;
		}

		self::$resolvingLimits = false;

		return self::$limits;
	}

	/**
	 * Puts the file aside when it reached the size limit. Checked once per file and request.
	 *
	 * @param string $logPath
	 * @param string $logFile
	 * @return string|null The name the file was put aside under, null if it was not
	 */
	static public function rotateIfTooBig($logPath, $logFile) {

		if (isset(self::$sizeChecked[$logFile])) {
			return null;
		}
		self::$sizeChecked[$logFile] = true;

		try {
			$limits = self::getLimits();

			if ($limits['maxSizeMb'] <= 0) {
				return null;
			}

			$path = $logPath.'/'.$logFile;
			$size = is_file($path) ? @filesize($path) : 0;

			if ($size === false || $size < $limits['maxSizeMb'] * 1024 * 1024) {
				return null;
			}

			$base = preg_replace('/\.log$/', '', $logFile);
			$target = $base.'.'.gmdate('Y-m-d-Hi').'.log';
			$n = 1;
			while (is_file($logPath.'/'.$target)) {
				$target = $base.'.'.gmdate('Y-m-d-Hi').'-'.$n++.'.log';
			}

			return @rename($path, $logPath.'/'.$target) ? $target : null;
		}
		catch (Throwable $e) {
			return null;
		}
	}

	/**
	 * Deletes put-aside log files (<name>.<YYYY-mm-dd-HHii>[-n].log) older than the retention.
	 *
	 * @param int|null $retentionDays null = the setting; 0 = keep everything
	 * @param bool $dryRun
	 * @return string[] The names removed (or that would be)
	 */
	static public function removeRotatedFiles($retentionDays = null, $dryRun = false) {

		if ($retentionDays === null) {
			$limits = self::getLimits();
			$retentionDays = $limits['retentionDays'];
		}

		$retentionDays = (int) $retentionDays;

		if ($retentionDays <= 0) {
			return array();
		}

		$logPath = KenedoPlatform::p()->getLogPath().'/configbox';

		if (!is_dir($logPath)) {
			return array();
		}

		$cutoff = time() - $retentionDays * 86400;
		$removed = array();

		foreach ((array) scandir($logPath) as $name) {

			if (!preg_match('/^[A-Za-z0-9_-]+\.([0-9]{4})-([0-9]{2})-([0-9]{2})-([0-9]{4})(-[0-9]+)?\.log$/', (string) $name, $m)) {
				continue;
			}

			$path = $logPath.'/'.$name;
			$stamp = @filemtime($path);

			if ($stamp !== false && $stamp < $cutoff) {
				if ($dryRun || @unlink($path)) {
					$removed[] = $name;
				}
			}

		}

		return $removed;
	}

	/**
	 * @param Exception $e
	 */
	/**
	 * @return string The log identifier, so a caller can quote it to the user instead of the
	 *                exception message. A 500 must not leak what actually broke - the identifier is
	 *                what ties a support report back to the entry in the log. Previously returned
	 *                nothing; KLog::log() has always produced the identifier.
	 */
	static public function logException($e, $logType = 'exception') {
		return KLog::log($e->getMessage().' in '.$e->getFile().':'.$e->getLine().".\nTrace:\n".$e->getTraceAsString(), $logType);
	}

	/**
	 * Get backtrace information $offset levels back from where you called this method
	 * @param int $offset
	 * @return string[]
	 */
	static protected function getCallerInfo($offset = 0) {
		$stack = debug_backtrace(false);
		foreach ($stack as $index=>$level) {
			// The stack names this class by its real name, not by the old one (KLog)
			if (empty($level['class']) || $level['class'] != self::class) {
				$info = array();
				$info['class'] = isset($stack[($offset+$index)]['class']) ? $stack[($offset+$index)]['class'] : NULL;
				$info['method'] = isset($stack[($offset+$index)]['function']) ? $stack[($offset+$index)]['function'] : NULL;
				$info['line'] = isset($stack[($offset+$index-1)]['line']) ? $stack[($offset+$index-1)]['line'] : NULL;
				$info['file'] = isset($stack[($offset+$index-1)]['file']) ? $stack[($offset+$index-1)]['file'] : NULL;
				return $info;
			}
		}
		// This is for weird situations
		$info = array();
		$info['class'] = isset($stack[2]['class']) ? $stack[2]['class'] : NULL;
		$info['method'] = isset($stack[2]['function']) ? $stack[2]['function'] : NULL;
		$info['line'] = isset($stack[1]['line']) ? $stack[1]['line'] : NULL;
		$info['file'] = isset($stack[1]['file']) ? $stack[1]['file'] : NULL;
		return $info;
	}

	/**
	 * @param int $length
	 * @return string
	 */
	static protected function getRandomString($length = 10) {

		$characters = '0123456789abcdefghijklmnopqrstuvwxyz';
		$string = '';

		for ($p = 0; $p < $length; $p++) {
			$string .= substr($characters, rand(0, strlen($characters) - 1), 1);
		}

		return $string;
	}

	/**
	 * The error handler that was active before KLog's (set_error_handler()'s return value), or NULL.
	 * @var callable|null
	 */
	static protected $previousErrorHandler = null;

	/**
	 * Remembers the handler KLog replaced, so errors from outside ConfigBox can go on to it.
	 * @param callable|null $handler What set_error_handler() returned when KLog's handler was set
	 * @return void
	 */
	static public function setPreviousErrorHandler($handler) {
		// Kenedo can initialise twice in one request (two components); the second set_error_handler()
		// then returns KLog's own handler, and handing on to that would loop forever.
		if (is_array($handler) && isset($handler[0], $handler[1]) && ($handler[0] === 'KLog' || $handler[0] === self::class) && $handler[1] === 'handleError') {
			return;
		}
		self::$previousErrorHandler = is_callable($handler) ? $handler : null;
	}

	/**
	 * PHP's error handler while ConfigBox is loaded.
	 *
	 * WHOSE ERROR DECIDES WHAT HAPPENS:
	 *
	 * - **From a ConfigBox file** (the component directory, the encoded engine included): logged to
	 *   configbox_php_messages.log (deprecations to configbox_deprecated.log) and then treated as
	 *   handled. Logged whatever error_reporting() says, on purpose - clients rarely can give access
	 *   to the server's error log, or run with error_reporting off. Not handed on, so ConfigBox's own
	 *   notices never start printing into pages or JSON responses where display_errors is on.
	 * - **From anywhere else** (the host CMS, other plugins and extensions): handed back. Non-
	 *   deprecations are noted in configbox_php_platform_errors.log first; then the handler KLog
	 *   replaced gets the error, and with none, PHP's standard handling continues (return false). So
	 *   WordPress' debug.log (WP_DEBUG_LOG), PHP's error_log, Joomla's deprecation log and debugging
	 *   plugins see what they would see without ConfigBox, and display stays governed by the site's
	 *   display_errors - nothing prints that would not print without ConfigBox. Until 2026-12 this
	 *   handler kept every error to itself, so once ConfigBox booted the host's own error log stayed
	 *   empty even for other plugins' notices; nothing in the history said that was intended.
	 *
	 * @param int $number
	 * @param string $message
	 * @param string $file
	 * @param int $line
	 * @return bool false: PHP's standard handling continues; true: handled here
	 * @see docs/technical/com_configbox_logging.md
	 */
	static public function handleError($number, $message, $file, $line) {

		if (!self::isOwnFile($file)) {

			// Deprecations raised by the PLATFORM are not ours to act on, and there are thousands of
			// them: one backend sweep of this Joomla 5.4 install raised 11,084, every one from
			// libraries/ (Factory::getLanguage(), HTMLHelper service keys, and so on). Logging those
			// would bury the ones that mean something. The host has its own deprecation log for its
			// own code; this channel carries only what ConfigBox can fix.
			if (!in_array($number, self::$ignoredErrorNumbers) && !in_array($number, self::$deprecationErrorNumbers)) {
				self::logPhpError($number, $message, $file, $line, 'php_platform_errors');
			}

			return self::handOnError($number, $message, $file, $line);
		}

		if (in_array($number, self::$ignoredErrorNumbers)) {
			return true;
		}

		// We do not log the create_function deprecation messages
		if ($message == 'Function create_function() is deprecated') {
			return true;
		}

		if (in_array($number, self::$deprecationErrorNumbers)) {

			// Everything under external/ EXCEPT kenedo/ is vendored third-party (dompdf, phpexcel, the
			// composer tree). It sits inside the component directory, and we can no more fix a dompdf
			// deprecation than a Joomla one - rendering a single PDF contributed seven.
			$externalDir = self::getAppDir().DIRECTORY_SEPARATOR.'external'.DIRECTORY_SEPARATOR;
			$kenedoDir = $externalDir.'kenedo'.DIRECTORY_SEPARATOR;

			if (strstr($file, $externalDir) && !strstr($file, $kenedoDir)) {
				return true;
			}

			$logLevel = 'deprecated';
		}
		else {
			$logLevel = 'php_error';
		}

		self::logPhpError($number, $message, $file, $line, $logLevel);

		return true;

	}

	/**
	 * Gives an error from outside ConfigBox to the handler KLog replaced, or back to PHP.
	 * @param int $number
	 * @param string $message
	 * @param string $file
	 * @param int $line
	 * @return bool
	 */
	static protected function handOnError($number, $message, $file, $line) {

		if (self::$previousErrorHandler === null) {
			return false;
		}

		// A handler that answers false asks PHP to carry on, the same as it would have without KLog.
		return (call_user_func(self::$previousErrorHandler, $number, $message, $file, $line) === false) ? false : true;

	}

	/**
	 * @param int $number
	 * @param string $message
	 * @param string $file
	 * @param int $line
	 * @param string $logLevel
	 * @return void
	 */
	static protected function logPhpError($number, $message, $file, $line, $logLevel) {

		self::log('PHP error (Type: '.self::getErrorTypeConstantName($number).', message: '.$message.', file: '.$file.', line: '.$line, $logLevel );

		// Log a backtrace in case system runs in debug mode or if error is an E_ERROR
		if (KenedoPlatform::p()->getDebug() || $number == E_ERROR) {
			ob_start();
			debug_print_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS);
			$trace = ob_get_clean();
			self::log("Backtrace:\n".$trace."\n\n", $logLevel);
		}

	}

	/**
	 * @return string The component directory with the system's directory separators
	 */
	static protected function getAppDir() {
		// Get the CB app dir
		$appDir = KenedoPlatform::p()->getComponentDir('com_configbox');
		// Replace any arbitrary dir separators with the system's DS
		$appDir = str_replace("\\", DIRECTORY_SEPARATOR, $appDir);
		$appDir = str_replace('/', DIRECTORY_SEPARATOR, $appDir);
		// Remove any adjacent dir separators
		return str_replace(DIRECTORY_SEPARATOR.DIRECTORY_SEPARATOR, DIRECTORY_SEPARATOR, $appDir);
	}

	/**
	 * @param string $file
	 * @return bool Whether the file is ConfigBox's (inside the component directory)
	 */
	static protected function isOwnFile($file) {
		return (bool) strstr((string) $file, self::getAppDir());
	}

	/**
	 * Logs exceptions
	 * @param Exception $exception
	 * @throws Exception
	 */
	static public function handleException($exception) {
		self::logException($exception);
		throw $exception;
	}

	static public function handleShutdown() {

		$error = error_get_last();

		if (!$error) {
			return;
		}

		$typesNotLogged = array(
			E_WARNING,
			E_NOTICE,
			2048, // Deprecated E_STRICT
			E_DEPRECATED,
			E_USER_DEPRECATED,
		);

		if (in_array($error['type'], $typesNotLogged)) {
			return;
		}

		// Log errors from non-CB files separately

		// Get the CB app dir
		$appDir = KenedoPlatform::p()->getComponentDir('com_configbox');
		// Replace any arbitrary dir separators with the system's DS
		$appDir = str_replace("\\", DIRECTORY_SEPARATOR, $appDir);
		$appDir = str_replace('/', DIRECTORY_SEPARATOR, $appDir);
		// Remove any adjacent dir separators
		$appDir = str_replace(DIRECTORY_SEPARATOR.DIRECTORY_SEPARATOR, DIRECTORY_SEPARATOR, $appDir);

		if (!strstr($error['file'], $appDir)) {
			$logLevel = 'php_platform_errors';
		}
		else {
			$logLevel = 'php_error';
		}

		self::log('PHP error (Type: '.self::getErrorTypeConstantName($error['type']).', message: '.$error['message'].', file: '.$error['file'].', line: '.$error['line'], $logLevel );

	}

	/**
	 * @param int $errorNumber
	 * @return int|string The E_* constant name or the error number if not found
	 */
	protected static function getErrorTypeConstantName($errorNumber) {
		return (isset(self::$errorCodes[$errorNumber])) ? self::$errorCodes[$errorNumber] : $errorNumber;
	}

}
