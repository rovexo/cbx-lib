<?php
defined('CB_VALID_ENTRY') or die();

/**
 * ConfigboxTrackingIdentifiers - the names under which products, product lists and customer groups appear in analytics
 * and advertising systems.
 *
 * They are separate from titles on purpose: a title changes with the season, and every report and catalogue match would
 * break with it. A Tracking ID is readable ("oak-table-42") because a bare number means nothing in a report, and at most
 * 50 characters long because that is Google Merchant Center's limit (Meta allows 100) - so one ID fits every catalogue.
 *
 * @see docs/internal/specs/com_configbox_conversion_tracking_spec.md
 */
class ConfigboxTrackingIdentifiers {

	const ID_MAX_LENGTH = 50;
	const NAME_MAX_LENGTH = 100;

	/** GA4 cuts user property values at 36 characters */
	const GROUP_NAME_MAX_LENGTH = 36;

	/** GA4 knows item_category to item_category5 */
	const MAX_CATEGORY_LEVELS = 5;

	/** @var array<string, object|null> */
	protected static $cache = array();

	/**
	 * @param string $title
	 * @param int    $id       The record's id; makes the result unique (0 for a record not stored yet)
	 * @param string $fallback For a title without any Latin letter or digit
	 * @return string
	 */
	public static function suggestId($title, $id, $fallback = 'product') {

		$text = mb_strtolower(trim((string) $title));
		$text = strtr($text, array('ä' => 'ae', 'ö' => 'oe', 'ü' => 'ue', 'ß' => 'ss', 'æ' => 'ae', 'ø' => 'oe', 'å' => 'a', 'œ' => 'oe', 'ł' => 'l', 'đ' => 'd'));

		if (class_exists('Normalizer')) {
			$text = preg_replace('/\p{Mn}+/u', '', (string) Normalizer::normalize($text, Normalizer::FORM_D));
		}

		$text = trim((string) preg_replace('/[^a-z0-9]+/', '-', (string) $text), '-');
		if ($text === '') {
			$text = $fallback;
		}

		$suffix = $id ? '-'.(int) $id : '';

		return rtrim(substr($text, 0, self::ID_MAX_LENGTH - strlen($suffix)), '-').$suffix;
	}

	/**
	 * @param string $value
	 * @return bool Whether every catalogue takes it
	 */
	public static function isValidId($value) {
		return preg_match('/^[A-Za-z0-9_-]{1,'.self::ID_MAX_LENGTH.'}$/', (string) $value) === 1;
	}

	/** Which columns hold them: table, string type of the title, ID column, name column, word for a title without letters */
	protected static function getKinds() {
		return array(
			'product' => array('table' => '#__configbox_products', 'titleType' => 1, 'id' => 'tracking_item_id', 'name' => 'tracking_item_name'),
			'list'    => array('table' => '#__configbox_lists', 'titleType' => 20, 'id' => 'tracking_list_id', 'name' => 'tracking_list_name'),
		);
	}

	/**
	 * Gives a stored record the ID and name it does not have yet, made from its title. What is there stays, whatever
	 * happens to the title.
	 *
	 * @param string $kind product | list
	 * @param int    $id
	 */
	public static function fillEmpty($kind, $id) {

		$kinds = self::getKinds();
		$spec = $kinds[$kind];
		$db = KenedoPlatform::getDb();

		$db->setPreparedQuery("SELECT `".$spec['id']."` AS `tracking_id`, `".$spec['name']."` AS `tracking_name` FROM `".$spec['table']."` WHERE `id` = :id", array('id' => (int) $id));
		$row = $db->loadObject();
		unset(self::$cache[$spec['table'].':'.(int) $id]);

		if (!$row || (trim((string) $row->tracking_id) !== '' && trim((string) $row->tracking_name) !== '')) {
			return;
		}

		$db->setPreparedQuery("SELECT `text` FROM `#__configbox_strings` WHERE `type` = :type AND `key` = :id AND `text` != '' ORDER BY (`language_tag` = :tag) DESC, `language_tag` LIMIT 1",
			array('type' => $spec['titleType'], 'id' => (int) $id, 'tag' => (string) KText::getLanguageTag()));
		$title = trim(strip_tags((string) $db->loadResult()));

		$trackingId = trim((string) $row->tracking_id);
		if ($trackingId === '') {
			$trackingId = self::suggestId($title, (int) $id, $kind);
			// Somebody may have typed exactly this one elsewhere
			$db->setPreparedQuery("SELECT COUNT(*) FROM `".$spec['table']."` WHERE `".$spec['id']."` = :tid AND `id` != :id", array('tid' => $trackingId, 'id' => (int) $id));
			if ((int) $db->loadResult() > 0) {
				$trackingId = $kind.'-'.(int) $id.'-'.bin2hex(random_bytes(3));
			}
		}
		$name = trim((string) $row->tracking_name);
		if ($name === '') {
			$name = mb_substr(($title !== '') ? $title : $trackingId, 0, self::NAME_MAX_LENGTH);
		}

		$db->setPreparedQuery("UPDATE `".$spec['table']."` SET `".$spec['id']."` = :tid, `".$spec['name']."` = :name WHERE `id` = :id", array('tid' => $trackingId, 'name' => $name, 'id' => (int) $id));
		$db->query();
	}

	/**
	 * What the catalogues would refuse in the identifiers of a product or list form.
	 *
	 * @param object $data
	 * @return array<string, string> field => message
	 */
	public static function getIssues($data) {

		$issues = array();

		foreach (array('tracking_item_id', 'tracking_list_id', 'tracking_group_id') as $field) {
			if (isset($data->$field) && trim((string) $data->$field) !== '' && !self::isValidId($data->$field)) {
				$issues[$field] = KText::_('TRACKING_ID_INVALID', 'Use at most 50 letters, digits, dashes and underscores - Google, Meta and Pinterest take no others.');
			}
		}

		if (!empty($data->tracking_group_id) && !isset($issues['tracking_group_id'])) {
			$db = KenedoPlatform::getDb();
			$db->setPreparedQuery("SELECT COUNT(*) FROM `#__configbox_products` WHERE `tracking_item_id` = :gid", array('gid' => (string) $data->tracking_group_id));
			if ((int) $db->loadResult() > 0 || (isset($data->tracking_item_id) && $data->tracking_item_id === $data->tracking_group_id)) {
				$issues['tracking_group_id'] = KText::_('TRACKING_GROUP_ID_TAKEN', 'This is the Tracking ID of a product. The item group ID has to be a different one.');
			}
		}

		foreach (array('tracking_google_category', 'tracking_linkedin_id') as $field) {
			if (isset($data->$field) && trim((string) $data->$field) !== '' && !ctype_digit(trim((string) $data->$field))) {
				$issues[$field] = KText::_('TRACKING_NUMBER_ONLY', 'Enter the number only.');
			}
		}

		return $issues;
	}

	/**
	 * @param string $path "Furniture > Tables > Dining tables"
	 * @return string[] Its levels, five at most
	 */
	public static function getCategoryLevels($path) {
		$levels = array_values(array_filter(array_map('trim', explode('>', (string) $path)), 'strlen'));
		return array_slice($levels, 0, self::MAX_CATEGORY_LEVELS);
	}

	/**
	 * @param int $productId
	 * @return object|null id, tracking_*, brand, sku
	 */
	public static function getProduct($productId) {
		return self::loadNamed('product', $productId, '`id`, `sku`, `brand`, `tracking_item_id`, `tracking_item_name`, `tracking_group_id`, `tracking_category`, `tracking_google_category`, `tracking_linkedin_id`');
	}

	/**
	 * @param int $listId
	 * @return object|null
	 */
	public static function getList($listId) {
		return self::loadNamed('list', $listId, '`id`, `tracking_list_id`, `tracking_list_name`, `tracking_category`');
	}

	/**
	 * @param int $groupId
	 * @return string The customer group's name in reports
	 */
	public static function getGroupName($groupId) {
		$group = self::load('#__configbox_groups', $groupId, '`id`, `title`, `tracking_name`');
		if (!$group) {
			return '';
		}
		$name = trim((string) $group->tracking_name);
		return mb_substr(($name !== '') ? $name : trim((string) $group->title), 0, self::GROUP_NAME_MAX_LENGTH);
	}

	/**
	 * A product or list with its ID and name. One without (written by an import that goes round the model) gets them now,
	 * and keeps them.
	 *
	 * @param string $kind product | list
	 */
	protected static function loadNamed($kind, $id, $columns) {
		$spec = self::getKinds()[$kind];
		$row = self::load($spec['table'], $id, $columns);
		if ($row && (trim((string) $row->{$spec['id']}) === '' || trim((string) $row->{$spec['name']}) === '')) {
			self::fillEmpty($kind, (int) $id);
			$row = self::load($spec['table'], $id, $columns);
		}
		return $row;
	}

	/**
	 * @param string[] $itemIds item_id as events carry them
	 * @return array<string, object> item_id => id, published: the products there are today
	 */
	public static function findProducts(array $itemIds) {
		$itemIds = array_values(array_unique(array_filter(array_map('strval', $itemIds), 'strlen')));
		if (!$itemIds) {
			return array();
		}
		$db = KenedoPlatform::getDb();
		$db->setPreparedQuery("SELECT `id`, `published`, `tracking_item_id` FROM `#__configbox_products` WHERE `tracking_item_id` IN (:ids)", array('ids' => $itemIds));
		$found = array();
		foreach ((array) $db->loadObjectList() as $row) {
			$found[(string) $row->tracking_item_id] = $row;
		}
		return $found;
	}

	/**
	 * @param int $productId
	 * @return string The product's page in the store, for a link in the back office
	 */
	public static function getProductPageUrl($productId) {
		if (KenedoPlatform::p()->hostOwnsProductPages()) {
			return ConfigboxStorefrontCatalogHelper::getProductUrl((object) array('id' => (int) $productId, 'isConfigurable' => false, 'firstPageId' => 0));
		}
		return ConfigboxInvitationHelper::getStorefrontUrl('index.php?option=com_configbox&view=product&prod_id='.(int) $productId, KText::getLanguageTag());
	}

	/** @return string The list's page in the store, '' where the host has the lists */
	public static function getListPageUrl($listId) {
		if (KenedoPlatform::p()->hostOwnsProductPages()) {
			return '';
		}
		return ConfigboxInvitationHelper::getStorefrontUrl('index.php?option=com_configbox&view=productlist&list_id='.(int) $listId, KText::getLanguageTag());
	}

	protected static function load($table, $id, $columns) {
		$key = $table.':'.(int) $id;
		if (!array_key_exists($key, self::$cache)) {
			$db = KenedoPlatform::getDb();
			$db->setPreparedQuery("SELECT ".$columns." FROM `".$table."` WHERE `id` = :id", array('id' => (int) $id));
			$row = $id ? $db->loadObject() : null;
			self::$cache[$key] = $row ? $row : null;
		}
		return self::$cache[$key];
	}

	/**
	 * A product as an item of a GA4 e-commerce event.
	 *
	 * @param int        $productId
	 * @param int        $quantity
	 * @param float|null $priceNet Per piece, net. Null where the visitor may not see prices: the item then carries none
	 * @param int        $listId   The list the product was shown in
	 * @return array Empty for an unknown product
	 */
	public static function getItem($productId, $quantity = 1, $priceNet = null, $listId = 0) {

		$product = self::getProduct($productId);
		if (!$product) {
			return array();
		}

		$itemId = trim((string) $product->tracking_item_id);
		$item = array('item_id' => ($itemId !== '') ? $itemId : 'product-'.(int) $product->id);
		$item['item_name'] = trim((string) $product->tracking_item_name) ?: $item['item_id'];

		foreach (array('item_group_id' => 'tracking_group_id', 'item_brand' => 'brand', 'google_product_category' => 'tracking_google_category', 'linkedin_conversion_id' => 'tracking_linkedin_id') as $param => $column) {
			if (trim((string) $product->$column) !== '') {
				$item[$param] = trim((string) $product->$column);
			}
		}

		$list = $listId ? self::getList($listId) : null;
		$path = trim((string) $product->tracking_category);
		if ($path === '' && $list) {
			$path = (string) $list->tracking_category;
		}
		foreach (self::getCategoryLevels($path) as $i => $level) {
			$item['item_category'.($i ? $i + 1 : '')] = mb_substr($level, 0, 100);
		}

		if ($list) {
			$item['item_list_id'] = trim((string) $list->tracking_list_id) ?: 'list-'.(int) $list->id;
			$item['item_list_name'] = trim((string) $list->tracking_list_name) ?: $item['item_list_id'];
		}

		if ($priceNet !== null) {
			$item['price'] = round((float) $priceNet, 2);
		}
		$item['quantity'] = max(1, (int) $quantity);

		return $item;
	}

}
