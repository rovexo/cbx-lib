<?php
defined('CB_VALID_ENTRY') or die();

/**
 * Why a download was refused, as a code next to the sentence - so the caller can tell "the address
 * is not allowed" from "the file is too big" without reading the words.
 */
class ConfigboxRemoteFileException extends Exception {

	const BAD_URL = 'bad_url';
	const NOT_ALLOWED = 'address_not_allowed';
	const UNREACHABLE = 'not_reachable';
	const TOO_BIG = 'too_big';
	const WRONG_TYPE = 'wrong_type';

	/** @var string One of the constants above */
	protected $reason;

	/**
	 * @param string $reason
	 * @param string $message
	 */
	public function __construct($reason, $message) {
		parent::__construct($message);
		$this->reason = $reason;
	}

	/**
	 * @return string
	 */
	public function getReason() {
		return $this->reason;
	}

}

/**
 * Downloads a file from an address somebody else chose - an AI agent answering an upload question
 * with a URL - into a temporary file, and refuses every address that is not on the public internet.
 *
 * The request is the risk, not the file: this runs on the store's server, inside its network, so a
 * URL is an instruction to make a request on the store's behalf. What closes that:
 *
 *   - http and https only, no user:password@ part, no port below 1024 other than 80 and 443;
 *   - the host is resolved HERE and every address it has is checked: loopback, private, link-local
 *     (the cloud metadata block), carrier-grade NAT, multicast and the other reserved ranges are
 *     refused, IPv4 and IPv6 alike, and an IPv4 address wrapped in an IPv6 one is unwrapped first;
 *   - the connection goes to the address that was checked (CURLOPT_RESOLVE), so a name that
 *     answers differently the second time cannot slip in between;
 *   - redirects are followed by hand, at most MAX_REDIRECTS of them, each one checked like the first;
 *   - one deadline for the whole download, and the transfer stops when it passes the size cap.
 *
 * ConfigboxImageFetchHelper does the same for catalog images in the back office; this one is for
 * files of any type, writes to disk instead of memory and takes its size cap from the caller.
 *
 * THE SITE'S OWN ADDRESS. A store reaches itself over a loopback or private address, so its own
 * files are refused like anything else in its network - which is right in production. The E2E suite
 * serves its fixture files from the site, so the system variable OWN_HOST_VAR lets the site's own
 * host name through (and nothing else). It is off unless the test automation controller sets it.
 *
 * @see ConfigboxQuestionUpload::takeFromUrl   the caller
 */
class ConfigboxRemoteFileHelper {

	/** Seconds for the whole download, redirects included. */
	const TIMEOUT = 15;

	const CONNECT_TIMEOUT = 8;

	const MAX_REDIRECTS = 3;

	/** The cap when the caller names none: 20 MiB. */
	const DEFAULT_MAX_BYTES = 20971520;

	/** System variable; '1' lets the site download from its own host name. Test automation only. */
	const OWN_HOST_VAR = 'remote_file_allow_own_host';

	/**
	 * The ranges nothing is fetched from. IPv4 first, IPv6 after.
	 *
	 * @var string[]
	 */
	protected static $blockedRanges = array(
		'0.0.0.0/8',          // "this network"
		'10.0.0.0/8',         // private
		'100.64.0.0/10',      // carrier-grade NAT
		'127.0.0.0/8',        // loopback
		'169.254.0.0/16',     // link-local, cloud metadata
		'172.16.0.0/12',      // private
		'192.0.0.0/24',       // protocol assignments
		'192.0.2.0/24',       // documentation
		'192.88.99.0/24',     // 6to4 relay
		'192.168.0.0/16',     // private
		'198.18.0.0/15',      // benchmarking
		'198.51.100.0/24',    // documentation
		'203.0.113.0/24',     // documentation
		'224.0.0.0/4',        // multicast
		'240.0.0.0/4',        // reserved, broadcast
		'::/128',             // unspecified
		'::1/128',            // loopback
		'64:ff9b:1::/48',     // local-use NAT64
		'100::/64',           // discard
		'2001:db8::/32',      // documentation
		'fc00::/7',           // unique local
		'fe80::/10',          // link-local
		'fec0::/10',          // site-local (deprecated)
		'ff00::/8',           // multicast
	);

	/**
	 * The address in a selection that asks for a download: {"url": "https://…"} and nothing that
	 * names a stored file. A stored upload record has a `url` too (the file's address in this store) -
	 * and a `path`, which is what tells the two apart.
	 *
	 * Here and not on ConfigboxQuestionUpload, because the question type classes are loaded with a
	 * question of the type and this is asked where none may have been loaded (the activity log).
	 *
	 * @param string|array $selection
	 * @return string|null The address, or null when the selection is not that form
	 */
	public static function getDownloadUrl($selection) {

		$data = is_array($selection) ? $selection : json_decode((string) $selection, true);

		if (!is_array($data) || !isset($data['url']) || !is_string($data['url']) || isset($data['path'])) {
			return null;
		}

		return trim($data['url']);

	}

	/**
	 * Downloads the file behind a URL into a temporary file. The caller unlinks `path` when done.
	 *
	 * @param string $url
	 * @param int    $maxBytes Stop reading past this many bytes; 0 for the default
	 * @return array{path: string, size: int, url: string} `url` is where the file finally came from
	 * @throws ConfigboxRemoteFileException with the reason and a sentence saying what went wrong
	 */
	public static function download($url, $maxBytes = 0) {

		if (!function_exists('curl_init')) {
			throw new ConfigboxRemoteFileException(ConfigboxRemoteFileException::UNREACHABLE, 'This store\'s server cannot download files (no cURL extension).');
		}

		$maxBytes = ((int) $maxBytes > 0) ? (int) $maxBytes : self::DEFAULT_MAX_BYTES;
		$deadline = microtime(true) + self::TIMEOUT;
		$current = trim((string) $url);
		$redirects = 0;

		$temp = tempnam(sys_get_temp_dir(), 'cbx-remote-');

		if ($temp === false) {
			throw new ConfigboxRemoteFileException(ConfigboxRemoteFileException::UNREACHABLE, 'The store could not create a temporary file for the download.');
		}

		try {

			while (true) {

				$target = self::checkUrl($current);

				$location = self::request($target, $temp, $maxBytes, $deadline);

				if ($location === '') {
					break;
				}

				if (++$redirects > self::MAX_REDIRECTS) {
					throw new ConfigboxRemoteFileException(ConfigboxRemoteFileException::UNREACHABLE, 'That address redirects more than '.self::MAX_REDIRECTS.' times. Give the address of the file itself.');
				}

				// Against the hop it came from, so that the next check is of the right address.
				$current = self::resolveLocation($target['url'], $location);

			}

			clearstatcache(true, $temp);
			$size = (int) filesize($temp);

			if ($size === 0) {
				throw new ConfigboxRemoteFileException(ConfigboxRemoteFileException::UNREACHABLE, 'That address returned an empty file.');
			}

			return array('path' => $temp, 'size' => $size, 'url' => $current);

		}
		catch (Exception $e) {
			@unlink($temp);
			throw $e;
		}

	}

	/**
	 * The checks that need no network: a well-formed http(s) URL with a host, no credentials and a
	 * port a web server listens on.
	 *
	 * @param string $url
	 * @return array{url: string, scheme: string, host: string, port: int}
	 * @throws ConfigboxRemoteFileException
	 */
	public static function parseUrl($url) {

		$url = trim((string) $url);

		// A control character or a space has no business in a URL, and is how a header gets smuggled.
		if ($url === '' || strlen($url) > 2000 || preg_match('/[\x00-\x20\x7f]/', $url)) {
			throw new ConfigboxRemoteFileException(ConfigboxRemoteFileException::BAD_URL, 'That is not an address the store can download from. It takes a complete one, like https://example.com/logo.png.');
		}

		$parts = parse_url($url);

		if (!is_array($parts) || empty($parts['scheme']) || empty($parts['host'])) {
			throw new ConfigboxRemoteFileException(ConfigboxRemoteFileException::BAD_URL, 'That is not an address the store can download from. It takes a complete one, like https://example.com/logo.png.');
		}

		$scheme = strtolower($parts['scheme']);

		if ($scheme !== 'http' && $scheme !== 'https') {
			throw new ConfigboxRemoteFileException(ConfigboxRemoteFileException::BAD_URL, 'The store downloads over http or https only, and that address is "'.$scheme.'".');
		}

		if (isset($parts['user']) || isset($parts['pass'])) {
			throw new ConfigboxRemoteFileException(ConfigboxRemoteFileException::BAD_URL, 'The address carries a user name or password. The store does not download from addresses with credentials in them.');
		}

		// An IPv6 literal comes in brackets; a trailing dot is the same host.
		$host = rtrim(strtolower(trim($parts['host'], '[]')), '.');

		if ($host === '') {
			throw new ConfigboxRemoteFileException(ConfigboxRemoteFileException::BAD_URL, 'That address names no host.');
		}

		// 2130706433, 0x7f.1, 017700000001: other spellings of an IP address that some resolvers read
		// and a check on the dotted form would miss. A host made of digits is no host name.
		if (!filter_var($host, FILTER_VALIDATE_IP) && preg_match('/^(0x[0-9a-f]*|[0-9]+)(\.(0x[0-9a-f]*|[0-9]+))*$/', $host)) {
			throw new ConfigboxRemoteFileException(ConfigboxRemoteFileException::NOT_ALLOWED, 'The store does not download from "'.$host.'": that is a number, not a host name.');
		}

		$port = isset($parts['port']) ? (int) $parts['port'] : ($scheme === 'https' ? 443 : 80);

		if ($port !== 80 && $port !== 443 && $port < 1024) {
			throw new ConfigboxRemoteFileException(ConfigboxRemoteFileException::NOT_ALLOWED, 'The store does not download from port '.$port.'.');
		}

		return array('url' => $url, 'scheme' => $scheme, 'host' => $host, 'port' => $port);

	}

	/**
	 * Where a file came from, as it is shown and logged: host and path. The query string is left out -
	 * a signed link carries its secret there.
	 *
	 * @param string $url
	 * @return string
	 */
	public static function describeSource($url) {

		$parts = parse_url(trim((string) $url));

		if (!is_array($parts) || empty($parts['host'])) {
			return '';
		}

		$path = isset($parts['path']) ? $parts['path'] : '';

		return substr(strtolower($parts['host']).$path, 0, 200);

	}

	/**
	 * What the bytes of a file are, by the file itself.
	 *
	 * @param string $path
	 * @return string '' when it cannot be told
	 */
	public static function sniffMimeType($path) {

		$mime = KenedoFileHelper::getMimeType($path);

		return $mime ? strtolower(trim((string) $mime)) : '';

	}

	/**
	 * @param string $address An IPv4 or IPv6 address
	 * @return bool Whether it is on the public internet
	 */
	public static function isPublicAddress($address) {

		$packed = @inet_pton((string) $address);

		if ($packed === false) {
			return false;
		}

		// An IPv4 address inside an IPv6 one is judged as the IPv4 address it is: IPv4-mapped
		// (::ffff:a.b.c.d), IPv4-compatible (::a.b.c.d), NAT64 (64:ff9b::a.b.c.d) and 6to4 (2002:AABB:CCDD::).
		if (strlen($packed) === 16) {

			$embedded = null;

			if (substr($packed, 0, 12) === str_repeat("\x00", 10)."\xff\xff"
				|| (substr($packed, 0, 12) === str_repeat("\x00", 12) && substr($packed, 12) !== "\x00\x00\x00\x00" && substr($packed, 12) !== "\x00\x00\x00\x01")
				|| substr($packed, 0, 12) === "\x00\x64\xff\x9b".str_repeat("\x00", 8)) {
				$embedded = substr($packed, 12);
			}
			elseif (substr($packed, 0, 2) === "\x20\x02") {
				$embedded = substr($packed, 2, 4);
			}

			if ($embedded !== null && !self::isPublicAddress(inet_ntop($embedded))) {
				return false;
			}

		}

		foreach (self::$blockedRanges as $range) {
			if (self::isInRange($packed, $range)) {
				return false;
			}
		}

		return true;

	}

	/**
	 * @param string $packed An address as inet_pton() gives it
	 * @param string $range  CIDR notation
	 * @return bool
	 */
	protected static function isInRange($packed, $range) {

		list($network, $bits) = explode('/', $range);

		$network = inet_pton($network);
		$bits = (int) $bits;

		if (strlen($network) !== strlen($packed)) {
			return false;
		}

		$bytes = intdiv($bits, 8);
		$rest = $bits % 8;

		if ($bytes > 0 && substr($packed, 0, $bytes) !== substr($network, 0, $bytes)) {
			return false;
		}

		if ($rest === 0) {
			return true;
		}

		$mask = (0xff << (8 - $rest)) & 0xff;

		return (ord($packed[$bytes]) & $mask) === (ord($network[$bytes]) & $mask);

	}

	/**
	 * Parses a URL, resolves its host and refuses what is not a public address.
	 *
	 * @param string $url
	 * @return array{url: string, scheme: string, host: string, port: int, ip: string}
	 * @throws ConfigboxRemoteFileException
	 */
	/**
	 * The same check for a URL another part of the store fetches (a system's key set): host on the
	 * public internet, every address it resolves to.
	 *
	 * @param string $url
	 * @return array parseUrl() plus `ip`, the address to connect to (pin it - no second lookup)
	 * @throws ConfigboxRemoteFileException
	 */
	public static function checkPublicUrl($url) {
		return self::checkUrl($url);
	}

	protected static function checkUrl($url) {

		$target = self::parseUrl($url);

		$isLiteral = (bool) filter_var($target['host'], FILTER_VALIDATE_IP);

		$addresses = $isLiteral ? array($target['host']) : self::resolve($target['host']);

		if (!count($addresses)) {
			throw new ConfigboxRemoteFileException(ConfigboxRemoteFileException::UNREACHABLE, 'The store cannot reach "'.$target['host'].'": the name does not resolve to an address.');
		}

		// The site's own host name, and only when test automation switched it on. Never a literal address.
		$ownHost = (!$isLiteral && self::isOwnHostAllowed($target['host']));

		if (!$ownHost) {

			foreach ($addresses as $address) {

				// EVERY address has to pass: a name with a public and a private address would otherwise
				// be a way to the private one.
				if (!self::isPublicAddress($address)) {
					throw new ConfigboxRemoteFileException(ConfigboxRemoteFileException::NOT_ALLOWED,
						'The address is not allowed: "'.$target['host'].'" is not on the public internet. The store does not download from loopback, private, link-local or reserved addresses.');
				}

			}

		}

		$target['ip'] = $addresses[0];

		return $target;

	}

	/**
	 * Whether the host is this site's own and the test switch is on.
	 *
	 * @param string $host
	 * @return bool
	 */
	protected static function isOwnHostAllowed($host) {

		if ((string) ConfigboxSystemVars::getVar(self::OWN_HOST_VAR) !== '1') {
			return false;
		}

		$own = isset($_SERVER['HTTP_HOST']) ? (string) $_SERVER['HTTP_HOST'] : '';
		$own = strtolower((string) preg_replace('/:\d+$/', '', $own));

		return ($own !== '' && $own === strtolower($host));

	}

	/**
	 * Every address a host name has: what the server's own resolver says (the one the connection
	 * would use, hosts file included), then the A and AAAA records.
	 *
	 * @param string $host
	 * @return string[]
	 */
	protected static function resolve($host) {

		$addresses = array();

		$system = @gethostbynamel($host);

		if (is_array($system)) {
			$addresses = $system;
		}

		foreach (array(DNS_A, DNS_AAAA) as $type) {

			$records = @dns_get_record($host, $type);

			if (!is_array($records)) {
				continue;
			}

			foreach ($records as $record) {
				if (!empty($record['ip'])) {
					$addresses[] = $record['ip'];
				}
				if (!empty($record['ipv6'])) {
					$addresses[] = $record['ipv6'];
				}
			}

		}

		return array_values(array_unique($addresses));

	}

	/**
	 * One hop, written to the temporary file. Returns the Location to follow, or '' when the file is there.
	 *
	 * @param array  $target   From checkUrl()
	 * @param string $temp     The file to write to (truncated first)
	 * @param int    $maxBytes
	 * @param float  $deadline microtime() by which everything must be done
	 * @return string
	 * @throws ConfigboxRemoteFileException
	 */
	protected static function request(array $target, $temp, $maxBytes, $deadline) {

		$remaining = (int) ceil($deadline - microtime(true));

		if ($remaining < 1) {
			throw new ConfigboxRemoteFileException(ConfigboxRemoteFileException::UNREACHABLE, 'The download took longer than '.self::TIMEOUT.' seconds, so the store stopped it.');
		}

		$file = fopen($temp, 'wb');

		if (!$file) {
			throw new ConfigboxRemoteFileException(ConfigboxRemoteFileException::UNREACHABLE, 'The store could not write the download to a temporary file.');
		}

		$written = 0;
		$tooBig = false;

		// An IPv6 address goes into the pin in brackets.
		$pin = (strpos($target['ip'], ':') !== false) ? '['.$target['ip'].']' : $target['ip'];

		$handle = curl_init();

		curl_setopt_array($handle, array(
			CURLOPT_URL            => $target['url'],
			CURLOPT_HEADER         => false,
			// By hand, so that every hop is checked - see the class docblock.
			CURLOPT_FOLLOWLOCATION => false,
			CURLOPT_TIMEOUT        => $remaining,
			CURLOPT_CONNECTTIMEOUT => min(self::CONNECT_TIMEOUT, $remaining),
			CURLOPT_SSL_VERIFYPEER => true,
			CURLOPT_SSL_VERIFYHOST => 2,
			CURLOPT_PROTOCOLS      => CURLPROTO_HTTP | CURLPROTO_HTTPS,
			CURLOPT_USERAGENT      => 'ConfigBox file download',
			// The address that was checked is the address that is connected to.
			CURLOPT_RESOLVE        => array($target['host'].':'.$target['port'].':'.$pin),
			CURLOPT_HEADERFUNCTION => function ($handle, $line) use (&$tooBig, $maxBytes) {

				// A server that says up front that the file is too big is believed.
				if (preg_match('/^content-length:\s*(\d+)/i', $line, $match) && (float) $match[1] > $maxBytes) {
					$status = (int) curl_getinfo($handle, CURLINFO_RESPONSE_CODE);
					if ($status === 200) {
						$tooBig = true;
						return 0;
					}
				}

				return strlen($line);

			},
			CURLOPT_WRITEFUNCTION  => function ($handle, $chunk) use ($file, &$written, &$tooBig, $maxBytes) {

				// Only the file itself is kept: the body of a redirect or an error page is not.
				if ((int) curl_getinfo($handle, CURLINFO_RESPONSE_CODE) !== 200) {
					return strlen($chunk);
				}

				$written += strlen($chunk);

				if ($written > $maxBytes) {
					$tooBig = true;
					// Less than the chunk length aborts the transfer.
					return 0;
				}

				return fwrite($file, $chunk);

			},
		));

		$ok = curl_exec($handle);
		$status = (int) curl_getinfo($handle, CURLINFO_RESPONSE_CODE);
		$errorNumber = curl_errno($handle);
		$error = curl_error($handle);
		$location = (string) curl_getinfo($handle, CURLINFO_REDIRECT_URL);

		curl_close($handle);
		fclose($file);

		if ($tooBig) {
			throw new ConfigboxRemoteFileException(ConfigboxRemoteFileException::TOO_BIG,
				'The file is too big: it is larger than the '.self::formatSize($maxBytes).' this question takes, so the store stopped downloading it.');
		}

		if ($ok === false) {

			if ($errorNumber === CURLE_OPERATION_TIMEDOUT) {
				throw new ConfigboxRemoteFileException(ConfigboxRemoteFileException::UNREACHABLE, 'The file is not reachable: the download took longer than '.self::TIMEOUT.' seconds, so the store stopped it.');
			}

			throw new ConfigboxRemoteFileException(ConfigboxRemoteFileException::UNREACHABLE, 'The file is not reachable: '.($error !== '' ? $error : 'the request failed').'.');
		}

		if ($status >= 300 && $status < 400) {

			if ($location === '') {
				throw new ConfigboxRemoteFileException(ConfigboxRemoteFileException::UNREACHABLE, 'The file is not reachable: the address answered with a redirect that names no destination.');
			}

			return $location;

		}

		if ($status !== 200) {
			throw new ConfigboxRemoteFileException(ConfigboxRemoteFileException::UNREACHABLE, 'The file is not reachable: the address answered with HTTP '.$status.'. It has to be downloadable without signing in.');
		}

		return '';

	}

	/**
	 * @param string $base     The URL the redirect came from
	 * @param string $location Absolute or relative
	 * @return string
	 */
	protected static function resolveLocation($base, $location) {

		if (parse_url($location, PHP_URL_SCHEME)) {
			return $location;
		}

		$parts = parse_url($base);
		$root = $parts['scheme'].'://'.$parts['host'].(isset($parts['port']) ? ':'.$parts['port'] : '');

		if (strpos($location, '//') === 0) {
			return $parts['scheme'].':'.$location;
		}

		if (strpos($location, '/') === 0) {
			return $root.$location;
		}

		$path = isset($parts['path']) ? $parts['path'] : '/';

		return $root.substr($path, 0, strrpos($path, '/') + 1).$location;

	}

	/**
	 * @param int $bytes
	 * @return string e.g. "5 MB"
	 */
	public static function formatSize($bytes) {

		if ($bytes < 1048576) {
			return max(1, (int) round($bytes / 1024)).' KB';
		}

		return rtrim(rtrim(number_format($bytes / 1048576, 1, '.', ''), '0'), '.').' MB';
	}

}
