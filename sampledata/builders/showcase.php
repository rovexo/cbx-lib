<?php
defined('CB_VALID_ENTRY') or die();

/**
 * Sample data builder: the showcase products (CBX-DEMO-0018 to CBX-DEMO-0023) - products made to be
 * looked at, each showing at once what a configurator does:
 *
 *   CBX-DEMO-0018  Terrace awning Solvik   a price table of width (typed in, on a slider) x projection;
 *                                          LED lights and the wind sensor need the motor, the longest
 *                                          projection needs a width of 350 cm
 *   CBX-DEMO-0019  Lounge sofa Havn        a price table of width x cover; each cover offers its own
 *                                          colours, and the cover changes the look (bouclé, leather)
 *   CBX-DEMO-0020  Garden house Stuga      a price table of width x depth (two lists of answers); the
 *                                          double door needs 300 cm, solar panels no green roof, black
 *                                          trim no black walls
 *
 * The B2B manufacturing three (Fjordholm GmbH builds them to order; what the marketing pictures show):
 *
 *   CBX-DEMO-0021  Control cabinet Ström   a price table of width x height; stainless steel and express
 *                                          delivery priced as a share of the table price, quantity
 *                                          breaks for 5 and 10 cabinets; IP66 only in stainless or with
 *                                          the gasketed door, the cooling unit from 800 mm, UL 508A only
 *                                          at 115 V, 400 V only for the cooling unit
 *   CBX-DEMO-0022  Belt conveyor Flyt      a price table of length x belt width; the food-grade belt
 *                                          needs the stainless frame, the inverter the 0.75 kW motor,
 *                                          6 m at least 0.75 kW, CE documentation the emergency stop
 *   CBX-DEMO-0023  Service contract Vakt   a price table of machines (typed in, per machine, cheaper
 *                                          from 3, 5, 10 and 20) x response time; term discounts, per-
 *                                          machine extras; spare parts from 3 years, remote monitoring
 *                                          with a networked controller, the 24/7 hotline with 4 h
 *
 * Every product has a LAYERED PREVIEW (visualization type `composite`): a scene as the bottom layer and
 * one transparent picture per answer that shows - a fabric, a frame colour, a roof, the LED light - drawn
 * on one canvas so the layers line up. The pictures are in sampledata/images/<slug>/, drawn by
 * build/showcase-art.mjs; the colour and fabric answers show their swatches as clickable pictures. An
 * answer a rule rules out stays on the page, greyed out, and its description says why.
 *
 * Prices are net EUR, as a B2B store shows them. Everything goes through the entity API; the seeder runs
 * the builder inside one transaction.
 *
 * @param array $ctx See ConfigboxSampleDataHelper::runBuilder()
 * @return int The new product's id
 */

$imageDir = dirname(__DIR__).'/images';

/**
 * The three products. A question: [type, en, de, extra fields, answers]; an answer: internal =>
 * [en, de, price, sku, extra] where extra may hold `layer` (the picture in the preview), `swatch` (the
 * clickable picture), `default`, `explain` ([en, de], the description that says why a rule rules it
 * out) and `info` ([en, de], a description shown as a tooltip, for an answer no rule rules out).
 * `stack` on a question orders its layers (higher is drawn on top).
 *
 * A rule is [question, answer, condition question, operator, value], or for more than one condition
 * array('question' => …, 'answer' => … or null for the whole question, 'when' => a condition), where a
 * condition is [question, operator, value] or array('any' => [conditions]) / array('all' => [conditions]).
 * A value is an answer key of the condition question, or a number for what is typed in.
 *
 * `formulas`: calculations that price answers from other figures - array('name', 'terms', 'answers'
 * => array(question => [answer keys])). A term is 'matrix' (the product's price table), 'q:<question>'
 * (what is typed into it), an operator ('+', '-', '*', '/') or a number.
 */
$showcase = array(

	'CBX-DEMO-0018' => array(
		'slug' => 'awning',
		'title' => array('Terrace awning Solvik', 'Terrassenmarkise Solvik'),
		'description' => array(
			'A cassette awning built to the width of your terrace: choose the projection and one of six acrylic fabrics, the frame colour and the drive. The price follows width and projection from our price table; the LED light in the arms and the wind sensor come with the motor.',
			'Eine Kassettenmarkise in der Breite Ihrer Terrasse: Wählen Sie den Ausfall und eines von sechs Acryltüchern, die Gestellfarbe und den Antrieb. Der Preis folgt Breite und Ausfall aus unserer Preistabelle; das LED-Licht in den Armen und den Windsensor gibt es mit dem Motor.',
		),
		'code' => 'AWN-{width}-{projection}-{fabric}-{frame}-{drive}',
		'pages' => array(
			'size' => array('Size and fabric', 'Größe und Tuch', array(
				'width' => array('slider', 'Width in cm', 'Breite in cm', array(
					'set_min_value' => 'static', 'minval' => 250, 'set_max_value' => 'static', 'maxval' => 600, 'slider_steps' => 10,
					'prefill_on_init' => 1, 'default_value' => '400',
					'description' => array('From 250 to 600 cm, in steps of 10 cm. The price table rounds up to the next 50 cm.', 'Von 250 bis 600 cm, in Schritten von 10 cm. Die Preistabelle rundet auf die nächsten 50 cm auf.'),
				), array()),
				'projection' => array('radiobuttons', 'Projection', 'Ausfall', array(), array(
					'p20' => array('2.0 m', '2,0 m', 0, '200'),
					'p25' => array('2.5 m', '2,5 m', 0, '250'),
					'p30' => array('3.0 m', '3,0 m', 0, '300', array('default' => 1)),
					'p35' => array('3.5 m', '3,5 m', 0, '350', array('explain' => array('From a width of 350 cm - the arms need the room.', 'Ab einer Breite von 350 cm - die Arme brauchen den Platz.'))),
				)),
				'fabric' => array('images', 'Fabric', 'Tuch', array('stack' => 10), array(
					'fjord'      => array('Fjord blue, block stripes', 'Fjordblau, Blockstreifen', 0, 'FJ', array('default' => 1, 'layer' => 'fabric-fjord', 'swatch' => 'swatch-fabric-fjord')),
					'sand'       => array('Sand, plain', 'Sand, uni', 0, 'SA', array('layer' => 'fabric-sand', 'swatch' => 'swatch-fabric-sand')),
					'terracotta' => array('Terracotta, fine stripes', 'Terrakotta, Feinstreifen', 90, 'TC', array('layer' => 'fabric-terracotta', 'swatch' => 'swatch-fabric-terracotta')),
					'anthracite' => array('Anthracite, plain', 'Anthrazit, uni', 0, 'AN', array('layer' => 'fabric-anthracite', 'swatch' => 'swatch-fabric-anthracite')),
					'sage'       => array('Sage and white, block stripes', 'Salbei und Weiß, Blockstreifen', 90, 'SG', array('layer' => 'fabric-sage', 'swatch' => 'swatch-fabric-sage')),
					'offwhite'   => array('Off-white, plain', 'Naturweiß, uni', 0, 'OW', array('layer' => 'fabric-offwhite', 'swatch' => 'swatch-fabric-offwhite')),
				)),
			)),
			'frame' => array('Frame and extras', 'Gestell und Extras', array(
				'frame' => array('radiobuttons', 'Frame colour', 'Gestellfarbe', array('stack' => 20), array(
					'anthracite' => array('Anthracite grey, RAL 7016', 'Anthrazitgrau, RAL 7016', 0, '7016', array('default' => 1, 'layer' => 'frame-anthracite')),
					'white'      => array('Traffic white, RAL 9016', 'Verkehrsweiß, RAL 9016', 0, '9016', array('layer' => 'frame-white')),
					'silver'     => array('White aluminium, RAL 9006', 'Weißaluminium, RAL 9006', 60, '9006', array('layer' => 'frame-silver')),
				)),
				'drive' => array('radiobuttons', 'Drive', 'Antrieb', array('stack' => 30,
					'description' => array('The LED light and the wind sensor need the motor.', 'LED-Licht und Windsensor brauchen den Motor.'),
				), array(
					'crank' => array('Crank handle', 'Handkurbel', 0, 'K', array('layer' => 'drive-crank')),
					'motor' => array('Motor with remote control', 'Motor mit Funk-Handsender', 420, 'M', array('default' => 1, 'layer' => 'drive-motor')),
				)),
				'led' => array('checkbox', 'Light', 'Licht', array('stack' => 40), array(
					'yes' => array('Dimmable LED light in the arms', 'Dimmbares LED-Licht in den Armen', 340, 'LED', array('default' => 1, 'layer' => 'led-yes', 'explain' => array('Needs the motor - the light runs on its power supply.', 'Braucht den Motor - das Licht hängt an seiner Stromversorgung.'))),
				)),
				'sensor' => array('checkbox', 'Wind and sun sensor', 'Wind- und Sonnensensor', array('stack' => 32), array(
					'yes' => array('Retracts the awning by itself in strong wind', 'Fährt die Markise bei starkem Wind selbst ein', 185, 'WS', array('layer' => 'sensor-yes', 'explain' => array('Needs the motor - the sensor retracts the awning on its own.', 'Braucht den Motor - der Sensor fährt die Markise selbst ein.'))),
				)),
				'screen' => array('checkbox', 'Sun screen', 'Sonnenschutz-Rollo', array('stack' => 50), array(
					'yes' => array('Roll-down screen in the front bar, 2.5 m', 'Senkrecht-Rollo im Ausfallprofil, 2,5 m', 590, 'VR', array('layer' => 'screen-yes')),
				)),
			)),
		),
		// rule: [question, answer, condition question, operator, value (an answer key, or a number for a typed value)]
		'rules' => array(
			array('projection', 'p35', 'width', '>=', 350),
			array('led', 'yes', 'drive', '==', 'motor'),
			array('sensor', 'yes', 'drive', '==', 'motor'),
		),
		// The price table: width (typed, rounded up to the next row) x projection. Net EUR.
		'matrix' => array(
			'name' => 'Awning price table - width x projection',
			'rows' => 'width', 'columns' => 'projection', 'lookup' => 'nextHigher', 'priceOn' => 'question:width',
			'table' => array(
				300 => array('p20' => 1690, 'p25' => 1860, 'p30' => 2030, 'p35' => 2230),
				350 => array('p20' => 1790, 'p25' => 1960, 'p30' => 2130, 'p35' => 2330),
				400 => array('p20' => 1890, 'p25' => 2060, 'p30' => 2230, 'p35' => 2430),
				450 => array('p20' => 1990, 'p25' => 2160, 'p30' => 2330, 'p35' => 2530),
				500 => array('p20' => 2110, 'p25' => 2280, 'p30' => 2450, 'p35' => 2650),
				550 => array('p20' => 2230, 'p25' => 2400, 'p30' => 2570, 'p35' => 2770),
				600 => array('p20' => 2350, 'p25' => 2520, 'p30' => 2690, 'p35' => 2890),
			),
		),
	),

	'CBX-DEMO-0019' => array(
		'slug' => 'sofa',
		'title' => array('Lounge sofa Havn', 'Lounge-Sofa Havn'),
		'description' => array(
			'A three-seat lounge sofa made to your width, from 200 to 280 cm. Canvas, bouclé or aniline leather - each cover comes in its own colours - on legs of oak or walnut, or on a black steel frame.',
			'Ein dreisitziges Lounge-Sofa in Ihrer Breite, von 200 bis 280 cm. Canvas, Bouclé oder Anilinleder - jeder Bezug hat seine eigenen Farben - auf Füßen aus Eiche oder Nussbaum oder auf einem Kufengestell aus schwarzem Stahl.',
		),
		'code' => 'HAVN-{width}-{cover}-{colour}-{legs}',
		'pages' => array(
			'cover' => array('Size and cover', 'Größe und Bezug', array(
				'width' => array('slider', 'Width in cm', 'Breite in cm', array(
					'set_min_value' => 'static', 'minval' => 200, 'set_max_value' => 'static', 'maxval' => 280, 'slider_steps' => 10,
					'prefill_on_init' => 1, 'default_value' => '220',
					'description' => array('From 200 to 280 cm. The price table rounds up to the next 20 cm.', 'Von 200 bis 280 cm. Die Preistabelle rundet auf die nächsten 20 cm auf.'),
				), array()),
				'cover' => array('radiobuttons', 'Cover', 'Bezug', array('stack' => 20), array(
					'canvas'  => array('Cotton canvas', 'Baumwoll-Canvas', 0, 'CV', array('layer' => 'cover-canvas')),
					'boucle'  => array('Wool bouclé', 'Woll-Bouclé', 0, 'BC', array('default' => 1, 'layer' => 'cover-boucle')),
					'leather' => array('Aniline leather', 'Anilinleder', 0, 'LE', array('layer' => 'cover-leather')),
				)),
				'colour' => array('images', 'Colour', 'Farbe', array('stack' => 10), array(
					'fjord'    => array('Fjord blue', 'Fjordblau', 0, 'FJ', array('default' => 1, 'layer' => 'colour-fjord', 'swatch' => 'swatch-colour-fjord', 'explain' => array('In canvas and bouclé only.', 'Nur in Canvas und Bouclé.'))),
					'sage'     => array('Sage green', 'Salbeigrün', 0, 'SG', array('layer' => 'colour-sage', 'swatch' => 'swatch-colour-sage', 'explain' => array('In canvas and bouclé only.', 'Nur in Canvas und Bouclé.'))),
					'mustard'  => array('Mustard', 'Senfgelb', 0, 'MU', array('layer' => 'colour-mustard', 'swatch' => 'swatch-colour-mustard', 'explain' => array('In canvas and bouclé only.', 'Nur in Canvas und Bouclé.'))),
					'rust'     => array('Rust', 'Rost', 0, 'RU', array('layer' => 'colour-rust', 'swatch' => 'swatch-colour-rust', 'explain' => array('In canvas and bouclé only.', 'Nur in Canvas und Bouclé.'))),
					'oat'      => array('Oat', 'Hafer', 0, 'OA', array('layer' => 'colour-oat', 'swatch' => 'swatch-colour-oat')),
					'charcoal' => array('Charcoal', 'Anthrazit', 0, 'CH', array('layer' => 'colour-charcoal', 'swatch' => 'swatch-colour-charcoal')),
					'cognac'   => array('Cognac', 'Cognac', 0, 'CO', array('layer' => 'colour-cognac', 'swatch' => 'swatch-colour-cognac', 'explain' => array('In aniline leather only.', 'Nur in Anilinleder.'))),
					'black'    => array('Black', 'Schwarz', 0, 'BK', array('layer' => 'colour-black', 'swatch' => 'swatch-colour-black', 'explain' => array('In aniline leather only.', 'Nur in Anilinleder.'))),
				)),
			)),
			'details' => array('Legs and extras', 'Füße und Extras', array(
				'legs' => array('radiobuttons', 'Legs', 'Füße', array('stack' => 30), array(
					'oak'    => array('Oak, oiled', 'Eiche, geölt', 0, 'OK', array('default' => 1, 'layer' => 'legs-oak')),
					'walnut' => array('Walnut, oiled', 'Nussbaum, geölt', 60, 'WN', array('layer' => 'legs-walnut')),
					'steel'  => array('Black steel sled frame', 'Kufengestell, Stahl schwarz', 40, 'ST', array('layer' => 'legs-steel')),
				)),
				'cushions' => array('checkbox', 'Scatter cushions', 'Dekokissen', array('stack' => 40), array(
					'yes' => array('Two scatter cushions, ochre and petrol', 'Zwei Dekokissen, Ocker und Petrol', 89, 'KS', array('default' => 1, 'layer' => 'cushions-yes')),
				)),
				'throw' => array('checkbox', 'Throw', 'Plaid', array('stack' => 50), array(
					'yes' => array('Wool throw, natural', 'Wollplaid, naturweiß', 119, 'PL', array('layer' => 'throw-yes')),
				)),
			)),
		),
		'rules' => array(
			array('colour', 'fjord', 'cover', '!=', 'leather'),
			array('colour', 'sage', 'cover', '!=', 'leather'),
			array('colour', 'mustard', 'cover', '!=', 'leather'),
			array('colour', 'rust', 'cover', '!=', 'leather'),
			array('colour', 'cognac', 'cover', '==', 'leather'),
			array('colour', 'black', 'cover', '==', 'leather'),
		),
		'matrix' => array(
			'name' => 'Sofa price table - width x cover',
			'rows' => 'width', 'columns' => 'cover', 'lookup' => 'nextHigher', 'priceOn' => 'question:width',
			'table' => array(
				200 => array('canvas' => 1690, 'boucle' => 2040, 'leather' => 2940),
				220 => array('canvas' => 1790, 'boucle' => 2140, 'leather' => 3090),
				240 => array('canvas' => 1890, 'boucle' => 2240, 'leather' => 3240),
				260 => array('canvas' => 1990, 'boucle' => 2340, 'leather' => 3390),
				280 => array('canvas' => 2090, 'boucle' => 2440, 'leather' => 3540),
			),
		),
	),

	'CBX-DEMO-0020' => array(
		'slug' => 'gardenhouse',
		'title' => array('Garden house Stuga', 'Gartenhaus Stuga'),
		'description' => array(
			'A Scandinavian garden house in four widths and three depths, clad in board-on-board spruce. Paint it Falu red or one of four other colours, choose the roof, and add solar panels, window boxes, a wall light and a rain barrel.',
			'Ein skandinavisches Gartenhaus in vier Breiten und drei Tiefen, mit einer Boden-Deckel-Schalung aus Fichte. Streichen Sie es falunrot oder in einer von vier anderen Farben, wählen Sie das Dach und ergänzen Sie Solarmodule, Blumenkästen, eine Wandleuchte und eine Regentonne.',
		),
		'code' => 'STUGA-{width}x{depth}-{walls}-{roof}-{door}',
		'pages' => array(
			'size' => array('Size and door', 'Größe und Tür', array(
				'width' => array('radiobuttons', 'Width', 'Breite', array(), array(
					'w250' => array('2.50 m', '2,50 m', 0, '250'),
					'w300' => array('3.00 m', '3,00 m', 0, '300', array('default' => 1)),
					'w350' => array('3.50 m', '3,50 m', 0, '350'),
					'w400' => array('4.00 m', '4,00 m', 0, '400'),
				)),
				'depth' => array('radiobuttons', 'Depth', 'Tiefe', array(), array(
					'd200' => array('2.00 m', '2,00 m', 0, '200'),
					'd250' => array('2.50 m', '2,50 m', 0, '250', array('default' => 1)),
					'd300' => array('3.00 m', '3,00 m', 0, '300'),
				)),
				'door' => array('radiobuttons', 'Door', 'Tür', array('stack' => 20), array(
					'single' => array('Single door with glazing', 'Einflügelige Tür mit Glas', 0, 'T1', array('default' => 1, 'layer' => 'door-single')),
					'double' => array('Double door with glazing', 'Zweiflügelige Tür mit Glas', 420, 'T2', array('layer' => 'door-double', 'explain' => array('From a width of 3.00 m.', 'Ab einer Breite von 3,00 m.'))),
				)),
			)),
			'colours' => array('Colours and roof', 'Farben und Dach', array(
				'walls' => array('images', 'Wall colour', 'Wandfarbe', array('stack' => 10), array(
					'falured'   => array('Falu red', 'Falunrot', 0, 'FR', array('default' => 1, 'layer' => 'walls-falured', 'swatch' => 'swatch-walls-falured')),
					'fjordgrey' => array('Fjord grey', 'Fjordgrau', 0, 'FG', array('layer' => 'walls-fjordgrey', 'swatch' => 'swatch-walls-fjordgrey')),
					'moss'      => array('Moss green', 'Moosgrün', 0, 'MG', array('layer' => 'walls-moss', 'swatch' => 'swatch-walls-moss')),
					'sandwhite' => array('Sand white', 'Sandweiß', 0, 'SW', array('layer' => 'walls-sandwhite', 'swatch' => 'swatch-walls-sandwhite')),
					'black'     => array('Tar black', 'Teerschwarz', 0, 'TB', array('layer' => 'walls-black', 'swatch' => 'swatch-walls-black')),
				)),
				'trim' => array('radiobuttons', 'Trim and window frames', 'Leisten und Fensterrahmen', array('stack' => 40), array(
					'white' => array('White', 'Weiß', 0, 'W', array('default' => 1, 'layer' => 'trim-white')),
					'black' => array('Black', 'Schwarz', 0, 'B', array('layer' => 'trim-black', 'explain' => array('Not on tar-black walls - the trim would disappear.', 'Nicht auf teerschwarzen Wänden - die Leisten würden verschwinden.'))),
				)),
				'roof' => array('radiobuttons', 'Roof', 'Dach', array('stack' => 30), array(
					'shingles' => array('Bitumen shingles, anthracite', 'Bitumenschindeln, anthrazit', 0, 'BS', array('default' => 1, 'layer' => 'roof-shingles')),
					'steel'    => array('Standing-seam steel', 'Stehfalz-Stahldach', 690, 'SF', array('layer' => 'roof-steel')),
					'green'    => array('Green roof with sedum', 'Gründach mit Sedum', 1150, 'GR', array('layer' => 'roof-green')),
				)),
			)),
			'extras' => array('Extras', 'Extras', array(
				'solar' => array('checkbox', 'Solar panels', 'Solarmodule', array('stack' => 50), array(
					'yes' => array('Eight panels, 3.2 kWp, with battery', 'Acht Module, 3,2 kWp, mit Speicher', 890, 'PV', array('layer' => 'solar-yes', 'explain' => array('Not on the green roof - the panels need the bare roof.', 'Nicht auf dem Gründach - die Module brauchen das blanke Dach.'))),
				)),
				'boxes' => array('checkbox', 'Window boxes', 'Blumenkästen', array('stack' => 60), array(
					'yes' => array('Two window boxes, planted', 'Zwei Blumenkästen, bepflanzt', 140, 'BK', array('default' => 1, 'layer' => 'boxes-yes')),
				)),
				'light' => array('checkbox', 'Wall light', 'Wandleuchte', array('stack' => 70), array(
					'yes' => array('Wall light above the door', 'Wandleuchte über der Tür', 95, 'WL', array('layer' => 'light-yes')),
				)),
				'barrel' => array('checkbox', 'Rain barrel', 'Regentonne', array('stack' => 80), array(
					'yes' => array('Rain barrel with downpipe, 300 l', 'Regentonne mit Fallrohr, 300 l', 79, 'RT', array('layer' => 'barrel-yes')),
				)),
			)),
		),
		'rules' => array(
			array('door', 'double', 'width', '!=', 'w250'),
			array('trim', 'black', 'walls', '!=', 'black'),
			array('solar', 'yes', 'roof', '!=', 'green'),
		),
		// Both axes are lists of answers, so the table is looked up exactly; it prices the width answer.
		'matrix' => array(
			'name' => 'Garden house price table - width x depth',
			'rows' => 'width', 'columns' => 'depth', 'lookup' => 'exact', 'priceOn' => 'answers:width',
			'table' => array(
				'w250' => array('d200' => 3490, 'd250' => 3890, 'd300' => 4290),
				'w300' => array('d200' => 3990, 'd250' => 4450, 'd300' => 4920),
				'w350' => array('d200' => 4490, 'd250' => 5020, 'd300' => 5560),
				'w400' => array('d200' => 4990, 'd250' => 5590, 'd300' => 6190),
			),
		),
	),

	// ---------------------------------------------------------------------------------------------
	// The B2B manufacturing three
	// ---------------------------------------------------------------------------------------------

	'CBX-DEMO-0021' => array(
		'slug' => 'enclosure',
		'title' => array('Control cabinet Ström', 'Schaltschrank Ström'),
		'description' => array(
			'A floor-standing control cabinet, 400 mm deep, built to order in Linz: choose width and height from our price table, the material, the door and the protection class, then the climate control, the cable entry and the certificates your market asks for. Every cabinet leaves us with a routine test report and the CE declaration. Prices are per cabinet; from five identical cabinets the enclosure costs less. Ready to ship four weeks after you approve the drawing.',
			'Ein Standschaltschrank, 400 mm tief, in Linz nach Auftrag gebaut: Wählen Sie Breite und Höhe aus unserer Preistabelle, das Material, die Tür und die Schutzart, dann Klimatisierung, Kabeleinführung und die Zertifikate, die Ihr Markt verlangt. Jeder Schrank verlässt uns mit Stückprüfprotokoll und CE-Erklärung. Die Preise gelten pro Schrank; ab fünf gleichen Schränken wird das Gehäuse günstiger. Versandbereit vier Wochen nach Ihrer Zeichnungsfreigabe.',
		),
		'code' => 'STR-{width}x{height}-{material}-{protection}-{climate}',
		'pages' => array(
			'size' => array('Size and material', 'Größe und Material', array(
				'width' => array('radiobuttons', 'Width', 'Breite', array('stack' => 90), array(
					'w600'  => array('600 mm', '600 mm', 0, '600', array('layer' => 'width-600')),
					'w800'  => array('800 mm', '800 mm', 0, '800', array('default' => 1, 'layer' => 'width-800')),
					'w1000' => array('1,000 mm', '1.000 mm', 0, '1000', array('layer' => 'width-1000')),
					'w1200' => array('1,200 mm', '1.200 mm', 0, '1200', array('layer' => 'width-1200')),
				)),
				'height' => array('radiobuttons', 'Height', 'Höhe', array('stack' => 91), array(
					'h1800' => array('1,800 mm', '1.800 mm', 0, '1800', array('layer' => 'height-1800')),
					'h2000' => array('2,000 mm', '2.000 mm', 0, '2000', array('default' => 1, 'layer' => 'height-2000')),
					'h2200' => array('2,200 mm', '2.200 mm', 0, '2200', array('layer' => 'height-2200')),
				)),
				// The descriptions below say in both languages what the advisor has to know to choose for a wash-down
				// plant: the German advisor, without them, picked IP55 and steel for a dairy and claimed every
				// stainless cabinet ships in 6 weeks.
				'material' => array('images', 'Material', 'Material', array('stack' => 10,
					'description' => array('Powder-coated steel for dry indoor rooms. Stainless steel 1.4301 for damp rooms and areas that are hosed down; it ships in 4 weeks like steel. Stainless steel 1.4404 for food and chemicals; it is made to order and ships in 6 weeks.', 'Pulverbeschichteter Stahl für trockene Innenräume. Edelstahl 1.4301 für feuchte Räume und Bereiche, die abgespritzt werden; versandbereit in 4 Wochen wie Stahl. Edelstahl 1.4404 für Lebensmittel und Chemie; auf Bestellung gefertigt, versandbereit in 6 Wochen.'),
				), array(
					'steel' => array('Powder-coated steel, RAL 7035', 'Stahlblech, RAL 7035', 0, 'ST', array('default' => 1, 'layer' => 'material-steel', 'swatch' => 'swatch-material-steel',
						'info' => array('Sheet steel, powder-coated in light grey RAL 7035.', 'Stahlblech, pulverbeschichtet in Lichtgrau RAL 7035.'))),
					's4301' => array('Stainless steel 1.4301, brushed', 'Edelstahl 1.4301, gebürstet', 0, 'V2A', array('layer' => 'material-s4301', 'swatch' => 'swatch-material-s4301',
						'info' => array('55 % on top of the price table.', '55 % auf den Preis aus der Tabelle.'))),
					's4404' => array('Stainless steel 1.4404', 'Edelstahl 1.4404', 0, 'V4A', array('layer' => 'material-s4404', 'swatch' => 'swatch-material-s4404',
						'info' => array('For food and chemicals. 85 % on top of the price table; made to order, 6 weeks.', 'Für Lebensmittel und Chemie. 85 % auf den Preis aus der Tabelle; auf Bestellung gefertigt, 6 Wochen.'))),
				)),
			)),
			'door' => array('Door and climate', 'Tür und Klima', array(
				'door' => array('radiobuttons', 'Door', 'Tür', array('stack' => 20), array(
					'solid'  => array('Solid door, foamed-in gasket', 'Volltür, eingeschäumte Dichtung', 0, 'D1', array('default' => 1, 'layer' => 'door-solid')),
					'gasket' => array('Solid door, double-lip gasket and 4-point lock', 'Volltür, Doppellippendichtung und 4-Punkt-Verriegelung', 420, 'D2', array('layer' => 'door-gasket')),
					'window' => array('Door with viewing window', 'Tür mit Sichtfenster', 690, 'DW', array('layer' => 'door-window', 'explain' => array('Up to IP55 - the window seal is not made for IP66.', 'Bis IP55 - die Fensterdichtung ist nicht für IP66 gemacht.'))),
				)),
				'protection' => array('radiobuttons', 'Protection class', 'Schutzart', array('stack' => 60,
					'description' => array('IP54 for dry indoor rooms. IP55 for rooms where water is sprayed now and then; it needs no special door. A cabinet that is hosed down or pressure-washed every day, as in food and drink plants, needs IP66 - in stainless steel or with the door with the double-lip gasket.', 'IP54 für trockene Innenräume. IP55 für Räume, in denen ab und zu Wasser spritzt; dafür braucht es keine besondere Tür. Ein Schrank, der täglich abgespritzt oder mit dem Hochdruckreiniger gereinigt wird, wie in Lebensmittel- und Getränkebetrieben, braucht IP66 - in Edelstahl oder mit der Tür mit Doppellippendichtung.'),
				), array(
					'ip54' => array('IP54 - dust-protected, splash water', 'IP54 - staubgeschützt, Spritzwasser', 0, 'IP54', array('default' => 1, 'layer' => 'protection-ip54')),
					'ip55' => array('IP55 - dust-protected, water jets', 'IP55 - staubgeschützt, Strahlwasser', 180, 'IP55', array('layer' => 'protection-ip55')),
					'ip66' => array('IP66 - dust-tight, strong water jets', 'IP66 - staubdicht, starkes Strahlwasser', 640, 'IP66', array('layer' => 'protection-ip66', 'explain' => array('Only in stainless steel, or with the door with the double-lip gasket.', 'Nur in Edelstahl oder mit der Tür mit Doppellippendichtung.'))),
				)),
				'climate' => array('radiobuttons', 'Climate control', 'Klimatisierung', array('stack' => 40), array(
					'passive' => array('No ventilation', 'Ohne Belüftung', 0, 'P', array('default' => 1)),
					'fan'     => array('Filter fan with outlet filter, 55 m³/h', 'Filterlüfter mit Austrittsfilter, 55 m³/h', 340, 'F', array('layer' => 'climate-fan', 'explain' => array('Up to IP55 - a filter fan lets air through.', 'Bis IP55 - ein Filterlüfter lässt Luft durch.'))),
					'cooler'  => array('Cooling unit on the side wall, 1,000 W', 'Kühlgerät an der Seitenwand, 1.000 W', 2950, 'C', array('layer' => 'climate-cooler', 'explain' => array('From a width of 800 mm - a narrower cabinet has too little air for the unit.', 'Ab einer Breite von 800 mm - ein schmalerer Schrank hat zu wenig Luft für das Gerät.'))),
				)),
				'voltage' => array('radiobuttons', 'Supply voltage', 'Anschlussspannung', array(
					'description' => array('For the fan or the cooling unit.', 'Für den Lüfter oder das Kühlgerät.'),
				), array(
					'v230' => array('230 V, 50/60 Hz', '230 V, 50/60 Hz', 0, '230', array('default' => 1)),
					'v400' => array('400 V, 3-phase, 50/60 Hz', '400 V, 3-phasig, 50/60 Hz', 290, '400', array('explain' => array('Cooling unit only - the fans are single-phase.', 'Nur beim Kühlgerät - die Lüfter sind einphasig.'))),
					'v115' => array('115 V, 60 Hz, for North America', '115 V, 60 Hz, für Nordamerika', 190, '115'),
				)),
			)),
			'fittings' => array('Fittings and certificates', 'Ausstattung und Zertifikate', array(
				'entry' => array('radiobuttons', 'Cable entry in the roof', 'Kabeleinführung im Dach', array('stack' => 50), array(
					'blank'  => array('Blank gland plate', 'Flanschplatte, ungebohrt', 0, 'EB', array('default' => 1, 'layer' => 'entry-blank')),
					'glands' => array('Gland plate with 12 cable glands, M20 to M32', 'Flanschplatte mit 12 Kabelverschraubungen, M20 bis M32', 310, 'EG', array('layer' => 'entry-glands')),
					'frame'  => array('Split cable entry frame for pre-terminated cables', 'Geteilter Kabeleinführungsrahmen für konfektionierte Leitungen', 540, 'EF', array('layer' => 'entry-frame')),
				)),
				'plinth' => array('checkbox', 'Plinth', 'Sockel', array('stack' => 70), array(
					'yes' => array('Plinth, 100 mm, with removable covers', 'Sockel, 100 mm, mit abnehmbaren Blenden', 390, 'S', array('default' => 1, 'layer' => 'plinth-yes')),
				)),
				'plate' => array('radiobuttons', 'Mounting plate', 'Montageplatte', array(), array(
					'galv' => array('Galvanised steel, 3 mm', 'Stahl verzinkt, 3 mm', 0, 'MG', array('default' => 1)),
					'alu'  => array('Aluminium, 4 mm, non-magnetic', 'Aluminium, 4 mm, nicht magnetisch', 260, 'MA'),
				)),
				'light' => array('checkbox', 'Enclosure light', 'Schrankleuchte', array(), array(
					'yes' => array('LED light with door switch', 'LED-Leuchte mit Türkontaktschalter', 95, 'L'),
				)),
				'ul' => array('checkbox', 'Certificate for North America', 'Zertifikat für Nordamerika', array(), array(
					'yes' => array('UL 508A listing, with label and report', 'UL-508A-Listung, mit Label und Prüfbericht', 1450, 'UL', array('explain' => array('With a fan or a cooling unit only at 115 V, 60 Hz.', 'Mit Lüfter oder Kühlgerät nur bei 115 V, 60 Hz.'))),
				)),
			)),
			'order' => array('Quantity and delivery', 'Stückzahl und Lieferung', array(
				// The quantity ordered: what is typed here is the basket's quantity (drives_cart_quantity), and
				// the price table's discount by quantity reads it ('quantityFactor' below).
				'quantity' => array('textbox', 'Number of cabinets', 'Anzahl Schränke', array(
					'validate' => 1, 'input_restriction' => 'integer', 'set_min_value' => 'static', 'minval' => 1,
					'prefill_on_init' => 1, 'default_value' => '1', 'drives_cart_quantity' => 1,
					'description' => array('Prices are per cabinet. From 5 cabinets the enclosure costs 6 % less, from 10 cabinets 12 % less. The basket takes this number as the quantity.', 'Die Preise gelten pro Schrank. Ab 5 Schränken kostet das Gehäuse 6 % weniger, ab 10 Schränken 12 % weniger. Der Warenkorb übernimmt diese Zahl als Stückzahl.'),
				), array()),
				'delivery' => array('radiobuttons', 'Delivery', 'Lieferung', array(
					'description' => array('Lead time from your drawing approval. With the cooling unit or stainless steel 1.4404: 6 weeks.', 'Lieferzeit ab Ihrer Zeichnungsfreigabe. Mit Kühlgerät oder Edelstahl 1.4404: 6 Wochen.'),
				), array(
					'standard' => array('Standard - ready to ship in 4 weeks', 'Standard - versandbereit in 4 Wochen', 0, 'STD', array('default' => 1)),
					'express'  => array('Express - ready to ship in 2 weeks', 'Express - versandbereit in 2 Wochen', 0, 'EXP', array('explain' => array('Not with the cooling unit or stainless steel 1.4404 - both are made to order, 6 weeks.', 'Nicht mit Kühlgerät oder Edelstahl 1.4404 - beides wird auf Bestellung gefertigt, 6 Wochen.'))),
				)),
			)),
		),
		'rules' => array(
			array('question' => 'protection', 'answer' => 'ip66', 'when' => array('any' => array(
				array('material', '==', 's4301'), array('material', '==', 's4404'), array('door', '==', 'gasket'),
			))),
			array('door', 'window', 'protection', '!=', 'ip66'),
			array('climate', 'fan', 'protection', '!=', 'ip66'),
			array('climate', 'cooler', 'width', '!=', 'w600'),
			// The supply voltage only matters with a fan or a cooling unit: the question appears with them,
			// with 230 V chosen and 400 V for the cooling unit only.
			array('question' => 'voltage', 'answer' => null, 'when' => array('any' => array(
				array('climate', '==', 'fan'), array('climate', '==', 'cooler'),
			))),
			array('voltage', 'v400', 'climate', '==', 'cooler'),
			array('question' => 'ul', 'answer' => 'yes', 'when' => array('any' => array(
				array('climate', '==', 'passive'), array('voltage', '==', 'v115'),
			))),
			array('question' => 'delivery', 'answer' => 'express', 'when' => array('all' => array(
				array('climate', '!=', 'cooler'), array('material', '!=', 's4404'),
			))),
		),
		// Quantity breaks: the price table's factor by the number of cabinets ordered (the quantity question,
		// which is the basket's quantity) - 1 to 4 the full price, from 5 6 % off, from 10 12 % off. A
		// one-axis table looked up at the next lower threshold; the price table multiplies by it.
		'quantityFactor' => array(
			'name' => 'Control cabinet - discount by quantity',
			'rows' => 'quantity', 'lookup' => 'nextLower',
			'table' => array(1 => 1, 5 => 0.94, 10 => 0.88),
		),
		// The enclosure in powder-coated steel, per cabinet, by width x height (two lists of answers). Net EUR.
		'matrix' => array(
			'name' => 'Control cabinet price table - width x height',
			'rows' => 'width', 'columns' => 'height', 'lookup' => 'exact', 'priceOn' => 'answers:width',
			'table' => array(
				'w600'  => array('h1800' => 2380, 'h2000' => 2540, 'h2200' => 2760),
				'w800'  => array('h1800' => 2690, 'h2000' => 2870, 'h2200' => 3110),
				'w1000' => array('h1800' => 3040, 'h2000' => 3240, 'h2200' => 3510),
				'w1200' => array('h1800' => 3390, 'h2000' => 3620, 'h2200' => 3920),
			),
		),
		'formulas' => array(
			array('name' => 'Control cabinet - stainless 1.4301, 55 % of the table', 'terms' => array('matrix', '*', 0.55), 'answers' => array('material' => array('s4301'))),
			array('name' => 'Control cabinet - stainless 1.4404, 85 % of the table', 'terms' => array('matrix', '*', 0.85), 'answers' => array('material' => array('s4404'))),
			array('name' => 'Control cabinet - express delivery, 15 % of the table', 'terms' => array('matrix', '*', 0.15), 'answers' => array('delivery' => array('express'))),
		),
	),

	'CBX-DEMO-0022' => array(
		'slug' => 'conveyor',
		'title' => array('Belt conveyor Flyt', 'Gurtförderer Flyt'),
		'description' => array(
			'A belt conveyor module for assembly and packaging lines, built in Linz to your length and belt width. Choose the frame, the belt for your goods, the drive and the working height; add side guides, the emergency stop and the CE documentation for your line. Ready to ship six weeks after your order.',
			'Ein Gurtförderer-Modul für Montage- und Verpackungslinien, in Linz auf Ihre Länge und Gurtbreite gebaut. Wählen Sie das Gestell, den Gurt für Ihr Fördergut, den Antrieb und die Arbeitshöhe; ergänzen Sie Seitenführungen, den Not-Halt und die CE-Dokumentation für Ihre Linie. Versandbereit sechs Wochen nach Ihrer Bestellung.',
		),
		'code' => 'FLYT-{length}x{beltwidth}-{frame}-{belt}-{motor}',
		'pages' => array(
			'size' => array('Size and frame', 'Größe und Gestell', array(
				'length' => array('radiobuttons', 'Conveyor length', 'Förderlänge', array(), array(
					'l2000' => array('2 m', '2 m', 0, '2000'),
					'l3000' => array('3 m', '3 m', 0, '3000', array('default' => 1)),
					'l4000' => array('4 m', '4 m', 0, '4000'),
					'l6000' => array('6 m', '6 m', 0, '6000'),
				)),
				'beltwidth' => array('radiobuttons', 'Belt width', 'Gurtbreite', array(), array(
					'b300' => array('300 mm', '300 mm', 0, '300'),
					'b500' => array('500 mm', '500 mm', 0, '500', array('default' => 1)),
					'b800' => array('800 mm', '800 mm', 0, '800'),
				)),
				'frame' => array('radiobuttons', 'Frame', 'Gestell', array('stack' => 20), array(
					'alu'       => array('Anodised aluminium profile', 'Aluminiumprofil, eloxiert', 0, 'AL', array('default' => 1, 'layer' => 'frame-alu')),
					'stainless' => array('Stainless steel 1.4301, for wash-down', 'Edelstahl 1.4301, für Nassreinigung', 0, 'VA', array('layer' => 'frame-stainless',
						'info' => array('65 % on top of the price table.', '65 % auf den Preis aus der Tabelle.'))),
				)),
			)),
			'drive' => array('Belt and drive', 'Gurt und Antrieb', array(
				'belt' => array('images', 'Belt', 'Gurt', array('stack' => 15), array(
					'pvc'     => array('PVC, black, for general goods', 'PVC, schwarz, für Stückgut', 0, 'PVC', array('default' => 1, 'layer' => 'belt-pvc', 'swatch' => 'swatch-belt-pvc')),
					'pu'      => array('PU, blue, food-grade', 'PU, blau, lebensmitteltauglich', 1240, 'PU', array('layer' => 'belt-pu', 'swatch' => 'swatch-belt-pu', 'explain' => array('Needs the stainless steel frame - for food contact.', 'Braucht das Edelstahlgestell - für Lebensmittelkontakt.'))),
					'modular' => array('Modular plastic belt, POM', 'Modulband aus Kunststoff, POM', 2680, 'MOD', array('layer' => 'belt-modular', 'swatch' => 'swatch-belt-modular')),
				)),
				'motor' => array('radiobuttons', 'Gear motor', 'Getriebemotor', array('stack' => 50), array(
					'm037' => array('0.37 kW', '0,37 kW', 0, '037', array('layer' => 'motor-037', 'explain' => array('Up to 4 m - a 6 m conveyor needs at least 0.75 kW.', 'Bis 4 m - ein 6-m-Förderer braucht mindestens 0,75 kW.'))),
					'm075' => array('0.75 kW', '0,75 kW', 640, '075', array('default' => 1, 'layer' => 'motor-075')),
					'm150' => array('1.5 kW', '1,5 kW', 1380, '150', array('layer' => 'motor-150')),
				)),
				'inverter' => array('checkbox', 'Speed control', 'Drehzahlregelung', array('stack' => 55), array(
					'yes' => array('Frequency inverter, belt speed 5 to 30 m/min', 'Frequenzumrichter, Bandgeschwindigkeit 5 bis 30 m/min', 1150, 'FU', array('layer' => 'inverter-yes', 'explain' => array('From the 0.75 kW motor.', 'Ab dem 0,75-kW-Motor.'))),
				)),
			)),
			'equipment' => array('Height, guides and safety', 'Höhe, Führungen und Sicherheit', array(
				'legs' => array('radiobuttons', 'Working height', 'Arbeitshöhe', array('stack' => 10), array(
					'h700'  => array('700 mm', '700 mm', 0, '700', array('layer' => 'legs-h700')),
					'h900'  => array('900 mm', '900 mm', 0, '900', array('default' => 1, 'layer' => 'legs-h900')),
					'h1100' => array('1,100 mm', '1.100 mm', 180, '1100', array('layer' => 'legs-h1100')),
				)),
				'guides' => array('checkbox', 'Side guides', 'Seitenführungen', array('stack' => 40), array(
					'yes' => array('Adjustable side guides on both sides', 'Verstellbare Seitenführungen auf beiden Seiten', 780, 'SG', array('default' => 1, 'layer' => 'guides-yes')),
				)),
				'estop' => array('checkbox', 'Emergency stop', 'Not-Halt', array('stack' => 60), array(
					'yes' => array('Two emergency-stop buttons on the operator side', 'Zwei Not-Halt-Taster auf der Bedienseite', 460, 'ES', array('default' => 1, 'layer' => 'estop-yes')),
				)),
				'ce' => array('checkbox', 'CE documentation', 'CE-Dokumentation', array(), array(
					'yes' => array('Risk assessment, operating manual and declaration of conformity', 'Risikobeurteilung, Betriebsanleitung und Konformitätserklärung', 950, 'CE', array('explain' => array('Needs the emergency stop - without it the conveyor cannot carry the CE mark.', 'Braucht den Not-Halt - ohne ihn darf der Förderer kein CE-Zeichen tragen.'))),
				)),
				'delivery' => array('radiobuttons', 'Delivery', 'Lieferung', array(
					'description' => array('Lead time from your order.', 'Lieferzeit ab Ihrer Bestellung.'),
				), array(
					'standard' => array('Standard - ready to ship in 6 weeks', 'Standard - versandbereit in 6 Wochen', 0, 'STD', array('default' => 1)),
					'express'  => array('Express - ready to ship in 3 weeks', 'Express - versandbereit in 3 Wochen', 0, 'EXP', array('explain' => array('Not with the stainless steel frame - it is welded to order.', 'Nicht mit dem Edelstahlgestell - es wird auf Bestellung geschweißt.'))),
				)),
			)),
		),
		'rules' => array(
			array('belt', 'pu', 'frame', '==', 'stainless'),
			array('motor', 'm037', 'length', '!=', 'l6000'),
			array('inverter', 'yes', 'motor', '!=', 'm037'),
			array('ce', 'yes', 'estop', '==', 'yes'),
			array('delivery', 'express', 'frame', '!=', 'stainless'),
		),
		// The conveyor with aluminium frame, PVC belt and drive drum, without motor, by length x belt width. Net EUR.
		'matrix' => array(
			'name' => 'Belt conveyor price table - length x belt width',
			'rows' => 'length', 'columns' => 'beltwidth', 'lookup' => 'exact', 'priceOn' => 'answers:length',
			'table' => array(
				'l2000' => array('b300' => 6900,  'b500' => 7800,  'b800' => 9400),
				'l3000' => array('b300' => 8100,  'b500' => 9200,  'b800' => 11100),
				'l4000' => array('b300' => 9300,  'b500' => 10600, 'b800' => 12800),
				'l6000' => array('b300' => 11700, 'b500' => 13400, 'b800' => 16200),
			),
		),
		'formulas' => array(
			array('name' => 'Belt conveyor - stainless frame, 65 % of the table', 'terms' => array('matrix', '*', 0.65), 'answers' => array('frame' => array('stainless'))),
			array('name' => 'Belt conveyor - express delivery, 10 % of the table', 'terms' => array('matrix', '*', 0.10), 'answers' => array('delivery' => array('express'))),
		),
	),

	'CBX-DEMO-0023' => array(
		'slug' => 'service',
		'title' => array('Service contract Vakt', 'Servicevertrag Vakt'),
		'description' => array(
			'A service and maintenance contract for your Fjordholm machines: choose how many machines it covers and how fast our engineer is on site, the term and the maintenance visits per year, and add spare parts on site, remote monitoring and the 24/7 hotline. Prices are per year, net; the longer the term, the lower the annual fee.',
			'Ein Service- und Wartungsvertrag für Ihre Fjordholm-Maschinen: Wählen Sie, wie viele Maschinen er abdeckt und wie schnell unser Techniker vor Ort ist, die Laufzeit und die Wartungsbesuche pro Jahr, und ergänzen Sie Ersatzteile vor Ort, Fernüberwachung und die 24/7-Hotline. Die Preise gelten pro Jahr, netto; je länger die Laufzeit, desto niedriger die Jahresgebühr.',
		),
		'code' => 'VAKT-{machines}-{response}-{term}',
		'pages' => array(
			'scope' => array('Machines and response', 'Maschinen und Reaktionszeit', array(
				'machines' => array('slider', 'Number of machines', 'Anzahl der Maschinen', array(
					'set_min_value' => 'static', 'minval' => 1, 'set_max_value' => 'static', 'maxval' => 20, 'slider_steps' => 1,
					'prefill_on_init' => 1, 'default_value' => '4',
					'description' => array('Priced per machine and year - less per machine from 3, 5, 10 and 20 machines.', 'Preis pro Maschine und Jahr - günstiger pro Maschine ab 3, 5, 10 und 20 Maschinen.'),
				), array()),
				'response' => array('radiobuttons', 'Response time on site', 'Reaktionszeit vor Ort', array('stack' => 20), array(
					'nbd' => array('Next business day', 'Nächster Arbeitstag', 0, 'NBD', array('layer' => 'response-nbd')),
					'r8'  => array('Within 8 hours', 'Innerhalb von 8 Stunden', 0, '8H', array('default' => 1, 'layer' => 'response-r8')),
					'r4'  => array('Within 4 hours', 'Innerhalb von 4 Stunden', 0, '4H', array('layer' => 'response-r4')),
				)),
				'controller' => array('radiobuttons', 'Machine controller', 'Maschinensteuerung', array('stack' => 10), array(
					'connected'  => array('Networked controller, OPC UA', 'Vernetzte Steuerung, OPC UA', 0, 'NET', array('default' => 1, 'layer' => 'controller-connected')),
					'standalone' => array('Stand-alone controller', 'Steuerung ohne Netzwerk', 0, 'SA', array('layer' => 'controller-standalone')),
				)),
			)),
			'services' => array('Term and services', 'Laufzeit und Leistungen', array(
				'term' => array('radiobuttons', 'Contract term', 'Vertragslaufzeit', array('stack' => 30), array(
					't1' => array('1 year', '1 Jahr', 0, '1Y', array('layer' => 'term-1')),
					't3' => array('3 years - 5 % off every year', '3 Jahre - 5 % Nachlass pro Jahr', 0, '3Y', array('default' => 1, 'layer' => 'term-3')),
					't5' => array('5 years - 10 % off every year', '5 Jahre - 10 % Nachlass pro Jahr', 0, '5Y', array('layer' => 'term-5')),
				)),
				'visits' => array('radiobuttons', 'Maintenance visits per year', 'Wartungsbesuche pro Jahr', array('stack' => 40), array(
					'v1' => array('1 visit', '1 Besuch', 0, 'V1', array('default' => 1, 'layer' => 'visits-1')),
					'v2' => array('2 visits', '2 Besuche', 0, 'V2', array('layer' => 'visits-2')),
					'v4' => array('4 visits', '4 Besuche', 0, 'V4', array('layer' => 'visits-4')),
				)),
				'parts' => array('checkbox', 'Spare parts', 'Ersatzteile', array('stack' => 50), array(
					'yes' => array('Wear-parts kit on site, refilled after every use', 'Verschleißteil-Set vor Ort, nach jedem Einsatz aufgefüllt', 0, 'SP', array('layer' => 'parts-yes', 'explain' => array('From a 3-year term - we stock the parts for the contract.', 'Ab 3 Jahren Laufzeit - wir bevorraten die Teile für den Vertrag.'))),
				)),
				'monitoring' => array('checkbox', 'Remote monitoring', 'Fernüberwachung', array('stack' => 60), array(
					'yes' => array('Machine status and alarms watched by our service centre', 'Maschinenstatus und Alarme im Blick unseres Servicezentrums', 0, 'RM', array('layer' => 'monitoring-yes', 'explain' => array('Needs the networked controller.', 'Braucht die vernetzte Steuerung.'))),
				)),
				'hotline' => array('checkbox', 'Hotline', 'Hotline', array('stack' => 70), array(
					'yes' => array('24/7 hotline with a service engineer', '24/7-Hotline mit einem Servicetechniker', 4800, 'HL', array('layer' => 'hotline-yes', 'explain' => array('Only with the 4-hour response.', 'Nur mit der 4-Stunden-Reaktionszeit.'))),
				)),
			)),
		),
		'rules' => array(
			array('parts', 'yes', 'term', '!=', 't1'),
			array('monitoring', 'yes', 'controller', '==', 'connected'),
			array('hotline', 'yes', 'response', '==', 'r4'),
		),
		// Per machine and year, by the number of machines (typed in; the rate from that number on) x response
		// time, multiplied by the number of machines. Net EUR.
		'matrix' => array(
			'name' => 'Service contract price table - machines x response time',
			'rows' => 'machines', 'columns' => 'response', 'lookup' => 'nextLower', 'priceOn' => 'question:machines', 'quantityQuestion' => 'machines',
			'table' => array(
				1  => array('nbd' => 3400, 'r8' => 4600, 'r4' => 6400),
				3  => array('nbd' => 3100, 'r8' => 4200, 'r4' => 5800),
				5  => array('nbd' => 2800, 'r8' => 3800, 'r4' => 5300),
				10 => array('nbd' => 2500, 'r8' => 3400, 'r4' => 4700),
				20 => array('nbd' => 2200, 'r8' => 3000, 'r4' => 4200),
			),
		),
		'formulas' => array(
			array('name' => 'Service contract - 3 years, 5 % off', 'terms' => array('matrix', '*', -0.05), 'answers' => array('term' => array('t3'))),
			array('name' => 'Service contract - 5 years, 10 % off', 'terms' => array('matrix', '*', -0.10), 'answers' => array('term' => array('t5'))),
			array('name' => 'Service contract - 2 visits, per machine', 'terms' => array('q:machines', '*', 420), 'answers' => array('visits' => array('v2'))),
			array('name' => 'Service contract - 4 visits, per machine', 'terms' => array('q:machines', '*', 1180), 'answers' => array('visits' => array('v4'))),
			array('name' => 'Service contract - spare parts, per machine', 'terms' => array('q:machines', '*', 760), 'answers' => array('parts' => array('yes'))),
			array('name' => 'Service contract - remote monitoring, per machine', 'terms' => array('q:machines', '*', 390), 'answers' => array('monitoring' => array('yes'))),
		),
	),
);

/**
 * The control cabinet's materials list (CBX-DEMO-0021): the enclosure by width, height and material, the
 * mounting plate by size, what the door, the protection class, the climate control and the cable entry
 * add, the plinth by width, rails, ducts and the routine test - complete for every configuration.
 * Parts are found by number, the kit by name, so a second run adds nothing.
 *
 * @param int     $productId
 * @param int[]   $q  question ids by internal name
 * @param array[] $a  answer ids by question and answer internal name
 */
$cabinetMaterials = function($productId, array $q, array $a) {

	$db = KenedoPlatform::getDb();

	$create = function($entity, array $fields) {
		return ConfigboxEntityApiHelper::create($entity, $fields);
	};

	$partIds = array();

	$part = function($number, $title, $unit, $packSize, $weight, $cost) use (&$partIds, $create) {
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

	$is = function($question, $answer) use ($q, $a) {
		return array('question' => $q[$question], 'operator' => '==', 'value' => $a[$question][$answer]);
	};

	$when = function() {
		return array('all' => func_get_args());
	};

	$row = function(array $fields) use ($create, $productId) {
		$r = $create('materials-row', array_merge(array('product_id' => $productId, 'kind' => 'part', 'quantity' => 1), $fields));
		return (int) $r['id'];
	};

	// The parts. Costs are what Fjordholm pays (net EUR); weights in kg.
	$materials = array('ST' => array('sheet steel, RAL 7035', 1.0), 'V2A' => array('stainless 1.4301', 1.55), 'V4A' => array('stainless 1.4404', 1.85));

	foreach (array(600, 800, 1000, 1200) as $w) {
		foreach (array(1800, 2000, 2200) as $h) {
			$area = $w * $h / 1000000;
			foreach ($materials as $code => $material) {
				$part("ENC-$w-$h-$code", "Enclosure $w x $h x 400, $material[0]", 'pc', null, round(42 * $area + 18, 1), round((380 + 260 * $area) * $material[1], 2));
			}
			$part("MP-$w-$h-MG", "Mounting plate for $w x $h, galvanised steel 3 mm", 'pc', null, round(22 * $area, 1), round(48 + 30 * $area, 2));
			$part("MP-$w-$h-MA", "Mounting plate for $w x $h, aluminium 4 mm", 'pc', null, round(9 * $area, 1), round(110 + 60 * $area, 2));
		}
		$part("VW-$w", "Viewing window insert, door $w", 'pc', null, round(2 + $w / 400, 1), round(140 + $w / 10, 2));
		$part("PL-100-$w", "Plinth 100 mm for width $w, with covers", 'pc', null, round(6 + $w / 150, 1), round(90 + $w / 20, 2));
		$part("DIN-TS35-$w", "DIN rail TS 35, cut to $w", 'pc', null, round($w / 2000, 2), round($w / 250, 2));
	}

	foreach (array('IP54', 'IP55', 'IP66') as $ip) {
		$part("SEAL-$ip", "Sealing set $ip (roof, gland plate, door)", 'pc', null, 0.4, array('IP54' => 6.5, 'IP55' => 11.0, 'IP66' => 34.0)[$ip]);
	}

	$part('DLK-4P', 'Door kit: double-lip gasket and 4-point lock', 'pc', null, 2.1, 86.00);
	$part('FAN-55-230', 'Filter fan 55 m³/h, 230 V', 'pc', null, 1.4, 64.00);
	$part('FAN-55-115', 'Filter fan 55 m³/h, 115 V 60 Hz', 'pc', null, 1.4, 69.00);
	$part('FLT-OUT-55', 'Outlet filter for the 55 m³/h fan', 'pc', null, 0.5, 18.00);
	$part('CU-1000-230', 'Cooling unit 1000 W, side mounting, 230 V', 'pc', null, 38, 1190.00);
	$part('CU-1000-400', 'Cooling unit 1000 W, side mounting, 400 V 3~', 'pc', null, 39, 1260.00);
	$part('CU-1000-115', 'Cooling unit 1000 W, side mounting, 115 V 60 Hz', 'pc', null, 38, 1240.00);
	$part('GP-BLANK', 'Gland plate, blank', 'pc', null, 1.8, 14.00);
	$part('GP-DRILL-12', 'Gland plate, drilled for 12 glands', 'pc', null, 1.6, 22.00);
	$part('KEF-SPLIT-10', 'Split cable entry frame, 10 modules', 'pc', null, 2.4, 96.00);
	$part('KEF-GROM-SET', 'Grommet set for the split frame', 'pc', null, 0.6, 38.00);
	$part('LED-LT-600', 'LED enclosure light with door switch', 'pc', null, 0.3, 32.00);
	$part('WD-60x80', 'Wire duct 60 x 80, 2 m', 'pc', 10, 0.9, 7.40);
	$part('EARTH-KIT', 'Earthing set: door, side panels, plate', 'pc', null, 0.3, 9.50);
	$part('DOC-TEST', 'Routine test and CE declaration (service)', 'pc', null, null, 45.00);
	$part('UL-508A', 'UL 508A listing, label and report (service)', 'pc', null, null, 620.00);

	// The gland set, a kit: twelve glands with their locknuts.
	$db->setPreparedQuery("SELECT `id` FROM `#__configbox_bom_kits` WHERE `name` = :name", array('name' => 'Cable gland set, 12 x M20 to M32'));
	$kitId = (int) $db->loadResult();

	if (!$kitId) {
		$created = $create('materials-kit', array('name' => 'Cable gland set, 12 x M20 to M32', 'note' => 'Four each of M20, M25 and M32, polyamide, with locknuts'));
		$kitId = (int) $created['id'];
		foreach (array('20' => 0.9, '25' => 1.2, '32' => 1.8) as $size => $cost) {
			$create('materials-kit-item', array('kit_id' => $kitId, 'part_id' => $part("GL-M$size", "Cable gland M$size, polyamide", 'pc', 50, 0.02, $cost), 'quantity' => 4));
			$create('materials-kit-item', array('kit_id' => $kitId, 'part_id' => $part("LN-M$size", "Locknut M$size", 'pc', 100, 0.01, $cost / 4), 'quantity' => 4));
		}
	}

	// The rows.
	$row(array('kind' => 'pattern', 'part_number_pattern' => 'ENC-{width}-{height}-{material}', 'note' => 'The enclosure with its door, by size and material'));
	$row(array('kind' => 'pattern', 'part_number_pattern' => 'MP-{width}-{height}-{plate}', 'note' => 'Mounting plate'));
	$row(array('kind' => 'pattern', 'part_number_pattern' => 'SEAL-{protection}', 'note' => 'Seals for the protection class'));

	// Door and climate control are groups that promise exactly one row: every answer is named, so the
	// materials check has no "no row mentions Solid door / No ventilation" to report, and a door or a
	// climate option added later without its parts breaks the promise instead of slipping through.
	$doorGroup = $create('materials-group', array('product_id' => $productId, 'title' => 'Door', 'expect' => 'exactly_one'));
	$row(array('group_id' => (int) $doorGroup['id'], 'part_id' => $partIds['DLK-4P'], 'quantity' => 0, 'rules' => $when($is('door', 'solid')), 'note' => 'The enclosure\'s own door - a zero-quantity row keeps the promise of exactly one honest'));
	$row(array('group_id' => (int) $doorGroup['id'], 'part_id' => $partIds['DLK-4P'], 'rules' => $when($is('door', 'gasket'))));
	$row(array('group_id' => (int) $doorGroup['id'], 'kind' => 'pattern', 'part_number_pattern' => 'VW-{width}', 'rules' => $when($is('door', 'window'))));

	$climateGroup = $create('materials-group', array('product_id' => $productId, 'title' => 'Climate control', 'expect' => 'exactly_one'));
	$row(array('group_id' => (int) $climateGroup['id'], 'part_id' => $partIds['FLT-OUT-55'], 'quantity' => 0, 'rules' => $when($is('climate', 'passive')), 'note' => 'No ventilation - a zero-quantity row keeps the promise of exactly one honest'));
	$row(array('group_id' => (int) $climateGroup['id'], 'kind' => 'pattern', 'part_number_pattern' => 'FAN-55-{voltage}', 'rules' => $when($is('climate', 'fan'))));
	$row(array('group_id' => (int) $climateGroup['id'], 'kind' => 'pattern', 'part_number_pattern' => 'CU-1000-{voltage}', 'rules' => $when($is('climate', 'cooler'))));
	$row(array('part_id' => $partIds['FLT-OUT-55'], 'rules' => $when($is('climate', 'fan'))));

	$group = $create('materials-group', array('product_id' => $productId, 'title' => 'Cable entry', 'expect' => 'exactly_one'));
	$row(array('group_id' => (int) $group['id'], 'part_id' => $partIds['GP-BLANK'], 'rules' => $when($is('entry', 'blank'))));
	$row(array('group_id' => (int) $group['id'], 'part_id' => $partIds['GP-DRILL-12'], 'rules' => $when($is('entry', 'glands'))));
	$row(array('group_id' => (int) $group['id'], 'part_id' => $partIds['KEF-SPLIT-10'], 'rules' => $when($is('entry', 'frame'))));
	$row(array('kind' => 'kit', 'kit_id' => $kitId, 'rules' => $when($is('entry', 'glands'))));
	$row(array('part_id' => $partIds['KEF-GROM-SET'], 'rules' => $when($is('entry', 'frame'))));

	$row(array('kind' => 'pattern', 'part_number_pattern' => 'PL-100-{width}', 'rules' => $when($is('plinth', 'yes'))));
	$row(array('part_id' => $partIds['LED-LT-600'], 'rules' => $when($is('light', 'yes'))));
	$row(array('kind' => 'pattern', 'part_number_pattern' => 'DIN-TS35-{width}', 'quantity' => 3, 'note' => 'Three rails on the plate'));
	$row(array('part_id' => $partIds['WD-60x80'], 'quantity' => 4, 'rounding' => 'pack', 'note' => 'Four ducts, sold by the ten'));
	$row(array('part_id' => $partIds['EARTH-KIT']));
	$row(array('part_id' => $partIds['DOC-TEST']));
	$row(array('part_id' => $partIds['UL-508A'], 'rules' => $when($is('ul', 'yes'))));

	ConfigboxEntityApiHelper::update('product', $productId, array('bom_status' => 'active'));

	// Four reference configurations - between them every row applies at least once, so the materials
	// check reports no dead row: the standard cabinet, the food-plant one, a small one with a window
	// door, a filter fan and the split entry frame, and the North American one with UL 508A.
	$select = function(array $picks) use ($q, $a) {
		$out = array();
		foreach ($picks as $question => $answer) {
			// An answer's key, or what is typed into a question without answers (the quantity).
			$out[(string) $q[$question]] = isset($a[$question][$answer]) ? $a[$question][$answer] : (string) $answer;
		}
		return $out;
	};

	$create('materials-reference', array('product_id' => $productId, 'title' => '800 x 2000, RAL 7035, IP54, no ventilation, plinth', 'selections' => $select(array(
		'width' => 'w800', 'height' => 'h2000', 'material' => 'steel', 'door' => 'solid', 'protection' => 'ip54', 'climate' => 'passive',
		'entry' => 'blank', 'plinth' => 'yes', 'plate' => 'galv', 'quantity' => '1', 'delivery' => 'standard',
	))));
	$create('materials-reference', array('product_id' => $productId, 'title' => '1000 x 2200, stainless 1.4301, IP66, cooling unit 400 V, glands, light', 'selections' => $select(array(
		'width' => 'w1000', 'height' => 'h2200', 'material' => 's4301', 'door' => 'gasket', 'protection' => 'ip66', 'climate' => 'cooler', 'voltage' => 'v400',
		'entry' => 'glands', 'plinth' => 'yes', 'plate' => 'alu', 'light' => 'yes', 'quantity' => '10', 'delivery' => 'standard',
	))));
	$create('materials-reference', array('product_id' => $productId, 'title' => '600 x 1800, RAL 7035, window door, IP55, filter fan 230 V, split entry frame', 'selections' => $select(array(
		'width' => 'w600', 'height' => 'h1800', 'material' => 'steel', 'door' => 'window', 'protection' => 'ip55', 'climate' => 'fan', 'voltage' => 'v230',
		'entry' => 'frame', 'plate' => 'galv', 'quantity' => '1', 'delivery' => 'express',
	))));
	$create('materials-reference', array('product_id' => $productId, 'title' => '1200 x 2200, stainless 1.4404, IP66, cooling unit 115 V, UL 508A', 'selections' => $select(array(
		'width' => 'w1200', 'height' => 'h2200', 'material' => 's4404', 'door' => 'solid', 'protection' => 'ip66', 'climate' => 'cooler', 'voltage' => 'v115',
		'entry' => 'glands', 'plinth' => 'yes', 'plate' => 'galv', 'ul' => 'yes', 'quantity' => '2', 'delivery' => 'standard',
	))));

	ConfigboxBomHelper::runReferencesOfProduct($productId);
};

return function(array $ctx) use ($showcase, $imageDir, $cabinetMaterials) {

	$db = KenedoPlatform::getDb();
	$t = $ctx['texts'];
	$sku = (string) $ctx['entry']['sku'];

	if (!isset($showcase[$sku])) {
		throw new Exception('The showcase has no product '.$sku.'.');
	}

	$spec = $showcase[$sku];
	$slug = $spec['slug'];
	$prefix = strtolower($sku);
	$dataDir = rtrim(KenedoPlatform::p()->getDirDataStore(), '/').'/public';

	$create = function($entity, array $fields) {
		$created = ConfigboxEntityApiHelper::create($entity, $fields);
		return (int) $created['id'];
	};

	// Copies a picture of sampledata/images/<slug>/ into a folder of the data store; returns the file name
	// the record stores. Unique per product, so the products never share (or overwrite) a file.
	$copy = function($name, $folder) use ($imageDir, $slug, $dataDir, $prefix) {

		$source = $imageDir.'/'.$slug.'/'.$name.'.png';

		if (!is_file($source)) {
			throw new Exception('The picture '.$slug.'/'.$name.'.png is missing from sampledata/images.');
		}

		$directory = $dataDir.'/'.$folder;

		if (!is_dir($directory) && !mkdir($directory, 0755, true)) {
			throw new Exception('Cannot make the folder '.$directory.'.');
		}

		$fileName = $prefix.'-'.$name.'.png';

		if (!copy($source, $directory.'/'.$fileName)) {
			throw new Exception('Cannot copy '.$slug.'/'.$name.'.png to '.$directory.'.');
		}

		return $fileName;
	};

	$setColumn = function($table, $column, $value, $id) use ($db) {
		$db->setPreparedQuery("UPDATE `".$table."` SET `".$column."` = :value WHERE `id` = :id", array('value' => $value, 'id' => (int) $id));
		$db->query();
	};

	// ---------------------------------------------------------------------------------------------
	// The product, its pages, questions and answers
	// ---------------------------------------------------------------------------------------------

	// The address segments, spelled out: left to itself the slug drops every umlaut's letter ("strm").
	$slugOf = function($text) {
		$text = strtr(mb_strtolower($text, 'UTF-8'), array('ä' => 'ae', 'ö' => 'oe', 'ü' => 'ue', 'ß' => 'ss', 'é' => 'e', 'è' => 'e', 'å' => 'a', 'ø' => 'o'));
		return trim(preg_replace('/[^a-z0-9]+/', '-', $text), '-');
	};

	$productId = $create('product', array_merge(
		$t('title', $spec['title'][0], $spec['title'][1]),
		$t('label', $slugOf($spec['title'][0]), $slugOf($spec['title'][1])),
		$t('description', $spec['description'][0], $spec['description'][1]),
		array('sku' => $sku, 'baseprice' => 0, 'taxclass_id' => $ctx['taxClassId'], 'published' => 1, 'visualization_type' => 'composite')
	));

	$setColumn('#__configbox_products', 'visualization_base_image', $copy('base', 'vis_product_images'), $productId);

	$questionIds = array();
	$answerIds = array();

	foreach ($spec['pages'] as $page) {

		$pageId = $create('page', array_merge($t('title', $page[0], $page[1]), $t('label', $slugOf($page[0]), $slugOf($page[1])), array('product_id' => $productId, 'published' => 1)));

		foreach ($page[2] as $internal => $question) {

			list($type, $en, $de, $extra, $answers) = $question;

			$stack = isset($extra['stack']) ? (int) $extra['stack'] : 1;
			unset($extra['stack']);

			$fields = array_merge($t('title', $en, $de), array('page_id' => $pageId, 'question_type' => $type, 'internal_name' => $internal, 'published' => 1));

			if (isset($extra['description'])) {
				$fields = array_merge($fields, $t('description', $extra['description'][0], $extra['description'][1]), array('desc_display_method' => 1));
				unset($extra['description']);
			}

			if ($type !== 'checkbox') {
				$fields['required'] = 1;
			}

			$questionIds[$internal] = $create('question', array_merge($fields, $extra));

			foreach ($answers as $key => $answer) {

				$more = isset($answer[4]) ? $answer[4] : array();

				$fields = array_merge($t('title', $answer[0], $answer[1]), array(
					'question_id' => $questionIds[$internal], 'internal_name' => $key, 'published' => 1, 'sku' => $answer[3],
					'visualization_stacking' => $stack,
				));

				if (!empty($answer[2])) {
					$fields['price'] = $answer[2];
				}

				if (!empty($more['default'])) {
					$fields['default'] = 1;
				}

				// An answer a rule can rule out stays visible, greyed out, and says why.
				if (isset($more['explain'])) {
					$fields = array_merge($fields, $t('description', $more['explain'][0], $more['explain'][1]), array('desc_display_method' => 'tooltip', 'display_while_disabled' => 'grey_out'));
				}
				elseif (isset($more['info'])) {
					$fields = array_merge($fields, $t('description', $more['info'][0], $more['info'][1]), array('desc_display_method' => 'tooltip'));
				}

				$answerId = $create('answer', $fields);
				$answerIds[$internal][$key] = $answerId;

				if (isset($more['layer'])) {
					$setColumn('#__configbox_answers', 'visualization_image', $copy($more['layer'], 'vis_answer_images'), $answerId);
				}

				if (isset($more['swatch'])) {
					$setColumn('#__configbox_answers', 'option_picker_image', $copy($more['swatch'], 'answer_picker_images'), $answerId);
				}
			}
		}
	}

	// ---------------------------------------------------------------------------------------------
	// Rules: the answer applies only while the condition holds
	// ---------------------------------------------------------------------------------------------

	// A condition in the rule authoring vocabulary: [question, operator, value] or a group of them. A key of
	// the other question's answers stands for that answer; a number for what is typed in.
	$condition = function(array $when) use (&$condition, $questionIds, $answerIds) {
		foreach (array('any', 'all') as $group) {
			if (isset($when[$group])) {
				return array($group => array_map($condition, $when[$group]));
			}
		}
		list($onQuestion, $operator, $value) = $when;
		$compare = is_string($value) ? $answerIds[$onQuestion][$value] : $value;
		return array('question' => $questionIds[$onQuestion], 'operator' => $operator, 'value' => $compare);
	};

	foreach ($spec['rules'] as $rule) {

		if (!isset($rule['when'])) {
			$rule = array('question' => $rule[0], 'answer' => $rule[1], 'when' => array($rule[2], $rule[3], $rule[4]));
		}

		$rules = $condition($rule['when']);

		if (!isset($rules['any']) && !isset($rules['all'])) {
			$rules = array('all' => array($rules));
		}

		if ($rule['answer'] === null) {
			// The whole question applies only while the condition holds. When it appears, its default
			// answer is picked (behavior_on_activation) - with the store's default of "none" a question
			// a rule reveals shows up with nothing chosen, as a configuration at the start never does.
			ConfigboxEntityApiHelper::update('question', $questionIds[$rule['question']], array('rules' => $rules, 'behavior_on_activation' => 'select_default'));
		}
		else {
			ConfigboxEntityApiHelper::update('answer', $answerIds[$rule['question']][$rule['answer']], array('rules' => $rules));
		}
	}

	// ---------------------------------------------------------------------------------------------
	// The price table
	// ---------------------------------------------------------------------------------------------

	$matrix = $spec['matrix'];

	// A one-axis table by a typed number (quantity breaks): the factor the price table is multiplied by.
	$factorCalcId = 0;
	if (isset($spec['quantityFactor'])) {
		$factor = $spec['quantityFactor'];
		$created = ConfigboxEntityApiHelper::create('calculation', array('product_id' => $productId, 'name' => $factor['name'], 'type' => 'matrix'));
		$factorCalcId = (int) $created['id'];
		$factorCells = array();
		foreach ($factor['table'] as $threshold => $value) {
			$factorCells[] = array('row' => (int) $threshold, 'value' => $value);
		}
		ConfigboxCalculationAuthoringHelper::write($factorCalcId, array('matrix' => array(
			'rows' => array('question' => $questionIds[$factor['rows']]),
			'columns' => null,
			'lookup' => $factor['lookup'],
			'cells' => $factorCells,
		)));
	}

	$calc = ConfigboxEntityApiHelper::create('calculation', array('product_id' => $productId, 'name' => $matrix['name'], 'type' => 'matrix'));
	$calcId = (int) $calc['id'];

	// A coordinate is an answer id on an axis of answers, the threshold itself on a typed one.
	$coordinate = function($axis, $key) use ($answerIds) {
		return isset($answerIds[$axis][$key]) ? $answerIds[$axis][$key] : (int) $key;
	};

	$cells = array();

	foreach ($matrix['table'] as $rowKey => $columns) {
		foreach ($columns as $columnKey => $price) {
			$cells[] = array('row' => $coordinate($matrix['rows'], $rowKey), 'column' => $coordinate($matrix['columns'], $columnKey), 'value' => $price);
		}
	}

	$body = array(
		'rows' => array('question' => $questionIds[$matrix['rows']]),
		'columns' => array('question' => $questionIds[$matrix['columns']]),
		'lookup' => $matrix['lookup'],
		'cells' => $cells,
	);

	// Priced per unit: the looked-up value times what is typed into that question.
	if (isset($matrix['quantityQuestion'])) {
		$body['quantityQuestion'] = $questionIds[$matrix['quantityQuestion']];
	}

	// Quantity breaks: the looked-up price times the factor for the number ordered.
	if ($factorCalcId) {
		$body['multiplierCalculation'] = $factorCalcId;
	}

	ConfigboxCalculationAuthoringHelper::write($calcId, array('matrix' => $body));

	// Where the price lands: on the typed question, or on every answer of the question that has them.
	list($priceOnKind, $priceOnQuestion) = explode(':', $matrix['priceOn']);

	if ($priceOnKind === 'question') {
		ConfigboxEntityApiHelper::update('question', $questionIds[$priceOnQuestion], array('calcmodel' => $calcId));
	}
	else {
		foreach ($answerIds[$priceOnQuestion] as $answerId) {
			// price_calculated switches the answer from its static price to the calculation.
			ConfigboxEntityApiHelper::update('answer', $answerId, array('price_calculated' => 1, 'calcmodel' => $calcId));
		}
	}

	// ---------------------------------------------------------------------------------------------
	// Formulas: answers priced from the price table or from a typed-in figure
	// ---------------------------------------------------------------------------------------------

	$formulas = isset($spec['formulas']) ? $spec['formulas'] : array();

	foreach ($formulas as $formula) {

		$terms = array();

		foreach ($formula['terms'] as $term) {
			if ($term === 'matrix') {
				$terms[] = array('calculation' => $calcId);
			}
			elseif (is_string($term) && strpos($term, 'q:') === 0) {
				$terms[] = array('question' => $questionIds[substr($term, 2)], 'field' => 'selected');
			}
			elseif (in_array($term, ConfigboxCalculationAuthoringHelper::getOperators(), true)) {
				$terms[] = array('operator' => $term);
			}
			else {
				$terms[] = array('number' => $term);
			}
		}

		$created = ConfigboxEntityApiHelper::create('calculation', array('product_id' => $productId, 'name' => $formula['name'], 'type' => 'formula'));
		ConfigboxCalculationAuthoringHelper::write((int) $created['id'], array('formula' => array('terms' => $terms)));

		foreach ($formula['answers'] as $question => $keys) {
			foreach ($keys as $key) {
				ConfigboxEntityApiHelper::update('answer', $answerIds[$question][$key], array('price_calculated' => 1, 'calcmodel' => (int) $created['id']));
			}
		}
	}

	ConfigboxEntityApiHelper::update('product', $productId, array('configuration_code_pattern' => $spec['code']));

	if ($sku === 'CBX-DEMO-0021') {
		$cabinetMaterials($productId, $questionIds, $answerIds);
	}

	return $productId;
};
