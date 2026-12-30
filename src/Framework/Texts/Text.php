<?php

namespace Rovexo\CbxCore\Framework\Texts;

use CbSettings;
use KenedoPlatform;
use KRequest;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Logging\Log as KLog;
use Rovexo\CbxCore\Framework\Texts\Languages as KenedoLanguageHelper;
use Rovexo\CbxCore\Framework\Texts\Text as KText;
use Throwable;

use function array_splice;
use function call_user_func_array;
use function count;
use function explode;
use function func_get_args;
use function in_array;
use function is_file;
use function is_string;
use function method_exists;
use function parse_ini_file;
use function rtrim;
use function str_replace;
use function strpos;
use function strtolower;
use function strtoupper;
use function strtr;
use function substr;
use function trim;

#[LegacyName('KText')]
class Text {

	/**
	 * @var bool Tells if KText has initialized already (got right language and has ini files loaded)
	 */
	protected static $isInitialized = false;

	/**
	 * @var array Holds all loaded strings grouped by language and key
	 */
	protected static $strings = array();
	
	/**
	 * @var string Format is en-GB
	 */
	protected static $languageTag = NULL;

	/**
	 * @var callable|null See setLanguageChooser()
	 */
	protected static $languageChooser = NULL;

	/**
	 * Who says which language a request is shown in before the platform is asked: the preview of a translation, which
	 * is in a language customers cannot choose yet. Asked once, with the request's first text.
	 *
	 * @param callable|null $chooser Returns a tag such as fr-FR, or '' for the usual language
	 */
	public static function setLanguageChooser($chooser) {
		self::$languageChooser = $chooser;
	}

	/**
	 * Determine and set language, load language files
	 */
	protected static function initIfNeeded() {

		if (self::$isInitialized == true) {
			return;
		}
		self::$isInitialized = true;

		$languageTag = self::getLanguageTag();

		// Load language files if not loaded already
		if (empty(self::$strings[$languageTag])) {

			$files = self::getLanguageFiles($languageTag);

			foreach ($files as $file) {
				self::load($file, $languageTag);
			}

		}

	}

	/**
	 * @param string $languageTag Language tag (format example de-DE)
	 */
	public static function setLanguage($languageTag, $evenIfInactive = false) {

		// Get CB's active languages
		$activeLanguages = KenedoLanguageHelper::getActiveLanguageTags();

		// If the language isn't an active CB language, then fall back to default language from CB settings
		// ($evenIfInactive: a pack the store has not switched on, read on purpose - the test task that
		// formats prices in every pack, say).
		if ($evenIfInactive == false && in_array($languageTag, $activeLanguages) == false) {
			$languageTag = CbSettings::getInstance()->get('language_tag');
		}

		// Load language files if not loaded already
		if (empty(self::$strings[$languageTag])) {

			$files = self::getLanguageFiles($languageTag);

			foreach ($files as $file) {
				self::load($file, $languageTag);
			}

		}

		self::$languageTag = $languageTag;

	}

	/**
	 * @return string Language tag is like en-GB
	 */
	public static function getLanguageTag() {

		if (empty(self::$languageTag)) {
			self::$languageTag = self::determineLanguage();
		}

		return self::$languageTag;

	}

	/**
	 * @return string First two letters of the language tag (lower case)
	 */
	public static function getLanguageCode() {

		$exp = explode('-', self::getLanguageTag());
		return strtolower($exp[0]);

	}

	/**
	 * @return string Last two letters of the language tag (lower case)
	 */
	static function getCountryCode() {

		$exp = explode('-', self::getLanguageTag());
		return strtoupper($exp[1]);

	}

	/**
	 * @return string The localized decimal symbol.
	 */
	public static function getDecimalSymbol() {
		self::initIfNeeded();
		return KText::_('DECIMAL_MARK','.');
	}

	/**
	 * @return string The localized digit grouping symbol (aka thousands separator).
	 */
	public static function getDigitGroupingSymbol() {
		self::initIfNeeded();
		return KText::_('DIGIT_GROUPING_SYMBOL',',');
	}

	/**
	 * Gives you a normalized (english notation) number from given localized notation.
	 * @param string|int|float $localizedNumber
	 * @return float|int
	 */
	public static function getNormalizedNumber($localizedNumber) {
		self::initIfNeeded();
		$normal = $localizedNumber;
		$normal = str_replace(self::getDigitGroupingSymbol(), '', $normal);
		$normal = str_replace(self::getDecimalSymbol(), '.', $normal);
		$normal = str_replace(' ', '', $normal);
		return $normal;
	}

	/**
	 * Gives you the localized notation of given normal number.
	 * Uses the current language's decimal symbol (does not group digits)
	 * @param float|int|string $normal
	 * @return string
	 */
	public static function getLocalizedNumber($normal) {
		self::initIfNeeded();
		$localizedNumber = (string)$normal;
		$localizedNumber = str_replace('.', self::getDecimalSymbol(), $localizedNumber);
		return $localizedNumber;
	}

	/**
	 * @return string language tag (format is de-DE)
	 */
	protected static function determineLanguage() {

		// A part of the component that shows this request in a language of its own, active or not
		if (self::$languageChooser !== NULL) {
			$chooser = self::$languageChooser;
			// What it asks may need a text itself: that one is in the usual language
			self::$languageChooser = NULL;
			try {
				$languageTag = (string) $chooser();
			}
			finally {
				self::$languageChooser = $chooser;
			}
			if ($languageTag !== '') {
				return $languageTag;
			}
		}

		$platform = KenedoPlatform::p();

		// Get CB's active languages
		$activeLanguages = KenedoLanguageHelper::getActiveLanguageTags();

		// A platform whose back office can be in another language than the website (WordPress: the person's profile)
		if (method_exists($platform, 'getBackOfficeLanguageTag')) {
			$languageTag = $platform->getBackOfficeLanguageTag();
			if ($languageTag !== '' && in_array($languageTag, $activeLanguages)) {
				return $languageTag;
			}
		}

		// Get the platform language
		$languageTag = $platform->getLanguageTag();

		// If the platform language isn't an active CB language, then fall back to default language from CB settings
		if (in_array($languageTag, $activeLanguages) == false) {
			$languageTag = CbSettings::getInstance()->get('language_tag');
		}

		return $languageTag;

	}

	/**
	 * Sooner or later we got to invent something that makes the files come from the component we work with.
	 * @param string $languageTag
	 * @return string[] Full file paths to the language files to load.
	 */
	protected static function getLanguageFiles($languageTag) {

		// en-GB is our fall-back, so we load english before the actual language (the actual language will write over it)
		$fallbackTag = 'en-GB';

		// Prepare the array of paths to load
		$files = array();

		$appDir = KenedoPlatform::p()->getComponentDir('com_configbox');

		$files[] = $appDir.'/language/'.$fallbackTag.'/frontend.ini';
		$files[] = $appDir.'/language/'.$languageTag.'/frontend.ini';

		// Figure if we deal with an admin page (careful, this means that an admin related page - like a record edit screen)
		// The name-based heuristic (controller/view starts with 'admin') covers the legacy admin views, but some
		// backend screens run under the admin application with a controller/view NOT prefixed 'admin' (e.g. the
		// Commerce 2 backend: quotes / salesorders / parties / addresses / commerce2switch). Those genuinely run in
		// the administrator app, so honour the actual area too — otherwise backend.ini never loads for them and their
		// labels render as raw upper-case keys. isAdminArea() is false on the site app, so this never fires on the front end.
		// 'backoffice' is the address of the administrators' own AI apps: on the site app, but it speaks of back-office records.
		$onAdminPage = ( KRequest::getString('controller', '') === 'backoffice' || ( KRequest::getString('controller') == NULL && KRequest::getString('view') == NULL) || strpos(KRequest::getString('controller', ''), 'admin') === 0 || strpos(KRequest::getString('view', ''), 'admin') === 0 || KenedoPlatform::p()->isAdminArea() );

		// Every English file before every file of the language: loaded as en-front, de-front, en-back, de-back,
		// the English backend.ini wrote over German front-end texts the German backend.ini does not repeat -
		// the customer area read "Awaiting acceptance" in German (a SEF page has no controller/view yet when
		// this runs, so it counts as an admin page).
		if ($onAdminPage) {
			array_splice($files, 1, 0, array($appDir.'/language/'.$fallbackTag.'/backend.ini'));
			$files[] = $appDir.'/language/'.$languageTag.'/backend.ini';
		}

		// Load frontend overrides
		$files[] = KenedoPlatform::p()->getDirCustomization() .'/language_overrides/'.$languageTag.'/overrides.ini';

		// Se which files exist and return those
		$filesToReturn = array();
		foreach ($files as $file) {
			if (is_file($file)) {
				$filesToReturn[] = $file;
			}
		}

		return $filesToReturn;

	}

	/**
	 * @param string $path Full path to the language ini file
	 * @param string|null $languageTag Language tag
	 * @return bool
	 */
	static function load($path, $languageTag) {

		if (is_file($path) == false) {
			KLog::log('Could not find language file in "'.$path.'".', 'error');
			return false;
		}
		
		$strings = parse_ini_file($path);
		
		if ($strings === false) {
			KLog::log('Language file in "'.$path.'" could not be processed. Please check if the syntax of the file is correct', 'error');
			return false;
		}

		foreach ($strings as $key=>$string) {
			// An ini value is one line; a text with line breaks (an e-mail body) writes them as \n.
			if (is_string($string) && strpos($string, '\n') !== false) {
				$string = str_replace('\n', "\n", $string);
			}
			self::$strings[$languageTag][$key] = $string;
		}

		return true;
		
	}

	/**
	 * @param string $key Key of translation (can be in any case)
	 * @param string|null $fallback Fallback text (in case translation is not found)
	 * @return string Localized text or fallback text
	 */
	static function _($key, $fallback = NULL) {

		self::initIfNeeded();

		$languageTag = self::getLanguageTag();

		// Do some normalization of problematic keys
		if ($key == 'CONFIGBOX_DATEFORMAT_PHP_DATE') {
			$key = 'KENEDO_DATEFORMAT_PHP_DATE';
		}
		if ($key == 'CB_STATE') {
			$key = 'STATE';
		}

		$plainKey = $key;
		$key = self::getIniKey($key);

		$keyWithoutColon = rtrim($key, ':');
		$hasTrailingColon = (substr($key, -1) == ':');

		if (isset(self::$strings[$languageTag][strtoupper($key)])) {
			return self::$strings[$languageTag][strtoupper($key)];
		}
		elseif ($hasTrailingColon && isset(self::$strings[$languageTag][strtoupper($keyWithoutColon)])) {
			return rtrim(self::$strings[$languageTag][strtoupper($keyWithoutColon)], ':').':';
		}
		elseif ($fallback !== NULL && is_string($fallback)) {
			return $fallback;
		}
		else {
			return $plainKey;
		}

	}

	/**
	 * What an ini file cannot hold in a key, and what stands in for it there.
	 *
	 * The English text IS the key, and PHP's ini parser gives up on the WHOLE file at a key holding
	 * one of these characters - every text of that language then shows in English, with nothing but
	 * a log line to say why (it happened to the German back office for months, over one '=').
	 * So a text may contain them, and its entry in a language file spells them out:
	 *
	 *     KText::_('"%s" is not a number.')   ->   __QUOT__%S__QUOT__ IS NOT A NUMBER.="..."
	 *
	 * build/language-audit.py applies the same table when it writes or checks language files.
	 *
	 * @var string[]
	 */
	protected static $iniKeyReplacements = array(
		'('  => '__POPEN__',
		')'  => '__PCLOSE__',
		'"'  => '__QUOT__',
		'='  => '__EQ__',
		'$'  => '__DLR__',
		';'  => '__SEMI__',
		'{'  => '__COPEN__',
		'}'  => '__CCLOSE__',
		'|'  => '__PIPE__',
		'&'  => '__AMP__',
		'~'  => '__TILDE__',
		'!'  => '__EXCL__',
		'['  => '__BOPEN__',
		']'  => '__BCLOSE__',
		'^'  => '__CARET__',
		"\r" => '',
		"\n" => '__NL__',
	);

	/**
	 * Words the ini parser reads as values, not as keys - a text that is exactly one of them (any
	 * case) is looked up as __WORD__<WORD>.
	 *
	 * @var string[]
	 */
	protected static $iniReservedWords = array('YES', 'NO', 'TRUE', 'FALSE', 'ON', 'OFF', 'NULL', 'NONE');

	/**
	 * The key a text is stored under in a language file (before uppercasing).
	 *
	 * @param string $key A text or key as passed to KText::_()
	 * @return string
	 * @see KText::$iniKeyReplacements
	 */
	static function getIniKey($key) {

		if (in_array(strtoupper(trim($key)), self::$iniReservedWords, true)) {
			return '__WORD__'.strtoupper(trim($key));
		}

		return strtr($key, self::$iniKeyReplacements);

	}

	/**
	 * @param string $key Key of translation (can be in any case), with sprintf placeholders
	 * @return string
	 */
	static function sprintf($key) {
		try {
			self::initIfNeeded();

			$funcArgs = func_get_args();

			if (count($funcArgs) > 0) {
				$funcArgs[0] = self::_($key);
				return call_user_func_array('sprintf', $funcArgs);
			}
			else {
				return self::_($key);
			}
		}
		catch (Throwable $e) {
			return $key;
		}
	}
	
}