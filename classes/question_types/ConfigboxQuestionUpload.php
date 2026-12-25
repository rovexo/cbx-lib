<?php
defined('CB_VALID_ENTRY') or die();

/**
 * The stock "file upload" question type.
 *
 * The file rides the ordinary selection request as $_FILES['file']; onBeforeSetSelection() lands
 * it in the customer data directory and rewrites the selection to a JSON record of the file:
 *
 *     {"name":"logo.png","file":"5092-623787-3f9c….png","size":70,"type":"image/png"}
 *
 * `name` is the customer's own file name (display only), `file` the name the server gave the stored
 * copy, `size` and `type` what the server measured on disk. A rule can only ask whether a file is
 * there: the `selected` field is a choice between "a file" and "not answered".
 *
 * WHERE THE FILE IS, IS NEVER THE CLIENT'S BUSINESS. Records stored before December 2026 also carried the
 * absolute server `path` and the data-folder `url`, and both went out in every answer and came back
 * in as given: a client could store a record naming any file on the server, and the hooks below
 * then copied that file into the public upload folder (copy a cart line) or deleted it (clear the
 * upload, remove the line). Now the server finds the file from the stored name alone, inside the
 * upload folder only (resolveStoredFile), on input and in every hook, and a record leaves the server
 * only in its public form (toPublicSelection). Older records still work: their stored name is read
 * from the end of the old path, and the old path itself is ignored.
 *
 * @see ConfigboxQuestion::getRuleFields()
 * @see docroot/components/com_configbox/docs/technical/com_configbox_upload_questions.md
 */
class ConfigboxQuestionUpload extends ConfigboxQuestion {

	/** A file younger than this is never swept - see sweepOrphanedFiles(). One day. */
	const SWEEP_MIN_AGE_SECONDS = 86400;

	/** Kept records whose answers can name an uploaded file: table => column. They keep the file. */
	const DOCUMENT_SOURCES = array(
		'#__cbcheckout_order_configurations' => 'value',
		'#__cbx_quote_line_config'           => 'value',
		'#__cbx_order_line_config'           => 'value',
		'#__configbox_bom_reference_configs' => 'selections',
		'#__configbox_configuration_links'   => 'selections',
	);

	/**
	 * The kept records that can name an uploaded file: DOCUMENT_SOURCES, those of the platform and those a store adds.
	 *
	 * A platform whose shop keeps its own orders names their tables with getUploadDocumentSources() (Magento: its order
	 * items and the options of its carts), or an order's file would count as unused as soon as its product is gone. A
	 * store adds its own tables with the event onConfigboxGetUploadDocumentSources (&$sources, table => column), for a
	 * record of its own that names stored files. A table that does not exist is passed over.
	 *
	 * @return array<string, string> table (with #__) => column
	 */
	protected static function getDocumentSources() {

		$sources = self::DOCUMENT_SOURCES;

		if (method_exists(KenedoPlatform::p(), 'getUploadDocumentSources')) {
			$sources += (array) KenedoPlatform::p()->getUploadDocumentSources();
		}

		KenedoObserver::triggerEvent('onConfigboxGetUploadDocumentSources', array(&$sources));

		return $sources;

	}

	/**
	 * The shape of a name the server gives a stored file: position id, question id, a random part
	 * (32 hex characters since December 2026, a number up to 1000 before) and the extension of the
	 * customer's file. Nothing else in the upload folder can be named by a selection.
	 */
	const STORED_NAME_PATTERN = '/^([0-9]+)-([0-9]+)-([A-Za-z0-9]{1,64})(\.[A-Za-z0-9]{1,10})?$/';

	/**
	 * Extensions never accepted, whatever the question allows: the upload folder is served by the
	 * web server, and a file with one of these could be run as a program there.
	 */
	const BLOCKED_EXTENSIONS = array(
		'php', 'php3', 'php4', 'php5', 'php7', 'php8', 'phtml', 'phar', 'pht', 'phps', 'phpt',
		'cgi', 'pl', 'py', 'sh', 'asp', 'aspx', 'jsp', 'shtml', 'htaccess',
	);

	/**
	 * Lands the uploaded file (or removes the previous one on a cleared selection) and turns the
	 * selection into the stored JSON record.
	 *
	 * Without a file in the request, the selection must name a file that is already stored for this
	 * question (a record the client got back earlier, a cart line edited again). The record is
	 * rebuilt from that file; a record naming anything else is dropped (the selection becomes empty).
	 * isValidValue() refuses such a record with a message before it gets here - this is the
	 * backstop for the write paths that do not ask it first.
	 *
	 * @inheritDoc
	 */
	function onBeforeSetSelection(&$selection, $prevSelection, $cartPositionId) {

		// null (the selection is unset) clears like '' does
		if ($selection === null || $selection === '') {

			if ($prevSelection) {
				$this->removeStoredFile($prevSelection, $cartPositionId);
			}

			return;
		}

		if (self::hasUploadedFile()) {

			if ($prevSelection) {
				$this->removeStoredFile($prevSelection, $cartPositionId);
			}

			$data = json_decode($selection, true);

			$name = self::cleanName((is_array($data) && isset($data['name'])) ? $data['name'] : $_FILES['file']['name']);

			if ($name === '') {
				$name = self::cleanName($_FILES['file']['name']);
			}

			$newFilename = $this->makeStoredFilename($cartPositionId, $name);

			self::ensureUploadDir();

			$target = self::getUploadDir().'/'.$newFilename;

			if (!move_uploaded_file($_FILES['file']['tmp_name'], $target)) {
				KLog::log('Storing the uploaded file of question '.$this->id.' for position '.$cartPositionId.' failed.', 'error');
				$selection = null;
				return;
			}

			$selection = self::makeRecord($name, $newFilename, $target);

			return;

		}
		// No file in the request: the selection names a file stored for this question (a record the
		// client got back earlier, a cart line edited again, or one takeFromUrl() just stored), or
		// nothing usable. The record is rebuilt from the file itself - the client's size, type, path
		// and url count for nothing.
		$path = self::resolveStoredFile($selection, $this->id);

		if ($path === null) {
			KLog::log('Dropped a selection for upload question '.$this->id.' on position '.$cartPositionId.': it names no file stored for this question.', 'warning');
			$selection = null;
			return;
		}

		$data = json_decode($selection, true);
		$name = self::cleanName(isset($data['name']) ? $data['name'] : '');

		// Another file than before: the previous one goes, unless something else still names it
		if ($prevSelection && self::getStoredFileName($prevSelection) !== basename($path)) {
			$this->removeStoredFile($prevSelection, $cartPositionId);
		}

		$selection = self::makeRecord(($name !== '') ? $name : basename($path), basename($path), $path);

	}

	/**
	 * The dangerous-on-a-web-server and the never-a-customer-file types: refused whatever the question's
	 * own lists say, because what an address returns when it has no file is a page, and what an
	 * attacker wants stored is a script.
	 *
	 * @var string[]
	 */
	protected static $refusedMimeTypes = array(
		'text/html', 'application/xhtml+xml', 'text/x-php', 'application/x-php', 'application/x-httpd-php',
		'text/x-shellscript', 'application/x-sh', 'application/javascript', 'text/javascript',
		'application/x-executable', 'application/x-dosexec', 'application/x-mach-binary', 'application/x-sharedlib',
	);

	/**
	 * The extensions a file of a known type may carry. A type that is not listed keeps the extension
	 * its address had, and the question's own lists decide.
	 *
	 * @var array<string, string[]>
	 */
	protected static $extensionsOfMimeType = array(
		'image/png'                 => array('png'),
		'image/jpeg'                => array('jpg', 'jpeg'),
		'image/gif'                 => array('gif'),
		'image/webp'                => array('webp'),
		'image/bmp'                 => array('bmp'),
		'image/x-ms-bmp'            => array('bmp'),
		'image/tiff'                => array('tif', 'tiff'),
		'image/svg+xml'             => array('svg'),
		'image/vnd.adobe.photoshop' => array('psd'),
		'application/pdf'           => array('pdf', 'ai'),
		'application/postscript'    => array('eps', 'ai', 'ps'),
		'image/x-eps'               => array('eps'),
	);

	/**
	 * Downloads the file behind an address and stores it exactly like an uploaded one: checked against
	 * this question's size limit, extensions and MIME types, in the upload folder under a generated
	 * name. Returns the record to store as the selection.
	 *
	 * The type is decided by the file's bytes. The name the address ends in is only kept where the
	 * bytes agree with it: a page called logo.png is refused, a PNG called download.php is stored as
	 * a .png.
	 *
	 * @param string $url
	 * @param int    $cartPositionId
	 * @return string The JSON record every upload has (name, file, size, type) plus source (host and path of where it came from) - no server path
	 * @throws ConfigboxRemoteFileException when the address is refused, the download fails or the file does not fit
	 * @see ConfigboxRemoteFileHelper::download
	 */
	public function takeFromUrl($url, $cartPositionId) {

		$maxBytes = ((float) $this->upload_size_mb > 0) ? (int) round((float) $this->upload_size_mb * 1048576) : ConfigboxRemoteFileHelper::DEFAULT_MAX_BYTES;

		$download = ConfigboxRemoteFileHelper::download($url, $maxBytes);

		try {

			$mimeType = ConfigboxRemoteFileHelper::sniffMimeType($download['path']);

			$takes = trim((string) $this->upload_extensions);
			$takes = ($takes !== '') ? ' This question takes: '.$takes.'.' : '';

			if (in_array($mimeType, self::$refusedMimeTypes)) {
				throw new ConfigboxRemoteFileException(ConfigboxRemoteFileException::WRONG_TYPE,
					'The file is the wrong type: what the address returned is '.$mimeType.', not a file this question takes - often a web page instead of the file itself.'.$takes);
			}

			$urlPath = (string) parse_url($download['url'], PHP_URL_PATH);
			$extension = strtolower((string) pathinfo($urlPath, PATHINFO_EXTENSION));
			$allowed = $this->getAllowedExtensions();

			if (isset(self::$extensionsOfMimeType[$mimeType]) && !in_array($extension, self::$extensionsOfMimeType[$mimeType])) {

				// The bytes say what it is; the extension follows them.
				$extension = '';

				foreach (self::$extensionsOfMimeType[$mimeType] as $candidate) {
					if (in_array($candidate, $allowed)) {
						$extension = $candidate;
						break;
					}
				}

				if ($extension === '') {
					$extension = self::$extensionsOfMimeType[$mimeType][0];
				}

			}

			if ($extension === '' || !preg_match('/^[a-z0-9]{1,10}$/', $extension) || !in_array($extension, $allowed)) {
				throw new ConfigboxRemoteFileException(ConfigboxRemoteFileException::WRONG_TYPE,
					'The file is the wrong type: it is '.($mimeType !== '' ? $mimeType : 'of an unknown type').(($extension !== '') ? ' (.'.$extension.')' : '').'.'.$takes);
			}

			$base = trim((string) preg_replace('/[^A-Za-z0-9_-]+/', '-', pathinfo($urlPath, PATHINFO_FILENAME)), '-');
			$name = (($base !== '') ? substr($base, 0, 60) : 'file').'.'.$extension;

			// The file goes where an uploaded one goes, under a name the server makes - the record of it
			// has the shape every upload record has (name, file, size, type) and names no path.
			$storedName = $this->makeStoredFilename($cartPositionId, $name);
			$storedPath = self::getUploadDir().'/'.$storedName;

			self::ensureUploadDir();

			if (!@rename($download['path'], $storedPath)) {
				if (!copy($download['path'], $storedPath)) {
					throw new ConfigboxRemoteFileException(ConfigboxRemoteFileException::UNREACHABLE, 'The store could not put the downloaded file into its upload folder.');
				}
				@unlink($download['path']);
			}

			@chmod($storedPath, 0644);

			$record = self::makeRecord($name, $storedName, $storedPath);

			// The same judgement an uploaded file gets: extension, MIME type by content, size - asked
			// of the stored file through its record, the only way the type finds a file.
			$verdict = $this->isValidValue($record);

			if ($verdict !== true) {
				@unlink($storedPath);
				throw new ConfigboxRemoteFileException(ConfigboxRemoteFileException::WRONG_TYPE, 'The file is the wrong type: '.$verdict.$takes);
			}

			$data = json_decode($record, true);
			$data['source'] = ConfigboxRemoteFileHelper::describeSource($download['url']);

			return json_encode($data);

		}
		catch (Exception $e) {
			@unlink($download['path']);
			throw $e;
		}

	}

	/**
	 * Takes back a file takeFromUrl() stored, when the selection it was for did not go through.
	 * Only a file in the upload folder that nothing points at.
	 *
	 * @param string $selection The record takeFromUrl() returned
	 * @param int    $cartPositionId
	 */
	public function discardTakenFile($selection, $cartPositionId) {

		$data = json_decode((string) $selection, true);

		if (!is_array($data) || self::resolveStoredFile($data, $this->id) === null) {
			return;
		}

		$this->removeStoredFile($selection, 0);

	}

	/**
	 * @return string[] The extensions this question takes, lower case, without the dot
	 */
	protected function getAllowedExtensions() {

		$extensions = preg_split('/[\s,]+/', str_replace('.', '', strtolower((string) $this->upload_extensions)), -1, PREG_SPLIT_NO_EMPTY);

		return array_values(array_diff($extensions, array('php', 'phtml', 'phar', 'php3', 'php4', 'php5', 'php7', 'pht', 'htaccess', 'cgi', 'pl', 'sh')));

	}

	/**
	 * The copy gets a file of its own. The file is copied under a name of the target position and
	 * the copy's record names it. Before this hook the stored record went over unchanged, so the two
	 * lines shared one file and clearing the upload on either deleted it under the other - and under
	 * any order frozen from it.
	 *
	 * A record whose file is missing (or that names no stored file at all) is copied in its public
	 * form: the copy is in the same state as the source, and nothing of an old record's path travels.
	 *
	 * @inheritDoc
	 */
	function onSelectionCopied($selection, $sourcePositionId, $targetPositionId) {

		if ($selection === null || $selection === '') {
			return $selection;
		}

		$sourcePath = self::resolveStoredFile($selection);

		if ($sourcePath === null) {
			return self::toPublicSelection($selection);
		}

		$data = json_decode($selection, true);
		$name = self::cleanName(isset($data['name']) ? $data['name'] : '');

		if ($name === '') {
			$name = basename($sourcePath);
		}

		$newFilename = $this->makeStoredFilename($targetPositionId, $name);

		self::ensureUploadDir();

		$target = self::getUploadDir().'/'.$newFilename;

		if (!copy($sourcePath, $target)) {
			// The copy keeps pointing at the source's file - as every copy did before this hook; the
			// reference check in removeStoredFile() keeps a shared file alive while either points at it.
			KLog::log('Copying the uploaded file of question '.$this->id.' from position '.$sourcePositionId.' to position '.$targetPositionId.' failed; the copy shares the source file '.basename($sourcePath), 'error');
			return self::makeRecord($name, basename($sourcePath), $sourcePath);
		}

		return self::makeRecord($name, $newFilename, $target);

	}

	/**
	 * A link names the stored file; the file itself stays here.
	 *
	 * @inheritDoc
	 */
	public function getLinkSelection($selection) {

		$storedName = self::getStoredFileName($selection);

		if ($storedName === null || self::isUnguessableName($storedName) == false) {
			return null;
		}

		$data = json_decode($selection, true);

		return json_encode(array('name' => self::cleanName(isset($data['name']) ? $data['name'] : ''), 'file' => $storedName));

	}

	/**
	 * The new position gets a copy of the file, as a copied cart line does. Only a file stored for this question, under a
	 * name nobody can guess: whoever has the link was given it.
	 *
	 * @inheritDoc
	 */
	public function getSelectionFromLink($linkSelection, $targetPositionId) {

		$storedName = self::getStoredFileName($linkSelection);

		if ($storedName === null || self::isUnguessableName($storedName) == false || self::resolveStoredFile($linkSelection, $this->id) === null) {
			return null;
		}

		return $this->onSelectionCopied($linkSelection, 0, $targetPositionId);

	}

	/**
	 * Files stored before December 2026 have a number up to 1000 in place of the long random part.
	 *
	 * @param string $storedName
	 * @return bool
	 */
	protected static function isUnguessableName($storedName) {
		return preg_match(self::STORED_NAME_PATTERN, $storedName, $parts) && strlen($parts[3]) >= 32;
	}

	/**
	 * The position goes, and its file with it - unless something else still points at the file.
	 *
	 * @inheritDoc
	 */
	function onSelectionDiscarded($selection, $cartPositionId) {
		$this->removeStoredFile($selection, $cartPositionId);
	}

	/**
	 * Deletes a stored record's file - unless another cart position or a frozen order configuration
	 * still names it. Copies made before onSelectionCopied() existed share their source's file, and an
	 * order keeps pointing at the file of the position it was placed from; deleting under either
	 * turned a stored selection into a dead link.
	 *
	 * Only a file inside the upload folder is ever deleted (resolveStoredFile): a record that names
	 * anything else - an old record with a path a client made up - deletes nothing.
	 *
	 * @param string $selection A stored selection (the JSON file record)
	 * @param int $cartPositionId The position whose selection this is - its own rows do not count as
	 *                            another reference
	 */
	protected function removeStoredFile($selection, $cartPositionId) {

		$path = self::resolveStoredFile($selection);

		if ($path === null) {
			return;
		}

		if (self::fileIsReferencedElsewhere($path, $cartPositionId)) {
			KLog::log('Keeping the uploaded file '.basename($path).': another cart position or an order still points at it.', 'debug');
			return;
		}

		unlink($path);

	}

	/**
	 * Whether a cart position other than the given one, or a frozen order configuration, stores a
	 * record naming this file. Matched on the file name: it is generated per position and question
	 * (see makeStoredFilename), and the stored JSON escapes the slashes of an old record's path.
	 *
	 * Three places hold a position's selections, and all three are asked: this session's other
	 * positions (a configuration being worked on keeps its selections in the session until it goes
	 * into the cart, and a copied line sits in the same session as its source), the configuration
	 * rows of finished positions, and the frozen quotes and orders (getDocumentSources()).
	 *
	 * @param string $path
	 * @param int $cartPositionId
	 * @return bool
	 */
	protected static function fileIsReferencedElsewhere($path, $cartPositionId) {

		$filename = basename($path);

		// The session store nests its keys under a context ('default'); a position's selections sit
		// under selections_<id> as the JSON of question id => selection.
		foreach ((array) KSession::getProperties() as $context) {

			if (!is_array($context)) {
				continue;
			}

			foreach ($context as $key => $value) {

				if (strpos((string) $key, 'selections_') !== 0 || $key === 'selections_'.(int) $cartPositionId || !is_string($value)) {
					continue;
				}

				if (strpos($value, $filename) !== false) {
					return true;
				}

			}

		}

		$db = KenedoPlatform::getDb();

		$needle = '%'.addcslashes($filename, '%_\\').'%';

		$db->setPreparedQuery(
			"SELECT COUNT(*) FROM `#__configbox_cart_position_configurations` WHERE `cart_position_id` <> ? AND `selection` LIKE ?",
			array((int) $cartPositionId, $needle)
		);

		if ((int) $db->loadResult() > 0) {
			return true;
		}

		foreach (self::getDocumentSources() as $table => $column) {

			if (ConfigboxUpdateHelper::tableExists($table) == false) {
				continue;
			}

			$db->setPreparedQuery("SELECT COUNT(*) FROM `".$table."` WHERE `".$column."` LIKE ?", array($needle));

			if ((int) $db->loadResult() > 0) {
				return true;
			}

		}

		return false;

	}

	/**
	 * The name a stored file gets: position, question and a random part, with the extension of the
	 * customer's file. The random part is long because the folder is served by the web server: a
	 * stored name is as good as the file's address, so it must not be guessable (it was a number up
	 * to 1000 before December 2026).
	 *
	 * @param int $cartPositionId
	 * @param string $originalName The name the customer's file had
	 * @return string
	 */
	protected function makeStoredFilename($cartPositionId, $originalName) {

		$extension = strtolower((string) KenedoFileHelper::getExtension((string) $originalName));

		if (!preg_match('/^[a-z0-9]{1,10}$/', $extension)) {
			$extension = '';
		}

		return (int) $cartPositionId.'-'.(int) $this->id.'-'.bin2hex(random_bytes(16)).(($extension !== '') ? '.'.$extension : '');

	}

	/**
	 * The stored record for a file: the customer's name for it, the stored name, and size and type as
	 * measured on disk - never what a client said they were.
	 *
	 * @param string $name The customer's file name (cleaned)
	 * @param string $storedName The stored file's name
	 * @param string $path Where the stored file is (to measure it)
	 * @return string The JSON record
	 */
	protected static function makeRecord($name, $storedName, $path) {

		$type = KenedoFileHelper::getMimeType($path);

		$record = array(
			'name' => (string) $name,
			'file' => (string) $storedName,
			'size' => (int) filesize($path),
			'type' => $type ? (string) $type : '',
		);

		$json = json_encode($record);

		return ($json === false) ? json_encode(array('name' => '', 'file' => (string) $storedName, 'size' => $record['size'], 'type' => $record['type'])) : $json;

	}

	/**
	 * The customer's file name, safe to keep: the last segment of whatever was sent, without control
	 * characters or angle brackets, valid UTF-8, at most 200 characters. It is only ever shown -
	 * it never decides where a file goes.
	 *
	 * @param mixed $name
	 * @return string '' when nothing usable is left
	 */
	public static function cleanName($name) {

		if (!is_string($name)) {
			return '';
		}

		$name = str_replace('\\', '/', $name);

		$slash = strrpos($name, '/');

		if ($slash !== false) {
			$name = substr($name, $slash + 1);
		}

		$name = preg_replace('/[\x00-\x1F\x7F<>]+/u', '', $name);

		// preg_replace with /u answers null for invalid UTF-8
		if (!is_string($name)) {
			return '';
		}

		$name = trim($name);

		if ($name === '.' || $name === '..') {
			return '';
		}

		return function_exists('mb_substr') ? mb_substr($name, 0, 200) : substr($name, 0, 200);

	}

	/**
	 * The stored name a record gives for its file: `file`, or - in a record from before December 2026 - the
	 * last segment of its `path` or `url`. Only a name in the shape the server generates counts.
	 *
	 * @param string|array|null $record The stored selection (JSON) or its decoded array
	 * @return string|null
	 */
	public static function getStoredFileName($record) {

		if (is_string($record)) {
			$record = json_decode($record, true);
		}

		if (!is_array($record)) {
			return null;
		}

		foreach (array('file', 'path', 'url') as $key) {

			if (empty($record[$key]) || !is_string($record[$key])) {
				continue;
			}

			$candidate = $record[$key];

			if ($key !== 'file') {
				$candidate = str_replace('\\', '/', $candidate);
				$slash = strrpos($candidate, '/');
				$candidate = ($slash !== false) ? substr($candidate, $slash + 1) : $candidate;
			}

			return preg_match(self::STORED_NAME_PATTERN, $candidate) ? $candidate : null;

		}

		return null;

	}

	/**
	 * Where a record's file is on this server - found from its stored name, inside the upload folder
	 * only: no other folder, no link leading out of it, nothing that is not an existing file. This is
	 * the only way the type finds a file; no hook reads a path from a record.
	 *
	 * With a question id, the stored name must also have been made for that question - what a client
	 * may name in a selection. Without, any upload record (copy, removal, views).
	 *
	 * @param string|array|null $record The stored selection (JSON) or its decoded array
	 * @param int|null $questionId Only a file stored for this question
	 * @return string|null The file's path, null when the record names no stored file
	 */
	public static function resolveStoredFile($record, $questionId = null) {

		$storedName = self::getStoredFileName($record);

		if ($storedName === null) {
			return null;
		}

		if ($questionId !== null) {
			preg_match(self::STORED_NAME_PATTERN, $storedName, $parts);
			if ((int) $parts[2] !== (int) $questionId) {
				return null;
			}
		}

		$dir = realpath(self::getUploadDir());

		if ($dir === false) {
			return null;
		}

		$candidate = $dir.DIRECTORY_SEPARATOR.$storedName;

		if (is_link($candidate) || !is_file($candidate)) {
			return null;
		}

		$real = realpath($candidate);

		if ($real === false || strpos($real, $dir.DIRECTORY_SEPARATOR) !== 0) {
			return null;
		}

		return $real;

	}

	/**
	 * A stored upload selection as it may leave the server: the customer's name for the file, the
	 * stored name (what a client sends back to keep the file), size and type. Never the server path,
	 * never the data-folder URL - not even when an old stored record still carries them. Anything
	 * that is not a file record goes out as it is (an empty selection, a value that never was JSON).
	 *
	 * This is THE public form of an upload record; every surface that hands one out uses it, the
	 * MCP layer included.
	 *
	 * @param string|null $selection A stored selection
	 * @return string|null
	 */
	public static function toPublicSelection($selection) {

		if ($selection === null || $selection === '' || !is_string($selection)) {
			return $selection;
		}

		$data = json_decode($selection, true);

		if (!is_array($data)) {
			return $selection;
		}

		$public = array(
			'name' => self::cleanName(isset($data['name']) ? $data['name'] : ''),
		);

		$storedName = self::getStoredFileName($data);

		if ($storedName !== null) {
			$public['file'] = $storedName;
		}

		if (isset($data['size']) && is_numeric($data['size'])) {
			$public['size'] = (int) $data['size'];
		}

		if (isset($data['type']) && is_string($data['type'])) {
			$public['type'] = preg_replace('/[^A-Za-z0-9.+\/-]/', '', $data['type']);
		}

		$json = json_encode($public);

		return ($json === false) ? '' : $json;

	}

	/**
	 * @inheritDoc
	 */
	function getPublicSelection($selection) {
		return self::toPublicSelection($selection);
	}

	/**
	 * The address the browser downloads a record's file from - built from the stored name, only for
	 * a file that is there. For server-rendered pages (cart, order, quotation, visualization); runtime
	 * API answers carry the stored name, not this.
	 *
	 * @param string|array|null $record
	 * @return string|null
	 */
	public static function getFileUrl($record) {

		$path = self::resolveStoredFile($record);

		if ($path === null) {
			return null;
		}

		return self::getUploadUrl().'/'.rawurlencode(basename($path));

	}

	/**
	 * @inheritDoc
	 */
	public static function getDownloadUrl($value) {
		return self::getFileUrl($value);
	}

	/**
	 * Whether this request carries a real uploaded file.
	 *
	 * @return bool
	 */
	protected static function hasUploadedFile() {
		return !empty($_FILES['file']['tmp_name']) && is_string($_FILES['file']['tmp_name']) && is_uploaded_file($_FILES['file']['tmp_name']);
	}

	/**
	 * Removes the files in the upload folder that no stored selection names any more, and reports
	 * what it found. Dry, it reports without removing.
	 *
	 * Why files end up there with nothing pointing at them: a configuration that is never finished
	 * keeps its selections in the session only, and those expire with the session row - the hooks
	 * that delete a file with its position (onSelectionDiscarded) never see such a position. Before
	 * the hooks existed, every removed position and every abandoned cart left its files behind, so an
	 * older install carries years of them. The maintenance cleanup runs this sweep; the CLI command
	 * configbox:uploads:sweep runs it on demand.
	 *
	 * A file counts as referenced when its name appears in any place a selection lives: the
	 * configuration rows of positions in carts, the frozen order configurations, and the session
	 * store (a configuration being worked on). Matched on the file name, which is generated per
	 * position and question (see makeStoredFilename), so an escaped name in a JSON-in-JSON session
	 * blob matches like a plain one.
	 *
	 * Files younger than $minAgeSeconds are left alone whatever the references say: a file lands on
	 * disk in the request that uploads it and is named in the session only when that request ends,
	 * so a sweep running in between would take a file that is about to be referenced. The default is
	 * a day, which also outlives the session store's own expiry.
	 *
	 * @param int $minAgeSeconds Files modified more recently are kept
	 * @param bool $dryRun Report only
	 * @return array{dir: string, dry_run: bool, scanned: int, referenced: int, orphans: int, removed: int, kept_young: int, bytes: int, orphan_files: string[]}
	 */
	public static function sweepOrphanedFiles($minAgeSeconds = self::SWEEP_MIN_AGE_SECONDS, $dryRun = false) {

		$dir = self::getUploadDir();

		$report = array(
			'dir'          => $dir,
			'dry_run'      => (bool) $dryRun,
			'scanned'      => 0,
			'referenced'   => 0,
			'orphans'      => 0,
			'removed'      => 0,
			'kept_young'   => 0,
			'bytes'        => 0,
			'orphan_files' => array(),
		);

		if (!is_dir($dir)) {
			return $report;
		}

		$referenced = self::getReferencedFilenames();
		$cutoff = time() - max(0, (int) $minAgeSeconds);

		foreach (new DirectoryIterator($dir) as $entry) {

			if ($entry->isDot() || !$entry->isFile()) {
				continue;
			}

			$name = $entry->getFilename();

			// The folder's own housekeeping files are not uploads
			if ($name[0] === '.' || $name === 'index.html') {
				continue;
			}

			$report['scanned']++;

			if (isset($referenced[$name])) {
				$report['referenced']++;
				continue;
			}

			if ($entry->getMTime() > $cutoff) {
				$report['kept_young']++;
				continue;
			}

			$report['orphans']++;
			$report['bytes'] += $entry->getSize();
			$report['orphan_files'][] = $name;

			if (!$dryRun && unlink($entry->getPathname())) {
				$report['removed']++;
			}

		}

		sort($report['orphan_files']);

		return $report;

	}

	/**
	 * The names of every upload file some stored selection names, as keys.
	 *
	 * Two spellings are read: the `file` key of a record (since December 2026) and the end of an older
	 * record's path or url ("file_uploads/<name>"). Either may be JSON-escaped once or twice when the
	 * record sits inside a session blob.
	 *
	 * @return array<string, true>
	 */
	protected static function getReferencedFilenames() {

		$db = KenedoPlatform::getDb();

		// Every place a selection lives: positions in carts, frozen quotes and orders, configurations
		// being worked on. The LIKE keeps the blobs the regexes have to read to the ones that can name a file.
		$sources = array('#__configbox_cart_position_configurations' => 'selection') + self::getDocumentSources() + array('#__configbox_session' => 'data');

		$patterns = array(
			// "file_uploads" then the slash - plain, or JSON-escaped once or twice - then the name
			'#file_uploads[\\\\/]+([A-Za-z0-9._-]+)#',
			// the record's "file" key, its quotes plain or escaped
			'#[\\\\]*"file[\\\\]*"\s*:\s*[\\\\]*"([A-Za-z0-9._-]+)#',
		);

		$names = array();

		foreach ($sources as $table => $column) {

			if (ConfigboxUpdateHelper::tableExists($table) == false) {
				continue;
			}

			$db->setQuery("SELECT `".$column."` FROM `".$table."` WHERE `".$column."` LIKE '%file%'");

			foreach ((array) $db->loadResultList() as $text) {
				foreach ($patterns as $pattern) {
					if (preg_match_all($pattern, (string) $text, $matches)) {
						foreach ($matches[1] as $name) {
							$names[$name] = true;
						}
					}
				}
			}

		}

		return $names;

	}

	/**
	 * @return string The directory the stored files live in
	 */
	public static function getUploadDir() {
		return KenedoPlatform::p()->getDirDataCustomer().'/public/file_uploads';
	}

	/**
	 * @return string The URL of that directory
	 */
	protected static function getUploadUrl() {
		return KenedoPlatform::p()->getUrlDataCustomer().'/public/file_uploads';
	}

	protected static function ensureUploadDir() {
		if (!is_dir(self::getUploadDir())) {
			mkdir(self::getUploadDir(), 0777, true);
		}
	}

	/**
	 * Extension, MIME type and size against the question's limits, measured on the file itself: the
	 * fresh upload in $_FILES, or the stored file a record names. A record that names no file stored
	 * for this question is refused - a client cannot point a selection at anything else. What a client
	 * says the size or type is, is never read.
	 *
	 * @inheritDoc
	 */
	function isValidValue($value) {

		if ($value === null || $value === '') {
			return true;
		}

		$extensions = strtolower($this->upload_extensions);
		$extensions = str_replace(',', ' ', $extensions);
		$extensions = str_replace('.', '', $extensions);
		$extensions = str_replace('  ', ' ', $extensions);
		$extensions = explode(' ',$extensions);
		$validExtensions = array_diff(array_map('trim',$extensions), self::BLOCKED_EXTENSIONS);

		$mimeTypes = strtolower($this->upload_mime_types);
		$mimeTypes = str_replace(',', ' ', $mimeTypes);
		$mimeTypes = str_replace('.', '', $mimeTypes);
		$mimeTypes = str_replace('  ', ' ', $mimeTypes);
		$mimeTypes = explode(' ',$mimeTypes);
		$validMimeTypes = array_map('trim',$mimeTypes);

		if (self::hasUploadedFile()) {
			$path = $_FILES['file']['tmp_name'];
			$fileInfo = json_decode($value, true);
			$name = self::cleanName((is_array($fileInfo) && isset($fileInfo['name'])) ? $fileInfo['name'] : $_FILES['file']['name']);
			if ($name === '') {
				$name = self::cleanName($_FILES['file']['name']);
			}
		}
		else {

			if (!is_array(json_decode($value, true))) {
				return KText::_('UPLOAD_SELECTION_NOT_A_FILE', 'This is not a file. Upload a file, or send the file record you got back from the upload.');
			}

			$path = self::resolveStoredFile($value, $this->id);

			if ($path === null) {
				return KText::_('UPLOAD_SELECTION_UNKNOWN_FILE', 'This file is not one of the files uploaded for this question. Please upload the file again.');
			}

			// The stored name carries the extension the customer's file had when it was uploaded
			$name = basename($path);

		}

		$fileExtension = strtolower((string) substr((string) strrchr($name, '.'), 1));
		if (!in_array($fileExtension, $validExtensions, true)) {
			return KText::sprintf('Files with extension %s are not allowed.', $fileExtension);
		}

		$fileMimeType = KenedoFileHelper::getMimeType($path);
		if ($fileMimeType) {
			if (!in_array($fileMimeType,$validMimeTypes)) {
				return KText::sprintf('Files with MIME type %s are not allowed.',$fileMimeType);
			}
		}

		if ($this->upload_size_mb != 0) {
			$validFileSizeBytes = $this->upload_size_mb * 1024 * 1024;
			if ( filesize($path) > $validFileSizeBytes ) {
				return KText::sprintf('File size is over the maximum of %s MB.', $this->upload_size_mb);
			}
		}

		return true;

	}

	function getComparableValue($selection) {

		if ($selection === null) {
			return null;
		}

		return ($selection) ? 1 : 0;

	}

	function getOutputValue($selection = null) {

		if ($selection === null) {
			$selection = ConfigboxConfiguration::getInstance()->getSelection($this->id);
		}

		if ($selection) {

			$fileInfo = json_decode($selection, true);

			if (is_array($fileInfo) && isset($fileInfo['name'])) {
				return self::cleanName($fileInfo['name']);
			}

			// A file asked for by its address and not downloaded (a what-if): the name the address ends in.
			$url = ConfigboxRemoteFileHelper::getDownloadUrl($selection);

			return ($url !== null) ? self::cleanName(basename((string) parse_url($url, PHP_URL_PATH))) : '';

		}

		return KText::_('No file uploaded');

	}

	protected function getSelectedField() {

		$field = parent::getSelectedField();
		$field->label = KText::_('File in %s');
		$field->kind = ConfigboxQuestionField::KIND_CHOICE;
		$field->choices = array('1' => KText::_('uploaded'));
		$field->emptyLabel = KText::_('not uploaded');
		$field->description = '"1" when a file was uploaded, "" when none was.';

		return $field;

	}

	/**
	 * A file is not a number: nothing of the selection goes into a formula.
	 */
	public function getCalcFields() {
		return $this->withoutField(parent::getCalcFields(), 'selected');
	}

	public function getFieldValue($key, $selection, $answerId = null, $selections = null) {

		if ($key === 'selected') {
			return ($selection === null || $selection === '') ? null : '1';
		}

		return parent::getFieldValue($key, $selection, $answerId, $selections);

	}

	/**
	 * The allowed extensions and the size limit, for clients validating before they write.
	 *
	 * @return array|null
	 */
	public function getConstraintHints() {

		$hints = array();

		if ((string) $this->upload_extensions !== '') {
			$hints['extensions'] = (string) $this->upload_extensions;
		}

		if ((string) $this->upload_size_mb !== '') {
			$hints['maxSizeMb'] = (float) $this->upload_size_mb;
		}

		return count($hints) ? $hints : null;

	}

}
