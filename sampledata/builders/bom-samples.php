<?php
defined('CB_VALID_ENTRY') or die();

/**
 * Sample data builder: three products with realistic, complex materials lists - the way a mid-market
 * DACH manufacturer would build them. One call makes the one the definition's entry names:
 *
 *   CBX-DEMO-0003  Industrial shelving unit - heights, widths, depths and levels multiply into
 *                  uprights, beams and shelf panels chosen by pattern and grid, a bolt pack rounded
 *                  up, an anchoring kit on demand, a back panel per level, a powder-coat colour as a
 *                  production attribute.
 *   CBX-DEMO-0004  Cable tray run - a typed length filled with standard tray segments (the shipped
 *                  custom row kind), joiners and end caps, brackets whose count follows a
 *                  calculation, a cover cut to the run's length, screws by the pack, a material code
 *                  on every line. The length prices the run through a formula.
 *   CBX-DEMO-0005  Conference table - a typed length and a chosen width cut the top and the edge
 *                  banding, a grid over material x edge, a leg frame by pattern, cable grommets by
 *                  quantity, a power module kit, a configuration code that names the table.
 *
 * Every product gets a group promise, reference configurations and the list set ready, and every
 * step goes through the entity API - the same pipeline an integrator uses, so what breaks here
 * breaks for them. Parts are found by number and kits by name, so the three share what they share.
 *
 * The seeder runs a product builder inside one transaction: a product is made whole, or not at all.
 *
 * PRICES. The three have no base price: every figure comes from the answers and the length a
 * customer types. So each starts on its CHEAPEST configuration - the cheapest answer of every
 * question preset, a typed length preset to the shortest sensible run - and a catalogue that asks
 * the engine what the starting configuration costs gets a real "from" price, not 0.00.
 *
 * `complete` fills in, on a site that has one of the three from before, what it lacks: those
 * presets, the product image, the tax class (ConfigboxSampleDataHelper::completeProduct()).
 */

// What each product starts with: the cheapest answer per question (internal names), and a value
// for each typed question.
$presets = array(
	'CBX-DEMO-0003' => array(
		'answers' => array('height' => 'h2000', 'width' => 'w1000', 'depth' => 'd400', 'levels' => 'l3', 'load' => 'light', 'surface' => 'galv', 'back_panel' => 'none', 'anchoring' => 'no'),
		'values'  => array(),
	),
	'CBX-DEMO-0004' => array(
		'answers' => array('tray_width' => 'tw100', 'material' => 'galv', 'cover' => 'none', 'fixing' => 'wall'),
		'values'  => array('run_length' => '3000'),
	),
	'CBX-DEMO-0005' => array(
		'answers' => array('table_width' => 'tw900', 'top_material' => 'lam', 'edge' => 'abs', 'frame' => 'black', 'grommets' => 'g0', 'power' => 'none'),
		'values'  => array('table_length' => '1600'),
	),
);

/**
 * Presets the starting configuration where the product has none: an answer flagged as the default
 * of a question that has no default answer yet, a value on a typed question that prefills nothing.
 *
 * @param int    $productId
 * @param string $sku       Picks the entry of $presets
 * @param bool   $dryRun
 * @return string[] What was (or would be) preset
 */
$applyPresets = function($productId, $sku, $dryRun) use ($presets) {

	if (!isset($presets[$sku])) {
		return array();
	}

	$db = KenedoPlatform::getDb();
	$db->setPreparedQuery("
		SELECT q.`id`, q.`internal_name`, q.`prefill_on_init`, q.`default_value`
		FROM `#__configbox_questions` AS q
		INNER JOIN `#__configbox_pages` AS p ON p.`id` = q.`page_id`
		WHERE p.`product_id` = :productId", array('productId' => (int) $productId));
	$questions = (array) $db->loadAssocList('internal_name');

	$db->setPreparedQuery("
		SELECT a.`id`, a.`internal_name`, a.`default`, q.`internal_name` AS `question`
		FROM `#__configbox_answers` AS a
		INNER JOIN `#__configbox_questions` AS q ON q.`id` = a.`question_id`
		INNER JOIN `#__configbox_pages` AS p ON p.`id` = q.`page_id`
		WHERE p.`product_id` = :productId", array('productId' => (int) $productId));

	$answers = array();
	$hasDefault = array();

	foreach ((array) $db->loadAssocList() as $answer) {
		$answers[$answer['question']][$answer['internal_name']] = (int) $answer['id'];
		if (!empty($answer['default'])) {
			$hasDefault[$answer['question']] = true;
		}
	}

	$done = array();

	foreach ($presets[$sku]['answers'] as $question => $answer) {

		if (!empty($hasDefault[$question]) || !isset($answers[$question][$answer])) {
			continue;
		}

		if (!$dryRun) {
			ConfigboxEntityApiHelper::update('answer', $answers[$question][$answer], array('default' => 1));
		}

		$done[] = $question;
	}

	foreach ($presets[$sku]['values'] as $question => $value) {

		if (!isset($questions[$question]) || (!empty($questions[$question]['prefill_on_init']) && (string) $questions[$question]['default_value'] !== '')) {
			continue;
		}

		if (!$dryRun) {
			ConfigboxEntityApiHelper::update('question', (int) $questions[$question]['id'], array('prefill_on_init' => 1, 'default_value' => $value));
		}

		$done[] = $question;
	}

	return $done ? array('a starting configuration ('.implode(', ', $done).')') : array();
};

/**
 * Draws the product image - flat, from rectangles, so the builder needs no binary files (as the
 * sign plate's builder does). 800 x 600 PNG into the data store's product images.
 *
 * @return string The file name, '' when GD is missing or the file could not be written
 */
$drawProductImage = function($sku) {

	if (!function_exists('imagecreatetruecolor')) {
		return '';
	}

	$dir = rtrim(KenedoPlatform::p()->getDirDataStore(), '/').'/public/product_images';

	if (!is_dir($dir) && !mkdir($dir, 0755, true) && !is_dir($dir)) {
		return '';
	}

	$w = 800;
	$h = 600;
	$image = imagecreatetruecolor($w, $h);
	imageantialias($image, true);

	$paper = imagecolorallocate($image, 0xF7, 0xF9, 0xF8);
	$floor = imagecolorallocate($image, 0xE4, 0xE8, 0xE6);
	$steel = imagecolorallocate($image, 0x3B, 0x5B, 0x8C);
	$zinc = imagecolorallocate($image, 0xB8, 0xC0, 0xC6);
	$dark = imagecolorallocate($image, 0x22, 0x2B, 0x33);
	$wood = imagecolorallocate($image, 0xC8, 0x9B, 0x6A);
	$woodEdge = imagecolorallocate($image, 0x9C, 0x72, 0x48);

	imagefilledrectangle($image, 0, 0, $w, $h, $paper);
	imagefilledrectangle($image, 0, 470, $w, $h, $floor);

	if ($sku === 'CBX-DEMO-0003') {
		// A shelving bay: four uprights, five shelf levels with blue beams.
		foreach (array(230, 250, 550, 570) as $x) {
			imagefilledrectangle($image, $x, 90, $x + 12, 480, $steel);
		}
		foreach (array(140, 225, 310, 395, 470) as $y) {
			imagefilledrectangle($image, 236, $y - 14, 576, $y, $zinc);
			imagefilledrectangle($image, 236, $y, 576, $y + 10, $steel);
		}
		// Boxes on two levels.
		imagefilledrectangle($image, 280, 250, 360, 310, $wood);
		imagefilledrectangle($image, 400, 345, 500, 395, $wood);
	}
	elseif ($sku === 'CBX-DEMO-0004') {
		// A cable tray run on wall brackets, cables in it.
		imagefilledrectangle($image, 60, 120, 90, 470, $zinc);
		foreach (array(160, 400, 640) as $x) {
			imagefilledrectangle($image, $x, 300, $x + 14, 360, $dark);
		}
		imagefilledrectangle($image, 90, 280, 760, 300, $zinc);
		imagefilledrectangle($image, 90, 240, 760, 252, $zinc);
		imagefilledrectangle($image, 90, 240, 760, 300, $zinc);
		imagefilledrectangle($image, 100, 250, 750, 284, $paper);
		$cables = array(imagecolorallocate($image, 0xD9, 0x48, 0x3B), imagecolorallocate($image, 0x2F, 0x80, 0x4E), $dark, $steel);
		foreach ($cables as $i => $colour) {
			imagefilledrectangle($image, 100, 258 + $i * 6, 750, 262 + $i * 6, $colour);
		}
		foreach (array(330, 570) as $x) {
			imagefilledrectangle($image, $x, 236, $x + 6, 304, $dark);
		}
	}
	else {
		// A conference table: a long top with an edge, two leg frames.
		imagefilledpolygon($image, array(120, 260, 680, 260, 740, 320, 60, 320), $wood);
		imagefilledrectangle($image, 60, 320, 740, 336, $woodEdge);
		foreach (array(140, 620) as $x) {
			imagefilledrectangle($image, $x, 336, $x + 16, 480, $dark);
			imagefilledrectangle($image, $x + 40, 336, $x + 56, 470, $dark);
			imagefilledrectangle($image, $x, 400, $x + 56, 410, $dark);
		}
		// A power module flush in the top.
		imagefilledrectangle($image, 380, 280, 420, 296, $dark);
	}

	$fileName = strtolower($sku).'.png';
	$written = imagepng($image, $dir.'/'.$fileName);
	imagedestroy($image);

	return $written ? $fileName : '';
};

/**
 * Gives the product its image when it has none.
 *
 * @return string[] What was (or would be) done
 */
$applyImage = function($productId, $sku, $dryRun) use ($drawProductImage) {

	$db = KenedoPlatform::getDb();
	$db->setPreparedQuery("SELECT `prod_image` FROM `#__configbox_products` WHERE `id` = :id", array('id' => (int) $productId));

	if ((string) $db->loadResult() !== '') {
		return array();
	}

	if (!$dryRun) {

		$fileName = $drawProductImage($sku);

		if ($fileName === '') {
			return array();
		}

		$db->setPreparedQuery("UPDATE `#__configbox_products` SET `prod_image` = :image WHERE `id` = :id", array('image' => $fileName, 'id' => (int) $productId));
		$db->query();
	}

	return array('the product image');
};

$build = function(array $ctx) use ($applyPresets, $applyImage) {

	$db = KenedoPlatform::getDb();
	$t = $ctx['texts'];
	$sku = (string) $ctx['entry']['sku'];

	// ---------------------------------------------------------------------------------------------
	// Helpers over the entity API
	// ---------------------------------------------------------------------------------------------

	$create = function($entity, array $fields) {
		return ConfigboxEntityApiHelper::create($entity, $fields);
	};

	$update = function($entity, $id, array $fields) {
		return ConfigboxEntityApiHelper::update($entity, (int) $id, $fields);
	};

	// A part by number, created when missing.
	$partIds = array();

	$part = function($number, $title, $unit = 'pc', $packSize = null, $weight = null, $cost = null) use (&$partIds, $create) {

		if (isset($partIds[$number])) {
			return $partIds[$number];
		}

		$existing = KenedoModel::getModel('ConfigboxModelParts')->getRecordByPartNumber($number);

		if ($existing) {
			return $partIds[$number] = (int) $existing->id;
		}

		$created = $create('part', array('part_number' => $number, 'title' => $title, 'unit' => $unit, 'pack_size' => $packSize, 'weight' => $weight, 'unit_cost' => $cost, 'status' => 'active'));

		return $partIds[$number] = (int) $created['id'];
	};

	// A kit by name, created with its items when missing.
	$kit = function($name, $note, array $items) use ($db, $create, $part) {

		$db->setPreparedQuery("SELECT `id` FROM `#__configbox_bom_kits` WHERE `name` = :name", array('name' => $name));
		$id = (int) $db->loadResult();

		if ($id) {
			return $id;
		}

		$created = $create('materials-kit', array('name' => $name, 'note' => $note));
		$id = (int) $created['id'];

		foreach ($items as $item) {
			$create('materials-kit-item', array('kit_id' => $id, 'part_id' => $part($item[0], $item[1], $item[2], $item[3], $item[4], $item[5]), 'quantity' => $item[6]));
		}

		return $id;
	};

	// The product with one page; in the lists the definition names.
	$product = function($titleEn, $titleDe, $description) use ($create, $update, $t, $ctx, $sku) {

		$created = $create('product', array_merge(
			$t('title', $titleEn, $titleDe),
			$t('description', $description),
			array('sku' => $sku, 'taxclass_id' => $ctx['taxClassId'], 'published' => 1)
		));
		$productId = (int) $created['id'];

		$page = $create('page', array_merge($t('title', 'Configuration', 'Konfiguration'), array('product_id' => $productId, 'published' => 1)));

		return array('id' => $productId, 'pageId' => (int) $page['id']);
	};

	// A question with answers [internal => [titleEn, titleDe, sku, price]]; returns [questionId, answerIds by internal].
	$question = function($pageId, $type, $internal, $titleEn, $titleDe, array $answers = array(), array $extra = array()) use ($create, $t) {

		$q = $create('question', array_merge($t('title', $titleEn, $titleDe), array('page_id' => $pageId, 'question_type' => $type, 'internal_name' => $internal, 'published' => 1), $extra));
		$questionId = (int) $q['id'];
		$answerIds = array();

		foreach ($answers as $answerInternal => $def) {

			$fields = array_merge($t('title', $def[0], $def[1]), array('question_id' => $questionId, 'internal_name' => $answerInternal, 'published' => 1));

			if (isset($def[2]) && $def[2] !== '') {
				$fields['sku'] = $def[2];
			}

			if (isset($def[3])) {
				$fields['price'] = $def[3];
			}

			$a = $create('answer', $fields);
			$answerIds[$answerInternal] = (int) $a['id'];
		}

		return array($questionId, $answerIds);
	};

	// A formula calculation on the product, written through the MCP calculations helper.
	$formula = function($productId, $name, array $terms) use ($create) {
		$c = $create('calculation', array('product_id' => $productId, 'name' => $name, 'type' => 'formula'));
		ConfigboxMcpCalculationsHelper::write((int) $c['id'], array('formula' => array('terms' => $terms)));
		return (int) $c['id'];
	};

	$is = function($questionId, $answerId) {
		return array('question' => $questionId, 'operator' => '==', 'value' => $answerId);
	};

	$all = function(array $conditions) {
		return array('all' => $conditions);
	};

	$rowOf = function($productId) use ($create) {
		return function(array $fields) use ($create, $productId) {
			$r = $create('materials-row', array_merge(array('product_id' => $productId, 'kind' => 'part', 'quantity' => 1), $fields));
			return (int) $r['id'];
		};
	};

	$groupOf = function($productId) use ($create) {
		return function($title, $rules, $expect) use ($create, $productId) {
			$fields = array('product_id' => $productId, 'title' => $title, 'expect' => $expect);
			if ($rules !== null) {
				$fields['rules'] = $rules;
			}
			$g = $create('materials-group', $fields);
			return (int) $g['id'];
		};
	};

	// The starting configuration and the image, then every reference configuration run once, so the
	// list shows its verdicts from the start.
	$finish = function($productId) use ($ctx, $db, $sku, $applyPresets, $applyImage) {

		$applyPresets($productId, $sku, false);
		$applyImage($productId, $sku, false);

		ConfigboxBomHelper::runReferencesOfProduct($productId);

		$db->setQuery("SELECT `title`, `last_result` FROM `#__configbox_bom_reference_configs` WHERE `product_id` = ".(int) $productId);

		foreach ((array) $db->loadAssocList() as $reference) {
			if ($reference['last_result'] !== 'pass') {
				$ctx['say']('reference "'.$reference['title'].'" of '.$ctx['entry']['sku'].': '.$reference['last_result']);
			}
		}

		return (int) $productId;
	};

	// =============================================================================================
	// CBX-DEMO-0003 Industrial shelving unit
	// =============================================================================================

	if ($sku === 'CBX-DEMO-0003') {

		$p = $product('Industrial shelving unit', 'Industrie-Regalsystem', 'A bolt-free warehouse shelving bay: choose height, width, depth, levels and load class; the parts follow.');
		$productId = $p['id'];
		$pageId = $p['pageId'];

		list($qHeight, $height) = $question($pageId, 'dropdown', 'height', 'Height', 'Höhe', array(
			'h2000' => array('2000 mm', '2000 mm', '2000', 180), 'h2500' => array('2500 mm', '2500 mm', '2500', 220), 'h3000' => array('3000 mm', '3000 mm', '3000', 260),
		));
		list($qWidth, $width) = $question($pageId, 'dropdown', 'width', 'Bay width', 'Feldbreite', array(
			'w1000' => array('1000 mm', '1000 mm', '1000'), 'w1300' => array('1300 mm', '1300 mm', '1300', 40),
		));
		list($qDepth, $depth) = $question($pageId, 'dropdown', 'depth', 'Depth', 'Tiefe', array(
			'd400' => array('400 mm', '400 mm', '400'), 'd600' => array('600 mm', '600 mm', '600', 35),
		));
		list($qLevels, $levels) = $question($pageId, 'dropdown', 'levels', 'Shelf levels', 'Fachböden', array(
			'l3' => array('3', '3', '3', 90), 'l4' => array('4', '4', '4', 120), 'l5' => array('5', '5', '5', 150), 'l6' => array('6', '6', '6', 180), 'l8' => array('8', '8', '8', 240),
		));
		list($qLoad, $load) = $question($pageId, 'radiobuttons', 'load', 'Load class per level', 'Traglast je Ebene', array(
			'light' => array('Light - 150 kg', 'Leicht - 150 kg', 'L'), 'medium' => array('Medium - 300 kg', 'Mittel - 300 kg', 'M', 40), 'heavy' => array('Heavy - 500 kg', 'Schwer - 500 kg', 'H', 90),
		));
		list($qSurface, $surface) = $question($pageId, 'radiobuttons', 'surface', 'Surface', 'Oberfläche', array(
			'galv' => array('Galvanised', 'Verzinkt', 'ZN'), 'powder' => array('Powder-coated', 'Pulverbeschichtet', 'PC', 85),
		));
		list($qColour, $colour) = $question($pageId, 'dropdown', 'colour', 'Colour', 'Farbe', array(
			'ral5010' => array('RAL 5010 gentian blue', 'RAL 5010 Enzianblau', 'RAL5010'), 'ral7035' => array('RAL 7035 light grey', 'RAL 7035 Lichtgrau', 'RAL7035'), 'ral3000' => array('RAL 3000 flame red', 'RAL 3000 Feuerrot', 'RAL3000'),
		), array('rules' => $all(array($is($qSurface, $surface['powder'])))));
		list($qBack, $back) = $question($pageId, 'radiobuttons', 'back_panel', 'Back panel', 'Rückwand', array(
			'none' => array('None', 'Keine', 'NONE'), 'full' => array('Full-height back panel', 'Durchgehende Rückwand', 'BACK', 110),
		));
		list($qAnchor, $anchor) = $question($pageId, 'radiobuttons', 'anchoring', 'Anti-tip anchoring', 'Kippsicherung', array(
			'no' => array('No', 'Nein', ''), 'yes' => array('Yes - floor anchors', 'Ja - Bodenanker', 'ANCHOR', 35),
		));
		list($qLabels) = $question($pageId, 'textbox', 'label_holders', 'Label holders (number)', 'Etikettenhalter (Anzahl)', array(), array('input_restriction' => 'integer'));

		// Parts. The uprights come per height and depth, the beams per width and load, the panels per width and depth.
		foreach (array('2000', '2500', '3000') as $h) {
			foreach (array('400', '600') as $d) {
				$part("UPR-$h-$d", "Upright $h x $d, galvanised", 'pc', null, 0.006 * $h * (1 + $d / 2000), 0.012 * $h);
			}
		}

		$beamWeight = array('L' => 1.4, 'M' => 2.1, 'H' => 3.0);
		$beamCost = array('L' => 6.5, 'M' => 8.9, 'H' => 12.4);

		foreach (array('1000', '1300') as $w) {
			foreach (array('L', 'M', 'H') as $l) {
				$part("BEAM-$w-$l", "Beam $w, load class $l", 'pc', null, $beamWeight[$l] * $w / 1000, $beamCost[$l]);
			}
		}

		foreach (array('1000', '1300') as $w) {
			foreach (array('400', '600') as $d) {
				$part("PNL-$w-$d", "Shelf panel $w x $d, galvanised steel", 'pc', null, 0.000011 * $w * $d, 0.000018 * $w * $d);
				$part("BACK-$w", "Back panel $w, per level", 'pc', null, 2.2 * $w / 1000, 9.0);
			}
		}

		$part('FOOT-PL', 'Foot plate with levelling bolt', 'pc', null, 0.35, 1.90);
		$part('BOLT-M8x16', 'Bolt M8 x 16 with nut', 'pc', 100, 0.014, 0.06);
		$part('LBL-HOLD-70', 'Label holder 70 mm', 'pc', 50, 0.01, 0.22);
		$part('ANC-M10', 'Floor anchor M10', 'pc', 10, 0.06, 0.55);
		$part('ANC-BRKT', 'Anchoring bracket', 'pc', null, 0.4, 2.80);
		$part('PC-RAL', 'Powder coating, per bay (service)', 'pc', null, null, 38.00);

		$anchorKit = $kit('Anchoring set', 'Two brackets and four floor anchors per bay', array(
			array('ANC-BRKT', 'Anchoring bracket', 'pc', null, 0.4, 2.80, 2),
			array('ANC-M10', 'Floor anchor M10', 'pc', 10, 0.06, 0.55, 4),
		));

		// A calculation: bolts = levels x 8.
		$calcBolts = $formula($productId, 'Bolts per bay', array(array('question' => $qLevels, 'field' => 'selectedAnswer.sku'), array('operator' => '*'), array('number' => '8')));

		$row = $rowOf($productId);
		$group = $groupOf($productId);

		// Frame: four uprights by height and depth, four foot plates.
		$row(array('kind' => 'pattern', 'part_number_pattern' => 'UPR-{height}-{depth}', 'quantity' => 4, 'note' => 'Four uprights per bay'));
		$row(array('part_id' => $partIds['FOOT-PL'], 'quantity' => 4));

		// Levels: two beams per level by width and load - the row's quantity is a calculation.
		$calcBeams = $formula($productId, 'Beams per bay', array(array('question' => $qLevels, 'field' => 'selectedAnswer.sku'), array('operator' => '*'), array('number' => '2')));
		$row(array('kind' => 'pattern', 'part_number_pattern' => 'BEAM-{width}-{load}', 'quantity_calculation_id' => $calcBeams, 'note' => 'Two beams per level'));

		// One shelf panel per level, chosen by width x depth - a grid.
		$cells = array();

		foreach ($width as $wName => $wId) {
			foreach ($depth as $dName => $dId) {
				$cells[] = array('row_answer_id' => $wId, 'column_answer_id' => $dId, 'part_id' => $partIds['PNL-'.substr($wName, 1).'-'.substr($dName, 1)]);
			}
		}

		$calcLevels = $formula($productId, 'Levels', array(array('question' => $qLevels, 'field' => 'selectedAnswer.sku')));
		$row(array('kind' => 'choice', 'row_question_id' => $qWidth, 'column_question_id' => $qDepth, 'quantity_calculation_id' => $calcLevels, 'choices' => $cells, 'note' => 'One panel per level'));

		// Bolts: 8 per level, in packs of 100.
		$row(array('part_id' => $partIds['BOLT-M8x16'], 'quantity_calculation_id' => $calcBolts, 'rounding' => 'pack', 'note' => 'Eight per level, sold by the hundred'));

		// Back panel per level when chosen.
		$row(array('kind' => 'pattern', 'part_number_pattern' => 'BACK-{width}', 'quantity_calculation_id' => $calcLevels, 'rules' => $all(array($is($qBack, $back['full'])))));

		// Anchoring: the kit, when chosen.
		$row(array('kind' => 'kit', 'kit_id' => $anchorKit, 'quantity' => 1, 'rules' => $all(array($is($qAnchor, $anchor['yes'])))));

		// Label holders: as many as typed, in packs of 50.
		$calcLabels = $formula($productId, 'Label holders as typed', array(array('question' => $qLabels, 'field' => 'selected')));
		$row(array('part_id' => $partIds['LBL-HOLD-70'], 'quantity_calculation_id' => $calcLabels, 'rounding' => 'pack', 'note' => 'What the customer typed, by the fifty'));

		// Powder coating: a service line carrying the colour as an attribute.
		$g = $group('Surface', null, 'exactly_one');
		$pcRowId = $row(array('group_id' => $g, 'part_id' => $partIds['PC-RAL'], 'quantity' => 1, 'rules' => $all(array($is($qSurface, $surface['powder'])))));
		$row(array('group_id' => $g, 'part_id' => $partIds['PC-RAL'], 'quantity' => 0, 'rules' => $all(array($is($qSurface, $surface['galv']))), 'note' => 'Galvanised needs no coating - a zero-quantity row keeps the promise of exactly one honest'));
		$create('materials-row-attribute', array('bom_item_id' => $pcRowId, 'name' => 'ral', 'source' => 'answer_code', 'question_id' => $qColour));
		$create('materials-row-attribute', array('bom_item_id' => $pcRowId, 'name' => 'gloss', 'source' => 'text', 'value' => 'matt'));

		$update('product', $productId, array('configuration_code_pattern' => 'SH-{height}-{width}-{depth}-{levels}{load}-{surface}', 'bom_status' => 'active'));

		$create('materials-reference', array('product_id' => $productId, 'title' => '2500 x 1300 x 600, 5 levels, medium, powder-coated blue, anchored', 'selections' => array(
			(string) $qHeight => $height['h2500'], (string) $qWidth => $width['w1300'], (string) $qDepth => $depth['d600'], (string) $qLevels => $levels['l5'],
			(string) $qLoad => $load['medium'], (string) $qSurface => $surface['powder'], (string) $qColour => $colour['ral5010'], (string) $qBack => $back['full'],
			(string) $qAnchor => $anchor['yes'], (string) $qLabels => '12',
		)));
		$create('materials-reference', array('product_id' => $productId, 'title' => '2000 x 1000 x 400, 3 levels, light, galvanised, bare', 'selections' => array(
			(string) $qHeight => $height['h2000'], (string) $qWidth => $width['w1000'], (string) $qDepth => $depth['d400'], (string) $qLevels => $levels['l3'],
			(string) $qLoad => $load['light'], (string) $qSurface => $surface['galv'], (string) $qBack => $back['none'], (string) $qAnchor => $anchor['no'], (string) $qLabels => '0',
		)));

		return $finish($productId);
	}

	// =============================================================================================
	// CBX-DEMO-0004 Cable tray run
	// =============================================================================================

	if ($sku === 'CBX-DEMO-0004') {

		$p = $product('Cable tray run', 'Kabelrinnenstrecke', 'A straight cable tray run: type the length, pick width, material, cover and fixing; segments, joiners, brackets and covers follow.');
		$productId = $p['id'];
		$pageId = $p['pageId'];

		list($qLength) = $question($pageId, 'textbox', 'run_length', 'Run length in mm', 'Streckenlänge in mm', array(), array('input_restriction' => 'integer'));
		list($qTrayWidth, $trayWidth) = $question($pageId, 'dropdown', 'tray_width', 'Tray width', 'Rinnenbreite', array(
			'tw100' => array('100 mm', '100 mm', '100'), 'tw200' => array('200 mm', '200 mm', '200'), 'tw300' => array('300 mm', '300 mm', '300'),
		));
		list($qMaterial, $material) = $question($pageId, 'radiobuttons', 'material', 'Material', 'Material', array(
			'galv' => array('Galvanised steel', 'Stahl verzinkt', 'ZN'), 'inox' => array('Stainless steel V2A', 'Edelstahl V2A', 'V2A', 160),
		));
		list($qCover, $cover) = $question($pageId, 'radiobuttons', 'cover', 'Cover', 'Deckel', array(
			'none' => array('Open tray', 'Offen', ''), 'full' => array('Cover along the whole run', 'Deckel über die ganze Strecke', 'COV', 30),
		));
		list($qFixing, $fixing) = $question($pageId, 'radiobuttons', 'fixing', 'Fixing', 'Befestigung', array(
			'wall' => array('Wall brackets', 'Wandausleger', 'WALL'), 'ceiling' => array('Ceiling pendants', 'Deckenabhängung', 'CEIL', 15),
		));

		foreach (array('100', '200', '300') as $w) {
			foreach (array('ZN', 'V2A') as $m) {
				$part("TRAY-$w-$m-3000", "Cable tray $w mm, $m, 3000 mm segment", 'pc', null, 0.0045 * $w * ($m === 'V2A' ? 1.05 : 1), 0.09 * $w * ($m === 'V2A' ? 2.4 : 1));
				$part("TRAY-$w-$m-1000", "Cable tray $w mm, $m, 1000 mm segment", 'pc', null, 0.0015 * $w * ($m === 'V2A' ? 1.05 : 1), 0.035 * $w * ($m === 'V2A' ? 2.4 : 1));
				$part("JOIN-$w-$m", "Joiner set $w mm, $m", 'pc', null, 0.12, 2.4 * ($m === 'V2A' ? 2 : 1));
				$part("CAP-$w-$m", "End cap $w mm, $m", 'pc', null, 0.05, 1.1 * ($m === 'V2A' ? 2 : 1));
				$part("COV-$w-$m", "Cover $w mm, $m, per metre", 'm', null, 0.0018 * $w, 0.04 * $w * ($m === 'V2A' ? 2.4 : 1));
			}
			$part("BRKT-WALL-$w", "Wall bracket $w mm", 'pc', null, 0.6 + $w / 500, 4.2 + $w / 100);
			$part("BRKT-CEIL-$w", "Ceiling pendant $w mm", 'pc', null, 0.9 + $w / 500, 6.8 + $w / 100);
		}

		$part('SCR-6x40', 'Screw 6 x 40 with plug', 'pc', 50, 0.01, 0.08);
		$part('RAIL-M8-1000', 'Threaded rod M8, 1000 mm', 'pc', null, 0.4, 2.10);

		$row = $rowOf($productId);
		$group = $groupOf($productId);

		// The run in segments: one runlength row per width x material - the shipped custom kind, whose
		// part numbers are fixed per row, so the combinations are rows in a group promising exactly one.
		$g = $group('Tray segments', null, 'exactly_one');

		foreach ($trayWidth as $wName => $wId) {
			$w = substr($wName, 2);
			foreach (array('galv' => 'ZN', 'inox' => 'V2A') as $mName => $m) {
				$row(array(
					'group_id' => $g, 'kind' => 'runlength',
					'ksetting_runlength_length_source' => 'run_length', 'ksetting_runlength_length_unit' => 'mm',
					'ksetting_runlength_segment_part' => "TRAY-$w-$m-3000", 'ksetting_runlength_segment_length' => '3000',
					'ksetting_runlength_short_part' => "TRAY-$w-$m-1000", 'ksetting_runlength_short_length' => '1000',
					'ksetting_runlength_joiner_part' => "JOIN-$w-$m", 'ksetting_runlength_end_cap_part' => "CAP-$w-$m",
					'rules' => $all(array($is($qTrayWidth, $wId), $is($qMaterial, $material[$mName]))),
					'note' => "$w mm $m",
				));
			}
		}

		$perBracket = array(array('question' => $qLength, 'field' => 'selected'), array('operator' => '/'), array('number' => '1500'), array('operator' => '+'), array('number' => '1'));

		// Brackets: one every 1500 mm plus one - the count from a calculation, rounded up to whole brackets.
		$calcBrackets = $formula($productId, 'Brackets along the run', $perBracket);
		$row(array('kind' => 'pattern', 'part_number_pattern' => 'BRKT-{fixing}-{tray_width}', 'quantity_calculation_id' => $calcBrackets, 'rounding' => 'whole', 'note' => 'One per 1.5 m, plus one'));

		// Ceiling pendants hang on threaded rod: two rods per pendant - the bracket count rounded up first.
		$calcRods = $formula($productId, 'Rods for the pendants', array(array('function' => 'ceil', 'parameters' => array($perBracket)), array('operator' => '*'), array('number' => '2')));
		$row(array('part_id' => $partIds['RAIL-M8-1000'], 'quantity_calculation_id' => $calcRods, 'rules' => $all(array($is($qFixing, $fixing['ceiling'])))));

		// Wall brackets are screwed: four screws each, by the pack.
		$calcScrews = $formula($productId, 'Screws for the wall brackets', array(array('function' => 'ceil', 'parameters' => array($perBracket)), array('operator' => '*'), array('number' => '4')));
		$row(array('part_id' => $partIds['SCR-6x40'], 'quantity_calculation_id' => $calcScrews, 'rounding' => 'pack', 'rules' => $all(array($is($qFixing, $fixing['wall'])))));

		// The cover: cut to the run's length, per width x material - a pattern with a cut whose length
		// comes from the typed run length.
		$calcLengthM = $formula($productId, 'Run length in metres', array(array('question' => $qLength, 'field' => 'selected'), array('operator' => '/'), array('number' => '1000')));

		// The run is priced per metre through the question's price calculation. (The factor lives in the
		// formula: the engine applies a question's price multiplier to matrix and code calculations
		// only, not to formulas.)
		$calcRunPrice = $formula($productId, 'Run price - 38 per metre', array(array('question' => $qLength, 'field' => 'selected'), array('operator' => '/'), array('number' => '1000'), array('operator' => '*'), array('number' => '38')));
		$update('question', $qLength, array('calcmodel' => $calcRunPrice));

		$coverRow = $row(array('kind' => 'pattern', 'part_number_pattern' => 'COV-{tray_width}-{material}', 'measure' => 'cut', 'cut_pieces' => 1, 'cut_length_calculation_id' => $calcLengthM, 'cut_unit' => 'm', 'scrap_percent' => 3, 'rounding' => 'whole', 'rules' => $all(array($is($qCover, $cover['full'])))));
		$create('materials-row-attribute', array('bom_item_id' => $coverRow, 'name' => 'material_code', 'source' => 'answer_code', 'question_id' => $qMaterial));
		$create('materials-row-attribute', array('bom_item_id' => $coverRow, 'name' => 'run_length_mm', 'source' => 'entry', 'question_id' => $qLength));

		$update('product', $productId, array('configuration_code_pattern' => 'CT-{tray_width}-{material}-{fixing}', 'bom_status' => 'active'));

		$create('materials-reference', array('product_id' => $productId, 'title' => '7.4 m, 200 mm, galvanised, covered, wall', 'selections' => array(
			(string) $qLength => '7400', (string) $qTrayWidth => $trayWidth['tw200'], (string) $qMaterial => $material['galv'], (string) $qCover => $cover['full'], (string) $qFixing => $fixing['wall'],
		)));
		$create('materials-reference', array('product_id' => $productId, 'title' => '12 m, 300 mm, stainless, open, ceiling', 'selections' => array(
			(string) $qLength => '12000', (string) $qTrayWidth => $trayWidth['tw300'], (string) $qMaterial => $material['inox'], (string) $qCover => $cover['none'], (string) $qFixing => $fixing['ceiling'],
		)));

		return $finish($productId);
	}

	// =============================================================================================
	// CBX-DEMO-0005 Conference table
	// =============================================================================================

	if ($sku === 'CBX-DEMO-0005') {

		$p = $product('Conference table', 'Konferenztisch', 'A conference table made to length: top material and edge, leg frame, cable grommets and a power module.');
		$productId = $p['id'];
		$pageId = $p['pageId'];

		list($qTLength) = $question($pageId, 'textbox', 'table_length', 'Length in mm (1600 to 4800)', 'Länge in mm (1600 bis 4800)', array(), array('input_restriction' => 'integer'));
		list($qTWidth, $tWidth) = $question($pageId, 'dropdown', 'table_width', 'Width', 'Breite', array(
			'tw900' => array('900 mm', '900 mm', '900'), 'tw1100' => array('1100 mm', '1100 mm', '1100'), 'tw1300' => array('1300 mm', '1300 mm', '1300'),
		));
		list($qTop, $top) = $question($pageId, 'radiobuttons', 'top_material', 'Top', 'Platte', array(
			'oak' => array('Oak veneer', 'Eichenfurnier', 'OAK', 240), 'walnut' => array('Walnut veneer', 'Nussbaumfurnier', 'WAL', 320), 'lam' => array('Laminate, white', 'Laminat, weiß', 'LAM'),
		));
		list($qEdge, $edge) = $question($pageId, 'radiobuttons', 'edge', 'Edge', 'Kante', array(
			'abs' => array('ABS edge', 'ABS-Kante', 'ABS'), 'solid' => array('Solid wood lipping', 'Massivholz-Anleimer', 'SOLID', 90),
		));
		list($qFrame, $frame) = $question($pageId, 'radiobuttons', 'frame', 'Leg frame', 'Gestell', array(
			'black' => array('Steel, black', 'Stahl, schwarz', 'BLK'), 'chrome' => array('Steel, chrome', 'Stahl, verchromt', 'CHR', 150), 'oakleg' => array('Solid oak A-legs', 'Massiv-Eiche A-Beine', 'OAKL', 380),
		));
		list($qGrommets, $grommets) = $question($pageId, 'dropdown', 'grommets', 'Cable grommets', 'Kabeldurchlässe', array(
			'g0' => array('None', 'Keine', '0'), 'g1' => array('1', '1', '1'), 'g2' => array('2', '2', '2'), 'g4' => array('4', '4', '4'),
		));
		list($qPower, $power) = $question($pageId, 'radiobuttons', 'power', 'Power module', 'Steckdosenmodul', array(
			'none' => array('None', 'Keines', ''), 'basic' => array('2 x power + 2 x USB', '2 x Strom + 2 x USB', 'PWR2', 145), 'full' => array('4 x power + HDMI + USB-C', '4 x Strom + HDMI + USB-C', 'PWR4', 290),
		));

		// Parts: sheet material by the square metre, edge banding by the metre, frames by pattern, grommets, power kits.
		$part('SHT-OAK-19', 'Oak veneer board 19 mm', 'm2', null, 13.5, 68.00);
		$part('SHT-WAL-19', 'Walnut veneer board 19 mm', 'm2', null, 13.5, 92.00);
		$part('SHT-LAM-19', 'White laminate board 19 mm', 'm2', null, 13.0, 34.00);
		$part('EDGE-ABS-OAK', 'ABS edge oak decor 2 mm', 'm', null, 0.02, 0.90);
		$part('EDGE-ABS-WAL', 'ABS edge walnut decor 2 mm', 'm', null, 0.02, 0.90);
		$part('EDGE-ABS-WHT', 'ABS edge white 2 mm', 'm', null, 0.02, 0.60);
		$part('EDGE-SOLID-OAK', 'Solid oak lipping 20 x 22', 'm', null, 0.25, 6.40);
		$part('EDGE-SOLID-WAL', 'Solid walnut lipping 20 x 22', 'm', null, 0.25, 9.80);

		$frameCost = array('BLK' => 96, 'CHR' => 168, 'OAKL' => 290);

		foreach (array('BLK', 'CHR', 'OAKL') as $f) {
			foreach (array('900', '1100', '1300') as $w) {
				$part("FRM-$f-$w", "Leg frame $f for $w mm width", 'pc', null, $f === 'OAKL' ? 14 : 18, $frameCost[$f]);
			}
		}

		$part('FRM-CROSS', 'Cross bar for tables over 3 m', 'pc', null, 4.5, 38.00);
		$part('GROM-80', 'Cable grommet 80 mm, black', 'pc', 10, 0.05, 3.20);
		$part('PWR-SOCKET', 'Socket module 230 V', 'pc', null, 0.3, 21.00);
		$part('PWR-USB', 'USB-A charger module', 'pc', null, 0.1, 18.00);
		$part('PWR-USBC', 'USB-C 60 W charger module', 'pc', null, 0.1, 34.00);
		$part('PWR-HDMI', 'HDMI pass-through', 'pc', null, 0.1, 26.00);
		$part('PWR-HOUSING', 'Flush-mount housing', 'pc', null, 0.9, 42.00);
		$part('CABLE-3M', 'Supply cable 3 m with plug', 'pc', null, 0.4, 7.50);

		$powerBasic = $kit('Power module 2+2', 'Housing, two sockets, two USB, cable', array(
			array('PWR-HOUSING', 'Flush-mount housing', 'pc', null, 0.9, 42.00, 1), array('PWR-SOCKET', 'Socket module 230 V', 'pc', null, 0.3, 21.00, 2),
			array('PWR-USB', 'USB-A charger module', 'pc', null, 0.1, 18.00, 2), array('CABLE-3M', 'Supply cable 3 m with plug', 'pc', null, 0.4, 7.50, 1),
		));
		$powerFull = $kit('Power module 4+HDMI+USB-C', 'Housing, four sockets, HDMI, USB-C, cable', array(
			array('PWR-HOUSING', 'Flush-mount housing', 'pc', null, 0.9, 42.00, 1), array('PWR-SOCKET', 'Socket module 230 V', 'pc', null, 0.3, 21.00, 4),
			array('PWR-HDMI', 'HDMI pass-through', 'pc', null, 0.1, 26.00, 1), array('PWR-USBC', 'USB-C 60 W charger module', 'pc', null, 0.1, 34.00, 1), array('CABLE-3M', 'Supply cable 3 m with plug', 'pc', null, 0.4, 7.50, 1),
		));

		$row = $rowOf($productId);
		$group = $groupOf($productId);

		// The top: a cut of length x width in metres, exactly one sheet by material.
		$calcLengthM = $formula($productId, 'Length in metres', array(array('question' => $qTLength, 'field' => 'selected'), array('operator' => '/'), array('number' => '1000')));

		// The table is priced per metre of length, the top, edge, frame and extras on top of that.
		$calcTablePrice = $formula($productId, 'Table price - 220 per metre of length', array(array('question' => $qTLength, 'field' => 'selected'), array('operator' => '/'), array('number' => '1000'), array('operator' => '*'), array('number' => '220')));
		$update('question', $qTLength, array('calcmodel' => $calcTablePrice));

		$calcWidthM = $formula($productId, 'Width in metres', array(array('question' => $qTWidth, 'field' => 'selectedAnswer.sku'), array('operator' => '/'), array('number' => '1000')));

		$g = $group('Top', null, 'exactly_one');

		foreach (array('oak' => 'SHT-OAK-19', 'walnut' => 'SHT-WAL-19', 'lam' => 'SHT-LAM-19') as $topName => $sheet) {
			$r = $row(array('group_id' => $g, 'part_id' => $partIds[$sheet], 'measure' => 'cut', 'cut_pieces' => 1, 'cut_length_calculation_id' => $calcLengthM, 'cut_width_calculation_id' => $calcWidthM, 'cut_unit' => 'm', 'scrap_percent' => 12, 'rules' => $all(array($is($qTop, $top[$topName])))));
			$create('materials-row-attribute', array('bom_item_id' => $r, 'name' => 'length_mm', 'source' => 'entry', 'question_id' => $qTLength));
			$create('materials-row-attribute', array('bom_item_id' => $r, 'name' => 'width_mm', 'source' => 'answer_code', 'question_id' => $qTWidth));
		}

		// The edge: the perimeter in metres, cut, a grid over material x edge (laminate with solid
		// lipping needs no part).
		$calcPerimeter = $formula($productId, 'Perimeter in metres', array(
			array('number' => '2'), array('operator' => '*'), array('question' => $qTLength, 'field' => 'selected'), array('operator' => '/'), array('number' => '1000'),
			array('operator' => '+'), array('number' => '2'), array('operator' => '*'), array('question' => $qTWidth, 'field' => 'selectedAnswer.sku'), array('operator' => '/'), array('number' => '1000'),
		));
		$edgeCells = array(
			array('row_answer_id' => $top['oak'], 'column_answer_id' => $edge['abs'], 'part_id' => $partIds['EDGE-ABS-OAK']),
			array('row_answer_id' => $top['oak'], 'column_answer_id' => $edge['solid'], 'part_id' => $partIds['EDGE-SOLID-OAK']),
			array('row_answer_id' => $top['walnut'], 'column_answer_id' => $edge['abs'], 'part_id' => $partIds['EDGE-ABS-WAL']),
			array('row_answer_id' => $top['walnut'], 'column_answer_id' => $edge['solid'], 'part_id' => $partIds['EDGE-SOLID-WAL']),
			array('row_answer_id' => $top['lam'], 'column_answer_id' => $edge['abs'], 'part_id' => $partIds['EDGE-ABS-WHT']),
			array('row_answer_id' => $top['lam'], 'column_answer_id' => $edge['solid'], 'part_id' => null),
		);
		$row(array('kind' => 'choice', 'row_question_id' => $qTop, 'column_question_id' => $qEdge, 'measure' => 'cut', 'cut_pieces' => 1, 'cut_length_calculation_id' => $calcPerimeter, 'cut_unit' => 'm', 'scrap_percent' => 8, 'rounding' => 'whole', 'choices' => $edgeCells, 'note' => 'Edge banding around the top'));

		// The frame by pattern; a cross bar over three metres.
		$row(array('kind' => 'pattern', 'part_number_pattern' => 'FRM-{frame}-{table_width}', 'quantity' => 1));
		$row(array('part_id' => $partIds['FRM-CROSS'], 'quantity' => 1, 'rules' => array('all' => array(array('question' => $qTLength, 'operator' => '>', 'value' => 3000)))));

		// Grommets as chosen, by the ten.
		$calcGrommets = $formula($productId, 'Grommets as chosen', array(array('question' => $qGrommets, 'field' => 'selectedAnswer.sku')));
		$row(array('part_id' => $partIds['GROM-80'], 'quantity_calculation_id' => $calcGrommets, 'rounding' => 'pack', 'rules' => array('all' => array(array('question' => $qGrommets, 'operator' => '!=', 'value' => $grommets['g0'])))));

		// The power module: a kit each, exactly one of the three outcomes.
		$g = $group('Power', null, 'exactly_one');
		$row(array('group_id' => $g, 'kind' => 'kit', 'kit_id' => $powerBasic, 'rules' => $all(array($is($qPower, $power['basic'])))));
		$row(array('group_id' => $g, 'kind' => 'kit', 'kit_id' => $powerFull, 'rules' => $all(array($is($qPower, $power['full'])))));
		$row(array('group_id' => $g, 'part_id' => $partIds['PWR-HOUSING'], 'quantity' => 0, 'rules' => $all(array($is($qPower, $power['none']))), 'note' => 'No module - a zero-quantity row keeps the promise of exactly one honest'));

		$update('product', $productId, array('configuration_code_pattern' => 'CT-{top_material}-{edge}-{frame}-{table_width}', 'bom_status' => 'active'));

		$create('materials-reference', array('product_id' => $productId, 'title' => '3200 x 1100 oak, solid lipping, chrome, 2 grommets, 2+2 power', 'selections' => array(
			(string) $qTLength => '3200', (string) $qTWidth => $tWidth['tw1100'], (string) $qTop => $top['oak'], (string) $qEdge => $edge['solid'], (string) $qFrame => $frame['chrome'], (string) $qGrommets => $grommets['g2'], (string) $qPower => $power['basic'],
		)));
		$create('materials-reference', array('product_id' => $productId, 'title' => '2000 x 900 laminate, ABS, black, no extras', 'selections' => array(
			(string) $qTLength => '2000', (string) $qTWidth => $tWidth['tw900'], (string) $qTop => $top['lam'], (string) $qEdge => $edge['abs'], (string) $qFrame => $frame['black'], (string) $qGrommets => $grommets['g0'], (string) $qPower => $power['none'],
		)));

		return $finish($productId);
	}

	throw new Exception('The builder bom-samples makes CBX-DEMO-0003, -0004 and -0005, not '.$sku.'.');
};

/**
 * @param array $ctx See ConfigboxSampleDataHelper::runBuilder(); `existingId` is the product
 * @return string[] What was filled in
 */
$complete = function(array $ctx) use ($applyPresets, $applyImage) {
	$sku = (string) $ctx['entry']['sku'];
	return array_merge(
		$applyPresets((int) $ctx['existingId'], $sku, !empty($ctx['dryRun'])),
		$applyImage((int) $ctx['existingId'], $sku, !empty($ctx['dryRun']))
	);
};

return array('build' => $build, 'complete' => $complete);
