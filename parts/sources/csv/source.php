<?php
defined('CB_VALID_ENTRY') or die();

/**
 * The CSV part source: a delimited text file on the server (or at a URL) with a column mapping.
 *
 * What lands here in this market is an ERP's own export: semicolons, decimal commas, dd.mm.yyyy,
 * CRLF, Windows-1252 or UTF-8 with a byte-order mark, and part numbers such as 004711 that a
 * spreadsheet would gladly turn into 4711. So the delimiter and the encoding are detected, numbers
 * accept either decimal mark, and part numbers are strings, always.
 *
 * Page-wise like every adapter: `page_size` rows per fetchPage(), the row offset as the cursor, so
 * a file of a hundred thousand lines never has to fit into one request.
 */
class ConfigboxPartSourceCsv extends ConfigboxPartSource {

	public function getKey() {
		return 'csv';
	}

	public function getTitle() {
		return KText::_('CSV file');
	}

	public function getConfigFields() {
		return array(
			$this->infoField(KText::_('A delimited text file the ERP exports, on this server or at a URL. Semicolons or commas, decimal commas or points, Windows-1252 or UTF-8 - all detected. The first line names the columns.')),
			array('name' => 'path', 'type' => 'text', 'label' => KText::_('File path, folder or URL'), 'required' => true,
				'helpText' => KText::_('An absolute path on this server, a path relative to the data directory, or an http or https URL. A FOLDER makes this a drop folder: each run takes the newest file in it and moves the file into its processed subfolder afterwards, and a run finding no file does nothing.')),
			array('name' => 'file_pattern', 'type' => 'text', 'label' => KText::_('Which files in the folder count'), 'default' => '*.csv',
				'helpText' => KText::_('For a drop folder only: a file name pattern such as parts-*.csv.')),
			array('name' => 'whole_catalogue', 'type' => 'toggle', 'label' => KText::_('Each file holds the whole catalogue'), 'default' => '1',
				'helpText' => KText::_('For a drop folder only. On, a part missing from a file goes obsolete. Off, the files carry changes only, and nothing goes obsolete.')),
			array('name' => 'col_part_number', 'type' => 'text', 'label' => KText::_('Column with the part number'), 'required' => true, 'default' => 'part_number'),
			array('name' => 'col_title', 'type' => 'text', 'label' => KText::_('Column with the title'), 'required' => true, 'default' => 'title'),
			array('name' => 'col_external_id', 'type' => 'text', 'label' => KText::_('Column with the ID in the source'), 'helpText' => KText::_('Empty means the part number is the ID.')),
			array('name' => 'col_description', 'type' => 'text', 'label' => KText::_('Column with the description')),
			array('name' => 'col_unit', 'type' => 'text', 'label' => KText::_('Column with the unit'), 'helpText' => KText::_('Empty means every part is counted in pieces.')),
			array('name' => 'col_pack_size', 'type' => 'text', 'label' => KText::_('Column with the pack size')),
			array('name' => 'col_weight', 'type' => 'text', 'label' => KText::_('Column with the weight per unit')),
			array('name' => 'col_unit_cost', 'type' => 'text', 'label' => KText::_('Column with the cost per unit')),
			array('name' => 'col_revision', 'type' => 'text', 'label' => KText::_('Column with the revision')),
			array('name' => 'col_active', 'type' => 'text', 'label' => KText::_('Column saying whether the part is active'),
				'helpText' => KText::_('Empty means every part in the file is active. Otherwise 1, yes, true, active or y count as active, anything else as not.')),
			array('name' => 'active_inverted', 'type' => 'toggle', 'label' => KText::_('The column means blocked, not active'), 'default' => '0'),
			array('name' => 'page_size', 'type' => 'text', 'label' => KText::_('Rows per page'), 'default' => '500',
				'helpText' => KText::_('How many rows one step of the sync reads. Larger is faster, smaller survives a slow server.')),
		);
	}

	public function isConfigured($settings) {
		return trim((string) $settings->get('path', '')) !== '' && trim((string) $settings->get('col_part_number', '')) !== '' && trim((string) $settings->get('col_title', '')) !== '';
	}

	public function getConfigurationProblem($settings) {

		if (trim((string) $settings->get('path', '')) === '') {
			return KText::_('The file path is missing.');
		}

		if (trim((string) $settings->get('col_part_number', '')) === '' || trim((string) $settings->get('col_title', '')) === '') {
			return KText::_('The part number column and the title column are needed.');
		}

		$path = $this->resolvePath($settings);

		if (!preg_match('#^https?://#i', $path) && !is_readable($path)) {
			return KText::sprintf('The file %s cannot be read.', $path);
		}

		if ($this->isDropFolder($settings) && !is_writable($path)) {
			return KText::sprintf('The folder %s cannot be written to, so an imported file could not be moved out of the way.', $path);
		}

		return '';

	}

	public function getNothingToImportReason($settings) {

		if (!$this->isDropFolder($settings)) {
			return '';
		}

		if ($this->pickDropFile($settings) === null) {
			return KText::sprintf('No file matching %s in %s - nothing to import.', $this->filePattern($settings), trim((string) $settings->get('path', '')));
		}

		return '';

	}

	/**
	 * A drop folder's verdict says what is waiting in it, as the admin wants to know before pressing Import.
	 */
	public function getReadyText($settings, $sourceId) {

		if (!$this->isDropFolder($settings)) {
			return parent::getReadyText($settings, $sourceId);
		}

		$waiting = $this->dropFileCount($settings);

		if ($waiting === 0) {
			return KText::sprintf('Drop folder %s - no file matching %s is waiting. The next run imports the newest one dropped there.', trim((string) $settings->get('path', '')), $this->filePattern($settings));
		}

		return KText::sprintf('Drop folder %s - %s files waiting, the newest is %s. The next run imports it and moves it to processed.', trim((string) $settings->get('path', '')), $waiting, $this->pickDropFile($settings));

	}

	public function deliversWholeCatalogue($settings) {
		return !$this->isDropFolder($settings) || (string) $settings->get('whole_catalogue', '1') === '1';
	}

	/**
	 * A drop folder's file, once read successfully, goes to processed/<started>-<name> so the next
	 * run does not read it again; a failed run leaves it where it is, for the admin to look at
	 * and the next run to retry.
	 */
	public function afterRun($settings, array $run) {

		if (!$this->isDropFolder($settings) || (string) $run['status'] !== ConfigboxPartSyncHelper::STATUS_OK) {
			return;
		}

		$state = json_decode((string) $run['state'], true);
		$file = (is_array($state) && isset($state['cursor']['file'])) ? (string) $state['cursor']['file'] : '';
		$folder = $this->resolvePath($settings);

		if ($file === '' || !is_file($folder.'/'.$file)) {
			return;
		}

		$processed = $folder.'/processed';

		if (!is_dir($processed) && !@mkdir($processed, 0755, true)) {
			throw new Exception(KText::sprintf('The folder %s could not be created.', $processed));
		}

		$stamp = preg_replace('/[^0-9]/', '', (string) $run['started_at']);
		$target = $processed.'/'.$stamp.'-'.$file;

		if (!@rename($folder.'/'.$file, $target)) {
			throw new Exception(KText::sprintf('The file %s could not be moved to %s.', $file, $target));
		}

	}

	public function testConnection($settings) {

		$file = null;

		if ($this->isDropFolder($settings)) {
			$file = $this->pickDropFile($settings);
			if ($file === null) {
				return KText::sprintf('The folder is there, but no file matching %s is waiting in it right now.', $this->filePattern($settings));
			}
		}

		$reader = $this->openReader($settings, $file);
		$rows = 0;

		while (($row = $reader['next']()) !== null) {
			$rows++;
		}

		$reader['close']();

		if ($file !== null) {
			return KText::sprintf('The newest file is %s - %s rows with the columns %s.', $file, $rows, implode(', ', $reader['header']));
		}

		return KText::sprintf('%s rows with the columns %s.', $rows, implode(', ', $reader['header']));

	}

	public function fetchPage($settings, ConfigboxPartSyncState $state) {

		$pageSize = max(1, (int) $settings->get('page_size', 500));
		$offset = isset($state->cursor['offset']) ? (int) $state->cursor['offset'] : 0;

		// A drop folder: the run's first page picks the newest file and pins it in the cursor, so
		// every later page of the run reads the same file even when another lands meanwhile.
		$file = null;

		if ($this->isDropFolder($settings)) {

			$file = isset($state->cursor['file']) ? (string) $state->cursor['file'] : $this->pickDropFile($settings);

			if ($file === null) {
				throw new Exception(KText::sprintf('No file matching %s in %s.', $this->filePattern($settings), trim((string) $settings->get('path', ''))));
			}

		}

		$reader = $this->openReader($settings, $file);
		$header = $reader['header'];

		$columns = array(
			'partNumber'  => trim((string) $settings->get('col_part_number', '')),
			'title'       => trim((string) $settings->get('col_title', '')),
			'externalId'  => trim((string) $settings->get('col_external_id', '')),
			'description' => trim((string) $settings->get('col_description', '')),
			'unit'        => trim((string) $settings->get('col_unit', '')),
			'packSize'    => trim((string) $settings->get('col_pack_size', '')),
			'weight'      => trim((string) $settings->get('col_weight', '')),
			'unitCost'    => trim((string) $settings->get('col_unit_cost', '')),
			'revision'    => trim((string) $settings->get('col_revision', '')),
			'active'      => trim((string) $settings->get('col_active', '')),
		);

		foreach (array('partNumber', 'title') as $needed) {
			if (!in_array($columns[$needed], $header, true)) {
				$reader['close']();
				throw new Exception(KText::sprintf('The file has no column named %s. Its columns are %s.', $columns[$needed], implode(', ', $header)));
			}
		}

		$inverted = (string) $settings->get('active_inverted', '0') === '1';

		$parts = array();
		$index = 0;
		$done = true;

		while (($row = $reader['next']()) !== null) {

			if ($index < $offset) {
				$index++;
				continue;
			}

			if (count($parts) >= $pageSize) {
				$done = false;
				break;
			}

			$index++;

			$get = function ($column) use ($row) {
				return ($column !== '' && array_key_exists($column, $row)) ? trim((string) $row[$column]) : '';
			};

			$active = true;
			if ($columns['active'] !== '') {
				$flag = strtolower($get($columns['active']));
				$active = in_array($flag, array('1', 'yes', 'true', 'active', 'y', 'ja', 'aktiv', '-1'), true);
				if ($inverted) {
					$active = !$active;
				}
			}

			$parts[] = new ConfigboxPartData(array(
				'partNumber'  => $get($columns['partNumber']),
				'externalId'  => $get($columns['externalId']),
				'title'       => $get($columns['title']),
				'description' => $get($columns['description']),
				'unit'        => $get($columns['unit']) !== '' ? $get($columns['unit']) : 'pc',
				'packSize'    => self::number($get($columns['packSize'])),
				'weight'      => self::number($get($columns['weight'])),
				'unitCost'    => self::number($get($columns['unitCost'])),
				'revision'    => $get($columns['revision']),
				'isActive'    => $active,
				'raw'         => $row,
			));

		}

		$reader['close']();

		$next = array('offset' => $offset + count($parts));

		if ($file !== null) {
			$next['file'] = $file;
		}

		return new ConfigboxPartPage($parts, $done, $next);

	}

	/**
	 * @param KStorage $settings
	 * @return bool
	 */
	protected function isDropFolder($settings) {
		$path = $this->resolvePath($settings);
		return $path !== '' && !preg_match('#^https?://#i', $path) && is_dir($path);
	}

	/**
	 * @param KStorage $settings
	 * @return string
	 */
	protected function filePattern($settings) {
		$pattern = trim((string) $settings->get('file_pattern', ''));
		return ($pattern === '') ? '*.csv' : basename($pattern);
	}

	/**
	 * @param KStorage $settings
	 * @return int How many files match the pattern in the drop folder
	 */
	protected function dropFileCount($settings) {
		$count = 0;
		foreach (glob($this->resolvePath($settings).'/'.$this->filePattern($settings)) ?: array() as $candidate) {
			if (is_file($candidate)) {
				$count++;
			}
		}
		return $count;
	}

	/**
	 * The newest file in the drop folder matching the pattern - by modification time, the name
	 * as the tie-break - or null when none waits. Subfolders (processed/) are never files here.
	 *
	 * @param KStorage $settings
	 * @return string|null The file name, without the folder
	 */
	protected function pickDropFile($settings) {

		$folder = $this->resolvePath($settings);
		$newest = null;
		$newestTime = -1;

		foreach (glob($folder.'/'.$this->filePattern($settings)) ?: array() as $candidate) {

			if (!is_file($candidate)) {
				continue;
			}

			$time = (int) filemtime($candidate);

			if ($time > $newestTime || ($time === $newestTime && strcmp(basename($candidate), (string) $newest) > 0)) {
				$newest = basename($candidate);
				$newestTime = $time;
			}

		}

		return $newest;

	}

	/**
	 * A number as an ERP writes it: "1.234,50" and "1,234.50" and "1234.5" all read as 1234.5;
	 * empty reads as null.
	 *
	 * @param string $text
	 * @return float|null
	 */
	public static function number($text) {

		$text = trim((string) $text);

		if ($text === '') {
			return null;
		}

		$lastComma = strrpos($text, ',');
		$lastDot = strrpos($text, '.');

		if ($lastComma !== false && ($lastDot === false || $lastComma > $lastDot)) {
			// Decimal comma: dots are thousands separators.
			$text = str_replace('.', '', $text);
			$text = str_replace(',', '.', $text);
		}
		else {
			// Decimal point: commas are thousands separators.
			$text = str_replace(',', '', $text);
		}

		$text = preg_replace('/[^0-9.\-]/', '', $text);

		return is_numeric($text) ? (float) $text : null;

	}

	/**
	 * @param KStorage $settings
	 * @return string
	 */
	protected function resolvePath($settings) {

		$path = trim((string) $settings->get('path', ''));

		if ($path === '' || preg_match('#^https?://#i', $path) || $path[0] === '/' || preg_match('#^[A-Za-z]:[\\\\/]#', $path)) {
			return $path;
		}

		return rtrim(KenedoPlatform::p()->getDirDataStore(), '/').'/'.ltrim($path, '/');

	}

	/**
	 * Opens the file, detects encoding and delimiter, reads the header, and hands back a reader:
	 * ['header' => string[], 'next' => callable returning an assoc row or null, 'close' => callable].
	 *
	 * @param KStorage $settings
	 * @param string|null $file For a drop folder: the file within it
	 * @return array
	 * @throws Exception when the file cannot be read or has no header
	 */
	protected function openReader($settings, $file = null) {

		$path = $this->resolvePath($settings);

		if ($path === '') {
			throw new Exception(KText::_('The file path is missing.'));
		}

		if ($file !== null) {
			$path = rtrim($path, '/').'/'.$file;
		}

		$content = @file_get_contents($path);

		if ($content === false) {
			throw new Exception(KText::sprintf('The file %s cannot be read.', $path));
		}

		// Encoding: a UTF-8 BOM says UTF-8; otherwise valid UTF-8 is UTF-8; anything else is taken
		// for Windows-1252, which is what the DACH ERPs write.
		if (substr($content, 0, 3) === "\xEF\xBB\xBF") {
			$content = substr($content, 3);
		}
		elseif (!mb_check_encoding($content, 'UTF-8')) {
			$content = mb_convert_encoding($content, 'UTF-8', 'Windows-1252');
		}

		$firstLine = strtok($content, "\r\n");
		$firstLine = ($firstLine === false) ? '' : $firstLine;

		// Delimiter: whichever of ; , tab | occurs most in the header line.
		$candidates = array(';' => substr_count($firstLine, ';'), ',' => substr_count($firstLine, ','), "\t" => substr_count($firstLine, "\t"), '|' => substr_count($firstLine, '|'));
		arsort($candidates);
		$delimiter = (string) key($candidates);

		if ($candidates[$delimiter] === 0) {
			$delimiter = ';';
		}

		$handle = fopen('php://temp', 'r+');
		fwrite($handle, $content);
		rewind($handle);

		$header = fgetcsv($handle, 0, $delimiter, '"', '\\');

		if (!is_array($header) || count(array_filter($header, 'strlen')) === 0) {
			fclose($handle);
			throw new Exception(KText::_('The file has no header line naming its columns.'));
		}

		$header = array_map(function ($h) { return trim((string) $h); }, $header);

		return array(
			'header' => $header,
			'next'   => function () use ($handle, $delimiter, $header) {
				while (($row = fgetcsv($handle, 0, $delimiter, '"', '\\')) !== false) {
					if ($row === array(null) || count(array_filter($row, 'strlen')) === 0) {
						continue;
					}
					$assoc = array();
					foreach ($header as $i => $name) {
						$assoc[$name] = isset($row[$i]) ? $row[$i] : '';
					}
					return $assoc;
				}
				return null;
			},
			'close'  => function () use ($handle) {
				fclose($handle);
			},
		);

	}

}
