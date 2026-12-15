<?php
defined('CB_VALID_ENTRY') or die();

/**
 * Sample data builder: the Sign plate (CBX-DEMO-0006) - the one product of the catalogue that carries
 * EVERY input type a question can have, so each of them can be looked at, clicked and tested on any
 * site without building a product first:
 *
 *   radio buttons, slider, text box (whole numbers, with limits), clickable images, multi-line text,
 *   colour picker, RAL colour picker, file upload, dropdown, checkbox, calendar, choices plus text.
 *
 * Around them: three pages, a price that follows the plate's area through a formula, a question that
 * only shows for one material and an answer that is ruled out for another, a product image and the
 * images of the clickable shapes (drawn here, so the builder needs no binary files).
 *
 * Everything goes through the entity API; the seeder runs the builder inside one transaction.
 *
 * @param array $ctx See ConfigboxSampleDataHelper::runBuilder()
 * @return int The new product's id
 */
return function(array $ctx) {

	$db = KenedoPlatform::getDb();
	$t = $ctx['texts'];
	$sku = (string) $ctx['entry']['sku'];
	$dataDir = rtrim(KenedoPlatform::p()->getDirDataStore(), '/');

	$create = function($entity, array $fields) {
		$created = ConfigboxEntityApiHelper::create($entity, $fields);
		return (int) $created['id'];
	};

	// A PNG drawn with GD: a plate of that shape on a pale ground. '' where GD is missing.
	$draw = function($directory, $fileName, $width, $height, $shape, $rgb) {

		if (!function_exists('imagecreatetruecolor')) {
			return '';
		}

		if (!is_dir($directory) && !mkdir($directory, 0755, true)) {
			return '';
		}

		$image = imagecreatetruecolor($width, $height);
		imageantialias($image, true);

		$paper = imagecolorallocate($image, 0xF7, 0xF9, 0xF8);
		$plate = imagecolorallocate($image, $rgb[0], $rgb[1], $rgb[2]);
		$ink = imagecolorallocate($image, 0x12, 0x18, 0x1F);

		imagefilledrectangle($image, 0, 0, $width, $height, $paper);

		$x1 = (int) round($width * 0.14);
		$y1 = (int) round($height * 0.24);
		$x2 = $width - $x1;
		$y2 = $height - $y1;
		$r = (int) round(($y2 - $y1) * 0.28);

		if ($shape === 'oval') {
			imagefilledellipse($image, (int) ($width / 2), (int) ($height / 2), $x2 - $x1, $y2 - $y1, $plate);
		}
		elseif ($shape === 'rounded') {
			imagefilledrectangle($image, $x1 + $r, $y1, $x2 - $r, $y2, $plate);
			imagefilledrectangle($image, $x1, $y1 + $r, $x2, $y2 - $r, $plate);
			foreach (array(array($x1 + $r, $y1 + $r), array($x2 - $r, $y1 + $r), array($x1 + $r, $y2 - $r), array($x2 - $r, $y2 - $r)) as $corner) {
				imagefilledellipse($image, $corner[0], $corner[1], $r * 2, $r * 2, $plate);
			}
		}
		else {
			imagefilledrectangle($image, $x1, $y1, $x2, $y2, $plate);
		}

		// Two lines of lettering.
		imagesetthickness($image, max(2, (int) round($height / 40)));
		imageline($image, (int) round($width * 0.30), (int) round($height * 0.45), (int) round($width * 0.70), (int) round($height * 0.45), $ink);
		imageline($image, (int) round($width * 0.36), (int) round($height * 0.57), (int) round($width * 0.64), (int) round($height * 0.57), $ink);

		imagepng($image, $directory.'/'.$fileName);
		imagedestroy($image);

		return $fileName;
	};

	// ---------------------------------------------------------------------------------------------
	// The product and its pages
	// ---------------------------------------------------------------------------------------------

	$productId = $create('product', array_merge(
		$t('title', 'Sign plate', 'Schild'),
		$t('description', 'A sign plate made to order: material, size and shape, your lettering and logo, fixing and delivery date. It shows every input type a question can have.',
			'Ein Schild nach Maß: Material, Größe und Form, Ihre Beschriftung und Ihr Logo, Befestigung und Liefertermin. Es zeigt jede Eingabeart, die eine Frage haben kann.'),
		array('sku' => $sku, 'baseprice' => 24, 'taxclass_id' => $ctx['taxClassId'], 'published' => 1)
	));

	$productImage = $draw($dataDir.'/public/product_images', 'cbx-demo-0006.png', 800, 600, 'rounded', array(0x5A, 0x6B, 0x75));

	if ($productImage !== '') {
		$db->setPreparedQuery("UPDATE `#__configbox_products` SET `prod_image` = :image WHERE `id` = :id", array('image' => $productImage, 'id' => $productId));
		$db->query();
	}

	$page = function($en, $de) use ($create, $t, $productId) {
		return $create('page', array_merge($t('title', $en, $de), array('product_id' => $productId, 'published' => 1)));
	};

	$question = function($pageId, $type, $internal, $en, $de, array $extra = array()) use ($create, $t) {
		return $create('question', array_merge($t('title', $en, $de), array('page_id' => $pageId, 'question_type' => $type, 'internal_name' => $internal, 'published' => 1), $extra));
	};

	// answers: internal => [en, de, price, sku]
	$answers = function($questionId, array $defs) use ($create, $t) {

		$ids = array();

		foreach ($defs as $internal => $def) {

			$fields = array_merge($t('title', $def[0], $def[1]), array('question_id' => $questionId, 'internal_name' => $internal, 'published' => 1));

			if (!empty($def[2])) {
				$fields['price'] = $def[2];
			}

			if (!empty($def[3])) {
				$fields['sku'] = $def[3];
			}

			$ids[$internal] = $create('answer', $fields);
		}

		return $ids;
	};

	$is = function($questionId, $answerId, $operator = '==') {
		return array('all' => array(array('question' => $questionId, 'operator' => $operator, 'value' => $answerId)));
	};

	$pagePlate = $page('Plate', 'Schild');
	$pageLettering = $page('Lettering', 'Beschriftung');
	$pageFixing = $page('Fixing and delivery', 'Befestigung und Lieferung');

	// ---------------------------------------------------------------------------------------------
	// Page 1 - radio buttons, slider, text box, clickable images
	// ---------------------------------------------------------------------------------------------

	$qMaterial = $question($pagePlate, 'radiobuttons', 'material', 'Material', 'Material', array('required' => 1));
	$material = $answers($qMaterial, array(
		'aluminium' => array('Aluminium, anodised', 'Aluminium, eloxiert', 0, 'ALU'),
		'acrylic'   => array('Acrylic glass', 'Acrylglas', 6, 'ACR'),
		'steel'     => array('Stainless steel, brushed', 'Edelstahl, gebürstet', 14, 'VA'),
		'brass'     => array('Brass, polished', 'Messing, poliert', 18, 'MS'),
	));

	$qWidth = $question($pagePlate, 'slider', 'width', 'Width in mm', 'Breite in mm', array(
		'set_min_value' => 'static', 'minval' => 100, 'set_max_value' => 'static', 'maxval' => 600, 'slider_steps' => 10,
	));

	$qHeight = $question($pagePlate, 'textbox', 'height', 'Height in mm (50 to 400)', 'Höhe in mm (50 bis 400)', array(
		'input_restriction' => 'integer', 'set_min_value' => 'static', 'minval' => 50, 'set_max_value' => 'static', 'maxval' => 400,
	));

	$qShape = $question($pagePlate, 'images', 'shape', 'Shape', 'Form');
	$shape = $answers($qShape, array(
		'rectangular' => array('Rectangular', 'Rechteckig', 0, 'R'),
		'rounded'     => array('Rounded corners', 'Abgerundete Ecken', 3, 'RC'),
		'oval'        => array('Oval', 'Oval', 7, 'O'),
	));

	foreach ($shape as $internal => $answerId) {

		$file = $draw($dataDir.'/public/answer_picker_images', 'cbx-demo-0006-'.$internal.'.png', 240, 160, $internal, array(0x5A, 0x6B, 0x75));

		if ($file !== '') {
			$db->setPreparedQuery("UPDATE `#__configbox_answers` SET `option_picker_image` = :image WHERE `id` = :id", array('image' => $file, 'id' => $answerId));
			$db->query();
		}
	}

	// ---------------------------------------------------------------------------------------------
	// Page 2 - text box, multi-line text, colour picker, RAL colour picker, upload
	// ---------------------------------------------------------------------------------------------

	$question($pageLettering, 'textbox', 'line1', 'First line', 'Erste Zeile', array('required' => 1));
	$question($pageLettering, 'textarea', 'more_lines', 'Further lines', 'Weitere Zeilen');
	$question($pageLettering, 'colorpicker', 'text_colour', 'Lettering colour', 'Schriftfarbe');

	// Only an aluminium plate is coated in a RAL colour.
	$question($pageLettering, 'ralcolorpicker', 'plate_colour', 'Plate colour (RAL)', 'Schildfarbe (RAL)', array('rules' => $is($qMaterial, $material['aluminium'])));

	$question($pageLettering, 'upload', 'logo', 'Your logo', 'Ihr Logo', array(
		'upload_extensions' => 'pdf,png,svg', 'upload_mime_types' => 'application/pdf,image/png,image/svg+xml', 'upload_size_mb' => 5,
	));

	// ---------------------------------------------------------------------------------------------
	// Page 3 - dropdown, checkbox, calendar, choices plus text
	// ---------------------------------------------------------------------------------------------

	$qFixing = $question($pageFixing, 'dropdown', 'fixing', 'Fixing', 'Befestigung');
	$fixing = $answers($qFixing, array(
		'holes'     => array('Four drill holes', 'Vier Bohrlöcher', 0, 'H'),
		'adhesive'  => array('Adhesive pads', 'Klebepads', 2, 'A'),
		'standoffs' => array('Stand-off mounts, stainless', 'Abstandshalter, Edelstahl', 16, 'S'),
	));

	// Adhesive pads do not hold a brass plate.
	ConfigboxEntityApiHelper::update('answer', $fixing['adhesive'], array('rules' => $is($qMaterial, $material['brass'], '!=')));

	$qExtras = $question($pageFixing, 'checkbox', 'extras', 'Extras', 'Extras');
	$answers($qExtras, array(
		'uv'       => array('UV protective coating', 'UV-Schutzlack', 4, 'UV'),
		'graffiti' => array('Anti-graffiti film', 'Anti-Graffiti-Folie', 9, 'AG'),
	));

	$question($pageFixing, 'calendar', 'delivery_date', 'Delivery not before', 'Lieferung nicht vor', array('calendar_first_day' => 'monday'));

	$qEngraving = $question($pageFixing, 'choices', 'engraving', 'Engraving depth', 'Gravurtiefe');
	$answers($qEngraving, array(
		'standard' => array('Standard - 0.3 mm', 'Standard - 0,3 mm', 0, 'E03'),
		'deep'     => array('Deep - 0.8 mm', 'Tief - 0,8 mm', 8, 'E08'),
	));

	// ---------------------------------------------------------------------------------------------
	// The price follows the area: 0.9 per 100 cm2, on the width question
	// ---------------------------------------------------------------------------------------------

	$calc = ConfigboxEntityApiHelper::create('calculation', array('product_id' => $productId, 'name' => 'Plate area price - 0.9 per 100 cm2', 'type' => 'formula'));

	ConfigboxMcpCalculationsHelper::write((int) $calc['id'], array('formula' => array('terms' => array(
		array('question' => $qWidth, 'field' => 'selected'), array('operator' => '*'), array('question' => $qHeight, 'field' => 'selected'),
		array('operator' => '/'), array('number' => '10000'), array('operator' => '*'), array('number' => '0.9'),
	))));

	ConfigboxEntityApiHelper::update('question', $qWidth, array('calcmodel' => (int) $calc['id']));

	ConfigboxEntityApiHelper::update('product', $productId, array('configuration_code_pattern' => 'SIGN-{material}-{shape}-{fixing}'));

	return $productId;
};
