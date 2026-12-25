<?php
defined('CB_VALID_ENTRY') or die();

/**
 * MaxMind's database file of the store: what is installed, putting a new one in place from an upload or from MaxMind.
 *
 * WHERE. One file, <data store>/private/maxmind/GeoLite2-City.mmdb, whatever its edition: the name stores have been told
 * to copy it to by hand since 3.5.0, so a file put there over FTP keeps working.
 *
 * WHAT IS TAKEN. GeoLite2 or GeoIP2, City, Country or Enterprise, as .mmdb, .mmdb.gz or MaxMind's own .tar.gz. A new
 * file is unpacked beside the old one, opened and checked, and only then takes its place - lookups go on meanwhile and
 * a wrong file changes nothing.
 *
 * UPLOADS COME IN PIECES (addPiece()): the file has 30 to 130 MB, more than many servers take in one request.
 */
class ConfigboxGeolocationDatabase {

	const FILENAME = 'GeoLite2-City.mmdb';

	/** The largest file taken, packed and unpacked: 1 GiB */
	const MAX_BYTES = 1073741824;

	/** The largest piece of an upload the browser sends */
	const PIECE_BYTES = 4194304;

	/** Days after which MaxMind's licence asks for a newer GeoLite2 file */
	const STALE_DAYS = 30;

	/** Seconds the download from MaxMind may take */
	const DOWNLOAD_TIMEOUT = 280;

	const DOWNLOAD_URL = 'https://download.maxmind.com/geoip/databases/%s/download?suffix=tar.gz';

	/** @return string */
	public static function getDir() {
		return KenedoPlatform::p()->getDirDataStore().'/private/maxmind';
	}

	/** @return string */
	public static function getPath() {
		return self::getDir().'/'.self::FILENAME;
	}

	/**
	 * What MaxMind offers for download, with a licence key of the account.
	 * @return string[] edition => label
	 */
	public static function getEditions() {
		return array(
			'GeoLite2-City'    => KText::_('GEOLOCATION_EDITION_GEOLITE_CITY', 'GeoLite2 City (free)'),
			'GeoLite2-Country' => KText::_('GEOLOCATION_EDITION_GEOLITE_COUNTRY', 'GeoLite2 Country (free, smaller)'),
			'GeoIP2-City'      => KText::_('GEOLOCATION_EDITION_GEOIP_CITY', 'GeoIP2 City (paid)'),
			'GeoIP2-Country'   => KText::_('GEOLOCATION_EDITION_GEOIP_COUNTRY', 'GeoIP2 Country (paid, smaller)'),
		);
	}

	/**
	 * The installed file.
	 *
	 * @return array|null null for none; else type (GeoLite2-City), builtAt (unix time), bytes, stale (bool), problem
	 *                    ('' or why it cannot be read)
	 */
	public static function getInfo() {

		$path = self::getPath();
		clearstatcache(true, $path);

		if (!is_file($path)) {
			return null;
		}

		$info = array('type' => '', 'builtAt' => 0, 'bytes' => (int) filesize($path), 'stale' => false, 'problem' => '');

		try {
			$metadata = self::inspect($path);
			$info['type'] = $metadata['type'];
			$info['builtAt'] = $metadata['builtAt'];
			$info['stale'] = $metadata['builtAt'] < time() - self::STALE_DAYS * 86400;
		}
		catch (Exception $e) {
			$info['problem'] = $e->getMessage();
		}

		return $info;
	}

	/**
	 * @param string $path
	 * @return array type, builtAt
	 * @throws Exception When it is no database this shop can use
	 */
	protected static function inspect($path) {

		try {
			$reader = new MaxMind\Db\Reader($path);
			$metadata = $reader->metadata();
			$reader->get('8.8.8.8');
			$reader->close();
		}
		catch (Throwable $e) {
			throw new Exception(KText::_('GEOLOCATION_DB_NOT_MAXMIND', 'This is no MaxMind database, or the file is damaged. Take the file that ends in .mmdb or .tar.gz, not the CSV one.'));
		}

		$type = (string) $metadata->databaseType;

		if (!preg_match('/City|Country|Enterprise/', $type)) {
			throw new Exception(sprintf(KText::_('GEOLOCATION_DB_WRONG_TYPE', 'This is the database %s, which does not say where an address is. Take a City or Country database.'), $type));
		}

		return array('type' => $type, 'builtAt' => (int) $metadata->buildEpoch);
	}

	// ================================================================================================
	// Upload
	// ================================================================================================

	/**
	 * How much of the file the browser may send at once, below what this server takes in one request.
	 * @return int bytes
	 */
	public static function getPieceBytes() {

		$bytes = self::PIECE_BYTES;

		foreach (array('upload_max_filesize', 'post_max_size') as $name) {
			$limit = self::sizeToBytes((string) ini_get($name));
			if ($limit > 0) {
				$bytes = min($bytes, (int) ($limit * 0.8));
			}
		}

		return max(65536, $bytes);
	}

	/**
	 * @param string $size As in php.ini: 8M, 512K
	 * @return int
	 */
	protected static function sizeToBytes($size) {
		$units = array('k' => 1024, 'm' => 1048576, 'g' => 1073741824);
		$unit = strtolower(substr(trim($size), -1));
		return (int) $size * ($units[$unit] ?? 1);
	}

	/**
	 * Takes one piece of an upload; with the last one the database is checked and put in place.
	 *
	 * @param string $uploadId 32 hex characters the browser made up for this upload
	 * @param int $offset Where in the file the piece belongs
	 * @param int $total The file's size
	 * @param array $piece The entry of $_FILES
	 * @return bool Whether the upload is complete and the database in place
	 * @throws Exception In a sentence for the admin
	 */
	public static function addPiece($uploadId, $offset, $total, array $piece) {

		if (!preg_match('/^[a-f0-9]{32}$/', (string) $uploadId) || $offset < 0 || $total <= 0) {
			throw new Exception(KText::_('GEOLOCATION_UPLOAD_BROKEN', 'The upload was interrupted. Try it again.'));
		}

		if ($total > self::MAX_BYTES) {
			throw new Exception(KText::_('GEOLOCATION_UPLOAD_TOO_BIG', 'The file is too big for a City or Country database.'));
		}

		if ((int) ($piece['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK || !is_uploaded_file((string) ($piece['tmp_name'] ?? ''))) {
			throw new Exception(KText::_('GEOLOCATION_UPLOAD_BROKEN', 'The upload was interrupted. Try it again.'));
		}

		self::prepareDir();

		$path = self::getDir().'/upload-'.$uploadId.'.part';

		if ($offset === 0) {
			self::removeLeftovers();
		}

		clearstatcache(true, $path);

		// The pieces come one after the other; anything else is a mixed-up or repeated request
		if ((is_file($path) ? (int) filesize($path) : 0) !== (int) $offset || $offset + (int) filesize($piece['tmp_name']) > $total) {
			self::remove($path);
			throw new Exception(KText::_('GEOLOCATION_UPLOAD_BROKEN', 'The upload was interrupted. Try it again.'));
		}

		$from = fopen($piece['tmp_name'], 'rb');
		$to = @fopen($path, 'ab');
		$written = ($from && $to) ? stream_copy_to_stream($from, $to) : false;

		if ($from) {
			fclose($from);
		}
		if ($to) {
			fclose($to);
		}

		if ($written !== (int) filesize($piece['tmp_name'])) {
			self::remove($path);
			throw new Exception(self::notWritable());
		}

		if ($offset + $written < $total) {
			return false;
		}

		try {
			self::install($path);
		}
		finally {
			self::remove($path);
		}

		return true;
	}

	// ================================================================================================
	// Download
	// ================================================================================================

	/**
	 * Fetches the current file from MaxMind and puts it in place.
	 *
	 * @param string $edition A key of getEditions()
	 * @param string $accountId
	 * @param string $licenceKey
	 * @throws Exception In a sentence for the admin
	 */
	public static function download($edition, $accountId, $licenceKey) {

		if (!array_key_exists($edition, self::getEditions())) {
			$edition = 'GeoLite2-City';
		}

		if (trim((string) $accountId) === '' || trim((string) $licenceKey) === '') {
			throw new Exception(KText::_('GEOLOCATION_MAXMIND_ACCESS_MISSING', 'Enter the MaxMind account ID and the licence key.'));
		}

		if (!function_exists('curl_init')) {
			throw new Exception(KText::_('GEOLOCATION_NO_CURL', 'This server lacks the PHP extension curl, which the lookup needs.'));
		}

		self::prepareDir();
		self::removeLeftovers();

		@set_time_limit(self::DOWNLOAD_TIMEOUT + 60);
		ignore_user_abort(true);

		$path = self::getDir().'/download-'.bin2hex(random_bytes(16)).'.part';
		$file = @fopen($path, 'wb');

		if (!$file) {
			throw new Exception(self::notWritable());
		}

		try {

			// MaxMind redirects to its storage; curl gives the account data to the first host only
			$handle = curl_init(sprintf(self::DOWNLOAD_URL, $edition));
			curl_setopt_array($handle, array(
				CURLOPT_FILE => $file,
				CURLOPT_HTTPAUTH => CURLAUTH_BASIC,
				CURLOPT_USERPWD => trim((string) $accountId).':'.trim((string) $licenceKey),
				CURLOPT_FOLLOWLOCATION => true,
				CURLOPT_MAXREDIRS => 3,
				CURLOPT_PROTOCOLS => CURLPROTO_HTTPS,
				CURLOPT_REDIR_PROTOCOLS => CURLPROTO_HTTPS,
				CURLOPT_CONNECTTIMEOUT => 10,
				CURLOPT_TIMEOUT => self::DOWNLOAD_TIMEOUT,
			));
			$ok = curl_exec($handle);
			$status = (int) curl_getinfo($handle, CURLINFO_HTTP_CODE);
			$error = curl_error($handle);
			unset($handle);
			fclose($file);

			if ($status === 401 || $status === 403) {
				throw new Exception(KText::_('GEOLOCATION_DOWNLOAD_REFUSED', 'MaxMind refused the account ID or licence key, or your account does not include this database.'));
			}
			if ($status === 429) {
				throw new Exception(KText::_('GEOLOCATION_DOWNLOAD_LIMIT', 'MaxMind allows no more downloads today. Try it again tomorrow.'));
			}
			if ($ok === false || $status !== 200) {
				throw new Exception(sprintf(KText::_('GEOLOCATION_DOWNLOAD_FAILED', 'The download from MaxMind failed: %s'), ($error !== '') ? $error : 'HTTP '.$status));
			}

			self::install($path);
		}
		finally {
			self::remove($path);
		}
	}

	// ================================================================================================
	// Putting a file in place
	// ================================================================================================

	/**
	 * Unpacks, checks and installs a file. The file itself stays.
	 *
	 * @param string $source .mmdb, .mmdb.gz, .tar or .tar.gz - told by its content, not its name
	 * @throws Exception In a sentence for the admin; the installed database is untouched then
	 */
	public static function install($source) {

		self::prepareDir();
		$new = self::getDir().'/new-'.bin2hex(random_bytes(16)).'.part';

		try {

			self::unpack($source, $new);
			self::inspect($new);
			@chmod($new, 0664);

			if (!@rename($new, self::getPath())) {
				throw new Exception(self::notWritable());
			}
		}
		finally {
			self::remove($new);
		}
	}

	/**
	 * Writes the database in $source to $target. gzopen() reads packed and plain files alike.
	 *
	 * @param string $source
	 * @param string $target
	 * @throws Exception
	 */
	protected static function unpack($source, $target) {

		if (!function_exists('gzopen')) {
			throw new Exception(KText::_('GEOLOCATION_NO_ZLIB', 'This server lacks the PHP extension zlib, which unpacking the file needs.'));
		}

		$in = @gzopen($source, 'rb');
		$out = @fopen($target, 'wb');

		try {

			if (!$in || !$out) {
				throw new Exception(self::notWritable());
			}

			$head = self::read($in, 512);

			if (strlen($head) < 512 || substr($head, 257, 5) !== 'ustar') {
				// The database itself
				self::write($out, $head);
				$size = strlen($head);
				while (!gzeof($in)) {
					$data = gzread($in, 1048576);
					if ($data === false || $data === '') {
						break;
					}
					$size += strlen($data);
					if ($size > self::MAX_BYTES) {
						throw new Exception(KText::_('GEOLOCATION_UPLOAD_TOO_BIG', 'The file is too big for a City or Country database.'));
					}
					self::write($out, $data);
				}
				return;
			}

			// A tar archive: a header of 512 bytes per file, its content filled up to a multiple of 512. Only the
			// database is written, under our own name - the names in the archive are never used as paths.
			while (strlen($head) === 512 && trim($head, "\0") !== '') {

				$name = rtrim(substr($head, 0, 100), "\0");
				$size = octdec(trim(substr($head, 124, 12), " \0"));

				if ($size < 0 || $size > self::MAX_BYTES) {
					break;
				}

				$isDatabase = (substr($name, -5) === '.mmdb' && in_array($head[156], array('0', "\0"), true));
				$left = (int) $size;

				while ($left > 0) {
					$data = gzread($in, min(1048576, $left));
					if ($data === false || $data === '') {
						throw new Exception(KText::_('GEOLOCATION_DB_NOT_MAXMIND', 'This is no MaxMind database, or the file is damaged. Take the file that ends in .mmdb or .tar.gz, not the CSV one.'));
					}
					if ($isDatabase) {
						self::write($out, $data);
					}
					$left -= strlen($data);
				}

				if ($isDatabase) {
					return;
				}

				self::read($in, (512 - $size % 512) % 512);
				$head = self::read($in, 512);
			}

			throw new Exception(KText::_('GEOLOCATION_DB_NOT_MAXMIND', 'This is no MaxMind database, or the file is damaged. Take the file that ends in .mmdb or .tar.gz, not the CSV one.'));
		}
		finally {
			if ($in) {
				gzclose($in);
			}
			if ($out) {
				fclose($out);
			}
		}
	}

	/**
	 * @param resource $in
	 * @param int $bytes
	 * @return string Shorter at the end of the file
	 */
	protected static function read($in, $bytes) {
		$data = '';
		while (strlen($data) < $bytes && !gzeof($in)) {
			$more = gzread($in, $bytes - strlen($data));
			if ($more === false || $more === '') {
				break;
			}
			$data .= $more;
		}
		return $data;
	}

	/**
	 * @param resource $out
	 * @param string $data
	 * @throws Exception When the disk is full
	 */
	protected static function write($out, $data) {
		if (fwrite($out, $data) !== strlen($data)) {
			throw new Exception(self::notWritable());
		}
	}

	/** @throws Exception */
	protected static function prepareDir() {
		$dir = self::getDir();
		if (!is_dir($dir)) {
			@mkdir($dir, 0777, true);
			clearstatcache(true, $dir);
		}
		if (!is_dir($dir) || !is_writable($dir)) {
			throw new Exception(self::notWritable());
		}
	}

	/** @return string */
	protected static function notWritable() {
		return sprintf(KText::_('GEOLOCATION_DB_NOT_WRITABLE', 'The file could not be written. Check that the folder %s is writable and the disk has space.'), self::getDir());
	}

	/** Files of uploads and downloads nobody finished */
	protected static function removeLeftovers() {
		foreach (glob(self::getDir().'/*.part') ?: array() as $path) {
			if (preg_match('/^(upload|download|new)-[a-f0-9]{32}\.part$/', basename($path)) && (int) @filemtime($path) < time() - 3600) {
				self::remove($path);
			}
		}
	}

	/** @param string $path */
	protected static function remove($path) {
		if (is_file($path)) {
			@unlink($path);
		}
	}

}
