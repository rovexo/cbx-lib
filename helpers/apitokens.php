<?php
defined('CB_VALID_ENTRY') or die();

/**
 * API bearer tokens: minting, verifying, revoking.
 *
 * THE TOKEN FORMAT
 * ----------------
 *     cbx_<id>_<secret>
 *      |    |     |
 *      |    |     +-- 43 chars, base64url of 32 CSPRNG bytes. The part that is never stored.
 *      |    +-------- the row id, so verification is an indexed lookup and not a table scan.
 *      +------------- a fixed prefix, so a leaked token is RECOGNISABLE as one.
 *
 * The id travels in the token on purpose. Without it, checking a presented token means hashing it
 * and scanning for the hash - fine at ten tokens, not fine at ten thousand, and it makes the query
 * plan depend on how many tokens a store has. With it, verification is one primary-key read plus one
 * `hash_equals()`.
 *
 * The prefix is not decoration either. Secret scanners (GitHub's, GitLab's, most CI linters) match
 * on distinctive prefixes; a bare random string committed to a repository looks like nothing and is
 * found by nobody. `cbx_` makes an accident detectable.
 *
 * WHY THE SECRET IS SHOWN ONCE
 * ----------------------------
 * Only its SHA-256 is stored, so nothing can display it again - not this class, not the admin UI,
 * not a support engineer with database access. A token that can be re-read is a token that can be
 * re-read BY SOMEONE ELSE, and "lost it, mint another" costs one command.
 *
 * ON SHA-256 RATHER THAN password_hash()
 * --------------------------------------
 * Asked and answered deliberately, because the reflex is "never store a credential unsalted". That
 * reflex is about PASSWORDS: low-entropy, human-chosen, guessable, and so needing a slow KDF with a
 * per-row salt to make guessing expensive. This secret is 32 bytes of CSPRNG output - 256 bits with
 * no structure to exploit. There is no dictionary, no rainbow table, and no offline attack that a
 * salt would frustrate. What a slow KDF WOULD buy is a bcrypt round on every single API request.
 *
 * @see helpers/updates/3.7.2.php  the table
 * @see controllers/apiv1.php      the caller
 */
class ConfigboxApiTokenHelper {

	/** Marks the string as a ConfigBox API token, for humans and for secret scanners. */
	const PREFIX = 'cbx';

	/** Bytes of entropy in the secret half. 32 = 256 bits. */
	const SECRET_BYTES = 32;

	/** Who revoked a key (`revoked_by`, migration 3.8.255). */
	const REVOKED_BY_STORE         = 'store';
	const REVOKED_BY_OWNER         = 'owner';
	const REVOKED_BY_COMPANY_ADMIN = 'company_admin';

	/** How a key came about (`created_via`, migration 3.8.255); '' = not recorded (older keys; OAuth access tokens). */
	const CREATED_VIA_BACKOFFICE = 'backoffice';
	const CREATED_VIA_CLI        = 'cli';
	const CREATED_VIA_CUSTOMER   = 'customer';
	const CREATED_VIA_SYSTEM     = 'system';
	/** Made by an AI agent through the MCP tool cbx_create_api_key (the back-office assistant or an outside agent). */
	const CREATED_VIA_AGENT      = 'agent';

	/** The day migration 3.8.255 started recording who made a key - older back-office keys say "not recorded". */
	const MAKER_RECORDED_SINCE = '2026-12-14';

	// ---------------------------------------------------------------------------------------------
	// The scope vocabulary
	// ---------------------------------------------------------------------------------------------
	//
	// A scope is `<area>:<level>` - catalog:write, orders:read. The AREA is what a token touches; the
	// LEVEL is how. Seven areas, two levels, and the rules below are the whole model:
	//
	//   1. Within an area, write implies read. catalog:write can describe, list and get the catalog.
	//   2. Across areas, nothing implies anything. Seven independent switches.
	//   3. store:read is the FLOOR - every token has it, ungranted and unrevokable. Currencies, tax
	//      classes, shipping methods and countries are the vocabulary every other area is expressed
	//      in; a token that cannot read them cannot make sense of a price, a product or an address.
	//      The floor is safe only because credential-bearing fields are apiSensitive and never
	//      returned - see KenedoProperty::isApiSensitive().
	//   4. code:write is never enough on its own. Writing a code calculation needs catalog:write AND
	//      code:write; importing a package that carries code needs both too.
	//
	// WHY AREAS AND NOT VERBS. The first vocabulary was read / write / admin. It split by what a token
	// DOES, and the boundaries that matter run by what it TOUCHES: a catalog browser must not dump
	// customer addresses, an order-fulfilment token must not run migrations, and authoring a product
	// must not include writing PHP the engine evaluates. Every one of those is a subject boundary a
	// verb vocabulary cannot express. The old names survive as mint-time aliases for one release.
	//
	// The pattern is Shopify's (read_products / write_products) and Stripe's restricted keys (a matrix
	// of resources x none/read/write) - the closest prior art for a shop. Noun first, so a list groups
	// by subject and the admin form is a grid.

	const AREA_CATALOG       = 'catalog';
	const AREA_STORE         = 'store';
	const AREA_CUSTOMERS     = 'customers';
	const AREA_ORDERS        = 'orders';
	const AREA_CONVERSATIONS = 'conversations';
	const AREA_CODE          = 'code';
	const AREA_SYSTEM        = 'system';

	/**
	 * The STOREFRONT area is unlike the others. The rest are back-office: a token acts as nobody in
	 * particular and reads or writes catalog/store/customer records. Storefront is a token that
	 * shops - it drives the configurator and the cart AS A NAMED CUSTOMER (the token's cb_user_id),
	 * so pricing follows that customer's group exactly as it does in a browser.
	 *
	 * That makes a customer-bound storefront token a STANDING IMPERSONATION CREDENTIAL, and the one
	 * rule that keeps it safe is isolation: a token holds storefront scopes OR the back-office ones,
	 * never both (normaliseScopes() enforces it). So a token that can drive a customer's configurator
	 * cannot also read the customer table - acting-as-one-customer never becomes read-all-customers.
	 */
	const AREA_STOREFRONT    = 'storefront';

	/**
	 * Parts, part sources, kits and the materials lists of products, and the frozen materials of
	 * orders. An area of its own rather than a corner of `catalog` or `orders`, so a `catalog:read`
	 * token handed to an integration before this existed does not start returning part numbers the
	 * day it ships - an ERP reference is not catalog content, and a materials list is not for the
	 * storefront.
	 */
	const AREA_MATERIALS     = 'materials';

	/**
	 * PARTY-SIDE areas (3.8.160), like storefront: a token holding them acts as ONE person (its
	 * cb_user_id) and sees only what that person sees in the customer or partner area - never a
	 * back-office area, never another customer. They exist for the keys customers and sales partners
	 * issue themselves (ConfigboxCustomerApiKeys), and are served under /cbx-api/v1/my.
	 *
	 *   account:read  the person's documents: their (and their company's) quotes and orders, their
	 *                 addresses, their company and its people - what the customer area shows
	 *   partner:read  for a sales partner's people: the partner's customers, and the quotes and orders
	 *                 of those customers - what the partner area shows
	 *   partner:write also adds and changes the partner's customers (an end customer pushed from the
	 *                 partner's CRM or shop)
	 *
	 * They belong to the storefront side of the isolation rule (isStorefrontScope()), so they combine
	 * with storefront scopes and never with a back-office one.
	 */
	const AREA_ACCOUNT       = 'account';
	const AREA_PARTNER       = 'partner';

	/**
	 * WHO AND WHAT MAY CONNECT (December 2026): API keys, the machine clients of customers' systems and
	 * PunchOut accounts - the credentials themselves. An area of its own and in no preset, because a
	 * caller that can make credentials can make itself a wider one: `system:write` (the install) or
	 * `customers:write` (customer records) handed out before this existed must not start minting keys
	 * the day it ships. Making a key through it is further held to the caller's own grant - see
	 * ConfigboxMcpAdminHelper::createApiKey().
	 */
	const AREA_ACCESS        = 'access';

	const LEVEL_READ  = 'read';
	const LEVEL_WRITE = 'write';

	/**
	 * Storefront only: commit the customer to a purchase - accept a quote, place an order. Above write:
	 * it covers write and read. Its own level because "may fill my cart and ask for quotes" and "may
	 * buy in my name" are different things to consent to, and the first must be grantable alone.
	 */
	const LEVEL_ORDER = 'order';

	/** The separator between area and level in a scope string. */
	const SCOPE_SEPARATOR = ':';

	/**
	 * The scopes the first vocabulary had. Accepted at mint time for one release, expanded to their
	 * new equivalents with a deprecation notice, and never stored. See expandLegacyScopes().
	 */
	const LEGACY_READ  = 'read';
	const LEGACY_WRITE = 'write';
	const LEGACY_ADMIN = 'admin';

	/**
	 * The areas: what a token can touch. `levels` names the GRANTABLE levels - store has no grantable
	 * read because every token has it (the floor), and code has no read because reading a code
	 * calculation is reading the catalog.
	 *
	 * @return array<string, array{label: string, holds: string, levels: string[]}>
	 */
	public static function getAreas() {
		return array(
			self::AREA_CATALOG => array(
				'label'  => KText::_('Catalog'),
				'holds'  => KText::_('Products, pages, questions, answers, lists, detail panes, examples, rules, formula and matrix calculations.'),
				'levels' => array(self::LEVEL_READ, self::LEVEL_WRITE),
			),
			self::AREA_STORE => array(
				'label'  => KText::_('Store'),
				'holds'  => KText::_('Settings, store identity, currencies, tax classes, shipping, payment methods, notifications, geography. Readable by every API key.'),
				'levels' => array(self::LEVEL_WRITE),
			),
			self::AREA_CUSTOMERS => array(
				'label'  => KText::_('Customers'),
				'holds'  => KText::_('Customer records, addresses, reviews, parties.'),
				'levels' => array(self::LEVEL_READ, self::LEVEL_WRITE),
			),
			self::AREA_ORDERS => array(
				'label'  => KText::_('Orders'),
				'holds'  => KText::_('Sales orders, quotes, their lines and tax rates, payments.'),
				'levels' => array(self::LEVEL_READ, self::LEVEL_WRITE),
			),
			self::AREA_CONVERSATIONS => array(
				'label'  => KText::_('Conversations'),
				'holds'  => KText::_('Advisor conversations, turns, events, recommendations, outreaches.'),
				'levels' => array(self::LEVEL_READ, self::LEVEL_WRITE),
			),
			self::AREA_CODE => array(
				'label'  => KText::_('Code'),
				'holds'  => KText::_('PHP the engine evaluates: code calculations, and transfer packages that carry them. Never part of a preset.'),
				'levels' => array(self::LEVEL_WRITE),
			),
			self::AREA_SYSTEM => array(
				'label'  => KText::_('System'),
				'holds'  => KText::_('The install itself: migrations, charset, system variables, orphaned strings.'),
				'levels' => array(self::LEVEL_READ, self::LEVEL_WRITE),
			),
			self::AREA_ACCESS => array(
				'label'  => KText::_('API_AREA_ACCESS', 'Access'),
				'holds'  => KText::_('API_AREA_ACCESS_HOLDS', 'API keys and PunchOut accounts - who and what may connect to the store. Never part of a preset.'),
				'levels' => array(self::LEVEL_READ, self::LEVEL_WRITE),
			),
			self::AREA_MATERIALS => array(
				'label'  => KText::_('Materials'),
				'holds'  => KText::_('Parts, part sources, kits, the materials lists of products and the frozen materials of orders.'),
				'levels' => array(self::LEVEL_READ, self::LEVEL_WRITE),
			),
			self::AREA_STOREFRONT => array(
				'label'  => KText::_('Storefront'),
				'holds'  => KText::_('Shopping AS a customer: browse products, configure them, see that customer\'s prices, work their cart. Cannot be combined with any other area.'),
				'levels' => array(self::LEVEL_READ, self::LEVEL_WRITE, self::LEVEL_ORDER),
			),
			self::AREA_ACCOUNT => array(
				'label'  => KText::_('Account'),
				'holds'  => KText::_('As one customer: their own quotes, orders and addresses, and their company\'s - what the customer area shows. Needs a token bound to the customer.'),
				'levels' => array(self::LEVEL_READ, self::LEVEL_WRITE),
			),
			self::AREA_PARTNER => array(
				'label'  => KText::_('Sales partner'),
				'holds'  => KText::_('As one person of a sales partner: the partner\'s customers and their quotes and orders; with write, adding and changing those customers. Needs a token bound to the person.'),
				'levels' => array(self::LEVEL_READ, self::LEVEL_WRITE),
			),
		);
	}

	/**
	 * Whether a scope is on the STOREFRONT side of the isolation rule - a scope that acts as one
	 * person: storefront, and since 3.8.160 the party-side `account` and `partner` areas. Every rule
	 * that keeps a customer's credential from reaching across customers reads this one test.
	 *
	 * @param string $scope A scope string.
	 * @return bool
	 */
	public static function isStorefrontScope($scope) {
		$parsed = self::parseScope($scope);
		return $parsed !== null && in_array($parsed[0], self::getPartyAreas(), true);
	}

	/**
	 * The areas whose scopes act as one person.
	 *
	 * @return string[]
	 */
	public static function getPartyAreas() {
		return array(self::AREA_STOREFRONT, self::AREA_ACCOUNT, self::AREA_PARTNER);
	}

	/**
	 * Whether a granted set is a STOREFRONT grant. normaliseScopes() guarantees a set is all-storefront
	 * or all-back-office, so one storefront scope is enough to decide.
	 *
	 * @param string[] $granted
	 * @return bool
	 */
	public static function grantIsStorefront(array $granted) {
		foreach ($granted as $scope) {
			if (self::isStorefrontScope($scope)) {
				return true;
			}
		}
		return false;
	}

	/**
	 * @param string $area  An AREA_* value.
	 * @param string $level A LEVEL_* value.
	 * @return string The scope string, e.g. "orders:read".
	 */
	public static function scope($area, $level) {
		return $area.self::SCOPE_SEPARATOR.$level;
	}

	/**
	 * The areas that need a second add-on on top of `ai` (the API itself is `ai`, spec §5): the
	 * materials area is the bill of materials, the partner area the sales partner portal.
	 */
	const AREA_ADDONS = array(
		self::AREA_MATERIALS => 'bom',
		self::AREA_PARTNER   => 'portal',
	);

	/**
	 * @param string $area
	 * @return string The add-on the area needs besides `ai`, or ''
	 */
	public static function getAreaAddon($area) {
		return isset(self::AREA_ADDONS[$area]) ? self::AREA_ADDONS[$area] : '';
	}

	/**
	 * @param string[] $scopes
	 * @return string The first add-on one of the scopes needs and the licence lacks, or ''
	 */
	public static function getUnlicensedScopeAddon(array $scopes) {
		foreach ($scopes as $scope) {
			$parsed = self::parseScope($scope);
			$addon = ($parsed !== null) ? self::getAreaAddon($parsed[0]) : '';
			if ($addon !== '' && !ConfigboxLicense::has($addon)) {
				return $addon;
			}
		}
		return '';
	}

	/**
	 * @param string $scope
	 * @return array{0: string, 1: string}|null [area, level], or null if the string is not one.
	 */
	public static function parseScope($scope) {

		$parts = explode(self::SCOPE_SEPARATOR, (string) $scope, 2);

		if (count($parts) !== 2 || $parts[0] === '' || $parts[1] === '') {
			return null;
		}

		return array($parts[0], $parts[1]);
	}

	/**
	 * Every GRANTABLE scope, in canonical order. A token carrying anything else is a typo, and mint()
	 * says so rather than storing a permission that silently grants nothing.
	 *
	 * @return string[]
	 */
	public static function getKnownScopes() {

		$scopes = array();

		foreach (self::getAreas() as $area => $info) {
			foreach ($info['levels'] as $level) {
				$scopes[] = self::scope($area, $level);
			}
		}

		return $scopes;
	}

	/**
	 * The scopes every token has without being granted them. See rule 3 in the class vocabulary.
	 *
	 * @return string[]
	 */
	public static function getFloorScopes() {
		return array(self::scope(self::AREA_STORE, self::LEVEL_READ));
	}

	/**
	 * What each scope grants, in words an admin picks a checkbox by. Lives next to getKnownScopes()
	 * so a new area is added in ONE place and every chooser (the admin form, the CLI) shows it.
	 *
	 * @return string[] Scope => description, in getKnownScopes() order
	 */
	public static function getScopeDescriptions() {

		$areas        = self::getAreas();
		$descriptions = array();

		foreach (self::getKnownScopes() as $scope) {

			list($area, $level) = self::parseScope($scope);

			if ($level === self::LEVEL_ORDER) {
				$descriptions[$scope] = KText::_('Buy in the customer\'s name: accept quotes and place orders. Includes everything storefront:write does.');
				continue;
			}

			// Party-side areas describe themselves whole - "Create, change and delete: …" would promise
			// more than they do.
			if ($area === self::AREA_ACCOUNT && $level === self::LEVEL_WRITE) {
				$descriptions[$scope] = KText::_('API_SCOPE_ACCOUNT_WRITE', 'Everything account:read reads, and set up, change and delete the customer\'s own webhooks.');
				continue;
			}
			if ($area === self::AREA_ACCOUNT || $area === self::AREA_PARTNER) {
				$descriptions[$scope] = ($level === self::LEVEL_WRITE)
					? KText::_('Add and change the sales partner\'s customers, and read them with their quotes and orders.')
					: $areas[$area]['holds'];
				continue;
			}

			$descriptions[$scope] = ($level === self::LEVEL_WRITE)
				? KText::sprintf('Create, change and delete: %s', $areas[$area]['holds'])
				: KText::sprintf('Read: %s', $areas[$area]['holds']);
		}

		return $descriptions;
	}

	/**
	 * Presets: a name the mint command expands to a scope list AND THEN FORGETS. The token row stores
	 * the explicit scopes, so a preset can be renamed or retired without touching a single token, and
	 * there is never a second vocabulary to keep in sync.
	 *
	 * NO PRESET INCLUDES code:write. Not even `everything`. Permission to run PHP on the server is
	 * always spelled out by hand, so it never rides in silently on a convenience.
	 *
	 * @return array<string, array{scopes: string[], description: string}>
	 */
	public static function getPresets() {
		return array(
			'author' => array(
				'scopes'      => array(self::scope(self::AREA_CATALOG, self::LEVEL_WRITE)),
				'description' => KText::_('Building and maintaining the catalog.'),
			),
			'fulfilment' => array(
				'scopes'      => array(self::scope(self::AREA_ORDERS, self::LEVEL_WRITE), self::scope(self::AREA_CUSTOMERS, self::LEVEL_READ)),
				'description' => KText::_('Working orders, and seeing who they belong to.'),
			),
			'production' => array(
				'scopes'      => array(self::scope(self::AREA_MATERIALS, self::LEVEL_WRITE), self::scope(self::AREA_ORDERS, self::LEVEL_READ)),
				'description' => KText::_('Feeding the parts catalogue from the ERP and reading the materials of orders.'),
			),
			'insights' => array(
				'scopes'      => array(self::scope(self::AREA_CATALOG, self::LEVEL_READ), self::scope(self::AREA_CONVERSATIONS, self::LEVEL_READ)),
				'description' => KText::_('Learning from the advisor: what visitors ask, against what the catalog offers.'),
			),
			'improve' => array(
				'scopes'      => array(
					self::scope(self::AREA_CATALOG, self::LEVEL_WRITE),
					self::scope(self::AREA_STORE, self::LEVEL_WRITE),
					self::scope(self::AREA_CONVERSATIONS, self::LEVEL_WRITE),
				),
				'description' => KText::_('API_TOKEN_PRESET_IMPROVE', 'Working through the recommendations: reading the conversations, changing the catalog and the store settings, and setting recommendations to done.'),
			),
			'operator' => array(
				'scopes'      => array(self::scope(self::AREA_STORE, self::LEVEL_WRITE), self::scope(self::AREA_SYSTEM, self::LEVEL_WRITE)),
				'description' => KText::_('Keeping the install healthy: migrations, charset, shipping and tax configuration.'),
			),
			'everything' => array(
				'scopes'      => array(
					self::scope(self::AREA_CATALOG, self::LEVEL_WRITE),
					self::scope(self::AREA_STORE, self::LEVEL_WRITE),
					self::scope(self::AREA_CUSTOMERS, self::LEVEL_WRITE),
					self::scope(self::AREA_ORDERS, self::LEVEL_WRITE),
					self::scope(self::AREA_CONVERSATIONS, self::LEVEL_WRITE),
					self::scope(self::AREA_MATERIALS, self::LEVEL_WRITE),
					self::scope(self::AREA_SYSTEM, self::LEVEL_WRITE),
				),
				'description' => KText::_('Every area but code. A supervised session. Still cannot write PHP.'),
			),
		);
	}

	/**
	 * Which area an entity belongs to - the map the REST controller and the MCP tools both read to
	 * decide which scope a read or a write of that entity needs.
	 *
	 * A model may declare its own area with KenedoModel::getApiArea(); that wins. A customization that
	 * adds a model holding customer data MUST do so, because the fallback for an unmapped entity is
	 * `catalog` - the right answer for the customization models that exist today (product content
	 * such as summary-panel images), and documented in the customization guide as the thing to
	 * override when it is not.
	 *
	 * @return array<string, string> Entity name => area.
	 */
	public static function getEntityAreas() {
		return array(
			// What the shop sells.
			'product'                 => self::AREA_CATALOG,
			'page'                    => self::AREA_CATALOG,
			'question'                => self::AREA_CATALOG,
			'answer'                  => self::AREA_CATALOG,
			'product-list'            => self::AREA_CATALOG,
			'product-list-assignment' => self::AREA_CATALOG,
			'calculation'             => self::AREA_CATALOG,
			'calculation-code'        => self::AREA_CATALOG,
			'calculation-matrix'      => self::AREA_CATALOG,
			'product-detail-pane'     => self::AREA_CATALOG,
			'product-media'           => self::AREA_CATALOG,
			'example'                 => self::AREA_CATALOG,
			'summary-panel-download'  => self::AREA_CATALOG,
			'summary-panel-image'     => self::AREA_CATALOG,

			// How the shop charges and delivers.
			'settings'         => self::AREA_STORE,
			'store'            => self::AREA_STORE,
			'currency'         => self::AREA_STORE,
			'tax-class'        => self::AREA_STORE,
			'eu-vat-rate'      => self::AREA_STORE,
			'shipper'          => self::AREA_STORE,
			'shipping-method'  => self::AREA_STORE,
			'payment-method'   => self::AREA_STORE,
			'payment-provider' => self::AREA_STORE,
			'connector'        => self::AREA_STORE,
			'notification'     => self::AREA_STORE,
			'salutation'       => self::AREA_STORE,
			'country'          => self::AREA_STORE,
			'state'            => self::AREA_STORE,
			'county'           => self::AREA_STORE,
			'city'             => self::AREA_STORE,
			'zone'             => self::AREA_STORE,
			// Outbound webhooks: integration configuration, read and written with the store.
			'webhook'          => self::AREA_STORE,
			'webhook-delivery' => self::AREA_STORE,
			// Customer groups: what a group may do and its discount levels - set up in Settings.
			'customer-group'   => self::AREA_STORE,

			// People.
			'customer'           => self::AREA_CUSTOMERS,
			'address'            => self::AREA_CUSTOMERS,
			'review'             => self::AREA_CUSTOMERS,
			'party'              => self::AREA_CUSTOMERS,
			'party-relationship' => self::AREA_CUSTOMERS,
			'company'      => self::AREA_CUSTOMERS,
			'sales-partner-product' => self::AREA_CUSTOMERS,
			'sales-partner-territory' => self::AREA_CUSTOMERS,
			'regional-sales-manager' => self::AREA_CUSTOMERS,
			'tax-exemption'      => self::AREA_CUSTOMERS,

			// Money that moved, and who bought what.
			'sales-order'       => self::AREA_ORDERS,
			'order-line'        => self::AREA_ORDERS,
			'order-line-config' => self::AREA_ORDERS,
			'order-tax-rate'    => self::AREA_ORDERS,
			'quote'             => self::AREA_ORDERS,
			'quote-line'        => self::AREA_ORDERS,
			'quote-line-config' => self::AREA_ORDERS,
			'quote-tax-rate'    => self::AREA_ORDERS,
			'deal-stage'        => self::AREA_ORDERS,
			'payment'           => self::AREA_ORDERS,

			// What visitors said.
			'chat-conversation'            => self::AREA_CONVERSATIONS,
			'chat-turn'                    => self::AREA_CONVERSATIONS,
			'chat-event'                   => self::AREA_CONVERSATIONS,
			'chat-outreach'                => self::AREA_CONVERSATIONS,
			'chat-recommendation'          => self::AREA_CONVERSATIONS,
			'chat-recommendation-evidence' => self::AREA_CONVERSATIONS,
			'chat-recommendation-note'     => self::AREA_CONVERSATIONS,
		);
	}

	/**
	 * @param string           $entity The entity name.
	 * @param KenedoModel|null $model  Its model, when the caller has it - consulted for getApiArea().
	 * @return string An AREA_* value.
	 */
	public static function getAreaForEntity($entity, $model = null) {

		if ($model !== null && method_exists($model, 'getApiArea')) {
			$declared = $model->getApiArea();
			if ($declared !== null && $declared !== '' && isset(self::getAreas()[$declared])) {
				return $declared;
			}
		}

		$map = self::getEntityAreas();

		return isset($map[$entity]) ? $map[$entity] : self::AREA_CATALOG;
	}

	/**
	 * THE ONE PLACE the implication rules live: whether a granted set covers a scope.
	 *
	 * Called by hasScope() for a token row and by ConfigboxMcpHelper::hasGrant() for a server run, so
	 * HTTP and stdio cannot disagree about what a grant means.
	 *
	 * @param string[] $granted The scopes a token or a run holds, as stored.
	 * @param string   $scope   The scope being asked about.
	 * @return bool
	 */
	public static function grantIncludes(array $granted, $scope) {

		$parsed = self::parseScope($scope);

		if ($parsed === null) {
			return false;
		}

		list($area, $level) = $parsed;

		// The isolation partition. A storefront grant and a back-office grant never overlap - not even
		// through the floor. A storefront token has no business reading store configuration, and a
		// back-office token is not a shopper, so the floor (a back-office convenience) is withheld from
		// storefront grants and every back-office scope is refused to them. normaliseScopes() has
		// already guaranteed a grant is all-storefront or all-back-office, so this one test decides it.
		$grantIsStorefront = self::grantIsStorefront($granted);
		$scopeIsStorefront = in_array($area, self::getPartyAreas(), true);

		if ($grantIsStorefront !== $scopeIsStorefront) {
			return false;
		}

		// Rule 3: the floor (back-office only - the guard above already excluded storefront grants).
		if (in_array($scope, self::getFloorScopes(), true)) {
			return true;
		}

		// The scope itself.
		if (in_array($scope, $granted, true)) {
			return true;
		}

		// Rule 1: write covers read, within the area.
		if ($level === self::LEVEL_READ && in_array(self::scope($area, self::LEVEL_WRITE), $granted, true)) {
			return true;
		}

		// Rule 1, one step up: order covers write and read.
		if ($level !== self::LEVEL_ORDER && in_array(self::scope($area, self::LEVEL_ORDER), $granted, true)) {
			return true;
		}

		return false;
	}

	/**
	 * Expands the first vocabulary's names to their equivalents, and says so.
	 *
	 * `read` was "everything readable"; `write` was catalog authoring INCLUDING code calculations;
	 * `admin` was the four store-running writes. Mapping them this way means no existing token loses
	 * anything on migration; narrowing is the admin's next step, not the migration's.
	 *
	 * @param string[] $scopes   As given.
	 * @param string[] $notices  Receives one sentence per alias expanded, for the caller to show.
	 * @return string[] With every alias replaced by its expansion; new-vocabulary scopes untouched.
	 */
	public static function expandLegacyScopes(array $scopes, array &$notices = array()) {

		$legacy = array(
			self::LEGACY_READ => array(
				self::scope(self::AREA_CATALOG, self::LEVEL_READ),
				self::scope(self::AREA_CUSTOMERS, self::LEVEL_READ),
				self::scope(self::AREA_ORDERS, self::LEVEL_READ),
				self::scope(self::AREA_CONVERSATIONS, self::LEVEL_READ),
				self::scope(self::AREA_SYSTEM, self::LEVEL_READ),
			),
			self::LEGACY_WRITE => array(
				self::scope(self::AREA_CATALOG, self::LEVEL_WRITE),
				self::scope(self::AREA_CODE, self::LEVEL_WRITE),
			),
			self::LEGACY_ADMIN => array(
				self::scope(self::AREA_STORE, self::LEVEL_WRITE),
				self::scope(self::AREA_CUSTOMERS, self::LEVEL_WRITE),
				self::scope(self::AREA_ORDERS, self::LEVEL_WRITE),
				self::scope(self::AREA_SYSTEM, self::LEVEL_WRITE),
			),
		);

		$expanded = array();

		foreach ($scopes as $scope) {

			$scope = trim((string) $scope);

			if (isset($legacy[$scope])) {
				$notices[] = 'The scope "'.$scope.'" is deprecated and was expanded to: '.implode(', ', $legacy[$scope]).'. Use those names directly - the old ones stop working in the next release.';
				$expanded = array_merge($expanded, $legacy[$scope]);
				continue;
			}

			$expanded[] = $scope;
		}

		return $expanded;
	}

	/**
	 * Expands a preset name to its scopes.
	 *
	 * @param string $preset
	 * @return string[]
	 * @throws KenedoValidationException On an unknown preset, naming the known ones.
	 */
	public static function expandPreset($preset) {

		$presets = self::getPresets();
		$preset  = trim((string) $preset);

		if (!isset($presets[$preset])) {
			throw new KenedoValidationException('Unknown preset "'.$preset.'". Known presets are: '.implode(', ', array_keys($presets)).'.');
		}

		return $presets[$preset]['scopes'];
	}

	// ---------------------------------------------------------------------------------------------
	// Minting
	// ---------------------------------------------------------------------------------------------

	/**
	 * Creates a token and returns it in the clear - the only time that is possible.
	 *
	 * @param string      $name    Free text naming the holder, e.g. "staging importer". For humans.
	 * @param string[]    $scopes  Any of getKnownScopes(); defaults to read-only
	 * @param string|null $expires SQL datetime (UTC) after which it stops working, or NULL for never
	 * @return array{id:int, token:string, name:string, scopes:string[], expires:?string}
	 * @throws KenedoValidationException On an unknown scope or an unreadable expiry
	 */
	public static function mint($name, array $scopes = array(self::AREA_CATALOG.self::SCOPE_SEPARATOR.self::LEVEL_READ), $expires = null, $cbUserId = 0, $orderLimitNet = null) {

		// What the token may order by itself (net, per order); above it an order waits for a person.
		$orderLimitNet = ConfigboxCommerce2Mandate::normaliseLimit($orderLimitNet);

		$name = trim((string) $name);

		if ($name === '') {
			throw new KenedoValidationException('A token needs a name, so it can be told apart from the others when it is time to revoke one.');
		}

		$scopes = self::normaliseScopes($scopes);

		// An area that needs a second add-on the licence lacks (materials = bom, partner = portal): a
		// key for it could never be used, so it is not made (spec §5, HTTP API areas).
		$missingAddon = self::getUnlicensedScopeAddon($scopes);
		if ($missingAddon !== '') {
			throw new KenedoValidationException(ConfigboxLicense::getAddonName($missingAddon).' is not part of this CBX licence, so a key for its area cannot be made. (addon_required: '.$missingAddon.')');
		}

		// A customer binding only means anything to the storefront tools, and it is the very thing
		// the isolation rule protects. So a bound token MUST be storefront-only: refusing the
		// combination here stops a back-office token from being handed a customer to act as.
		$cbUserId = (int) $cbUserId;

		if ($cbUserId > 0) {

			foreach ($scopes as $scope) {
				if (!self::isStorefrontScope($scope)) {
					throw new KenedoValidationException(
						'A token bound to a customer (cb_user_id '.$cbUserId.') may hold only storefront scopes - it exists to shop as that one customer. Got "'.$scope.'".'
					);
				}
			}

			$db = KenedoPlatform::getDb();
			$db->setQuery("SELECT `id` FROM `#__configbox_users` WHERE `id` = ".$cbUserId);
			if (!$db->loadResult()) {
				throw new KenedoValidationException('No ConfigBox customer has id '.$cbUserId.'.');
			}
		}

		// The converse: a token that can WRITE the storefront (configure, add to cart) must name the
		// customer it writes for. The anonymous public tier shares one user and one cart, so a write
		// there would be a write to a cart nobody owns. storefront:read needs no customer (browsing
		// is public); storefront:write does.
		$writeScope = self::scope(self::AREA_STOREFRONT, self::LEVEL_WRITE);
		$orderScope = self::scope(self::AREA_STOREFRONT, self::LEVEL_ORDER);

		if (in_array($orderScope, $scopes, true) && $cbUserId <= 0) {
			throw new KenedoValidationException('A "'.$orderScope.'" token buys in a customer\'s name, so it must be bound to that customer with --for-customer.');
		}

		if (in_array($writeScope, $scopes, true) && $cbUserId <= 0) {
			throw new KenedoValidationException('A "'.$writeScope.'" token configures and works a cart, so it must be bound to a customer with --for-customer. Without one it is the anonymous public tier, which is read-only.');
		}

		// The party-side areas read one person's documents - without a person there is nothing to read
		// and nobody to read as.
		foreach ($scopes as $scope) {
			$parsed = self::parseScope($scope);
			if ($parsed && ($parsed[0] === self::AREA_ACCOUNT || $parsed[0] === self::AREA_PARTNER) && $cbUserId <= 0) {
				throw new KenedoValidationException('A "'.$scope.'" token reads as one person, so it must be bound to a customer with --for-customer.');
			}
		}

		if ($expires !== null && $expires !== '') {
			$expires = self::normaliseExpiry($expires);
		}
		else {
			$expires = null;
		}

		// random_bytes() throws if it cannot produce CRYPTOGRAPHICALLY secure bytes, which is the
		// behaviour we want: failing to mint is recoverable, minting a guessable token is not.
		$secret = self::base64Url(random_bytes(self::SECRET_BYTES));

		$db = KenedoPlatform::getDb();

		// ONE INSERT, hash included. The id travels in the token but is NOT part of what is hashed -
		// only the secret is - so there is nothing to wait for. An earlier version inserted an empty
		// hash, read the id, then updated; that left a window, and a failure in the second statement
		// left behind a row that `token:list` shows as active and that no token can ever match.
		$query = "
		INSERT INTO `#__configbox_api_tokens` (`name`, `token_hash`, `scopes`, `cb_user_id`, `created`, `expires`, `revoked`, `order_limit_net`)
		VALUES (
			'".$db->getEscaped($name)."',
			'".$db->getEscaped(self::hash($secret))."',
			'".$db->getEscaped(implode(',', $scopes))."',
			".$cbUserId.",
			'".$db->getEscaped(gmdate('Y-m-d H:i:s'))."',
			".($expires === null ? 'NULL' : "'".$db->getEscaped($expires)."'").",
			0,
			".($orderLimitNet === null ? 'NULL' : (float) $orderLimitNet)."
		)";

		$db->setQuery($query);
		$db->query();

		$id = (int) $db->insertid();

		if ($id <= 0) {
			throw new KenedoSystemException('The API token row could not be created.');
		}

		$token = self::PREFIX.'_'.$id.'_'.$secret;

		return array(
			'id'        => $id,
			'token'     => $token,
			'name'      => $name,
			'scopes'    => $scopes,
			'cb_user_id' => $cbUserId,
			'expires'   => $expires,
			'order_limit_net' => $orderLimitNet,
		);
	}

	/**
	 * The customer a storefront token acts as, or 0 for a token bound to nobody.
	 *
	 * @param object $row A token row from verify() or getTokens().
	 * @return int
	 */
	public static function getBoundUserId($row) {
		return isset($row->cb_user_id) ? (int) $row->cb_user_id : 0;
	}

	/**
	 * The CONNECTION a token belongs to, as a stable string.
	 *
	 * An access token is not a connection. An assistant a customer connected renews its access token
	 * every hour, and a machine client fetches a new one whenever it likes - so anything that is meant
	 * to hold for "this assistant acting for this customer" must not be keyed on the token's id, or
	 * renewing the token resets it. A connection is the pair *client × customer*: every access and
	 * refresh token one OAuth client holds for one customer. It is what the customer turns off
	 * (ConfigboxOauthHelper::endConnection()), what the request limit counts and what an idempotency
	 * key belongs to.
	 *
	 * A token the store minted by hand has no client. It is a connection by itself, for as long as it
	 * lives.
	 *
	 * @param object $row A token row from verify().
	 * @return string
	 */
	public static function getConnectionKey($row) {

		$clientId = isset($row->client_id) ? (string) $row->client_id : '';

		if ($clientId !== '') {
			return 'client:'.$clientId.'|user:'.self::getBoundUserId($row);
		}

		return 'token:'.(int) $row->id;
	}

	/**
	 * The one persistent public user the anonymous storefront tier acts as (migration 3.8.18 makes
	 * it). It carries the default customer group, so an anonymous caller sees public-group pricing,
	 * and it is is_temporary = 0 so the cleanup never reaps it. 0 if the migration has not run.
	 *
	 * @return int
	 */
	public static function getPublicUserId() {
		return (int) ConfigboxSystemVars::getVar('storefront_public_user_id');
	}

	// ---------------------------------------------------------------------------------------------
	// Verifying
	// ---------------------------------------------------------------------------------------------

	/**
	 * Checks a presented token and returns the row it belongs to.
	 *
	 * EVERY FAILURE ANSWERS THE SAME WAY - null, with nothing said about which check failed. A caller
	 * that learns "that id exists but the secret is wrong" has learned that the id exists, which is
	 * the first half of a credential. Malformed, unknown, wrong, revoked and expired are one answer.
	 *
	 * @param string $token The presented bearer token
	 * @return object|null The token row, or NULL if it is not usable for any reason
	 */
	public static function verify($token) {

		$token = (string) $token;

		$parts = explode('_', $token, 3);

		if (count($parts) !== 3 || $parts[0] !== self::PREFIX) {
			return null;
		}

		// A non-numeric id would still make a valid query after casting (0), which matches no row -
		// but check explicitly so the intent is not "it happens to be safe".
		if ($parts[1] === '' || !ctype_digit($parts[1])) {
			return null;
		}

		$id     = (int) $parts[1];
		$secret = $parts[2];

		if ($secret === '') {
			return null;
		}

		$db = KenedoPlatform::getDb();

		// `kind`, `level` and `allowed_ips` (3.8.160) say whether this is a customer's own API key and
		// what it may do - read by ConfigboxControllerApiv1 on every request (ConfigboxCustomerApiKeys).
		$db->setQuery("
		SELECT `id`, `name`, `token_hash`, `scopes`, `cb_user_id`, `audience`, `client_id`, `created`, `expires`, `last_used`, `revoked`, `order_limit_net`,
			`kind`, `level`, `allowed_ips`, `issued_by_user_id`
		FROM `#__configbox_api_tokens`
		WHERE `id` = ".$id);

		$row = $db->loadObject();

		if (!$row) {
			return null;
		}

		// hash_equals(), not ===. String comparison short-circuits on the first differing byte, so its
		// runtime leaks how much of a guess was right - enough, over many requests, to reconstruct a
		// hash byte by byte. This is cheap insurance against a real class of attack.
		if (!hash_equals((string) $row->token_hash, self::hash($secret))) {
			return null;
		}

		if ((int) $row->revoked === 1) {
			return null;
		}

		if (self::hasExpired($row)) {
			return null;
		}

		// The customer it acts for was suspended by their company: their keys and agents stop with them.
		if ((int) $row->cb_user_id > 0 && ConfigboxCommerce2Mandate::isSuspendedCbUser((int) $row->cb_user_id)) {
			return null;
		}

		return $row;
	}

	/**
	 * Whether a token row is past its expiry.
	 *
	 * Compared in UTC on both sides. `expires` is written as UTC by mint(), and gmdate() reads the
	 * clock the same way - a naive local-time comparison would move every expiry by the server's
	 * offset, which is the kind of bug that only shows up after a datacentre move.
	 *
	 * @param object $row
	 * @return bool
	 */
	public static function hasExpired($row) {

		if (empty($row->expires) || $row->expires === '0000-00-00 00:00:00') {
			return false;
		}

		return strtotime($row->expires.' UTC') < strtotime(gmdate('Y-m-d H:i:s').' UTC');
	}

	/**
	 * Does this token row carry the given scope?
	 *
	 * @param object $row
	 * @param string $scope
	 * @return bool
	 */
	public static function hasScope($row, $scope) {

		return self::grantIncludes(self::getScopes($row), $scope);
	}

	/**
	 * The scopes a token row carries, as a list.
	 *
	 * The column is a comma-separated string, and until now every caller wanted one yes/no answer
	 * (hasScope). The MCP endpoint wants the SET - it hands the whole grant to the tool layer, which
	 * then decides per tool - so the parsing lives here rather than being repeated, subtly
	 * differently, at the one call site that needs the list.
	 *
	 * @param object $row A token row from verify() or getTokens()
	 * @return string[]
	 */
	public static function getScopes($row) {

		return array_values(array_filter(array_map('trim', explode(',', (string) $row->scopes))));
	}

	/**
	 * Records that a token was used, for the "this one has not been touched in a year" conversation.
	 *
	 * Deliberately best-effort and never fatal: failing to write a timestamp must not fail the request
	 * the caller actually made. It is also the only write on the read path, so it stays a single
	 * indexed UPDATE with no read-back.
	 *
	 * @param int $id
	 * @return void
	 */
	public static function touch($id) {

		try {
			$db = KenedoPlatform::getDb();
			$db->setQuery("
			UPDATE `#__configbox_api_tokens`
			SET `last_used` = '".$db->getEscaped(gmdate('Y-m-d H:i:s'))."'
			WHERE `id` = ".(int) $id);
			$db->query();
		}
		catch (Throwable $e) {
			KLog::log('Could not record API token usage for token '.(int) $id.': '.$e->getMessage(), 'error');
		}
	}

	// ---------------------------------------------------------------------------------------------
	// Administration
	// ---------------------------------------------------------------------------------------------

	/**
	 * Every token, newest first, WITHOUT the hashes.
	 *
	 * The hash is left out because nothing legitimate needs it and a listing is the likeliest thing
	 * to end up in a screenshot, a support ticket or a log.
	 *
	 * @return object[]
	 */
	public static function getTokens() {

		$db = KenedoPlatform::getDb();

		$db->setQuery("
		SELECT `id`, `name`, `scopes`, `created`, `expires`, `last_used`, `revoked`
		FROM `#__configbox_api_tokens`
		ORDER BY `id` DESC");

		return (array) $db->loadObjectList();
	}

	/**
	 * Revokes a token. Reversible only by minting a new one.
	 *
	 * Kept as a flag rather than a DELETE so the audit trail survives: "which token was that, and
	 * when did we turn it off" is exactly the question asked after an incident.
	 *
	 * A token the OAuth flow issued is one of several credentials of a CONNECTION (see
	 * getConnectionKey()): revoking the row alone would leave the refresh token that renews it, or the
	 * machine client that simply asks again. So for such a token the whole connection is ended - an
	 * operator who revokes an assistant's token means the assistant, not the hour that token had left.
	 *
	 * WHO REVOKED IT is kept with the flag (migration 3.8.255), the first time only - revoking a
	 * revoked key again changes nothing: `revoked_at`, `revoked_by` (one of the REVOKED_BY_*
	 * constants), `revoked_by_user_id` (for the store: the back-office user's platform id; otherwise
	 * the customer account's id) and the store's reason, which the key's owner reads in their area.
	 *
	 * @param int    $id
	 * @param string $by       REVOKED_BY_STORE, _OWNER or _COMPANY_ADMIN
	 * @param int    $byUserId See above; 0 when nobody is known (the CLI)
	 * @param string $reason   Optional, from the store
	 * @return void
	 * @throws KenedoNotFoundException
	 */
	public static function revoke($id, $by = self::REVOKED_BY_STORE, $byUserId = 0, $reason = '') {

		$id = (int) $id;
		$db = KenedoPlatform::getDb();

		$db->setQuery("SELECT `id`, `client_id`, `cb_user_id` FROM `#__configbox_api_tokens` WHERE `id` = ".$id);
		$row = $db->loadObject();

		if (!$row) {
			throw KenedoNotFoundException::forRecord('API token', $id);
		}

		self::markRevoked($id, $by, $byUserId, $reason);

		if ((string) $row->client_id !== '') {
			ConfigboxOauthHelper::endConnection((string) $row->client_id, (int) $row->cb_user_id);
		}
	}

	/**
	 * Sets the revoked flag and records who did it - only on a key that is not revoked yet, so the
	 * first revocation's facts stay. The flag itself is set either way.
	 *
	 * For the callers that set the flag without ending a connection (the key form's Revoked box,
	 * whose key has no client). Everything else goes through revoke().
	 *
	 * @param int    $id
	 * @param string $by
	 * @param int    $byUserId
	 * @param string $reason
	 */
	public static function markRevoked($id, $by = self::REVOKED_BY_STORE, $byUserId = 0, $reason = '') {

		$db = KenedoPlatform::getDb();

		// Not every install has the who-columns yet while its migrations are still running.
		if (ConfigboxUpdateHelper::tableFieldExists('#__configbox_api_tokens', 'revoked_by') == false) {
			$db->setPreparedQuery("UPDATE `#__configbox_api_tokens` SET `revoked` = 1 WHERE `id` = :id", array('id' => (int) $id));
			$db->query();
			return;
		}

		// MySQL assigns left to right, so the who-columns read `revoked` before it is set.
		$db->setPreparedQuery("UPDATE `#__configbox_api_tokens` SET
				`revoked_at` = IF(`revoked` = 1, `revoked_at`, :now),
				`revoked_by` = IF(`revoked` = 1, `revoked_by`, :by),
				`revoked_by_user_id` = IF(`revoked` = 1, `revoked_by_user_id`, :user),
				`revoke_reason` = IF(`revoked` = 1, `revoke_reason`, :reason),
				`revoked` = 1
			WHERE `id` = :id", array(
			'now'    => gmdate('Y-m-d H:i:s'),
			'by'     => (string) $by,
			'user'   => max(0, (int) $byUserId),
			'reason' => mb_substr(trim((string) $reason), 0, 500),
			'id'     => (int) $id,
		));
		$db->query();
	}

	/**
	 * The store revokes a key - the back office's Revoke, `configbox:token:revoke` and the MCP tool
	 * cbx_revoke_api_key all come here. A key of a system access is one credential of the access's
	 * OAuth client, and revoking it under the access's feet would leave an access that says "active"
	 * and cannot sign in; so for such a key the ACCESS is ended, the way the System accesses screen does
	 * it (client, PunchOut account and the system's place in the company go, and the customer gets the
	 * "access ended" mail). The key's who-and-why is recorded first: the access end revokes the token
	 * too, and markRevoked() keeps the first facts.
	 *
	 * @param int    $id
	 * @param int    $byUserId The back-office user; 0 when nobody is known (the CLI, an agent's token)
	 * @param string $reason   Optional; the key's owner reads it
	 * @return array id, name, revoked (bool: false when it did not work any more anyway), endedSystemAccess (bool)
	 * @throws KenedoNotFoundException
	 */
	public static function revokeAsStore($id, $byUserId = 0, $reason = '') {

		$id = (int) $id;
		$db = KenedoPlatform::getDb();
		$db->setPreparedQuery("SELECT t.`id`, t.`name`, t.`revoked`, t.`expires`, m.`id` AS `access_id`
			FROM `#__configbox_api_tokens` AS t
			LEFT JOIN `#__cbx_machine_access` AS m ON m.`api_key_token_id` = t.`id`
			WHERE t.`id` = ?", array($id));
		$row = $db->loadObject();

		if (!$row) {
			throw KenedoNotFoundException::forRecord('API token', $id);
		}

		if ((int) $row->revoked === 1 || self::hasExpired($row)) {
			return array('id' => $id, 'name' => (string) $row->name, 'revoked' => false, 'endedSystemAccess' => false);
		}

		if (!empty($row->access_id)) {
			self::markRevoked($id, self::REVOKED_BY_STORE, $byUserId, $reason);
			try {
				ConfigboxMachineAccess::revoke((int) $row->access_id, 'store');
			}
			catch (KenedoValidationException $e) {
				// The access had ended already: the key is revoked above, nothing else is left to end.
			}
			return array('id' => $id, 'name' => (string) $row->name, 'revoked' => true, 'endedSystemAccess' => true);
		}

		self::revoke($id, self::REVOKED_BY_STORE, $byUserId, $reason);

		return array('id' => $id, 'name' => (string) $row->name, 'revoked' => true, 'endedSystemAccess' => false);
	}

	/**
	 * Records how a key came about and, for the back office, who made it (migration 3.8.255). Called
	 * right after minting by every path that makes a KEY: the back office, the CLI, the customer area,
	 * a system access's API key. Not for the hourly OAuth access tokens (mintForOauth() from the token
	 * endpoint) - sign-ins of a connection, not keys, and not in the overview.
	 *
	 * @param int    $id
	 * @param string $via    CREATED_VIA_*
	 * @param int    $userId The back-office user (platform user id) for CREATED_VIA_BACKOFFICE
	 */
	public static function recordMaker($id, $via, $userId = 0) {

		if (ConfigboxUpdateHelper::tableFieldExists('#__configbox_api_tokens', 'created_via') == false) {
			return;
		}

		$db = KenedoPlatform::getDb();
		$db->setPreparedQuery("UPDATE `#__configbox_api_tokens` SET `created_via` = :via, `created_by_user_id` = :user WHERE `id` = :id", array(
			'via'  => (string) $via,
			'user' => max(0, (int) $userId),
			'id'   => (int) $id,
		));
		$db->query();
	}

	// ---------------------------------------------------------------------------------------------
	// Internals
	// ---------------------------------------------------------------------------------------------

	/**
	 * The stored form of a secret: lowercase hex SHA-256, 64 characters.
	 *
	 * @param string $secret
	 * @return string
	 */
	protected static function hash($secret) {
		return hash('sha256', $secret);
	}

	/**
	 * Mints an OAuth-issued ACCESS TOKEN - the credential ConfigboxOauthHelper hands back at the end
	 * of the authorization-code flow. Unlike mint(), which is for a human provisioning a long-lived
	 * token, this one:
	 *
	 *   - is SHORT-LIVED ($ttlSeconds; the OAuth flow uses an hour) - a leaked access token expires;
	 *   - carries an `audience` (the resource it is for, the MCP endpoint) and a `client_id`, so the
	 *     resource server can validate a token was issued for IT (RFC 8707 / the MCP spec), not for
	 *     some other service that happens to trust the same issuer;
	 *   - is already bound to its customer (cb_user_id) by the flow.
	 *
	 * Same opaque, server-introspected token as everything else here - the audience lives in a column
	 * the server reads on verify, not in a signed claim, so there is no key to manage and revocation
	 * is a row update.
	 *
	 * @param string   $name       Human label (the flow uses the client name).
	 * @param string[] $scopes     Already-validated scopes (the flow guarantees storefront-only).
	 * @param int      $cbUserId   The customer the token acts as.
	 * @param string   $audience   The resource URI the token is for.
	 * @param string   $clientId   The OAuth client it was issued to.
	 * @param int      $ttlSeconds Lifetime in seconds.
	 * @return array{token: string, expires: string}
	 * @throws KenedoSystemException
	 */
	public static function mintForOauth($name, array $scopes, $cbUserId, $audience, $clientId, $ttlSeconds) {

		// An OAuth token is a DELEGATED credential: it always shops AS a specific customer, so it must
		// always name one. Without this a storefront:read-only token could carry cb_user_id 0 and the
		// MCP endpoint would fall back to the public user - the agent would silently see public prices
		// instead of the customer's group. Refuse unconditionally rather than fail quietly wrong.
		if ((int) $cbUserId <= 0) {
			throw new KenedoSystemException('An OAuth access token must be bound to a customer.');
		}

		$scopes  = self::normaliseScopes($scopes);
		$expires = gmdate('Y-m-d H:i:s', time() + (int) $ttlSeconds);
		$secret  = self::base64Url(random_bytes(self::SECRET_BYTES));

		$db = KenedoPlatform::getDb();

		$db->setQuery("
			INSERT INTO `#__configbox_api_tokens` (`name`, `token_hash`, `scopes`, `cb_user_id`, `audience`, `client_id`, `created`, `expires`, `revoked`)
			VALUES (
				'".$db->getEscaped($name)."',
				'".$db->getEscaped(self::hash($secret))."',
				'".$db->getEscaped(implode(',', $scopes))."',
				".(int) $cbUserId.",
				'".$db->getEscaped((string) $audience)."',
				'".$db->getEscaped((string) $clientId)."',
				'".$db->getEscaped(gmdate('Y-m-d H:i:s'))."',
				'".$db->getEscaped($expires)."',
				0
			)
		");
		$db->query();

		$id = (int) $db->insertid();

		if ($id <= 0) {
			throw new KenedoSystemException('The access token could not be created.');
		}

		return array('token' => self::PREFIX.'_'.$id.'_'.$secret, 'expires' => $expires);
	}

	/**
	 * The audience a token was issued for, or '' for a token minted directly (a store-provisioned
	 * token, not issued by the OAuth flow).
	 *
	 * @param object $row
	 * @return string
	 */
	public static function getAudience($row) {
		return isset($row->audience) ? (string) $row->audience : '';
	}

	/** Exposes the SHA-256 hashing to ConfigboxOauthHelper, which stores its own secrets the same way. */
	public static function hashSecret($secret) {
		return self::hash($secret);
	}

	/** Exposes base64url for ConfigboxOauthHelper's own opaque secrets. */
	public static function randomUrlToken($bytes = self::SECRET_BYTES) {
		return self::base64Url(random_bytes((int) $bytes));
	}

	/**
	 * base64url (RFC 4648 §5) - the alphabet that survives a URL, a header and a shell without
	 * quoting. Padding is stripped because it carries no information and '=' is the one character in
	 * standard base64 that needs escaping in a query string.
	 *
	 * @param string $bytes
	 * @return string
	 */
	protected static function base64Url($bytes) {
		return rtrim(strtr(base64_encode($bytes), '+/', '-_'), '=');
	}

	/**
	 * Validates and de-duplicates a scope list.
	 *
	 * An unknown scope is REFUSED rather than dropped. Dropping it would mint a token that looks like
	 * it grants something and does not - the failure would surface later, as a confusing 403, far
	 * from the typo that caused it.
	 *
	 * @param string[] $scopes
	 * @return string[]
	 * @throws KenedoValidationException
	 */
	public static function normaliseScopes(array $scopes) {

		// Aliases first, so a legacy name is validated as what it expands to.
		$scopes = self::expandLegacyScopes($scopes);

		$known = self::getKnownScopes();
		$clean = array();

		foreach ($scopes as $scope) {

			$scope = trim((string) $scope);

			if ($scope === '') {
				continue;
			}

			if (!in_array($scope, $known, true)) {
				throw new KenedoValidationException(
					'Unknown scope "'.$scope.'". Known scopes are: '.implode(', ', $known).'.',
					array(array('field' => 'scopes', 'label' => 'Scopes', 'message' => 'Unknown scope "'.$scope.'".'))
				);
			}

			if (!in_array($scope, $clean, true)) {
				$clean[] = $scope;
			}
		}

		// Collapse: write covers read, so storing both is noise that reads as if they were separate
		// grants. And canonical order, so two tokens with the same grant store the same string.
		$collapsed = array();

		foreach ($known as $candidate) {

			if (!in_array($candidate, $clean, true)) {
				continue;
			}

			list($area, $level) = self::parseScope($candidate);

			if ($level === self::LEVEL_READ && in_array(self::scope($area, self::LEVEL_WRITE), $clean, true)) {
				continue;
			}

			// Order covers write and read the same way.
			if ($level !== self::LEVEL_ORDER && in_array(self::scope($area, self::LEVEL_ORDER), $clean, true)) {
				continue;
			}

			$collapsed[] = $candidate;
		}

		if (!$collapsed) {
			throw new KenedoValidationException('A token needs at least one scope. Known scopes are: '.implode(', ', $known).'.');
		}

		// THE ISOLATION RULE. Storefront scopes never mix with back-office ones. A storefront token
		// acts as a named customer; a back-office token reads across customers. A token that were
		// both could read every customer's data while wearing one customer's identity - the classic
		// confused-deputy hole. Refused here, at mint, so it can never come to exist.
		$storefront = array();
		$backOffice = array();

		foreach ($collapsed as $scope) {
			if (self::isStorefrontScope($scope)) {
				$storefront[] = $scope;
			}
			else {
				$backOffice[] = $scope;
			}
		}

		if ($storefront && $backOffice) {
			throw new KenedoValidationException(
				'A storefront scope cannot be combined with any other scope. A storefront token shops as one customer; a back-office token works across customers; one credential must not be both. Got storefront ('.implode(', ', $storefront).') and back-office ('.implode(', ', $backOffice).').',
				array(array('field' => 'scopes', 'label' => 'Scopes', 'message' => 'Storefront scopes cannot be mixed with others.'))
			);
		}

		return $collapsed;
	}

	/**
	 * Turns a caller's expiry into the SQL UTC datetime the column holds.
	 *
	 * Accepts anything strtotime() reads, including relative forms ("+90 days"), because the CLI is
	 * the main caller and that is how a human wants to say it.
	 *
	 * @param string $expires
	 * @return string
	 * @throws KenedoValidationException
	 */
	protected static function normaliseExpiry($expires) {

		$timestamp = strtotime((string) $expires);

		if ($timestamp === false) {
			throw new KenedoValidationException(
				'Could not read "'.$expires.'" as a date. Try an ISO date (2027-01-31) or a relative one (+90 days).',
				array(array('field' => 'expires', 'label' => 'Expires', 'message' => 'Not a readable date.'))
			);
		}

		return gmdate('Y-m-d H:i:s', $timestamp);
	}

}
