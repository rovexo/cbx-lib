<?php
defined('CB_VALID_ENTRY') or die();

/**
 * Sample data builder: the workshop range (CBX-DEMO-0013 to CBX-DEMO-0017) - the simpler products a
 * workshop buys with its benches. One page each, three or four questions, priced by the base price and
 * the prices of the chosen answers (the engine adds them up), every question preset so the catalogue can
 * name a price, and a rule or two where one answer rules out another:
 *
 *   CBX-DEMO-0013  Height-adjustable desk   the widest top needs the dual motor
 *   CBX-DEMO-0014  Workshop stool           the foot ring only comes with the high seat
 *   CBX-DEMO-0015  Bench vice
 *   CBX-DEMO-0016  LED work light           the tripod only for the two brighter heads
 *   CBX-DEMO-0017  Tool case
 *
 * The product picture is not drawn here: the definition names it (`image`, sampledata/images) and the
 * seeder puts it in place. Everything goes through the entity API, in the seeder's transaction.
 *
 * @param array $ctx See ConfigboxSampleDataHelper::runBuilder()
 * @return int The new product's id
 */

$range = array(

	'CBX-DEMO-0013' => array(
		'title' => array('Height-adjustable desk', 'Höhenverstellbarer Schreibtisch'),
		'description' => array(
			'An electric sit-stand desk for the office next to the workshop: choose the width, the top and the frame colour. Tops from 160 cm run on two motors.',
			'Ein elektrisch höhenverstellbarer Schreibtisch für das Büro neben der Werkstatt: Wählen Sie Breite, Platte und Gestellfarbe. Platten ab 160 cm laufen mit zwei Motoren.',
		),
		'base' => 690, 'code' => 'DESK-{width}-{top}-{frame}-{motor}',
		'questions' => array(
			'width' => array('Width', 'Breite', array(
				'w120' => array('120 cm', '120 cm', 0, '120'),
				'w140' => array('140 cm', '140 cm', 60, '140'),
				'w160' => array('160 cm', '160 cm', 120, '160'),
				'w180' => array('180 cm', '180 cm', 190, '180'),
			)),
			'top' => array('Top', 'Tischplatte', array(
				'oak'  => array('Oak veneer', 'Eiche furniert', 0, 'OAK'),
				'hpl'  => array('White laminate (HPL)', 'Weiß, Schichtstoff (HPL)', 40, 'HPL'),
				'lino' => array('Linoleum, ash grey', 'Linoleum, aschgrau', 85, 'LIN'),
			)),
			'frame' => array('Frame colour', 'Gestellfarbe', array(
				'anthracite' => array('Anthracite', 'Anthrazit', 0, 'ANT'),
				'white'      => array('Traffic white', 'Verkehrsweiß', 0, 'WHT'),
				'silver'     => array('Silver', 'Silber', 25, 'SLV'),
			)),
			'motor' => array('Lifting column', 'Hubsäulen', array(
				'single' => array('One motor', 'Ein Motor', 0, 'M1'),
				'dual'   => array('Two motors, quieter and faster', 'Zwei Motoren, leiser und schneller', 140, 'M2'),
			)),
		),
		// One motor lifts tops up to 160 cm.
		'rules' => array(array('motor', 'single', 'width', 'w180', '!=')),
	),

	'CBX-DEMO-0014' => array(
		'title' => array('Workshop stool', 'Werkstatthocker'),
		'description' => array(
			'A swivel stool on a steel tripod, with a gas lift and a seat of beech or foam. The high version reaches the workbench and can have a foot ring.',
			'Ein Drehhocker auf einem Stahl-Dreibein, mit Gasfeder und einem Sitz aus Buche oder Schaum. Die hohe Ausführung reicht an die Werkbank und kann einen Fußring bekommen.',
		),
		'base' => 149, 'code' => 'STOOL-{height}-{seat}',
		'questions' => array(
			'height' => array('Seat height', 'Sitzhöhe', array(
				'low'  => array('Low, 45 to 60 cm', 'Niedrig, 45 bis 60 cm', 0, 'L'),
				'high' => array('High, 60 to 85 cm', 'Hoch, 60 bis 85 cm', 20, 'H'),
			)),
			'seat' => array('Seat', 'Sitz', array(
				'beech' => array('Beech, oiled', 'Buche, geölt', 0, 'BU'),
				'foam'  => array('Integral foam, black', 'Integralschaum, schwarz', 25, 'PU'),
			)),
			'footring' => array('Foot ring', 'Fußring', array(
				'none' => array('Without', 'Ohne', 0, ''),
				'ring' => array('Chrome foot ring', 'Fußring, verchromt', 18, 'FR'),
			)),
		),
		// The foot ring sits too high on the low stool.
		'rules' => array(array('footring', 'ring', 'height', 'high', '==')),
	),

	'CBX-DEMO-0015' => array(
		'title' => array('Bench vice', 'Schraubstock'),
		'description' => array(
			'A forged parallel vice for the workbench, in three jaw widths. Fixed or on a swivel base, with soft jaw covers for finished parts if you want them.',
			'Ein geschmiedeter Parallelschraubstock für die Werkbank, in drei Backenbreiten. Fest oder auf Drehteller, auf Wunsch mit Schutzbacken für fertige Teile.',
		),
		'base' => 189, 'code' => 'VICE-{jaw}-{mount}',
		'questions' => array(
			'jaw' => array('Jaw width', 'Backenbreite', array(
				'j100' => array('100 mm', '100 mm', 0, '100'),
				'j125' => array('125 mm', '125 mm', 35, '125'),
				'j150' => array('150 mm', '150 mm', 70, '150'),
			)),
			'mount' => array('Mounting', 'Befestigung', array(
				'fixed'  => array('Fixed', 'Fest', 0, 'F'),
				'swivel' => array('Swivel base, 360 degrees', 'Drehteller, 360 Grad', 29, 'S'),
			)),
			'covers' => array('Jaw covers', 'Schutzbacken', array(
				'none'     => array('Without', 'Ohne', 0, ''),
				'magnetic' => array('Magnetic soft jaws, aluminium', 'Magnetische Schutzbacken, Aluminium', 14, 'C'),
			)),
		),
		'rules' => array(),
	),

	'CBX-DEMO-0016' => array(
		'title' => array('LED work light', 'LED-Arbeitsleuchte'),
		'description' => array(
			'A daylight LED floodlight for the workshop and the building site, with a cable of your length. The two brighter heads can stand on a telescopic tripod.',
			'Ein LED-Strahler mit Tageslichtfarbe für Werkstatt und Baustelle, mit einem Kabel in Ihrer Länge. Die beiden helleren Köpfe gibt es auf einem Teleskop-Stativ.',
		),
		'base' => 119, 'code' => 'LIGHT-{output}-{stand}-{cable}',
		'questions' => array(
			'output' => array('Light output', 'Lichtstrom', array(
				'lm2500'  => array('2,500 lumen', '2.500 Lumen', 0, '25'),
				'lm5000'  => array('5,000 lumen', '5.000 Lumen', 40, '50'),
				'lm10000' => array('10,000 lumen', '10.000 Lumen', 95, '100'),
			)),
			'stand' => array('Stand', 'Stativ', array(
				'bracket' => array('Wall bracket', 'Wandhalterung', 0, 'W'),
				'tripod'  => array('Telescopic tripod, up to 1.8 m', 'Teleskop-Stativ, bis 1,8 m', 39, 'T'),
			)),
			'cable' => array('Cable', 'Kabel', array(
				'c5'  => array('5 m', '5 m', 0, '5'),
				'c10' => array('10 m', '10 m', 12, '10'),
			)),
		),
		'rules' => array(array('stand', 'tripod', 'output', 'lm2500', '!=')),
	),

	'CBX-DEMO-0017' => array(
		'title' => array('Tool case', 'Werkzeugkoffer'),
		'description' => array(
			'A sturdy steel tool case with a lift-out tray, in three sizes. Foam inlays keep each tool in its place, and a lock keeps the case closed.',
			'Ein robuster Werkzeugkoffer aus Stahl mit herausnehmbarem Einsatz, in drei Größen. Schaumstoffeinlagen halten jedes Werkzeug an seinem Platz, ein Schloss hält den Koffer zu.',
		),
		'base' => 79, 'code' => 'CASE-{size}-{inlay}-{lock}',
		'questions' => array(
			'size' => array('Size', 'Größe', array(
				's' => array('Small, 40 cm', 'Klein, 40 cm', 0, 'S'),
				'm' => array('Medium, 50 cm', 'Mittel, 50 cm', 18, 'M'),
				'l' => array('Large, 60 cm', 'Groß, 60 cm', 34, 'L'),
			)),
			'inlay' => array('Inlay', 'Einlage', array(
				'tray' => array('Tray only', 'Nur Einsatz', 0, 'T'),
				'foam' => array('Foam inlays, cut to your tools', 'Schaumstoffeinlagen, nach Ihren Werkzeugen', 22, 'F'),
			)),
			'lock' => array('Lock', 'Schloss', array(
				'clasp' => array('Clasps', 'Spannverschlüsse', 0, 'C'),
				'lock'  => array('Clasps with a key lock', 'Spannverschlüsse mit Schloss', 9, 'K'),
			)),
		),
		'rules' => array(),
	),
);

return function(array $ctx) use ($range) {

	$t = $ctx['texts'];
	$sku = (string) $ctx['entry']['sku'];

	if (!isset($range[$sku])) {
		throw new Exception('The workshop range has no product '.$sku.'.');
	}

	$spec = $range[$sku];

	$create = function($entity, array $fields) {
		$created = ConfigboxEntityApiHelper::create($entity, $fields);
		return (int) $created['id'];
	};

	$productId = $create('product', array_merge(
		$t('title', $spec['title'][0], $spec['title'][1]),
		$t('description', $spec['description'][0], $spec['description'][1]),
		array('sku' => $sku, 'baseprice' => $spec['base'], 'taxclass_id' => $ctx['taxClassId'], 'published' => 1)
	));

	$pageId = $create('page', array_merge($t('title', 'Configuration', 'Konfiguration'), array('product_id' => $productId, 'published' => 1)));

	$questionIds = array();
	$answerIds = array();

	foreach ($spec['questions'] as $internal => $question) {

		$questionIds[$internal] = $create('question', array_merge($t('title', $question[0], $question[1]),
			array('page_id' => $pageId, 'question_type' => 'radiobuttons', 'internal_name' => $internal, 'published' => 1, 'required' => 1)));

		$first = true;

		foreach ($question[2] as $answerKey => $answer) {

			$fields = array_merge($t('title', $answer[0], $answer[1]), array('question_id' => $questionIds[$internal], 'internal_name' => $answerKey, 'published' => 1));

			if (!empty($answer[2])) {
				$fields['price'] = $answer[2];
			}

			if ($answer[3] !== '') {
				$fields['sku'] = $answer[3];
			}

			// The first answer is the preset: the product starts configured, so its price can be named.
			if ($first) {
				$fields['default'] = 1;
				$first = false;
			}

			$answerIds[$internal][$answerKey] = $create('answer', $fields);
		}
	}

	// rule: [question, answer, depends on question, its answer, operator] - the answer is only offered
	// while the other question's answer is (==) or is not (!=) the one named.
	foreach ($spec['rules'] as $rule) {
		ConfigboxEntityApiHelper::update('answer', $answerIds[$rule[0]][$rule[1]], array(
			'rules' => array('all' => array(array('question' => $questionIds[$rule[2]], 'operator' => $rule[4], 'value' => $answerIds[$rule[2]][$rule[3]]))),
		));
	}

	ConfigboxEntityApiHelper::update('product', $productId, array('configuration_code_pattern' => $spec['code']));

	return $productId;
};
