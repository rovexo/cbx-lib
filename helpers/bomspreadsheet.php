<?php
defined('CB_VALID_ENTRY') or die();

/**
 * The spreadsheet round trip of a product's materials list: export the rows and every grid cell as
 * CSV with readable references, edit in a spreadsheet, import the file as a DIFF and apply a delta.
 *
 * WHY A DELTA AND NEVER "DELETE AND REPLACE". SAP's variant-table upload replaces the table and is
 * resented for it: one column typed wrong takes forty good rows with it. Here the import names each
 * change - row 12: quantity 4 -> 6; the cell Oak / Steel: PRF-ST-40 -> PRF-ST-45; a new row - and
 * applies exactly those, leaving everything the file does not mention alone. Rows never go through
 * the import; they go through the form.
 *
 * WHAT TRAVELS. One line per row with its fields, and for a "chosen by answer" row one line PER
 * CELL - the undecided cells too, with an empty part number, because a grid with forty part numbers
 * is filled in a spreadsheet or not at all. References are readable: part numbers, group titles,
 * kit names, question and answer internal names. Never ids, except the row's own, which is what a
 * line is matched on (a line without one is a new row). A rule travels as its words, read-only:
 * conditions are written in the editor.
 *
 * @see ConfigboxBomHelper for the list itself
 */
class ConfigboxBomSpreadsheetHelper {

	/** The value in a cell's part column that means "this combination needs no part". */
	const NO_PART = 'none';

	const COLUMNS = array(
		'row_id', 'group', 'kind', 'part_number', 'pattern', 'kit', 'settings', 'row_question', 'column_question',
		'row_answer', 'column_answer', 'quantity', 'measure', 'cut_pieces', 'cut_length', 'cut_width',
		'cut_unit', 'scrap_percent', 'rounding', 'valid_from', 'valid_to', 'finished_item', 'active', 'note', 'when',
	);

	/** The row fields the import compares and writes, CSV column => record property. */
	const ROW_FIELDS = array(
		'quantity' => 'quantity', 'measure' => 'measure', 'cut_pieces' => 'cut_pieces', 'cut_length' => 'cut_length',
		'cut_width' => 'cut_width', 'cut_unit' => 'cut_unit', 'scrap_percent' => 'scrap_percent', 'rounding' => 'rounding',
		'valid_from' => 'valid_from', 'valid_to' => 'valid_to', 'finished_item' => 'is_finished_item', 'active' => 'published',
		'note' => 'note',
	);

	// ---------------------------------------------------------------------------------------------
	// Export
	// ---------------------------------------------------------------------------------------------

	/**
	 * @param int $productId
	 * @return string CSV, UTF-8 with a byte-order mark, semicolons, CRLF
	 */
	public static function export($productId) {

		$lines = array(self::COLUMNS);

		foreach (self::exportRows((int) $productId) as $line) {
			$lines[] = $line;
		}

		$out = "\xEF\xBB\xBF";

		foreach ($lines as $cells) {
			$out .= implode(';', array_map(array('ConfigboxBomSpreadsheetHelper', 'csvCell'), $cells))."\r\n";
		}

		return $out;

	}

	/**
	 * @param int $productId
	 * @return array[] one array per CSV line, in COLUMNS order
	 */
	public static function exportRows($productId) {

		$rowModel = KenedoModel::getModel('ConfigboxModelBomItems');
		$rows = $rowModel->getRecords(array('bomitems.product_id' => $productId), array(), array('propertyName' => 'ordering', 'direction' => 'ASC'));
		$out = array();

		foreach ($rows as $row) {

			$base = array_fill_keys(self::COLUMNS, '');
			$base['row_id'] = (int) $row->id;
			$base['group'] = !empty($row->group_id) ? (string) $row->group_title : '';
			$base['kind'] = (string) $row->kind;
			$base['part_number'] = ($row->kind === ConfigboxModelBomItems::KIND_PART) ? (string) $row->part_number : '';
			$base['pattern'] = (string) $row->part_number_pattern;
			$base['kit'] = !empty($row->kit_id) ? (string) $row->kit_name : '';
			$base['settings'] = self::settingsWords($row->kind, $row->kind_settings ?? '');
			$base['row_question'] = !empty($row->row_question_id) ? self::questionInternalName($row->row_question_id) : '';
			$base['column_question'] = !empty($row->column_question_id) ? self::questionInternalName($row->column_question_id) : '';
			$base['quantity'] = self::number($row->quantity);
			$base['measure'] = (string) $row->measure;
			$base['cut_pieces'] = self::number($row->cut_pieces);
			$base['cut_length'] = self::number($row->cut_length);
			$base['cut_width'] = self::number($row->cut_width);
			$base['cut_unit'] = (string) $row->cut_unit;
			$base['scrap_percent'] = self::number($row->scrap_percent);
			$base['rounding'] = (string) $row->rounding;
			$base['valid_from'] = !empty($row->valid_from) ? (string) $row->valid_from : '';
			$base['valid_to'] = !empty($row->valid_to) ? (string) $row->valid_to : '';
			$base['finished_item'] = !empty($row->is_finished_item) ? '1' : '0';
			$base['active'] = !empty($row->published) ? '1' : '0';
			$base['note'] = (string) $row->note;
			$base['when'] = self::ruleWords($row->rules);

			$out[] = array_values($base);

			if ($row->kind !== ConfigboxModelBomItems::KIND_CHOICE || empty($row->row_question_id)) {
				continue;
			}

			// One line per cell - decided or not - so the grid can be filled in the spreadsheet.
			$cells = array();
			foreach (KenedoPropertyBomchoices::getCells((int) $row->id) as $cell) {
				$cells[$cell['row_answer_id'].'|'.$cell['column_answer_id']] = $cell['part_id'];
			}

			$rowAnswers = self::answerInternalNames((int) $row->row_question_id);
			$columnAnswers = !empty($row->column_question_id) ? self::answerInternalNames((int) $row->column_question_id) : array(0 => '');

			foreach ($rowAnswers as $rowAnswerId => $rowAnswerName) {
				foreach ($columnAnswers as $columnAnswerId => $columnAnswerName) {

					$line = array_fill_keys(self::COLUMNS, '');
					$line['row_id'] = (int) $row->id;
					$line['kind'] = 'cell';
					$line['row_answer'] = $rowAnswerName;
					$line['column_answer'] = $columnAnswerName;

					$key = $rowAnswerId.'|'.$columnAnswerId;

					if (array_key_exists($key, $cells)) {
						$line['part_number'] = ($cells[$key] === null) ? self::NO_PART : self::partNumber($cells[$key]);
					}

					$out[] = array_values($line);

				}
			}

		}

		return $out;

	}

	// ---------------------------------------------------------------------------------------------
	// Import: parse, diff, apply
	// ---------------------------------------------------------------------------------------------

	/**
	 * Reads a file the way a spreadsheet writes it and says what applying it would change.
	 *
	 * @param int $productId
	 * @param string $csv The file's content, any of UTF-8 / Windows-1252, semicolon / comma / tab
	 * @param bool $apply Whether to apply the changes; false only reports them
	 * @return array {changes: array[], problems: string[], applied: bool}
	 *   a change is {what: row|cell|new, rowId, label, field, from, to}
	 */
	public static function import($productId, $csv, $apply = false) {

		$productId = (int) $productId;
		$result = array('changes' => array(), 'problems' => array(), 'applied' => false);

		$parsed = self::parse($csv);

		if ($parsed['problem'] !== '') {
			$result['problems'][] = $parsed['problem'];
			return $result;
		}

		$rowModel = KenedoModel::getModel('ConfigboxModelBomItems');
		$rows = array();
		foreach ($rowModel->getRecords(array('bomitems.product_id' => $productId)) as $row) {
			$rows[(int) $row->id] = $row;
		}

		$updates = array();   // rowId => fields
		$cells = array();     // rowId => [cells as the file states them]
		$creates = array();   // new rows, fields
		$labels = array();

		foreach ($parsed['lines'] as $number => $line) {

			$rowId = (int) $line['row_id'];
			$kind = strtolower(trim((string) $line['kind']));

			// A cell line: a grid row's decision for one combination.
			if ($kind === 'cell') {

				if (!$rowId || !isset($rows[$rowId])) {
					$result['problems'][] = KText::sprintf('Line %s is a cell of row %s, which this product does not have.', $number, $rowId);
					continue;
				}

				$row = $rows[$rowId];

				if ($row->kind !== ConfigboxModelBomItems::KIND_CHOICE) {
					$result['problems'][] = KText::sprintf('Line %s is a cell, but row %s is not chosen by answer.', $number, $rowId);
					continue;
				}

				$rowAnswerId = self::answerIdByName((int) $row->row_question_id, $line['row_answer']);
				$columnAnswerId = !empty($row->column_question_id) ? self::answerIdByName((int) $row->column_question_id, $line['column_answer']) : 0;

				if (!$rowAnswerId || (!empty($row->column_question_id) && !$columnAnswerId)) {
					$result['problems'][] = KText::sprintf('Line %s names an answer the grid of row %s does not have - %s.', $number, $rowId, trim($line['row_answer'].' / '.$line['column_answer'], ' /'));
					continue;
				}

				$wanted = trim((string) $line['part_number']);
				$partId = null;
				$state = 'undecided';

				if ($wanted !== '') {
					if (strtolower($wanted) === self::NO_PART) {
						$state = 'none';
					}
					else {
						$part = KenedoModel::getModel('ConfigboxModelParts')->getRecordByPartNumber($wanted);
						if (!$part) {
							$result['problems'][] = KText::sprintf('Line %s names part %s, which the catalogue does not have.', $number, $wanted);
							continue;
						}
						$partId = (int) $part->id;
						$state = 'part';
					}
				}

				$cells[$rowId][$rowAnswerId.'|'.$columnAnswerId] = array('row_answer_id' => $rowAnswerId, 'column_answer_id' => $columnAnswerId, 'state' => $state, 'part_id' => $partId, 'label' => trim($line['row_answer'].' / '.$line['column_answer'], ' /'), 'wanted' => $wanted);
				continue;

			}

			// A row line.
			$fields = self::rowFieldsFromLine($line, $productId, $number, $result['problems']);

			if ($fields === null) {
				continue;
			}

			if ($rowId) {

				if (!isset($rows[$rowId])) {
					$result['problems'][] = KText::sprintf('Line %s names row %s, which this product does not have.', $number, $rowId);
					continue;
				}

				$row = $rows[$rowId];
				$labels[$rowId] = $rowModel->describeRecord($row);

				// A custom kind's settings: the file's pairs against the stored blob, one change per
				// setting that differs, written through the kind's own fields.
				if (isset($fields['_settings'])) {
					$kind = isset($fields['kind']) ? $fields['kind'] : (string) $row->kind;
					$stored = ConfigboxProviderSettings::parseBlob((string) ($row->kind_settings ?? ''));
					foreach ($fields['_settings'] as $name => $value) {
						$current = isset($stored[$name]) ? (string) $stored[$name] : '';
						if ($current !== (string) $value) {
							$updates[$rowId]['ksetting_'.$kind.'_'.$name] = $value;
							$result['changes'][] = array('what' => 'row', 'rowId' => $rowId, 'label' => $labels[$rowId], 'field' => $name, 'from' => $current, 'to' => (string) $value);
						}
					}
					unset($fields['_settings']);
				}

				foreach ($fields as $property => $value) {

					$current = self::normalise($property, isset($row->{$property}) ? $row->{$property} : null);
					$new = self::normalise($property, $value);

					if ($current !== $new) {
						$updates[$rowId][$property] = $value;
						$result['changes'][] = array('what' => 'row', 'rowId' => $rowId, 'label' => $labels[$rowId], 'field' => $property, 'from' => self::display($property, $row->{$property} ?? null), 'to' => self::display($property, $value));
					}

				}

			}
			else {

				if (empty($fields['kind'])) {
					$fields['kind'] = ConfigboxModelBomItems::KIND_PART;
				}

				if (isset($fields['_settings'])) {
					foreach ($fields['_settings'] as $name => $value) {
						$fields['ksetting_'.$fields['kind'].'_'.$name] = $value;
					}
					unset($fields['_settings']);
				}

				$creates[] = $fields;
				$result['changes'][] = array('what' => 'new', 'rowId' => 0, 'label' => KText::sprintf('new row from line %s', $number), 'field' => 'kind', 'from' => '', 'to' => self::describeNew($fields));

			}

		}

		// Cells: the file's state of each named combination against what is stored.
		$cellWrites = array();

		foreach ($cells as $rowId => $named) {

			$stored = array();
			foreach (KenedoPropertyBomchoices::getCells($rowId) as $cell) {
				$stored[$cell['row_answer_id'].'|'.$cell['column_answer_id']] = $cell;
			}

			$next = $stored;

			foreach ($named as $key => $cell) {

				$currentState = !array_key_exists($key, $stored) ? 'undecided' : (($stored[$key]['part_id'] === null) ? 'none' : 'part');
				$currentPart = ($currentState === 'part') ? (int) $stored[$key]['part_id'] : null;

				if ($currentState === $cell['state'] && $currentPart === $cell['part_id']) {
					continue;
				}

				$result['changes'][] = array(
					'what' => 'cell', 'rowId' => $rowId, 'label' => $rowModel->describeRecord($rows[$rowId]), 'field' => $cell['label'],
					'from' => ($currentState === 'undecided') ? KText::_('not decided') : (($currentState === 'none') ? KText::_('no part needed') : self::partNumber($currentPart)),
					'to' => ($cell['state'] === 'undecided') ? KText::_('not decided') : (($cell['state'] === 'none') ? KText::_('no part needed') : $cell['wanted']),
				);

				if ($cell['state'] === 'undecided') {
					unset($next[$key]);
				}
				else {
					$next[$key] = array('row_answer_id' => $cell['row_answer_id'], 'column_answer_id' => $cell['column_answer_id'], 'part_id' => $cell['part_id']);
				}

			}

			if ($next !== $stored) {
				$cellWrites[$rowId] = array_values($next);
			}

		}

		if (!$apply || count($result['problems'])) {
			return $result;
		}

		// Apply, through the entity API's pipeline: every guard and hook a form save runs.
		foreach ($updates as $rowId => $fields) {
			ConfigboxEntityApiHelper::update('materials-row', $rowId, $fields);
		}

		foreach ($cellWrites as $rowId => $list) {
			ConfigboxEntityApiHelper::update('materials-row', $rowId, array('choices' => $list));
		}

		foreach ($creates as $fields) {
			$fields['product_id'] = $productId;
			ConfigboxEntityApiHelper::create('materials-row', $fields);
		}

		$result['applied'] = true;

		return $result;

	}

	/**
	 * The importable fields of a row line, resolved to what the record stores. Null when the line
	 * cannot be taken (a problem was recorded).
	 *
	 * @param string[] $line
	 * @param int $productId
	 * @param int $number
	 * @param string[] $problems
	 * @return array|null
	 */
	protected static function rowFieldsFromLine(array $line, $productId, $number, array &$problems) {

		$fields = array();
		$rowId = (int) $line['row_id'];
		$kind = strtolower(trim((string) $line['kind']));

		if ($kind !== '' && !array_key_exists($kind, ConfigboxBomHelper::getRowKindChoices())) {
			$problems[] = KText::sprintf('Line %s has the kind %s, which is not one of %s.', $number, $kind, implode(', ', array_keys(ConfigboxBomHelper::getRowKindChoices())));
			return null;
		}

		if ($kind !== '') {
			$fields['kind'] = $kind;
		}

		// A custom kind's settings as `name=value | name=value` - the export's own spelling, with a
		// separator no CSV delimiter uses so the cell never needs quoting.
		$settings = trim((string) $line['settings']);
		if ($settings !== '') {
			$fields['_settings'] = array();
			foreach (explode('|', $settings) as $pair) {
				if (strpos($pair, '=') === false) {
					$problems[] = KText::sprintf('Line %s has settings that are not name-value pairs separated by a vertical bar.', $number);
					return null;
				}
				list($name, $value) = explode('=', $pair, 2);
				$fields['_settings'][trim($name)] = trim($value);
			}
		}

		$group = trim((string) $line['group']);
		if ($rowId || $group !== '') {
			$fields['group_id'] = ($group === '') ? null : self::groupIdByTitle($productId, $group);
			if ($group !== '' && !$fields['group_id']) {
				$problems[] = KText::sprintf('Line %s names group %s, which this product does not have.', $number, $group);
				return null;
			}
		}

		$partNumber = trim((string) $line['part_number']);
		if ($partNumber !== '') {
			$part = KenedoModel::getModel('ConfigboxModelParts')->getRecordByPartNumber($partNumber);
			if (!$part) {
				$problems[] = KText::sprintf('Line %s names part %s, which the catalogue does not have.', $number, $partNumber);
				return null;
			}
			$fields['part_id'] = (int) $part->id;
		}

		$pattern = trim((string) $line['pattern']);
		if ($pattern !== '') {
			$fields['part_number_pattern'] = $pattern;
		}

		$kit = trim((string) $line['kit']);
		if ($kit !== '') {
			$kitId = self::kitIdByName($kit);
			if (!$kitId) {
				$problems[] = KText::sprintf('Line %s names kit %s, which does not exist.', $number, $kit);
				return null;
			}
			$fields['kit_id'] = $kitId;
		}

		foreach (array('row_question' => 'row_question_id', 'column_question' => 'column_question_id') as $column => $property) {
			$name = trim((string) $line[$column]);
			if ($name !== '') {
				$questions = ConfigboxBomHelper::questionsByInternalName($productId);
				if (!isset($questions[$name])) {
					$problems[] = KText::sprintf('Line %s names question %s, which this product does not have.', $number, $name);
					return null;
				}
				$fields[$property] = $questions[$name];
			}
		}

		foreach (self::ROW_FIELDS as $column => $property) {

			$raw = trim((string) $line[$column]);

			// An empty cell in an EXISTING row's line means "leave it"; in a new row's, the default.
			if ($raw === '' && $property !== 'note') {
				continue;
			}

			if (in_array($property, array('quantity', 'cut_pieces', 'cut_length', 'cut_width', 'scrap_percent'), true)) {
				$fields[$property] = self::parseNumber($raw);
			}
			elseif ($property === 'is_finished_item' || $property === 'published') {
				$fields[$property] = in_array(strtolower($raw), array('1', 'yes', 'true', 'y', 'ja'), true) ? 1 : 0;
			}
			else {
				$fields[$property] = $raw;
			}

		}

		return $fields;

	}

	/**
	 * A spreadsheet-written file into lines keyed by COLUMNS. Encoding and delimiter detected.
	 *
	 * @param string $csv
	 * @return array {lines: array[] keyed by line number from 2, problem: string}
	 */
	public static function parse($csv) {

		$csv = (string) $csv;

		if (substr($csv, 0, 3) === "\xEF\xBB\xBF") {
			$csv = substr($csv, 3);
		}

		if (!mb_check_encoding($csv, 'UTF-8')) {
			$csv = mb_convert_encoding($csv, 'UTF-8', 'Windows-1252');
		}

		$text = str_replace(array("\r\n", "\r"), "\n", $csv);
		$raw = array_values(array_filter(explode("\n", $text), function($line) { return trim($line) !== ''; }));

		if (!count($raw)) {
			return array('lines' => array(), 'problem' => KText::_('The file is empty.'));
		}

		$delimiter = ';';
		$best = -1;
		foreach (array(';', ',', "\t") as $candidate) {
			$count = substr_count($raw[0], $candidate);
			if ($count > $best) {
				$best = $count;
				$delimiter = $candidate;
			}
		}

		$header = array_map(function($cell) { return strtolower(trim($cell)); }, str_getcsv($raw[0], $delimiter, '"', '\\'));
		$missing = array_diff(array('row_id', 'kind'), $header);

		if (count($missing)) {
			return array('lines' => array(), 'problem' => KText::sprintf('The file has no column named %s. Export the list first and edit that file.', implode(', ', $missing)));
		}

		$lines = array();

		foreach (array_slice($raw, 1) as $index => $rawLine) {

			$cells = str_getcsv($rawLine, $delimiter, '"', '\\');
			$line = array_fill_keys(self::COLUMNS, '');

			foreach ($header as $position => $column) {
				if (in_array($column, self::COLUMNS, true)) {
					$line[$column] = isset($cells[$position]) ? trim((string) $cells[$position]) : '';
				}
			}

			$lines[$index + 2] = $line;

		}

		return array('lines' => $lines, 'problem' => '');

	}

	// ---------------------------------------------------------------------------------------------
	// Lookups and formatting
	// ---------------------------------------------------------------------------------------------

	protected static function csvCell($value) {
		$value = (string) $value;
		return (strpbrk($value, ";\",\n\r") !== false) ? '"'.str_replace('"', '""', $value).'"' : $value;
	}

	protected static function number($value) {
		if ($value === null || $value === '') {
			return '';
		}
		return rtrim(rtrim(number_format((float) $value, 4, '.', ''), '0'), '.');
	}

	protected static function parseNumber($raw) {
		$raw = str_replace(' ', '', (string) $raw);
		if (strpos($raw, ',') !== false && strpos($raw, '.') !== false) {
			$raw = (strrpos($raw, ',') > strrpos($raw, '.')) ? str_replace('.', '', $raw) : str_replace(',', '', $raw);
		}
		return (float) str_replace(',', '.', $raw);
	}

	protected static function normalise($property, $value) {
		if (in_array($property, array('quantity', 'cut_pieces', 'cut_length', 'cut_width', 'scrap_percent'), true)) {
			return ($value === null || $value === '') ? '' : self::number($value);
		}
		if (in_array($property, array('group_id', 'part_id', 'kit_id', 'row_question_id', 'column_question_id', 'is_finished_item', 'published'), true)) {
			return ($value === null || $value === '') ? '' : (string) (int) $value;
		}
		return trim((string) $value);
	}

	protected static function display($property, $value) {
		if ($property === 'part_id') { return self::partNumber($value); }
		if ($property === 'group_id') { return $value ? (string) KenedoModel::getModel('ConfigboxModelBomGroups')->getRecord((int) $value)->title : ''; }
		if ($property === 'kit_id') { return $value ? (string) KenedoModel::getModel('ConfigboxModelBomKits')->getRecord((int) $value)->name : ''; }
		if ($property === 'row_question_id' || $property === 'column_question_id') { return $value ? self::questionInternalName($value) : ''; }
		return (string) self::normalise($property, $value);
	}

	protected static function describeNew(array $fields) {
		if ($fields['kind'] === ConfigboxModelBomItems::KIND_PART) { return KText::sprintf('a fixed part, %s', self::partNumber($fields['part_id'] ?? 0)); }
		if ($fields['kind'] === ConfigboxModelBomItems::KIND_PATTERN) { return (string) ($fields['part_number_pattern'] ?? ''); }
		if ($fields['kind'] === ConfigboxModelBomItems::KIND_KIT) { return KText::sprintf('kit %s', self::display('kit_id', $fields['kit_id'] ?? 0)); }
		if (ConfigboxBomRowKindRegistry::hasKind((string) $fields['kind'])) { return ConfigboxBomRowKindRegistry::getKind((string) $fields['kind'])->getLabel(); }
		return KText::sprintf('chosen by %s', self::display('row_question_id', $fields['row_question_id'] ?? 0));
	}

	/**
	 * A custom kind's settings in one cell: `name=value | name=value`, empty values left out; ''
	 * for the stock kinds.
	 *
	 * @param string $kind
	 * @param string $blob
	 * @return string
	 */
	protected static function settingsWords($kind, $blob) {

		if (!ConfigboxBomRowKindRegistry::hasKind((string) $kind)) {
			return '';
		}

		$pairs = array();

		foreach (ConfigboxProviderSettings::parseBlob((string) $blob) as $name => $value) {
			if (trim((string) $value) !== '') {
				$pairs[] = $name.'='.str_replace('|', '/', (string) $value);
			}
		}

		return implode(' | ', $pairs);

	}

	protected static function partNumber($partId) {
		if (!$partId) {
			return '';
		}
		$part = KenedoModel::getModel('ConfigboxModelParts')->getRecord((int) $partId);
		return $part ? (string) $part->part_number : KText::sprintf('part ID %s', (int) $partId);
	}

	protected static function questionInternalName($questionId) {
		$db = KenedoPlatform::getDb();
		$db->setQuery("SELECT `internal_name` FROM `#__configbox_questions` WHERE `id` = ".intval($questionId));
		return (string) $db->loadResult();
	}

	/**
	 * @param int $questionId
	 * @return string[] answer id => internal name (the title when the internal name is empty)
	 */
	protected static function answerInternalNames($questionId) {
		$names = array();
		$titles = KenedoPropertyBomchoices::getAnswerNamesOfQuestion($questionId);
		$db = KenedoPlatform::getDb();
		$db->setQuery("SELECT `id`, `internal_name` FROM `#__configbox_answers` WHERE `question_id` = ".intval($questionId)." ORDER BY `ordering` ASC, `id` ASC");
		foreach ($db->loadAssocList() ?: array() as $answer) {
			$names[(int) $answer['id']] = ((string) $answer['internal_name'] !== '') ? (string) $answer['internal_name'] : (string) ($titles[(int) $answer['id']] ?? $answer['id']);
		}
		return $names;
	}

	protected static function answerIdByName($questionId, $name) {
		$name = trim((string) $name);
		foreach (self::answerInternalNames($questionId) as $id => $known) {
			if (strcasecmp($known, $name) === 0) {
				return (int) $id;
			}
		}
		return 0;
	}

	protected static function groupIdByTitle($productId, $title) {
		$db = KenedoPlatform::getDb();
		$db->setPreparedQuery("SELECT `id` FROM `#__configbox_bom_groups` WHERE `product_id` = :product AND `title` = :title", array('product' => (int) $productId, 'title' => $title));
		return (int) $db->loadResult();
	}

	protected static function kitIdByName($name) {
		$db = KenedoPlatform::getDb();
		$db->setPreparedQuery("SELECT `id` FROM `#__configbox_bom_kits` WHERE `name` = :name", array('name' => $name));
		return (int) $db->loadResult();
	}

	protected static function ruleWords($jsonRule) {
		$jsonRule = (string) $jsonRule;
		if ($jsonRule === '' || $jsonRule === '[]') {
			return '';
		}
		try {
			return trim(preg_replace('/\s+/', ' ', strip_tags((string) ConfigboxRulesHelper::getRuleHtml($jsonRule, false))));
		}
		catch (Throwable $e) {
			return '';
		}
	}

}
