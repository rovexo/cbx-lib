<?php
defined('CB_VALID_ENTRY') or die();

/**
 * The product media gallery: what a product shows in its slideshow, and the same items as plain data
 * for agents, the assistant and the product page's JSON-LD.
 *
 * A product's gallery is its main image (`prod_image`) followed by the published media items in the
 * order the store put them in. A media item is one of four kinds:
 *
 *   image    an uploaded picture
 *   video    an uploaded video file, played by the browser's own player
 *   youtube  a YouTube video, played from youtube-nocookie.com once the visitor asks for it
 *   embed    any https page meant to sit in an iframe (Vimeo, a 3D viewer, a tour)
 *
 * WHAT THE STOREFRONT PROMISES, and where it is kept:
 *   - nothing from YouTube or an embed's host is loaded before the visitor presses play; the
 *     YouTube still is a local copy, fetched when the item is saved (@see fetchYoutubePoster)
 *   - nothing plays by itself, and whatever plays stops when its slide is left (assets/javascript/
 *     productmedia.js)
 *
 * @see ConfigboxModelProductMedia the records
 * @see ConfigboxViewProductmedia  the slideshow
 * @see docs/technical/com_configbox_product_media.md
 */
class ConfigboxProductMediaHelper {

	const TYPE_IMAGE = 'image';
	const TYPE_VIDEO = 'video';
	const TYPE_YOUTUBE = 'youtube';
	const TYPE_EMBED = 'embed';

	/** File extensions an image item takes. */
	const IMAGE_EXTENSIONS = array('jpg', 'jpeg', 'png', 'gif', 'webp');

	/** File extensions a video item takes - what every current browser plays without a plugin. */
	const VIDEO_EXTENSIONS = array('mp4', 'webm', 'm4v');

	/** What the slideshow's player is told a video file is, by extension. */
	const VIDEO_MIME_TYPES = array('mp4' => 'video/mp4', 'm4v' => 'video/mp4', 'webm' => 'video/webm');

	/** Where YouTube serves its stills. Only the server ever talks to it, when the item is saved. */
	const YOUTUBE_STILL_URL = 'https://i.ytimg.com/vi/%s/hqdefault.jpg';

	/** The privacy-enhanced player host. */
	const YOUTUBE_EMBED_HOST = 'https://www.youtube-nocookie.com';

	/** @var array[] Memo of getItems() per product and language. */
	protected static $memo = array();

	/**
	 * @return string[] type => label, in the order the admin dropdown offers them
	 */
	public static function getTypeLabels() {
		return array(
			self::TYPE_IMAGE   => KText::_('PRODUCT_MEDIA_TYPE_IMAGE', 'Picture'),
			self::TYPE_VIDEO   => KText::_('PRODUCT_MEDIA_TYPE_VIDEO', 'Video file'),
			self::TYPE_YOUTUBE => KText::_('PRODUCT_MEDIA_TYPE_YOUTUBE', 'YouTube video'),
			self::TYPE_EMBED   => KText::_('PRODUCT_MEDIA_TYPE_EMBED', 'Embedded page (Vimeo and others)'),
		);
	}

	/** @return string Directory of the uploaded pictures and videos */
	public static function getDirFiles() {
		return KenedoPlatform::p()->getDirDataStore().'/public/product_media';
	}

	/** @return string URL of the uploaded pictures and videos */
	public static function getUrlFiles() {
		return KenedoPlatform::p()->getUrlDataStore().'/public/product_media';
	}

	/** @return string Directory of the still images (posters) */
	public static function getDirPosters() {
		return KenedoPlatform::p()->getDirDataStore().'/public/product_media_posters';
	}

	/** @return string URL of the still images (posters) */
	public static function getUrlPosters() {
		return KenedoPlatform::p()->getUrlDataStore().'/public/product_media_posters';
	}

	// ---------------------------------------------------------------------------------------------
	// Reading what an operator typed
	// ---------------------------------------------------------------------------------------------

	/**
	 * The 11-character video id out of whatever an operator pasted: the id itself, a watch, share,
	 * shorts, live or embed address, with or without www/m/music and extra parameters.
	 *
	 * @param string $input
	 * @return string The id, '' when there is none in it
	 */
	public static function parseYoutubeId($input) {

		$input = trim((string) $input);

		if ($input === '') {
			return '';
		}

		if (preg_match('/^[A-Za-z0-9_-]{11}$/', $input)) {
			return $input;
		}

		if (!preg_match('#^(https?:)?//#i', $input)) {
			$input = 'https://'.$input;
		}

		$parts = parse_url($input);

		if (!$parts || empty($parts['host'])) {
			return '';
		}

		$host = strtolower($parts['host']);
		$path = isset($parts['path']) ? $parts['path'] : '';

		if ($host === 'youtu.be' || $host === 'www.youtu.be') {
			return preg_match('#^/([A-Za-z0-9_-]{11})#', $path, $m) ? $m[1] : '';
		}

		$youtubeHosts = array('youtube.com', 'www.youtube.com', 'm.youtube.com', 'music.youtube.com', 'youtube-nocookie.com', 'www.youtube-nocookie.com');

		if (!in_array($host, $youtubeHosts, true)) {
			return '';
		}

		if (!empty($parts['query'])) {
			parse_str($parts['query'], $query);
			if (isset($query['v']) && is_string($query['v']) && preg_match('/^[A-Za-z0-9_-]{11}$/', $query['v'])) {
				return $query['v'];
			}
		}

		if (preg_match('#^/(embed|shorts|live|v|e)/([A-Za-z0-9_-]{11})#', $path, $m)) {
			return $m[2];
		}

		return '';
	}

	/**
	 * The address an embed item may show, or '' when it may not show it at all.
	 *
	 * HTTPS ONLY, and nothing that is not an address: no javascript: or data:, no user name or
	 * password in it. The frame is sandboxed on the storefront besides (@see getEmbedSandbox), so a
	 * page that turns out to be hostile still cannot navigate the shop or open its cookies.
	 *
	 * @param string $url
	 * @return string
	 */
	public static function normalizeEmbedUrl($url) {

		$url = trim((string) $url);

		if ($url === '' || strlen($url) > 1000 || preg_match('/[\s<>"]/', $url)) {
			return '';
		}

		$parts = parse_url($url);

		if (!$parts || strtolower($parts['scheme'] ?? '') !== 'https' || empty($parts['host'])) {
			return '';
		}

		if (isset($parts['user']) || isset($parts['pass'])) {
			return '';
		}

		return $url;
	}

	/**
	 * What the embed frame may do: run its own scripts and its own player, go full screen - and not
	 * navigate the shop's page, submit forms to it or open windows without the visitor's click.
	 *
	 * @return string
	 */
	public static function getEmbedSandbox() {
		return 'allow-scripts allow-same-origin allow-presentation allow-popups';
	}

	/**
	 * @param string $fileName
	 * @return string lowercase extension
	 */
	public static function getExtension($fileName) {
		return strtolower(pathinfo((string) $fileName, PATHINFO_EXTENSION));
	}

	// ---------------------------------------------------------------------------------------------
	// The items
	// ---------------------------------------------------------------------------------------------

	/**
	 * A product's published media items in the store's order, as records.
	 *
	 * @param int    $productId
	 * @param string $languageTag '' for the current language
	 * @return ConfigboxRecordProductMedia[]
	 */
	public static function getItems($productId, $languageTag = '') {

		$productId = (int) $productId;
		$languageTag = $languageTag ?: KText::getLanguageTag();

		if (!$productId) {
			return array();
		}

		if (!isset(self::$memo[$productId][$languageTag])) {

			$model = KenedoModel::getModel('ConfigboxModelProductMedia');
			$records = $model->getRecords(
				array('productmedia.product_id' => $productId),
				array(),
				array('propertyName' => 'productmedia.ordering', 'direction' => 'ASC'),
				$languageTag
			);

			$items = array();

			foreach ((array) $records as $record) {
				if ((int) ConfigboxDraftVisibility::present('product-media', $record)->published === 1 && self::isUsable($record)) {
					$items[] = $record;
				}
			}

			self::$memo[$productId][$languageTag] = $items;
		}

		return self::$memo[$productId][$languageTag];
	}

	/** Forgets what getItems() read - after a write in the same request. */
	public static function forget() {
		self::$memo = array();
	}

	/**
	 * Whether a record has what its kind needs to be shown - a file that is there, a video id, an
	 * address. An item missing it is left out rather than shown as an empty slide.
	 *
	 * @param object $record
	 * @return bool
	 */
	public static function isUsable($record) {

		switch ((string) $record->media_type) {

			case self::TYPE_IMAGE:
				return !empty($record->file) && in_array(self::getExtension($record->file), self::IMAGE_EXTENSIONS, true);

			case self::TYPE_VIDEO:
				return !empty($record->file) && in_array(self::getExtension($record->file), self::VIDEO_EXTENSIONS, true);

			case self::TYPE_YOUTUBE:
				return (bool) preg_match('/^[A-Za-z0-9_-]{11}$/', (string) $record->youtube_id);

			case self::TYPE_EMBED:
				return self::normalizeEmbedUrl($record->embed_url) !== '';

		}

		return false;
	}

	/**
	 * The slides of a product's slideshow: the main image first, then the media items.
	 *
	 * Relative URLs, as the page uses them. Every slide has the same keys:
	 * type, src, poster, mime, youtubeId, embedUrl, title, alt.
	 *
	 * @param object $product ConfigboxProductData (needs id, title, prod_image_href)
	 * @return array[]
	 */
	public static function getSlides($product) {

		$slides = array();
		$productTitle = (string) $product->title;
		$items = self::getItems($product->id);

		// The product's own picture leads. The store's "no picture" placeholder (which the product
		// cache puts in prod_image_href when the product has none) only stands in when there is
		// nothing else to show - a gallery opening on "no picture" before the real pictures would be
		// worse than the page without a gallery.
		if (self::hasOwnImage($product) || (!$items && !empty($product->prod_image_href))) {
			$slides[] = self::slide(self::TYPE_IMAGE, array(
				'src'   => (string) $product->prod_image_href,
				'alt'   => $productTitle,
			));
		}

		foreach ($items as $record) {
			$slides[] = self::slideFromRecord($record, $productTitle);
		}

		return $slides;
	}

	/**
	 * @param object $record
	 * @param string $productTitle Used for the alt text where the item has none
	 * @return array
	 */
	public static function slideFromRecord($record, $productTitle = '') {

		$title = trim((string) $record->title);
		$alt = trim((string) $record->alt);

		if ($alt === '') {
			$alt = ($title !== '') ? $title : $productTitle;
		}

		$poster = !empty($record->poster) ? self::getUrlPosters().'/'.$record->poster : '';

		switch ((string) $record->media_type) {

			case self::TYPE_IMAGE:
				return self::slide(self::TYPE_IMAGE, array(
					'src' => self::getUrlFiles().'/'.$record->file,
					'title' => $title, 'alt' => $alt, 'id' => (int) $record->id,
				));

			case self::TYPE_VIDEO:
				$extension = self::getExtension($record->file);
				return self::slide(self::TYPE_VIDEO, array(
					'src' => self::getUrlFiles().'/'.$record->file,
					'mime' => self::VIDEO_MIME_TYPES[$extension] ?? 'video/mp4',
					'poster' => $poster,
					'title' => $title, 'alt' => $alt, 'id' => (int) $record->id,
				));

			case self::TYPE_YOUTUBE:
				return self::slide(self::TYPE_YOUTUBE, array(
					'youtubeId' => (string) $record->youtube_id,
					'embedUrl' => self::getYoutubeEmbedUrl($record->youtube_id),
					'poster' => $poster,
					'title' => $title, 'alt' => $alt, 'id' => (int) $record->id,
				));

			default:
				return self::slide(self::TYPE_EMBED, array(
					'embedUrl' => self::normalizeEmbedUrl($record->embed_url),
					'poster' => $poster,
					'title' => $title, 'alt' => $alt, 'id' => (int) $record->id,
				));
		}
	}

	/**
	 * @param string $type
	 * @param array  $values
	 * @return array
	 */
	protected static function slide($type, array $values) {
		return array_merge(array(
			'id'        => 0,
			'type'      => $type,
			'src'       => '',
			'poster'    => '',
			'mime'      => '',
			'youtubeId' => '',
			'embedUrl'  => '',
			'title'     => '',
			'alt'       => '',
		), $values);
	}

	/**
	 * The player address of a YouTube video, privacy-enhanced, with the JS API on (so the slideshow
	 * can pause it) and autoplay - it is only ever loaded by the visitor's click on play.
	 *
	 * @param string $youtubeId
	 * @return string
	 */
	public static function getYoutubeEmbedUrl($youtubeId) {
		return self::YOUTUBE_EMBED_HOST.'/embed/'.rawurlencode((string) $youtubeId).'?enablejsapi=1&rel=0&playsinline=1&autoplay=1';
	}

	// ---------------------------------------------------------------------------------------------
	// For agents and the assistant
	// ---------------------------------------------------------------------------------------------

	/**
	 * A product's media items as public data: what an agent or the assistant may show or link to.
	 *
	 * The gallery items only - the product's main image is the product's own `imageUrl` / `image`
	 * wherever products are described. Absolute URLs, no server paths, nothing unpublished.
	 *
	 * Each item: type (image | video | youtube | embed), url (the file, or the YouTube watch page),
	 * embedUrl (youtube and embed), youtubeId (youtube), thumbnailUrl (a still, '' when there is
	 * none), title, alt.
	 *
	 * @param int    $productId
	 * @param string $languageTag '' for the current language
	 * @return array[]
	 */
	public static function getMedia($productId, $languageTag = '') {

		$out = array();

		foreach (self::getItems($productId, $languageTag) as $record) {

			$slide = self::slideFromRecord($record);

			$item = array(
				'type'         => $slide['type'],
				'url'          => '',
				'embedUrl'     => '',
				'youtubeId'    => '',
				'thumbnailUrl' => $slide['poster'] !== '' ? self::absolute($slide['poster']) : '',
				'title'        => $slide['title'],
				'alt'          => $slide['alt'],
			);

			switch ($slide['type']) {

				case self::TYPE_IMAGE:
					$item['url'] = self::absolute($slide['src']);
					$item['thumbnailUrl'] = $item['url'];
					break;

				case self::TYPE_VIDEO:
					$item['url'] = self::absolute($slide['src']);
					break;

				case self::TYPE_YOUTUBE:
					$item['youtubeId'] = $slide['youtubeId'];
					$item['url'] = 'https://www.youtube.com/watch?v='.rawurlencode($slide['youtubeId']);
					$item['embedUrl'] = self::YOUTUBE_EMBED_HOST.'/embed/'.rawurlencode($slide['youtubeId']);
					break;

				case self::TYPE_EMBED:
					$item['embedUrl'] = $slide['embedUrl'];
					break;
			}

			$out[] = $item;
		}

		return $out;
	}

	/**
	 * The product's pictures for schema.org's `image`: the main image, then every gallery picture.
	 * Absolute URLs.
	 *
	 * @param object $product ConfigboxProductData
	 * @return string[]
	 */
	public static function getImageUrls($product) {

		$urls = array();

		if (self::hasOwnImage($product)) {
			$urls[] = self::absolute((string) $product->prod_image_href);
		}

		foreach (self::getMedia($product->id) as $item) {
			if ($item['type'] === self::TYPE_IMAGE) {
				$urls[] = $item['url'];
			}
		}

		// No picture of its own and none in the gallery: what the page shows, the placeholder.
		if (!$urls && !empty($product->prod_image_href)) {
			$urls[] = self::absolute((string) $product->prod_image_href);
		}

		return array_values(array_unique($urls));
	}

	/**
	 * Whether the product has a picture of its own, as opposed to the store's placeholder that the
	 * product cache puts into prod_image_href when it has none.
	 *
	 * @param object $product ConfigboxProductData
	 * @return bool
	 */
	public static function hasOwnImage($product) {
		return !empty($product->prod_image) && !empty($product->prod_image_href);
	}

	/**
	 * @param string $url
	 * @return string
	 */
	protected static function absolute($url) {
		return ConfigboxStorefrontCatalogHelper::absoluteUrl($url);
	}

	// ---------------------------------------------------------------------------------------------
	// The YouTube still
	// ---------------------------------------------------------------------------------------------

	/**
	 * Copies a YouTube video's still into the store, as the item's poster, so the storefront can
	 * show it without asking YouTube for anything before the visitor presses play.
	 *
	 * Through ConfigboxImageFetchHelper, which checks the address and the bytes. Best effort: a
	 * server that cannot reach YouTube leaves the poster empty, and the slide shows a plain play
	 * button instead. Never throws.
	 *
	 * @param int    $recordId
	 * @param string $youtubeId
	 * @return string The poster's file name, '' when it could not be fetched
	 */
	public static function fetchYoutubePoster($recordId, $youtubeId) {

		if (!preg_match('/^[A-Za-z0-9_-]{11}$/', (string) $youtubeId)) {
			return '';
		}

		try {

			$file = ConfigboxImageFetchHelper::fetch(sprintf(self::YOUTUBE_STILL_URL, $youtubeId));

			$dir = self::getDirPosters();

			if (!is_dir($dir) && !mkdir($dir, 0775, true)) {
				@unlink($file['tmp_name']);
				return '';
			}

			$extension = self::getExtension($file['name']) ?: 'jpg';
			$name = (int) $recordId.'-youtube-'.$youtubeId.'.'.$extension;

			if (!rename($file['tmp_name'], $dir.'/'.$name)) {
				@unlink($file['tmp_name']);
				return '';
			}

			@chmod($dir.'/'.$name, 0664);

			return $name;

		}
		catch (Throwable $e) {
			KLog::log('Product media '.(int) $recordId.': the YouTube still for '.$youtubeId.' could not be fetched ('.$e->getMessage().'). The slide shows a plain play button.', 'warning');
			return '';
		}
	}

	/**
	 * Whether a poster file name is one fetchYoutubePoster() made (rather than one the operator
	 * uploaded) - such a poster is replaced when the video changes.
	 *
	 * @param string $poster
	 * @return bool
	 */
	public static function isFetchedYoutubePoster($poster) {
		return (bool) preg_match('/^\d+-youtube-[A-Za-z0-9_-]{11}\.[a-z]+$/', (string) $poster);
	}

}
