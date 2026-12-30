<?php

namespace Rovexo\CbxCore\Framework\Texts;

use ConfigboxPlatformLanguageData;
use InterfaceKenedoPlatform;
use KenedoPlatform;
use Locale;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Texts\Languages as KenedoLanguageHelper;
use Rovexo\CbxCore\Framework\Texts\Text as KText;
use Throwable;

use function array_values;
use function class_exists;
use function function_exists;
use function in_array;
use function is_object;
use function mb_strtoupper;
use function mb_substr;
use function str_replace;
use function strcasecmp;
use function ucfirst;

#[LegacyName('KenedoLanguageHelper')]
class Languages {

	/**
	 * The form a language tag takes inside a record key or a form field name.
	 *
	 * A tag is written with a hyphen ("en-GB"), and a hyphen is not a legal identifier character in
	 * most languages a client might be written in - `record.title-en-GB` is a subtraction, not a
	 * property access, so every consumer had to fall back to bracket access or rename the key on the
	 * way out. Underscoring the tag at the point the key is built means the key is usable as-is,
	 * everywhere, and nothing downstream has to know it was ever otherwise.
	 *
	 * @param string $tag A language tag, e.g. "en-GB"
	 * @return string The same tag as a key fragment, e.g. "en_GB"
	 */
	public static function getTagKey($tag) {
		return str_replace('-', '_', $tag);
	}

	/**
	 * The record key a translatable property uses for one language, e.g. "title_en_GB".
	 *
	 * Kept here rather than on the property so that the read side, the write side, the API
	 * projection and anything generating a schema all derive the key the same way instead of each
	 * concatenating their own.
	 *
	 * @param string $propertyName
	 * @param string $tag
	 * @return string
	 */
	public static function getTranslationKey($propertyName, $tag) {
		return $propertyName . '_' . self::getTagKey($tag);
	}

	/**
	 * The language a tag names without its region: "en" for en-GB and en-US, "pt" for pt-BR and pt-PT.
	 *
	 * @param string $tag e.g. en-GB (en_GB is read the same)
	 * @return string e.g. en
	 */
	public static function getBaseLanguage($tag) {
		$parts = explode('-', str_replace('_', '-', (string) $tag));
		return strtolower($parts[0]);
	}

	/**
	 * The language tags a record from a product package carries for one translatable property, read off
	 * its keys (title_en_US -> en-US). A package says nothing else about its languages: it holds what the
	 * source site had active, which need not be what this site has.
	 *
	 * Only keys whose rest has the shape of a tag count (en_GB, sr_Latn_RS, es_419), so a property named
	 * like the start of another (title, title_short) is not mistaken for a language.
	 *
	 * @param array|object $transferRecord
	 * @param string       $propertyName
	 * @return string[] e.g. ['en-US', 'de-DE']
	 */
	public static function getTagsInTransferRecord($transferRecord, $propertyName) {

		$prefix = $propertyName . '_';
		$tags = array();

		foreach (array_keys((array) $transferRecord) as $key) {

			$key = (string) $key;

			if (strpos($key, $prefix) !== 0) {
				continue;
			}

			$tagKey = substr($key, strlen($prefix));

			if (preg_match('/^[a-z]{2,3}(?:_[A-Z][a-z]{3})?(?:_(?:[A-Z]{2}|[0-9]{3}))?$/', $tagKey)) {
				$tags[] = str_replace('_', '-', $tagKey);
			}

		}

		return $tags;

	}

	/**
	 * How texts in a product package's languages land on this site's active languages.
	 *
	 * A tag this site has active is taken as it is. A tag it does not have goes to the active tags of the
	 * same language (en-US -> en-GB, fr-CA -> fr-FR, pt-BR -> pt-PT and back), but only to those the
	 * package does not carry itself: the exact tag always wins over a fallback. A tag with no active tag
	 * of its language is missing - its texts have nowhere to go.
	 *
	 * The import (KenedoPropertyTranslatable::getDataFromTransferRecord) and the check that reports it
	 * (ConfigboxProductTransferValidationHelper) both ask this, so what the check says is what happens.
	 *
	 * @param string[] $packageTags Tags the package carries texts for
	 * @param string[] $activeTags  This site's active tags
	 * @return array{mapped: array<string, string[]>, missing: string[]} mapped: package tag => active tags it fills
	 */
	public static function getTransferLanguageMapping(array $packageTags, array $activeTags) {

		$packageTags = array_values(array_unique($packageTags));
		$activeTags = array_values($activeTags);

		$mapped = array();
		$missing = array();

		foreach ($packageTags as $packageTag) {

			if (in_array($packageTag, $activeTags, true)) {
				continue;
			}

			$sameLanguage = array();

			foreach ($activeTags as $activeTag) {
				if (self::getBaseLanguage($activeTag) === self::getBaseLanguage($packageTag)) {
					$sameLanguage[] = $activeTag;
				}
			}

			if (!$sameLanguage) {
				$missing[] = $packageTag;
				continue;
			}

			$targets = array_values(array_diff($sameLanguage, $packageTags));

			if ($targets) {
				$mapped[$packageTag] = $targets;
			}

		}

		return array('mapped' => $mapped, 'missing' => $missing);

	}


	protected static $activeLanguages;
	protected static $memoizedActiveLanguageTags;
	protected static $memoizedMainLanguageTag;

	/**
	 * Text types (a property's langType) that are part of an address: the URL segments of products,
	 * pages and product lists. They never fall back to the main language - the router looks a segment up in the language of
	 * the request, so an address built with another language's segment would not be found again.
	 */
	const TYPES_WITHOUT_FALLBACK = array(17, 18, 19);

	/**
	 * The language whose texts are shown where a text has no translation: the store's default language
	 * (setting `language_tag`) if it is active, else the first active one in the platform's order.
	 *
	 * Read with a query rather than through CbSettings, because the settings are themselves a record
	 * whose translatable fields ask this method.
	 *
	 * @return string e.g. en-GB, '' without any active language
	 */
	static function getMainLanguageTag() {

		if (self::$memoizedMainLanguageTag === NULL) {

			$activeTags = array_values((array) self::getActiveLanguageTags());

			// A store whose settings cannot be read (an install half done) takes the first language
			try {
				$db = KenedoPlatform::getDb();
				$db->setQuery("SELECT `language_tag` FROM `#__cbx_config` WHERE `id` = 1");
				$tag = (string) $db->loadResult();
			}
			catch (Throwable $e) {
				$tag = '';
			}

			if (!in_array($tag, $activeTags, true)) {
				$languages = array_values(self::getActiveLanguages());
				$tag = (string) ($languages[0]->tag ?? $activeTags[0] ?? '');
			}

			self::$memoizedMainLanguageTag = $tag;
		}

		return self::$memoizedMainLanguageTag;

	}

	/**
	 * The language to take a text from that is missing in $languageTag.
	 *
	 * @param int $type The text's type (a property's langType)
	 * @param string $languageTag
	 * @return string|null NULL when the text is to stay empty
	 */
	static function getFallbackLanguageTag($type, $languageTag) {

		if (in_array((int) $type, self::TYPES_WITHOUT_FALLBACK, true)) {
			return NULL;
		}

		$tag = self::getMainLanguageTag();

		return ($tag === '' || $tag === $languageTag) ? NULL : $tag;

	}

	/**
	 * Gets you the language info object by tag (e.g. en-GB). Careful: Get's you the language even if not an active one
	 * @param $tag
	 * @return object
	 * @see InterfaceKenedoPlatform::getLanguages()
	 */
	static function getLanguageByTag($tag) {
		$languages = KenedoPlatform::p()->getLanguages();
		return (!empty($languages[$tag])) ? $languages[$tag] : NULL;
	}

	/**
	 * Gets you an array of objects with all active languages
	 * What is active is defined in the ConfigBox configuration
	 *
	 * @return ConfigboxPlatformLanguageData[] Objects holding language info, key is language tag
	 */
	static function getActiveLanguages() {

		if (empty(self::$activeLanguages)) {
			$allLanguages = KenedoPlatform::p()->getLanguages();
			$activeTags = self::getActiveLanguageTags();
			self::$activeLanguages = array();

			foreach ($allLanguages as $language) {
				if (in_array($language->tag, $activeTags)) {
					self::$activeLanguages[$language->tag] = $language;
				}
			}
		}
		return self::$activeLanguages;

	}
	
	/**
	 * The active languages as a form shows them: the store's default language first, the others in the platform's order.
	 *
	 * @return ConfigboxPlatformLanguageData[] As getActiveLanguages()
	 */
	static function getFormLanguages() {
		$languages = self::getActiveLanguages();
		$mainTag = self::getMainLanguageTag();
		return isset($languages[$mainTag]) ? array($mainTag => $languages[$mainTag]) + $languages : $languages;
	}

	/**
	 * Gets you an array with the tags of active languages
	 * @return string[] language tags in form of de-DE
	 */
	static function getActiveLanguageTags() {
		if (empty(self::$memoizedActiveLanguageTags)) {
			$db = KenedoPlatform::getDb();
			$query = "SELECT `tag` FROM `#__cbx_active_languages`";
			$db->setQuery($query);
			self::$memoizedActiveLanguageTags = $db->loadResultList();
		}
		return self::$memoizedActiveLanguageTags;
	}

	/**
	 * Has the active languages read again. For whoever changes #__cbx_active_languages and goes on working in the
	 * same request.
	 *
	 * @return void
	 */
	static function forgetActiveLanguages() {
		self::$activeLanguages = NULL;
		self::$memoizedActiveLanguageTags = NULL;
		self::$memoizedMainLanguageTag = NULL;
	}

	/**
	 * A language's name in the language of the person reading (de: "Englisch", "Deutsch"), for the
	 * labels of translatable fields and the language switchers. The platform's own label is the
	 * language's English name ("English", "German") and stayed English in a German back office.
	 *
	 * The plain language name is enough as long as no other active language shares it; two variants
	 * of one language (en-GB and en-US, fr-FR and fr-CA) are told apart by their region. Without the
	 * intl extension, the platform's label.
	 *
	 * @param object|string $language A language object (getActiveLanguages()) or a tag
	 * @param string|null   $inTag    Language to name it in - the current one when left out
	 * @return string
	 */
	static function getLabel($language, $inTag = NULL) {

		$tag = is_object($language) ? (string) $language->tag : (string) $language;
		$platformLabel = (is_object($language) && !empty($language->label)) ? (string) $language->label : $tag;

		if (!class_exists('Locale') || $tag === '') {
			return $platformLabel;
		}

		$inLocale = str_replace('-', '_', ($inTag !== NULL) ? $inTag : KText::getLanguageTag());
		$locale = str_replace('-', '_', $tag);
		$primary = (string) Locale::getPrimaryLanguage($locale);

		$sharesLanguage = false;
		foreach (self::getActiveLanguageTags() as $otherTag) {
			$other = str_replace('-', '_', (string) $otherTag);
			if ($other !== $locale && (string) Locale::getPrimaryLanguage($other) === $primary) {
				$sharesLanguage = true;
				break;
			}
		}

		$name = $sharesLanguage ? (string) Locale::getDisplayName($locale, $inLocale) : (string) Locale::getDisplayLanguage($locale, $inLocale);

		// ICU answers with the code itself when it knows no name
		if ($name === '' || strcasecmp($name, $primary) === 0 || strcasecmp($name, $locale) === 0) {
			return $platformLabel;
		}

		return function_exists('mb_strtoupper') ? mb_strtoupper(mb_substr($name, 0, 1)).mb_substr($name, 1) : ucfirst($name);
	}

	/**
	 * Gets you all languages of the platform
	 *
	 * @deprecated Use KenedoPlatform::p()->getLanguages() instead
	 * @return ConfigboxPlatformLanguageData[]
	 */
	static function getAllLanguages() {
		return KenedoPlatform::p()->getLanguages();
	}

	/**
	 * Gets you an array of objects with all active languages
	 * What is active is defined in the ConfigBox configuration
	 *
	 * @deprecated Use KenedoLanguageHelper::getActiveLanguages() instead
	 * @see KenedoLanguageHelper::getActiveLanguages
	 * @return ConfigboxPlatformLanguageData[] holding language info, key is language tag
	 */
	static function getLanguages() {
		return self::getActiveLanguages();
	}

}