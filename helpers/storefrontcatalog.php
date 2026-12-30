<?php
defined('CB_VALID_ENTRY') or die();

use Rovexo\CbxCore\Cbx;
use Rovexo\CbxCore\Framework\Platform\MenuPages;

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
		$db->setQuery("SELECT `id` FROM `#__cbx_products` WHERE `published` = 1 ORDER BY `id`");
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
	 * For a product with a generated image (visualization_type generated, ConfigboxVisualization) or a layered
	 * visualization (composite). The latter's file is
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

			if (ConfigboxVisualization::isGenerated($product)) {
				$picture = ConfigboxVisualization::getForPosition($positionId, ConfigboxVisualization::MODE_VISITOR);
				return ($picture->imageUrl === '') ? null : array('url' => self::absoluteUrl($picture->imageUrl), 'alt' => (string) $product->title);
			}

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
	 * What the storefront prints as a product's price - on the product list's cards and on the product
	 * page - for THIS visitor. Both price gates apply (ConfigboxConfiguratorApiHelper::mayShowPrices():
	 * the customer group and the product's own switch; the recurring price has its switch too): where
	 * they are closed, nothing here carries a figure, `visible` is false and the page prints no price.
	 *
	 * What stands where the price would be, in this order: the product's custom price text; its base
	 * price (with the was price, struck through, where it has one); for a configurable product with a
	 * base price of 0, what its starting configuration costs ("from € 352.00"); else "Price on request".
	 *
	 * @param object $product from ConfigboxCacheHelper::getProduct()
	 * @return array{visible: bool, figure: string, format: string, text: string, was: string,
	 *               amount: float|null, recurring: string, recurringWas: string, recurringLabel: string}
	 *               figure: the formatted amount (cbprice() markup) or ''; format: '%s' or the "from %s"
	 *               text, plain - the template escapes it and puts the figure in; text: a price text
	 *               without a figure of its own (the custom text, "Price on request"), plain; amount:
	 *               the figure as a number (what sorting by price reads), null where there is none;
	 *               recurring / recurringWas: markup, '' where hidden or none.
	 */
	public static function getPriceDisplay($product) {

		$display = array(
			'visible' => false, 'figure' => '', 'format' => '%s', 'text' => '', 'was' => '', 'amount' => null,
			'recurring' => '', 'recurringWas' => '', 'recurringLabel' => '',
		);

		$productId = (int) $product->id;

		if (ConfigboxConfiguratorApiHelper::mayShowPrices($productId)) {

			$display['visible'] = true;

			if ($product->wasPrice != 0) {
				$display['was'] = cbprice($product->wasPrice);
			}

			if ($product->custom_price_text) {
				$display['text'] = (string) $product->custom_price_text;
			}
			elseif ($product->price != 0) {
				$display['figure'] = cbprice($product->price);
				$display['amount'] = (float) $product->price;
			}
			else {

				$from = !empty($product->isConfigurable) ? ConfigboxConfiguratorApiHelper::getFromPrice($productId) : null;

				if ($from !== null) {
					$display['amount'] = (float) (ConfigboxPrices::showNetPrices() ? $from['net'] : $from['gross']);
					$display['figure'] = cbprice($display['amount']);
					$display['format'] = KText::_('PRODUCT_PRICE_FROM', 'from %s');
				}
				else {
					$display['text'] = KText::_('PRODUCT_PRICE_ON_REQUEST', 'Price on request');
				}

			}

		}

		if (ConfigboxConfiguratorApiHelper::mayShowRecurringPrices($productId)) {

			$display['recurringLabel'] = (string) $product->priceLabelRecurring;

			if ($product->wasPriceRecurring != 0) {
				$display['recurringWas'] = cbprice($product->wasPriceRecurring);
			}

			if ($product->custom_price_text_recurring) {
				$display['recurring'] = hsc($product->custom_price_text_recurring);
			}
			elseif ($product->priceRecurring != 0) {
				$display['recurring'] = cbprice($product->priceRecurring);
			}

		}

		return $display;

	}

	/**
	 * The price as the product list's cards and the product page print it (storefront.css, .cb-price):
	 * the was price struck through, the figure ("from" before it where it is one) or the price text,
	 * and the recurring price on a line of its own. '' when nothing is to be shown.
	 *
	 * @param array $display from getPriceDisplay()
	 * @param string $note A word after the figure ("net"), plain text; only where there is a figure
	 * @return string
	 */
	public static function getPriceHtml(array $display, $note = '') {

		$parts = array();

		if ($display['was'] !== '') {
			$parts[] = '<s class="cb-price-was">'.$display['was'].'</s>';
		}

		if ($display['figure'] !== '') {
			$figure = '<span class="cb-price-figure">'.$display['figure'].'</span>';
			$parts[] = '<span class="cb-price-main">'.sprintf(hsc($display['format']), $figure).'</span>';
			if ($note !== '') {
				$parts[] = '<span class="cb-price-note">'.hsc($note).'</span>';
			}
		}
		elseif ($display['text'] !== '') {
			$parts[] = '<span class="cb-price-main cb-price-text">'.hsc($display['text']).'</span>';
		}

		if ($display['recurring'] !== '') {
			$recurring = ($display['recurringWas'] !== '') ? '<s class="cb-price-was">'.$display['recurringWas'].'</s> ' : '';
			$recurring .= '<span class="cb-price-figure">'.$display['recurring'].'</span>';
			$recurring .= ($display['recurringLabel'] !== '') ? ' <span class="cb-price-note">'.hsc($display['recurringLabel']).'</span>' : '';
			$parts[] = '<span class="cb-price-recurring">'.$recurring.'</span>';
		}

		return $parts ? implode(' ', $parts) : '';

	}

	/**
	 * Whether the storefront offers to put a product into the cart straight from the product list or
	 * the product page - "Buy" for a product without a configurator, "Buy as shown" beside
	 * "Configure" for one with: the product's "Show buy button" is on and, for a configurable
	 * product, its "Offer to buy it as shown" is on and the configuration a customer starts with is
	 * complete (every required question has a preset answer). Otherwise "Buy" would only lead into
	 * the configurator with a message. Somebody signed in who can neither order nor do anything else
	 * with a cart is not offered it (ConfigboxBuyingOptions::offersBuying()). The starting configuration is computed only when both switches
	 * are on - it is the expensive part.
	 *
	 * @param object $product from ConfigboxCacheHelper::getProduct()
	 * @return bool
	 */
	public static function canBuyAsShown($product) {

		if (self::offersBuy($product) == false || ConfigboxBuyingOptions::offersBuying((int) $product->id) == false) {
			return false;
		}

		return empty($product->isConfigurable) || ConfigboxConfiguratorApiHelper::isCompleteAsShown((int) $product->id);

	}

	/**
	 * What the product's own switches say about buying it without the configurator, leaving open whether
	 * its preset answers are complete - asking costs nothing.
	 *
	 * @param object $product from ConfigboxCacheHelper::getProduct()
	 * @return bool
	 */
	public static function offersBuy($product) {

		if (empty($product->show_buy_button)) {
			return false;
		}

		return empty($product->isConfigurable) || (string) ($product->show_buy_as_shown ?? '1') !== '0';

	}

	/**
	 * The store's main product list: the one the "Products" entry of its menu shows. Its tabs are on the
	 * pages of the lists that share products with it, and with pages in the menu (Joomla) their addresses hang off its item.
	 *
	 * With pages in the menu: the list of the item KenedoRouterHelper::getMainListMenuItemId() finds. Elsewhere, and
	 * without any list in the menu: "Product List for continue shopping", else the list with the most products.
	 *
	 * @return int 0 for none
	 */
	public static function getMainListId() {

		if (Cbx::container()->has(MenuPages::class)) {
			$item = KenedoRouterHelper::getJoomlaMenuItemData(KenedoRouterHelper::getMainListMenuItemId());
			if ($item && !empty($item->query['list_id'])) {
				return (int) $item->query['list_id'];
			}
		}

		$db = KenedoPlatform::getDb();
		$db->setPreparedQuery("
			SELECT l.`id`
			FROM `#__cbx_lists` AS l
			LEFT JOIN `#__cbx_xref_list_product` AS x ON x.`list_id` = l.`id`
			WHERE l.`published` = '1'
			GROUP BY l.`id`
			ORDER BY (l.`id` = :continueListId) DESC, COUNT(x.`product_id`) DESC, l.`id`
			LIMIT 1", array('continueListId' => (int) CbSettings::getInstance()->get('continue_list_id')));

		return (int) $db->loadResult();

	}

	/**
	 * The product list a product's breadcrumb leads back to: the first of the product's published lists
	 * that has a page on the storefront. A list without one (made for a filter chip only, or with no
	 * menu item) would give the customer an address the website has no place for.
	 *
	 * @param int $productId
	 * @return int 0 when none of its lists has a page
	 */
	public static function getBreadcrumbListId($productId) {

		foreach (ConfigboxAssignmentsHelper::getProductListIds($productId) as $listId) {
			if (KenedoPlatform::p()->hasProductListPage((int) $listId)) {
				return (int) $listId;
			}
		}

		return 0;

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
			$db->setPreparedQuery("SELECT `id`, `option_picker_image`, `option_image` FROM `#__cbx_answers` WHERE `id` IN (:ids) AND (`option_picker_image` <> '' OR `option_image` <> '')", array('ids' => $answerIds));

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

		$readScope = ConfigboxApiTokenHelper::scope(ConfigboxApiTokenHelper::AREA_SHOP, ConfigboxApiTokenHelper::LEVEL_VIEW);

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
	 * Called by ConfigBox's product list and product page before they show anything.
	 *
	 * @throws Exception (404, the host's "page not found") where the host has the product pages
	 * @see InterfaceKenedoPlatform::hostOwnsProductPages()
	 */
	public static function requireOwnProductPages() {
		if (KenedoPlatform::p()->hostOwnsProductPages()) {
			throw new Exception(KText::_('LOCATOR_NOT_FOUND', 'Page not found'), 404);
		}
	}

	/**
	 * @param object $product
	 * @return string The product's page, absolute. Where the host has the product pages (Magento) that is the
	 *                host's, and for a product the host does not sell its configurator.
	 */
	public static function getProductUrl($product) {

		$platform = KenedoPlatform::p();

		if ($platform->hostOwnsProductPages()) {
			$hostUrl = method_exists($platform, 'getHostProductUrl') ? (string) $platform->getHostProductUrl((int) $product->id) : '';
			if ($hostUrl !== '') {
				return self::absoluteUrl($hostUrl);
			}
			// Not getConfiguratorPageUrl(): that is for the page being rendered and has the session's form key in it
			return empty($product->isConfigurable)
				? self::getProductListUrl(0, false)
				: self::absoluteUrl(KLink::getShareableRoute('index.php?option=com_configbox&view=configuratorpage&prod_id='.(int) $product->id.'&page_id='.(int) $product->firstPageId));
		}

		return self::absoluteUrl(KLink::getShareableRoute('index.php?option=com_configbox&view=product&prod_id='.(int) $product->id));
	}

	/**
	 * @param int  $listId
	 * @param bool $encode ready for an HTML attribute
	 * @return string The list's page; where the host has the shop's lists (Magento) the shop's start page.
	 */
	public static function getProductListUrl($listId, $encode = true) {

		$platform = KenedoPlatform::p();

		if ($platform->hostOwnsProductPages()) {
			$url = method_exists($platform, 'getHostShopUrl') ? (string) $platform->getHostShopUrl() : '';
			$url = ($url !== '') ? $url : $platform->getUrlBase();
			return $encode ? hsc($url) : $url;
		}

		return (string) KLink::getRoute('index.php?option=com_configbox&view=productlist&list_id='.(int) $listId, $encode);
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
