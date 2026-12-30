<?php

namespace Rovexo\CbxCore\Framework\Time;

use DateTime;
use DateTimeZone;
use Exception;
use KenedoPlatform;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Texts\Text as KText;
use Rovexo\CbxCore\Framework\Time\Times as KenedoTimeHelper;

use function call_user_func;
use function gmdate;
use function intval;
use function is_numeric;
use function is_string;
use function strtolower;

/**
 * Class KenedoTimeHelper
 * What's important to know about Configbox dealing with time is that it stores any time in a normalized timezone (UTC)
 * and here are methods to convert to the user's timezone conveniently.
 */
#[LegacyName('KenedoTimeHelper')]
class Times {

	/**
	 * @var string $normalizedTimeZoneName Valid timezone name
	 * @see DateTimeZone
	 */
	static $outputTimeZoneName = '';

	/**
	 * @var DateTimeZone
	 */
	static $outputTimeZone;

	/**
	 * @var string $normalizedTimeZoneName Valid timezone name
	 * @see DateTimeZone
	 */
	static $normalizedTimeZoneName = 'UTC';

	/**
	 * @var DateTimeZone
	 */
	static $normalizedTimeZone;

	/**
	 * @var callable|null Answers "which zone does the reader of this request see times in" - registered by the
	 * application (ConfigBox: ConfigboxTimeZoneHelper::getReaderZoneName). Asked once, lazily, the first time a
	 * time is formatted; without one the platform's user zone is used.
	 */
	protected static $outputTimeZoneResolver = null;

	/**
	 * Registers the callable that names the reader's zone (see $outputTimeZoneResolver). Forgets a zone already
	 * resolved, so the next formatted time asks again.
	 * @param callable|null $resolver Returns a zone name DateTimeZone accepts, or '' to fall back to the platform's
	 */
	public static function setOutputTimeZoneResolver($resolver) {
		self::$outputTimeZoneResolver = $resolver;
		self::$outputTimeZone = null;
	}

	/**
	 * The current time in UTC - what every stored time is written as. Use this instead of date(), which writes
	 * the server's zone (php.ini's date.timezone - Europe/Vienna on the dev boxes, anything on a client server).
	 * @param string $format date() format, default the MySQL DATETIME form
	 * @param int|null $timestamp A Unix timestamp to format instead of now
	 * @return string
	 */
	public static function nowUtc($format = 'Y-m-d H:i:s', $timestamp = null) {
		return ($timestamp === null) ? gmdate($format) : gmdate($format, (int) $timestamp);
	}

	/**
	 * The zone name the reader of this request sees times in.
	 * @return string
	 */
	public static function getOutputTimeZoneName() {
		self::initOutputTimeZone();
		return self::$outputTimeZone->getName();
	}

	/**
	 * Sets the output zone from the resolver (or the platform) if it was not set yet.
	 */
	protected static function initOutputTimeZone() {

		if (self::$outputTimeZone) {
			return;
		}

		$name = '';
		if (self::$outputTimeZoneResolver) {
			try {
				$name = (string) call_user_func(self::$outputTimeZoneResolver);
			}
			catch (Exception $e) {
				$name = '';
			}
		}

		if ($name === '' || !self::isValidTimeZoneName($name)) {
			$name = KenedoPlatform::p()->getUserTimezoneName();
		}

		if (!self::isValidTimeZoneName($name)) {
			$name = 'UTC';
		}

		self::setOutputTimeZoneName($name);
	}

	/**
	 * @param string $name
	 * @return bool Whether PHP knows the zone (an IANA name such as Europe/Vienna, or UTC)
	 */
	public static function isValidTimeZoneName($name) {
		if (!is_string($name) || $name === '') {
			return false;
		}
		try {
			new DateTimeZone($name);
			return true;
		}
		catch (Exception $e) {
			return false;
		}
	}

	/**
	 * Takes a stored (UTC) time and returns it in the given zone - for a reader who is not the one making the
	 * request: the recipient of an e-mail, the customer a PDF is for. Does not touch the request's output zone.
	 *
	 * @param string $timeString Anything DateTime accepts, or a Unix timestamp
	 * @param string $format As getFormatted(); the keywords of getFormat() work
	 * @param string $timeZoneName Zone to show the time in; '' for the reader of the request
	 * @param bool $withZone Append the zone's abbreviation ("14:05 CET"), where the reader cannot know which zone is meant
	 * @return string
	 */
	public static function getFormattedIn($timeString, $format = '', $timeZoneName = '', $withZone = false) {

		if ($timeZoneName === '' || !self::isValidTimeZoneName($timeZoneName)) {
			$timeZoneName = self::getOutputTimeZoneName();
		}

		if (!self::$normalizedTimeZone) {
			self::setNormalizedTimeZoneName(self::$normalizedTimeZoneName);
		}

		$format = self::getFormat($format);
		$timeString = self::getTimeString($timeString);

		try {
			$time = new DateTime($timeString, self::$normalizedTimeZone);
			$time->setTimezone(new DateTimeZone($timeZoneName));
		}
		catch (Exception $e) {
			return '';
		}

		$formatted = $time->format($format);

		if ($withZone) {
			$formatted .= ' '.self::getZoneAbbreviation($time);
		}

		return $formatted;
	}

	/**
	 * The short name of a zone at a moment ("CET", "EDT"). PHP has abbreviations only for some zones and writes
	 * "+03" for the rest - shown as "UTC+03" so it still reads as a zone.
	 * @param DateTime $time
	 * @return string
	 */
	public static function getZoneAbbreviation(DateTime $time) {
		$abbreviation = $time->format('T');
		if ($abbreviation === '' || $abbreviation[0] === '+' || $abbreviation[0] === '-') {
			$abbreviation = 'UTC'.$time->format('P');
			if ($abbreviation === 'UTC+00:00') {
				$abbreviation = 'UTC';
			}
		}
		return $abbreviation;
	}

	/**
	 * Sets the output timezone
	 * @param string $timeZoneName A timezone name that DateTimeZone::__construct accepts
	 */
	public static function setOutputTimeZoneName($timeZoneName = '') {
		if ($timeZoneName) {
			self::$outputTimeZoneName = $timeZoneName;
		}
		self::$outputTimeZone = new DateTimeZone(self::$outputTimeZoneName);
	}

	/**
	 * Sets the timezone that normalized times shall have
	 * @param string $timeZoneName A timezone name that DateTimeZone::__construct accepts
	 */
	public static function setNormalizedTimeZoneName($timeZoneName = '') {
		if ($timeZoneName) {
			self::$normalizedTimeZoneName = $timeZoneName;
		}
		self::$normalizedTimeZone = new DateTimeZone(self::$normalizedTimeZoneName);
	}

	/**
	 * Takes a 'normalized' time string and returns it in the output timezone in any format.
	 *
	 * @param string $timeString Anything that DateTime::__construct accepts
	 * @param string $format Anything that Datetime::format accepts (empty to use the current language's default format)
	 * @see KenedoTimeHelper::getFormat for a few convenience keywords for $format
	 * @return string
	 */
	public static function getFormatted($timeString = 'NOW', $format = '') {

		// The reader's zone (resolver, else the platform's user zone) if it wasn't set already
		self::initOutputTimeZone();

		// Set the normalized time zone if wasn't set already
		if (!self::$normalizedTimeZone) {
			self::setNormalizedTimeZoneName(self::$normalizedTimeZoneName);
		}

		$format = self::getFormat($format);
		$timeString = self::getTimeString($timeString);

		try {
			$time = new DateTime($timeString, self::$normalizedTimeZone );
			$time->setTimezone(self::$outputTimeZone);
		}
		catch(Exception $e) {
			return '';
		}
		$formatted = $time->format($format);

		return $formatted;

	}

	/**
	 * Takes a time string in the output timezone and converts it in the normalized timezone in the specified format.
	 * @param string $timeString
	 * @param string $format
	 * @return string
	 */
	public static function getNormalizedTime($timeString = 'NOW', $format = '') {

		// The reader's zone (resolver, else the platform's user zone) if it wasn't set already
		self::initOutputTimeZone();

		// Set the normalized time zone if wasn't set already
		if (!self::$normalizedTimeZone) {
			self::setNormalizedTimeZoneName(self::$normalizedTimeZoneName);
		}

		$format = self::getFormat($format);
		$timeString = self::getTimeString($timeString);

		try {
			$time = new DateTime($timeString, self::$outputTimeZone );
			$time->setTimezone( self::$normalizedTimeZone );
			$formatted = $time->format($format);
		}
		catch(Exception $e) {
			return '';
		}
		return $formatted;
	}

	/**
	 * Formats a time string (and does no timezone conversion)
	 * @param string $timeString
	 * @param string $format
	 * @return string
	 */
	public static function getFormattedOnly($timeString = 'now', $format = '') {

		// No zone conversion here, so the reader's zone is not needed

		// Set the normalized time zone if wasn't set already
		if (!self::$normalizedTimeZone) {
			self::setNormalizedTimeZoneName(self::$normalizedTimeZoneName);
		}

		$format = self::getFormat($format);
		$timeString = self::getTimeString($timeString);

		try {
			$time = new DateTime($timeString, self::$normalizedTimeZone );
		}
		catch(Exception $e) {
			return '';
		}

		$formatted = $time->format($format);

		return $formatted;

	}

	/**
	 * Alters the time string used in a few functions above. Currently just makes timestamps understandable to DateTime
	 * @param string $string Valid time string
	 * @return string
	 */
	protected static function getTimeString($string) {

		if (is_numeric($string)) {
			$string = '@'.intval($string);
		}

		return $string;
	}

	/**
	 * Alters the format used in the public functions above. Makes keywords into placeholders or sets the default format.
	 * @param string $format
	 * @return string
	 */
	protected static function getFormat($format) {

		if (strtolower($format) == 'datetime') {
			$format = "Y-m-d H:i:s";
		}

		if (strtolower($format) == 'date') {
			$format = KText::_('KENEDO_DATEFORMAT_PHP_DATE', 'Y-m-d');
		}

		if (strtolower($format) == 'timestamp') {
			$format = "U";
		}

		if (empty($format)) {
			$format = KText::_('KENEDO_DATEFORMAT_PHP_DATE_AND_TIME', 'Y-m-d H:i');
		}

		return $format;

	}

}