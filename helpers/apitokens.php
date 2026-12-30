<?php
defined('CB_VALID_ENTRY') or die();

use Rovexo\CbxCore\Api\Tokens\EntityAreas;
use Rovexo\CbxCore\Api\Tokens\NewTokens;
use Rovexo\CbxCore\Api\Tokens\PresentedTokens;
use Rovexo\CbxCore\Api\Tokens\ScopeGrants;
use Rovexo\CbxCore\Api\Tokens\ScopeLicence;
use Rovexo\CbxCore\Api\Tokens\ScopeLists;
use Rovexo\CbxCore\Api\Tokens\ScopePresets;
use Rovexo\CbxCore\Api\Tokens\StorefrontPublicCustomer;
use Rovexo\CbxCore\Api\Tokens\TokenList;
use Rovexo\CbxCore\Api\Tokens\TokenRevocation;
use Rovexo\CbxCore\Api\Tokens\TokenRows;
use Rovexo\CbxCore\Api\Tokens\TokenScopes;
use Rovexo\CbxCore\Api\Tokens\TokenSecrets;
use Rovexo\CbxCore\Cbx;
use Rovexo\CbxCore\Customer\Mandates\OrderLimitAmounts;

/**
 * ConfigboxApiTokenHelper - the name from before the namespaces: API bearer tokens, their scopes, making,
 * checking and revoking them. Every method forwards to a service; new code asks for that.
 *
 * THE TOKEN: `cbx_<id>_<secret>` - a prefix that makes a leaked token recognisable, the row's id (checking is
 * one read by the primary key), and 43 characters of secret that are never stored: only their SHA-256 is.
 * A token is shown once, when it is made.
 *
 * A SCOPE is `<area>:<level>` (catalog:manage, orders:view). A token holds scopes that act as one person
 * (storefront, account, partner) OR back-office scopes, never both.
 *
 * Rovexo\CbxCore\Api\Tokens:
 *   TokenScopes               the areas and levels, a scope's parts, the scopes there are and what they say
 *   ScopeGrants               whether a granted set covers a scope (write covers read, the floor, the two sides)
 *   ScopeLists                a list as somebody gave it made the list a token stores, or refused; the old names
 *   ScopePresets              the presets and their scopes
 *   EntityAreas               the area of an entity of the API
 *   ScopeLicence              the add-on of the licence a scope needs
 *   TokenSecrets              a new secret, its stored form, a token's parts
 *   NewTokens                 makes a token (mint(), mintForOauth()) and notes who made it
 *   PresentedTokens           checks a presented token (verify()) and notes its use (touch())
 *   TokenRows                 what a token's row says: its customer, connection, audience, scopes, expiry
 *   TokenRevocation           revokes a token, its connection or its system access
 *   TokenList                 every token without its hash
 *   StorefrontPublicCustomer  the customer record of the anonymous storefront tier
 *
 * Values are taken as callers always passed them (a number as text, NULL for none, a row that is no object);
 * a token's row is the row of `#__cbx_api_tokens` with every value as text, as before.
 *
 * @see docs/internal/modernization/old-and-new-names.md
 */
class ConfigboxApiTokenHelper {

	/** Marks a class that only forwards */
	const CBX_FACADE = true;

	/** Marks the string as a ConfigBox API token, for humans and for secret scanners. */
	const PREFIX = TokenSecrets::PREFIX;

	/** Bytes of entropy in the secret half. 32 = 256 bits. */
	const SECRET_BYTES = TokenSecrets::SECRET_BYTES;

	/** Who revoked a key (`revoked_by`, migration 3.8.255). */
	const REVOKED_BY_STORE         = TokenRevocation::BY_STORE;
	const REVOKED_BY_OWNER         = TokenRevocation::BY_OWNER;
	const REVOKED_BY_COMPANY_ADMIN = TokenRevocation::BY_COMPANY_ADMIN;

	/** How a key came about (`created_via`, migration 3.8.255); '' = not recorded (older keys; OAuth access tokens). */
	const CREATED_VIA_BACKOFFICE = NewTokens::VIA_BACKOFFICE;
	const CREATED_VIA_CLI        = NewTokens::VIA_CLI;
	const CREATED_VIA_CUSTOMER   = NewTokens::VIA_CUSTOMER;
	const CREATED_VIA_SYSTEM     = NewTokens::VIA_SYSTEM;
	/** Made by an AI agent through the MCP tool cbx_create_api_key (the back-office assistant or an outside agent). */
	const CREATED_VIA_AGENT      = NewTokens::VIA_AGENT;

	/** The day migration 3.8.255 started recording who made a key - older back-office keys say "not recorded". */
	const MAKER_RECORDED_SINCE = NewTokens::MAKER_RECORDED_SINCE;

	const AREA_CATALOG       = TokenScopes::AREA_CATALOG;
	const AREA_MATERIALS     = TokenScopes::AREA_MATERIALS;
	const AREA_QUOTES        = TokenScopes::AREA_QUOTES;
	const AREA_ORDERS        = TokenScopes::AREA_ORDERS;
	const AREA_PAYMENTS      = TokenScopes::AREA_PAYMENTS;
	const AREA_CUSTOMERS     = TokenScopes::AREA_CUSTOMERS;
	const AREA_CONVERSATIONS = TokenScopes::AREA_CONVERSATIONS;
	const AREA_SETTINGS      = TokenScopes::AREA_SETTINGS;
	const AREA_CONNECTIONS   = TokenScopes::AREA_CONNECTIONS;
	const AREA_SYSTEM        = TokenScopes::AREA_SYSTEM;
	const AREA_CODE          = TokenScopes::AREA_CODE;
	/** The areas that act as one customer - never combined with an area of the store. */
	const AREA_SHOP          = TokenScopes::AREA_SHOP;
	const AREA_ACCOUNT       = TokenScopes::AREA_ACCOUNT;
	const AREA_COMPANY       = TokenScopes::AREA_COMPANY;
	const AREA_PARTNER       = TokenScopes::AREA_PARTNER;

	const LEVEL_VIEW   = TokenScopes::LEVEL_VIEW;
	const LEVEL_MANAGE = TokenScopes::LEVEL_MANAGE;
	/** Shop only: commit the customer to a purchase. Covers manage and view. */
	const LEVEL_ORDER = TokenScopes::LEVEL_ORDER;

	/** The names from before 4.2 for a customization's code; the values are today's. */
	const AREA_STORE      = TokenScopes::AREA_SETTINGS;
	const AREA_ACCESS     = TokenScopes::AREA_CONNECTIONS;
	const AREA_STOREFRONT = TokenScopes::AREA_SHOP;
	const LEVEL_READ      = TokenScopes::LEVEL_VIEW;
	const LEVEL_WRITE     = TokenScopes::LEVEL_MANAGE;

	/** The separator between area and level in a scope string. */
	const SCOPE_SEPARATOR = TokenScopes::SEPARATOR;

	/** The areas that need a second add-on on top of `ai`: area => add-on. */
	const AREA_ADDONS = TokenScopes::AREA_ADDONS;

	/**
	 * @return array<string, array{label: string, holds: string, levels: string[]}>
	 * @see TokenScopes::getAreas()
	 */
	public static function getAreas() {
		return Cbx::get(TokenScopes::class)->getAreas();
	}

	/**
	 * Whether a scope acts as one person: storefront, account or partner.
	 *
	 * @param string $scope A scope string.
	 * @return bool
	 * @see TokenScopes::actsAsOnePerson()
	 */
	public static function isStorefrontScope($scope) {
		return Cbx::get(TokenScopes::class)->actsAsOnePerson((string) $scope);
	}

	/**
	 * @return string[] The areas whose scopes act as one person.
	 * @see TokenScopes::getPartyAreas()
	 */
	public static function getPartyAreas() {
		return Cbx::get(TokenScopes::class)->getPartyAreas();
	}

	/**
	 * @param string[] $granted
	 * @return bool Whether a granted set acts as one person.
	 * @see ScopeGrants::isStorefront()
	 */
	public static function grantIsStorefront(array $granted) {
		return Cbx::get(ScopeGrants::class)->isStorefront($granted);
	}

	/**
	 * @param string $area  An AREA_* value.
	 * @param string $level A LEVEL_* value.
	 * @return string The scope string, e.g. "orders:view".
	 * @see TokenScopes::of()
	 */
	public static function scope($area, $level) {
		return Cbx::get(TokenScopes::class)->of((string) $area, (string) $level);
	}

	/**
	 * @param string $area
	 * @return string The add-on the area needs besides `ai`, or ''
	 * @see TokenScopes::getAddonOfArea()
	 */
	public static function getAreaAddon($area) {
		// What is no text and no number is refused by the service's own declaration, as it always stopped here
		return Cbx::get(TokenScopes::class)->getAddonOfArea((is_scalar($area) || $area === null) ? (string) $area : $area);
	}

	/**
	 * @param string[] $scopes
	 * @return string The first add-on one of the scopes needs and the licence lacks, or ''
	 * @see ScopeLicence::getMissingAddon()
	 */
	public static function getUnlicensedScopeAddon(array $scopes) {
		return Cbx::get(ScopeLicence::class)->getMissingAddon($scopes);
	}

	/**
	 * @param string $scope
	 * @return array{0: string, 1: string}|null [area, level], or null if the string is not one.
	 * @see TokenScopes::parse()
	 */
	public static function parseScope($scope) {
		return Cbx::get(TokenScopes::class)->parse((string) $scope);
	}

	/**
	 * @return string[] Every grantable scope, in canonical order.
	 * @see TokenScopes::getKnown()
	 */
	public static function getKnownScopes() {
		return Cbx::get(TokenScopes::class)->getKnown();
	}

	/**
	 * @return string[] The scopes every back-office token has without being granted them.
	 * @see TokenScopes::getFloor()
	 */
	public static function getFloorScopes() {
		return Cbx::get(TokenScopes::class)->getFloor();
	}

	/**
	 * @return string[] Scope => description, in getKnownScopes() order
	 * @see TokenScopes::getDescriptions()
	 */
	public static function getScopeDescriptions() {
		return Cbx::get(TokenScopes::class)->getDescriptions();
	}

	/**
	 * @return array<string, array{scopes: string[], description: string}>
	 * @see ScopePresets::getAll()
	 */
	public static function getPresets() {
		return Cbx::get(ScopePresets::class)->getAll();
	}

	/**
	 * @return array<string, string> Entity name => area.
	 * @see EntityAreas::getAll()
	 */
	public static function getEntityAreas() {
		return Cbx::get(EntityAreas::class)->getAll();
	}

	/**
	 * @param string           $entity The entity name.
	 * @param KenedoModel|null $model  Its model, when the caller has it - consulted for getApiArea().
	 * @return string An AREA_* value.
	 * @see EntityAreas::getOf()
	 */
	public static function getAreaForEntity($entity, $model = null) {
		// An entity that is a list and a model that is no object are refused by the service's own declaration
		return Cbx::get(EntityAreas::class)->getOf((is_scalar($entity) || $entity === null) ? (string) $entity : $entity, $model);
	}

	/**
	 * Whether a granted set covers a scope. A scope that is no text is covered by nothing.
	 *
	 * @param string[] $granted The scopes a token or a run holds, as stored.
	 * @param string   $scope   The scope being asked about.
	 * @return bool
	 * @see ScopeGrants::includes()
	 */
	public static function grantIncludes(array $granted, $scope) {
		return is_string($scope) && Cbx::get(ScopeGrants::class)->includes($granted, $scope);
	}

	/**
	 * @param string $preset
	 * @return string[]
	 * @throws KenedoValidationException On an unknown preset, naming the known ones.
	 * @see ScopePresets::expand()
	 */
	public static function expandPreset($preset) {
		return Cbx::get(ScopePresets::class)->expand((string) $preset);
	}

	/**
	 * Creates a token and returns it in the clear - the only time that is possible.
	 *
	 * @param string      $name    Free text naming the holder, e.g. "staging importer". For humans.
	 * @param string[]    $scopes  Any of getKnownScopes(); defaults to read-only
	 * @param string|null $expires SQL datetime (UTC) after which it stops working, or NULL for never
	 * @param int         $cbUserId The customer the token acts as, 0 for nobody
	 * @param mixed       $orderLimitNet What the token may order by itself (net, per order); none when empty, zero
	 *                                   or less. An amount above zero that is less than a cent is refused
	 * @return array{id:int, token:string, name:string, scopes:string[], cb_user_id:int, expires:?string, order_limit_net:?float}
	 * @throws KenedoValidationException On an unknown scope, an unreadable expiry or an order limit below a cent
	 * @see NewTokens::mint()
	 */
	public static function mint($name, array $scopes = array(self::AREA_CATALOG.self::SCOPE_SEPARATOR.self::LEVEL_VIEW), $expires = null, $cbUserId = 0, $orderLimitNet = null) {

		// As it was written, not rounded: an amount below a cent is refused by the service, not stored as 0.00
		$orderLimitNet = Cbx::get(OrderLimitAmounts::class)->getUnrounded(($orderLimitNet === null) ? null : (string) $orderLimitNet);

		return Cbx::get(NewTokens::class)->mint((string) $name, $scopes, ($expires === null || $expires === '') ? null : (string) $expires, (int) $cbUserId, $orderLimitNet);
	}

	/**
	 * @param object $row A token row from verify() or getTokens().
	 * @return int The customer a storefront token acts as, or 0 for a token bound to nobody.
	 * @see TokenRows::getBoundCustomerId()
	 */
	public static function getBoundUserId($row) {
		return is_object($row) ? Cbx::get(TokenRows::class)->getBoundCustomerId($row) : 0;
	}

	/**
	 * @param object $row A token row from verify().
	 * @return string The connection a token belongs to: client x customer, or the token by itself.
	 * @see TokenRows::getConnectionKey()
	 */
	public static function getConnectionKey($row) {
		return Cbx::get(TokenRows::class)->getConnectionKey(is_object($row) ? $row : new stdClass());
	}

	/**
	 * @return int The customer record the anonymous storefront tier acts as; 0 if the migration has not run.
	 * @see StorefrontPublicCustomer::getId()
	 */
	public static function getPublicUserId() {
		return Cbx::get(StorefrontPublicCustomer::class)->getId();
	}

	/**
	 * Checks a presented token and returns the row it belongs to. Every failure answers the same way.
	 *
	 * @param string $token The presented bearer token
	 * @return object|null The token row, or NULL if it is not usable for any reason
	 * @see PresentedTokens::verify()
	 */
	public static function verify($token) {
		return Cbx::get(PresentedTokens::class)->verify((string) $token);
	}

	/**
	 * @param object $row
	 * @return bool Whether a token row is past its expiry.
	 * @see TokenRows::hasExpired()
	 */
	public static function hasExpired($row) {
		return is_object($row) && Cbx::get(TokenRows::class)->hasExpired($row);
	}

	/**
	 * @param object $row
	 * @param string $scope
	 * @return bool Whether the token row carries the scope. A scope that is no text is carried by none.
	 * @see TokenRows::hasScope()
	 */
	public static function hasScope($row, $scope) {
		return is_string($scope) && Cbx::get(TokenRows::class)->hasScope(is_object($row) ? $row : new stdClass(), $scope);
	}

	/**
	 * @param object $row A token row from verify() or getTokens()
	 * @return string[] The scopes a token row carries, as a list.
	 * @see TokenRows::getScopes()
	 */
	public static function getScopes($row) {
		return Cbx::get(TokenRows::class)->getScopes(is_object($row) ? $row : new stdClass());
	}

	/**
	 * Records that a token was used. Never fatal.
	 *
	 * @param int $id
	 * @return void
	 * @see PresentedTokens::touch()
	 */
	public static function touch($id) {
		Cbx::get(PresentedTokens::class)->touch((int) $id);
	}

	/**
	 * @return object[] Every token, newest first, without the hashes.
	 * @see TokenList::getAll()
	 */
	public static function getTokens() {
		return Cbx::get(TokenList::class)->getAll();
	}

	/**
	 * Revokes a token, and for a token of the OAuth flow its whole connection.
	 *
	 * @param int    $id
	 * @param string $by       REVOKED_BY_STORE, _OWNER or _COMPANY_ADMIN
	 * @param int    $byUserId 0 when nobody is known (the CLI)
	 * @param string $reason   Optional, from the store
	 * @return void
	 * @throws KenedoNotFoundException
	 * @see TokenRevocation::revoke()
	 */
	public static function revoke($id, $by = self::REVOKED_BY_STORE, $byUserId = 0, $reason = '') {
		Cbx::get(TokenRevocation::class)->revoke((int) $id, (string) $by, (int) $byUserId, (string) $reason);
	}

	/**
	 * Sets the revoked flag and records who did it - only on a key that is not revoked yet.
	 *
	 * @param int    $id
	 * @param string $by
	 * @param int    $byUserId
	 * @param string $reason
	 * @see TokenRevocation::markRevoked()
	 */
	public static function markRevoked($id, $by = self::REVOKED_BY_STORE, $byUserId = 0, $reason = '') {
		Cbx::get(TokenRevocation::class)->markRevoked((int) $id, (string) $by, (int) $byUserId, (string) $reason);
	}

	/**
	 * The store revokes a key; for the key of a system access the access is ended.
	 *
	 * @param int    $id
	 * @param int    $byUserId The back-office user; 0 when nobody is known (the CLI, an agent's token)
	 * @param string $reason   Optional; the key's owner reads it
	 * @return array id, name, revoked (bool: false when it did not work any more anyway), endedSystemAccess (bool)
	 * @throws KenedoNotFoundException
	 * @see TokenRevocation::revokeAsStore()
	 */
	public static function revokeAsStore($id, $byUserId = 0, $reason = '') {
		return Cbx::get(TokenRevocation::class)->revokeAsStore((int) $id, (int) $byUserId, (string) $reason);
	}

	/**
	 * Records how a key came about and, for the back office, who made it.
	 *
	 * @param int    $id
	 * @param string $via    CREATED_VIA_*
	 * @param int    $userId The back-office user (platform user id) for CREATED_VIA_BACKOFFICE
	 * @see NewTokens::recordMaker()
	 */
	public static function recordMaker($id, $via, $userId = 0) {
		Cbx::get(NewTokens::class)->recordMaker((int) $id, (string) $via, (int) $userId);
	}

	/**
	 * Mints an OAuth-issued access token: short-lived, with an audience and a client, bound to its customer.
	 *
	 * @param string   $name       Human label (the flow uses the client name).
	 * @param string[] $scopes     Storefront scopes only (the flow hands in nothing else; anything else is refused).
	 * @param int      $cbUserId   The customer the token acts as: has to be there.
	 * @param string   $audience   The resource URI the token is for.
	 * @param string   $clientId   The OAuth client it was issued to.
	 * @param int      $ttlSeconds Lifetime in seconds.
	 * @return array{token: string, expires: string}
	 * @throws KenedoSystemException For no customer
	 * @throws KenedoValidationException For scopes that are refused, and for a customer that is not there
	 * @see NewTokens::mintForOauth()
	 */
	public static function mintForOauth($name, array $scopes, $cbUserId, $audience, $clientId, $ttlSeconds) {
		return Cbx::get(NewTokens::class)->mintForOauth((string) $name, $scopes, (int) $cbUserId, (string) $audience, (string) $clientId, (int) $ttlSeconds);
	}

	/**
	 * @param object $row
	 * @return string The audience a token was issued for, or '' for a token minted directly.
	 * @see TokenRows::getAudience()
	 */
	public static function getAudience($row) {
		return is_object($row) ? Cbx::get(TokenRows::class)->getAudience($row) : '';
	}

	/**
	 * The stored form of a secret (SHA-256), for ConfigboxOauthHelper, which stores its own secrets the same way.
	 *
	 * @param string $secret
	 * @return string
	 * @see TokenSecrets::hash()
	 */
	public static function hashSecret($secret) {
		// A list is refused by the service's own declaration, as hash() refused it
		return Cbx::get(TokenSecrets::class)->hash(is_array($secret) ? $secret : (string) $secret);
	}

	/**
	 * A random secret in base64url, for ConfigboxOauthHelper's own opaque secrets.
	 *
	 * @param int $bytes
	 * @return string
	 * @see TokenSecrets::random()
	 */
	public static function randomUrlToken($bytes = self::SECRET_BYTES) {
		return Cbx::get(TokenSecrets::class)->random((int) $bytes);
	}

	/**
	 * Validates and de-duplicates a scope list; refuses an unknown scope and the mix of the two sides.
	 *
	 * @param string[] $scopes
	 * @return string[]
	 * @throws KenedoValidationException
	 * @see ScopeLists::normalise()
	 */
	public static function normaliseScopes(array $scopes) {
		return Cbx::get(ScopeLists::class)->normalise($scopes);
	}

}
