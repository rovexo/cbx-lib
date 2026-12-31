<?php
class ConfigboxWordpressHelper {

	static function renewPages() {

		// A language that became active: records nobody translated need a word there too
		\Rovexo\CbxCore\Cbx::get(\Rovexo\CbxCore\Catalog\Translation\WebAddresses::class)->complete();

		$products = KenedoModel::getModel('ConfigboxModelProducts')->getRecords();
		foreach ($products as $product) {
			self::makePageForProduct($product);
		}
		$pages = KenedoModel::getModel('ConfigboxModelPages')->getRecords();
		foreach ($pages as $page) {
			self::makePageForConfiguratorPage($page);
		}
		$lists = KenedoModel::getModel('ConfigboxModelLists')->getRecords();
		foreach ($lists as $list) {
			self::makePageForList($list);
		}
		$config = KenedoModel::getModel('ConfigboxModelConfig')->getRecord(1);
		self::makePageForAccount($config);
		self::makePageForCart($config);
	}

	/**
	 * The languages a record gets a hidden post in: the store's default language, then every language
	 * that is active in ConfigBox and that the website has (one, unless a language plugin makes it more -
	 * KenedoPlatformWordpress::getLanguages()).
	 *
	 * @return string[]
	 */
	static function getPostLanguageTags() {
		$defaultTag = (string) CbSettings::getInstance()->get('language_tag');
		return array_values(array_unique(array_merge(array($defaultTag), array_keys(KenedoLanguageHelper::getActiveLanguages()))));
	}

	/**
	 * A translatable field's text in a language; where it is not translated, the default language's.
	 *
	 * @param object $record
	 * @param string $field
	 * @param string $languageTag
	 * @return string
	 */
	protected static function getText($record, $field, $languageTag) {

		foreach (array($languageTag, CbSettings::getInstance()->get('language_tag')) as $tag) {
			$key = KenedoLanguageHelper::getTranslationKey($field, $tag);
			if (isset($record->$key) && trim((string) $record->$key) !== '') {
				return (string) $record->$key;
			}
		}

		return '';
	}

	/**
	 * Brings the hidden posts of a record up to date: one per language.
	 *
	 * A post that is there is updated, not made again, so that it keeps its ID: menu entries, SEO plugins and
	 * the like refer to it. Posts in languages the website no longer has, and surplus ones, are deleted.
	 *
	 * language_tag goes in with the post (meta_input), on updates too: WordPress makes post_name unique
	 * over all languages (desk, desk-2), and a language plugin whose addresses differ by more than the
	 * post name (/en/desk, /de/desk) can only let the second one keep its name - on the filter
	 * wp_insert_post_data - if it knows the post's language by then.
	 *
	 * @param string $postType
	 * @param string $metaKey The meta key that names the record (cb_product_id, type ...)
	 * @param string|int $metaValue
	 * @param callable $getPost function(string $languageTag): array with post_title, post_status, post_name, post_content
	 */
	protected static function replacePosts($postType, $metaKey, $metaValue, $getPost) {

		$languageTags = self::getPostLanguageTags();
		$existing = array();

		foreach (self::getPostIdsOfRecord($postType, $metaKey, $metaValue) as $id) {
			$languageTag = (string) get_post_meta($id, 'language_tag', true);
			if (in_array($languageTag, $languageTags, true) && empty($existing[$languageTag])) {
				$existing[$languageTag] = $id;
			}
			else {
				wp_delete_post($id, true);
			}
		}

		foreach ($languageTags as $languageTag) {
			$post = call_user_func($getPost, $languageTag);
			$post['post_type'] = $postType;
			$post['meta_input'] = array($metaKey => $metaValue, 'language_tag' => $languageTag);
			if (!empty($existing[$languageTag])) {
				$post['ID'] = $existing[$languageTag];
				wp_update_post($post, true);
			}
			else {
				wp_insert_post($post, true);
			}
		}

	}

	/**
	 * The hidden posts of a record in all languages, the oldest first.
	 *
	 * @param string $postType
	 * @param string $metaKey
	 * @param string|int $metaValue
	 * @return int[]
	 */
	protected static function getPostIdsOfRecord($postType, $metaKey, $metaValue) {
		$db = KenedoPlatform::getDb();
		return self::loadPostIds("
		SELECT DISTINCT `posts`.`ID`
		FROM `#__posts` AS `posts`
		INNER JOIN `#__postmeta` AS `meta` ON `meta`.`post_id` = `posts`.`ID`
		WHERE
		      `posts`.`post_type` = '".$db->getEscaped($postType)."'
		      AND
		      `meta`.`meta_key` = '".$db->getEscaped($metaKey)."'
		      AND
		      `meta`.`meta_value` = '".$db->getEscaped($metaValue)."'
		ORDER BY `posts`.`ID`");
	}

	/**
	 * @param string $word
	 * @return string What WordPress makes of a word when it stores it as a post's name
	 */
	static function toPostName($word) {
		return (string) sanitize_title($word);
	}

	/**
	 * Whether the plugin marks the CBX entry in wp-admin's menu, so that the CBX menu can move under it. A plugin that
	 * is older than the component does not know about the move: the menu stays in its column then.
	 *
	 * @return bool
	 */
	static function isMenuInHostSidebar() {
		return function_exists('configbox_admin_menu_in_host_sidebar') && configbox_admin_menu_in_host_sidebar();
	}

	/**
	 * Where an address word leads that a product or list had before it was renamed: the models keep old words in
	 * #__cbx_oldlabels, for as long as the setting "Old Alias Lifetime" says.
	 *
	 * @param string $word As it stands in the address
	 * @param string $languageTag
	 * @return string The address of today, '' when the word is not known or the record is not public
	 */
	static function getUrlForOldWord($word, $languageTag) {

		if ($word === '') {
			return '';
		}

		$kinds = array(
			17 => array('cb_product', 'cb_product_id', 'index.php?option=com_configbox&view=product&prod_id='),
			19 => array('cb_product_list', 'cb_list_id', 'index.php?option=com_configbox&view=productlist&list_id='),
		);

		$db = KenedoPlatform::getDb();
		$db->setQuery("
		SELECT `type`, `key`
		FROM `#__cbx_oldlabels`
		WHERE `label` = '".$db->getEscaped($word)."' AND `language_tag` = '".$db->getEscaped($languageTag)."' AND `type` IN (".implode(',', array_keys($kinds)).")
		ORDER BY `created` DESC, `type`");

		foreach ((array) $db->loadObjectList() as $old) {
			list($postType, $recordKey, $link) = $kinds[(int) $old->type];
			$postId = self::getPostId($postType, $recordKey, (int) $old->key, $languageTag);
			if ($postId && get_post_status($postId) === 'publish') {
				return (string) KenedoPlatform::p()->getRoute($link.(int) $old->key.'&lang='.$languageTag, false);
			}
		}

		return '';
	}

	/**
	 * @param ConfigboxRecordPage $record
	 */
	static function makePageForConfiguratorPage($record) {

		$product = KenedoModel::getModel('ConfigboxModelProducts')->getRecord($record->product_id);

		self::replacePosts('cb_page', 'cb_page_id', intval($record->id), function ($languageTag) use ($record, $product) {

			// A page without a URL segment of its own would otherwise get just the product's segment as its
			// slug - the product's own address - so its configurator page could never be reached by it.
			// Fall back to the page title, then to the ID.
			$pageSegment = self::getText($record, 'label', $languageTag);
			if ($pageSegment === '') {
				$pageSegment = sanitize_title(self::getText($record, 'title', $languageTag));
			}
			if ($pageSegment === '') {
				$pageSegment = 'page-'.intval($record->id);
			}

			return array(
				'post_title' => self::getText($record, 'title', $languageTag),
				'post_status' => ($record->published == '1') ? 'publish' : 'draft',
				'post_name' => self::getText($product, 'label', $languageTag).'/'.$pageSegment,
				'post_content' => sprintf('[configbox view="configuratorpage" id="%d"]', $record->id),
			);
		});

	}


	/**
	 * @param ConfigboxRecordProduct $record
	 */
	static function makePageForProduct($record) {

		self::replacePosts('cb_product', 'cb_product_id', intval($record->id), function ($languageTag) use ($record) {
			return array(
				'post_title' => self::getText($record, 'title', $languageTag),
				'post_status' => ($record->published == '1') ? 'publish' : 'draft',
				'post_name' => self::getText($record, 'label', $languageTag),
				'post_content' => sprintf('[configbox view="product" id="%d"]', $record->id),
			);
		});

	}

	/**
	 * @param ConfigboxRecordProductList $record
	 */
	static function makePageForList($record) {

		self::replacePosts('cb_product_list', 'cb_list_id', intval($record->id), function ($languageTag) use ($record) {
			$title = self::getText($record, 'title', $languageTag);
			return array(
				'post_title' => $title,
				'post_status' => ($record->published == '1') ? 'publish' : 'draft',
				'post_name' => self::getText($record, 'label', $languageTag) ?: strtolower(str_replace(' ', '-', $title)),
				'post_content' => sprintf('[configbox view="productlist" id="%d"]', $record->id),
			);
		});

	}

	/**
	 * @param ConfigboxSettingsData $record The config record (ConfigboxModelConfig::getRecord())
	 */
	static function makePageForAccount($record) {
		self::makeInternalPage($record, 'user');
	}

	/**
	 * @param ConfigboxSettingsData $record The config record (ConfigboxModelConfig::getRecord())
	 */
	static function makePageForCart($record) {
		self::makeInternalPage($record, 'cart');
	}

	/**
	 * @param ConfigboxSettingsData $record The config record
	 * @param string $view user|cart
	 */
	protected static function makeInternalPage($record, $view) {

		$languageBefore = KText::getLanguageTag();

		try {
			self::replacePosts('cb_internal', 'type', $view, function ($languageTag) use ($record, $view) {
				KText::setLanguage($languageTag);
				return array(
					'post_title' => ($view === 'user') ? KText::_('Account') : KText::_('Cart'),
					'post_status' => 'publish',
					'post_name' => strtolower(str_replace(' ', '-', self::getText($record, 'url_segment_'.$view, $languageTag))),
					'post_content' => '[configbox view="'.$view.'"]',
				);
			});
		}
		finally {
			KText::setLanguage($languageBefore);
		}

	}

	/**
	 * Deletes the hidden posts that back the record a meta key names (cb_product_id, cb_page_id,
	 * cb_list_id).
	 *
	 * @param string $metaKey
	 * @param int $recordId
	 */
	static function deletePostsByMeta($metaKey, $recordId) {

		$db = KenedoPlatform::getDb();

		$query = "
		SELECT `post_id`
		FROM `#__postmeta`
		WHERE `meta_key` = '".$db->getEscaped($metaKey)."' AND `meta_value` = ".intval($recordId);
		$postIds = self::loadPostIds($query);

		foreach ($postIds as $postId) {
			wp_delete_post($postId, true);
		}

	}

	/**
	 * Runs a lookup of post ids through WordPress's own connection ($wpdb), which also writes the posts
	 * (wp_insert_post()). Kenedo's connection is another session: inside a transaction there (the sample
	 * data seeder writes in transactions) its snapshot does not see a post $wpdb made a moment ago, so
	 * "delete the record's old posts, insert one" missed the first post and left two.
	 *
	 * @param string $query With #__ for the table prefix
	 * @return int[]
	 */
	protected static function loadPostIds($query) {
		global $wpdb;
		return array_map('intval', (array) $wpdb->get_col(str_replace('#__', $wpdb->prefix, $query)));
	}

	/**
	 * The post a link in a language leads to: that language's, or the default language's where the
	 * record has none (a language added to the website a moment ago).
	 *
	 * @param string $postType
	 * @param string $recordKey
	 * @param string|int $recordId
	 * @param string $languageTag
	 * @return int|null
	 */
	static function getPostIdForLink($postType, $recordKey, $recordId, $languageTag) {

		$postId = self::getPostId($postType, $recordKey, $recordId, $languageTag);

		if (!$postId) {
			$defaultTag = CbSettings::getInstance()->get('language_tag');
			$postId = ($defaultTag !== $languageTag) ? self::getPostId($postType, $recordKey, $recordId, $defaultTag) : $postId;
		}

		return $postId;
	}

	/**
	 * The post of a record in a language - one of a request's many look-ups (every card of a product list links to
	 * its product's post), so the posts of a kind are read once per request and kept in getPostIdMap(). One query
	 * per card searched every post of the kind - WordPress keeps meta values without an index - and a list of 1,000
	 * products took seconds.
	 *
	 * @param string $postType
	 * @param string $recordKey The meta key that names the record (cb_product_id, type ...)
	 * @param string|int $recordId
	 * @param string $languageTag
	 * @return string|null The post's ID, null when the record has no post in that language
	 */
	static function getPostId($postType, $recordKey, $recordId, $languageTag) {

		$map = self::getPostIdMap($postType, $recordKey, $languageTag);

		return isset($map[(string) $recordId]) ? $map[(string) $recordId] : null;

	}

	/** @var array[] Post IDs by record, per post type, meta key and language - see getPostIdMap() */
	protected static $postIdMaps = array();

	/** @var int[] The posts saved, deleted or given other meta since the maps were brought up to date: ID => ID */
	protected static $changedPostIds = array();

	/**
	 * The posts of a kind in a language: record (meta value) => post ID, the oldest post where a record has two.
	 *
	 * A post that WordPress saves or deletes, or whose meta changes, during the request is noted; the next look-up reads
	 * the rows of the noted posts only (catchUpPostIdMaps()). Before, every save forgot all maps and the next look-up read
	 * every post of the kind again: copying a product saves its posts, and with them each copy took longer the more
	 * products the shop had.
	 *
	 * @param string $postType
	 * @param string $recordKey
	 * @param string $languageTag
	 * @return string[]
	 */
	protected static function getPostIdMap($postType, $recordKey, $languageTag) {

		$mapKey = $postType."\0".$recordKey."\0".$languageTag;

		if (self::$changedPostIds) {
			self::catchUpPostIdMaps();
		}

		if (isset(self::$postIdMaps[$mapKey])) {
			return self::$postIdMaps[$mapKey];
		}

		if (!self::$postIdMaps && function_exists('add_action') && !has_action('save_post', array(static::class, 'notePostChange'))) {
			add_action('save_post', array(static::class, 'notePostChange'));
			add_action('deleted_post', array(static::class, 'notePostChange'));
			foreach (array('added_post_meta', 'updated_post_meta', 'deleted_post_meta') as $hook) {
				add_action($hook, array(static::class, 'notePostMetaChange'), 10, 2);
			}
		}

		$db = KenedoPlatform::getDb();
		$query = "
		SELECT `meta_record_key`.`meta_value`, `meta_record_key`.`post_id`
		FROM `#__postmeta` AS `meta_record_key`
		INNER JOIN `#__postmeta` AS `meta_language` ON `meta_language`.`post_id` = `meta_record_key`.`post_id`
		INNER JOIN `#__posts` AS `posts` ON `posts`.`ID` = `meta_record_key`.`post_id`
		WHERE
			`meta_record_key`.`meta_key` = '".$db->getEscaped($recordKey)."'
			AND
			(`meta_language`.`meta_key` = 'language_tag' and `meta_language`.`meta_value` = '".$db->getEscaped($languageTag)."')
			AND
			(`posts`.`post_type` = '".$db->getEscaped($postType)."')
		ORDER BY `meta_record_key`.`post_id`
		";
		$db->setQuery($query);

		$map = array();

		foreach ((array) $db->loadAssocList() as $row) {
			if (!isset($map[(string) $row['meta_value']])) {
				$map[(string) $row['meta_value']] = (string) $row['post_id'];
			}
		}

		self::$postIdMaps[$mapKey] = $map;

		return $map;

	}

	/**
	 * Forgets the posts read by getPostIdMap(): the next look-up reads every post of its kind again.
	 *
	 * @return void
	 */
	static function forgetPostIds() {
		self::$postIdMaps = array();
		self::$changedPostIds = array();
	}

	/**
	 * Notes a post that was saved or deleted - on WordPress's save_post and deleted_post.
	 *
	 * @param int $postId
	 * @return void
	 */
	static function notePostChange($postId) {
		if (self::$postIdMaps) {
			self::$changedPostIds[(int) $postId] = (int) $postId;
		}
	}

	/**
	 * Notes a post whose meta changed - on added_post_meta, updated_post_meta and deleted_post_meta. WordPress saves the
	 * meta of wp_insert_post() before save_post, but a plugin may change the record or the language after it.
	 *
	 * @param int|int[] $metaIds
	 * @param int $postId
	 * @return void
	 */
	static function notePostMetaChange($metaIds, $postId) {
		self::notePostChange($postId);
	}

	/**
	 * Brings the maps of getPostIdMap() up to date with the noted posts. A record that pointed to one of them is read again
	 * with all its posts, as it may have another one; the noted posts are read for the records they have now. The oldest
	 * post of a record wins, as in the first reading.
	 *
	 * Through WordPress's connection, which wrote the posts: Kenedo's may be in a transaction that does not see them yet
	 * (see loadPostIds()).
	 *
	 * @return void
	 */
	protected static function catchUpPostIdMaps() {

		global $wpdb;

		$changed = array_values(self::$changedPostIds);
		self::$changedPostIds = array();

		$db = KenedoPlatform::getDb();

		foreach (self::$postIdMaps as $mapKey => $map) {

			list($postType, $recordKey, $languageTag) = explode("\0", $mapKey);

			$records = array();
			foreach ($map as $recordId => $postId) {
				if (in_array((int) $postId, $changed, true)) {
					$records[] = "'".$db->getEscaped((string) $recordId)."'";
					unset($map[$recordId]);
				}
			}

			$query = "
			SELECT `meta_record_key`.`meta_value`, `meta_record_key`.`post_id`
			FROM `#__postmeta` AS `meta_record_key`
			INNER JOIN `#__postmeta` AS `meta_language` ON `meta_language`.`post_id` = `meta_record_key`.`post_id`
			INNER JOIN `#__posts` AS `posts` ON `posts`.`ID` = `meta_record_key`.`post_id`
			WHERE
				`meta_record_key`.`meta_key` = '".$db->getEscaped($recordKey)."'
				AND
				(`meta_language`.`meta_key` = 'language_tag' and `meta_language`.`meta_value` = '".$db->getEscaped($languageTag)."')
				AND
				(`posts`.`post_type` = '".$db->getEscaped($postType)."')
				AND
				(`meta_record_key`.`post_id` IN (".implode(',', array_map('intval', $changed)).")".($records ? " OR `meta_record_key`.`meta_value` IN (".implode(',', $records).")" : "").")
			ORDER BY `meta_record_key`.`post_id`
			";

			foreach ((array) $wpdb->get_results(str_replace('#__', $wpdb->prefix, $query), ARRAY_A) as $row) {
				$recordId = (string) $row['meta_value'];
				if (!isset($map[$recordId]) || (int) $row['post_id'] < (int) $map[$recordId]) {
					$map[$recordId] = (string) $row['post_id'];
				}
			}

			self::$postIdMaps[$mapKey] = $map;
		}

	}

}
