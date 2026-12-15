<?php
defined('CB_VALID_ENTRY') or die();

/**
 * ConfigboxStorefrontCatalogHelper — the catalogue as a machine reads it.
 *
 * An agent that buys has to FIND first: by a word, by an article number, by a classification code -
 * and it has to recognise what it found in its own systems. This helper is the one place that knows
 * how a product is described to a machine, and four surfaces read it:
 *
 *   - the storefront MCP tool cbx_shop_list_products (search, paging, the catalogue projection)
 *   - the product page's schema.org JSON-LD (ConfigboxModelProduct::getStructuredData)
 *   - /llms.txt, the plain-text signpost for language models
 *   - /.well-known/mcp.json, the server card a client reads before it connects
 *
 * PRICES follow the same two switches as everywhere else (customer group, product): the catalogue
 * projection builds on ConfigboxConfiguratorApiHelper::projectProduct(), which leaves `basePrice`
 * out when the caller may not see it.
 *
 * @see ConfigboxStorefrontMcpHelper
 */
class ConfigboxStorefrontCatalogHelper {

	const DEFAULT_LIMIT = 25;
	const MAX_LIMIT = 100;

	/** How long a description gets in a listing. The product tool and the page carry the rest. */
	const DESCRIPTION_LENGTH = 400;

	/**
	 * Whether the catalogue may be read without a token: the public tier of the MCP endpoint, the
	 * server card and llms.txt. Off unless the store switched it on - a store decides for itself
	 * whether its catalogue is for everybody.
	 *
	 * @return bool
	 */
	public static function isPublicCatalogEnabled() {
		return ((string) ConfigboxSystemVars::getVar('storefront_public_catalog') === '1');
	}

	/**
	 * The product fields a search reads, lowercased into one haystack.
	 *
	 * @param object $product
	 * @return string
	 */
	protected static function haystack($product) {

		$parts = array();

		foreach (array('title', 'sku', 'description', 'gtin', 'mpn', 'brand', 'eclass_code', 'unspsc_code') as $field) {
			if (!empty($product->{$field})) {
				$parts[] = strip_tags((string) $product->{$field});
			}
		}

		return mb_strtolower(implode(' ', $parts));
	}

	/**
	 * Published products, optionally narrowed by words, one page at a time.
	 *
	 * Every word of the query has to occur (in the title, the SKU, the list description or an
	 * identifier); a product whose title or an identifier matches comes before one that only
	 * mentions the word in its description. Without a query: every product, by id.
	 *
	 * @param string $query
	 * @param int    $limit  1..MAX_LIMIT; anything else = DEFAULT_LIMIT
	 * @param int    $offset
	 * @return array products (catalogue projections), total (matches before paging), limit, offset,
	 *               nextOffset (int|null)
	 */
	public static function search($query = '', $limit = 0, $offset = 0) {

		$limit = (int) $limit;
		$limit = ($limit >= 1 && $limit <= self::MAX_LIMIT) ? $limit : self::DEFAULT_LIMIT;
		$offset = max(0, (int) $offset);

		$words = array_values(array_filter(preg_split('/\s+/u', mb_strtolower(trim((string) $query))), 'strlen'));

		$db = KenedoPlatform::getDb();
		$db->setQuery("SELECT `id` FROM `#__configbox_products` WHERE `published` = 1 ORDER BY `id`");
		$ids = $db->loadResultList();

		$matches = array();

		foreach ($ids ? $ids : array() as $id) {

			$product = ConfigboxCacheHelper::getProduct((int) $id);

			if (!$product) {
				continue;
			}

			if (!$words) {
				$matches[] = array('rank' => 0, 'product' => $product);
				continue;
			}

			$all = self::haystack($product);
			$strong = mb_strtolower(implode(' ', array_filter(array(
				(string) $product->title,
				isset($product->sku) ? (string) $product->sku : '',
				isset($product->gtin) ? (string) $product->gtin : '',
				isset($product->mpn) ? (string) $product->mpn : '',
			))));

			$rank = 0;

			foreach ($words as $word) {

				if (mb_strpos($all, $word) === false) {
					continue 2;
				}

				if (mb_strpos($strong, $word) === false) {
					$rank++;
				}
			}

			$matches[] = array('rank' => $rank, 'product' => $product);
		}

		// Stable: by rank, then in catalogue order.
		$sorted = array();
		foreach ($matches as $index => $match) {
			$sorted[] = array($match['rank'], $index, $match['product']);
		}
		usort($sorted, function($a, $b) { return ($a[0] <=> $b[0]) ?: ($a[1] <=> $b[1]); });

		$total = count($sorted);
		$page = array_slice($sorted, $offset, $limit);

		$products = array();
		foreach ($page as $entry) {
			$products[] = self::projectProduct($entry[2]);
		}

		return array(
			'products'   => $products,
			'total'      => $total,
			'limit'      => $limit,
			'offset'     => $offset,
			'nextOffset' => ($offset + $limit < $total) ? $offset + $limit : null,
		);
	}

	/**
	 * One product as the catalogue describes it: what the runtime API says, plus what somebody needs
	 * to decide whether it is the right product and to recognise it in their own system.
	 *
	 * @param object $product from ConfigboxCacheHelper::getProduct()
	 * @return array
	 */
	public static function projectProduct($product) {

		$out = ConfigboxConfiguratorApiHelper::projectProduct($product);

		$out = self::applyPriceState($out, $product);

		$presentation = self::getPresentation($product);

		if (isset($presentation['description'])) {
			$out['description'] = $presentation['description'];
		}

		// The store's own categories, by name: what a person says ("the outdoor ones") and what tells
		// two similar products apart before either is read.
		$lists = self::getListNames((int) $product->id);

		if (count($lists)) {
			$out['lists'] = $lists;
		}

		$out['url'] = $presentation['url'];

		if (isset($presentation['imageUrl'])) {
			$out['imageUrl'] = $presentation['imageUrl'];
			$out['imageAlt'] = $presentation['imageAlt'];
		}

		$identifiers = self::getIdentifiers($product);

		if ($identifiers) {
			$out['identifiers'] = $identifiers;
		}

		if (!empty($product->order_unit)) {
			// UN/ECE Recommendation 20 - what cXML, OCI and EDIFACT call the unit of measure.
			$out['orderUnit'] = (string) $product->order_unit;
		}

		// The product's own dispatch time. It is NOT per configuration: the store keeps one figure per
		// product, so a configuration that takes longer to make is not reflected here.
		if (isset($product->dispatch_time) && $product->dispatch_time !== null && $product->dispatch_time !== '') {
			$out['leadTimeDays'] = (int) $product->dispatch_time;
		}

		if (isset($product->baseweight) && (float) $product->baseweight > 0) {
			$out['baseWeight'] = array(
				'value' => round((float) $product->baseweight, 4),
				'unit'  => (string) CbSettings::getInstance()->get('weightunits'),
			);
		}

		return $out;
	}

	// ================================================================================================
	// ONE BUILDER FOR WHAT IS SAID ABOUT A PRODUCT
	//
	// An AI agent that shops through the storefront tools and the AI assistant that advises on the
	// storefront are told about a product by the same code: projectProduct() (the short form, for
	// lists, search and the assistant's catalogue brief) and getProductDetails() (the long form, for
	// cbx_shop_get_product and the assistant's get_product_details). What one knows the other knows,
	// and a price is hidden from both or from neither.
	// ================================================================================================

	/** The product has a price this customer may see: `basePrice`, or `fromPrice` where it depends on the configuration. */
	const PRICE_SHOWN = 'shown';

	/** The product has no price yet: nothing of its own and nothing its starting configuration costs. Never said as 0. */
	const PRICE_NOT_AVAILABLE = 'not_available_yet';

	/** This customer gets prices in a quote, not here: no figure anywhere. */
	const PRICE_ON_REQUEST = 'on_request';

	/**
	 * Says how the product is priced for THIS customer - `priceStatus` - and takes out every figure
	 * that would be wrong to quote.
	 *
	 *   shown              basePrice, or with priceDependsOnConfiguration fromPrice. `priceText` is the
	 *                      store's own wording for the price where it wrote one ("from 49 a month").
	 *   not_available_yet  The product costs 0 and so does its starting configuration: it is not
	 *                      priced yet. No figure (basePrice net and gross null) - 0.00 would read as
	 *                      "free". A quote is how the customer gets a price.
	 *   on_request         The customer may not see prices here (customer group, the product's own
	 *                      switch, or a store or sales partner that prices quotes by hand). No price
	 *                      fields at all. A quote is how the customer gets a price.
	 *
	 * `priceNote` says the two quote cases in a sentence the reader can act on.
	 *
	 * @param array  $out     The runtime projection (ConfigboxConfiguratorApiHelper::projectProduct())
	 * @param object $product
	 * @return array
	 */
	public static function applyPriceState(array $out, $product) {

		if (!isset($out['basePrice'])) {

			unset($out['priceDependsOnConfiguration'], $out['fromPrice']);

			$out['priceStatus'] = self::PRICE_ON_REQUEST;
			$out['priceNote'] = 'Prices are not shown to this customer here: they are given in a quote. Do not estimate or quote a figure - the customer asks for a quote (an AI agent: cbx_shop_request_quote; in the shop: the quote request in the cart) and the store answers with the prices.';

			return $out;
		}

		$net = isset($out['basePrice']['net']) ? $out['basePrice']['net'] : null;
		$hasOwnPrice = ($net !== null && round((float) $net, 4) != 0);

		if ($hasOwnPrice || isset($out['fromPrice'])) {

			$out['priceStatus'] = self::PRICE_SHOWN;

			if (!empty($product->custom_price_text)) {
				$out['priceText'] = self::plainText((string) $product->custom_price_text);
			}

			return $out;
		}

		// Nothing of its own and nothing from its starting configuration.
		$out['basePrice'] = ConfigboxConfiguratorApiHelper::money(null, null);
		$out['priceStatus'] = self::PRICE_NOT_AVAILABLE;
		$out['priceNote'] = 'Pricing for this product is not available yet - it is NOT free. '
			.(!empty($out['isConfigurable']) ? 'A configuration may still show a price once answers are chosen; where it does not, ' : 'To get a price, ')
			.'the customer requests a quote (an AI agent: cbx_shop_request_quote; in the shop: the quote request in the cart).';

		if (!empty($product->custom_price_text)) {
			$out['priceText'] = self::plainText((string) $product->custom_price_text);
		}

		return $out;
	}

	/**
	 * The long form: everything projectProduct() says, plus the texts a person reads on the product's
	 * own page - the full description, the long description and the detail panes (the tabs or
	 * sections under the product: specifications, materials, delivery notes) as plain text.
	 *
	 * `media` is the product's gallery where the store has one (getMedia()); else the one picture, `imageUrl`.
	 *
	 * @param object $product from ConfigboxCacheHelper::getProduct()
	 * @return array
	 */
	public static function getProductDetails($product) {

		$out = self::projectProduct($product);

		$description = self::plainText(isset($product->description) ? $product->description : '');
		$long = self::plainText(isset($product->longdescription) ? $product->longdescription : '');

		if ($description !== '') {
			$out['description'] = self::cut($description, self::DETAIL_TEXT_LENGTH);
		}

		if ($long !== '' && $long !== $description) {
			$out['longDescription'] = self::cut($long, self::DETAIL_TEXT_LENGTH);
		}

		$panes = self::getDetailPanes((int) $product->id);

		if (count($panes)) {
			$out['detailPanes'] = $panes;
		}

		$media = self::getMedia((int) $product->id);

		if (count($media)) {
			$out['media'] = $media;
		}

		return $out;
	}

	/**
	 * The product's media gallery - further pictures, videos, embeds - where the store has one
	 * (ConfigboxProductMediaHelper, a separate part of the product). Without it a product has its
	 * one picture, `imageUrl`, and there is no `media`.
	 *
	 * @param int $productId
	 * @return array[] type, url and/or embedUrl, youtubeId, title, alt, thumbnail - each only when set; addresses absolute
	 */
	public static function getMedia($productId) {

		if (!class_exists('ConfigboxProductMediaHelper') || !method_exists('ConfigboxProductMediaHelper', 'getMedia')) {
			return array();
		}

		$out = array();

		try {

			foreach ((array) ConfigboxProductMediaHelper::getMedia((int) $productId) as $item) {

				$item = (array) $item;
				$entry = array();

				// ConfigboxProductMediaHelper::getMedia() names the still `thumbnailUrl`; `thumbnail` is
				// what this list calls it.
				if (!isset($item['thumbnail']) && isset($item['thumbnailUrl'])) {
					$item['thumbnail'] = $item['thumbnailUrl'];
				}

				foreach (array('type', 'url', 'embedUrl', 'youtubeId', 'title', 'alt', 'thumbnail') as $key) {

					if (!isset($item[$key]) || !is_scalar($item[$key]) || trim((string) $item[$key]) === '') {
						continue;
					}

					$entry[$key] = in_array($key, array('url', 'embedUrl', 'thumbnail'), true)
						? self::absoluteUrl(trim((string) $item[$key]))
						: self::plainText((string) $item[$key]);
				}

				if (isset($entry['url']) || isset($entry['embedUrl'])) {
					$out[] = $entry;
				}

				if (count($out) >= 20) {
					break;
				}
			}

		}
		catch (Throwable $e) {
			KLog::log('The catalogue could not read the media of product '.(int) $productId.': '.$e->getMessage(), 'warning');
		}

		return $out;
	}

	/**
	 * The picture of ONE configuration: the product's visualization with the layers of the answers
	 * chosen, merged into one image - what the customer sees beside the questions.
	 *
	 * Only for a product with a layered visualization (visualization_type composite). The file is
	 * made once per combination of layers and kept in the public position-images folder under a
	 * name derived from that combination, so the same configuration asked for again costs nothing
	 * and the address says nothing about a customer.
	 *
	 * @param int $positionId
	 * @return array|null url (absolute, public), alt; null when the product has no visualization or
	 *                    this configuration shows nothing yet
	 */
	public static function getConfigurationImage($positionId) {

		try {

			$positionId = (int) $positionId;
			$productId = (int) ConfigboxConfiguration::getInstance($positionId)->getProductId();
			$product = $productId ? ConfigboxCacheHelper::getProduct($productId) : null;

			if (!$product || !isset($product->visualization_type) || $product->visualization_type !== 'composite') {
				return null;
			}

			$layers = array((string) $product->visualization_base_image);

			foreach (ConfigboxProductImageHelper::getVisualizationData($positionId) as $layer) {
				$layers[] = (string) $layer->visualization_image;
			}

			if (count(array_filter($layers)) === 0) {
				return null;
			}

			$dir = KenedoPlatform::p()->getDirDataCustomer().'/public/position_images';

			if (!is_dir($dir) && !@mkdir($dir, 0755, true)) {
				return null;
			}

			$file = 'configuration-'.substr(sha1($productId.'|'.implode('|', $layers)), 0, 32).'.png';

			if (!is_file($dir.'/'.$file)) {

				$position = new stdClass();
				$position->id = $positionId;
				$position->productData = $product;

				if (ConfigboxProductImageHelper::createMergedVisualizationImage($position, $dir.'/'.$file) !== true) {
					return null;
				}
			}

			return array(
				'url' => self::absoluteUrl(KenedoPlatform::p()->getUrlDataCustomer().'/public/position_images/'.$file),
				'alt' => (string) $product->title,
			);

		}
		catch (Throwable $e) {
			KLog::log('The picture of configuration '.(int) $positionId.' could not be made: '.$e->getMessage(), 'warning');
			return null;
		}
	}

	/** The longest text of one part of the long form (a description, one detail pane). */
	const DETAIL_TEXT_LENGTH = 4000;

	/**
	 * A product's detail panes as plain text, in the store's order.
	 *
	 * @param int $productId
	 * @return array[] {title, text}
	 */
	public static function getDetailPanes($productId) {

		$out = array();

		try {

			foreach ((array) ConfigboxCacheHelper::getProductDetailPanes((int) $productId) as $pane) {

				$title = self::plainText(isset($pane->heading) ? $pane->heading : '');
				$text = self::plainText(isset($pane->content) ? $pane->content : '');

				if ($title === '' && $text === '') {
					continue;
				}

				$out[] = array('title' => $title, 'text' => self::cut($text, self::DETAIL_TEXT_LENGTH));
			}

		}
		catch (Throwable $e) {
			KLog::log('The catalogue could not read the detail panes of product '.(int) $productId.': '.$e->getMessage(), 'warning');
		}

		return $out;
	}

	/**
	 * @param string $text
	 * @param int    $length
	 * @return string The text, ended with an ellipsis when it was longer.
	 */
	protected static function cut($text, $length) {
		return (mb_strlen($text) > $length) ? rtrim(mb_substr($text, 0, $length - 1)).'…' : $text;
	}

	/**
	 * What the storefront writes where a product's price would stand and the product has none of its
	 * own (base price 0): what its starting configuration costs ("from 12.00"), or "Price on request".
	 * '' when this visitor may not see prices (ConfigboxConfiguratorApiHelper::canSeePricing()) - the card
	 * then says nothing here; the templates write "Prices on request" instead where that is the reason.
	 *
	 * @param object $product
	 * @return string Plain text - escape it.
	 */
	public static function getCardPriceText($product) {

		try {

			if (ConfigboxConfiguratorApiHelper::canSeePricing() == false) {
				return '';
			}

			$from = !empty($product->isConfigurable) ? ConfigboxConfiguratorApiHelper::getFromPrice((int) $product->id) : null;

			if ($from !== null) {
				return sprintf(KText::_('PRODUCT_PRICE_FROM', 'from %s'), trim(strip_tags(html_entity_decode((string) cbprice(ConfigboxPrices::showNetPrices() ? $from['net'] : $from['gross']), ENT_QUOTES | ENT_HTML5, 'UTF-8'))));
			}

			return KText::_('PRODUCT_PRICE_ON_REQUEST', 'Price on request');

		}
		catch (Throwable $e) {
			return '';
		}
	}

	/**
	 * What a product looks like to a person: its description as plain text, its page and its picture.
	 * The part of the catalogue's projection that the product structure (cbx_shop_get_product,
	 * cbx_shop_start_configuration) carries too, so an assistant that reads a product can describe and
	 * show it without searching for it first.
	 *
	 * The picture is the product's own, or the store's default product picture where it has none; its
	 * address is absolute and public. `imageAlt` is what the storefront writes as the picture's alt
	 * text - the product's title.
	 *
	 * @param object $product from ConfigboxCacheHelper::getProduct()
	 * @return array url; description, imageUrl and imageAlt each only when there is one
	 */
	public static function getPresentation($product) {

		$out = array();

		$description = self::plainText(!empty($product->description) ? $product->description : (isset($product->longdescription) ? $product->longdescription : ''));

		if ($description !== '') {
			$out['description'] = (mb_strlen($description) > self::DESCRIPTION_LENGTH) ? rtrim(mb_substr($description, 0, self::DESCRIPTION_LENGTH - 1)).'…' : $description;
		}

		$out['url'] = self::getProductUrl($product);

		if (!empty($product->prod_image_href)) {
			$out['imageUrl'] = self::absoluteUrl((string) $product->prod_image_href);
			$out['imageAlt'] = (string) $product->title;
		}

		return $out;
	}

	/**
	 * The pictures of answers, where the store gave them one: the picture a customer clicks instead of
	 * a radio button (the "picker image"), or else the answer's own image.
	 *
	 * @param int[] $answerIds
	 * @return string[] answer id => absolute public address
	 */
	public static function getAnswerImageUrls(array $answerIds) {

		$answerIds = array_values(array_unique(array_filter(array_map('intval', $answerIds))));

		if (!count($answerIds)) {
			return array();
		}

		$out = array();

		try {

			$db = KenedoPlatform::getDb();
			$db->setPreparedQuery("SELECT `id`, `option_picker_image`, `option_image` FROM `#__configbox_answers` WHERE `id` IN (:ids) AND (`option_picker_image` <> '' OR `option_image` <> '')", array('ids' => $answerIds));

			$store = rtrim((string) KenedoPlatform::p()->getUrlDataStore(), '/');

			foreach ((array) $db->loadObjectList() as $row) {

				$picker = trim((string) $row->option_picker_image);
				$own = trim((string) $row->option_image);

				$out[(int) $row->id] = self::absoluteUrl(($picker !== '')
					? $store.'/public/answer_picker_images/'.rawurlencode($picker)
					: $store.'/public/answer_images/'.rawurlencode($own));
			}

		}
		catch (Throwable $e) {
			KLog::log('The catalogue could not read the answers\' pictures: '.$e->getMessage(), 'warning');
		}

		return $out;
	}

	/** @var string[]|null Published product lists, id => title. */
	protected static $listTitles = null;

	/**
	 * The names of the published product lists a product is in.
	 *
	 * @param int $productId
	 * @return string[]
	 */
	public static function getListNames($productId) {

		if (self::$listTitles === null) {

			self::$listTitles = array();

			try {

				// Through the model: a list's title is a translatable property, not a column.
				foreach ((array) KenedoModel::getModel('ConfigboxModelLists')->getRecords() as $record) {

					$title = isset($record->title) ? trim((string) $record->title) : '';

					if (!empty($record->id) && (string) $record->published === '1' && $title !== '') {
						self::$listTitles[(int) $record->id] = $title;
					}
				}

			}
			catch (Throwable $e) {
				KLog::log('The catalogue could not read the product lists: '.$e->getMessage(), 'warning');
			}
		}

		$names = array();

		try {

			foreach ((array) ConfigboxAssignmentsHelper::getProductListIds((int) $productId) as $listId) {
				if (isset(self::$listTitles[(int) $listId])) {
					$names[] = self::$listTitles[(int) $listId];
				}
			}

		}
		catch (Throwable $e) {
			// A product without lists is a product without lists.
		}

		return $names;
	}

	/**
	 * What a purchasing system identifies the product by. Only what the store filled in.
	 *
	 * @param object $product
	 * @return array gtin, mpn, brand, eclass, unspsc - each only when set
	 */
	public static function getIdentifiers($product) {

		$map = array('gtin' => 'gtin', 'mpn' => 'mpn', 'brand' => 'brand', 'eclass_code' => 'eclass', 'unspsc_code' => 'unspsc');
		$out = array();

		foreach ($map as $column => $key) {
			if (isset($product->{$column}) && trim((string) $product->{$column}) !== '') {
				$out[$key] = trim((string) $product->{$column});
			}
		}

		return $out;
	}

	/**
	 * Adds to a product's schema.org JSON-LD what a buying agent reads off a page: where the product
	 * is, what it is identified by, and - when this visitor may see prices - the offer.
	 *
	 * @param array  $jsonLd  The Product node built so far.
	 * @param object $product
	 * @return array
	 */
	public static function extendJsonLd(array $jsonLd, $product) {

		$jsonLd['url'] = self::getProductUrl($product);

		if (!empty($jsonLd['image'])) {
			// One URL, or a list of them (the product image plus the media gallery's pictures).
			$jsonLd['image'] = is_array($jsonLd['image'])
				? array_map(function($url) { return self::absoluteUrl((string) $url); }, $jsonLd['image'])
				: self::absoluteUrl((string) $jsonLd['image']);
		}

		if (!empty($jsonLd['description'])) {
			$jsonLd['description'] = self::plainText($jsonLd['description']);
		}

		$identifiers = self::getIdentifiers($product);

		if (isset($identifiers['gtin'])) {
			$jsonLd['gtin'] = $identifiers['gtin'];
		}

		if (isset($identifiers['mpn'])) {
			$jsonLd['mpn'] = $identifiers['mpn'];
		}

		if (isset($identifiers['brand'])) {
			$jsonLd['brand'] = array('@type' => 'Brand', 'name' => $identifiers['brand']);
		}

		$projected = ConfigboxConfiguratorApiHelper::projectProduct($product);

		// No offer for somebody who may not see the price: a page that hides it must not publish it
		// in its markup either. A product priced by its configuration offers from what its starting
		// configuration costs - and makes no offer when that is nothing, rather than a price of 0.
		$offerPrice = !empty($projected['priceDependsOnConfiguration'])
			? (isset($projected['fromPrice']) ? $projected['fromPrice'] : null)
			: (isset($projected['basePrice']) ? $projected['basePrice'] : null);

		if ($offerPrice !== null && $offerPrice['net'] !== null) {

			$net = ConfigboxPrices::showNetPrices();
			$price = ($net || $offerPrice['gross'] === null) ? $offerPrice['net'] : $offerPrice['gross'];

			$offer = array(
				'@type'         => 'Offer',
				'url'           => $jsonLd['url'],
				'priceCurrency' => $offerPrice['currency'],
				'price'         => $price,
				'availability'  => 'https://schema.org/InStock',
				'priceSpecification' => array(
					'@type'                 => 'UnitPriceSpecification',
					'price'                 => $price,
					'priceCurrency'         => $offerPrice['currency'],
					'valueAddedTaxIncluded' => !$net,
				),
			);

			// A configurable product's price is where it starts, not what it costs.
			if (!empty($projected['isConfigurable'])) {
				$offer['priceSpecification']['minPrice'] = $price;
				unset($offer['priceSpecification']['price']);
			}

			if (isset($product->dispatch_time) && $product->dispatch_time !== null && $product->dispatch_time !== '') {
				$offer['deliveryLeadTime'] = array('@type' => 'QuantitativeValue', 'value' => (int) $product->dispatch_time, 'unitCode' => 'DAY');
			}

			$jsonLd['offers'] = $offer;
		}

		return $jsonLd;
	}

	/**
	 * /llms.txt - the plain-text signpost: what this store is, and where a machine finds its catalogue
	 * and its tools. Markdown, as the convention has it.
	 *
	 * @return string
	 */
	public static function getLlmsTxt() {

		$store = ConfigboxStoreHelper::getStoreRecord();
		$name = !empty($store->shopname) ? (string) $store->shopname : 'ConfigBox store';
		$base = rtrim(ConfigboxOauthHelper::getIssuer(), '/');

		$lines = array();
		$lines[] = '# '.$name;
		$lines[] = '';
		$lines[] = '> A store of configurable products. Each product is configured by answering its questions; the price follows the configuration.';
		$lines[] = '';
		$lines[] = '## For AI agents';
		$lines[] = '';
		$lines[] = '- [MCP server]('.ConfigboxOauthHelper::getResourceUri().'): Model Context Protocol endpoint (Streamable HTTP, JSON-RPC over POST). Tools to search the catalogue, configure a product, work a cart'
			.(ConfigboxStorefrontCommerceHelper::isAvailable() ? ', request quotes and place orders' : '').'.';
		$lines[] = '- [Server card]('.$base.'/.well-known/mcp.json): what the server offers and how to authenticate, as JSON.';
		$lines[] = '- [Authorization]('.$base.'/.well-known/oauth-authorization-server): OAuth 2.1 with PKCE and dynamic client registration. A customer signs in and approves what their assistant may do.';
		$lines[] = self::isPublicCatalogEnabled()
			? '- The catalogue can be read WITHOUT a token: call the MCP server\'s read tools (`cbx_shop_list_products`, `cbx_shop_get_product`) with no Authorization header. Prices are the public ones. Requests are rate limited.'
			: '- Every tool needs a token. Start at the authorization link above.';
		$lines[] = '';
		$lines[] = '## Products';
		$lines[] = '';

		// As an anonymous visitor sees it, whoever asks.
		$snapshot = ConfigboxUserHelper::getUserIdSnapshot();

		try {

			ConfigboxUserHelper::setUserId(ConfigboxApiTokenHelper::getPublicUserId());

			$catalog = self::search('', self::MAX_LIMIT, 0);

			foreach ($catalog['products'] as $product) {

				$line = '- ['.$product['title'].']('.$product['url'].')';
				$facts = array();

				if (!empty($product['sku'])) {
					$facts[] = 'SKU '.$product['sku'];
				}

				// Net or gross as the store shows prices to a visitor, and said so - a bare figure
				// invites the wrong assumption. A product priced entirely by its configuration (base
				// price zero) is "from" what its starting configuration costs, or gets no figure at
				// all - never "from 0".
				$price = !empty($product['priceDependsOnConfiguration']) ? ($product['fromPrice'] ?? null) : ($product['basePrice'] ?? null);

				if (isset($price['net']) && (float) $price['net'] > 0) {

					$net = (ConfigboxPrices::showNetPrices() || $price['gross'] === null);
					$amount = $net ? $price['net'] : $price['gross'];

					$facts[] = (!empty($product['isConfigurable']) ? 'from ' : '')
						.ConfigboxCurrencyHelper::getFormatted($amount).' '.($net ? 'net' : 'incl. tax');
				}
				elseif (!empty($product['priceDependsOnConfiguration'])) {
					$facts[] = 'price depends on the configuration';
				}

				if (!empty($product['description'])) {
					$facts[] = $product['description'];
				}

				$lines[] = $line.($facts ? ': '.implode(' - ', $facts) : '');
			}

			if ($catalog['total'] > count($catalog['products'])) {
				$lines[] = '- … and '.($catalog['total'] - count($catalog['products'])).' more: page through them with `cbx_shop_list_products`.';
			}

		}
		finally {
			ConfigboxUserHelper::restoreUserIdSnapshot($snapshot);
		}

		return implode("\n", $lines)."\n";
	}

	/**
	 * /.well-known/mcp.json - the server card: what a client can learn before it connects.
	 *
	 * @return array
	 */
	public static function getServerCard() {

		$store = ConfigboxStoreHelper::getStoreRecord();
		$base = rtrim(ConfigboxOauthHelper::getIssuer(), '/');
		$publicTools = array();
		$tools = array();

		$readScope = ConfigboxApiTokenHelper::scope(ConfigboxApiTokenHelper::AREA_STOREFRONT, ConfigboxApiTokenHelper::LEVEL_READ);

		foreach (ConfigboxStorefrontMcpHelper::getTools() as $name => $tool) {

			$tools[] = array(
				'name'        => $name,
				'description' => (string) $tool['summary'],
				'scope'       => (string) $tool['scope'],
			);

			if ($tool['scope'] === $readScope) {
				$publicTools[] = $name;
			}
		}

		return array(
			'name'             => 'ConfigBox storefront',
			'version'          => ConfigboxMcpHelper::getServerVersion(),
			'title'            => !empty($store->shopname) ? (string) $store->shopname : 'ConfigBox store',
			'description'      => 'Search this store\'s catalogue of configurable products, configure them, and work a cart'
				.(ConfigboxStorefrontCommerceHelper::isAvailable() ? ' - and request quotes and place orders for a customer.' : '.'),
			'endpoint'         => ConfigboxOauthHelper::getResourceUri(),
			'transport'        => 'streamable-http',
			'protocolVersions' => ConfigboxMcpHelper::getSupportedVersions(),
			'authentication'   => array(
				'required'                 => !self::isPublicCatalogEnabled(),
				'anonymous'                => self::isPublicCatalogEnabled()
					? array('tools' => $publicTools, 'note' => 'Read-only, public prices, rate limited. Send no Authorization header.')
					: null,
				'schemes'                  => array('oauth2', 'bearer'),
				'protectedResourceMetadata' => ConfigboxOauthHelper::getPrMetadataUrl(),
				'authorizationServer'      => $base.'/.well-known/oauth-authorization-server',
				'scopes'                   => ConfigboxOauthHelper::supportedScopes(),
			),
			'capabilities'     => array('tools' => true, 'resources' => false, 'prompts' => false),
			// The card format itself lists no tools (a client asks the server); kept under our own
			// namespace for a crawler that wants to know what is here without connecting.
			'_meta'            => array('at.configbox/tools' => $tools),
			'documentation'    => $base.'/llms.txt',
		);
	}

	// ================================================================================================
	// URLs and text
	// ================================================================================================

	/**
	 * @param object $product
	 * @return string The product's page, absolute.
	 */
	public static function getProductUrl($product) {
		// Where the host has the product pages (Magento), its page is the one to give: ConfigBox's own is none there.
		$platform = KenedoPlatform::p();
		$hostUrl = method_exists($platform, 'getHostProductUrl') ? (string) $platform->getHostProductUrl((int) $product->id) : '';

		return ($hostUrl !== '') ? $hostUrl : self::absoluteUrl(KLink::getShareableRoute('index.php?option=com_configbox&view=product&prod_id='.(int) $product->id));
	}

	/**
	 * @param string $url
	 * @return string
	 */
	public static function absoluteUrl($url) {

		$url = (string) $url;

		if ($url === '' || preg_match('#^https?://#i', $url)) {
			return $url;
		}

		$base = rtrim((string) KenedoPlatform::p()->getUrlBase(), '/');
		$host = preg_replace('#^(https?://[^/]+).*$#i', '$1', $base);

		return ((strpos($url, '/') === 0) ? $host : $base.'/').$url;
	}

	/**
	 * @param string $html
	 * @return string One paragraph of text.
	 */
	public static function plainText($html) {
		return trim(preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags((string) $html), ENT_QUOTES | ENT_HTML5, 'UTF-8')));
	}

}
