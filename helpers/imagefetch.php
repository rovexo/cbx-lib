<?php
defined('CB_VALID_ENTRY') or die();

/**
 * Fetches an image from a URL somebody else chose, safely enough to put on a product.
 *
 * THE THREAT IS NOT THE IMAGE, IT IS THE REQUEST. This runs on the store's own server, inside its
 * own network, with whatever the firewall lets that server reach - so a URL is an instruction to
 * make an outbound request on the store's behalf, and the caller supplying it may be a model acting
 * on a URL it read somewhere. Left unguarded that is a server-side request forgery hole: the classic
 * target is a cloud metadata endpoint on 169.254.169.254, which answers plain HTTP with the
 * machine's credentials and cares not at all that the caller wanted a picture.
 *
 * So four things happen here, and each closes a hole the others do not:
 *
 *   1. THE ADDRESS IS CHECKED, NOT THE HOSTNAME. A name resolves to an address, and only the address
 *      says whether it is on the public internet. The resolved IP is checked and then PINNED for the
 *      connection (CURLOPT_RESOLVE), so a name that answers publicly on the first lookup and
 *      privately on the second - DNS rebinding - cannot slip between the check and the connect.
 *   2. REDIRECTS ARE FOLLOWED BY HAND. CURLOPT_FOLLOWLOCATION gives no hook on the intermediate
 *      hops, so a URL that passes every check and then 302s to the metadata endpoint would sail
 *      through. Each hop is re-resolved and re-checked, under a hop cap.
 *   3. THE BYTES DECIDE WHAT THE FILE IS. A Content-Type header is a claim by whoever served it.
 *      getimagesize() reading the actual bytes is not. Whether the target field TAKES that kind of
 *      file is the field's own call, by its own allow lists - see assertFitsProperty().
 *   4. THE SIZE IS CAPPED WHILE IT DOWNLOADS, not after. A server that streams for ever should not
 *      be able to fill the disk before anyone notices.
 *
 * An optional host allowlist (system var `image_fetch_host_allowlist`) narrows it further for stores
 * that want to. Empty means any PUBLIC host, which is the default and is not the same as "any host".
 *
 * @see ConfigboxMcpHelper::toolAttachImage    the URL caller
 * @see ConfigboxAssistantUploadHelper::store  inspect() and the field check, for a file the admin uploaded
 */
class ConfigboxImageFetchHelper {

	/** Matches the editor upload's ceiling - the same pictures land in the same places. */
	const MAX_BYTES = 20971520;

	/** Seconds for the whole fetch, and for the connect alone. */
	const TIMEOUT = 20;
	const CONNECT_TIMEOUT = 8;

	/** How many redirects to follow before giving up. */
	const MAX_HOPS = 4;

	/** The system var a store may narrow the reachable hosts with. */
	const ALLOWLIST_VAR = 'image_fetch_host_allowlist';

	/**
	 * What the bytes may turn out to be at all, as IMAGETYPE_* => extension.
	 *
	 * NOT WHAT A FIELD TAKES. This is only the set of raster formats getimagesize() can identify, and
	 * it is deliberately wider than any one field: which of them a given field accepts is decided by
	 * that field's own allowedExtensions and allowedMimeTypes, in assertFitsProperty(). A list here
	 * that tried to be both used to accept WebP - which no image field lists - and so fetched a file
	 * only for the store to refuse it afterwards with a message about a MIME type.
	 *
	 * SVG is absent on purpose, although one field lists it: it is markup that can carry script, and
	 * getimagesize() cannot read it anyway. An SVG goes through the admin's own upload form or not at all.
	 *
	 * @return array<int, string>
	 */
	public static function getAcceptedTypes() {
		return array(
			IMAGETYPE_JPEG    => 'jpg',
			IMAGETYPE_PNG     => 'png',
			IMAGETYPE_GIF     => 'gif',
			IMAGETYPE_WEBP    => 'webp',
			IMAGETYPE_BMP     => 'bmp',
			IMAGETYPE_TIFF_II => 'tif',
			IMAGETYPE_TIFF_MM => 'tif',
		);
	}

	/**
	 * Reads what a file on this server really is, from its bytes.
	 *
	 * @param string $path     A file on this server
	 * @param string $nameHint A URL or an uploaded file's name. Only the name is taken from it, never the extension.
	 * @return array{tmp_name: string, name: string, size: int, error: int, type: string, mime: string, width: int, height: int}
	 * @throws Exception when the bytes are not an image this helper can identify
	 */
	public static function inspect($path, $nameHint) {

		$info = @getimagesize($path);
		$accepted = self::getAcceptedTypes();

		// THE BYTES, NOT THE NAME OR THE HEADER. getimagesize either reads a real image header or it
		// does not; a name or a Content-Type is a claim anyone can make.
		if (!$info || empty($info[2]) || !isset($accepted[$info[2]])) {
			throw new Exception('That is not an image I can use. I accept '.implode(', ', array_unique(array_values($accepted)))
				.', and I check the file itself rather than trusting what it is called.');
		}

		return array(
			'tmp_name' => $path,
			'name'     => self::nameFrom($nameHint, $accepted[$info[2]]),
			'size'     => (int) filesize($path),
			'error'    => 0,
			'type'     => $accepted[$info[2]],
			'mime'     => self::detectMimeType($path, $info),
			'width'    => (int) $info[0],
			'height'   => (int) $info[1],
		);

	}

	/**
	 * Refuses an image the target field would not take - by THAT FIELD'S allow lists, before anything
	 * is stored.
	 *
	 * WHY THE FIELD DECIDES. Image fields genuinely differ: a product image takes jpg, gif, tif, bmp
	 * and png, an option picker image only jpg and png. Their `allowedExtensions`, `allowedMimeTypes`
	 * and `maxFileSizeKb` are what an administrator's own upload of the same file is checked against,
	 * so they are what this checks - earlier, all at once, and in a sentence a model can act on rather
	 * than a validation failure from somewhere inside the store.
	 *
	 * STRICTER THAN THE PROPERTY IN ONE RESPECT. KenedoPropertyImage::check() skips the MIME test when
	 * the server has no fileinfo extension. That is a defensible default for a form an administrator is
	 * looking at; it is not one for a file a model picked. detectMimeType() falls back to the type
	 * getimagesize() read from the same bytes, so the MIME list is always applied.
	 *
	 * The file's `name` takes the field's own spelling of the extension (jpeg where a field lists only
	 * jpeg), because the property's check reads the extension from the name.
	 *
	 * @param KenedoProperty $property The target field, an image or a file
	 * @param array $file From inspect(), by reference
	 * @return void
	 * @throws Exception naming every way the image does not fit, at once
	 */
	public static function assertFitsProperty(KenedoProperty $property, array &$file) {

		$label      = (string) $property->getPropertyDefinition('label', $property->getPropertyDefinition('name', ''));
		$extensions = array_values(array_unique(array_map('strtolower', (array) $property->getPropertyDefinition('allowedExtensions', array()))));
		$mimeTypes  = array_values(array_unique(array_map('strtolower', (array) $property->getPropertyDefinition('allowedMimeTypes', array()))));
		$maxKb      = (int) $property->getPropertyDefinition('maxFileSizeKb', 0);

		// A field that declares neither list takes what every browser shows: a store can always narrow
		// a field in its definition, but nothing here should widen one past the common web formats.
		if (!$extensions && !$mimeTypes) {
			$extensions = array('jpg', 'jpeg', 'png', 'gif', 'webp');
		}

		$problems = array();

		if ($extensions) {

			$fitting = array_values(array_intersect(self::getExtensionSpellings($file['type']), $extensions));

			if (!$fitting) {
				$problems[] = 'it is a '.strtoupper($file['type']).' file, and the field takes '.implode(', ', $extensions);
			}
			else {
				$file['name'] = pathinfo($file['name'], PATHINFO_FILENAME).'.'.$fitting[0];
			}

		}

		if ($mimeTypes && ($file['mime'] === '' || !in_array($file['mime'], $mimeTypes, true))) {
			$problems[] = 'its MIME type is '.($file['mime'] !== '' ? $file['mime'] : 'unreadable').', and the field takes '.implode(', ', $mimeTypes);
		}

		if ($maxKb > 0 && (int) $file['size'] > $maxKb * 1024) {
			$problems[] = 'it is '.(int) ceil($file['size'] / 1024).' KB, and the field takes at most '.$maxKb.' KB';
		}

		if ($problems) {
			$noun = !empty($file['width']) ? 'image' : 'file';
			throw new Exception('The "'.$label.'" field does not take this '.$noun.': '.implode('; ', $problems).'. Nothing was stored.');
		}

	}

	/**
	 * The ways a field may spell the extension of a type - a field listing only "jpeg" still takes a JPEG.
	 *
	 * @param string $type As getAcceptedTypes() names it
	 * @return string[]
	 */
	protected static function getExtensionSpellings($type) {

		$spellings = array(
			'jpg' => array('jpg', 'jpeg'),
			'tif' => array('tif', 'tiff'),
		);

		return isset($spellings[$type]) ? $spellings[$type] : array($type);

	}

	/**
	 * The file's MIME type as its bytes say - never skipped.
	 *
	 * @param string $path
	 * @param array $info What getimagesize() returned for the same file
	 * @return string Lower case, '' only if neither source could tell
	 */
	protected static function detectMimeType($path, array $info) {

		$mime = KenedoFileHelper::getMimeType($path);

		// No fileinfo extension on this server. getimagesize() derived a MIME type from the header it
		// just parsed, which is the same evidence - not a guess from a name.
		if (!$mime && !empty($info['mime'])) {
			$mime = $info['mime'];
		}

		return strtolower(trim((string) $mime));

	}

	/**
	 * Downloads an image to a temporary file and hands back what an upload would have looked like.
	 *
	 * The caller must unlink `tmp_name` when it is done, exactly as with a real upload.
	 *
	 * @param string $url
	 * @return array{tmp_name: string, name: string, size: int, error: int, type: string, mime: string, width: int, height: int}
	 * @throws Exception with a sentence saying which check refused it
	 */
	public static function fetch($url) {

		if (!function_exists('curl_init')) {
			throw new Exception('This server has no cURL extension, so it cannot fetch an image from a URL. Upload the file in the administration instead.');
		}

		$hops = 0;
		$current = trim((string) $url);
		$body = null;

		while (true) {

			$target = self::checkUrl($current);

			$result = self::request($target);

			if ($result['redirect'] !== '') {

				if (++$hops > self::MAX_HOPS) {
					throw new Exception('That URL redirects more than '.self::MAX_HOPS.' times. Give me the address of the image itself.');
				}

				// Relative Locations are legal and common. Resolving them against the hop we are ON,
				// not against the original URL, is what makes the next check the right one.
				$current = self::resolveLocation($target['url'], $result['redirect']);

				continue;

			}

			$body = $result['body'];

			break;

		}

		return self::acceptBytes($body, $current);

	}

	/**
	 * Parses a URL, resolves it, and refuses everything that is not a public HTTP(S) address.
	 *
	 * @param string $url
	 * @return array{url: string, host: string, ip: string, port: int, scheme: string}
	 * @throws Exception
	 */
	protected static function checkUrl($url) {

		$parts = parse_url($url);

		if (!$parts || empty($parts['host']) || empty($parts['scheme'])) {
			throw new Exception('"'.$url.'" is not a URL I can fetch. It needs a scheme and a host, like https://example.com/picture.jpg.');
		}

		$scheme = strtolower($parts['scheme']);

		if ($scheme !== 'http' && $scheme !== 'https') {
			throw new Exception('I only fetch over http or https, and that URL is "'.$scheme.'".');
		}

		$host = $parts['host'];
		$port = isset($parts['port']) ? (int) $parts['port'] : ($scheme === 'https' ? 443 : 80);

		self::assertHostAllowed($host);

		$ip = self::resolvePublicAddress($host);

		return array('url' => $url, 'host' => $host, 'ip' => $ip, 'port' => $port, 'scheme' => $scheme);

	}

	/**
	 * @param string $host
	 * @throws Exception when the store keeps an allowlist and this host is not on it
	 */
	protected static function assertHostAllowed($host) {

		$configured = (string) ConfigboxSystemVars::getVar(self::ALLOWLIST_VAR);

		if (trim($configured) === '') {
			return;
		}

		$host = strtolower($host);

		foreach (preg_split('/[\s,]+/', strtolower($configured)) as $allowed) {

			$allowed = trim($allowed);

			if ($allowed === '') {
				continue;
			}

			// A bare entry matches the host and its subdomains: "example.com" covers
			// "images.example.com", which is what a person writing a list means by it.
			if ($host === $allowed || substr($host, -strlen('.'.$allowed)) === '.'.$allowed) {
				return;
			}

		}

		throw new Exception('This store only fetches images from an approved list of hosts, and "'.$host.'" is not on it. '
			.'The list is the system variable "'.self::ALLOWLIST_VAR.'".');

	}

	/**
	 * The one address this host resolves to that is safe to connect to.
	 *
	 * @param string $host
	 * @return string
	 * @throws Exception
	 */
	protected static function resolvePublicAddress($host) {

		// A literal address skips resolution but not the check.
		if (filter_var($host, FILTER_VALIDATE_IP)) {
			$addresses = array($host);
		}
		else {
			$addresses = self::resolve($host);
		}

		if (!$addresses) {
			throw new Exception('"'.$host.'" does not resolve to any address from this server.');
		}

		foreach ($addresses as $address) {

			// EVERY address has to be acceptable, not just one: a name that answers with a public and
			// a private address would otherwise be usable to reach the private one.
			if (!self::isPublicAddress($address)) {
				throw new Exception('"'.$host.'" resolves to '.$address.', which is not a public address. '
					.'I do not fetch from private, loopback or link-local addresses - that is how a URL '
					.'gets used to read something inside the server\'s own network.');
			}

		}

		return $addresses[0];

	}

	/**
	 * @param string $host
	 * @return string[]
	 */
	protected static function resolve($host) {

		$addresses = array();

		// Both families, because a host with only an AAAA record is still a host.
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
	 * @param string $address
	 * @return bool
	 */
	protected static function isPublicAddress($address) {
		// NO_PRIV_RANGE covers 10/8, 172.16/12, 192.168/16 and fc00::/7; NO_RES_RANGE covers loopback,
		// 0.0.0.0/8, the 169.254/16 link-local block every cloud metadata endpoint lives in, and their
		// IPv6 equivalents.
		return (bool) filter_var($address, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE);
	}

	/**
	 * One hop. Returns either a body or the Location to follow.
	 *
	 * @param array $target From checkUrl()
	 * @return array{body: string, redirect: string}
	 * @throws Exception
	 */
	protected static function request(array $target) {

		$handle = curl_init();

		$body = '';
		$tooBig = false;

		curl_setopt_array($handle, array(
			CURLOPT_URL            => $target['url'],
			CURLOPT_RETURNTRANSFER => true,
			CURLOPT_HEADER         => false,
			// Followed by hand instead - see the class docblock.
			CURLOPT_FOLLOWLOCATION => false,
			CURLOPT_TIMEOUT        => self::TIMEOUT,
			CURLOPT_CONNECTTIMEOUT => self::CONNECT_TIMEOUT,
			CURLOPT_SSL_VERIFYPEER => true,
			CURLOPT_SSL_VERIFYHOST => 2,
			CURLOPT_PROTOCOLS      => CURLPROTO_HTTP | CURLPROTO_HTTPS,
			CURLOPT_USERAGENT      => 'ConfigBox image fetch',
			// The address this connection may use, fixed to the one just checked: without it the name
			// is resolved again here and a rebinding attack lands between the check and the connect.
			CURLOPT_RESOLVE        => array($target['host'].':'.$target['port'].':'.$target['ip']),
			CURLOPT_WRITEFUNCTION  => function ($handle, $chunk) use (&$body, &$tooBig) {

				$body .= $chunk;

				if (strlen($body) > self::MAX_BYTES) {
					$tooBig = true;
					// Returning less than the chunk length aborts the transfer - the point is to stop
					// PAYING for the download, not to discover the size once it has arrived.
					return 0;
				}

				return strlen($chunk);

			},
		));

		$ok = curl_exec($handle);
		$status = (int) curl_getinfo($handle, CURLINFO_RESPONSE_CODE);
		$error = curl_error($handle);
		$redirect = (string) curl_getinfo($handle, CURLINFO_REDIRECT_URL);


		if ($tooBig) {
			throw new Exception('That image is larger than '.round(self::MAX_BYTES / 1048576).' MB, so I stopped downloading it.');
		}

		if ($ok === false && $status === 0) {
			throw new Exception('Could not fetch '.$target['url'].' - '.($error !== '' ? $error : 'the request failed').'.');
		}

		if ($status >= 300 && $status < 400) {

			if ($redirect === '') {
				throw new Exception('That URL answered with a redirect that named no destination.');
			}

			return array('body' => '', 'redirect' => $redirect);

		}

		if ($status !== 200) {
			throw new Exception('That URL answered with HTTP '.$status.'. Check the address is public and still current.');
		}

		return array('body' => $body, 'redirect' => '');

	}

	/**
	 * @param string $base The URL the redirect came from
	 * @param string $location Absolute or relative
	 * @return string
	 */
	protected static function resolveLocation($base, $location) {

		if (parse_url($location, PHP_URL_SCHEME)) {
			return $location;
		}

		$parts = parse_url($base);
		$root = $parts['scheme'].'://'.$parts['host'].(isset($parts['port']) ? ':'.$parts['port'] : '');

		if (strpos($location, '/') === 0) {
			return $root.$location;
		}

		$path = isset($parts['path']) ? $parts['path'] : '/';

		return $root.substr($path, 0, strrpos($path, '/') + 1).$location;

	}

	/**
	 * Decides what the downloaded bytes actually are, and writes them where an upload would be.
	 *
	 * @param string $body
	 * @param string $url The final URL, for naming
	 * @return array
	 * @throws Exception
	 */
	protected static function acceptBytes($body, $url) {

		if ($body === '' || $body === null) {
			throw new Exception('That URL returned nothing at all.');
		}

		$temp = tempnam(sys_get_temp_dir(), 'cbx-image-');

		if ($temp === false || file_put_contents($temp, $body) === false) {
			throw new Exception('Could not write the downloaded image to a temporary file on this server.');
		}

		// THE BYTES, NOT THE HEADER. A server can call anything image/png.
		try {
			return self::inspect($temp, $url);
		}
		catch (Exception $e) {
			@unlink($temp);
			throw new Exception('What that URL returned is not an image I can use. I accept '
				.implode(', ', array_unique(array_values(self::getAcceptedTypes()))).', and I check the file itself rather than trusting what the server called it.');
		}

	}

	/**
	 * A file name from the URL's own last segment, kept only where it is harmless.
	 *
	 * The EXTENSION comes from what the bytes turned out to be, never from the URL - the name is
	 * cosmetic, the extension decides how the file is served.
	 *
	 * @param string $url
	 * @param string $extension
	 * @return string
	 */
	protected static function nameFrom($url, $extension) {

		$path = (string) parse_url($url, PHP_URL_PATH);
		$base = pathinfo($path, PATHINFO_FILENAME);
		$base = preg_replace('/[^A-Za-z0-9_-]+/', '-', (string) $base);
		$base = trim((string) $base, '-');

		if ($base === '') {
			$base = 'image';
		}

		return substr($base, 0, 60).'.'.$extension;

	}

}
