<?php
defined('CB_VALID_ENTRY') or die();

/**
 * The URL segment a title gives when the admin leaves the segment empty (products and pages,
 * fillEmptyUrlSegments()): letters written in plain Latin, spaces as hyphens, lower case.
 *
 *   "Control cabinet Ström"  -> control-cabinet-stroem     (was control-cabinet-strm)
 *   "Größe und Tuch"         -> groesse-und-tuch           (was gre-und-tuch)
 *   "Szafa sterownicza Łódź" -> szafa-sterownicza-lodz
 *   "Шкаф управления"        -> shkaf-upravleniya
 *
 * Only an EMPTY segment is filled; a stored one is never changed, so no existing URL breaks.
 *
 * THE TABLE comes first, on every platform: PHP's own transliteration (intl's Transliterator, iconv's
 * //TRANSLIT) differs between servers and writes ä as "a" or "?" - and a URL must come out the same
 * wherever it is made. German umlauts and ß follow the German way (ä ae, ö oe, ü ue, ß ss); a
 * language that writes them as plain vowels (Turkish, Hungarian, Finnish, Swedish, Estonian) gets
 * its own reading through the title's language tag. Russian follows the common passport style
 * (ж zh, х kh, ц ts, ч ch, ш sh, щ shch, ю yu, я ya). Whatever the table lacks goes to intl's
 * Transliterator if the server has it, and is left out otherwise.
 */
class ConfigboxUrlSegmentHelper {

	/**
	 * @param string $title       The title in that language
	 * @param string $languageTag The title's language (en-GB, tr-TR...) - decides how ä, ö, ü read
	 * @return string The segment; '' when nothing usable is left (the caller picks a fallback)
	 */
	public static function fromTitle($title, $languageTag = '') {

		$text = trim((string) $title);

		if ($text === '') {
			return '';
		}

		$text = strtr($text, self::getTable($languageTag));

		// What the table does not know: intl, where the server has it.
		if (preg_match('/[^\x00-\x7F]/', $text) && class_exists('Transliterator')) {
			$transliterator = Transliterator::create('Any-Latin; Latin-ASCII');
			if ($transliterator) {
				$converted = $transliterator->transliterate($text);
				if (is_string($converted)) {
					$text = $converted;
				}
			}
		}

		$text = strtolower($text);
		$text = preg_replace('/[\s_]+/', '-', $text);
		$text = preg_replace('/[^a-z0-9\-]/', '', $text);
		$text = preg_replace('/-{2,}/', '-', $text);

		return trim($text, '-');
	}

	/**
	 * @param string $languageTag
	 * @return string[] character => Latin letters
	 */
	protected static function getTable($languageTag) {

		$table = array(
			// German
			'ä' => 'ae', 'ö' => 'oe', 'ü' => 'ue', 'Ä' => 'Ae', 'Ö' => 'Oe', 'Ü' => 'Ue', 'ß' => 'ss', 'ẞ' => 'SS',
			// Danish, Norwegian, Icelandic
			'æ' => 'ae', 'Æ' => 'Ae', 'ø' => 'oe', 'Ø' => 'Oe', 'å' => 'aa', 'Å' => 'Aa', 'ð' => 'd', 'Ð' => 'D', 'þ' => 'th', 'Þ' => 'Th',
			// Polish
			'ą' => 'a', 'ć' => 'c', 'ę' => 'e', 'ł' => 'l', 'ń' => 'n', 'ś' => 's', 'ź' => 'z', 'ż' => 'z',
			'Ą' => 'A', 'Ć' => 'C', 'Ę' => 'E', 'Ł' => 'L', 'Ń' => 'N', 'Ś' => 'S', 'Ź' => 'Z', 'Ż' => 'Z',
			// Czech, Slovak
			'č' => 'c', 'ď' => 'd', 'ě' => 'e', 'ň' => 'n', 'ř' => 'r', 'š' => 's', 'ť' => 't', 'ů' => 'u', 'ž' => 'z', 'ľ' => 'l', 'ĺ' => 'l', 'ŕ' => 'r', 'ô' => 'o',
			'Č' => 'C', 'Ď' => 'D', 'Ě' => 'E', 'Ň' => 'N', 'Ř' => 'R', 'Š' => 'S', 'Ť' => 'T', 'Ů' => 'U', 'Ž' => 'Z', 'Ľ' => 'L', 'Ĺ' => 'L', 'Ŕ' => 'R', 'Ô' => 'O',
			// Hungarian
			'ő' => 'o', 'ű' => 'u', 'Ő' => 'O', 'Ű' => 'U',
			// Romanian
			'ă' => 'a', 'î' => 'i', 'ș' => 's', 'ş' => 's', 'ț' => 't', 'ţ' => 't', 'Ă' => 'A', 'Î' => 'I', 'Ș' => 'S', 'Ş' => 'S', 'Ț' => 'T', 'Ţ' => 'T',
			// Turkish
			'ğ' => 'g', 'Ğ' => 'G', 'ı' => 'i', 'İ' => 'I',
			// French, Spanish, Portuguese, Italian, Catalan
			'à' => 'a', 'á' => 'a', 'â' => 'a', 'ã' => 'a', 'À' => 'A', 'Á' => 'A', 'Â' => 'A', 'Ã' => 'A',
			'ç' => 'c', 'Ç' => 'C', 'è' => 'e', 'é' => 'e', 'ê' => 'e', 'ë' => 'e', 'È' => 'E', 'É' => 'E', 'Ê' => 'E', 'Ë' => 'E',
			'ì' => 'i', 'í' => 'i', 'ï' => 'i', 'Ì' => 'I', 'Í' => 'I', 'Ï' => 'I',
			'ñ' => 'n', 'Ñ' => 'N', 'ò' => 'o', 'ó' => 'o', 'õ' => 'o', 'Ò' => 'O', 'Ó' => 'O', 'Õ' => 'O',
			'ù' => 'u', 'ú' => 'u', 'û' => 'u', 'Ù' => 'U', 'Ú' => 'U', 'Û' => 'U', 'ý' => 'y', 'ÿ' => 'y', 'Ý' => 'Y',
			'œ' => 'oe', 'Œ' => 'Oe',
			// Russian (and the letters Ukrainian and Belarusian add)
			'а' => 'a', 'б' => 'b', 'в' => 'v', 'г' => 'g', 'д' => 'd', 'е' => 'e', 'ё' => 'e', 'ж' => 'zh', 'з' => 'z', 'и' => 'i',
			'й' => 'y', 'к' => 'k', 'л' => 'l', 'м' => 'm', 'н' => 'n', 'о' => 'o', 'п' => 'p', 'р' => 'r', 'с' => 's', 'т' => 't',
			'у' => 'u', 'ф' => 'f', 'х' => 'kh', 'ц' => 'ts', 'ч' => 'ch', 'ш' => 'sh', 'щ' => 'shch', 'ъ' => '', 'ы' => 'y', 'ь' => '',
			'э' => 'e', 'ю' => 'yu', 'я' => 'ya', 'і' => 'i', 'ї' => 'yi', 'є' => 'ye', 'ґ' => 'g', 'ў' => 'u',
			'А' => 'A', 'Б' => 'B', 'В' => 'V', 'Г' => 'G', 'Д' => 'D', 'Е' => 'E', 'Ё' => 'E', 'Ж' => 'Zh', 'З' => 'Z', 'И' => 'I',
			'Й' => 'Y', 'К' => 'K', 'Л' => 'L', 'М' => 'M', 'Н' => 'N', 'О' => 'O', 'П' => 'P', 'Р' => 'R', 'С' => 'S', 'Т' => 'T',
			'У' => 'U', 'Ф' => 'F', 'Х' => 'Kh', 'Ц' => 'Ts', 'Ч' => 'Ch', 'Ш' => 'Sh', 'Щ' => 'Shch', 'Ъ' => '', 'Ы' => 'Y', 'Ь' => '',
			'Э' => 'E', 'Ю' => 'Yu', 'Я' => 'Ya', 'І' => 'I', 'Ї' => 'Yi', 'Є' => 'Ye', 'Ґ' => 'G', 'Ў' => 'U',
			// Punctuation that reads as a word gap
			'&' => '-', '/' => '-', '+' => '-', '·' => '-', '–' => '-', '—' => '-',
		);

		// Languages that write ä, ö, ü (and å) as plain vowels in Latin text.
		$language = strtolower(substr((string) $languageTag, 0, 2));
		if (in_array($language, array('tr', 'hu', 'fi', 'sv', 'et'), true)) {
			$table = array_merge($table, array('ä' => 'a', 'ö' => 'o', 'ü' => 'u', 'Ä' => 'A', 'Ö' => 'O', 'Ü' => 'U', 'å' => 'a', 'Å' => 'A'));
		}

		return $table;
	}

}
