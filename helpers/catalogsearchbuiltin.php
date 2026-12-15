<?php
defined('CB_VALID_ENTRY') or die();

/**
 * The catalog search every platform has: scores the search documents themselves, in PHP.
 *
 * It reads exactly what a host's index is fed (ConfigboxSearchIndexHelper::getDocument()), so a store's
 * own fields and searchable child-entry properties are found here too, with their context and boost -
 * on WordPress and Magento today, and on Joomla when Smart Search is off or finds nothing.
 *
 * Scoring follows the host's model so results agree in spirit: each word found in a field adds the
 * field's context multiplier (Joomla's defaults - title 1.7, text 0.7, meta 1.2, path 2.0, misc 0.3)
 * times its boost. Words of four letters or more match as substrings ("bench" finds the workbench),
 * which an assistant's paraphrases need; shorter ones only as whole words, or "in" would match half the
 * catalog's descriptions.
 *
 * Assistants send phrases ("a table in oak for the kitchen"), not keywords, and this scorer knows no
 * stop words in any language. So a word counts less the more products it occurs in (inverse document
 * frequency): one found in every product adds almost nothing, one found in a single product counts in
 * full - the filler words drown nothing, whatever the language.
 *
 * Cost grows with the catalog: building every product's document for a language takes a few queries
 * per product - seconds on a catalog of hundreds. So the scorer's texts are built once and kept in
 * ConfigBox's own cache (APCu or the file cache) across requests, until the catalog changes:
 * - every change the search index hears of (ConfigboxSearchIndexHelper::requestUpdate()) calls
 *   invalidate(), which writes a new stamp to a file every process reads, web and CLI alike. The
 *   stamp is part of the cache key, so a CLI import empties the web workers' APCu copy as well,
 *   although it cannot reach that memory itself;
 * - a cache purge (every admin save, configbox:cache:clear) drops them with everything else.
 * A store whose custom search fields (onConfigboxGetSearchIndexFields) come from data ConfigBox does
 * not store calls invalidate() after changing that data. A host with a real index should register
 * its own provider anyway.
 */
class ConfigboxCatalogSearchBuiltinProvider implements ConfigboxCatalogSearchProvider {

	const CONTEXT_MULTIPLIERS = array(
		'title' => 1.7,
		'text' => 0.7,
		'meta' => 1.2,
		'path' => 2.0,
		'misc' => 0.3,
	);

	/**
	 * @var array[] Memo for this process: languageTag => productId => array of field texts (lower case)
	 *   with their weight. Belongs to the stamp in $documentsStamp.
	 */
	protected static $documents = array();

	/**
	 * @var string|null The stamp $documents were read under
	 */
	protected static $documentsStamp = null;

	public function getName() {
		return 'builtin';
	}

	public function isAvailable() {
		return true;
	}

	public function search($query, $languageTag, $limit) {

		$words = self::getWords($query);

		if (!count($words)) {
			return array();
		}

		$texts = $this->getWeightedTexts($languageTag);
		$productCount = count($texts);

		// Per word: the products it occurs in, with the weight it earns in each.
		$wordScores = array();

		foreach ($words as $word) {

			$pattern = mb_strlen($word, 'UTF-8') < 4 ? '/(?<![\p{L}\p{N}])'.preg_quote($word, '/').'(?![\p{L}\p{N}])/u' : null;

			foreach ($texts as $productId => $fields) {

				$score = 0.0;

				foreach ($fields as $field) {
					$found = $pattern ? preg_match($pattern, $field['text']) === 1 : mb_strpos($field['text'], $word) !== false;
					if ($found) {
						$score += $field['weight'];
					}
				}

				if ($score > 0) {
					$wordScores[$word][$productId] = $score;
				}

			}

		}

		$scores = array();

		foreach ($wordScores as $word => $products) {

			// 1 + ln(N / df): a word in every product still counts once, a rare one up to several times.
			$rarity = 1 + log($productCount / count($products));

			foreach ($products as $productId => $score) {
				$scores[$productId] = ($scores[$productId] ?? 0) + $score * $rarity;
			}

		}

		arsort($scores);

		$hits = array();

		foreach (array_slice($scores, 0, max(1, (int) $limit), true) as $productId => $score) {
			$hits[] = array('productId' => (int) $productId, 'score' => round($score, 2));
		}

		return $hits;

	}

	/**
	 * The query's words, lower case. One-character words are dropped - a stray "a" would match most of
	 * the catalog and drown the words that mean something; two-character ones (sizes, codes) stay.
	 *
	 * @param string $query
	 * @return string[]
	 */
	public static function getWords($query) {

		$words = preg_split('/[^\p{L}\p{N}]+/u', mb_strtolower((string) $query, 'UTF-8'), -1, PREG_SPLIT_NO_EMPTY);

		if (!is_array($words)) {
			return array();
		}

		return array_values(array_unique(array_filter($words, function($word) {
			return mb_strlen($word, 'UTF-8') > 1;
		})));

	}

	/**
	 * @param string $languageTag
	 * @return array[] productId => list of array('text' => string, 'weight' => float)
	 * @throws Exception
	 */
	protected function getWeightedTexts($languageTag) {

		// Read BEFORE building: a change that lands while this request builds writes a new stamp, and the
		// texts built from the old state go into the cache under the old one, where nobody looks.
		$stamp = self::getStamp();

		if ($stamp !== self::$documentsStamp) {
			self::$documents = array();
			self::$documentsStamp = $stamp;
		}

		if (isset(self::$documents[$languageTag])) {
			return self::$documents[$languageTag];
		}

		// Only the store's languages go into the persistent cache. The tag arrives from a tool call, and
		// the file cache makes the key a path: any other tag is answered, but not kept.
		$cacheable = in_array($languageTag, ConfigboxSearchIndexHelper::getLanguageTags(), true);
		$cacheKey = self::getCacheKey($stamp, $languageTag);

		$texts = $cacheable ? ConfigboxCacheHelper::getFromCache($cacheKey) : null;

		if (!is_array($texts)) {

			$texts = $this->buildWeightedTexts($languageTag);

			if ($cacheable) {
				ConfigboxCacheHelper::writeToCache($cacheKey, $texts);
			}

		}

		self::$documents[$languageTag] = $texts;

		return $texts;

	}

	/**
	 * @param string $languageTag
	 * @return array[] productId => list of array('text' => string, 'weight' => float)
	 * @throws Exception
	 */
	protected function buildWeightedTexts($languageTag) {

		$texts = array();

		foreach (ConfigboxSearchIndexHelper::getIndexableProductIds() as $productId) {

			$document = ConfigboxSearchIndexHelper::getDocument($productId, $languageTag, false);

			if (!$document) {
				continue;
			}

			foreach ($document['fields'] as $field) {
				$texts[$productId][] = array(
					'text' => mb_strtolower(implode(' ', $field['values']), 'UTF-8'),
					'weight' => (self::CONTEXT_MULTIPLIERS[$field['context']] ?? 1.0) * $field['boost'],
				);
			}

		}

		return $texts;

	}

	/**
	 * @param string $stamp
	 * @param string $languageTag One of ConfigboxSearchIndexHelper::getLanguageTags()
	 * @return string
	 */
	protected static function getCacheKey($stamp, $languageTag) {
		return 'catalogsearch.builtin.'.md5($stamp).'.'.$languageTag;
	}

	/**
	 * The catalog's search revision, as every process sees it: read from the file on each call, because
	 * a long-lived process (the MCP dispatcher) has to notice a change another process made.
	 *
	 * @return string '0' until the first change
	 */
	protected static function getStamp() {
		$file = self::getStampFile();
		clearstatcache(true, $file);
		$stamp = is_file($file) ? trim((string) @file_get_contents($file)) : '';
		return ($stamp !== '') ? $stamp : '0';
	}

	/**
	 * @return string Next to ConfigBox's cache generation file, outside the cache dir a purge removes
	 */
	protected static function getStampFile() {
		return KenedoPlatform::p()->getDirCache().'/configbox_catalogsearch_stamp';
	}

	/**
	 * The catalog changed: the texts kept for searching are stale, in this process and in every other.
	 *
	 * Called for every change the search index hears of (ConfigboxSearchIndexHelper::requestUpdate() and,
	 * once more after the request's writes committed, flushPendingUpdates()). Public for a store's own
	 * code: call it after changing data that only a custom search field reads.
	 *
	 * @return void
	 */
	public static function invalidate() {

		$oldStamp = self::getStamp();

		self::forget();

		$file = self::getStampFile();

		if (@file_put_contents($file, uniqid('', true)) === false) {
			KLog::log('Catalog search: could not write "'.$file.'". Searches may answer from texts read before the last catalog change until the next cache clear. Make the directory writable for both the web server and CLI users.', 'error');
			return;
		}

		// Tidy up what this backend kept under the old stamp. Not needed for correctness - nobody asks
		// for the old key again - but the file cache would otherwise pile up one copy per change.
		foreach (ConfigboxSearchIndexHelper::getLanguageTags() as $languageTag) {
			ConfigboxCacheHelper::deleteFromCache(self::getCacheKey($oldStamp, $languageTag));
		}

	}

	/**
	 * Drops what this process holds, leaving the shared cache alone. Part of
	 * ConfigboxCacheHelper::forgetProcessCache().
	 *
	 * @return void
	 */
	public static function forget() {
		self::$documents = array();
		self::$documentsStamp = null;
	}

}
