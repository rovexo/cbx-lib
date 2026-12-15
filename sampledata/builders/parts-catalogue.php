<?php
defined('CB_VALID_ENTRY') or die();

/**
 * Sample data builder: the parts catalogue the demo Workbench's materials list is made of - 22 parts,
 * the "Drawer set" kit and a CSV part source with its file.
 *
 * It runs BEFORE the catalogue. A product-transfer package carries a product's materials list, but
 * not the parts and kits the rows point at: those are references, found on the importing site by
 * part number and kit name. So they have to be there first. (The three products with a materials
 * list of their own - CBX-DEMO-0003 to -0005 - make their parts in their product builder.)
 *
 * Parts are found by number, the kit by name, the source by title; what is there is left alone.
 *
 * @param array $ctx See ConfigboxSampleDataHelper::runBuilder()
 */
return function(array $ctx) {

	$db = KenedoPlatform::getDb();

	// number, title, unit, pack size, weight, unit cost
	$partDefs = array(
		array('LF-M10',        'Levelling foot M10',               'pc', null, 0.12,  0.85),
		array('DRW-500',       'Drawer body 500',                  'pc', null, 2.4,   18.50),
		array('RUN-450',       'Runner pair 450',                  'pc', null, 0.8,   6.20),
		array('HDL-ST',        'Handle, steel',                    'pc', 10,   0.15,  1.40),
		array('LOCK-BAR',      'Central lock bar',                 'pc', null, 0.9,   9.90),
		array('SCR-4x16',      'Screw 4 x 16',                     'pc', 100,  0.002, 0.03),
		array('PROF-ST-40',    'Steel profile 40x40',              'm',  null, 3.2,   7.80),
		array('PROF-AL-40',    'Aluminium profile 40x40',          'm',  null, 1.1,   9.40),
		array('WT-BEECH',      'Worktop, oiled beech',             'pc', null, 28,    96.00),
		array('WT-RAL9005',    'Worktop, powder-coated RAL 9005',  'pc', null, 31,    88.00),
		array('WT-INOX',       'Worktop, stainless steel',         'pc', null, 36,    142.00),
		array('EDGE-BEECH',    'Edge strip, beech',                'm',  null, 0.05,  1.10),
		array('EDGE-ST-BE',    'Edge profile, steel frame, beech', 'pc', null, 0.3,   4.20),
		array('EDGE-ST-RAL',   'Edge profile, steel frame, RAL',   'pc', null, 0.3,   4.20),
		array('EDGE-AL-BE',    'Edge profile, alu frame, beech',   'pc', null, 0.2,   4.90),
		array('EDGE-AL-RAL',   'Edge profile, alu frame, RAL',     'pc', null, 0.2,   4.90),
		array('BRACE-ST-1200', 'Cross brace, steel, 1200',         'pc', null, 1.6,   11.00),
		array('BRACE-ST-1400', 'Cross brace, steel, 1400',         'pc', null, 1.9,   12.50),
		array('BRACE-ST-1800', 'Cross brace, steel, 1800',         'pc', null, 2.4,   14.50),
		array('BRACE-AL-1200', 'Cross brace, alu, 1200',           'pc', null, 0.7,   14.00),
		array('BRACE-AL-1400', 'Cross brace, alu, 1400',           'pc', null, 0.8,   15.50),
		array('BRACE-AL-1800', 'Cross brace, alu, 1800',           'pc', null, 1.0,   17.50),
	);

	$kitItems = array(array('DRW-500', 1), array('RUN-450', 1), array('HDL-ST', 1), array('SCR-4x16', 8));

	$parts = KenedoModel::getModel('ConfigboxModelParts');
	$partIds = array();
	$missing = array();

	foreach ($partDefs as $def) {

		$existing = $parts->getRecordByPartNumber($def[0]);

		if ($existing) {
			$partIds[$def[0]] = (int) $existing->id;
			$ctx['count']('unchanged');
		}
		else {
			$missing[] = $def;
		}
	}

	$db->setQuery("SELECT `id` FROM `#__configbox_part_sources` WHERE `title` = 'ERP item master (CSV)'");
	$hasSource = (bool) $db->loadResult();

	$db->setQuery("SELECT `id` FROM `#__configbox_bom_kits` WHERE `name` = 'Drawer set'");
	$hasKit = (bool) $db->loadResult();

	$ctx['count']($hasSource ? 'unchanged' : 'created', $hasSource ? '' : 'part source "ERP item master (CSV)"');
	$ctx['count']($hasKit ? 'unchanged' : 'created', $hasKit ? '' : 'kit "Drawer set"');

	if ($missing) {
		$ctx['count']('created', count($missing).' parts', count($missing));
	}

	if ($ctx['dryRun'] || (!$missing && $hasSource && $hasKit)) {
		return;
	}

	// The CSV the part source reads - a file, so it is written outside the transaction.
	if (!$hasSource) {

		$importsDir = rtrim(KenedoPlatform::p()->getDirDataStore(), '/').'/imports';

		if (!is_dir($importsDir)) {
			mkdir($importsDir, 0755, true);
		}

		$csv = "Artikelnummer;Bezeichnung;Einheit;VPE;Gewicht;Aktiv\r\n";

		foreach ($partDefs as $def) {
			$csv .= $def[0].';'.$def[1].';'.($def[2] === 'pc' ? 'Stk' : $def[2]).';'.($def[3] === null ? '' : $def[3]).';'.str_replace('.', ',', (string) $def[4]).";1\r\n";
		}

		file_put_contents($importsDir.'/erp-artikel.csv', mb_convert_encoding($csv, 'Windows-1252', 'UTF-8'));
	}

	$db->startTransaction();

	try {

		foreach ($missing as $def) {
			$created = ConfigboxEntityApiHelper::create('part', array(
				'part_number' => $def[0], 'title' => $def[1], 'unit' => $def[2], 'pack_size' => $def[3], 'weight' => $def[4], 'unit_cost' => $def[5], 'status' => 'active',
			));
			$partIds[$def[0]] = (int) $created['id'];
		}

		if (!$hasSource) {
			ConfigboxEntityApiHelper::create('part-source', array(
				'title' => 'ERP item master (CSV)', 'source_key' => 'csv',
				'ssetting_csv_path' => 'imports/erp-artikel.csv',
				'ssetting_csv_col_part_number' => 'Artikelnummer', 'ssetting_csv_col_title' => 'Bezeichnung', 'ssetting_csv_col_unit' => 'Einheit',
				'ssetting_csv_col_pack_size' => 'VPE', 'ssetting_csv_col_weight' => 'Gewicht', 'ssetting_csv_col_active' => 'Aktiv', 'ssetting_csv_page_size' => '50',
			));
		}

		if (!$hasKit) {

			$created = ConfigboxEntityApiHelper::create('materials-kit', array('name' => 'Drawer set', 'note' => 'Body, runners, handle and screws for one drawer'));

			foreach ($kitItems as $item) {
				ConfigboxEntityApiHelper::create('materials-kit-item', array('kit_id' => (int) $created['id'], 'part_id' => $partIds[$item[0]], 'quantity' => $item[1]));
			}
		}

		$db->commitTransaction();
	}
	catch (Throwable $e) {
		$db->rollbackTransaction();
		throw $e;
	}
};
