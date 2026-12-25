<?php
defined('CB_VALID_ENTRY') or die();

/**
 * ConfigBox as its own OAuth 2.1 authorization server (Phase 2, Stage 2).
 *
 * A customer's AI agent obtains a storefront token by the standard interactive, consented flow
 * instead of the store minting one by hand. ConfigBox is BOTH the resource server (the MCP endpoint,
 * controllers/apiv1.php) and the authorization server (this helper + controllers/oauth.php), which
 * the MCP spec explicitly allows.
 *
 * WHY WE HOST THE AS OURSELVES. ConfigBox is platform-neutral and the host (Joomla, WP, M2) ships no
 * OAuth server to borrow. So the flow delegates only AUTHENTICATION to the host (the login page),
 * and does the OAuth part itself. The token it issues is the same opaque, server-introspected
 * storefront token Stage 1 built - audience-bound (a column, not a signed claim), so there is no key
 * to manage and revocation is a row update, and the isolation rules already apply to it unchanged.
 *
 * WHAT IT ISSUES. Storefront tokens bound to the logged-in customer. The requested scope must be a
 * subset of the storefront scopes; the customer's identity comes from the host login, so pricing
 * follows their group exactly as Stage 1's store-minted tokens do.
 *
 * STANDARDS. OAuth 2.1 (draft) with: PKCE S256 mandatory (`plain` refused); exact redirect_uri
 * match; the `resource` parameter (RFC 8707) validated against this server's MCP URI; short access
 * tokens with rotated refresh tokens; Protected Resource Metadata (RFC 9728) and Authorization
 * Server Metadata (RFC 8414); Dynamic Client Registration (RFC 7591).
 *
 * @see controllers/oauth.php  the endpoints (authorize, consent, token, register, metadata)
 * @see helpers/updates/3.8.19.php  the storage
 * @see docs/internal/specs/com_configbox_storefront_mcp_spec.md  §5.2
 */
class ConfigboxOauthHelper {

	/** Access token lifetime. Short: a leaked one expires, and a refresh token renews it. */
	const ACCESS_TOKEN_TTL = 3600;        // 1 hour

	/** Authorization code lifetime. Very short: it is redeemed within seconds of being issued. */
	const CODE_TTL = 300;                 // 5 minutes

	/** Refresh token lifetime, when the store has not set one. */
	const REFRESH_TTL = 2592000;          // 30 days

	/** A pending authorize request (stashed before the login round-trip) lives this long. */
	const REQUEST_TTL = 600;              // 10 minutes

	/** The session key the pending-authorize-request stash lives under. */
	const REQUEST_SESSION_KEY = 'oauth.pendingRequests';

	/** The prefix of a client that registered itself (RFC 7591). Its name is whatever it sent. */
	const SELF_REGISTERED_PREFIX = 'cbxc_';

	/** The prefix of a machine client the store set up. */
	const MACHINE_PREFIX = 'cbxm_';

	/** The longest name a client may give itself. Longer ones are cut. */
	const CLIENT_NAME_MAX_LENGTH = 80;

	/** What a client that sent no usable name is called. */
	const CLIENT_NAME_FALLBACK = 'AI assistant';

	/** A self-registered client nobody ever authorized is removed after this long. */
	const UNUSED_CLIENT_TTL = 86400;          // 24 hours

	/** A self-registered client without a live token, unused for this long, is removed. */
	const IDLE_CLIENT_TTL = 7776000;          // 90 days

	/**
	 * How long a connection survives without use, in seconds.
	 *
	 * The store's "Days a connection lasts" setting, which is what a customer experiences as "how
	 * long before I have to approve my assistant again" — rotation renews it on every use, so this
	 * only bites on an idle one.
	 *
	 * The FORM refuses anything below 1 (`min` on the property), which is where an operator gets told
	 * why. This fallback is for values that never went through it — a row written by SQL, or one that
	 * predates the constraint — because a zero here issues refresh tokens that are already expired and
	 * locks every customer out on their next call.
	 *
	 * @return int
	 */
	public static function getRefreshTtl() {

		$days = (int) CbSettings::getInstance()->get('agent_connection_days', 0);

		if ($days < 1) {
			return self::REFRESH_TTL;
		}

		return $days * 86400;

	}

	// ------------------------------------------------------------------------------------------------
	// Identity: this server's own URLs
	// ------------------------------------------------------------------------------------------------

	/**
	 * The base URL of this install (scheme + host), no trailing slash. The issuer identifier and the
	 * root the other URLs are built from.
	 *
	 * @return string
	 */
	public static function getIssuer() {
		$uri = KenedoPlatform::p()->getUrlBase();
		return rtrim(preg_replace('#^(https?://[^/]+).*$#', '$1', $uri), '/');
	}

	/**
	 * The canonical resource URI of the MCP endpoint - what a token is issued FOR, and what a client
	 * names in its `resource` parameter (RFC 8707). No language prefix and no trailing slash: the
	 * canonical form, matched case-insensitively on scheme+host by validateResource().
	 *
	 * @return string
	 */
	public static function getResourceUri() {
		return self::getIssuer().'/cbx-api/mcp';
	}

	/**
	 * One of the AS endpoint URLs.
	 *
	 * @param string $task authorize | token | register
	 * @return string
	 */
	public static function getEndpoint($task) {
		return self::getIssuer().'/cbx-api/oauth/'.$task;
	}

	/**
	 * The canonical Protected Resource Metadata URL (RFC 9728): /.well-known/oauth-protected-resource
	 * is inserted between the host and the resource's own path. This is the value the MCP endpoint
	 * advertises in its 401 `WWW-Authenticate: ... resource_metadata="…"` header, so a client can
	 * bootstrap the whole OAuth flow from one unauthenticated request. Language-neutral and served
	 * directly - the system plugin suppresses the language filter's add-prefix redirect for our own
	 * paths, so this URL answers 200 as fetched, on any HTTP method.
	 *
	 * @return string
	 */
	public static function getPrMetadataUrl() {
		return self::getIssuer().'/.well-known/oauth-protected-resource/cbx-api/mcp';
	}

	/**
	 * @param string $resource The `resource` a client presented (RFC 8707), or a token's stored
	 *                         audience.
	 * @return bool Whether it names this server's MCP endpoint. Compared case-insensitively over the
	 *              whole URI with a trailing slash tolerated; the canonical path is all lowercase, so
	 *              lowercasing the path too (though RFC 3986 makes it case-sensitive) never causes a
	 *              false match here and keeps the comparison simple.
	 */
	public static function validateResource($resource) {

		$got = rtrim(strtolower(trim((string) $resource)), '/');

		// A MISSING resource is accepted and means "this server". RFC 8707 is a hint about which
		// resource a token is being requested for; it is not a credential and it is not stored. The
		// audience written onto every token is getResourceUri() - this server's own canonical MCP URL -
		// no matter what the client sent, so DEMANDING the parameter buys no security at all. It only
		// turns away clients that do not send it, and there are plenty: MCP made resource indicators a
		// MUST only in revision 2025-06-18, while this server still answers the two revisions before it
		// (ConfigboxMcpHelper::PROTOCOL_VERSIONS). Refusing to authorize a client we are happy to talk
		// MCP to would be an odd place to draw a line.
		//
		// A resource that names something ELSE is still refused: that client believes it is talking to
		// a different server, and telling it so is more useful than silently issuing a token for an
		// audience it did not ask for.
		if ($got === '') {
			return true;
		}

		$want = rtrim(strtolower(self::getResourceUri()), '/');

		return $got === $want;
	}

	// ------------------------------------------------------------------------------------------------
	// Metadata documents
	// ------------------------------------------------------------------------------------------------

	/**
	 * Authorization Server Metadata (RFC 8414), served at /.well-known/oauth-authorization-server.
	 *
	 * @return array
	 */
	public static function buildAsMetadata() {
		return array(
			'issuer'                                => self::getIssuer(),
			'authorization_endpoint'                => self::getEndpoint('authorize'),
			'token_endpoint'                        => self::getEndpoint('token'),
			'registration_endpoint'                 => self::getEndpoint('register'),
			'scopes_supported'                      => self::supportedScopes(),
			'response_types_supported'              => array('code'),
			'grant_types_supported'                 => array('authorization_code', 'refresh_token', 'client_credentials'),
			'code_challenge_methods_supported'      => array('S256'),
			// 'none' is the assistant a customer connects (PKCE is its proof); the secret methods are a
			// machine client the store set up for one customer (client_credentials).
			'token_endpoint_auth_methods_supported' => array('none', 'client_secret_post', 'client_secret_basic', 'private_key_jwt'),
			'token_endpoint_auth_signing_alg_values_supported' => array_keys(ConfigboxClientAssertion::ALGORITHMS),
			// RFC 9207: every authorization response (the code and the error redirect alike) carries
			// `iss`, so a client that talks to several authorization servers can tell which one
			// answered and refuse a response mixed up from another.
			'authorization_response_iss_parameter_supported' => true,
		);
	}

	/**
	 * Protected Resource Metadata (RFC 9728), served at
	 * /.well-known/oauth-protected-resource/cbx-api/mcp. Names this server as its own AS.
	 *
	 * @return array
	 */
	public static function buildPrMetadata() {
		return array(
			'resource'                => self::getResourceUri(),
			'authorization_servers'   => array(self::getIssuer()),
			'scopes_supported'        => self::supportedScopes(),
			'bearer_methods_supported' => array('header'),
		);
	}

	/**
	 * The scopes the OAuth flow can issue - the storefront scopes only. A customer's agent shops; it
	 * never gets a back-office scope, and the isolation rule would refuse a mix anyway.
	 *
	 * @return string[]
	 */
	/**
	 * What an assistant connected for this customer is given: everything the customer is permitted,
	 * whatever the client asked for. Owner's rule - a connection that silently lacks a permission the
	 * person has only confuses them; the consent page lists each permission and the store's switches
	 * (agent access, order approval, limits) still apply on every call.
	 *
	 * Ordering is left out for a sales partner's people whose company may place quotes only.
	 *
	 * @param int $cbUserId
	 * @return string[]
	 */
	public static function getPermittedScopes($cbUserId) {

		$scopes = array(
			ConfigboxApiTokenHelper::scope(ConfigboxApiTokenHelper::AREA_STOREFRONT, ConfigboxApiTokenHelper::LEVEL_READ),
			ConfigboxApiTokenHelper::scope(ConfigboxApiTokenHelper::AREA_STOREFRONT, ConfigboxApiTokenHelper::LEVEL_WRITE),
		);

		$partyId = (int) ConfigboxCommerce2Party::getPartyIdForCbUser((int) $cbUserId, false);

		if ($partyId === 0 || ConfigboxCommerce2Partner::mayPlaceOrders($partyId)) {
			$scopes[] = ConfigboxApiTokenHelper::scope(ConfigboxApiTokenHelper::AREA_STOREFRONT, ConfigboxApiTokenHelper::LEVEL_ORDER);
		}

		return $scopes;
	}

	public static function supportedScopes() {
		return array(
			ConfigboxApiTokenHelper::scope(ConfigboxApiTokenHelper::AREA_STOREFRONT, ConfigboxApiTokenHelper::LEVEL_READ),
			ConfigboxApiTokenHelper::scope(ConfigboxApiTokenHelper::AREA_STOREFRONT, ConfigboxApiTokenHelper::LEVEL_WRITE),
			ConfigboxApiTokenHelper::scope(ConfigboxApiTokenHelper::AREA_STOREFRONT, ConfigboxApiTokenHelper::LEVEL_ORDER),
		);
	}

	// ------------------------------------------------------------------------------------------------
	// Clients (dynamic registration)
	// ------------------------------------------------------------------------------------------------

	/**
	 * Registers a client (RFC 7591) and returns its metadata. Public clients only: no secret is
	 * issued - PKCE is the proof of possession instead, which is what OAuth 2.1 wants for a native/
	 * agent client that cannot keep a secret.
	 *
	 * @param string   $name         A human name for the client.
	 * @param string[] $redirectUris Its redirect URIs. Each must be https or a localhost URL.
	 * @return array The registration response.
	 * @throws Exception On no usable redirect URI.
	 */
	public static function registerClient($name, array $redirectUris) {

		// The name is the client's own claim and a customer reads it. See sanitiseClientName().
		$name = self::sanitiseClientName($name);

		$clean = array();

		foreach ($redirectUris as $uri) {
			$uri = trim((string) $uri);
			if ($uri !== '' && self::isAllowedRedirectUri($uri)) {
				$clean[] = $uri;
			}
		}

		if (!$clean) {
			throw new Exception('At least one redirect_uri is required, and each must be https:// or a localhost URL.');
		}

		$clientId = self::SELF_REGISTERED_PREFIX.ConfigboxApiTokenHelper::randomUrlToken(16);

		$db = KenedoPlatform::getDb();
		$db->setQuery("
			INSERT INTO `#__configbox_oauth_clients` (`client_id`, `client_name`, `redirect_uris`, `created`)
			VALUES (
				'".$db->getEscaped($clientId)."',
				'".$db->getEscaped($name)."',
				'".$db->getEscaped(json_encode($clean))."',
				'".$db->getEscaped(gmdate('Y-m-d H:i:s'))."'
			)
		");
		$db->query();

		return array(
			'client_id'                  => $clientId,
			'client_name'                => (string) $name,
			'redirect_uris'              => $clean,
			'token_endpoint_auth_method' => 'none',
			'grant_types'                => array('authorization_code', 'refresh_token'),
			'response_types'             => array('code'),
		);
	}

	/**
	 * A client's self-chosen name, made safe to show.
	 *
	 * Anybody can register a client, and the name it sends ends up in front of a customer - on the
	 * consent card, and on their account page next to the button that turns the thing off. It is a
	 * claim, not a fact (RFC 7591 §5 calls out exactly this impersonation risk). Nothing here can make
	 * it true; what it can do is keep it from being more than a short line of plain text: no markup, no
	 * control or direction-changing characters (which reorder what follows on screen), no run of
	 * blanks, and no room for a sentence that poses as the store's own wording. The screens then say
	 * that this is what the application calls itself.
	 *
	 * @param string $name
	 * @return string Never empty.
	 */
	public static function sanitiseClientName($name) {

		$name = (string) $name;

		// Markup, with what it wrapped where that was script or style.
		$name = preg_replace('#<(script|style)\b[^>]*>.*?</\1\s*>#is', ' ', $name);
		$name = strip_tags((string) $name);

		// Control characters, and the Unicode format characters: zero-width ones and the bidirectional
		// overrides. Invalid UTF-8 makes preg_replace answer NULL; such a name is no name.
		$stripped = preg_replace('/[\p{Cc}\p{Cf}\x{2028}\x{2029}]+/u', ' ', $name);
		$name = ($stripped === null) ? '' : $stripped;

		$name = trim((string) preg_replace('/\s+/u', ' ', $name));
		$name = trim(mb_substr($name, 0, self::CLIENT_NAME_MAX_LENGTH));

		return ($name === '') ? self::CLIENT_NAME_FALLBACK : $name;
	}

	/**
	 * @param string $clientId
	 * @return bool Whether this client registered itself - so its name is its own claim.
	 */
	public static function isSelfRegisteredClientId($clientId) {
		return (strpos((string) $clientId, self::SELF_REGISTERED_PREFIX) === 0);
	}

	/**
	 * Where a redirect address sends the customer back to, as a customer can read it: the host of an
	 * https address, or '' for a loopback address (an application on the customer's own device, which
	 * the screens say in words).
	 *
	 * This is the one thing about a self-registered client that is not its own claim: the code is
	 * only ever sent to an address the client registered, matched byte for byte.
	 *
	 * @param string $redirectUri
	 * @return string
	 */
	public static function getRedirectHost($redirectUri) {

		$parts = parse_url((string) $redirectUri);
		$host = isset($parts['host']) ? strtolower((string) $parts['host']) : '';

		if ($host === '127.0.0.1' || $host === 'localhost' || $host === '[::1]') {
			return '';
		}

		return $host;
	}

	/**
	 * @param string $clientId
	 * @return object|null {client_id, client_name, redirect_uris(array)} or null.
	 */
	public static function getClient($clientId) {

		$db = KenedoPlatform::getDb();
		$db->setQuery("SELECT * FROM `#__configbox_oauth_clients` WHERE `client_id` = '".$db->getEscaped((string) $clientId)."'");
		$row = $db->loadObject();

		if (!$row) {
			return null;
		}

		$row->redirect_uris = json_decode($row->redirect_uris, true) ?: array();
		return $row;
	}

	/**
	 * Exact-match check: the redirect_uri a request carries must be one the client registered,
	 * byte-for-byte (OAuth 2.1 forbids fuzzy matching - it is the open-redirect defence).
	 *
	 * @param object $client
	 * @param string $redirectUri
	 * @return bool
	 */
	public static function clientAllowsRedirect($client, $redirectUri) {
		return in_array((string) $redirectUri, $client->redirect_uris, true);
	}

	/**
	 * @param string $uri
	 * @return bool https, or a localhost/127.0.0.1 URL (OAuth 2.1 §1.5: redirect URIs must be
	 *              localhost or HTTPS).
	 */
	public static function isAllowedRedirectUri($uri) {

		$parts = parse_url($uri);

		if ($parts === false || empty($parts['scheme']) || empty($parts['host'])) {
			return false;
		}

		if (isset($parts['fragment'])) {
			return false; // a redirect URI must not carry a fragment
		}

		$host = strtolower($parts['host']);

		if ($parts['scheme'] === 'https') {
			return true;
		}

		// A native client's loopback redirect: http://127.0.0.1:<port>/… or http://localhost/…
		if ($parts['scheme'] === 'http' && ($host === '127.0.0.1' || $host === 'localhost' || $host === '[::1]')) {
			return true;
		}

		return false;
	}

	// ------------------------------------------------------------------------------------------------
	// The pending authorize request (stashed across the login round-trip)
	// ------------------------------------------------------------------------------------------------

	/**
	 * Stashes a validated authorize request server-side and returns a short opaque key. Only the key
	 * travels through the host login's `return` round-trip, so the (long, colon-and-slash-heavy)
	 * authorize URL never has to survive Joomla's BASE64/isInternal filtering.
	 *
	 * @param array $request The validated request params.
	 * @return string request_id
	 */
	public static function stashRequest(array $request) {

		$requests = KSession::get(self::REQUEST_SESSION_KEY, array(), 'com_configbox');
		if (!is_array($requests)) {
			$requests = array();
		}

		// Drop expired stashes so the session does not grow without bound.
		$now = time();
		foreach ($requests as $key => $stored) {
			if (!isset($stored['expires']) || $stored['expires'] < $now) {
				unset($requests[$key]);
			}
		}

		$requestId = ConfigboxApiTokenHelper::randomUrlToken(16);
		$request['expires'] = $now + self::REQUEST_TTL;
		$requests[$requestId] = $request;

		KSession::set(self::REQUEST_SESSION_KEY, $requests, 'com_configbox');

		return $requestId;
	}

	/**
	 * @param string $requestId
	 * @return array|null The stashed request, or null if unknown/expired.
	 */
	public static function loadRequest($requestId) {

		$requests = KSession::get(self::REQUEST_SESSION_KEY, array(), 'com_configbox');

		if (!is_array($requests) || !isset($requests[$requestId])) {
			return null;
		}

		$request = $requests[$requestId];

		if (!isset($request['expires']) || $request['expires'] < time()) {
			return null;
		}

		return $request;
	}

	/**
	 * @param string $requestId
	 * @return void
	 */
	public static function forgetRequest($requestId) {
		$requests = KSession::get(self::REQUEST_SESSION_KEY, array(), 'com_configbox');
		if (is_array($requests) && isset($requests[$requestId])) {
			unset($requests[$requestId]);
			KSession::set(self::REQUEST_SESSION_KEY, $requests, 'com_configbox');
		}
	}

	// ------------------------------------------------------------------------------------------------
	// Authorization codes
	// ------------------------------------------------------------------------------------------------

	/**
	 * Issues a single-use authorization code, storing only its hash and the PKCE challenge (never the
	 * verifier - the client keeps that and proves it at the token endpoint).
	 *
	 * @param string $clientId
	 * @param int    $cbUserId       The customer who consented (from the host login).
	 * @param string $redirectUri
	 * @param string $codeChallenge  The PKCE S256 challenge.
	 * @param string $scope
	 * @param string $resource
	 * @return string The code (returned once).
	 */
	public static function issueCode($clientId, $cbUserId, $redirectUri, $codeChallenge, $scope, $resource, $orderLimitNet = null) {

		$orderLimitNet = ConfigboxCommerce2Mandate::normaliseLimit($orderLimitNet);

		// The code carries the customer the eventual token shops as; a code with no customer would
		// mint an unbound token that silently drops to public pricing. Never store one.
		if ((int) $cbUserId <= 0) {
			throw new Exception('server_error: cannot issue an authorization code without a signed-in customer.');
		}

		$code    = ConfigboxApiTokenHelper::randomUrlToken(32);
		$expires = gmdate('Y-m-d H:i:s', time() + self::CODE_TTL);

		$db = KenedoPlatform::getDb();
		$db->setQuery("
			INSERT INTO `#__configbox_oauth_auth_codes`
				(`code_hash`, `client_id`, `cb_user_id`, `redirect_uri`, `code_challenge`, `scope`, `resource`, `expires`, `used`, `order_limit_net`)
			VALUES (
				'".$db->getEscaped(ConfigboxApiTokenHelper::hashSecret($code))."',
				'".$db->getEscaped((string) $clientId)."',
				".(int) $cbUserId.",
				'".$db->getEscaped((string) $redirectUri)."',
				'".$db->getEscaped((string) $codeChallenge)."',
				'".$db->getEscaped((string) $scope)."',
				'".$db->getEscaped((string) $resource)."',
				'".$db->getEscaped($expires)."',
				0,
				".($orderLimitNet === null ? 'NULL' : (float) $orderLimitNet)."
			)
		");
		$db->query();

		return $code;
	}

	/**
	 * Redeems an authorization code: verifies the client, the redirect_uri, the PKCE verifier, and
	 * expiry, and BURNS the code atomically. The burn is a conditional UPDATE whose affected-row
	 * count is checked, so two concurrent redemptions of one code cannot both succeed.
	 *
	 * @param string $code
	 * @param string $clientId
	 * @param string $redirectUri
	 * @param string $verifier    The PKCE code_verifier.
	 * @return object The code row (client_id, cb_user_id, scope, resource).
	 * @throws Exception On any failure - one message per failure kind, so the token endpoint answers
	 *                   the right OAuth error.
	 */
	public static function redeemCode($code, $clientId, $redirectUri, $verifier) {

		$db = KenedoPlatform::getDb();
		$hash = ConfigboxApiTokenHelper::hashSecret((string) $code);

		$db->setQuery("SELECT * FROM `#__configbox_oauth_auth_codes` WHERE `code_hash` = '".$db->getEscaped($hash)."'");
		$row = $db->loadObject();

		if (!$row) {
			throw new Exception('invalid_grant: the authorization code is unknown.');
		}

		if ((int) $row->used === 1) {
			// A replayed code. OAuth 2.1 says to treat this as an attack: revoke tokens already
			// issued from it. We at least refuse loudly; the tokens are short-lived.
			throw new Exception('invalid_grant: the authorization code has already been used.');
		}

		if ($row->expires !== null && strtotime($row->expires.' UTC') < time()) {
			throw new Exception('invalid_grant: the authorization code has expired.');
		}

		if (!hash_equals((string) $row->client_id, (string) $clientId)) {
			throw new Exception('invalid_grant: the authorization code was issued to a different client.');
		}

		if (!hash_equals((string) $row->redirect_uri, (string) $redirectUri)) {
			throw new Exception('invalid_grant: the redirect_uri does not match the one the code was issued for.');
		}

		if (!self::verifyPkce((string) $verifier, (string) $row->code_challenge)) {
			throw new Exception('invalid_grant: the PKCE code_verifier does not match.');
		}

		// THE BURN. Conditional on still-unused, and we require exactly one row changed. A second
		// redemption in flight loses the race and gets 0 rows, so it cannot also mint a token.
		$db->setQuery("UPDATE `#__configbox_oauth_auth_codes` SET `used` = 1 WHERE `id` = ".(int) $row->id." AND `used` = 0");
		$db->query();

		if ((int) $db->getAffectedRows() !== 1) {
			throw new Exception('invalid_grant: the authorization code has already been used.');
		}

		return $row;
	}

	// ------------------------------------------------------------------------------------------------
	// PKCE
	// ------------------------------------------------------------------------------------------------

	/**
	 * S256 only. `BASE64URL(SHA256(verifier))` must equal the stored challenge, compared with
	 * hash_equals. `plain` is not accepted - the challenge is always the hash.
	 *
	 * @param string $verifier
	 * @param string $challenge
	 * @return bool
	 */
	public static function verifyPkce($verifier, $challenge) {

		if ($verifier === '' || $challenge === '') {
			return false;
		}

		$computed = rtrim(strtr(base64_encode(hash('sha256', $verifier, true)), '+/', '-_'), '=');

		return hash_equals($challenge, $computed);
	}

	// ------------------------------------------------------------------------------------------------
	// Issuing and refreshing tokens
	// ------------------------------------------------------------------------------------------------

	/**
	 * Issues an access token (+ refresh token) for a redeemed code, bound to the code's customer,
	 * scope, and this server's resource as the audience.
	 *
	 * @param string $clientId
	 * @param int    $cbUserId
	 * @param string $scope     Space- or comma-separated storefront scopes.
	 * @param string $resource
	 * @return array The RFC 6749 token response.
	 */
	public static function issueTokens($clientId, $cbUserId, $scope, $resource, $orderLimitNet = null, $withRefresh = true) {

		// No token for an account that may not use an agent (ConfigboxAgentAccess). Every grant comes
		// through here: a code, a renewal, a machine client's secret.
		self::assertAgentUse($cbUserId);

		// What the customer said this assistant may order by itself. It rides on the access token, and
		// on the refresh token so a renewed access token keeps the same ceiling.
		$orderLimitNet = ConfigboxCommerce2Mandate::normaliseLimit($orderLimitNet);

		$scopes = self::parseScopeString($scope);

		// NAME THE TOKEN AFTER THE ASSISTANT, not its client id. This string is what the CUSTOMER
		// reads on their account page, next to a button that turns the thing off - "Acme Shopping
		// Assistant" tells them what they are switching off, "oauth client cbxc_WTmGf8sfaa1JSl3hmjXSwQ"
		// does not. The client supplied a human name when it registered; using it costs one lookup.
		// The client id is on the token in its own column either way, so nothing is lost for support.
		// Cleaned again on the way out: clients registered before names were cleaned are still on file.
		$client = self::getClient($clientId);
		$name = self::sanitiseClientName($client ? (string) $client->client_name : '');

		$access = ConfigboxApiTokenHelper::mintForOauth(
			$name,
			$scopes,
			(int) $cbUserId,
			self::getResourceUri(),
			$clientId,
			self::ACCESS_TOKEN_TTL
		);

		// The connection gets its row and its name the moment it exists (ConfigboxAgentAccess): the
		// customer sees it named, and the agent activity list can be narrowed to it.
		ConfigboxAgentAccess::ensureConnection((object) array('id' => 0, 'name' => $name, 'client_id' => (string) $clientId, 'cb_user_id' => (int) $cbUserId));

		if ($orderLimitNet !== null) {
			$parts = explode('_', $access['token'], 3);
			$db = KenedoPlatform::getDb();
			$db->setQuery("UPDATE `#__configbox_api_tokens` SET `order_limit_net` = ".(float) $orderLimitNet." WHERE `id` = ".(int) $parts[1]);
			$db->query();
		}

		$out = array(
			'access_token'  => $access['token'],
			'token_type'    => 'Bearer',
			'expires_in'    => self::ACCESS_TOKEN_TTL,
			'scope'         => implode(' ', $scopes),
		);

		// A machine client asks again with its secret; it gets no refresh token (RFC 6749 4.4.3).
		if ($withRefresh) {
			$out['refresh_token'] = self::issueRefresh($clientId, (int) $cbUserId, implode(',', $scopes), $orderLimitNet);
		}

		return $out;
	}

	/**
	 * @param string $clientId
	 * @param int    $cbUserId
	 * @param string $scope
	 * @return string The refresh token (returned once).
	 */
	public static function issueRefresh($clientId, $cbUserId, $scope, $orderLimitNet = null) {

		$refresh = ConfigboxApiTokenHelper::randomUrlToken(32);
		$expires = gmdate('Y-m-d H:i:s', time() + self::getRefreshTtl());

		$db = KenedoPlatform::getDb();
		$db->setQuery("
			INSERT INTO `#__configbox_oauth_refresh_tokens`
				(`refresh_hash`, `client_id`, `cb_user_id`, `scope`, `audience`, `expires`, `revoked`, `order_limit_net`)
			VALUES (
				'".$db->getEscaped(ConfigboxApiTokenHelper::hashSecret($refresh))."',
				'".$db->getEscaped((string) $clientId)."',
				".(int) $cbUserId.",
				'".$db->getEscaped((string) $scope)."',
				'".$db->getEscaped(self::getResourceUri())."',
				'".$db->getEscaped($expires)."',
				0,
				".($orderLimitNet === null ? 'NULL' : (float) $orderLimitNet)."
			)
		");
		$db->query();

		return $refresh;
	}

	/**
	 * Redeems a refresh token: verifies it, ROTATES it (revokes the old, issues a new one alongside a
	 * new access token). Rotation is OAuth 2.1's requirement for public clients - a stolen refresh
	 * token is usable at most once before the legitimate client's next refresh invalidates it.
	 *
	 * A refresh token whose connection was turned off is revoked (endConnection()) and so refused
	 * here like any other revoked one; so is one whose client is no longer on file.
	 *
	 * @param string $refresh
	 * @param string $clientId
	 * @return array The token response.
	 * @throws Exception On an invalid/expired/revoked/mismatched refresh token.
	 */
	/**
	 * Refuses to issue a token for an account that may not use an agent - the store runs "on request"
	 * and has not enabled it, or switched it off for this one account.
	 *
	 * @param int $cbUserId
	 * @throws Exception "unauthorized_client: ..." with a sentence the client can show its person.
	 */
	public static function assertAgentUse($cbUserId) {

		if ((int) $cbUserId > 0 && ConfigboxAgentAccess::isSwitchedOn() && !ConfigboxAgentAccess::mayUseAgents((int) $cbUserId)) {
			throw new Exception('unauthorized_client: '.ConfigboxAgentAccess::getRefusal((int) $cbUserId));
		}
	}

	public static function redeemRefresh($refresh, $clientId) {

		$db = KenedoPlatform::getDb();
		$hash = ConfigboxApiTokenHelper::hashSecret((string) $refresh);

		$db->setQuery("SELECT * FROM `#__configbox_oauth_refresh_tokens` WHERE `refresh_hash` = '".$db->getEscaped($hash)."'");
		$row = $db->loadObject();

		if (!$row || (int) $row->revoked === 1) {
			throw new Exception('invalid_grant: the refresh token is unknown or revoked.');
		}

		if ($row->expires !== null && strtotime($row->expires.' UTC') < time()) {
			throw new Exception('invalid_grant: the refresh token has expired.');
		}

		if (!hash_equals((string) $row->client_id, (string) $clientId)) {
			throw new Exception('invalid_grant: the refresh token was issued to a different client.');
		}

		// A client that is gone (removed by the clean-up, or by hand) or switched off renews nothing.
		$client = self::getClient($clientId);

		if (!$client || (int) $client->revoked === 1) {
			throw new Exception('invalid_grant: the refresh token is unknown or revoked.');
		}

		// Asked BEFORE the refresh token is used up: an account that lost the permission keeps its
		// connection, and renews as before once the store has given the permission back.
		self::assertAgentUse((int) $row->cb_user_id);

		// Rotate: revoke this one (conditionally, so a concurrent use cannot double-issue), then mint
		// the new pair.
		$db->setQuery("UPDATE `#__configbox_oauth_refresh_tokens` SET `revoked` = 1 WHERE `id` = ".(int) $row->id." AND `revoked` = 0");
		$db->query();

		if ((int) $db->getAffectedRows() !== 1) {
			throw new Exception('invalid_grant: the refresh token has already been used.');
		}

		// The renewed pair carries what the customer is permitted NOW (getPermittedScopes()): a connection
		// made with fewer permissions widens, one whose company lost ordering narrows.
		$scope = ((int) $row->cb_user_id > 0) ? implode(' ', self::getPermittedScopes((int) $row->cb_user_id)) : (string) $row->scope;

		return self::issueTokens($clientId, (int) $row->cb_user_id, $scope, self::getResourceUri(), isset($row->order_limit_net) ? $row->order_limit_net : null);
	}

	// ================================================================================================
	// Ending a connection
	// ================================================================================================

	/**
	 * Ends a connection: everything one client holds for one customer.
	 *
	 * A CONNECTION is the pair *client × customer* (ConfigboxApiTokenHelper::getConnectionKey()). It
	 * has no row of its own - it is the set of credentials that carry both ids - so ending it means
	 * ending each kind, and none may be left out, or the one left renews the rest:
	 *
	 *   - the access tokens, so the next call is refused;
	 *   - the refresh tokens, so the client cannot renew (this is what "Turn off" missed: the access
	 *     token was revoked, the refresh token redeemed for a new one within the hour);
	 *   - authorization codes not yet exchanged, so a consent given a moment before the switch-off
	 *     does not turn into tokens after it;
	 *   - for a machine client, the client itself. It has no refresh token; it asks again with its
	 *     secret. A machine client is set up for exactly one customer, so switching the client off IS
	 *     withdrawing its authorization for that customer - there is nobody else it could act for.
	 *
	 * What it does NOT do is remember the pair as blocked. A customer who turned an assistant off and
	 * later connects it again, signing in and consenting, has changed their mind, and that is theirs
	 * to do. A machine client stays off until the store sets one up again.
	 *
	 * @param string $clientId
	 * @param int    $cbUserId
	 * @return void
	 */
	public static function endConnection($clientId, $cbUserId) {

		$clientId = (string) $clientId;
		$cbUserId = (int) $cbUserId;

		if ($clientId === '' || $cbUserId <= 0) {
			return;
		}

		$db = KenedoPlatform::getDb();

		$db->setPreparedQuery("UPDATE `#__configbox_api_tokens` SET `revoked` = 1 WHERE `client_id` = ? AND `cb_user_id` = ? AND `revoked` = 0", array($clientId, $cbUserId));
		$db->query();

		$db->setPreparedQuery("UPDATE `#__configbox_oauth_refresh_tokens` SET `revoked` = 1 WHERE `client_id` = ? AND `cb_user_id` = ? AND `revoked` = 0", array($clientId, $cbUserId));
		$db->query();

		$db->setPreparedQuery("UPDATE `#__configbox_oauth_auth_codes` SET `used` = 1 WHERE `client_id` = ? AND `cb_user_id` = ? AND `used` = 0", array($clientId, $cbUserId));
		$db->query();

		// Only the machine client that is this customer's. A self-registered client serves whoever
		// consents to it; one customer turning it off must not switch it off for the others.
		$db->setPreparedQuery("UPDATE `#__configbox_oauth_clients` SET `revoked` = 1 WHERE `client_id` = ? AND `cb_user_id` = ? AND `client_secret_hash` IS NOT NULL", array($clientId, $cbUserId));
		$db->query();

		KLog::log('The connection of client "'.$clientId.'" for customer '.$cbUserId.' was ended.', 'debug');
	}

	// ================================================================================================
	// Housekeeping
	// ================================================================================================

	/**
	 * Removes what registration and authorization leave behind. Called by the scheduled clean-up
	 * (ConfigboxModelCleanup::cleanUp()); nothing else has to be set up for it.
	 *
	 * Registration is open: anybody can POST a client, and until now nothing ever deleted one. So:
	 *
	 *   - a self-registered client that NOBODY EVER AUTHORIZED (no code, no token, no refresh token
	 *     names it) is removed a day after it registered. A real client is authorized within minutes
	 *     of registering - the registration is the first step of connecting;
	 *   - a self-registered client WITHOUT A LIVE TOKEN that has not been used for 90 days is removed
	 *     with its dead refresh tokens. Its access tokens stay, revoked or expired as they are: they
	 *     are the customer's record of what was connected. Such a client registers again when its
	 *     person connects it again;
	 *   - authorization codes past their expiry are removed. A code lives five minutes; after that
	 *     the row proves nothing (a replay of an expired code is refused as unknown).
	 *
	 * Machine clients are never touched: the store made them, and the store removes them.
	 *
	 * @return int[] clients, codes, refreshTokens - how many rows of each went.
	 */
	public static function prune() {

		$db = KenedoPlatform::getDb();
		$now = gmdate('Y-m-d H:i:s');
		$report = array('clients' => 0, 'codes' => 0, 'refreshTokens' => 0);

		$db->setPreparedQuery("DELETE FROM `#__configbox_oauth_auth_codes` WHERE `expires` IS NOT NULL AND `expires` < ?", array($now));
		$db->query();
		$report['codes'] = (int) $db->getAffectedRows();

		// Never authorized. (Its codes, had there been any, are gone by now at the latest - which is
		// right: a consent nobody exchanged within five minutes connected nothing.)
		$db->setPreparedQuery("
			SELECT c.`client_id`
			FROM `#__configbox_oauth_clients` AS c
			WHERE c.`client_secret_hash` IS NULL
			  AND c.`created` < ?
			  AND NOT EXISTS (SELECT 1 FROM `#__configbox_api_tokens` AS t WHERE t.`client_id` = c.`client_id`)
			  AND NOT EXISTS (SELECT 1 FROM `#__configbox_oauth_refresh_tokens` AS r WHERE r.`client_id` = c.`client_id`)
			  AND NOT EXISTS (SELECT 1 FROM `#__configbox_oauth_auth_codes` AS a WHERE a.`client_id` = c.`client_id`)
			  AND NOT EXISTS (SELECT 1 FROM `#__cbx_assistant_app` AS app WHERE app.`client_id` = c.`client_id` AND app.`ended_at` IS NULL AND app.`refresh_expires_at` > UTC_TIMESTAMP())",
			array(gmdate('Y-m-d H:i:s', time() - self::UNUSED_CLIENT_TTL))
		);
		$clientIds = (array) $db->loadResultList();

		// Long unused: registered that long ago, nothing live, and no token made or used since.
		$idleBefore = gmdate('Y-m-d H:i:s', time() - self::IDLE_CLIENT_TTL);

		$db->setPreparedQuery("
			SELECT c.`client_id`
			FROM `#__configbox_oauth_clients` AS c
			WHERE c.`client_secret_hash` IS NULL
			  AND c.`created` < ?
			  AND NOT EXISTS (
				SELECT 1 FROM `#__configbox_api_tokens` AS t
				WHERE t.`client_id` = c.`client_id`
				  AND ((t.`revoked` = 0 AND (t.`expires` IS NULL OR t.`expires` > ?)) OR t.`created` > ? OR t.`last_used` > ?)
			  )
			  AND NOT EXISTS (
				SELECT 1 FROM `#__configbox_oauth_refresh_tokens` AS r
				WHERE r.`client_id` = c.`client_id` AND r.`revoked` = 0 AND (r.`expires` IS NULL OR r.`expires` > ?)
			  )
			  AND NOT EXISTS (SELECT 1 FROM `#__configbox_oauth_auth_codes` AS a WHERE a.`client_id` = c.`client_id`)
			  AND NOT EXISTS (SELECT 1 FROM `#__cbx_assistant_app` AS app WHERE app.`client_id` = c.`client_id` AND app.`ended_at` IS NULL AND app.`refresh_expires_at` > UTC_TIMESTAMP())",
			array($idleBefore, $now, $idleBefore, $idleBefore, $now)
		);
		$clientIds = array_values(array_unique(array_merge($clientIds, (array) $db->loadResultList())));

		foreach (array_chunk($clientIds, 200) as $chunk) {

			$db->setPreparedQuery("DELETE FROM `#__configbox_oauth_refresh_tokens` WHERE `client_id` IN (:ids)", array('ids' => $chunk));
			$db->query();
			$report['refreshTokens'] += (int) $db->getAffectedRows();

			$db->setPreparedQuery("DELETE FROM `#__configbox_oauth_clients` WHERE `client_secret_hash` IS NULL AND `client_id` IN (:ids)", array('ids' => $chunk));
			$db->query();
			$report['clients'] += (int) $db->getAffectedRows();
		}

		return $report;
	}

	// ================================================================================================
	// Machine clients (client_credentials)
	// ================================================================================================

	/**
	 * Set up a machine client: a purchasing system or an unattended agent that buys for ONE customer
	 * with nobody at a browser to click "Allow". The store creates it (CLI), bound to that customer,
	 * with the scopes and the order ceiling it may have; the client then fetches access tokens with
	 * its id and secret (grant_type=client_credentials).
	 *
	 * The secret is returned ONCE - only its hash is kept.
	 *
	 * @param string     $name
	 * @param int        $cbUserId      The customer it buys for.
	 * @param string[]   $scopes        Storefront scopes.
	 * @param float|null $orderLimitNet What it may order alone, net per order. null = no ceiling of its own.
	 * @return array client_id, client_secret, client_name, scopes, cb_user_id, order_limit_net
	 * @throws KenedoValidationException
	 */
	public static function createMachineClient($name, $cbUserId, array $scopes, $orderLimitNet = null) {

		$name = trim((string) $name);
		$cbUserId = (int) $cbUserId;

		if ($name === '') {
			throw new KenedoValidationException('A machine client needs a name, so the customer and the store can tell what it is.');
		}

		$db = KenedoPlatform::getDb();
		$db->setQuery("SELECT `id` FROM `#__configbox_users` WHERE `id` = ".$cbUserId." AND `is_temporary` = 0");

		if ($cbUserId <= 0 || !$db->loadResult()) {
			throw new KenedoValidationException('A machine client buys for one customer: name a ConfigBox customer with an account.');
		}

		$scopes = self::parseScopeString(implode(' ', $scopes));

		if (!$scopes) {
			throw new KenedoValidationException('A machine client needs at least one storefront scope: '.implode(', ', self::supportedScopes()).'.');
		}

		$orderLimitNet = ConfigboxCommerce2Mandate::normaliseLimit($orderLimitNet);
		$clientId = self::MACHINE_PREFIX.ConfigboxApiTokenHelper::randomUrlToken(16);
		$secret = ConfigboxApiTokenHelper::randomUrlToken(32);

		$db->setQuery("
			INSERT INTO `#__configbox_oauth_clients` (`client_id`, `client_name`, `redirect_uris`, `created`, `client_secret_hash`, `cb_user_id`, `scopes`, `order_limit_net`, `revoked`)
			VALUES (
				'".$db->getEscaped($clientId)."',
				'".$db->getEscaped(mb_substr($name, 0, 255))."',
				'[]',
				'".$db->getEscaped(gmdate('Y-m-d H:i:s'))."',
				'".$db->getEscaped(ConfigboxApiTokenHelper::hashSecret($secret))."',
				".$cbUserId.",
				'".$db->getEscaped(implode(',', $scopes))."',
				".($orderLimitNet === null ? 'NULL' : (float) $orderLimitNet).",
				0
			)
		");
		$db->query();

		return array(
			'client_id'       => $clientId,
			'client_secret'   => $secret,
			'client_name'     => $name,
			'scopes'          => $scopes,
			'cb_user_id'      => $cbUserId,
			'order_limit_net' => $orderLimitNet,
		);
	}

	/**
	 * Turn a machine client off, as the store (CLI). Its access tokens (one hour at most) are revoked
	 * with it. The customer's own "Turn off" reaches the same end through endConnection().
	 *
	 * @param string $clientId
	 * @return bool Whether there was such a client.
	 */
	public static function revokeMachineClient($clientId) {

		$db = KenedoPlatform::getDb();
		$db->setQuery("UPDATE `#__configbox_oauth_clients` SET `revoked` = 1 WHERE `client_id` = '".$db->getEscaped((string) $clientId)."' AND `client_secret_hash` IS NOT NULL");
		$db->query();
		$found = ((int) $db->getAffectedRows() === 1);

		$db->setQuery("UPDATE `#__configbox_api_tokens` SET `revoked` = 1 WHERE `client_id` = '".$db->getEscaped((string) $clientId)."'");
		$db->query();

		return $found;
	}

	/**
	 * The client_credentials grant: a machine client proves itself with its secret and gets an access
	 * token that shops as the customer it was set up for.
	 *
	 * @param string $clientId
	 * @param string $clientSecret
	 * @param string $scope Optional: a subset of the client's scopes. Empty = all of them.
	 * @return array The token response (no refresh token).
	 * @throws Exception "error_code: message"
	 */
	public static function issueForMachineClient($clientId, $clientSecret, $scope = '', $provenClient = null) {

		if ($provenClient !== null) {
			// Signed in with a key (ConfigboxClientAssertion::verify() checked the assertion).
			$client = $provenClient;
			$clientId = (string) $client->client_id;
		}
		else {
			$client = self::getClient($clientId);

			// One answer for unknown, not-a-machine-client, wrong secret, revoked and a client that
			// signs in with a key or an API key instead.
			if (!$client || empty($client->client_secret_hash) || (int) $client->revoked === 1
				|| !in_array((string) $client->auth_method, array('', 'client_secret'), true)
				|| !self::machineSecretMatches($client, (string) $clientSecret)) {
				throw new Exception('invalid_client: the client id or secret is not valid.');
			}
		}

		// A system access may name the addresses its system calls from (ConfigboxMachineAccess).
		if (!ConfigboxMachineAccess::isAddressAllowed($clientId)) {
			throw new Exception('unauthorized_client: this client is accepted only from the addresses its company listed for it.');
		}

		$granted = self::parseScopeString((string) $client->scopes);

		// ERP and iPaaS clients send scope values of their own identity provider's making (Entra's
		// "<resource>/.default", an audience URL): RFC 6749 §3.3 lets the server ignore what it does
		// not issue. Only the storefront scopes count; none of them asked for = what the client has.
		$ours = array_values(array_intersect(preg_split('/[\s,]+/', trim((string) $scope)), self::supportedScopes()));
		$wanted = $ours ? self::parseScopeString(implode(' ', $ours)) : $granted;

		foreach ($wanted as $one) {
			if (!ConfigboxApiTokenHelper::grantIncludes($granted, $one)) {
				throw new Exception('invalid_scope: this client may not have "'.$one.'".');
			}
		}

		if (!$wanted) {
			throw new Exception('invalid_scope: none of the requested scopes is one this server issues.');
		}

		return self::issueTokens($clientId, (int) $client->cb_user_id, implode(' ', $wanted), self::getResourceUri(), $client->order_limit_net, false);
	}

	/**
	 * The current secret, or the one it replaced while that one's overlap runs.
	 *
	 * @param object $client
	 * @param string $secret
	 * @return bool
	 */
	protected static function machineSecretMatches($client, $secret) {

		$hash = ConfigboxApiTokenHelper::hashSecret($secret);

		if (hash_equals((string) $client->client_secret_hash, $hash)) {
			return true;
		}

		return !empty($client->client_secret_prev_hash) && !empty($client->client_secret_prev_until)
			&& strcmp((string) $client->client_secret_prev_until, KenedoTimeHelper::getFormattedOnly('now', 'datetime')) > 0
			&& hash_equals((string) $client->client_secret_prev_hash, $hash);
	}

	/**
	 * A scope string (space- OR comma-separated) to a validated storefront scope list.
	 *
	 * @param string $scope
	 * @return string[]
	 * @throws Exception If a requested scope is not a storefront scope this flow can issue.
	 */
	public static function parseScopeString($scope) {

		$raw = preg_split('/[\s,]+/', trim((string) $scope));
		$requested = array();

		foreach ($raw as $one) {
			if ($one === '') {
				continue;
			}
			if (!in_array($one, self::supportedScopes(), true)) {
				throw new Exception('invalid_scope: "'.$one.'" is not a scope this store issues to an agent. Ask for '.implode(' or ', self::supportedScopes()).'.');
			}
			if (!in_array($one, $requested, true)) {
				$requested[] = $one;
			}
		}

		if (!$requested) {
			// No scope asked → what the 401 challenge advertises: everything an agent may be given.
			// The consent page lists each permission for the person to approve, so nothing is granted
			// unseen; a client that wants less asks for less.
			$requested = self::supportedScopes();
		}

		return $requested;
	}

}
