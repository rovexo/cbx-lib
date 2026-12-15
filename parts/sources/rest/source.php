<?php
defined('CB_VALID_ENTRY') or die();

/**
 * The REST part source: a JSON endpoint described entirely by settings.
 *
 * Every setting here exists because at least one ERP needs it (the proposal's §7.2 lists which):
 * a static header token, basic auth, a session login that yields a token or a cookie, OAuth2
 * client credentials; GET with a query template or POST with a JSON body template; a next link,
 * offset + limit, page + size, a cursor, or a Link header for paging; a "changed since" filter in
 * whatever date format the ERP speaks; the list at a path or at the root; field mapping by dot
 * path with array indexes, concatenation and constants; a status read from a flag, a value map, an
 * inverted flag, two flags, a date window, or nothing at all. Politeness: requests per minute,
 * Retry-After honoured, backoff with jitter, a long timeout.
 *
 * A PRESET fills these settings for one ERP (parts/presets/<name>.json) so "connect to Business
 * Central" is a dropdown plus credentials - and every preset is marked untested until it has run
 * against a real tenant.
 *
 * Page-wise and resumable like every adapter: fetchPage() reads ONE page and hands back where to
 * continue, so a run that hits a request budget stops cleanly and goes on at the next tick.
 *
 * @see ConfigboxPartSource
 * @see ConfigboxPartRestClient for the HTTP side
 */
class ConfigboxPartSourceRest extends ConfigboxPartSource {

	const AUTH_NONE = 'none';
	const AUTH_HEADER = 'header';
	const AUTH_BASIC = 'basic';
	const AUTH_SESSION = 'session';
	const AUTH_OAUTH2 = 'oauth2_client';

	const PAGING_NONE = 'none';
	const PAGING_NEXT_LINK = 'next_link';
	const PAGING_OFFSET = 'offset';
	const PAGING_PAGE = 'page';
	const PAGING_CURSOR = 'cursor';
	const PAGING_LINK_HEADER = 'link_header';

	const STATUS_NONE = 'none';
	const STATUS_FLAG = 'flag';
	const STATUS_INVERTED = 'inverted';
	const STATUS_VALUES = 'values';
	const STATUS_TWO_FLAGS = 'two_flags';
	const STATUS_DATES = 'dates';

	public function getKey() {
		return 'rest';
	}

	public function getTitle() {
		return KText::_('REST API with JSON');
	}

	public function getConfigFields() {

		$presets = array('' => KText::_('Start from scratch'));
		foreach (self::getPresets() as $key => $preset) {
			$presets[$key] = $preset['title'].(!empty($preset['untested']) ? ' - '.KText::_('untested') : '');
		}

		return array(
			$this->infoField(KText::_('A JSON endpoint that lists the items of an ERP. Pick a preset for a known system and fill in the credentials, or describe the endpoint below - the address, how to log in, how the pages follow each other, where the list is, and which field is which.')),
			array('name' => 'preset', 'type' => 'select', 'label' => KText::_('Preset'), 'choices' => $presets, 'default' => '',
				'helpText' => KText::_('Fills the settings below for a known ERP. Marked untested until it has run against a real tenant - check the values against your system.')),

			array('name' => 'url', 'type' => 'text', 'label' => KText::_('Endpoint URL'), 'required' => true,
				'helpText' => KText::_('The list endpoint. Placeholders in braces are filled per request - offset, limit, page, size, since.')),
			array('name' => 'method', 'type' => 'select', 'label' => KText::_('Request'), 'default' => 'GET', 'choices' => array('GET' => 'GET', 'POST' => KText::_('POST with a JSON body'))),
			array('name' => 'query_template', 'type' => 'text', 'label' => KText::_('Query string'),
				'helpText' => KText::_('Added to the URL, with the placeholders limit, offset, page and size in braces - as in top then limit in braces, skip then offset in braces. Also since_filter in braces, which becomes the filter below on an incremental run and nothing on a full one.')),
			array('name' => 'body_template', 'type' => 'text', 'label' => KText::_('JSON body'), 'showWhen' => array('method' => array('POST')),
				'helpText' => KText::_('For a POST - the same placeholders, quoted where the API wants a string.')),
			array('name' => 'extra_headers', 'type' => 'text', 'label' => KText::_('Extra headers'),
				'helpText' => KText::_('One per line as Name: value - a tenant id, an API version, an OData page-size preference.')),

			array('name' => 'auth_type', 'type' => 'select', 'label' => KText::_('Login'), 'default' => self::AUTH_HEADER, 'choices' => array(
				self::AUTH_NONE => KText::_('No login'),
				self::AUTH_HEADER => KText::_('A token in a header'),
				self::AUTH_BASIC => KText::_('Basic auth - user and password'),
				self::AUTH_SESSION => KText::_('A session login - POST first, then use the token or cookie'),
				self::AUTH_OAUTH2 => KText::_('OAuth2 client credentials'),
			)),
			array('name' => 'auth_header_name', 'type' => 'text', 'label' => KText::_('Header name for the token'), 'default' => 'Authorization', 'showWhen' => array('auth_type' => array(self::AUTH_HEADER, self::AUTH_SESSION))),
			array('name' => 'auth_header_prefix', 'type' => 'text', 'label' => KText::_('Prefix before the token'), 'default' => 'Bearer ', 'showWhen' => array('auth_type' => array(self::AUTH_HEADER, self::AUTH_SESSION)),
				'helpText' => KText::_('Bearer with a space for most APIs, Wawi with a space for JTL, nothing for an AuthenticationToken header.')),
			array('name' => 'auth_token', 'type' => 'secret', 'label' => KText::_('Token'), 'showWhen' => array('auth_type' => array(self::AUTH_HEADER))),
			array('name' => 'auth_username', 'type' => 'text', 'label' => KText::_('User name'), 'showWhen' => array('auth_type' => array(self::AUTH_BASIC, self::AUTH_SESSION))),
			array('name' => 'auth_password', 'type' => 'secret', 'label' => KText::_('Password'), 'showWhen' => array('auth_type' => array(self::AUTH_BASIC, self::AUTH_SESSION))),
			array('name' => 'session_login_url', 'type' => 'text', 'label' => KText::_('Login URL'), 'showWhen' => array('auth_type' => array(self::AUTH_SESSION)),
				'helpText' => KText::_('For a session login - the POST that answers with a token or sets a cookie.')),
			array('name' => 'session_login_body', 'type' => 'text', 'label' => KText::_('Login body'), 'showWhen' => array('auth_type' => array(self::AUTH_SESSION)),
				'helpText' => KText::_('The JSON to post, with username and password in braces.')),
			array('name' => 'session_token_path', 'type' => 'text', 'label' => KText::_('Where the login answer holds the token'), 'showWhen' => array('auth_type' => array(self::AUTH_SESSION)),
				'helpText' => KText::_('A path like SessionId or data.token. Empty means the login sets a cookie, which is sent back.')),
			array('name' => 'session_logout_url', 'type' => 'text', 'label' => KText::_('Logout URL'), 'showWhen' => array('auth_type' => array(self::AUTH_SESSION)),
				'helpText' => KText::_('Optional. Called after a run - a session can hold a licence seat.')),
			array('name' => 'oauth_token_url', 'type' => 'text', 'label' => KText::_('OAuth2 token URL'), 'showWhen' => array('auth_type' => array(self::AUTH_OAUTH2))),
			array('name' => 'oauth_client_id', 'type' => 'text', 'label' => KText::_('OAuth2 client id'), 'showWhen' => array('auth_type' => array(self::AUTH_OAUTH2))),
			array('name' => 'oauth_client_secret', 'type' => 'secret', 'label' => KText::_('OAuth2 client secret'), 'showWhen' => array('auth_type' => array(self::AUTH_OAUTH2))),
			array('name' => 'oauth_scope', 'type' => 'text', 'label' => KText::_('OAuth2 scope'), 'showWhen' => array('auth_type' => array(self::AUTH_OAUTH2))),

			array('name' => 'pagination', 'type' => 'select', 'label' => KText::_('Pages'), 'default' => self::PAGING_OFFSET, 'choices' => array(
				self::PAGING_NONE => KText::_('Everything in one answer'),
				self::PAGING_NEXT_LINK => KText::_('A next link in the answer'),
				self::PAGING_OFFSET => KText::_('Offset and limit'),
				self::PAGING_PAGE => KText::_('Page number and size'),
				self::PAGING_CURSOR => KText::_('A cursor in the answer'),
				self::PAGING_LINK_HEADER => KText::_('A Link header pointing to the next page'),
			)),
			array('name' => 'page_size', 'type' => 'text', 'label' => KText::_('Rows per page'), 'default' => '100', 'showWhen' => array('pagination' => array(self::PAGING_NEXT_LINK, self::PAGING_OFFSET, self::PAGING_PAGE, self::PAGING_CURSOR, self::PAGING_LINK_HEADER))),
			array('name' => 'next_link_path', 'type' => 'text', 'label' => KText::_('Path to the next link'), 'default' => '@odata.nextLink', 'showWhen' => array('pagination' => array(self::PAGING_NEXT_LINK)),
				'helpText' => KText::_('@odata.nextLink for OData, d.__next for SAP B1, links.next for many others.')),
			array('name' => 'cursor_path', 'type' => 'text', 'label' => KText::_('Path to the cursor in the answer'), 'showWhen' => array('pagination' => array(self::PAGING_CURSOR))),
			array('name' => 'cursor_param', 'type' => 'text', 'label' => KText::_('Query parameter that carries the cursor'), 'default' => 'cursor', 'showWhen' => array('pagination' => array(self::PAGING_CURSOR))),
			array('name' => 'offset_base', 'type' => 'select', 'label' => KText::_('First offset or page'), 'default' => '0', 'choices' => array('0' => '0', '1' => '1'), 'showWhen' => array('pagination' => array(self::PAGING_OFFSET, self::PAGING_PAGE))),

			array('name' => 'since_filter', 'type' => 'text', 'label' => KText::_('Changed-since filter'),
				'helpText' => KText::_('What since_filter in braces becomes on an incremental run - a filter expression with since in braces where the date goes. Empty means the source cannot filter and every run reads everything.')),
			array('name' => 'since_format', 'type' => 'select', 'label' => KText::_('Date format of since'), 'default' => 'iso8601_z', 'choices' => array(
				'iso8601_z' => '2026-09-22T10:15:00Z',
				'iso8601' => '2026-09-22T10:15:00+00:00',
				'datetime' => '2026-09-22 10:15:00',
				'date' => '2026-09-22',
				'epoch_ms' => KText::_('Milliseconds since 1970'),
				'epoch_s' => KText::_('Seconds since 1970'),
				'odata_datetime' => "datetime'2026-09-22T10:15:00'",
				'odata_datetimeoffset' => "datetimeoffset'2026-09-22T10:15:00Z'",
			)),
			array('name' => 'since_overlap_minutes', 'type' => 'text', 'label' => KText::_('Overlap in minutes'), 'default' => '10',
				'helpText' => KText::_('An incremental run asks from this much before the last run, so a clock a little off loses nothing.')),

			array('name' => 'list_path', 'type' => 'text', 'label' => KText::_('Path to the list in the answer'), 'default' => 'value',
				'helpText' => KText::_('value for OData, d.results for SAP B1, data or result for others. Empty when the answer is the list.')),
			array('name' => 'map_part_number', 'type' => 'text', 'label' => KText::_('Field with the part number'), 'required' => true, 'default' => 'number',
				'helpText' => KText::_('A path into one item - number, ItemCode, sku, or an array element as uom_id with the index in square brackets. Join fields with a plus sign, put a constant in single quotes.')),
			array('name' => 'map_title', 'type' => 'text', 'label' => KText::_('Field with the title'), 'required' => true, 'default' => 'displayName'),
			array('name' => 'map_external_id', 'type' => 'text', 'label' => KText::_('Field with the ID in the source'), 'default' => 'id',
				'helpText' => KText::_('Empty means the part number is the ID. A composite - artikelnummer + auspraegungID - is fine.')),
			array('name' => 'map_description', 'type' => 'text', 'label' => KText::_('Field with the description')),
			array('name' => 'map_unit', 'type' => 'text', 'label' => KText::_('Field with the unit'), 'helpText' => KText::_('Empty means pieces.')),
			array('name' => 'map_pack_size', 'type' => 'text', 'label' => KText::_('Field with the pack size')),
			array('name' => 'map_weight', 'type' => 'text', 'label' => KText::_('Field with the weight per unit')),
			array('name' => 'map_unit_cost', 'type' => 'text', 'label' => KText::_('Field with the cost per unit')),
			array('name' => 'map_revision', 'type' => 'text', 'label' => KText::_('Field with the revision')),

			array('name' => 'status_mode', 'type' => 'select', 'label' => KText::_('Whether a part is active'), 'default' => self::STATUS_NONE, 'choices' => array(
				self::STATUS_NONE => KText::_('No such field - every listed part is active'),
				self::STATUS_FLAG => KText::_('A field that is true when active'),
				self::STATUS_INVERTED => KText::_('A field that is true when blocked'),
				self::STATUS_VALUES => KText::_('A field with certain values meaning active'),
				self::STATUS_TWO_FLAGS => KText::_('Active when the first field is true and the second is not'),
				self::STATUS_DATES => KText::_('A start and an end date'),
			)),
			array('name' => 'status_path', 'type' => 'text', 'label' => KText::_('Status field'), 'helpText' => KText::_('The flag, the value field, the first of two flags, or the start date.'), 'showWhen' => array('status_mode' => array(self::STATUS_FLAG, self::STATUS_INVERTED, self::STATUS_VALUES, self::STATUS_TWO_FLAGS, self::STATUS_DATES))),
			array('name' => 'status_second_path', 'type' => 'text', 'label' => KText::_('Second status field'), 'helpText' => KText::_('The second flag, or the end date.'), 'showWhen' => array('status_mode' => array(self::STATUS_TWO_FLAGS, self::STATUS_DATES))),
			array('name' => 'status_active_values', 'type' => 'text', 'label' => KText::_('Values meaning active'), 'default' => 'tYES,Active,1,true', 'showWhen' => array('status_mode' => array(self::STATUS_VALUES)),
				'helpText' => KText::_('Comma-separated, compared as text.')),

			$this->infoField(KText::_('Handing orders over. With a push URL, the frozen materials of an order go to the ERP - at the order status picked in the settings, or with the hand-over button on the order. The same login as above.')),
			array('name' => 'push_url', 'type' => 'text', 'label' => KText::_('Push URL'),
				'helpText' => KText::_('Empty means this source takes no orders. The URL may carry the placeholders order_id and idempotency_key in braces.')),
			array('name' => 'push_method', 'type' => 'select', 'label' => KText::_('Push request'), 'default' => 'POST', 'choices' => array('POST' => 'POST', 'PUT' => 'PUT', 'PATCH' => 'PATCH')),
			array('name' => 'push_body_template', 'type' => 'text', 'label' => KText::_('Push body'),
				'helpText' => KText::_('Empty sends the order materials document itself. Otherwise a JSON template with placeholders in braces - document is the whole document, lines the JSON list of every line with part number, external id, quantity and unit, configuration_codes the codes, order_id and idempotency_key the scalars.')),
			array('name' => 'push_id_path', 'type' => 'text', 'label' => KText::_('Where the answer holds the document id'), 'default' => 'id',
				'helpText' => KText::_('A path into the JSON answer, such as id or data.number. Empty keeps nothing.')),
			array('name' => 'requests_per_minute', 'type' => 'text', 'label' => KText::_('Requests per minute'), 'default' => '60'),
			array('name' => 'timeout_seconds', 'type' => 'text', 'label' => KText::_('Timeout in seconds'), 'default' => '60'),
			array('name' => 'verify_ssl', 'type' => 'toggle', 'label' => KText::_('Verify the server certificate'), 'default' => '1'),
		);

	}

	public function isConfigured($settings) {
		return trim((string) $settings->get('url', '')) !== '' && trim((string) $settings->get('map_part_number', '')) !== '' && trim((string) $settings->get('map_title', '')) !== '';
	}

	public function getConfigurationProblem($settings) {

		if (trim((string) $settings->get('url', '')) === '') {
			return KText::_('The endpoint URL is missing.');
		}

		if (trim((string) $settings->get('map_part_number', '')) === '' || trim((string) $settings->get('map_title', '')) === '') {
			return KText::_('The fields with the part number and the title are needed.');
		}

		$auth = (string) $settings->get('auth_type', self::AUTH_HEADER);

		if ($auth === self::AUTH_HEADER && trim((string) $settings->get('auth_token', '')) === '') {
			return KText::_('The token is missing.');
		}

		if (($auth === self::AUTH_BASIC || $auth === self::AUTH_SESSION) && trim((string) $settings->get('auth_username', '')) === '') {
			return KText::_('The user name is missing.');
		}

		if ($auth === self::AUTH_SESSION && trim((string) $settings->get('session_login_url', '')) === '') {
			return KText::_('The login URL is missing.');
		}

		if ($auth === self::AUTH_OAUTH2 && (trim((string) $settings->get('oauth_token_url', '')) === '' || trim((string) $settings->get('oauth_client_id', '')) === '')) {
			return KText::_('The OAuth2 token URL and client id are missing.');
		}

		return '';

	}

	/**
	 * Only a configuration with a changed-since filter can run incrementally.
	 * @inheritDoc
	 */
	public function supportsPushingOrders($settings) {
		return trim((string) $settings->get('push_url', '')) !== '';
	}

	public function pushOrderMaterials($settings, array $document) {

		$url = trim((string) $settings->get('push_url', ''));

		if ($url === '') {
			throw new Exception(KText::_('This source has no push URL.'));
		}

		$values = array(
			'order_id'            => (string) $document['order']['id'],
			'idempotency_key'     => (string) $document['idempotencyKey'],
		);

		$url = $this->fill($url, array_map('rawurlencode', $values), false);

		$template = trim((string) $settings->get('push_body_template', ''));

		if ($template === '') {
			$body = json_encode($document, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
		}
		else {
			$lines = array();
			$codes = array();
			foreach ($document['positions'] as $position) {
				if ($position['configurationCode'] !== '') {
					$codes[] = $position['configurationCode'];
				}
				foreach ($position['lines'] as $line) {
					$lines[] = array(
						'positionId' => $position['positionId'], 'partNumber' => $line['partNumber'], 'externalId' => $line['externalId'],
						'quantity' => $line['quantity'], 'unit' => $line['unit'], 'revision' => $line['revision'], 'configurationCode' => $position['configurationCode'],
					);
				}
			}
			// The JSON parts are spliced in raw; the scalars escaped for a JSON string.
			$body = str_replace(
				array('{document}', '{lines}', '{configuration_codes}'),
				array(json_encode($document, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE), json_encode($lines, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE), json_encode($codes, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)),
				$template
			);
			$body = $this->fill($body, $values, true);
		}

		$client = new ConfigboxPartRestClient($settings);
		$response = $client->request(strtoupper((string) $settings->get('push_method', 'POST')), $url, $body);
		$client->logout();

		$idPath = trim((string) $settings->get('push_id_path', ''));

		if ($idPath === '') {
			return '';
		}

		$id = self::pathValue($response['body'], $idPath);

		return ($id === null || is_array($id)) ? '' : (string) $id;

	}

	public function supportsIncremental($settings) {
		return $this->canFilterSince($settings);
	}

	/**
	 * @param KStorage $settings
	 * @return bool
	 */
	public function canFilterSince($settings) {
		return trim((string) $settings->get('since_filter', '')) !== '';
	}

	public function testConnection($settings) {

		$client = new ConfigboxPartRestClient($settings);

		try {
			$response = $this->request($client, $settings, new ConfigboxPartSyncState());
			$items = $this->listFrom($response['body'], $settings);
			$sample = count($items) ? $this->mapItem($items[0], $settings) : null;
		}
		finally {
			$client->logout();
		}

		if ($sample === null) {
			return KText::sprintf('The endpoint answers %s, but the list at %s is empty.', $response['status'], (string) $settings->get('list_path', '') !== '' ? $settings->get('list_path') : KText::_('the root'));
		}

		return KText::sprintf('The endpoint answers with %s items on the first page. The first reads as part %s, %s.', count($items), $sample->partNumber, $sample->title);

	}

	public function fetchPage($settings, ConfigboxPartSyncState $state) {

		$client = new ConfigboxPartRestClient($settings, isset($state->cursor['session']) ? $state->cursor['session'] : null);

		$response = $this->request($client, $settings, $state);
		$items = $this->listFrom($response['body'], $settings);

		$parts = array();
		foreach ($items as $item) {
			$part = $this->mapItem($item, $settings);
			if ($part !== null) {
				$parts[] = $part;
			}
		}

		$next = $this->nextCursor($response, $items, $settings, $state);
		$done = ($next === null);

		if ($done) {
			$client->logout();
		}
		elseif ($client->getSession() !== null) {
			$next['session'] = $client->getSession();
		}

		return new ConfigboxPartPage($parts, $done, $done ? array() : $next);

	}

	// ---------------------------------------------------------------------------------------------
	// Requests
	// ---------------------------------------------------------------------------------------------

	/**
	 * One list request for the page the state names.
	 *
	 * @param ConfigboxPartRestClient $client
	 * @param KStorage $settings
	 * @param ConfigboxPartSyncState $state
	 * @return array {status, headers, body (decoded)}
	 * @throws Exception
	 */
	protected function request($client, $settings, ConfigboxPartSyncState $state) {

		$cursor = $state->cursor;

		// A next link or a Link header names the whole URL of the next page.
		if (!empty($cursor['nextUrl'])) {
			return $client->request('GET', (string) $cursor['nextUrl'], null);
		}

		$placeholders = $this->placeholders($settings, $state);

		// In the URL and the query the since value travels encoded (a space or a colon in a query
		// is not one an endpoint has to accept); in a JSON body it is the plain text.
		$encoded = $placeholders;
		$encoded['since'] = rawurlencode($placeholders['since']);
		$encoded['since_filter'] = str_replace('{since}', $encoded['since'], (string) $settings->get('since_filter', ''));
		if ($placeholders['since'] === '') {
			$encoded['since_filter'] = '';
		}

		$url = $this->fill((string) $settings->get('url', ''), $encoded);
		$query = trim($this->fill((string) $settings->get('query_template', ''), $encoded), '&? ');

		if (!empty($cursor['cursor'])) {
			$query .= ($query !== '' ? '&' : '').rawurlencode((string) $settings->get('cursor_param', 'cursor')).'='.rawurlencode((string) $cursor['cursor']);
		}

		if ($query !== '') {
			$url .= (strpos($url, '?') === false ? '?' : '&').$query;
		}

		$method = strtoupper((string) $settings->get('method', 'GET')) === 'POST' ? 'POST' : 'GET';
		$body = null;

		if ($method === 'POST') {
			$body = $this->fill((string) $settings->get('body_template', ''), $placeholders, true);
		}

		return $client->request($method, $url, $body);

	}

	/**
	 * The values the templates may name.
	 *
	 * @param KStorage $settings
	 * @param ConfigboxPartSyncState $state
	 * @return string[]
	 */
	protected function placeholders($settings, ConfigboxPartSyncState $state) {

		$pageSize = max(1, (int) $settings->get('page_size', 100));
		$base = ((string) $settings->get('offset_base', '0') === '1') ? 1 : 0;
		$pageIndex = isset($state->cursor['page']) ? (int) $state->cursor['page'] : 0;

		$values = array(
			'limit'  => (string) $pageSize,
			'size'   => (string) $pageSize,
			'offset' => (string) ($pageIndex * $pageSize + $base),
			'page'   => (string) ($pageIndex + $base),
			'since'  => '',
			'since_filter' => '',
		);

		if ($state->since !== null && $this->canFilterSince($settings)) {
			$overlap = max(0, (int) $settings->get('since_overlap_minutes', 10));
			$since = strtotime($state->since.' UTC') - $overlap * 60;
			$values['since'] = $this->formatSince($since, (string) $settings->get('since_format', 'iso8601_z'));
			$values['since_filter'] = str_replace('{since}', $values['since'], (string) $settings->get('since_filter', ''));
		}

		return $values;

	}

	/**
	 * @param int $timestamp
	 * @param string $format
	 * @return string
	 */
	protected function formatSince($timestamp, $format) {
		switch ($format) {
			case 'iso8601': return gmdate('Y-m-d\TH:i:sP', $timestamp);
			case 'datetime': return gmdate('Y-m-d H:i:s', $timestamp);
			case 'date': return gmdate('Y-m-d', $timestamp);
			case 'epoch_ms': return (string) ($timestamp * 1000);
			case 'epoch_s': return (string) $timestamp;
			case 'odata_datetime': return "datetime'".gmdate('Y-m-d\TH:i:s', $timestamp)."'";
			case 'odata_datetimeoffset': return "datetimeoffset'".gmdate('Y-m-d\TH:i:s\Z', $timestamp)."'";
			default: return gmdate('Y-m-d\TH:i:s\Z', $timestamp);
		}
	}

	/**
	 * @param string $template
	 * @param string[] $values
	 * @param bool $json Whether the result is a JSON body - values are then escaped for a string
	 * @return string
	 */
	protected function fill($template, array $values, $json = false) {
		foreach ($values as $key => $value) {
			$template = str_replace('{'.$key.'}', $json ? addcslashes($value, "\"\\") : $value, $template);
		}
		return $template;
	}

	// ---------------------------------------------------------------------------------------------
	// Reading the answer
	// ---------------------------------------------------------------------------------------------

	/**
	 * @param mixed $body The decoded answer
	 * @param KStorage $settings
	 * @return array The items
	 * @throws Exception when the list is not where the settings say
	 */
	protected function listFrom($body, $settings) {

		$path = trim((string) $settings->get('list_path', ''));
		$list = ($path === '') ? $body : self::pathValue($body, $path);

		if ($list === null && $path !== '') {
			throw new Exception(KText::sprintf('The answer has nothing at %s. Its top-level keys are %s.', $path, is_array($body) ? implode(', ', array_slice(array_keys($body), 0, 12)) : gettype($body)));
		}

		if (!is_array($list)) {
			throw new Exception(KText::sprintf('The list at %s is not a list.', $path === '' ? KText::_('the root') : $path));
		}

		return array_values($list);

	}

	/**
	 * One item into a part, by the mapping.
	 *
	 * @param mixed $item
	 * @param KStorage $settings
	 * @return ConfigboxPartData|null null when the item has no part number
	 */
	protected function mapItem($item, $settings) {

		$read = function ($setting) use ($item, $settings) {
			return self::expression($item, (string) $settings->get($setting, ''));
		};

		$partNumber = trim($read('map_part_number'));

		if ($partNumber === '') {
			return null;
		}

		$externalId = trim($read('map_external_id'));
		$unit = trim($read('map_unit'));

		return new ConfigboxPartData(array(
			'externalId'  => ($externalId !== '') ? $externalId : $partNumber,
			'partNumber'  => $partNumber,
			'title'       => trim($read('map_title')),
			'description' => trim($read('map_description')),
			'unit'        => ($unit !== '') ? $unit : 'pc',
			'packSize'    => self::number($read('map_pack_size')),
			'weight'      => self::number($read('map_weight')),
			'unitCost'    => self::number($read('map_unit_cost')),
			'revision'    => trim($read('map_revision')),
			'isActive'    => $this->isActive($item, $settings),
			'raw'         => is_array($item) ? $item : array(),
		));

	}

	/**
	 * @param mixed $item
	 * @param KStorage $settings
	 * @return bool
	 */
	protected function isActive($item, $settings) {

		$mode = (string) $settings->get('status_mode', self::STATUS_NONE);
		$first = self::pathValue($item, trim((string) $settings->get('status_path', '')));
		$second = self::pathValue($item, trim((string) $settings->get('status_second_path', '')));

		switch ($mode) {

			case self::STATUS_FLAG:
				return self::truthy($first);

			case self::STATUS_INVERTED:
				return !self::truthy($first);

			case self::STATUS_VALUES:
				$values = array_map('trim', explode(',', (string) $settings->get('status_active_values', '')));
				return in_array(trim((string) self::scalar($first)), $values, true);

			case self::STATUS_TWO_FLAGS:
				return self::truthy($first) && !self::truthy($second);

			case self::STATUS_DATES:
				$now = time();
				$start = ($first !== null && (string) $first !== '') ? strtotime((string) $first) : false;
				$end = ($second !== null && (string) $second !== '') ? strtotime((string) $second) : false;
				if ($start !== false && $start > $now) {
					return false;
				}
				if ($end !== false && $end < $now) {
					return false;
				}
				return true;

			default:
				return true;

		}

	}

	/**
	 * Where the next page is, or null when this was the last.
	 *
	 * @param array $response
	 * @param array $items
	 * @param KStorage $settings
	 * @param ConfigboxPartSyncState $state
	 * @return array|null
	 */
	protected function nextCursor(array $response, array $items, $settings, ConfigboxPartSyncState $state) {

		$mode = (string) $settings->get('pagination', self::PAGING_OFFSET);
		$pageSize = max(1, (int) $settings->get('page_size', 100));
		$pageIndex = isset($state->cursor['page']) ? (int) $state->cursor['page'] : 0;

		if (!count($items)) {
			return null;
		}

		switch ($mode) {

			case self::PAGING_NEXT_LINK:
				$link = self::pathValue($response['body'], (string) $settings->get('next_link_path', '@odata.nextLink'));
				return (is_string($link) && $link !== '') ? array('nextUrl' => $link, 'page' => $pageIndex + 1) : null;

			case self::PAGING_LINK_HEADER:
				$header = isset($response['headers']['link']) ? $response['headers']['link'] : '';
				if (preg_match('/<([^>]+)>\s*;\s*rel="?next"?/i', $header, $match)) {
					return array('nextUrl' => $match[1], 'page' => $pageIndex + 1);
				}
				return null;

			case self::PAGING_CURSOR:
				$cursor = self::pathValue($response['body'], (string) $settings->get('cursor_path', ''));
				return ($cursor !== null && (string) $cursor !== '') ? array('cursor' => (string) $cursor, 'page' => $pageIndex + 1) : null;

			case self::PAGING_OFFSET:
			case self::PAGING_PAGE:
				// A short page is the last one.
				return (count($items) < $pageSize) ? null : array('page' => $pageIndex + 1);

			default:
				return null;

		}

	}

	// ---------------------------------------------------------------------------------------------
	// Presets
	// ---------------------------------------------------------------------------------------------

	/**
	 * The presets shipped under parts/presets and the customization's parts/presets, by file name.
	 *
	 * @return array[] key => {title, untested, settings}
	 */
	public static function getPresets() {

		static $memo = null;

		if ($memo !== null) {
			return $memo;
		}

		$memo = array();

		$dirs = array(
			KenedoPlatform::p()->getComponentDir('com_configbox').'/parts/presets',
			KenedoPlatform::p()->getDirCustomization().'/parts/presets',
		);

		foreach ($dirs as $dir) {

			if (!is_dir($dir)) {
				continue;
			}

			foreach (glob($dir.'/*.json') ?: array() as $file) {

				$decoded = json_decode((string) file_get_contents($file), true);

				if (!is_array($decoded) || empty($decoded['title']) || empty($decoded['settings']) || !is_array($decoded['settings'])) {
					KLog::log('Part source preset '.$file.' is not a preset file (needs title and settings).', 'warning');
					continue;
				}

				$memo[basename($file, '.json')] = array(
					'title'    => (string) $decoded['title'],
					'untested' => !empty($decoded['untested']),
					'notes'    => isset($decoded['notes']) ? (string) $decoded['notes'] : '',
					'settings' => $decoded['settings'],
				);

			}

		}

		ksort($memo);

		return $memo;

	}

	// ---------------------------------------------------------------------------------------------
	// Paths and expressions
	// ---------------------------------------------------------------------------------------------

	/**
	 * A value at a dot path with array indexes: `unit.name`, `uom_id[1]`, `@odata.nextLink`.
	 *
	 * @param mixed $data
	 * @param string $path
	 * @return mixed null when absent
	 */
	public static function pathValue($data, $path) {

		$path = trim((string) $path);

		if ($path === '') {
			return null;
		}

		// A key that itself contains a dot (`@odata.nextLink`) is tried whole first.
		if (is_array($data) && array_key_exists($path, $data)) {
			return $data[$path];
		}

		$current = $data;

		foreach (preg_split('/\.(?![^\[]*\])/', $path) as $segment) {

			if (preg_match('/^([^\[]*)((?:\[\d+\])+)$/', $segment, $match)) {
				$key = $match[1];
				preg_match_all('/\[(\d+)\]/', $match[2], $indexes);
				$indexes = array_map('intval', $indexes[1]);
			}
			else {
				$key = $segment;
				$indexes = array();
			}

			if ($key !== '') {
				if (is_array($current) && array_key_exists($key, $current)) {
					$current = $current[$key];
				}
				elseif (is_object($current) && isset($current->{$key})) {
					$current = $current->{$key};
				}
				else {
					return null;
				}
			}

			foreach ($indexes as $index) {
				if (is_array($current) && array_key_exists($index, $current)) {
					$current = $current[$index];
				}
				else {
					return null;
				}
			}

		}

		return $current;

	}

	/**
	 * A mapping expression: paths joined with plus signs, constants in SINGLE quotes (the settings
	 * blob strips double ones) - `bezeichnung1 + ' ' + bezeichnung2`, `artikelnummer + '-' +
	 * auspraegungID`, `'pc'`.
	 *
	 * @param mixed $item
	 * @param string $expression
	 * @return string
	 */
	public static function expression($item, $expression) {

		$expression = trim((string) $expression);

		if ($expression === '') {
			return '';
		}

		$out = '';

		foreach (preg_split('/\+(?=(?:[^"\']*["\'][^"\']*["\'])*[^"\']*$)/', $expression) as $term) {

			$term = trim($term);

			if ($term === '') {
				continue;
			}

			if (preg_match('/^(["\'])(.*)\1$/s', $term, $match)) {
				$out .= $match[2];
			}
			else {
				$out .= self::scalar(self::pathValue($item, $term));
			}

		}

		return $out;

	}

	protected static function scalar($value) {
		if ($value === null) { return ''; }
		if (is_bool($value)) { return $value ? '1' : '0'; }
		if (is_array($value) || is_object($value)) { return json_encode($value); }
		return (string) $value;
	}

	protected static function truthy($value) {
		if (is_bool($value)) { return $value; }
		if ($value === null) { return false; }
		$text = strtolower(trim((string) self::scalar($value)));
		return !in_array($text, array('', '0', 'false', 'no', 'n', 'tno', 'off', 'null', '-0'), true);
	}

	protected static function number($text) {
		$text = trim((string) $text);
		if ($text === '') { return null; }
		if (strpos($text, ',') !== false && strpos($text, '.') === false) { $text = str_replace(',', '.', $text); }
		return is_numeric($text) ? (float) $text : null;
	}

}

/**
 * The HTTP side of the REST source: one method per request, the login flows, politeness.
 *
 * Retry-After is honoured on 429 and 503, otherwise backoff with jitter up to three tries; a 401 on
 * a session or OAuth2 flow logs in again once. Requests per minute are paced with a sleep between
 * calls of one run. The session (a token or a cookie jar) is handed back so the next page - in the
 * next PHP request - can reuse it.
 */
class ConfigboxPartRestClient {

	/** @var KStorage */
	protected $settings;

	/** @var array|null {token: string, cookies: string} once logged in */
	protected $session = null;

	/** @var float When the last request went out, for pacing */
	protected $lastRequestAt = 0.0;

	/**
	 * @param KStorage $settings
	 * @param array|null $session A session from an earlier page
	 */
	public function __construct($settings, $session = null) {
		$this->settings = $settings;
		$this->session = is_array($session) ? $session : null;
	}

	/**
	 * @return array|null
	 */
	public function getSession() {
		return $this->session;
	}

	/**
	 * A request with the configured auth, paced, retried on 429 / 503 / transport errors.
	 *
	 * @param string $method
	 * @param string $url
	 * @param string|null $body JSON for a POST
	 * @return array {status: int, headers: string[] lower-cased names, body: mixed decoded, raw: string}
	 * @throws Exception when the endpoint cannot be read
	 */
	public function request($method, $url, $body = null) {

		$this->ensureLoggedIn();

		$attempt = 0;
		$reloggedIn = false;

		while (true) {

			$attempt++;
			$this->pace();

			$response = $this->send($method, $url, $body, $this->authHeaders());

			if ($response['status'] === 401 && !$reloggedIn && in_array((string) $this->settings->get('auth_type', ''), array(ConfigboxPartSourceRest::AUTH_SESSION, ConfigboxPartSourceRest::AUTH_OAUTH2), true)) {
				$reloggedIn = true;
				$this->session = null;
				$this->ensureLoggedIn();
				continue;
			}

			if (($response['status'] === 429 || $response['status'] === 503 || $response['status'] === 0) && $attempt < 4) {
				$wait = isset($response['headers']['retry-after']) && is_numeric($response['headers']['retry-after'])
					? (int) $response['headers']['retry-after']
					: min(30, (int) pow(2, $attempt) + mt_rand(0, 1000) / 1000);
				sleep(max(1, (int) $wait));
				continue;
			}

			if ($response['status'] < 200 || $response['status'] >= 300) {
				throw new Exception(KText::sprintf('The endpoint answered %s - %s', $response['status'] ?: KText::_('no answer'), mb_substr(trim(strip_tags((string) $response['raw'])), 0, 200)));
			}

			$decoded = json_decode((string) $response['raw'], true);

			if ($decoded === null && trim((string) $response['raw']) !== 'null') {
				throw new Exception(KText::sprintf('The endpoint did not answer with JSON - %s', mb_substr(trim(strip_tags((string) $response['raw'])), 0, 200)));
			}

			$response['body'] = $decoded;

			return $response;

		}

	}

	/**
	 * Ends a session login, when the source has a logout URL.
	 * @return void
	 */
	public function logout() {

		$logoutUrl = trim((string) $this->settings->get('session_logout_url', ''));

		if ($this->session === null || $logoutUrl === '' || (string) $this->settings->get('auth_type', '') !== ConfigboxPartSourceRest::AUTH_SESSION) {
			return;
		}

		try {
			$this->send('POST', $logoutUrl, '{}', $this->authHeaders());
		}
		catch (Throwable $e) {
			// A logout that fails is not worth a failed run.
		}

		$this->session = null;

	}

	/**
	 * The session or OAuth2 login, once per client and again after a 401.
	 * @throws Exception
	 */
	protected function ensureLoggedIn() {

		$auth = (string) $this->settings->get('auth_type', '');

		if ($this->session !== null || ($auth !== ConfigboxPartSourceRest::AUTH_SESSION && $auth !== ConfigboxPartSourceRest::AUTH_OAUTH2)) {
			return;
		}

		if ($auth === ConfigboxPartSourceRest::AUTH_OAUTH2) {

			$form = http_build_query(array_filter(array(
				'grant_type'    => 'client_credentials',
				'client_id'     => (string) $this->settings->get('oauth_client_id', ''),
				'client_secret' => (string) $this->settings->get('oauth_client_secret', ''),
				'scope'         => (string) $this->settings->get('oauth_scope', ''),
			), 'strlen'));

			$this->pace();
			$response = $this->send('POST', (string) $this->settings->get('oauth_token_url', ''), $form, array('Content-Type: application/x-www-form-urlencoded'));
			$decoded = json_decode((string) $response['raw'], true);

			if ($response['status'] < 200 || $response['status'] >= 300 || !is_array($decoded) || empty($decoded['access_token'])) {
				throw new Exception(KText::sprintf('The OAuth2 login failed - %s', $response['status'].' '.mb_substr(trim((string) $response['raw']), 0, 200)));
			}

			$this->session = array('token' => (string) $decoded['access_token'], 'cookies' => '');
			return;

		}

		$template = (string) $this->settings->get('session_login_body', '');
		$body = str_replace(
			array('{username}', '{password}'),
			array(addcslashes((string) $this->settings->get('auth_username', ''), "\"\\"), addcslashes((string) $this->settings->get('auth_password', ''), "\"\\")),
			$template !== '' ? $template : '{"username": "{username}", "password": "{password}"}'
		);

		$this->pace();
		$response = $this->send('POST', (string) $this->settings->get('session_login_url', ''), $body, array());

		if ($response['status'] < 200 || $response['status'] >= 300) {
			throw new Exception(KText::sprintf('The login failed - %s', $response['status'].' '.mb_substr(trim(strip_tags((string) $response['raw'])), 0, 200)));
		}

		$tokenPath = trim((string) $this->settings->get('session_token_path', ''));
		$token = '';

		if ($tokenPath !== '') {
			$decoded = json_decode((string) $response['raw'], true);
			$token = (string) ConfigboxPartSourceRest::pathValue($decoded, $tokenPath);
			if ($token === '') {
				throw new Exception(KText::sprintf('The login answered, but nothing is at %s.', $tokenPath));
			}
		}

		$this->session = array('token' => $token, 'cookies' => $response['cookies']);

	}

	/**
	 * @return string[]
	 */
	protected function authHeaders() {

		$auth = (string) $this->settings->get('auth_type', '');
		$headers = array();

		foreach (preg_split('/\r\n|\r|\n/', (string) $this->settings->get('extra_headers', '')) as $line) {
			$line = trim($line);
			if ($line !== '' && strpos($line, ':') !== false) {
				$headers[] = $line;
			}
		}

		if ($auth === ConfigboxPartSourceRest::AUTH_HEADER) {
			$headers[] = $this->tokenHeaderName().': '.$this->tokenPrefix().(string) $this->settings->get('auth_token', '');
		}
		elseif ($auth === ConfigboxPartSourceRest::AUTH_BASIC) {
			$headers[] = 'Authorization: Basic '.base64_encode((string) $this->settings->get('auth_username', '').':'.(string) $this->settings->get('auth_password', ''));
		}
		elseif ($auth === ConfigboxPartSourceRest::AUTH_OAUTH2 && $this->session !== null) {
			$headers[] = 'Authorization: Bearer '.$this->session['token'];
		}
		elseif ($auth === ConfigboxPartSourceRest::AUTH_SESSION && $this->session !== null) {
			if ($this->session['token'] !== '') {
				$headers[] = $this->tokenHeaderName().': '.$this->tokenPrefix().$this->session['token'];
			}
			if ($this->session['cookies'] !== '') {
				$headers[] = 'Cookie: '.$this->session['cookies'];
			}
		}

		return $headers;

	}

	/**
	 * The header a token goes in - Authorization unless the source says otherwise.
	 * @return string
	 */
	protected function tokenHeaderName() {
		$name = trim((string) $this->settings->get('auth_header_name', ''));
		return ($name !== '') ? $name : 'Authorization';
	}

	/**
	 * The prefix before a token, with the one space a scheme wants after it. The settings blob
	 * trims values, so "Bearer " arrives as "Bearer"; an empty prefix (AuthenticationToken) stays
	 * empty.
	 * @return string
	 */
	protected function tokenPrefix() {
		$prefix = trim((string) $this->settings->get('auth_header_prefix', ''));
		return ($prefix !== '') ? $prefix.' ' : '';
	}

	/**
	 * Keeps to the configured requests per minute within this run.
	 */
	protected function pace() {

		$perMinute = (int) $this->settings->get('requests_per_minute', 60);

		if ($perMinute <= 0 || $this->lastRequestAt <= 0) {
			$this->lastRequestAt = microtime(true);
			return;
		}

		$gap = 60 / $perMinute;
		$elapsed = microtime(true) - $this->lastRequestAt;

		if ($elapsed < $gap) {
			usleep((int) (($gap - $elapsed) * 1000000));
		}

		$this->lastRequestAt = microtime(true);

	}

	/**
	 * The one curl call.
	 *
	 * @param string $method
	 * @param string $url
	 * @param string|null $body
	 * @param string[] $headers
	 * @return array {status, headers, raw, cookies}
	 */
	protected function send($method, $url, $body, array $headers) {

		$handle = curl_init($url);
		$timeout = max(5, (int) $this->settings->get('timeout_seconds', 60));
		$verify = (string) $this->settings->get('verify_ssl', '1') !== '0';

		$options = array(
			CURLOPT_RETURNTRANSFER => true,
			CURLOPT_HEADER => true,
			CURLOPT_CONNECTTIMEOUT => min(30, $timeout),
			CURLOPT_TIMEOUT => $timeout,
			CURLOPT_FOLLOWLOCATION => true,
			CURLOPT_MAXREDIRS => 3,
			CURLOPT_SSL_VERIFYPEER => $verify,
			CURLOPT_SSL_VERIFYHOST => $verify ? 2 : 0,
			CURLOPT_USERAGENT => 'ConfigBox materials sync',
		);

		$hasContentType = false;
		foreach ($headers as $header) {
			if (stripos($header, 'content-type:') === 0) {
				$hasContentType = true;
			}
		}

		if ($method === 'POST') {
			$options[CURLOPT_POST] = true;
			$options[CURLOPT_POSTFIELDS] = (string) $body;
			if (!$hasContentType) {
				$headers[] = 'Content-Type: application/json';
			}
		}
		elseif ($method !== 'GET') {
			// PUT and PATCH carry a body too - an order push to an ERP that updates in place.
			$options[CURLOPT_CUSTOMREQUEST] = $method;
			$options[CURLOPT_POSTFIELDS] = (string) $body;
			if (!$hasContentType) {
				$headers[] = 'Content-Type: application/json';
			}
		}

		$headers[] = 'Accept: application/json';
		$options[CURLOPT_HTTPHEADER] = $headers;

		curl_setopt_array($handle, $options);

		$raw = curl_exec($handle);
		$status = (int) curl_getinfo($handle, CURLINFO_RESPONSE_CODE);
		$headerSize = (int) curl_getinfo($handle, CURLINFO_HEADER_SIZE);
		$error = curl_error($handle);
		curl_close($handle);

		if ($raw === false) {
			return array('status' => 0, 'headers' => array(), 'raw' => $error, 'cookies' => '');
		}

		$headerText = substr($raw, 0, $headerSize);
		$bodyText = substr($raw, $headerSize);

		// The last header block (after redirects), lower-cased names; cookies collected.
		$blocks = preg_split('/\r\n\r\n/', trim($headerText));
		$last = end($blocks);
		$parsed = array();
		$cookies = array();

		foreach (preg_split('/\r\n/', (string) $last) as $line) {
			if (strpos($line, ':') === false) {
				continue;
			}
			list($name, $value) = explode(':', $line, 2);
			$name = strtolower(trim($name));
			$value = trim($value);
			if ($name === 'set-cookie') {
				$cookies[] = trim(explode(';', $value, 2)[0]);
			}
			else {
				$parsed[$name] = $value;
			}
		}

		return array('status' => $status, 'headers' => $parsed, 'raw' => (string) $bodyText, 'cookies' => implode('; ', $cookies));

	}

}
