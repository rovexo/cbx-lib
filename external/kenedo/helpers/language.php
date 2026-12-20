<?php
class KenedoLanguageHelper {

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
				$db->setQuery("SELECT `language_tag` FROM `#__configbox_config` WHERE `id` = 1");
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
	 * @return object[] Objects holding language info, key is language tag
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
	 * Gets you an array with the tags of active languages
	 * @return string[] language tags in form of de-DE
	 */
	static function getActiveLanguageTags() {
		if (empty(self::$memoizedActiveLanguageTags)) {
			$db = KenedoPlatform::getDb();
			$query = "SELECT `tag` FROM `#__configbox_active_languages`";
			$db->setQuery($query);
			self::$memoizedActiveLanguageTags = $db->loadResultList();
		}
		return self::$memoizedActiveLanguageTags;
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
	 * @return object[]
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
	 * @return object[] holding language info, key is language tag
	 */
	static function getLanguages() {
		return self::getActiveLanguages();
	}

}