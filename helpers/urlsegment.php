<?php
defined('CB_VALID_ENTRY') or die();

use Rovexo\CbxCore\Cbx;
use Rovexo\CbxCore\Framework\Platform\HostCommerce;
use Rovexo\CbxCore\Framework\Platform\RecordPages;

/**
 * The URL segment a title gives when the admin leaves the segment empty (products, pages and product
 * lists, fillEmptyUrlSegments()): letters written in plain Latin, spaces as hyphens, lower case.
 *
 *   "Control cabinet Ström"  -> control-cabinet-stroem     (was control-cabinet-strm)
 *   "Größe und Tuch"         -> groesse-und-tuch           (was gre-und-tuch)
 *   "Szafa sterownicza Łódź" -> szafa-sterownicza-lodz
 *   "Шкаф управления"        -> shkaf-upravleniya
 *
 * Only an EMPTY segment is filled; a stored one is never changed, so no existing URL breaks. The one exception is
 * a segment that is exactly what the old way made of the title (renewLegacySegments(), update 3.8.360): it gets
 * the new one, and the old word redirects.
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

	/** The string types (a property's langType) of the URL segments */
	const TYPE_PRODUCT = 17;
	const TYPE_PAGE = 18;
	const TYPE_LIST = 19;

	/** The string type of a product list's title */
	const TYPE_LIST_TITLE = 20;

	/**
	 * A segment as typed, made usable: an address has no spaces, slashes, question marks or hashes in a
	 * word. Where the host keeps a page per record it is what the host itself would store as the page's name.
	 *
	 * @param string $segment
	 * @return string
	 */
	public static function clean($segment) {

		$segment = trim((string) $segment);

		if (Cbx::container()->has(RecordPages::class)) {
			return Cbx::get(RecordPages::class)->toAddressWord($segment);
		}

		return trim(preg_replace('#[\s/\\\\?\#&]+#u', '-', $segment), '-');
	}

	/**
	 * The segment for a product or a product list: the wanted word if it is free in that language, else the
	 * word with a number behind it (industry-2).
	 *
	 * Not free is a word that stands for a page of the shop (ConfigboxAddressWords), that another product or
	 * product list has as its segment, or that the host uses (InterfaceKenedoPlatform::isAddressWordTaken()).
	 *
	 * @param int    $type TYPE_PRODUCT or TYPE_LIST: what gets the segment
	 * @param string $segment
	 * @param string $languageTag
	 * @param int    $recordId 0 for a new record
	 * @return string
	 */
	public static function getFreeSegment($type, $segment, $languageTag, $recordId = 0) {

		$candidate = (string) $segment;
		$number = 1;

		while (self::isTaken($type, $candidate, $languageTag, $recordId)) {
			$number++;
			$candidate = $segment.'-'.$number;
		}

		return $candidate;
	}

	/**
	 * The segment for a language the record has no title in: made from the title in the store's default language, which
	 * is what the shop shows there. For a product and a product list it is one that is free in that language: nobody
	 * entered it, so nobody should have to correct it.
	 *
	 * @param int    $type TYPE_PRODUCT, TYPE_PAGE or TYPE_LIST
	 * @param object $data The record as it is stored, with its titles per language
	 * @param string $languageTag
	 * @return string '' when nothing is left of the title
	 */
	public static function fromMainTitle($type, $data, $languageTag) {

		$titleKey = KenedoLanguageHelper::getTranslationKey('title', KenedoLanguageHelper::getMainLanguageTag());
		$title = trim((string) ($data->$titleKey ?? ''));
		$segment = ((int) $type === self::TYPE_LIST && $title !== '') ? self::fromListTitle($title, $languageTag) : self::fromTitle($title, $languageTag);

		return ($segment === '' || (int) $type === self::TYPE_PAGE) ? (string) $segment : self::getFreeSegment($type, $segment, $languageTag, (int) ($data->id ?? 0));
	}

	/**
	 * @param int    $type TYPE_PRODUCT or TYPE_LIST
	 * @param string $segment
	 * @param string $languageTag
	 * @param int    $recordId
	 * @return bool
	 * @see getFreeSegment()
	 */
	public static function isTaken($type, $segment, $languageTag, $recordId = 0) {

		$isList = ((int) $type === self::TYPE_LIST);

		return ConfigboxAddressWords::isReserved($segment)
			|| self::findRecordId(self::TYPE_PRODUCT, $segment, $languageTag, $isList ? 0 : $recordId)
			|| self::findRecordId(self::TYPE_LIST, $segment, $languageTag, $isList ? $recordId : 0)
			|| KenedoPlatform::p()->isAddressWordTaken($segment, $languageTag, $isList ? 'list' : 'product', (int) $recordId);
	}

	/**
	 * Goes over the segments of a record that is about to be stored (its `label` fields): a new or changed
	 * one is cleaned and made free. The stored one stays as it is, whatever it looks like - it is a live
	 * address.
	 *
	 * @param int      $type      TYPE_PRODUCT or TYPE_LIST
	 * @param object   $data      The record's data, changed in place
	 * @param string[] $typedTags Languages whose segment a person typed. They hear about it when they get
	 *                            another one than they asked for.
	 * @return string[] What to tell that person, in their language (KenedoModel::addStoreNotice())
	 */
	public static function freeSegments($type, $data, array $typedTags = array()) {

		$id = (int) ($data->id ?? 0);
		$stored = self::getStoredSegments($type, $id);
		$languages = KenedoLanguageHelper::getActiveLanguages();
		$notices = array();

		foreach ($languages as $language) {

			$key = KenedoLanguageHelper::getTranslationKey('label', $language->tag);
			$wanted = (string) ($data->$key ?? '');

			if ($wanted === '' || $wanted === ($stored[$language->tag] ?? '')) {
				continue;
			}

			$cleaned = self::clean($wanted);

			if ($cleaned === '') {
				$cleaned = self::fromListTitle($wanted, $language->tag);
			}

			$data->$key = self::getFreeSegment($type, $cleaned, $language->tag, $id);

			if ($data->$key !== $cleaned && in_array($language->tag, $typedTags, true)) {

				$notice = ((int) $type === self::TYPE_LIST)
					? KText::sprintf('URL_SEGMENT_IN_USE_LIST', $cleaned, $data->$key)
					: KText::sprintf('URL_SEGMENT_IN_USE_PRODUCT', $cleaned, $data->$key);

				$notices[] = (count($languages) > 1) ? $language->label.': '.$notice : $notice;
			}
		}

		return $notices;
	}

	/**
	 * The languages whose `label` field is filled in: what a person typed, or left there.
	 *
	 * @param object $data
	 * @return string[]
	 */
	public static function getTypedLanguageTags($data) {

		$tags = array();

		foreach (KenedoLanguageHelper::getActiveLanguageTags() as $tag) {
			if (trim((string) ($data->{KenedoLanguageHelper::getTranslationKey('label', $tag)} ?? '')) !== '') {
				$tags[] = $tag;
			}
		}

		return $tags;
	}

	/**
	 * @param int $type
	 * @param int $recordId
	 * @return string[] language tag => segment, as stored now
	 */
	public static function getStoredSegments($type, $recordId) {

		if (!$recordId) {
			return array();
		}

		$db = KenedoPlatform::getDb();
		$db->setPreparedQuery("SELECT `language_tag`, `text` FROM `#__cbx_strings` WHERE `type` = :type AND `key` = :key", array('type' => (int) $type, 'key' => (int) $recordId));

		$segments = array();

		foreach ((array) $db->loadObjectList() as $row) {
			$segments[$row->language_tag] = (string) $row->text;
		}

		return $segments;
	}

	/**
	 * The record that has a segment in a language.
	 *
	 * @param int    $type One of the TYPE_ constants
	 * @param string $segment
	 * @param string $languageTag
	 * @param int    $exceptId A record that does not count
	 * @return int 0 for none
	 */
	public static function findRecordId($type, $segment, $languageTag, $exceptId = 0) {

		if ((string) $segment === '') {
			return 0;
		}

		$db = KenedoPlatform::getDb();
		$db->setPreparedQuery("
			SELECT `key` FROM `#__cbx_strings`
			WHERE `type` = :type AND `language_tag` = :languageTag AND `text` = :segment AND `key` != :exceptId
			ORDER BY `key` LIMIT 1", array('type' => (int) $type, 'languageTag' => (string) $languageTag, 'segment' => (string) $segment, 'exceptId' => (int) $exceptId));

		return (int) $db->loadResult();
	}

	/**
	 * Keeps account of the words a record had (#__cbx_oldlabels), so that its old addresses lead to the
	 * new one. Every word it ever had, for as long as the setting "Old Alias Lifetime" says.
	 *
	 * Called by the property that writes the segment (KenedoPropertyTranslatable::store()), in the same
	 * transaction: it hears of every change, whoever stores the record, and of none that failed.
	 *
	 * @param int    $type One of the TYPE_ constants
	 * @param int    $recordId
	 * @param string $languageTag
	 * @param string $former The word that was stored until now, '' for none
	 * @param string $current The word that is stored now, '' for none
	 */
	public static function keepFormerSegment($type, $recordId, $languageTag, $former, $current) {

		// Where the host shows the products they have addresses of its own
		if (Cbx::get(HostCommerce::class)->hostOwnsProductPages() || $former === $current) {
			return;
		}

		$db = KenedoPlatform::getDb();
		$params = array('type' => (int) $type, 'key' => (int) $recordId, 'languageTag' => (string) $languageTag);

		if ($former !== '' && mb_strlen($former) <= 255) {

			$productId = null;

			if ((int) $type === self::TYPE_PRODUCT) {
				$productId = (int) $recordId;
			}
			elseif ((int) $type === self::TYPE_PAGE) {
				$db->setPreparedQuery("SELECT `product_id` FROM `#__cbx_pages` WHERE `id` = :id", array('id' => (int) $recordId));
				$productId = (int) $db->loadResult();
			}

			// A word that is there already counts from now again
			$db->setPreparedQuery("
				REPLACE INTO `#__cbx_oldlabels` (`type`, `key`, `language_tag`, `label`, `created`, `prod_id`)
				VALUES (:type, :key, :languageTag, :label, :created, :productId)", $params + array('label' => $former, 'created' => time(), 'productId' => $productId));
			$db->query();
		}

		if ($current !== '') {
			$db->setPreparedQuery("DELETE FROM `#__cbx_oldlabels` WHERE `type` = :type AND `key` = :key AND `language_tag` = :languageTag AND `label` = :label", $params + array('label' => $current));
			$db->query();
		}
	}

	/**
	 * Forgets the words a record had, when it is deleted.
	 *
	 * @param int $type One of the TYPE_ constants
	 * @param int $recordId
	 */
	public static function forgetFormerSegments($type, $recordId) {
		$db = KenedoPlatform::getDb();
		$db->setPreparedQuery("DELETE FROM `#__cbx_oldlabels` WHERE `type` = :type AND `key` = :key", array('type' => (int) $type, 'key' => (int) $recordId));
		$db->query();
	}

	/**
	 * Who had a word before. Where several records did, the one that gave it up last; records that are not
	 * published do not count. Ask for the record that has the word NOW first (findRecordId()): it wins.
	 *
	 * @param int[]    $types One or more of the TYPE_ constants
	 * @param string   $segment
	 * @param string   $languageTag
	 * @param int|null $productId For pages: the product they belong to
	 * @return int[]|null [type, record id], NULL for nobody
	 */
	public static function findFormerOwner(array $types, $segment, $languageTag, $productId = null) {

		if ((string) $segment === '') {
			return null;
		}

		$params = array('types' => array_map('intval', $types), 'segment' => (string) $segment, 'languageTag' => (string) $languageTag);
		$query = "
			SELECT former.`type`, former.`key`
			FROM `#__cbx_oldlabels` AS former
			LEFT JOIN `#__cbx_products` AS product ON former.`type` = ".self::TYPE_PRODUCT." AND product.`id` = former.`key`
			LEFT JOIN `#__cbx_pages` AS page ON former.`type` = ".self::TYPE_PAGE." AND page.`id` = former.`key`
			LEFT JOIN `#__cbx_lists` AS list ON former.`type` = ".self::TYPE_LIST." AND list.`id` = former.`key`
			WHERE former.`type` IN (:types) AND former.`label` = :segment AND former.`language_tag` = :languageTag
				AND COALESCE(product.`published`, page.`published`, list.`published`, 0) = 1";

		if ($productId !== null) {
			$query .= " AND page.`product_id` = :productId";
			$params['productId'] = (int) $productId;
		}

		$db = KenedoPlatform::getDb();
		$db->setPreparedQuery($query." ORDER BY former.`created` DESC, former.`id` DESC LIMIT 1", $params);
		$row = $db->loadObject();

		return $row ? array((int) $row->type, (int) $row->key) : null;
	}

	/**
	 * Gives product lists a segment in each language they have a title but no segment in. What is there
	 * stays as it is, so a second run writes nothing.
	 *
	 * For lists that are not saved through their model: the migration, and the sample data's later
	 * languages.
	 *
	 * @param int[]|null    $listIds NULL for every list
	 * @param callable|null $getWanted function(int $listId, string $languageTag): string - a word to keep as it
	 *                      is, taken or not ('' for the one the title gives)
	 * @return int How many were written
	 */
	public static function fillMissingListSegments($listIds = null, $getWanted = null) {

		// Where the host shows the products it has the lists too
		if (Cbx::get(HostCommerce::class)->hostOwnsProductPages() || ($listIds !== null && !count($listIds))) {
			return 0;
		}

		$db = KenedoPlatform::getDb();
		$params = array('titleType' => self::TYPE_LIST_TITLE, 'segmentType' => self::TYPE_LIST);

		$query = "
			SELECT l.`id`, title.`language_tag`, title.`text` AS `title`
			FROM `#__cbx_lists` AS l
			INNER JOIN `#__cbx_strings` AS title ON title.`key` = l.`id` AND title.`type` = :titleType
			LEFT JOIN `#__cbx_strings` AS segment ON segment.`key` = l.`id` AND segment.`type` = :segmentType AND segment.`language_tag` = title.`language_tag`
			WHERE (segment.`text` IS NULL OR segment.`text` = '')";

		if ($listIds !== null) {
			$query .= " AND l.`id` IN (:listIds)";
			$params['listIds'] = array_map('intval', $listIds);
		}

		$db->setPreparedQuery($query." ORDER BY l.`id`, title.`language_tag`", $params);
		$missing = (array) $db->loadObjectList();

		foreach ($missing as $row) {

			$segment = $getWanted ? (string) call_user_func($getWanted, (int) $row->id, (string) $row->language_tag) : '';

			if ($segment === '') {
				$segment = self::getFreeSegment(self::TYPE_LIST, self::fromListTitle($row->title, $row->language_tag), $row->language_tag, (int) $row->id);
			}

			$db->setPreparedQuery("REPLACE INTO `#__cbx_strings` SET `type` = :type, `key` = :key, `language_tag` = :languageTag, `text` = :text",
				array('type' => self::TYPE_LIST, 'key' => (int) $row->id, 'languageTag' => (string) $row->language_tag, 'text' => $segment));
			$db->query();
		}

		return count($missing);
	}

	/**
	 * The segment the products' and pages' titles gave until 14 Dec 2026 (before fromTitle()): spaces as hyphens,
	 * every other letter outside A-Z dropped, lower case - "Höhenverstellbarer Schreibtisch" gave
	 * "hhenverstellbarer-schreibtisch". Kept to recognise such a segment (renewLegacySegments()).
	 *
	 * @param string $title
	 * @return string
	 */
	public static function fromTitleLegacy($title) {
		$text = str_replace(' ', '-', trim((string) $title));
		$text = preg_replace('/[^A-Za-z0-9\-]/', '', $text);
		return strtolower($text);
	}

	/**
	 * Products and pages whose segment is still the one the old way made from their title (fromTitleLegacy(), letters
	 * like ö simply dropped) get the one fromTitle() makes now ("hoehenverstellbarer-schreibtisch"). Only where the
	 * stored segment IS that old result: a segment someone typed stays. The old word is kept (keepFormerSegment()), so
	 * its address redirects to the new one. A product's new word that another record has gets a number
	 * (getFreeSegment()); a page's new word that another page of the product has is left alone. Not on Magento, which
	 * has addresses of its own.
	 *
	 * @param int[]|null $productIds Only these products and their pages; null for all
	 * @return array{0: string, 1: int, 2: string, 3: string, 4: string}[] What was renewed: [type, record id, language
	 *         tag, old segment, new segment] - type 'product' or 'page'
	 */
	public static function renewLegacySegments($productIds = null) {

		if (Cbx::get(HostCommerce::class)->hostOwnsProductPages() || ($productIds !== null && !count($productIds))) {
			return array();
		}

		$db = KenedoPlatform::getDb();
		$renewed = array();

		// Product titles are string type 1, page titles type 3
		foreach (array(array('product', self::TYPE_PRODUCT, 1, '#__cbx_products', 'id'), array('page', self::TYPE_PAGE, 3, '#__cbx_pages', 'product_id')) as $kind) {

			list($name, $segmentType, $titleType, $table, $productColumn) = $kind;

			$query = "
				SELECT r.`id`, r.`".$productColumn."` AS `product_id`, title.`language_tag`, title.`text` AS `title`, segment.`text` AS `segment`
				FROM `".$table."` AS r
				INNER JOIN `#__cbx_strings` AS title ON title.`key` = r.`id` AND title.`type` = :titleType
				INNER JOIN `#__cbx_strings` AS segment ON segment.`key` = r.`id` AND segment.`type` = :segmentType AND segment.`language_tag` = title.`language_tag`
				WHERE segment.`text` <> ''";
			$params = array('titleType' => $titleType, 'segmentType' => $segmentType);

			if ($productIds !== null) {
				$query .= " AND r.`".$productColumn."` IN (:productIds)";
				$params['productIds'] = array_map('intval', $productIds);
			}

			$db->setPreparedQuery($query." ORDER BY r.`id`, title.`language_tag`", $params);

			foreach ((array) $db->loadObjectList() as $row) {

				$old = (string) $row->segment;
				$title = (string) $row->title;

				// Only titles with letters the old way dropped, and only the segment it made of them
				if (!preg_match('/[^\x00-\x7F]/', $title) || $old !== self::fromTitleLegacy($title)) {
					continue;
				}

				$new = self::fromTitle($title, $row->language_tag);

				if ($new === '' || $new === $old) {
					continue;
				}

				if ($segmentType === self::TYPE_PRODUCT) {
					$new = self::getFreeSegment(self::TYPE_PRODUCT, $new, $row->language_tag, (int) $row->id);
				}
				else {
					$db->setPreparedQuery("SELECT COUNT(*) FROM `#__cbx_strings` AS s INNER JOIN `#__cbx_pages` AS p ON p.`id` = s.`key`
						WHERE s.`type` = :type AND s.`language_tag` = :tag AND s.`text` = :text AND p.`product_id` = :productId AND p.`id` <> :id",
						array('type' => self::TYPE_PAGE, 'tag' => (string) $row->language_tag, 'text' => $new, 'productId' => (int) $row->product_id, 'id' => (int) $row->id));
					if ((int) $db->loadResult() > 0) {
						continue;
					}
				}

				$db->setPreparedQuery("UPDATE `#__cbx_strings` SET `text` = :text WHERE `type` = :type AND `key` = :key AND `language_tag` = :tag",
					array('text' => $new, 'type' => $segmentType, 'key' => (int) $row->id, 'tag' => (string) $row->language_tag));
				$db->query();

				self::keepFormerSegment($segmentType, (int) $row->id, (string) $row->language_tag, $old, $new);

				$renewed[] = array($name, (int) $row->id, (string) $row->language_tag, $old, $new);
			}
		}

		if ($renewed) {
			// Texts are cached
			ConfigboxCacheHelper::purgeCache();
			// The host may keep the words as the names of its pages
			if (Cbx::container()->has(RecordPages::class)) {
				Cbx::get(RecordPages::class)->renewPages();
			}
		}

		return $renewed;
	}

	/**
	 * @param string $title
	 * @param string $languageTag
	 * @return string Never '': a title nothing is left of in plain Latin gives "list"
	 */
	public static function fromListTitle($title, $languageTag) {
		$segment = self::fromTitle($title, $languageTag);
		return ($segment === '') ? 'list' : $segment;
	}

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
