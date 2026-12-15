<?php
defined('CB_VALID_ENTRY') or die();

/**
 * Sample data: a small media gallery for the products whose definition entry names one
 * (`'gallery' => '<preset>'`), so the product page's slideshow has something to show on any site.
 *
 * Pictures only, drawn here with GD like the other builders' images (no binary files in the
 * package). No YouTube item: a video id in sample data would be a choice of somebody else's video
 * on the owner's behalf, and saving one fetches its still from YouTube - the slideshow's YouTube
 * handling is shown and pinned by the specs instead.
 *
 * Fills in what a product LACKS: a product that has any media item already is left alone. Also gives
 * the product its built-in product page (product_details_page_type = configbox_page) when it has
 * none, which is what puts a "Details" button next to it in the product list.
 *
 * @see ConfigboxSampleDataHelper::seedProductMedia
 */

/**
 * The galleries: preset => list of [scene, title en/de, alt en/de].
 * Scenes: front, detail, dimensions, colours. Colours: the product's main and accent colour.
 */
$presets = array(
	'workbench' => array(
		'colours' => array(array(0x3B, 0x5B, 0x8C), array(0xC8, 0x9B, 0x6A)),
		'items' => array(
			array('front', 'With four drawers', 'Mit vier Schubladen', 'Workbench with a beech top and four drawers on the right', 'Werkbank mit Buchenplatte und vier Schubladen rechts'),
			array('detail', 'Drawer handle and lock', 'Schubladengriff und Schloss', 'Close-up of a drawer front with its recessed handle', 'Nahaufnahme einer Schubladenfront mit Griffmulde'),
			array('dimensions', 'Sizes', 'Maße', 'Drawing with the width, depth and height of the workbench', 'Zeichnung mit Breite, Tiefe und Höhe der Werkbank'),
			array('colours', 'Frame colours', 'Gestellfarben', 'The four powder-coat colours of the frame', 'Die vier Pulverbeschichtungsfarben des Gestells'),
		),
	),
	'cabinet' => array(
		'colours' => array(array(0x2F, 0x6F, 0x5E), array(0xB8, 0xC0, 0xC6)),
		'items' => array(
			array('front', 'Two doors', 'Zwei Türen', 'Steel tool cabinet with two doors closed', 'Stahl-Werkzeugschrank mit zwei geschlossenen Türen'),
			array('detail', 'Cylinder lock', 'Zylinderschloss', 'Close-up of the cylinder lock in the door', 'Nahaufnahme des Zylinderschlosses in der Tür'),
			array('colours', 'Colours', 'Farben', 'The four colours the cabinet comes in', 'Die vier Farben, in denen es den Schrank gibt'),
		),
	),
	'table' => array(
		'colours' => array(array(0x22, 0x2B, 0x33), array(0xC8, 0x9B, 0x6A)),
		'items' => array(
			array('front', 'Oak top, black frame', 'Eichenplatte, schwarzes Gestell', 'Conference table with an oak top on a black frame', 'Konferenztisch mit Eichenplatte auf schwarzem Gestell'),
			array('dimensions', 'Lengths', 'Längen', 'Drawing with the lengths the table is made in', 'Zeichnung mit den Längen, in denen der Tisch gefertigt wird'),
		),
	),
);

/**
 * Draws one 1200 x 900 picture.
 *
 * @return string The file name, '' when GD is missing or the file could not be written
 */
$draw = function($dir, $fileName, $scene, array $main, array $accent) {

	if (!function_exists('imagecreatetruecolor')) {
		return '';
	}

	if (!is_dir($dir) && !mkdir($dir, 0775, true) && !is_dir($dir)) {
		return '';
	}

	$w = 1200;
	$h = 900;
	$image = imagecreatetruecolor($w, $h);
	imageantialias($image, true);

	$paper = imagecolorallocate($image, 0xF6, 0xF7, 0xF8);
	$floor = imagecolorallocate($image, 0xE3, 0xE7, 0xEA);
	$ink = imagecolorallocate($image, 0x22, 0x2B, 0x33);
	$soft = imagecolorallocate($image, 0x9A, 0xA4, 0xAD);
	$mainColour = imagecolorallocate($image, $main[0], $main[1], $main[2]);
	$accentColour = imagecolorallocate($image, $accent[0], $accent[1], $accent[2]);

	imagefilledrectangle($image, 0, 0, $w, $h, $paper);

	if ($scene === 'front') {
		imagefilledrectangle($image, 0, 700, $w, $h, $floor);
		// A top, a body with drawers or doors, legs.
		imagefilledrectangle($image, 200, 300, 1000, 340, $accentColour);
		imagefilledrectangle($image, 230, 340, 260, 700, $mainColour);
		imagefilledrectangle($image, 940, 340, 970, 700, $mainColour);
		imagefilledrectangle($image, 640, 340, 940, 640, $mainColour);
		foreach (array(400, 460, 520, 580) as $y) {
			imagefilledrectangle($image, 655, $y - 50, 925, $y - 2, $paper);
			imagefilledrectangle($image, 655, $y - 50, 925, $y - 4, $mainColour);
			imagefilledrectangle($image, 760, $y - 30, 820, $y - 22, $ink);
		}
		imagefilledrectangle($image, 260, 620, 640, 632, $mainColour);
	}
	elseif ($scene === 'detail') {
		imagefilledellipse($image, 600, 450, 700, 700, $mainColour);
		imagefilledrectangle($image, 380, 400, 820, 470, $ink);
		imagefilledrectangle($image, 395, 412, 805, 458, $soft);
		imagefilledellipse($image, 600, 620, 70, 70, $accentColour);
		imagefilledrectangle($image, 595, 600, 605, 640, $ink);
	}
	elseif ($scene === 'dimensions') {
		imagesetthickness($image, 4);
		imagerectangle($image, 250, 300, 950, 650, $mainColour);
		imageline($image, 250, 720, 950, 720, $ink);
		imageline($image, 250, 700, 250, 740, $ink);
		imageline($image, 950, 700, 950, 740, $ink);
		imageline($image, 1020, 300, 1020, 650, $ink);
		imageline($image, 1000, 300, 1040, 300, $ink);
		imageline($image, 1000, 650, 1040, 650, $ink);
		imagesetthickness($image, 2);
		imageline($image, 250, 300, 380, 200, $soft);
		imageline($image, 950, 300, 1080, 200, $soft);
		imageline($image, 380, 200, 1080, 200, $soft);
		imagestring($image, 5, 560, 735, 'W', $ink);
		imagestring($image, 5, 1035, 465, 'H', $ink);
		imagestring($image, 5, 660, 180, 'D', $ink);
	}
	else {
		$swatches = array($main, $accent, array(0xD9, 0x48, 0x3B), array(0x6B, 0x75, 0x7E));
		foreach ($swatches as $i => $rgb) {
			$colour = imagecolorallocate($image, $rgb[0], $rgb[1], $rgb[2]);
			$x = 150 + $i * 240;
			imagefilledrectangle($image, $x, 300, $x + 180, 600, $colour);
			imagerectangle($image, $x, 300, $x + 180, 600, $ink);
		}
	}

	$written = imagepng($image, $dir.'/'.$fileName);
	imagedestroy($image);

	if ($written) {
		@chmod($dir.'/'.$fileName, 0664);
	}

	return $written ? $fileName : '';
};

return array(

	'complete' => function(array $ctx) use ($presets, $draw) {

		$productId = (int) $ctx['existingId'];
		$preset = isset($ctx['entry']['gallery']) ? (string) $ctx['entry']['gallery'] : '';

		if (!$productId || !isset($presets[$preset])) {
			return array();
		}

		$db = KenedoPlatform::getDb();
		$db->setPreparedQuery("SELECT COUNT(*) FROM `#__configbox_product_media` WHERE `product_id` = :id", array('id' => $productId));

		if ((int) $db->loadResult() > 0) {
			return array();
		}

		$items = $presets[$preset]['items'];
		$done = array('a media gallery of '.count($items).' pictures');

		$db->setPreparedQuery("SELECT `product_details_page_type` FROM `#__configbox_products` WHERE `id` = :id", array('id' => $productId));
		$pageType = (string) $db->loadResult();

		if ($pageType === 'none' || $pageType === '') {
			$done[] = 'its product page';
		}

		if ($ctx['dryRun']) {
			return $done;
		}

		$t = $ctx['texts'];
		$model = KenedoModel::getModel('ConfigboxModelProductMedia');
		$dir = ConfigboxProductMediaHelper::getDirFiles();
		$sku = strtolower(preg_replace('/[^A-Za-z0-9-]/', '', (string) $ctx['entry']['sku']));
		$colours = $presets[$preset]['colours'];
		$made = 0;

		foreach ($items as $position => $item) {

			list($scene, $titleEn, $titleDe, $altEn, $altDe) = $item;

			$fileName = $draw($dir, $sku.'-gallery-'.($position + 1).'.png', $scene, $colours[0], $colours[1]);

			if ($fileName === '') {
				continue;
			}

			// Stored without validateData(): an image item normally comes with an upload, and this
			// one's file is already in place. The file property keeps the name it is handed.
			$data = (object) array_merge(array(
				'id'         => null,
				'product_id' => $productId,
				'media_type' => ConfigboxProductMediaHelper::TYPE_IMAGE,
				'file'       => $fileName,
				'poster'     => '',
				'youtube_id' => '',
				'embed_url'  => '',
				'published'  => 1,
				'ordering'   => ($position + 1) * 10,
			), $t('title', $titleEn, $titleDe), $t('alt', $altEn, $altDe));

			$model->store($data);
			$made++;
		}

		if ($made === 0) {
			return array();
		}

		if ($pageType === 'none' || $pageType === '') {
			$db->setPreparedQuery("UPDATE `#__configbox_products` SET `product_details_page_type` = 'configbox_page' WHERE `id` = :id", array('id' => $productId));
			$db->query();
		}

		ConfigboxProductMediaHelper::forget();

		return $done;
	},

);
