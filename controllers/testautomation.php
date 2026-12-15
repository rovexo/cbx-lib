<?php
defined('CB_VALID_ENTRY') or die();

/**
 * Test-automation web API (cbx-api).
 * ================================
 *
 * A read/seed/reset endpoint used exclusively by the Playwright end-to-end suite in the repo's
 * top-level `tests/` directory. It exposes the internal state the specs need for assertions (users,
 * orders, the seeded fixture) and can (re)provision the designated test product's structure so any
 * environment — a developer machine or a fresh CI database — can self-provision on demand.
 *
 * Reachable as a cbx-api endpoint, e.g.:
 *   /cbx-api/testautomation/getFixture   (SEF)
 *   index.php?option=com_configbox&controller=testautomation&task=getFixture&output_mode=view_only
 *
 * SECURITY — this controller can read user data, read/alter orders and carts, and create product
 * structure, so every task is gated. It does NOT open an admin session; instead each request
 * carries a superuser's e-mail + password (the test-automation-superuser account), which we verify
 * ourselves against the host's user store and then confirm holds the platform's highest privilege
 * (KenedoPlatform::platformUserIsSuperUser — Joomla Super User, WP administrator; closed on Magento).
 * No session is created, nothing is logged in — it is a per-request credential check. Requests without
 * valid superuser credentials get a 403 JSON body and nothing runs.
 *
 * The one other way in is the console with an explicit opt-in (configbox:run-task with
 * CB_TESTAUTOMATION_CLI=1 in its environment) - the seeding path on Magento, which has no host
 * superuser among its customers. See isOptedInConsoleCaller().
 *
 * Credentials are sent as request params `cb_test_email` and `cb_test_password`; the Playwright
 * ApiClient reads them from the git-ignored tests/config/secrets.local.ts (or env vars in CI).
 *
 * Designated test product: ID 25 (see $productId). The fixture adds one page with two questions
 * (a text box and a two-option radio) — enough for render / fill / add-to-cart specs without
 * reconstructing the whole admin authoring pipeline.
 */
class ConfigboxControllerTestautomation extends KenedoController {

	/**
	 * Not guarded: every request carries a superuser's credentials and is checked
	 * on its own, without a session - a page of another site cannot make a browser send them.
	 * (KenedoController::getRequestGuard())
	 *
	 * @param string $task
	 * @return string
	 */
	public function getRequestGuard($task) {
		return KenedoController::GUARD_NONE;
	}

	/** The designated test product — the one every single-worker run uses, and slot 0's. */
	protected $productId = 25;

	/**
	 * Resolved once per request by getProductId().
	 *
	 * The suite used to run one worker against one product and one customer, and that is exactly what
	 * stopped it running several: two workers seeding, editing and deleting the same catalogue rows
	 * read each other's writes, and two workers checking out as the same customer fought over that
	 * customer's cart (ConfigBox hangs carts and orders off the USER, not the session). Giving each
	 * worker its own product and its own account removes the sharing rather than scheduling around it.
	 */
	protected $resolvedProductId = NULL;

	/**
	 * Marker written into the seeded page's internal_name so seeding is idempotent: we detect an
	 * existing fixture by this marker rather than by hardcoded row IDs.
	 */
	const FIXTURE_MARKER = 'cb-e2e-fixture';

	// configbox_strings type codes (see helpers/*.php and existing product data):
	//   3  = page name (heading)        18 = page SEF label
	//   4  = question (element) label   5  = option label
	const STR_PAGE_NAME     = 3;
	const STR_QUESTION_LABEL = 4;
	const STR_OPTION_LABEL  = 5;
	const STR_PAGE_SEF      = 18;
	//   1  = product title             17 = product SEF label
	//   20 = product-list title
	const STR_PRODUCT_TITLE = 1;
	const STR_PRODUCT_SEF   = 17;
	const STR_LIST_TITLE    = 20;
	//   46 = payment-method title (langType 46 in ConfigboxModelPaymentMethods)
	const STR_PAYMENT_METHOD_TITLE = 46;

	/**
	 * Marker prefix written into the title of every product / product-list that the product-list E2E
	 * suite creates. teardownProductListE2e() deletes rows whose title starts with this, so the suite
	 * can create real records through the admin UI and clean up afterwards without touching demo data.
	 */
	const PRODUCT_LIST_E2E_MARKER = 'E2E-PL ';

	/**
	 * The product this request works on: the one the caller names in `test_product_id`, else the
	 * designated one, or the caller's worker slot's own.
	 *
	 * `slot` is the Playwright worker's `parallelIndex`. Slot 0 deliberately resolves to the
	 * designated product 25 and NOT to a product of its own, so a one-worker run — which is still the
	 * default, and everything in CI — touches exactly the rows it always did. Only slots 1 and up
	 * bring new products into existence, and only when a parallel run actually asks for them.
	 *
	 * @return int
	 */
	protected function getProductId() {

		if ($this->resolvedProductId !== NULL) {
			return $this->resolvedProductId;
		}

		// An install whose designated test product has another id (Magento has no product 25) names
		// its own. A parameter of its own, not `product_id`, which several tasks use for their target.
		$testProductId = KRequest::getInt('test_product_id', 0);

		if ($testProductId > 0) {
			return $this->resolvedProductId = $testProductId;
		}

		$slot = KRequest::getInt('slot', 0);

		if ($slot <= 0) {
			return $this->resolvedProductId = $this->productId;
		}

		return $this->resolvedProductId = $this->ensureWorkerProduct($slot);

	}

	/**
	 * The worker slot's own product: a COPY of the designated one, made once and then reused.
	 *
	 * Copying rather than creating is the whole point, and the first attempt at this got it wrong.
	 * A product built fresh from `ensureProduct()` is published and has a title and nothing else — no
	 * base price, no tax class, no price-visibility flags, no rules, no calculations. The fixture
	 * pages bolt onto it happily and every downstream spec then fails somewhere far away: the cart
	 * priced the line at 0, the checkout had nothing to charge for, and the payment journeys timed out
	 * waiting for a thank-you page that could never come.
	 *
	 * `ConfigboxModelProducts::copy()` deep-copies the whole graph — pages, questions, answers, rules
	 * and calculations — so the copy carries the fixture marker page too and `findFixture()` resolves
	 * against it immediately.
	 *
	 * The title is the original's plus " w<slot>", per language. That keeps `getByText('E2E fixture
	 * product')` matching (Playwright's text matcher is substring by default) while staying
	 * distinguishable in a listing, and it is what makes this idempotent: a second call finds the
	 * existing copy by title instead of making another.
	 *
	 * @param int $slot
	 * @return int
	 */
	protected function ensureWorkerProduct($slot) {

		$db = KenedoPlatform::getDb();
		$languages = $this->getPublishedLanguageTags();

		// The copy's title per language, derived from the designated product's own.
		$titles = array();
		foreach ($languages as $tag) {
			$db->setPreparedQuery(
				"SELECT `text` FROM `#__configbox_strings`
				 WHERE `type` = :type AND `key` = :key AND `language_tag` = :tag",
				array('type' => self::STR_PRODUCT_TITLE, 'key' => $this->productId, 'tag' => $tag));
			$base = (string) $db->loadResult();
			if ($base === '') {
				$base = 'E2E fixture product';
			}
			$titles[$tag] = $base . ' w' . $slot;
		}

		// Idempotent on the title, in any language that has one.
		foreach ($titles as $text) {
			$existing = $this->findStringKey(self::STR_PRODUCT_TITLE, $text);
			if ($existing) {
				return (int) $existing;
			}
		}

		/** @var ConfigboxModelProducts $model */
		$model = KenedoModel::getModel('ConfigboxModelProducts');
		$record = $model->getRecord($this->productId);

		if (!$record) {
			throw new Exception('Cannot build a worker product: the designated product ' . (int) $this->productId . ' does not exist.');
		}

		$newId = (int) $model->copy($record);

		if (!$newId) {
			throw new Exception('Copying the designated product for worker slot ' . (int) $slot . ' produced no record.');
		}

		foreach ($titles as $tag => $text) {
			$this->setLabel(self::STR_PRODUCT_TITLE, $newId, $text, array($tag));
			$this->setLabel(self::STR_PRODUCT_SEF, $newId, $this->slugify($text), array($tag));
		}

		ConfigboxCacheHelper::purgeCache();

		return $newId;

	}

	protected function getDefaultModel() { return NULL; }
	protected function getDefaultView() { return NULL; }
	protected function getDefaultViewList() { return NULL; }
	protected function getDefaultViewForm() { return NULL; }

	/**
	 * Verify the request carries valid Super User credentials. On failure, emit a 403 JSON body and
	 * return false; callers must `return` immediately when this returns false.
	 *
	 * @return bool
	 */
	/**
	 * Whether this request is a console caller on an install that opted in to test automation from the
	 * console: PHP's CLI SAPI (configbox:run-task) AND the environment variable CB_TESTAUTOMATION_CLI
	 * set to exactly '1' in that process.
	 *
	 * Why there is a second way in at all: on Magento ConfigBox users are customers, and no customer
	 * is a host superuser, so the credential check above can never pass there and nothing could seed
	 * a test fixture. Why the console alone is not enough (rejected in review): it would open every
	 * task here - seeding, purging, writing fixture files - on every production install to anything
	 * that can start the host CLI, a cron line or deploy hook with user-influenced arguments included.
	 * The variable is a dev/test switch: the E2E harness sets it on the one command it runs, and a
	 * production install never has it. The web path is unaffected either way - a web SAPI never
	 * passes the first condition, whatever its environment holds.
	 *
	 * Decided by Martin on 2026-12-12 (option B of cbx/docs/testing/e2e-adapter.md).
	 *
	 * @return bool
	 */
	public static function isOptedInConsoleCaller() {
		return PHP_SAPI === 'cli' && getenv('CB_TESTAUTOMATION_CLI') === '1';
	}

	protected function guard() {

		$email    = KRequest::getString('cb_test_email', '');
		$password = KRequest::getString('cb_test_password', '');

		$ok = false;

		if ($email !== '' && $password !== '') {
			$userId = ConfigboxUserHelper::getUserIdByEmail($email);
			if ($userId && ConfigboxUserHelper::authenticateUser($userId, $password)) {
				// Credentials are valid — now require the platform's highest privilege.
				$user = ConfigboxUserHelper::getUser($userId, NULL, false);
				if ($user && !empty($user->platform_user_id)) {
					$ok = KenedoPlatform::p()->platformUserIsSuperUser((int) $user->platform_user_id);
				}
			}
		}

		// The console path: allowed only where the install has opted in. See isOptedInConsoleCaller().
		if (!$ok && self::isOptedInConsoleCaller()) {
			$ok = true;
		}

		if (!$ok) {
			$this->refuse(403, 'NOT_PERMITTED',
				'Superuser credentials missing or invalid (cb_test_email / cb_test_password).');
			return false;
		}

		return true;
	}

	/**
	 * Emit a SUCCESS payload in the standard envelope (contract §8.13). Endpoint requests run in
	 * view_only mode (format=raw), so this is the whole response.
	 *
	 * Kept as the one seam every task answers through. The legacy `'success' => …` key is dropped
	 * here rather than at ~40 call sites — under the contract the HTTP status carries the outcome,
	 * so the key says nothing the status does not. Failures no longer come through here at all:
	 * they use refuse(), which emits problem+json with a real status code.
	 *
	 * @param array $data
	 * @param int   $status Legacy parameter; success answers are always 200 now
	 */
	protected function sendJson($data, $status = 200) {
		unset($data['success']);
		ConfigboxApiResponse::ok($data)->send();
	}

	/**
	 * Emit a problem+json failure (contract §3) and matching status, then stop.
	 *
	 * @param int    $status
	 * @param string $code   SCREAMING_SNAKE machine code
	 * @param string $detail Human explanation of this occurrence
	 */
	protected function refuse($status, $code, $detail = '') {
		ConfigboxApiResponse::problem($status, $code, $detail)->send();
	}

	// --------------------------------------------------------------------------------------------
	// Tasks
	// --------------------------------------------------------------------------------------------

	/**
	 * Health probe. Confirms the endpoint is reachable and the guard passes. Handy as a smoke check
	 * and as the first thing the Playwright globalSetup calls.
	 */
	public function ping() {
		if (!$this->guard()) { return; }
		$this->sendJson(array('success' => true, 'productId' => $this->getProductId()));
	}

	/**
	 * Idempotently ensure the test product (25) has its fixture structure. Safe to call repeatedly;
	 * returns the same IDs on subsequent calls. Returns the fixture descriptor (same shape as
	 * getFixture).
	 */
	public function seedFixture() {
		if (!$this->guard()) { return; }

		$existing = $this->findFixture();
		if ($existing) {
			// Upgrade an older base fixture in place: if it predates the cross-page visibility extension,
			// add the second page now so specs relying on it can run without a full re-seed.
			if (empty($existing['visibility'])) {
				$controlling = NULL;
				foreach ($existing['questions'] as $q) {
					if ($q['type'] === 'radiobuttons' && count($q['optionIds']) >= 2) {
						$controlling = $q;
						break;
					}
				}
				if ($controlling) {
					try {
						$existing['visibility'] = $this->ensureVisibilityExtension($controlling['id'], $controlling['optionIds'][0], $this->getPublishedLanguageTags());
						ConfigboxCacheHelper::purgeCache();
					}
					catch (Exception $e) {
						KLog::logException($e);
					}
				}
			}
			$this->sendJson(array('success' => true, 'created' => false, 'fixture' => $existing));
			return;
		}

		try {
			$fixture = $this->createFixture();
			ConfigboxCacheHelper::purgeCache();
			$this->sendJson(array('success' => true, 'created' => true, 'fixture' => $fixture));
		}
		catch (Exception $e) {
			KLog::logException($e);
			$this->refuse(500, 'INTERNAL_ERROR', $e->getMessage());
		}
	}

	/**
	 * Return the current fixture descriptor (product/page/question/option IDs) or success=false if it
	 * has not been seeded yet.
	 */
	public function getFixture() {
		if (!$this->guard()) { return; }
		$fixture = $this->findFixture();
		$this->sendJson(array('success' => (bool) $fixture, 'fixture' => $fixture));
	}

	/**
	 * Look up a ConfigBox user by e-mail. Returns a safe subset (no password hash).
	 */
	public function getUserByEmail() {
		if (!$this->guard()) { return; }

		$email  = KRequest::getString('email', '');
		$userId = $email ? ConfigboxUserHelper::getUserIdByEmail($email) : NULL;

		if (!$userId) {
			// A presence read: an unknown e-mail is an answer, not a failure.
			$this->sendJson(array('user' => null));
			return;
		}

		$user = ConfigboxUserHelper::getUser($userId, NULL, false);
		$this->sendJson(array(
			'success' => true,
			'user'    => array(
				'id'              => (int) $userId,
				'email'           => isset($user->billing_email) ? $user->billing_email : $email,
				'platformUserId'  => isset($user->platform_user_id) ? (int) $user->platform_user_id : 0,
			),
		));
	}

	/**
	 * Issue a customer API key the way the customer area does (ConfigboxCustomerApiKeys::issue()),
	 * without driving the form - for the boundary specs. issuerEmail (and holderEmail, default the
	 * issuer), preset, days, ips, scopes (comma-separated, for preset=custom). Answers the key in the
	 * clear, or the refusal with its field issues.
	 */
	public function issueCustomerApiKey() {
		if (!$this->guard()) { return; }

		$issuer = (int) ConfigboxUserHelper::getUserIdByEmail(KRequest::getString('issuerEmail', ''));
		$holderEmail = KRequest::getString('holderEmail', '');
		$holder = ($holderEmail !== '') ? (int) ConfigboxUserHelper::getUserIdByEmail($holderEmail) : $issuer;

		try {
			$scopes = array_values(array_filter(array_map('trim', explode(',', KRequest::getString('scopes', '')))));
			$issued = ConfigboxCustomerApiKeys::issue($issuer, $holder, KRequest::getString('name', 'E2E key'), KRequest::getString('preset', 'read'), KRequest::getInt('days', 1), KRequest::getString('ips', ''), $scopes);
			$this->sendJson(array('issued' => true, 'key' => $issued, 'holderId' => $holder, 'issuerId' => $issuer));
		}
		catch (KenedoValidationException $e) {
			$this->sendJson(array('issued' => false, 'message' => $e->getMessage(), 'issues' => $e->getIssues()));
		}
	}

	/** Revoke a customer API key as the back office does. id. */
	public function revokeCustomerApiKey() {
		if (!$this->guard()) { return; }
		$this->sendJson(array('revoked' => ConfigboxCustomerApiKeys::revokeByStore(KRequest::getInt('id'))));
	}

	/**
	 * Return the most recent order for a given customer e-mail (or the current session user if no
	 * e-mail is given). Used to assert that a checkout produced an order.
	 */
	/**
	 * Give a classic customer a complete billing profile, so the checkout's address step passes and
	 * payment methods (country-filtered) are offered. The classic counterpart of
	 * createAddressForParty(); the columns follow the 2026-07 billing_* rename.
	 */
	public function completeCustomerProfile() {
		if (!$this->guard()) { return; }

		$email = KRequest::getString('email', '');
		$countryId = KRequest::getInt('country_id', 14); // Austria — the store's own country

		$db = KenedoPlatform::getDb();
		$db->setPreparedQuery(
			"UPDATE `#__configbox_users` SET
				`billing_first_name` = IF(IFNULL(`billing_first_name`, '') = '', 'E2E', `billing_first_name`),
				`billing_last_name` = IF(IFNULL(`billing_last_name`, '') = '', 'Customer', `billing_last_name`),
				`billing_address_line_1` = IF(IFNULL(`billing_address_line_1`, '') = '', 'Teststrasse 1', `billing_address_line_1`),
				`billing_postal_code` = IF(IFNULL(`billing_postal_code`, '') = '', '1010', `billing_postal_code`),
				`billing_city` = IF(IFNULL(`billing_city`, '') = '', 'Wien', `billing_city`),
				`billing_country_id` = IFNULL(`billing_country_id`, :country),
				`billing_salutation_id` = IF(IFNULL(`billing_salutation_id`, 0) = 0, 1, `billing_salutation_id`),
				`billing_phone` = IF(IFNULL(`billing_phone`, '') = '', '+43 1 0000000', `billing_phone`),
				`billing_company_name` = IF(IFNULL(`billing_company_name`, '') = '', 'E2E GmbH', `billing_company_name`)
			 WHERE `billing_email` = :email",
			array('country' => $countryId, 'email' => $email));
		$db->query();

		// Austria has states, and checkout REQUIRES one when they exist — a profile without a
		// state leaves the address form open, and the shared site proved it (three days of "the
		// address step fails on this snapshot" was exactly this row lacking a state). Burgenland
		// (66) is Austria's first state; only set when the row ended up on Austria and has none.
		$db->setPreparedQuery(
			"UPDATE `#__configbox_users` SET
				`billing_state_id` = IF(IFNULL(`billing_state_id`, 0) = 0, 66, `billing_state_id`)
			 WHERE `billing_email` = :email AND `billing_country_id` = 14",
			array('email' => $email));
		$db->query();

		// The real address form materializes the shipping_* columns from billing when "same as
		// billing" is on — validation and the delivery-zone lookup read them directly, so a row
		// with the flag but empty columns still fails checkout (the address form opens, and the
		// delivery options come back empty for a NULL shipping country). Mirror like the form does.
		$db->setPreparedQuery(
			"UPDATE `#__configbox_users` SET
				`shipping_company_name` = `billing_company_name`,
				`shipping_first_name` = `billing_first_name`,
				`shipping_last_name` = `billing_last_name`,
				`shipping_salutation_id` = `billing_salutation_id`,
				`shipping_address_line_1` = `billing_address_line_1`,
				`shipping_address_line_2` = `billing_address_line_2`,
				`shipping_postal_code` = `billing_postal_code`,
				`shipping_city` = `billing_city`,
				`shipping_country_id` = `billing_country_id`,
				`shipping_state_id` = `billing_state_id`,
				`shipping_county_id` = `billing_county_id`,
				`shipping_city_id` = `billing_city_id`,
				`shipping_email` = `billing_email`,
				`shipping_phone` = `billing_phone`
			 WHERE `billing_email` = :email AND `shipping_same_as_billing` = '1'",
			array('email' => $email));
		$db->query();

		// The checkout reads a PER-ORDER address snapshot (#__cbcheckout_order_users), seeded when
		// the session order starts. A profile fix after that point never reaches an in-flight
		// order — so repair those snapshots too, or a stale empty copy keeps failing validation.
		$db->setPreparedQuery(
			"UPDATE `#__cbcheckout_order_users` ou
			 JOIN `#__configbox_users` u ON u.billing_email = :email
			 SET ou.billing_first_name = u.billing_first_name,
			     ou.billing_last_name = u.billing_last_name,
			     ou.billing_address_line_1 = u.billing_address_line_1,
			     ou.billing_postal_code = u.billing_postal_code,
			     ou.billing_city = u.billing_city,
			     ou.billing_country_id = u.billing_country_id,
			     ou.billing_state_id = u.billing_state_id,
			     ou.billing_salutation_id = u.billing_salutation_id,
			     ou.billing_email = u.billing_email,
			     ou.billing_phone = u.billing_phone,
			     ou.billing_company_name = u.billing_company_name,
			     ou.shipping_first_name = u.shipping_first_name,
			     ou.shipping_last_name = u.shipping_last_name,
			     ou.shipping_address_line_1 = u.shipping_address_line_1,
			     ou.shipping_postal_code = u.shipping_postal_code,
			     ou.shipping_city = u.shipping_city,
			     ou.shipping_country_id = u.shipping_country_id,
			     ou.shipping_state_id = u.shipping_state_id,
			     ou.shipping_salutation_id = u.shipping_salutation_id,
			     ou.shipping_email = u.shipping_email,
			     ou.shipping_phone = u.shipping_phone,
			     ou.shipping_company_name = u.shipping_company_name
			 WHERE ou.billing_email = :email2 OR ou.platform_user_id = u.platform_user_id",
			array('email' => $email, 'email2' => $email));
		$db->query();

		ConfigboxCacheHelper::purgeCache();
		$this->sendJson(array('success' => true));
	}

	/**
	 * Seeds (or re-arms) a payment method bound to a NEW-STYLE provider, for the payments specs.
	 *
	 * The Stripe opt-in spec is why this exists: its method needs REAL keys, which must live
	 * nowhere but the environment of the run — so the spec creates the method at runtime with the
	 * keys it was handed, and unpublishes it afterwards. Settings arrive as JSON and are stored as
	 * the same ini blob the paymentmethodparams property writes; the visibility xrefs (country and
	 * customer group) are copied from a template method that is known to be offered, because a
	 * method without them is silently absent from the checkout — the trap the DemoPay seeding hit.
	 */
	public function seedProviderPaymentMethod() {
		if (!$this->guard()) { return; }

		$provider = KRequest::getString('provider', '');
		$settingsJson = KRequest::getString('settings', '{}');
		$templateId = KRequest::getInt('template_method_id', 1);

		if ($provider === '') {
			$this->refuse(422, 'MISSING_PROVIDER', 'Pass the provider registry key.');
			return;
		}

		$pairs = json_decode($settingsJson, true);
		if (!is_array($pairs)) {
			$this->refuse(422, 'BAD_SETTINGS', 'settings must be a JSON object of scalar values.');
			return;
		}

		// Through the one writer, so the seeds exercise the REAL path — secrets land encrypted
		// exactly as a form save would store them (docs §15b).
		$blob = ConfigboxProviderSettings::buildBlob($provider, $pairs, '');

		$db = KenedoPlatform::getDb();
		$db->setPreparedQuery(
			"SELECT `id` FROM `#__configbox_payment_methods` WHERE `provider` = :prov ORDER BY `id` LIMIT 1",
			array('prov' => $provider));
		$methodId = (int) $db->loadResult();

		if ($methodId) {
			$db->setPreparedQuery(
				"UPDATE `#__configbox_payment_methods` SET `params` = :params, `published` = '1' WHERE `id` = :id",
				array('params' => $blob, 'id' => $methodId));
			$db->query();
		}
		else {
			$db->setPreparedQuery(
				"INSERT INTO `#__configbox_payment_methods` (`price`, `taxclass_id`, `params`, `ordering`, `published`, `percentage`, `price_min`, `price_max`, `connector_name`, `provider`)
				 SELECT 0, `taxclass_id`, :params, 90, '1', 0, 0, 0, '', :prov FROM `#__configbox_payment_methods` WHERE `id` = :template",
				array('params' => $blob, 'prov' => $provider, 'template' => $templateId));
			$db->query();
			$methodId = (int) $db->insertid();

			$db->setPreparedQuery(
				"INSERT INTO `#__configbox_xref_country_payment_method` (`payment_id`, `country_id`)
				 SELECT :id, `country_id` FROM `#__configbox_xref_country_payment_method` WHERE `payment_id` = :template",
				array('id' => $methodId, 'template' => $templateId));
			$db->query();
			$db->setPreparedQuery(
				"INSERT INTO `#__configbox_xref_group_payment_method` (`payment_id`, `group_id`)
				 SELECT :id, `group_id` FROM `#__configbox_xref_group_payment_method` WHERE `payment_id` = :template",
				array('id' => $methodId, 'template' => $templateId));
			$db->query();
		}

		// The translatable title lives in #__configbox_strings, not on the row — without it the
		// admin form's required Title renders empty (so the first apply refuses) and checkout shows
		// a blank method label. Same text for every language, like all fixture labels.
		$title = ConfigboxPaymentRegistry::getProvider($provider)->getTitle();
		$this->setLabel(self::STR_PAYMENT_METHOD_TITLE, $methodId, $title, $this->getPublishedLanguageTags());

		ConfigboxCacheHelper::purgeCache();
		$this->sendJson(array('success' => true, 'method_id' => $methodId));
	}

	/** Purges the CBX cache — for specs that edit records behind the models' backs (raw SQL). */
	public function purgeCache() {
		if (!$this->guard()) { return; }
		ConfigboxCacheHelper::purgeCache();
		$this->sendJson(array('success' => true));
	}

	/**
	 * Points every materials row, grid cell and kit item at another part - the admin's "replace a
	 * part everywhere", reachable without an admin session. from_part_id, to_part_id.
	 */
	public function materialsReplacePart() {
		if (!$this->guard()) { return; }
		try {
			$done = ConfigboxBomHelper::replacePart(KRequest::getInt('from_part_id', 0), KRequest::getInt('to_part_id', 0));
		}
		catch (KenedoValidationException $e) {
			$this->refuse(422, 'MATERIALS_REFUSED', $e->getMessage());
			return;
		}
		$this->sendJson($done);
	}

	/**
	 * Accepts a reference configuration's latest result as its expected one - the admin's "accept
	 * the new result", reachable without an admin session. id.
	 */
	public function materialsAcceptReference() {
		if (!$this->guard()) { return; }
		$id = KRequest::getInt('id', 0);
		if (!$id || !ConfigboxBomHelper::acceptReferenceResult($id)) {
			$this->refuse(422, 'MATERIALS_REFUSED', 'There is no run result to accept for this reference.');
			return;
		}
		$this->sendJson(array('accepted' => $id));
	}

	/**
	 * Places a legacy order headlessly for one product with given selections - a temporary user,
	 * a cart, one finished position with the selections stored, then createOrderRecord(). For the
	 * specs that check what is frozen with an order. product_id, s[questionId]=selection, quantity.
	 */
	public function materialsPlaceOrder() {
		if (!$this->guard()) { return; }

		$productId = KRequest::getInt('product_id', 0);
		$quantity = max(1, KRequest::getInt('quantity', 1));

		if (!$productId) {
			$this->refuse(400, 'MISSING_PARAMETER', 'product_id is required.');
			return;
		}

		if (ConfigboxUserHelper::getUserId() == 0) {
			ConfigboxUserHelper::setUserId(ConfigboxUserHelper::createNewUser());
		}

		$cartModel = KenedoModel::getModel('ConfigboxModelCart');
		$positionModel = KenedoModel::getModel('ConfigboxModelCartposition');

		$cartId = $cartModel->createCart();
		$positionId = $positionModel->createPosition($cartId, $productId);

		$configuration = ConfigboxConfiguration::getInstance($positionId);
		foreach ((array) KRequest::getVar('s', array()) as $questionId => $selection) {
			if ((int) $questionId > 0 && $selection !== '') {
				$configuration->setSelection((int) $questionId, (string) $selection);
			}
		}
		$configuration->storeSelectionsInDb();

		$positionModel->editPosition($positionId, array('finished' => 1, 'quantity' => $quantity));

		$cartDetails = $cartModel->getCartDetails($cartId);
		$orderId = KenedoModel::getModel('ConfigboxModelOrderrecord')->createOrderRecord($cartDetails, 2);

		$this->sendJson(array('orderId' => (int) $orderId, 'cartId' => (int) $cartId, 'positionId' => (int) $positionId));
	}

	/**
	 * VAT for one customer, through every channel at once (ConfigboxTaxTreatment): a temporary customer
	 * with the given countries, postcode and VAT ID gets a classic order (checkout's createOrderRecord)
	 * and a Commerce 2 quote of the test product, priced in their own session.
	 *
	 * Params: shipping_country, billing_country (ISO alpha-2), vat_number, postal_code, email (the
	 * account whose party authors the quote); optional doc_country / doc_vat_number: the quote gets a
	 * billing address of its own there (the buyer differs from the cart's owner, as when a partner
	 * employee quotes for a customer). Returns {treatment, cart, order, quote}.
	 */
	/**
	 * Decide and record a classic order's VAT treatment again from its order address
	 * (ConfigboxTaxTreatment::recordForOrder()) - for a spec that rewrites an order's address by SQL after
	 * the order was placed, as the address step of the checkout would have recorded it.
	 *
	 * Param: order_id. Returns {kind, exempt}.
	 */
	public function recordOrderTaxTreatment() {
		if (!$this->guard()) { return; }

		$orderId = KRequest::getInt('order_id');
		if (!$orderId) {
			$this->refuse(400, 'MISSING_ORDER', 'order_id is required.');
			return;
		}

		try {
			ConfigboxTaxTreatment::recordForOrder($orderId, ConfigboxUserHelper::getOrderAddress($orderId));
			ConfigboxUserHelper::resetUserCache();
			$treatment = ConfigboxTaxTreatment::forOrder($orderId);
			$this->sendJson(array('success' => true, 'kind' => $treatment->kind, 'exempt' => (bool) $treatment->exempt));
		}
		catch (Exception $e) {
			KLog::logException($e);
			$this->refuse(500, 'INTERNAL_ERROR', $e->getMessage());
		}
	}

	public function taxTreatmentScenario() {
		if (!$this->guard()) { return; }

		try {
			$shippingCountryId = (int) ConfigboxCountryHelper::getCountryIdByCountry2Code(strtoupper(KRequest::getString('shipping_country', '')));
			$billingCountryId = (int) ConfigboxCountryHelper::getCountryIdByCountry2Code(strtoupper(KRequest::getString('billing_country', KRequest::getString('shipping_country', ''))));
			if (!$shippingCountryId || !$billingCountryId) {
				$this->refuse(400, 'UNKNOWN_COUNTRY', 'shipping_country / billing_country must be ISO codes of countries the store has.');
				return;
			}

			$userId = ConfigboxUserHelper::createNewUser();
			ConfigboxUserHelper::setUserId($userId);

			$db = KenedoPlatform::getDb();
			$db->setPreparedQuery("UPDATE `#__configbox_users` SET `shipping_country_id` = :ship, `billing_country_id` = :bill, `vat_number` = :vat,
				`shipping_postal_code` = :zip, `billing_postal_code` = :zip2, `billing_first_name` = 'Tax', `billing_last_name` = 'Scenario',
				`billing_email` = :email, `shipping_first_name` = 'Tax', `shipping_last_name` = 'Scenario' WHERE `id` = :id",
				array('ship' => $shippingCountryId, 'bill' => $billingCountryId, 'vat' => KRequest::getString('vat_number', ''),
					'zip' => KRequest::getString('postal_code', ''), 'zip2' => KRequest::getString('postal_code', ''),
					'email' => 'tax-scenario-'.$userId.'@example.com', 'id' => (int) $userId));
			$db->query();
			ConfigboxUserHelper::resetUserCache();

			$treatment = ConfigboxTaxTreatment::forCustomer(ConfigboxUserHelper::getUser($userId));

			// The classic checkout: a cart, an order record with the customer's address
			$cartModel = KenedoModel::getModel('ConfigboxModelCart');
			$orderCartId = $this->buildDemoCart(1);
			$cartModel->forgetMemoizedData();
			$cart = $cartModel->getCartDetails($orderCartId);
			$orderModel = KenedoModel::getModel('ConfigboxModelOrderrecord');
			$orderId = $orderModel->createOrderRecord($cart, 2);
			$orderModel->resetOrderData();
			ConfigboxUserHelper::resetOrderAddressCache();
			$order = $orderModel->getOrderRecord($orderId);

			$db->setPreparedQuery("SELECT `tax_treatment` FROM `#__cbcheckout_order_records` WHERE `id` = :id", array('id' => (int) $orderId));
			$storedOrderTreatment = $db->loadResult();

			// Commerce 2: a quote frozen from another cart of the same customer
			$email = KRequest::getString('email', '');
			$platformUserId = $this->platformUserIdForEmail($email);
			$partyId = $platformUserId ? $this->ensurePartyForPlatformUser($platformUserId, $email) : 0;
			$quote = null;
			if ($partyId) {
				$quoteCartId = $this->buildDemoCart(1);
				$spec = new stdClass();
				$spec->cartId = $quoteCartId;
				$spec->targetType = 'quote';
				$spec->authorPartyId = $partyId;
				$spec->customerPartyId = $partyId;
				$spec->createdByPartyId = $partyId;
				$spec->source = 'native';
				$spec->validUntil = KenedoTimeHelper::getFormattedOnly('+30 days', 'Y-m-d');
				$docCountry = strtoupper(KRequest::getString('doc_country', ''));
				if ($docCountry !== '') {
					$address = (object) array('id' => null, 'party_id' => $partyId, 'label' => 'Tax scenario', 'recipient_name' => 'Tax Scenario Buyer',
						'organization' => 'Tax Scenario GmbH', 'phone' => '', 'email' => '', 'line1' => 'Teststrasse 1', 'line2' => '', 'city' => 'Teststadt',
						'postal_code' => '10115', 'country_code' => $docCountry, 'subdivision_code' => '', 'tax_id' => KRequest::getString('doc_vat_number', ''),
						'tax_id_type' => 'eu_vat', 'created_at' => KenedoTimeHelper::getFormattedOnly('now', 'datetime'), 'updated_at' => KenedoTimeHelper::getFormattedOnly('now', 'datetime'));
					$db->insertObject('#__cbx_address', $address, 'id');
					$spec->billingAddressId = (int) $address->id;
					$spec->shippingAddressId = (int) $address->id;
				}
				$quoteId = Commerce2FreezeService::freeze($spec);

				$db->setPreparedQuery("SELECT `total_net`, `total_tax`, `tax_treatment` FROM `#__cbx_quote` WHERE `id` = :id", array('id' => (int) $quoteId));
				$row = $db->loadObject();
				$db->setPreparedQuery("SELECT `tax_status`, `taxability_reason`, `tax_rate`, `tax_amount` FROM `#__cbx_quote_line` WHERE `quote_id` = :id ORDER BY `id`", array('id' => (int) $quoteId));
				$lines = $db->loadAssocList();
				$db->setPreparedQuery("SELECT DISTINCT r.`jurisdiction`, c.`country_2_code` FROM `#__cbx_quote_tax_rate` AS r LEFT JOIN `#__configbox_countries` AS c ON c.`id` = r.`jurisdiction` WHERE r.`quote_id` = :id", array('id' => (int) $quoteId));
				$jurisdictions = array_values(array_filter(array_map(function($row) { return (string) $row->country_2_code; }, (array) $db->loadObjectList())));
				$html = Commerce2QuoteDocument::getHtml((int) $quoteId, false);
				$quote = array(
					'id' => (int) $quoteId,
					'totalNet' => (float) $row->total_net,
					'totalTax' => (float) $row->total_tax,
					'taxTreatment' => (string) $row->tax_treatment,
					'lines' => $lines,
					// ISO codes of the countries its tax-rate rows were frozen for
					'taxJurisdictions' => $jurisdictions,
					'documentHasNote' => ($treatment->note !== '' && strpos($html, hsc($treatment->note)) !== false),
					'documentHasExemptionBlock' => (strpos($html, 'class="tax-exemption-note"') !== false),
				);
			}

			$this->sendJson(array(
				'treatment' => array('kind' => $treatment->kind, 'exempt' => $treatment->exempt, 'note' => $treatment->note,
					'deliveryCountryCode' => $treatment->deliveryCountryCode, 'buyerVatId' => $treatment->buyerVatId),
				'cart' => array('isVatFree' => (bool) $cart->isVatFree, 'totalNet' => (float) $cart->baseTotalNet, 'totalGross' => (float) $cart->baseTotalGross),
				'order' => array('id' => (int) $orderId, 'taxTreatment' => (string) $storedOrderTreatment, 'isVatFree' => (bool) $order->isVatFree,
					'totalNet' => (float) $order->baseTotalNet, 'totalGross' => (float) $order->baseTotalGross, 'note' => $order->taxTreatment->note),
				'quote' => $quote,
			));
		}
		catch (Exception $e) {
			KLog::logException($e);
			$this->refuse(500, 'INTERNAL_ERROR', $e->getMessage());
		}
	}

	/**
	 * The frozen materials of a legacy order, as ConfigboxBomHelper::getFrozenMaterialsOfOrder()
	 * gives them. order_id.
	 */
	public function materialsOfOrder() {
		if (!$this->guard()) { return; }
		$this->sendJson(ConfigboxBomHelper::getFrozenMaterialsOfOrder(KRequest::getInt('order_id', 0)));
	}

	/**
	 * A production planner's correction of a frozen line (line_id, quantity | removed), and adding a
	 * part to a frozen position (order_id, position_id, part_id, quantity) - the order screen's two
	 * actions, without a session.
	 */
	public function materialsCorrectLine() {
		if (!$this->guard()) { return; }
		$quantity = KRequest::getVar('quantity', null);
		$removed = KRequest::getVar('removed', null);
		$changed = ConfigboxBomHelper::correctFrozenLine(KRequest::getInt('line_id', 0), ($quantity === null || $quantity === '') ? null : (float) $quantity, ($removed === null || $removed === '') ? null : (bool) (int) $removed);
		$this->sendJson(array('changed' => $changed));
	}

	public function materialsAddLine() {
		if (!$this->guard()) { return; }
		$lineId = ConfigboxBomHelper::addFrozenLine(KRequest::getInt('order_id', 0), KRequest::getInt('position_id', 0), KRequest::getInt('part_id', 0), (float) KRequest::getVar('quantity', 1));
		$this->sendJson(array('lineId' => $lineId));
	}

	/**
	 * The order's frozen materials as CSV text (order_id, view).
	 */
	public function materialsCsv() {
		if (!$this->guard()) { return; }
		$this->sendJson(array('csv' => ConfigboxBomHelper::getFrozenMaterialsCsv(KRequest::getInt('order_id', 0), KRequest::getString('view', 'purchasing'))));
	}

	/**
	 * Writes a fixture file into the data store for a CSV part source (path relative to the data
	 * store, content as text; encoded Windows-1252 when `encoding` says so, which is what a DACH
	 * ERP exports). Confined to the data store's imports folder.
	 */
	public function materialsWriteFixtureFile() {
		if (!$this->guard()) { return; }

		$path = trim((string) KRequest::getVar('path', '', 'METHOD', 'raw'));
		$content = (string) KRequest::getVar('content', '', 'METHOD', 'raw');
		$encoding = KRequest::getString('encoding', 'cp1252');

		if (!preg_match('#^imports/([A-Za-z0-9._-]+/)?[A-Za-z0-9._-]+\.csv$#', $path)) {
			$this->refuse(400, 'BAD_PATH', 'path must be imports/<name>.csv or imports/<folder>/<name>.csv');
			return;
		}

		$dir = dirname(rtrim(KenedoPlatform::p()->getDirDataStore(), '/').'/'.$path);
		if (!is_dir($dir)) {
			mkdir($dir, 0755, true);
		}

		if ($encoding === 'cp1252') {
			$content = mb_convert_encoding($content, 'Windows-1252', 'UTF-8');
		}

		file_put_contents(rtrim(KenedoPlatform::p()->getDirDataStore(), '/').'/'.$path, $content);

		$this->sendJson(array('path' => $path, 'bytes' => strlen($content)));
	}

	/**
	 * The files in a fixture folder under imports/ (and in its processed/ subfolder), for a spec
	 * to see a drop folder's state - or, with `remove` set, deletes the folder and everything in it.
	 */
	public function materialsListFixtureFolder() {
		if (!$this->guard()) { return; }

		$path = trim((string) KRequest::getVar('path', '', 'METHOD', 'raw'));

		if (!preg_match('#^imports/[A-Za-z0-9._-]+$#', $path)) {
			$this->refuse(400, 'BAD_PATH', 'path must be imports/<folder>');
			return;
		}

		$dir = rtrim(KenedoPlatform::p()->getDirDataStore(), '/').'/'.$path;

		if (KRequest::getInt('remove', 0)) {
			if (is_dir($dir)) {
				foreach (array($dir.'/processed', $dir) as $folder) {
					foreach (glob($folder.'/*') ?: array() as $entry) {
						if (is_file($entry)) { unlink($entry); }
					}
					if (is_dir($folder)) { @rmdir($folder); }
				}
			}
			$this->sendJson(array('removed' => true));
			return;
		}

		$names = function ($folder) {
			$out = array();
			foreach (glob($folder.'/*') ?: array() as $entry) {
				if (is_file($entry)) { $out[] = basename($entry); }
			}
			sort($out);
			return $out;
		};

		$this->sendJson(array('exists' => is_dir($dir), 'files' => is_dir($dir) ? $names($dir) : array(), 'processed' => is_dir($dir.'/processed') ? $names($dir.'/processed') : array()));
	}

	// ---------------------------------------------------------------------------------------------
	// Webhooks: a receiver the suite points a webhook at, and the seams around it
	// ---------------------------------------------------------------------------------------------

	/**
	 * The webhook receiver: records every request it gets (headers, raw body, the query) into a
	 * file next to the fixtures and answers with the status the query names (`status=500` to make
	 * a delivery fail), 200 by default. Unguarded on purpose - a webhook delivery carries no
	 * credentials to present - and inert in effect: it stores what was sent to it, nothing of the
	 * site, and only while the guarded seam below has armed it by creating its file.
	 */
	public function webhookReceiver() {

		$file = self::webhookReceiverPath();

		if (!is_file($file)) {
			$this->rawJson(404, array('error' => 'receiver not armed'));
			return;
		}

		$headers = array_change_key_case(function_exists('getallheaders') ? getallheaders() : array(), CASE_LOWER);
		$received = json_decode((string) file_get_contents($file), true) ?: array();
		$received[] = array(
			'at'      => gmdate('c'),
			'method'  => $_SERVER['REQUEST_METHOD'] ?? '',
			'query'   => $_GET,
			'headers' => array_intersect_key($headers, array_flip(array('content-type', 'user-agent', 'x-cbx-event', 'x-cbx-delivery', 'x-cbx-webhook', 'x-cbx-attempt', 'x-cbx-signature', 'x-test-key', 'merchant-signature', 'request-id', 'timestamp', 'webhook-id', 'webhook-timestamp', 'ucp-agent', 'signature', 'signature-input', 'content-digest'))),
			'body'    => (string) file_get_contents('php://input'),
		);
		file_put_contents($file, json_encode($received));

		$status = KRequest::getInt('status', 200);
		$this->rawJson($status ?: 200, array('received' => count($received)));

	}

	/**
	 * Arms the receiver (creates its file, empty) and hands back its URL; with `remove`, disarms it.
	 */
	public function webhookArmReceiver() {
		if (!$this->guard()) { return; }

		$file = self::webhookReceiverPath();

		if (KRequest::getInt('remove', 0)) {
			if (is_file($file)) { unlink($file); }
			$this->sendJson(array('removed' => true));
			return;
		}

		$dir = dirname($file);
		if (!is_dir($dir)) { mkdir($dir, 0755, true); }
		file_put_contents($file, '[]');

		$this->sendJson(array('url' => self::webhookReceiverUrl()));
	}

	/** What the receiver got so far, in order. */
	public function webhookReceived() {
		if (!$this->guard()) { return; }
		$file = self::webhookReceiverPath();
		$this->sendJson(array('requests' => is_file($file) ? (json_decode((string) file_get_contents($file), true) ?: array()) : array()));
	}

	/** Runs the delivery pass: what is due, or with `force` everything pending or failed. */
	public function webhookDeliverDue() {
		if (!$this->guard()) { return; }
		$this->sendJson(ConfigboxWebhookHelper::deliverDue(200, (bool) KRequest::getInt('force', 0)));
	}

	/** The deliveries of a webhook (webhook_id), newest first, without the payload. */
	public function webhookDeliveries() {
		if (!$this->guard()) { return; }
		$this->sendJson(array('deliveries' => ConfigboxWebhookHelper::getDeliveries(KRequest::getInt('webhook_id', 0), 100)));
	}

	/** Sends the test event to a webhook (webhook_id). */
	public function webhookSendTest() {
		if (!$this->guard()) { return; }
		try {
			$this->sendJson(array('delivery' => ConfigboxWebhookHelper::sendTest(KRequest::getInt('webhook_id', 0))));
		}
		catch (KenedoValidationException $e) {
			$this->refuse(422, 'WEBHOOK_REFUSED', $e->getMessage());
		}
	}

	/** Retries one delivery (delivery_id) by hand. */
	public function webhookRetry() {
		if (!$this->guard()) { return; }
		try {
			$this->sendJson(array('delivery' => ConfigboxWebhookHelper::retry(KRequest::getInt('delivery_id', 0))));
		}
		catch (KenedoValidationException $e) {
			$this->refuse(422, 'WEBHOOK_REFUSED', $e->getMessage());
		}
	}

	/**
	 * What the licence lets the storefront offer, as the storefront asks it (ConfigboxLicense).
	 * what=customerAreaTabs -> {tabs}: the customer area's tabs, key => title.
	 */
	public function licenceProbe() {
		if (!$this->guard()) { return; }
		ConfigboxLicense::flushCache();
		$this->sendJson(array('tabs' => ConfigboxCommerce2CustomerArea::getTabs()));
	}

	/** Dispatches an event with a given payload, as the observer would - for events a spec cannot provoke. */
	public function webhookDispatch() {
		if (!$this->guard()) { return; }
		$data = json_decode((string) KRequest::getVar('data', '{}', 'METHOD', 'raw'), true);
		$deliveries = ConfigboxWebhookHelper::dispatch(KRequest::getString('event', ''), is_array($data) ? $data : array(), KRequest::getString('key', 'seam-'.time()));
		$this->sendJson(array('deliveries' => $deliveries));
	}

	/**
	 * Fires an event about a resource exactly as the services do (ConfigboxWebhookEvents::emit) -
	 * for events a spec cannot provoke cheaply (a payment provider's report).
	 * event, id, key (the occurrence part of the idempotency key).
	 */
	public function webhookEmit() {
		if (!$this->guard()) { return; }
		$deliveries = ConfigboxWebhookEvents::emit(KRequest::getString('event', ''), KRequest::getInt('id', 0), array(), array('seam' => true), KRequest::getString('key', 'seam-'.time()));
		$this->sendJson(array('deliveries' => $deliveries));
	}

	/**
	 * Customer webhooks (ConfigboxCustomerWebhooks) - the seams around them.
	 *
	 * Params: action and, per action:
	 *   setup        max (optional) -> {receiverUrl}: arms the receiver, lets the store reach its own
	 *                host name (the receiver is this site - a customer webhook refuses private addresses
	 *                otherwise), switches customer webhooks on.
	 *   teardown     emails (comma-separated) -> {deleted}: deletes their webhooks, switches the own-host
	 *                exception off again, the setting back to its default.
	 *   endCustomer  partner_email, email -> {customerPartyId, partnerPartyId, quoteId}: makes the
	 *                account one of the sales partner's customers and freezes a quote the partner raised
	 *                for it.
	 *   release      id -> {status}: releases a quote's prices as the store does (quote.prices_released).
	 *   deliver      -> {report, mails}: the delivery pass (every pending or failed delivery), with the
	 *                e-mails it sent.
	 *   webhooks     email -> {items}: the account's webhooks as the API shows them, with their logs.
	 *   payload      id (delivery id) -> {payload}: what a delivery carries.
	 */
	public function customerWebhookProbe() {
		if (!$this->guard()) { return; }

		$db = KenedoPlatform::getDb();

		try {

			switch (KRequest::getKeyword('action', '')) {

				case 'setup':
					$file = self::webhookReceiverPath();
					if (!is_dir(dirname($file))) { mkdir(dirname($file), 0755, true); }
					file_put_contents($file, '[]');
					ConfigboxSystemVars::setVar(ConfigboxRemoteFileHelper::OWN_HOST_VAR, '1');
					ConfigboxCommerce2Settings::set('customer_webhooks', '1');
					if (KRequest::getInt('max', 0) > 0) {
						ConfigboxCommerce2Settings::set('customer_webhooks_max', (string) KRequest::getInt('max', 0));
					}
					ConfigboxCommerce2Settings::flushCache();
					$this->sendJson(array('receiverUrl' => self::webhookReceiverUrl()));
					return;

				case 'teardown':
					$deleted = 0;
					foreach (array_filter(array_map('trim', explode(',', KRequest::getString('emails', '')))) as $email) {
						$cbUserId = (int) ConfigboxUserHelper::getUserIdByEmail($email);
						foreach ($cbUserId ? ConfigboxCustomerWebhooks::getFor($cbUserId) : array() as $row) {
							$deleted += ConfigboxCustomerWebhooks::delete((int) $row->id) ? 1 : 0;
						}
					}
					ConfigboxSystemVars::setVar(ConfigboxRemoteFileHelper::OWN_HOST_VAR, '0');
					ConfigboxCommerce2Settings::set('customer_webhooks_max', (string) ConfigboxCustomerWebhooks::DEFAULT_MAX);
					ConfigboxCommerce2Settings::flushCache();
					$this->sendJson(array('deleted' => $deleted));
					return;

				case 'endCustomer':
					$partnerPartyId = $this->partyIdForEmail(KRequest::getString('partner_email', ''));
					$cbUserId = (int) ConfigboxUserHelper::getUserIdByEmail(KRequest::getString('email', ''));
					$customerPartyId = $cbUserId ? (int) ConfigboxCommerce2Party::getPartyIdForCbUser($cbUserId, true) : 0;
					if (!$partnerPartyId || !$customerPartyId) {
						$this->refuse(404, 'NO_PARTY', 'The partner or the customer has no party.');
						return;
					}
					$db->setPreparedQuery("UPDATE `#__cbx_party` SET `owner_agent_party_id` = :agent WHERE `id` = :id", array('agent' => $partnerPartyId, 'id' => $customerPartyId));
					$db->query();
					$db->setQuery("SELECT `id` FROM `#__cbx_address` WHERE `party_id` = ".$customerPartyId." ORDER BY `id` LIMIT 1");
					$addressId = (int) $db->loadResult();
					if (!$addressId) {
						$addressId = $this->createDemoAddress($customerPartyId, 'Office', 'Hook Endkunde', 'Hook Endkunde GmbH', 'Hakenweg 1', 'Salzburg', '5020', 'AT', 'AT-5');
					}
					$doc = $this->freezeDemoDoc('quote', $partnerPartyId, $customerPartyId, $addressId, $addressId, 2, array('status' => 'sent'));
					$this->sendJson(array('customerPartyId' => $customerPartyId, 'partnerPartyId' => $partnerPartyId, 'quoteId' => (int) $doc['id']));
					return;

				case 'release':
					Commerce2QuoteService::release(KRequest::getInt('id'), array(), '', 0, 'testautomation');
					$row = ConfigboxQuotePricing::getQuoteRow(KRequest::getInt('id'));
					$this->sendJson(array('status' => $row ? (string) $row->status : ''));
					return;

				case 'deliver':
					ConfigboxCommerce2PartnerMail::$dispatched = array();
					$report = ConfigboxWebhookHelper::deliverDue(200, true);
					$mails = array();
					foreach (ConfigboxCommerce2PartnerMail::$dispatched as $mail) {
						$mails[] = array('to' => $mail['to'], 'subject' => $mail['subject'], 'body' => $mail['body']);
					}
					$this->sendJson(array('report' => $report, 'mails' => $mails));
					return;

				case 'webhooks':
					$cbUserId = (int) ConfigboxUserHelper::getUserIdByEmail(KRequest::getString('email', ''));
					$items = array();
					foreach ($cbUserId ? ConfigboxCustomerWebhooks::getFor($cbUserId) : array() as $row) {
						$items[] = ConfigboxCustomerWebhooks::represent($row, true);
					}
					$this->sendJson(array('items' => $items));
					return;

				case 'payload':
					$db->setPreparedQuery("SELECT `payload` FROM `#__configbox_webhook_deliveries` WHERE `id` = :id", array('id' => KRequest::getInt('id')));
					$this->sendJson(array('payload' => json_decode((string) $db->loadResult(), true)));
					return;
			}

			$this->refuse(422, 'UNKNOWN_ACTION', 'Unknown action.');
		}
		catch (Exception $e) {
			$this->refuse(422, 'FAILED', $e->getMessage());
		}
	}

	// ---------------------------------------------------------------------------------------------
	// Agent commerce protocols (ACP, UCP, AP2, agent signatures)
	// ---------------------------------------------------------------------------------------------

	/**
	 * Sets the agent commerce settings named in the request (only these keys; an empty value
	 * restores the default) and answers with what they are now.
	 * acp_enabled, ucp_enabled, ap2_enabled, agent_invoice_for, agent_payment_terms,
	 * agent_signatures, agent_key_directories.
	 */
	public function agentCommerceSettings() {
		if (!$this->guard()) { return; }
		$keys = array('acp_enabled', 'ucp_enabled', 'ap2_enabled', 'agent_invoice_for', 'agent_payment_terms', 'agent_signatures', 'agent_key_directories', 'agent_card_payments', 'agent_network_tokens', 'google_pay_merchant_id');
		foreach ($keys as $key) {
			if (!isset($_REQUEST[$key])) {
				continue;
			}
			$value = KRequest::getVar($key, '', 'METHOD', 'raw');
			ConfigboxCommerce2Settings::set($key, ($value === '') ? null : (string) $value);
		}
		ConfigboxAgentSignature::reset();
		ConfigboxAgentPaymentHandlers::reset();
		$out = array();
		foreach ($keys as $key) {
			$out[$key] = ConfigboxCommerce2Settings::get($key, null);
		}
		$this->sendJson(array('settings' => $out, 'storeKeyId' => ConfigboxAgentCommerceKeys::getKeyId()));
	}

	/**
	 * A key directory the suite's signing agent publishes its keys in: serves the JWK set the
	 * guarded seam below stored. Unguarded on purpose (a key directory is fetched without
	 * credentials) and inert until armed - it serves only public keys the suite generated.
	 */
	public function agentKeyDirectory() {
		$file = self::agentKeyDirectoryPath();
		if (!is_file($file)) {
			$this->rawJson(404, array('error' => 'key directory not armed'));
			return;
		}
		$this->rawJson(200, json_decode((string) file_get_contents($file), true) ?: array('keys' => array()));
	}

	/**
	 * Arms the key directory with the JWK set in `jwks` (JSON) and answers with its URL; with
	 * `remove`, disarms it.
	 */
	public function agentKeyDirectoryArm() {
		if (!$this->guard()) { return; }
		$file = self::agentKeyDirectoryPath();
		if (KRequest::getInt('remove', 0)) {
			if (is_file($file)) { unlink($file); }
			$this->sendJson(array('removed' => true));
			return;
		}
		$jwks = json_decode((string) KRequest::getVar('jwks', '', 'METHOD', 'raw'), true);
		if (!is_array($jwks) || !isset($jwks['keys']) || !is_array($jwks['keys'])) {
			$this->refuse(422, 'JWKS_INVALID', 'Send jwks: {"keys": [...]}');
			return;
		}
		$dir = dirname($file);
		if (!is_dir($dir)) { mkdir($dir, 0755, true); }
		file_put_contents($file, json_encode($jwks));
		$path = (string) strtok((string) ($_SERVER['REQUEST_URI'] ?? '/'), '?');
		$url = rtrim(KenedoPlatform::p()->getUrlBase(), '/').($path === '' ? '/' : $path).'?option=com_configbox&controller=testautomation&task=agentKeyDirectory&output_mode=view_only';
		// The store's cached copy of this directory is the previous run's keys.
		$db = KenedoPlatform::getDb();
		$db->setPreparedQuery('DELETE FROM `#__cbx_agent_key_directory` WHERE `url_hash` = ?', array(hash('sha256', $url)));
		$db->query();
		$this->sendJson(array('url' => $url));
	}

	/**
	 * The agent commerce checkout a protocol session id names (public_id), as stored.
	 */
	public function agentCommerceCheckout() {
		if (!$this->guard()) { return; }
		$db = KenedoPlatform::getDb();
		$db->setPreparedQuery('SELECT * FROM `#__cbx_agent_checkout` WHERE `public_id` = :id', array('id' => KRequest::getString('id', '')));
		$row = $db->loadAssoc();
		if ($row) {
			$row['state'] = json_decode((string) $row['state'], true);
			$row['mandates'] = json_decode((string) $row['mandates'], true);
		}
		$this->sendJson(array('checkout' => $row ?: null));
	}

	/**
	 * The stand-in for the payment service providers (Commerce2DelegatedHttp): `arm` with `hosts` (JSON
	 * list) and `answers` (JSON list of {method, path, status, body, repeat}); without arm it answers what
	 * the delegated charges sent since (credentials redacted); with `remove` it disarms.
	 */
	public function agentPaymentMock() {
		if (!$this->guard()) { return; }
		$file = Commerce2DelegatedHttp::mockPath();
		if (KRequest::getInt('remove', 0)) {
			if (is_file($file)) { unlink($file); }
			$this->sendJson(array('removed' => true));
			return;
		}
		if (KRequest::getInt('arm', 0)) {
			$hosts = json_decode((string) KRequest::getVar('hosts', '[]', 'METHOD', 'raw'), true);
			$answers = json_decode((string) KRequest::getVar('answers', '[]', 'METHOD', 'raw'), true);
			if (!is_array($hosts) || !$hosts || !is_array($answers)) {
				$this->refuse(422, 'MOCK_INVALID', 'Send hosts (a JSON list) and answers (a JSON list).');
				return;
			}
			$dir = dirname($file);
			if (!is_dir($dir)) { mkdir($dir, 0755, true); }
			file_put_contents($file, json_encode(array('hosts' => array_values(array_map('strtolower', $hosts)), 'answers' => $answers, 'requests' => array()), JSON_UNESCAPED_SLASHES));
			$this->sendJson(array('armed' => true));
			return;
		}
		$mock = is_file($file) ? json_decode((string) file_get_contents($file), true) : null;
		$this->sendJson(array('requests' => $mock['requests'] ?? array(), 'answersLeft' => count($mock['answers'] ?? array())));
	}

	/** Unpublishes the Commerce 2 payment providers of a provider_key. */
	public function disablePaymentProvider() {
		if (!$this->guard()) { return; }
		$db = KenedoPlatform::getDb();
		$db->setPreparedQuery('UPDATE `#__cbx_payment_provider` SET `published` = 0 WHERE `provider_key` = :key', array('key' => Commerce2PaymentProviderRegistry::sanitizeKey(KRequest::getString('provider_key', ''))));
		$db->query();
		$this->sendJson(array('success' => true));
	}

	/**
	 * A payment ledger row by id (raw_response decoded) - or with `refund` / `cancel`, refunds or
	 * cancels it through Commerce2PaymentService first (what the back office and the CLI do).
	 */
	public function agentPayment() {
		if (!$this->guard()) { return; }
		$id = KRequest::getInt('id', 0);
		$outcome = null;
		if (KRequest::getInt('refund', 0)) {
			$outcome = Commerce2PaymentService::refundDelegated($id);
		}
		elseif (KRequest::getInt('cancel', 0)) {
			$outcome = Commerce2PaymentService::cancelDelegated($id);
		}
		$db = KenedoPlatform::getDb();
		$db->setPreparedQuery('SELECT * FROM `#__cbx_payment` WHERE `id` = :id', array('id' => $id));
		$row = $db->loadAssoc();
		if ($row) {
			$row['raw_response'] = json_decode((string) $row['raw_response'], true);
		}
		$this->sendJson(array('payment' => $row ?: null, 'outcome' => $outcome ? array('status' => $outcome->status, 'message' => $outcome->message) : null));
	}

	/** @return string */
	protected static function agentKeyDirectoryPath() {
		return rtrim(KenedoPlatform::p()->getDirDataStore(), '/').'/imports/agent-key-directory.json';
	}

	/**
	 * @return string
	 */
	/**
	 * A key set (JWKS) the suite publishes, as a purchasing system publishes its keys: unguarded on
	 * purpose - the store fetches it without credentials - and served only while the guarded
	 * jwksPublish() has written it.
	 */
	public function jwksServe() {
		$file = dirname(self::webhookReceiverPath()).'/test-jwks.json';
		if (!is_file($file)) {
			$this->rawJson(404, array('error' => 'no key set published'));
			return;
		}
		$this->rawJson(200, json_decode((string) file_get_contents($file), true) ?: array('keys' => array()));
	}

	/** Publishes (jwks JSON) or with `remove` withdraws the suite's key set; answers its URL. */
	public function jwksPublish() {
		if (!$this->guard()) { return; }
		$file = dirname(self::webhookReceiverPath()).'/test-jwks.json';
		if (KRequest::getInt('remove', 0)) {
			if (is_file($file)) { unlink($file); }
			ConfigboxSystemVars::setVar(ConfigboxRemoteFileHelper::OWN_HOST_VAR, '0');
			$this->sendJson(array('removed' => true));
			return;
		}
		// The key set is on this site: the store fetches only from the public internet, so the test
		// switch that lets it fetch from its own host name is on while the set is published.
		ConfigboxSystemVars::setVar(ConfigboxRemoteFileHelper::OWN_HOST_VAR, '1');
		if (!is_dir(dirname($file))) { mkdir(dirname($file), 0755, true); }
		file_put_contents($file, (string) KRequest::getVar('jwks', '{"keys":[]}', 'METHOD'));
		$this->sendJson(array('url' => str_replace('task=webhookReceiver', 'task=jwksServe', self::webhookReceiverUrl())));
	}

	protected static function webhookReceiverPath() {
		return rtrim(KenedoPlatform::p()->getDirDataStore(), '/').'/imports/webhook-receiver.json';
	}

	/**
	 * @return string The receiver's URL, built from the request's own path (see restFixtureUrl)
	 */
	protected static function webhookReceiverUrl() {
		$path = (string) strtok((string) ($_SERVER['REQUEST_URI'] ?? '/'), '?');
		if ($path === '') {
			$path = '/';
		}
		return rtrim(KenedoPlatform::p()->getUrlBase(), '/').$path.'?option=com_configbox&controller=testautomation&task=webhookReceiver&output_mode=view_only';
	}

	/**
	 * Writes the REST fixture the fixture server below serves (items, the expected auth), or removes
	 * it when `remove` is set. The fixture server is inert without this file, so it can stay
	 * unguarded: it serves synthetic items and nothing of the site.
	 */
	public function materialsWriteRestFixture() {
		if (!$this->guard()) { return; }

		$file = self::restFixturePath();

		if (KRequest::getInt('remove', 0)) {
			if (is_file($file)) { unlink($file); }
			if (is_file($file.'.hits')) { unlink($file.'.hits'); }
			if (is_file($file.'.orders')) { unlink($file.'.orders'); }
			$this->sendJson(array('removed' => true));
			return;
		}

		$fixture = json_decode((string) KRequest::getVar('fixture', '', 'METHOD', 'raw'), true);

		if (!is_array($fixture) || !isset($fixture['items']) || !is_array($fixture['items'])) {
			$this->refuse(400, 'BAD_FIXTURE', 'fixture must be JSON with an items list');
			return;
		}

		$dir = dirname($file);
		if (!is_dir($dir)) { mkdir($dir, 0755, true); }
		file_put_contents($file, json_encode($fixture));
		if (is_file($file.'.hits')) { unlink($file.'.hits'); }

		$this->sendJson(array('url' => self::restFixtureUrl()));
	}

	/**
	 * A fixture ERP for the REST part source: serves the items of the fixture file in the auth and
	 * paging dialect the query names, so the adapter is tested against every mode it supports
	 * without a vendor sandbox. UNGUARDED ON PURPOSE - it answers 404 unless the guarded seam above
	 * wrote a fixture, and then serves only that fixture's synthetic items.
	 *
	 *   mode = offset | page | next_link | cursor | link_header | plain   (paging dialect)
	 *   since = <value>          filters items by their `modified` field (greater than)
	 *   flaky = 1                the first request of a fixture answers 429 with Retry-After
	 *   op = login | token       the session login / OAuth2 token endpoints
	 */
	public function materialsRestFixture() {

		$file = self::restFixturePath();

		if (!is_file($file)) {
			$this->rawJson(404, array('error' => 'no fixture'));
			return;
		}

		$fixture = json_decode((string) file_get_contents($file), true);
		$op = KRequest::getString('op', '');
		$auth = isset($fixture['auth']) && is_array($fixture['auth']) ? $fixture['auth'] : array();

		// The login endpoints.
		if ($op === 'login') {
			$body = json_decode((string) file_get_contents('php://input'), true);
			if (!is_array($body) || ($body['username'] ?? $body['name'] ?? '') !== ($auth['username'] ?? '') || ($body['password'] ?? '') !== ($auth['password'] ?? '')) {
				$this->rawJson(401, array('error' => 'bad login'));
				return;
			}
			header('Set-Cookie: FIXSESSION='.($auth['cookie'] ?? 'cookie-secret').'; Path=/');
			$this->rawJson(200, array('data' => array('token' => $auth['session_token'] ?? '')));
			return;
		}

		if ($op === 'token') {
			parse_str((string) file_get_contents('php://input'), $form);
			if (($form['grant_type'] ?? '') !== 'client_credentials' || ($form['client_id'] ?? '') !== ($auth['client_id'] ?? '') || ($form['client_secret'] ?? '') !== ($auth['client_secret'] ?? '')) {
				$this->rawJson(401, array('error' => 'bad client'));
				return;
			}
			$this->rawJson(200, array('access_token' => $auth['access_token'] ?? '', 'token_type' => 'Bearer', 'expires_in' => 3600));
			return;
		}

		if ($op === 'logout') {
			$this->rawJson(200, array('ok' => true));
			return;
		}

		// The auth the fixture expects on a list request.
		$headers = array_change_key_case(function_exists('getallheaders') ? getallheaders() : array(), CASE_LOWER);
		$authorization = $headers['authorization'] ?? ($_SERVER['HTTP_AUTHORIZATION'] ?? ($_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ?? ''));
		$expected = isset($auth['expect']) ? (array) $auth['expect'] : array();

		foreach ($expected as $name => $value) {
			$name = strtolower($name);
			$got = ($name === 'authorization') ? $authorization : ($headers[$name] ?? '');
			if ($name === 'cookie') {
				$got = $_COOKIE['FIXSESSION'] ?? '';
			}
			if ((string) $got !== (string) $value) {
				$this->rawJson(401, array('error' => 'unauthorized', 'header' => $name, 'got' => (string) $got));
				return;
			}
		}

		// The ERP's order endpoint: takes a pushed order document (any method with a body), keeps
		// it next to the fixture, and answers with a document id - or refuses when the fixture says so.
		if ($op === 'order') {
			$raw = (string) file_get_contents('php://input');
			$received = json_decode($raw, true);
			if (!is_array($received)) {
				$this->rawJson(400, array('error' => 'not json', 'raw' => mb_substr($raw, 0, 200)));
				return;
			}
			if (!empty($fixture['orders_refuse'])) {
				$this->rawJson(422, array('error' => (string) $fixture['orders_refuse']));
				return;
			}
			$ordersFile = $file.'.orders';
			$orders = is_file($ordersFile) ? (json_decode((string) file_get_contents($ordersFile), true) ?: array()) : array();
			$orders[] = array('method' => $_SERVER['REQUEST_METHOD'] ?? '', 'query' => $_GET, 'body' => $received, 'headers' => array('authorization' => $authorization));
			file_put_contents($ordersFile, json_encode($orders));
			$this->rawJson(201, array('data' => array('number' => 'PO-'.count($orders)), 'id' => 'PO-'.count($orders)));
			return;
		}

		// A flaky server: the first request after the fixture was written answers 429.
		if (KRequest::getInt('flaky', 0)) {
			$hits = is_file($file.'.hits') ? (int) file_get_contents($file.'.hits') : 0;
			file_put_contents($file.'.hits', (string) ($hits + 1));
			if ($hits === 0) {
				header('Retry-After: 1');
				$this->rawJson(429, array('error' => 'slow down'));
				return;
			}
		}

		$items = array_values($fixture['items']);
		$since = KRequest::getString('since', '');

		if ($since !== '') {
			$items = array_values(array_filter($items, function ($item) use ($since) {
				return isset($item['modified']) && strcmp((string) $item['modified'], $since) > 0;
			}));
		}

		$mode = KRequest::getString('mode', 'plain');
		$self = self::restFixtureUrl().'&mode='.$mode.($since !== '' ? '&since='.rawurlencode($since) : '');

		switch ($mode) {

			case 'offset':
				$offset = KRequest::getInt('offset', 0);
				$limit = max(1, KRequest::getInt('limit', 2));
				$this->rawJson(200, array('value' => array_slice($items, $offset, $limit), 'total' => count($items)));
				return;

			case 'page':
				$page = max(1, KRequest::getInt('page', 1));
				$size = max(1, KRequest::getInt('size', 2));
				$this->rawJson(200, array('data' => array_slice($items, ($page - 1) * $size, $size)));
				return;

			case 'next_link':
				$skip = KRequest::getInt('skip', 0);
				$slice = array_slice($items, $skip, 2);
				$body = array('value' => $slice);
				if ($skip + 2 < count($items)) {
					$body['@odata.nextLink'] = $self.'&skip='.($skip + 2);
				}
				$this->rawJson(200, $body);
				return;

			case 'cursor':
				$cursor = KRequest::getInt('cursor', 0);
				$slice = array_slice($items, $cursor, 2);
				$body = array('result' => $slice, 'paging' => array('next' => ($cursor + 2 < count($items)) ? (string) ($cursor + 2) : null));
				$this->rawJson(200, $body);
				return;

			case 'link_header':
				$start = KRequest::getInt('start', 0);
				if ($start + 2 < count($items)) {
					header('Link: <'.$self.'&start='.($start + 2).'>; rel="next"');
				}
				$this->rawJson(200, array_slice($items, $start, 2));
				return;

			default:
				$this->rawJson(200, array('items' => $items));
				return;

		}

	}

	/**
	 * The fixture server's URL as THIS request reached it - same host, same language prefix - so an
	 * adapter calling it is not redirected (a redirect drops a POST body, and the auth header with
	 * it on some clients).
	 *
	 * @return string
	 */
	protected static function restFixtureUrl() {
		$path = (string) strtok((string) ($_SERVER['REQUEST_URI'] ?? '/'), '?');
		if ($path === '') {
			$path = '/';
		}
		return rtrim(KenedoPlatform::p()->getUrlBase(), '/').$path.'?option=com_configbox&controller=testautomation&task=materialsRestFixture&output_mode=view_only';
	}

	/**
	 * @return string
	 */
	protected static function restFixturePath() {
		return rtrim(KenedoPlatform::p()->getDirDataStore(), '/').'/imports/rest-fixture.json';
	}

	/**
	 * A raw JSON answer with a status - for the fixture server, which speaks an ERP's dialect, not
	 * the contract's envelope.
	 *
	 * @param int $status
	 * @param mixed $body
	 */
	protected function rawJson($status, $body) {
		KenedoPlatform::p()->setResponseStatus($status);
		KenedoPlatform::p()->setDocumentMimeType('application/json');
		echo json_encode($body, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
	}

	/**
	 * Runs a part source's sync (source_id, mode=full|incremental, max_pages) and answers with the
	 * run's log row - the admin's "Import now", without a session. testConnection likewise.
	 */
	/** The order documents the fixture ERP received since the fixture was written. */
	public function materialsRestFixtureOrders() {
		if (!$this->guard()) { return; }
		$ordersFile = self::restFixturePath().'.orders';
		$this->sendJson(array('orders' => is_file($ordersFile) ? (json_decode((string) file_get_contents($ordersFile), true) ?: array()) : array()));
	}

	/** Pushes an order's materials to one source (order_id, source_id) or to every pushable one. */
	public function materialsPushOrder() {
		if (!$this->guard()) { return; }
		try {
			$sourceId = KRequest::getInt('source_id', 0);
			$records = $sourceId
				? array(ConfigboxBomPushHelper::pushOrder(KRequest::getInt('order_id', 0), $sourceId, ConfigboxBomPushHelper::TRIGGER_MANUAL))
				: ConfigboxBomPushHelper::pushOrderToAllSources(KRequest::getInt('order_id', 0), ConfigboxBomPushHelper::TRIGGER_MANUAL);
		}
		catch (KenedoValidationException $e) {
			$this->refuse(422, 'MATERIALS_REFUSED', $e->getMessage());
			return;
		}
		$this->sendJson(array('pushes' => $records));
	}

	/** The pushes recorded on an order (order_id), newest first. */
	public function materialsPushesOfOrder() {
		if (!$this->guard()) { return; }
		$this->sendJson(array('pushes' => ConfigboxBomPushHelper::getPushesOfOrder(KRequest::getInt('order_id', 0))));
	}

	/** Sets an order's status (order_id, status) through the same event every checkout uses. */
	public function materialsSetOrderStatus() {
		if (!$this->guard()) { return; }
		try {
			KenedoModel::getModel('ConfigboxModelOrderrecord')->setStatus(KRequest::getInt('status', 0), KRequest::getInt('order_id', 0));
		}
		catch (Throwable $e) {
			$this->refuse(422, 'STATUS_REFUSED', $e->getMessage());
			return;
		}
		$this->sendJson(array('ok' => true));
	}

	public function materialsSyncSource() {
		if (!$this->guard()) { return; }
		try {
			$run = ConfigboxPartSyncHelper::run(KRequest::getInt('source_id', 0), KRequest::getString('mode', 'full') === 'incremental' ? ConfigboxPartSyncHelper::MODE_INCREMENTAL : ConfigboxPartSyncHelper::MODE_FULL, KRequest::getInt('max_pages', 0));
		}
		catch (KenedoValidationException $e) {
			$this->refuse(422, 'MATERIALS_REFUSED', $e->getMessage());
			return;
		}
		$this->sendJson($run);
	}

	public function materialsTestSource() {
		if (!$this->guard()) { return; }
		$source = KenedoModel::getModel('ConfigboxModelPartSources')->getRecord(KRequest::getInt('source_id', 0));
		if (!$source) {
			$this->refuse(404, 'NOT_FOUND', 'No such part source.');
			return;
		}
		try {
			$adapter = ConfigboxPartSourceRegistry::getSource((string) $source->source_key);
			$settings = ConfigboxProviderSettings::readBlob((string) $source->settings);
			$problem = $adapter->getConfigurationProblem($settings);
			$this->sendJson(array('problem' => $problem, 'verdict' => ($problem === '') ? $adapter->testConnection($settings) : ''));
		}
		catch (Throwable $e) {
			$this->refuse(422, 'MATERIALS_REFUSED', $e->getMessage());
		}
	}

	/**
	 * The gaps report of a product's materials list, as ConfigboxBomHelper::checkProduct() gives
	 * it. product_id.
	 */
	public function materialsCheckProduct() {
		if (!$this->guard()) { return; }
		$this->sendJson(array('findings' => ConfigboxBomHelper::checkProduct(KRequest::getInt('product_id', 0))));
	}

	/**
	 * The production sheet PDF of an order, base64-encoded, so a spec can check it is a PDF. order_id.
	 */
	public function materialsPdf() {
		if (!$this->guard()) { return; }

		$view = KenedoView::getView('ConfigboxViewAdminordermaterialspdf');
		$view->orderId = KRequest::getInt('order_id', 0);

		ob_start();
		$view->display();
		$html = ob_get_clean();

		$domPdf = ConfigboxDomPdfHelper::render($html, $view->pageDecorationView);

		$this->sendJson(array('pdf' => base64_encode($domPdf->output()), 'html' => $html));
	}

	/**
	 * The HTML a legacy order document's PDF is rendered from, built the way the store builds it -
	 * order_id, document = quotation | invoice | slip. Nothing is stored (no quotation file, no invoice
	 * number is used up), and the PDF's bytes come along so a spec knows the HTML also renders.
	 */
	public function legacyDocumentHtml() {
		if (!$this->guard()) { return; }

		$orderId = KRequest::getInt('order_id', 0);
		$document = KRequest::getString('document', 'quotation');

		if (!in_array($document, array('quotation', 'invoice', 'slip'), true)) {
			$this->refuse(400, 'BAD_PARAMETER', 'document is quotation, invoice or slip.');
			return;
		}

		if ($document === 'quotation') {
			$record = KenedoView::getView('ConfigboxViewRecord');
			$record->orderRecord = KenedoModel::getModel('ConfigboxModelOrderrecord')->getOrderRecord($orderId);
			$record->prepareTemplateVars();
			$record->showIn = 'quotation';
			$record->showChangeLinks = false;
			$record->showProductDetails = false;
			$recordHtml = $record->getViewOutput();

			$view = KenedoView::getView('ConfigboxViewQuotation');
			$view->orderId = $orderId;
			$view->prepareTemplateVars();
			$view->orderRecordHtml = $recordHtml;
			$html = $view->getViewOutput('default');
		}
		elseif ($document === 'invoice') {
			// The one path a stored invoice takes (ConfigboxModelInvoice::writeInvoice), nothing stored
			$invoice = ConfigboxInvoiceDocument::render($orderId, KRequest::getString('invoice_number', 'E2E-PREVIEW'), KenedoTimeHelper::getFormattedOnly('NOW', 'datetime'));
			$this->sendJson(array('html' => $invoice['html'], 'pdf' => base64_encode($invoice['pdf'])));
			return;
		}
		else {
			$view = KenedoView::getView('ConfigboxViewAdminorderslip');
			$view->orderId = $orderId;
			ob_start();
			$view->display();
			$html = ob_get_clean();
		}

		$pdf = ConfigboxDomPdfHelper::render($html, $view)->output();

		$this->sendJson(array('html' => $html, 'pdf' => base64_encode($pdf)));
	}

	/**
	 * The order overview of a legacy order's notification mail ({element_order_overview}), rendered the
	 * way the notification observer renders it for one kind of recipient - order_id, recipient =
	 * customer | manager. Nothing is sent.
	 */
	public function legacyMailOrderOverview() {
		if (!$this->guard()) { return; }

		$recipientType = KRequest::getKeyword('recipient', 'customer');
		if (!in_array($recipientType, array('customer', 'manager'), true)) {
			$this->refuse(400, 'BAD_PARAMETER', 'recipient is customer or manager.');
			return;
		}

		$orderRecord = KenedoModel::getModel('ConfigboxModelOrderrecord')->getOrderRecord(KRequest::getInt('order_id', 0));
		if (!$orderRecord) {
			$this->refuse(404, 'NOT_FOUND', 'No such order.');
			return;
		}

		// The variables the observer's include sees
		$recipientData = array('recipientType' => $recipientType);
		ob_start();
		include(KPATH_DIR_CB.'/observers/notifications/elements/order_overview.html.php');
		$html = ob_get_clean();

		$this->sendJson(array('html' => $html));
	}

	/**
	 * A product's rows and grid cells as the spreadsheet export writes them. product_id.
	 */
	public function materialsExportRows() {
		if (!$this->guard()) { return; }
		$this->sendJson(array('csv' => ConfigboxBomSpreadsheetHelper::export(KRequest::getInt('product_id', 0))));
	}

	/**
	 * The diff a CSV import would apply, and applies it when apply=1. product_id, csv, apply.
	 */
	public function materialsImportRows() {
		if (!$this->guard()) { return; }
		try {
			$this->sendJson(ConfigboxBomSpreadsheetHelper::import(KRequest::getInt('product_id', 0), (string) KRequest::getVar('csv', '', 'METHOD', 'raw'), KRequest::getInt('apply', 0) === 1));
		}
		catch (KenedoValidationException $e) {
			$this->refuse(422, 'VALIDATION_FAILED', $e->getMessage());
		}
	}

	/**
	 * Seeds a product's materials list from its answers' SKUs (ConfigboxBomHelper::seedFromSkus).
	 * product_id.
	 */
	public function materialsSeedFromSkus() {
		if (!$this->guard()) { return; }
		$this->sendJson(ConfigboxBomHelper::seedFromSkus(KRequest::getInt('product_id', 0)));
	}

	/**
	 * Copies a product the way the admin's copy task does (the model's copy, with every child
	 * record, rule, calculation and materials row re-aimed) and answers the copy's id. product_id.
	 */
	public function materialsCopyProduct() {
		if (!$this->guard()) { return; }

		$model = KenedoModel::getModel('ConfigboxModelProducts');
		$record = $model->getRecord(KRequest::getInt('product_id', 0));

		if (!$record) {
			$this->refuse(404, 'NO_SUCH_PRODUCT', 'There is no product with that id.');
			return;
		}

		// The model reads translations as title_en_GB (KenedoLanguageHelper::getTranslationKey()).
		foreach (KenedoLanguageHelper::getActiveLanguageTags() as $languageTag) {
			$key = KenedoLanguageHelper::getTranslationKey('title', $languageTag);
			if (!empty($record->{$key})) {
				$record->{$key} .= ' Copy';
			}
		}

		$this->sendJson(array('productId' => (int) $model->copy($record)));
	}

	/**
	 * Reads and writes the caller's ConfigBox session (KSession), optionally holding the request open
	 * in between — what the session-concurrency specs need to make two requests on one session cookie
	 * overlap on purpose.
	 *
	 * The order is the point: the session is loaded FIRST, then the request sleeps, then it changes
	 * the session and ends. A request sleeping here therefore sits on a copy of the session that goes
	 * stale the moment another request stores something.
	 *
	 * Only ever touches the context `e2e_session`.
	 *
	 * Params (all optional):
	 *   sleep_ms   how long to hold the request between loading and changing, capped at 5000
	 *   set        JSON object, key => value to set() after the sleep
	 *   delete     JSON array of keys to delete() after the sleep
	 *   terminate  1 to terminateSession() after the sleep — `set` and `delete` then apply AFTER the
	 *              terminate, i.e. to the session that starts over
	 *   age_row_by seconds to move the session row's `updated` into the past, as the very last thing
	 *              the request does (after the session stored itself) — how a spec gets a session
	 *              that has not been used for a day without waiting a day
	 *   purge      1 to run KSession::purgeExpiredSessions()
	 *
	 * Returns `loaded` (the context as this request found it) and `stored` (as it leaves it — which is
	 * this request's view, not necessarily the row: other requests' changes get merged in at shutdown),
	 * `rowAgeSeconds` (how old the row's `updated` was when the request arrived; null without a row)
	 * and, with `purge`, `expiredRowsBefore` / `expiredRowsAfter`.
	 */
	public function sessionProbe() {
		if (!$this->guard()) { return; }

		$context = 'e2e_session';

		$set = json_decode(KRequest::getString('set', '{}'), true);
		$delete = json_decode(KRequest::getString('delete', '[]'), true);

		if (!is_array($set) || !is_array($delete)) {
			$this->refuse(422, 'INVALID_PARAMS', '`set` must be a JSON object and `delete` a JSON array.');
			return;
		}

		$db = KenedoPlatform::getDb();

		// The row as the request finds it, read before this task loads the session (which renews an
		// expired one). Not necessarily before the REQUEST did: on Joomla the system plugin binds the
		// session to the Joomla user in onAfterRoute and so loads it first - an expired row reads as
		// fresh here. A spec that needs the row's age before any request touches it reads the table.
		$cookieName = KSession::getSessionName();
		$cookieId = (!empty($_COOKIE[$cookieName]) && is_string($_COOKIE[$cookieName])) ? $_COOKIE[$cookieName] : '';
		$rowAgeSeconds = NULL;
		if ($cookieId !== '') {
			$db->setQuery("SELECT `updated` FROM `#__configbox_session` WHERE `id` = '".$db->getEscaped($cookieId)."'");
			$updated = $db->loadResult();
			$rowAgeSeconds = ($updated === NULL) ? NULL : time() - (int) $updated;
		}

		// A visitor's first request has no cookie yet, so there is no telling which row is theirs.
		// Refused rather than skipped: a spec that believes it aged a row must not pass by accident.
		if (KRequest::getInt('age_row_by', 0) && $cookieId === '') {
			$this->refuse(422, 'NO_SESSION_YET', '`age_row_by` needs the session cookie of an earlier request.');
			return;
		}

		// Loads the session - everything from here on works on this request's copy of it
		$properties = KSession::getProperties();
		$loaded = isset($properties[$context]) ? $properties[$context] : array();

		// Registered AFTER the session registered its own shutdown function (loading did that), so it
		// runs after the session stored itself and nothing in this request sets `updated` again
		$ageRowBy = max(0, KRequest::getInt('age_row_by', 0));
		if ($ageRowBy && $cookieId !== '') {
			register_shutdown_function(function() use ($cookieId, $ageRowBy) {
				$db = KenedoPlatform::getDb();
				$db->setQuery("UPDATE `#__configbox_session` SET `updated` = ".intval(time() - $ageRowBy)." WHERE `id` = '".$db->getEscaped($cookieId)."'");
				$db->query();
			});
		}

		$sleepMs = min(5000, max(0, KRequest::getInt('sleep_ms', 0)));
		if ($sleepMs) {
			usleep($sleepMs * 1000);
		}

		if (KRequest::getInt('terminate', 0)) {
			KSession::terminateSession();
		}

		foreach ($set as $key => $value) {
			KSession::set($key, $value, $context);
		}

		foreach ($delete as $key) {
			KSession::delete($key, $context);
		}

		$properties = KSession::getProperties();
		$stored = isset($properties[$context]) ? $properties[$context] : array();

		$response = array(
			// (object) so an empty context reads as {} rather than []
			'loaded' => (object) $loaded,
			'stored' => (object) $stored,
			'sleptMs' => $sleepMs,
			'rowAgeSeconds' => $rowAgeSeconds,
		);

		if (KRequest::getInt('purge', 0)) {
			$countExpired = "SELECT COUNT(*) FROM `#__configbox_session` WHERE `updated` < ".intval(time() - 86400);
			$db->setQuery($countExpired);
			$response['expiredRowsBefore'] = (int) $db->loadResult();
			KSession::purgeExpiredSessions();
			$db->setQuery($countExpired);
			$response['expiredRowsAfter'] = (int) $db->loadResult();
		}

		$this->sendJson($response);
	}

	/** Unpublishes a provider-bound method again — the opt-in spec's teardown. */
	public function unpublishProviderPaymentMethod() {
		if (!$this->guard()) { return; }

		$provider = KRequest::getString('provider', '');
		if ($provider === '') {
			$this->refuse(422, 'MISSING_PROVIDER', 'Pass the provider registry key.');
			return;
		}

		$db = KenedoPlatform::getDb();
		$db->setPreparedQuery(
			"UPDATE `#__configbox_payment_methods` SET `published` = '0' WHERE `provider` = :prov",
			array('prov' => $provider));
		$db->query();

		ConfigboxCacheHelper::purgeCache();
		$this->sendJson(array('success' => true));
	}

	// --------------------------------------------------------------------------------------------
	// Payment secrets (3.8.200): connector methods, the audit, legacy rows, rotation
	// --------------------------------------------------------------------------------------------

	/**
	 * Seeds (or re-arms) a payment method on a CLASSIC connector, written by the same writer as the
	 * admin form (ConfigboxPaymentSecrets::buildConnectorBlob) - so its declared secrets land encrypted.
	 * Visibility (countries, customer groups) and ordering come from a template method.
	 *
	 * Request: connector, settings (JSON object), template_method_id (default 1), published (default 1)
	 * Response: {method_id}
	 */
	public function seedConnectorPaymentMethod() {
		if (!$this->guard()) { return; }

		$connector = KRequest::getString('connector', '');
		$pairs = json_decode(KRequest::getString('settings', '{}'), true);
		$templateId = KRequest::getInt('template_method_id', 1);
		$published = KRequest::getInt('published', 1) ? '1' : '0';

		if ($connector === '' || !in_array($connector, ConfigboxPspHelper::getConnectorNames(), true) || !is_array($pairs)) {
			$this->refuse(422, 'BAD_CONNECTOR', 'Pass an installed connector and settings as a JSON object.');
			return;
		}

		$db = KenedoPlatform::getDb();
		$db->setPreparedQuery("SELECT `id`, `params` FROM `#__configbox_payment_methods` WHERE `connector_name` = :c ORDER BY `id` LIMIT 1", array('c' => $connector));
		$method = $db->loadObject();

		$blob = ConfigboxPaymentSecrets::buildConnectorBlob($connector, array_map('strval', $pairs), array(), $method ? (string) $method->params : '');

		if ($method) {
			$methodId = (int) $method->id;
			$db->setPreparedQuery("UPDATE `#__configbox_payment_methods` SET `params` = :params, `published` = :pub WHERE `id` = :id",
				array('params' => $blob, 'pub' => $published, 'id' => $methodId));
			$db->query();
		}
		else {
			$db->setPreparedQuery(
				"INSERT INTO `#__configbox_payment_methods` (`price`, `taxclass_id`, `params`, `ordering`, `published`, `percentage`, `price_min`, `price_max`, `connector_name`, `provider`)
				 SELECT 0, `taxclass_id`, :params, 91, :pub, 0, 0, 0, :c, '' FROM `#__configbox_payment_methods` WHERE `id` = :template",
				array('params' => $blob, 'pub' => $published, 'c' => $connector, 'template' => $templateId));
			$db->query();
			$methodId = (int) $db->insertid();

			foreach (array('#__configbox_xref_country_payment_method' => 'country_id', '#__configbox_xref_group_payment_method' => 'group_id') as $table => $column) {
				$db->setPreparedQuery("INSERT INTO `".$table."` (`payment_id`, `".$column."`) SELECT :id, `".$column."` FROM `".$table."` WHERE `payment_id` = :template",
					array('id' => $methodId, 'template' => $templateId));
				$db->query();
			}
		}

		$this->setLabel(self::STR_PAYMENT_METHOD_TITLE, $methodId, ConfigboxPspHelper::getPspConnectorTitle($connector), $this->getPublishedLanguageTags());

		ConfigboxPaymentSecrets::flushCache();
		ConfigboxCacheHelper::purgeCache();
		$this->sendJson(array('method_id' => $methodId));
	}

	/**
	 * Where a string shows up: every text column of the CBX tables and every file in the log directory.
	 * For the specs that prove a credential is nowhere but encrypted on its method.
	 *
	 * Request: needle (at least 6 characters), order_id (optional: also answer that order's frozen
	 *          payment-method rows)
	 * Response: {db: ["table.column (n)"], logs: ["file"], frozen: [{id, connector_name, params}]}
	 */
	public function paymentSecretsAudit() {
		if (!$this->guard()) { return; }

		$needle = KRequest::getString('needle', '');
		if (strlen($needle) < 6) {
			$this->refuse(422, 'SHORT_NEEDLE', 'Pass a needle of at least 6 characters.');
			return;
		}

		$db = KenedoPlatform::getDb();
		$hits = array();
		foreach (ConfigboxSecretRotation::getTextColumns() as $column) {
			$db->setPreparedQuery("SELECT COUNT(*) FROM `".$column->table_name."` WHERE `".$column->column_name."` LIKE :like",
				array('like' => '%'.addcslashes($needle, '%_\\').'%'));
			$count = (int) $db->loadResult();
			if ($count) {
				$hits[] = $column->table_name.'.'.$column->column_name.' ('.$count.')';
			}
		}

		$logs = array();
		$logDir = KenedoPlatform::p()->getLogPath();
		if (is_dir($logDir)) {
			$files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($logDir, FilesystemIterator::SKIP_DOTS));
			foreach ($files as $file) {
				if ($file->isFile() && strpos((string) file_get_contents($file->getPathname()), $needle) !== false) {
					$logs[] = substr($file->getPathname(), strlen($logDir) + 1);
				}
			}
		}

		$frozen = array();
		$orderId = KRequest::getInt('order_id', 0);
		if ($orderId) {
			$db->setPreparedQuery("SELECT `id`, `connector_name`, `params` FROM `#__cbcheckout_order_payment_methods` WHERE `order_id` = :o ORDER BY `id`", array('o' => $orderId));
			$frozen = (array) $db->loadAssocList();
		}

		$this->sendJson(array('db' => $hits, 'logs' => $logs, 'frozen' => $frozen));
	}

	/**
	 * Puts an order payment-method row as orders froze them before 3.8.200 - credentials in plain text -
	 * so a spec can run the migration over it. The row gets a method id no real method has.
	 *
	 * Request: order_id, connector, params (the raw blob)
	 * Response: {id}
	 */
	public function seedLegacyFrozenPaymentRow() {
		if (!$this->guard()) { return; }

		$id = 990000 + KRequest::getInt('slot', 1);
		$db = KenedoPlatform::getDb();
		$db->setPreparedQuery("REPLACE INTO `#__cbcheckout_order_payment_methods` (`order_id`, `id`, `connector_name`, `price`, `taxclass_id`, `params`, `ordering`, `percentage`, `price_min`, `price_max`)
			VALUES (:o, :id, :c, 0, 0, :p, 0, 0, 0, 0)",
			array('o' => KRequest::getInt('order_id', 0), 'id' => $id, 'c' => KRequest::getString('connector', ''), 'p' => KRequest::getVar('params', '')));
		$db->query();

		$this->sendJson(array('id' => $id));
	}

	/**
	 * Stores one secret of a payment method encrypted with the key of ANOTHER site secret - the state a
	 * store is in right after its site secret changed, before configbox:secrets:rotate ran.
	 *
	 * Request: method_id, key, value, old_secret
	 * Response: {stored: true}
	 */
	public function paymentSecretsEncryptWithOldSecret() {
		if (!$this->guard()) { return; }

		$methodId = KRequest::getInt('method_id', 0);
		$method = ConfigboxPaymentSecrets::getLiveMethod($methodId);
		if (!$method) {
			$this->refuse(404, 'NOT_FOUND', 'No such payment method.');
			return;
		}

		$pairs = ConfigboxProviderSettings::parseBlob((string) $method->params);
		$pairs[KRequest::getString('key', '')] = ConfigboxSecretStore::encryptWithKey(KRequest::getString('value', ''), ConfigboxSecretStore::keyFromSecret(KRequest::getString('old_secret', '')));

		$db = KenedoPlatform::getDb();
		$db->setPreparedQuery("UPDATE `#__configbox_payment_methods` SET `params` = :p WHERE `id` = :id", array('p' => ConfigboxPaymentSecrets::buildBlob($pairs), 'id' => $methodId));
		$db->query();

		ConfigboxPaymentSecrets::flushCache();
		$this->sendJson(array('stored' => true));
	}

	/**
	 * Deletes a payment method row (not its order copies) - an order placed with it is then unpayable.
	 *
	 * Request: method_id
	 */
	public function deletePaymentMethodRow() {
		if (!$this->guard()) { return; }
		$db = KenedoPlatform::getDb();
		foreach (array('#__configbox_xref_country_payment_method', '#__configbox_xref_group_payment_method') as $table) {
			$db->setPreparedQuery("DELETE FROM `".$table."` WHERE `payment_id` = :id", array('id' => KRequest::getInt('method_id', 0)));
			$db->query();
		}
		$db->setPreparedQuery("DELETE FROM `#__configbox_payment_methods` WHERE `id` = :id", array('id' => KRequest::getInt('method_id', 0)));
		$db->query();
		ConfigboxPaymentSecrets::flushCache();
		ConfigboxCacheHelper::purgeCache();
		$this->sendJson(array('deleted' => true));
	}

	/** The orders the setup checklist lists as unpayable (ConfigboxPaymentSecrets::getUnpayableOrders). */
	public function unpayableOrdersCheck() {
		if (!$this->guard()) { return; }
		$this->sendJson(array('orders' => ConfigboxPaymentSecrets::getUnpayableOrders(100)));
	}

	/** The latest payments-ledger row for a classic order — assertions read the truth, not the UI. */
	public function getPaymentLedgerRow() {
		if (!$this->guard()) { return; }

		$orderId = KRequest::getInt('order_id', 0);

		$db = KenedoPlatform::getDb();
		$db->setPreparedQuery(
			"SELECT `id`, `state`, `provider`, `provider_ref`, `transfer_reference`, `amount_minor`, `currency`
			 FROM `#__configbox_payments` WHERE `order_id` = :id ORDER BY `id` DESC LIMIT 1",
			array('id' => $orderId));
		$payment = $db->loadObject();

		if (!$payment) {
			$this->refuse(404, 'NOT_FOUND', 'No payment for order '.$orderId.'.');
			return;
		}

		$this->sendJson(array('success' => true, 'payment' => $payment));
	}

	public function getLatestOrder() {
		if (!$this->guard()) { return; }

		$email  = KRequest::getString('email', '');
		$userId = $email ? ConfigboxUserHelper::getUserIdByEmail($email) : ConfigboxUserHelper::getUserId();

		if (!$userId) {
			// A presence read: an unknown e-mail has no latest order, which is an answer.
			$this->sendJson(array('order' => null));
			return;
		}

		$db = KenedoPlatform::getDb();
		// The classic order table is #__cbcheckout_order_records; the previous name/columns here
		// belonged to nothing in this schema — the task predates its first real caller (this suite).
		$query = "SELECT `id`, `id` AS `order_number`, `status` AS `order_status_id`, `created_on` AS `date`,
			(SELECT COALESCE(SUM(p.amount_minor), 0) / 100 FROM `#__configbox_payments` p WHERE p.order_id = o.id AND p.state != 'canceled' ORDER BY p.id DESC LIMIT 1) AS `sum_total`
			FROM `#__cbcheckout_order_records` o
			WHERE `user_id` = " . (int) $userId . "
			ORDER BY `id` DESC
			LIMIT 1";
		$db->setQuery($query);
		$order = $db->loadAssoc();

		if ($order) {
			$order['id'] = (int) $order['id'];
			$order['order_status_id'] = (int) $order['order_status_id'];
		}

		$this->sendJson(array('success' => (bool) $order, 'order' => $order ?: NULL));
	}

	/**
	 * Put a cart into an order status, so a spec can ask what happens to a cart that is not a
	 * shopping basket anymore.
	 *
	 * `editOrder` — the permission every mutating cart task checks — resolves through the order
	 * observer, which reads the status of the `#__cbcheckout_order_records` row belonging to the
	 * cart. There is no storefront route to a chosen status (checkout walks its own path and would
	 * need addresses, delivery and payment), so the row is written directly. It is the one piece of
	 * state the guard reads, and writing it is what makes "an order cannot be edited" testable at
	 * all.
	 *
	 * Params: cart_id (required), status (required — 2 = Ordered is the usual "not editable"; 0 =
	 * Not ordered puts it back). Returns {cartId, status, orderRecordId}.
	 */
	public function setCartOrderStatus() {
		if (!$this->guard()) { return; }

		$cartId = KRequest::getInt('cart_id', 0);
		$status = KRequest::getInt('status', -1);

		if (!$cartId || $status < 0) {
			$this->refuse(400, 'MISSING_PARAMETER', 'cart_id and status are required.');
			return;
		}

		$db = KenedoPlatform::getDb();

		$db->setQuery("SELECT `id` FROM `#__cbcheckout_order_records` WHERE `cart_id` = ".(int) $cartId." LIMIT 1");
		$orderRecordId = (int) $db->loadResult();

		if ($orderRecordId) {
			$db->setQuery("UPDATE `#__cbcheckout_order_records` SET `status` = ".(int) $status." WHERE `id` = ".$orderRecordId);
			$db->query();
		}
		else {

			$db->setQuery("SELECT `user_id` FROM `#__configbox_carts` WHERE `id` = ".(int) $cartId);
			$userId = (int) $db->loadResult();

			// custom_1 … custom_10 are NOT NULL with no default, so a minimal INSERT is rejected
			// outright under strict mode. The checkout fills them from the order form; here they are
			// simply empty.
			$custom = array();

			for ($i = 1; $i <= 10; $i++) {
				$custom[] = "`custom_".$i."` = ''";
			}

			$db->setQuery("INSERT INTO `#__cbcheckout_order_records`
				SET `cart_id` = ".(int) $cartId.", `user_id` = ".$userId.", `status` = ".(int) $status.",
					`created_on` = '".$db->getEscaped(KenedoTimeHelper::getFormattedOnly('NOW', 'datetime'))."',
					".implode(', ', $custom));
			$db->query();

			$orderRecordId = (int) $db->insertid();
		}

		$this->sendJson(array(
			'cartId'        => $cartId,
			'status'        => $status,
			'orderRecordId' => $orderRecordId,
		));
	}

	/**
	 * What the BACKEND assistant is holding before any conversation: the scopes its reach grants,
	 * the names of the tools that grant yields, the screens show_screen may open, and its briefing
	 * (the system prompt). The turn itself is a paid model call; this is the surface it stands on,
	 * which is what a spec can assert deterministically.
	 *
	 * Params: screen (optional, the admin screen the panel would be on).
	 */
	public function getAdminAssistantSurface() {
		if (!$this->guard()) { return; }

		$grant = ConfigboxAdminAssistantHelper::getScopeGrant();
		$names = array();

		foreach (ConfigboxAdminAssistantHelper::getToolDefinitions() as $tool) {
			$names[] = $tool['name'];
		}

		$this->sendJson(array(
			'reach'    => ConfigboxAdminAssistantHelper::getSettings()['reach'],
			'scopes'   => $grant,
			'tools'    => $names,
			'screens'  => array_keys(ConfigboxAdminAssistantHelper::getScreenMap()),
			'briefing' => ConfigboxAdminAssistantHelper::getBriefing(KRequest::getString('screen', '')),
		));
	}

	/**
	 * The names of the tools the chat advisor would hand the model for one cart position on one
	 * surface — what the assistant is HOLDING, before any conversation happens.
	 *
	 * The advisor withholds rather than refuses: a tool the model can see is a tool it will
	 * eventually offer, so "may it change the cart?" is answered when the toolset is built, not when
	 * a call arrives. That makes the advertised set the thing to assert, and it is not otherwise
	 * observable without spending a real conversation against the Anthropic API.
	 *
	 * PASS product_id WHENEVER YOU ASSERT ON THE WHOLE ROSTER. Some tools depend on the PRODUCT and
	 * not on the position - get_product_information exists only when the site declared a fetchable
	 * information source for that product - so without it this answers with the product-independent
	 * tools and nothing says a tool was left out. The id is a separate parameter rather than derived
	 * from the position because that is how the advisor's own endpoint takes it (controllers/
	 * chatadvisor.php reads cartPositionId and productId side by side), and a test helper that
	 * resolved it differently could disagree with the thing it exists to observe.
	 *
	 * It is optional so that existing callers keep working, and the response echoes `productId` back
	 * so a caller can see which question was actually answered.
	 *
	 * Params: cart_position_id (required), product_id (optional), surface (configurator|cart).
	 * Returns {surface, productId, tools[]}.
	 */
	public function getAdvisorTools() {
		if (!$this->guard()) { return; }

		$cartPositionId = KRequest::getInt('cart_position_id', 0);

		if (!$cartPositionId) {
			$this->refuse(400, 'MISSING_PARAMETER', 'cart_position_id is required.');
			return;
		}

		$productId = KRequest::getInt('product_id', 0);
		$surface = (KRequest::getString('surface', 'configurator') === 'cart') ? 'cart' : 'configurator';

		$names = array();

		foreach (ConfigboxChatAdvisorHelper::getToolDefinitions($surface, $cartPositionId, $productId) as $tool) {
			$names[] = $tool['name'];
		}

		$this->sendJson(array('surface' => $surface, 'productId' => $productId, 'tools' => $names));
	}

	/**
	 * The chat advisor's catalog digest for a product, as the model is told it - pages, questions,
	 * answers, prices and, when the product has calculated prices the visitor may see, the `pricing`
	 * block with the drivers and their calculations. What the model is told is otherwise not
	 * observable without spending a real conversation against the Anthropic API.
	 *
	 * Runs as the automation superuser, so the price gates are that user's: with pricing switched off
	 * for every customer group the digest carries no prices and no pricing block, which is what the
	 * pricing-visibility spec asserts.
	 *
	 * Params: product_id (required), cart_position_id (optional). Returns the digest object.
	 */
	public function getAdvisorDigest() {
		if (!$this->guard()) { return; }

		$productId = KRequest::getInt('product_id', 0);

		if (!$productId) {
			$this->refuse(400, 'MISSING_PARAMETER', 'product_id is required.');
			return;
		}

		try {
			$this->sendJson(ConfigboxChatAdvisorHelper::getCatalogDigest($productId, KRequest::getInt('cart_position_id', 0)));
		}
		catch (Exception $e) {
			$this->refuse(500, 'INTERNAL_ERROR', $e->getMessage());
		}
	}

	/**
	 * What agents and the assistant are given about a product's media gallery
	 * (ConfigboxProductMediaHelper::getMedia), the picture list the JSON-LD gets, and the JSON-LD
	 * itself - over HTTP, so the URLs are this site's real absolute ones (the CLI would answer with
	 * its placeholder host).
	 *
	 * Params: product_id (required), language (optional, e.g. de-DE).
	 * Returns {media[], imageUrls[], productUrl, agentMedia[], structuredData}.
	 */
	public function getProductMedia() {
		if (!$this->guard()) { return; }

		$productId = KRequest::getInt('product_id', 0);

		if (!$productId) {
			$this->refuse(400, 'MISSING_PARAMETER', 'product_id is required.');
			return;
		}

		try {
			$product = KenedoModel::getModel('ConfigboxModelProduct')->getProduct($productId);

			if (!$product) {
				$this->refuse(404, 'NOT_FOUND', 'No product '.$productId.'.');
				return;
			}

			$this->sendJson(array(
				'media'          => ConfigboxProductMediaHelper::getMedia($productId, KRequest::getString('language', '')),
				'imageUrls'      => ConfigboxProductMediaHelper::getImageUrls($product),
				'productUrl'     => ConfigboxStorefrontCatalogHelper::getProductUrl($product),
				// What cbx_shop_get_product and the advisor's get_product_details carry: the shared builder's long form.
				'agentMedia'     => self::agentMediaOf($productId),
				'structuredData' => KenedoModel::getModel('ConfigboxModelProduct')->getStructuredData($productId),
			));
		}
		catch (Exception $e) {
			$this->refuse(500, 'INTERNAL_ERROR', $e->getMessage());
		}
	}

	/**
	 * `media` of the shared product builder's long form (ConfigboxStorefrontCatalogHelper::
	 * getProductDetails), as agents get it. Empty array when the product has no gallery.
	 *
	 * @param int $productId
	 * @return array
	 */
	protected static function agentMediaOf($productId) {
		$cached = ConfigboxCacheHelper::getProduct((int) $productId);
		if (!$cached) {
			return array();
		}
		$details = ConfigboxStorefrontCatalogHelper::getProductDetails($cached);
		return isset($details['media']) ? $details['media'] : array();
	}

	/**
	 * Runs the chat advisor's find_products tool exactly as the model's call would - through
	 * executeTool() on the product-list surface - and returns its payload. What the tool answers is
	 * otherwise not observable without a real conversation against the Anthropic API.
	 *
	 * Runs as the automation superuser, so the visibility and price gates are that user's.
	 *
	 * Params: query (required), limit (optional), search_language (optional, e.g. de-DE - an active language).
	 * Returns the tool's result: {ok, matches[]} (plus a note when nothing matched), or {error}, with
	 * `language`, the language it searched in.
	 */
	public function findAdvisorProducts() {
		if (!$this->guard()) { return; }

		$query = KRequest::getString('query', '');

		if (trim($query) === '') {
			$this->refuse(400, 'MISSING_PARAMETER', 'query is required.');
			return;
		}

		// Not "language": Joomla's language filter writes its own value into that request variable.
		$language = KRequest::getString('search_language', '');

		if ($language !== '') {
			if (!in_array($language, KenedoLanguageHelper::getActiveLanguageTags(), true)) {
				$this->refuse(400, 'INVALID_PARAMETER', 'search_language must be an active language tag.');
				return;
			}
			KText::setLanguage($language);
		}

		$input = array('query' => $query);

		if (KRequest::getInt('limit', 0) > 0) {
			$input['limit'] = KRequest::getInt('limit', 0);
		}

		try {
			$method = new ReflectionMethod('ConfigboxChatAdvisorHelper', 'executeTool');
			$method->setAccessible(true);
			$result = $method->invoke(null, 'find_products', $input, 0, 0, 0, 'productlist');
			// Echoed so a spec can see the language it actually searched in.
			$result['language'] = KText::getLanguageTag();
			$this->sendJson($result);
		}
		catch (Throwable $e) {
			$this->refuse(500, 'INTERNAL_ERROR', $e->getMessage());
		}
	}

	/**
	 * Runs the chat advisor's get_configuration tool for a cart position as the model's call would -
	 * with include_image=1 the answer carries the rendered picture of the configuration.
	 *
	 * Request: cart_position_id, include_image (0|1)
	 */
	public function getAdvisorConfiguration() {
		if (!$this->guard()) { return; }

		$cartPositionId = KRequest::getInt('cart_position_id', 0);

		if (!$cartPositionId) {
			$this->refuse(400, 'MISSING_PARAMETER', 'cart_position_id is required.');
			return;
		}

		try {
			$productId = (int) ConfigboxConfiguration::getInstance($cartPositionId)->getProductId();
			$method = new ReflectionMethod('ConfigboxChatAdvisorHelper', 'executeTool');
			$method->setAccessible(true);
			$this->sendJson($method->invoke(null, 'get_configuration', array('include_image' => (bool) KRequest::getInt('include_image', 0)), $cartPositionId, $productId, 0, 'configurator'));
		}
		catch (Throwable $e) {
			$this->refuse(500, 'INTERNAL_ERROR', $e->getMessage());
		}
	}

	/**
	 * What the chat advisor tells the model about a configuration at the start of a turn - the system
	 * blocks (rules, catalog, live state) and the CURRENT CONFIGURATION note that rides with the
	 * visitor's message - built by the same code handleMessage() runs, without calling the model.
	 *
	 * Request: cart_position_id
	 * Returns {selections[], messageNote, system[]}
	 */
	public function getAdvisorBriefing() {
		if (!$this->guard()) { return; }

		$cartPositionId = KRequest::getInt('cart_position_id', 0);

		if (!$cartPositionId) {
			$this->refuse(400, 'MISSING_PARAMETER', 'cart_position_id is required.');
			return;
		}

		try {
			$productId = (int) ConfigboxConfiguration::getInstance($cartPositionId)->getProductId();
			$this->sendJson(ConfigboxChatAdvisorHelper::getTurnBriefing($productId, $cartPositionId));
		}
		catch (Throwable $e) {
			$this->refuse(500, 'INTERNAL_ERROR', $e->getMessage());
		}
	}

	/**
	 * Runs chat advisor tools as the model's calls would, on a configuration, IN ONE REQUEST - the way
	 * one turn runs several tool calls - for the tools that need no conversation (preview_selection,
	 * explain_question, get_configuration). One request matters: a tool that left state behind (a
	 * preview's simulated selections, a memoised rule result) would show in the calls after it.
	 *
	 * Request: cart_position_id, calls (JSON array of {tool, input})
	 * Returns {results[]}, one per call, in order.
	 */
	public function runAdvisorTools() {
		if (!$this->guard()) { return; }

		$cartPositionId = KRequest::getInt('cart_position_id', 0);
		$calls = json_decode(KRequest::getVar('calls', '[]', 'METHOD', 'raw'), true);
		$allowed = array('preview_selection', 'explain_question', 'get_configuration');

		if (!$cartPositionId || !is_array($calls) || !count($calls)) {
			$this->refuse(400, 'MISSING_PARAMETER', 'cart_position_id and calls are required.');
			return;
		}

		foreach ($calls as $call) {
			if (!is_array($call) || !isset($call['tool']) || !in_array($call['tool'], $allowed, true)) {
				$this->refuse(400, 'INVALID_PARAMETER', 'Each call needs a tool: '.implode(', ', $allowed).'.');
				return;
			}
		}

		try {
			$productId = (int) ConfigboxConfiguration::getInstance($cartPositionId)->getProductId();
			$method = new ReflectionMethod('ConfigboxChatAdvisorHelper', 'executeTool');
			$method->setAccessible(true);

			$results = array();

			foreach ($calls as $call) {
				$input = (isset($call['input']) && is_array($call['input'])) ? $call['input'] : array();
				$results[] = $method->invoke(null, $call['tool'], $input, $cartPositionId, $productId, new stdClass(), 'configurator');
			}

			$this->sendJson(array('results' => $results));
		}
		catch (Throwable $e) {
			$this->refuse(500, 'INTERNAL_ERROR', $e->getMessage());
		}
	}

	/**
	 * Runs the chat advisor's get_product_details tool as the model's call would - what the assistant
	 * is told about ONE product on a list page. With `brief=1` the product's entry of the catalogue
	 * brief instead (what find_products and the briefing carry).
	 *
	 * Request: product_id, brief (0|1)
	 */
	public function getAdvisorProductDetails() {
		if (!$this->guard()) { return; }

		$productId = KRequest::getInt('product_id', 0);

		if (!$productId) {
			$this->refuse(400, 'MISSING_PARAMETER', 'product_id is required.');
			return;
		}

		try {

			if (KRequest::getInt('brief', 0)) {
				$index = ConfigboxChatAdvisorHelper::getCatalogIndex();
				$this->sendJson(array('ok' => isset($index[$productId]), 'product' => isset($index[$productId]) ? $index[$productId] : null));
				return;
			}

			$method = new ReflectionMethod('ConfigboxChatAdvisorHelper', 'executeTool');
			$method->setAccessible(true);
			$this->sendJson($method->invoke(null, 'get_product_details', array('product_id' => $productId), 0, 0, 0, 'productlist'));
		}
		catch (Throwable $e) {
			$this->refuse(500, 'INTERNAL_ERROR', $e->getMessage());
		}
	}

	/**
	 * Reset test state: clear carts and orders belonging to the test customer so specs start clean.
	 * Only ever touches the account whose e-mail is passed in (intended: the test customer).
	 */
	public function resetState() {
		if (!$this->guard()) { return; }

		$email  = KRequest::getString('email', '');
		$userId = $email ? ConfigboxUserHelper::getUserIdByEmail($email) : NULL;

		if (!$userId) {
			$this->refuse(404, 'NOT_FOUND', 'No ConfigBox user with that e-mail.');
			return;
		}

		$db = KenedoPlatform::getDb();

		// Remove the test customer's carts/orders. Child rows are FK ON DELETE CASCADE in the schema.
		foreach (array('#__cbcheckout_orders', '#__configbox_orders') as $table) {
			$db->setQuery("DELETE FROM `" . $table . "` WHERE `user_id` = " . (int) $userId);
			try { $db->query(); } catch (Exception $e) { /* table may not exist on all versions */ }
		}

		$this->sendJson(array('success' => true, 'clearedUserId' => (int) $userId));
	}

	/**
	 * Enable or disable Joomla's Guided Tours system plugin.
	 *
	 * Guided Tours (Shepherd.js) injects behaviour on every administrator page that intermittently
	 * hijacks the *next* browser navigation — under Playwright this surfaces as a `net::ERR_ABORTED`
	 * and the admin bouncing to the dashboard, which makes driving successive ConfigBox admin edit
	 * forms unreliable. The E2E globalSetup turns it off for the test run (and back on in teardown), so
	 * specs can navigate between admin forms without that interference. Toggling one core plugin is a
	 * standard, reversible test-environment adjustment; it changes nothing about ConfigBox.
	 *
	 * Param: enabled (1/0). Returns the resulting state.
	 */
	public function setGuidedToursEnabled() {
		if (!$this->guard()) { return; }

		$enabled = KRequest::getInt('enabled', 1) ? 1 : 0;

		$db = KenedoPlatform::getDb();
		$db->setQuery("UPDATE `#__extensions` SET `enabled` = " . $enabled . "
			WHERE `type` = 'plugin' AND `folder` = 'system' AND `element` = 'guidedtours'");
		$db->query();

		$db->setQuery("SELECT `enabled` FROM `#__extensions`
			WHERE `type` = 'plugin' AND `folder` = 'system' AND `element` = 'guidedtours' LIMIT 1");
		$state = $db->loadResult();

		$this->sendJson(array('success' => true, 'enabled' => ($state === null) ? null : (int) $state));
	}

	/**
	 * Reads every customer group's `enable_see_pricing` flag, so a spec can capture the state before
	 * changing it and put it back exactly in its teardown.
	 *
	 * Returns: groups — [{id, enableSeePricing}, …]
	 */
	public function getCustomerGroupPricing() {
		if (!$this->guard()) { return; }

		$db = KenedoPlatform::getDb();
		$db->setQuery("SELECT `id`, `enable_see_pricing` FROM `#__configbox_groups` ORDER BY `id`");
		$rows = $db->loadObjectList();

		$groups = array();
		foreach ((array) $rows as $row) {
			$groups[] = array('id' => (int) $row->id, 'enableSeePricing' => (int) $row->enable_see_pricing);
		}

		$this->sendJson(array('success' => true, 'groups' => $groups));
	}

	/**
	 * Which discount a customer group gives on an amount - ConfigboxCustomerGroupHelper::getDiscount() on a
	 * group made from the params, no record written. What the group form stores is what the helper reads.
	 *
	 * Params: net (the amount), tiers (JSON list of {start, type: amount|percentage, value}, up to five).
	 * Returns {level, type, percentage, amount} - percentage/amount as the reduction callers add (<= 0).
	 */
	public function customerGroupDiscount() {
		if (!$this->guard()) { return; }

		$net = (float) KRequest::getString('net', '0');
		$tiers = json_decode(KRequest::getString('tiers', '[]'), true);
		$tiers = is_array($tiers) ? array_values($tiers) : array();

		$group = new KenedoObject();
		$group->id = 0;
		for ($i = 1; $i <= 5; $i++) {
			$tier = isset($tiers[$i - 1]) ? $tiers[$i - 1] : array('start' => 0, 'type' => 'percentage', 'value' => 0);
			$group->{'discount_start_'.$i} = (float) $tier['start'];
			$group->{'discount_type_'.$i} = (string) $tier['type'];
			$group->{'discount_factor_'.$i} = ($tier['type'] === 'percentage') ? (float) $tier['value'] : 0;
			$group->{'discount_amount_'.$i} = ($tier['type'] === 'amount') ? (float) $tier['value'] : 0;
			$group->{'title_discount_'.$i} = 'Tier '.$i;
		}

		$discount = ConfigboxCustomerGroupHelper::getDiscount($group, $net);

		$this->sendJson(array(
			'success' => true,
			'level' => (int) $discount->level,
			'type' => $discount->type,
			'percentage' => ($discount->percentage === null) ? null : (float) $discount->percentage,
			'amount' => ($discount->amount === null) ? null : (float) $discount->amount,
		));
	}

	/**
	 * Sets `enable_see_pricing` on a customer group — the switch that makes the storefront (and with
	 * it the runtime API and the chat advisor) withhold every price from a visitor in that group.
	 *
	 * A spec cannot arrange this for itself: customer groups are not an entity-API entity, and the
	 * flag lives on a row the storefront never lets a visitor touch. Hence a fixture task, in the
	 * same shape as setGuidedToursEnabled() — a reversible, per-request-guarded environment tweak.
	 *
	 * Omitting groupId applies the flag to EVERY group on purpose: which group a test visitor lands
	 * in depends on the platform user's group mapping, so setting all of them is the only way a spec
	 * can be sure it covered the one it will actually be served under. getCustomerGroupPricing()
	 * gives the spec what it needs to restore the exact prior state either way.
	 *
	 * The cache purge is not optional. Group records are served from ConfigboxCacheHelper's group
	 * cache (getGroupData()), so without it the very next request still reads the old flag and the
	 * spec silently tests nothing.
	 *
	 * Params: enabled (1/0), groupId (optional; 0/absent = all groups). Returns the resulting state.
	 */
	public function setCustomerGroupPricing() {
		if (!$this->guard()) { return; }

		$enabled = KRequest::getInt('enabled', 1) ? '1' : '0';
		$groupId = KRequest::getInt('groupId', 0);

		$db = KenedoPlatform::getDb();

		if ($groupId) {
			$db->setPreparedQuery("UPDATE `#__configbox_groups` SET `enable_see_pricing` = ? WHERE `id` = ?", array($enabled, $groupId));
		}
		else {
			$db->setPreparedQuery("UPDATE `#__configbox_groups` SET `enable_see_pricing` = ?", array($enabled));
		}

		$db->query();

		ConfigboxCacheHelper::purgeCache();

		$db->setQuery("SELECT `id`, `enable_see_pricing` FROM `#__configbox_groups` ORDER BY `id`");
		$rows = $db->loadObjectList();

		$groups = array();
		foreach ((array) $rows as $row) {
			$groups[] = array('id' => (int) $row->id, 'enableSeePricing' => (int) $row->enable_see_pricing);
		}

		$this->sendJson(array('success' => true, 'groups' => $groups));
	}

	/**
	 * What decides net or gross display: each customer group's tax display mode (`b2b_mode`) and the
	 * store setting `b2b_show_gross`. Read-only; the counterpart of setPriceDisplay() so a spec can
	 * restore the exact prior state.
	 *
	 * Returns: groups (id, b2bMode), b2bShowGross (0/1).
	 */
	public function getPriceDisplay() {
		if (!$this->guard()) { return; }
		$this->sendJson(array('success' => true) + $this->readPriceDisplay());
	}

	/**
	 * How a price reads in each of the store's active languages: ConfigboxCurrencyHelper::getFormattedIn()
	 * with the language's CURRENCY_FORMAT_PATTERN, decimal mark and digit grouping. Read-only; the
	 * language of the request is restored afterwards.
	 *
	 * Params: amount (default 1234.5), iso (default EUR), tags (optional, comma-separated: language packs
	 * to read even when the language is not active on the store - fr-FR, say). Returns: prices {tag:
	 * {formatted, pattern, decimalMark, groupingSymbol}}.
	 */
	public function getFormattedPrices() {
		if (!$this->guard()) { return; }

		$amount = (float) KRequest::getString('amount', '1234.5');
		$iso = KRequest::getString('iso', 'EUR');
		$before = KText::getLanguageTag();

		$tags = KenedoLanguageHelper::getActiveLanguageTags();
		$asked = trim(KRequest::getString('tags', ''));
		if ($asked !== '') {
			$tags = array();
			foreach (explode(',', $asked) as $tag) {
				$tag = trim($tag);
				if (preg_match('/^[a-z]{2}-[A-Z]{2}$/', $tag) && is_dir(KenedoPlatform::p()->getComponentDir('com_configbox').'/language/'.$tag)) {
					$tags[] = $tag;
				}
			}
		}

		$prices = array();
		foreach ($tags as $tag) {
			KText::setLanguage($tag, ($asked !== ''));
			$prices[$tag] = array(
				'formatted' => ConfigboxCurrencyHelper::getFormattedIn($amount, $iso),
				'pattern' => ConfigboxCurrencyHelper::getCurrencyPattern(),
				'decimalMark' => KText::getDecimalSymbol(),
				'groupingSymbol' => KText::getDigitGroupingSymbol(),
			);
		}
		KText::setLanguage($before);

		$this->sendJson(array('success' => true, 'prices' => $prices));
	}

	/**
	 * Sets the customer groups' tax display mode and/or the store's "show gross prices to B2B customers
	 * too" switch - the two inputs of ConfigboxPrices::showNetPrices(). Customer groups are not an
	 * entity-API entity, hence a fixture task (same shape as setCustomerGroupPricing()). Purges the cache:
	 * group records and settings are served from it.
	 *
	 * Params: b2bMode (1/0, optional), groupId (optional; 0/absent = all groups), b2bShowGross (1/0,
	 * optional). A parameter left out is left as it is. Returns the resulting state.
	 */
	public function setPriceDisplay() {
		if (!$this->guard()) { return; }

		$db = KenedoPlatform::getDb();

		$b2bMode = KRequest::getString('b2bMode', '');
		if ($b2bMode !== '') {
			$mode = ((int) $b2bMode) ? '1' : '0';
			$groupId = KRequest::getInt('groupId', 0);
			if ($groupId) {
				$db->setPreparedQuery("UPDATE `#__configbox_groups` SET `b2b_mode` = ? WHERE `id` = ?", array($mode, $groupId));
			}
			else {
				$db->setPreparedQuery("UPDATE `#__configbox_groups` SET `b2b_mode` = ?", array($mode));
			}
			$db->query();
		}

		$showGross = KRequest::getString('b2bShowGross', '');
		if ($showGross !== '') {
			$db->setPreparedQuery("UPDATE `#__configbox_config` SET `b2b_show_gross` = ? WHERE `id` = 1", array(((int) $showGross) ? 1 : 0));
			$db->query();
		}

		ConfigboxCacheHelper::purgeCache();

		$this->sendJson(array('success' => true) + $this->readPriceDisplay());
	}

	/** @return array{groups: array[], b2bShowGross: int} */
	protected function readPriceDisplay() {
		$db = KenedoPlatform::getDb();
		$db->setQuery("SELECT `id`, `b2b_mode` FROM `#__configbox_groups` ORDER BY `id`");
		$rows = $db->loadObjectList();
		$groups = array();
		foreach ((array) $rows as $row) {
			$groups[] = array('id' => (int) $row->id, 'b2bMode' => (int) $row->b2b_mode);
		}
		$db->setQuery("SELECT `b2b_show_gross` FROM `#__configbox_config` WHERE `id` = 1");
		return array('groups' => $groups, 'b2bShowGross' => (int) $db->loadResult());
	}

	// --------------------------------------------------------------------------------------------
	// Commerce 2 E2E tasks
	//
	// The parallel Commerce 2 subsystem is OFF by default and gated on a lifecycle flag. The OFF gate is
	// asserted by tests/specs/frontend/commerce2-gate.spec.ts without any help from here. Driving the ON
	// happy-path (enable → seed a cart → exit → quote/order → accept→convert) needs three things the
	// storefront can't set up on its own from a browser: flip the mode flag, make a party act as an agent,
	// and read the frozen documents back for assertions. Those live here, plus a reset that wipes only the
	// cbx_* tables so a spec starts clean. Everything is guarded (Super User) like every other task.
	// --------------------------------------------------------------------------------------------

	/**
	 * The agent activity log's tool map against the tools the MCP server offers: which tools have no
	 * entry (none may), and the map as a table. Read-only.
	 *
	 * Returns: unmapped (string[]), tools (tool, level, kind, sentence), recordedLevel, retentionDays,
	 * detailRetentionDays.
	 *
	 * @see ConfigboxAgentLogHelper::getUnmappedTools()
	 */
	public function getAgentLogTools() {
		if (!$this->guard()) { return; }
		$this->sendJson(array(
			'success' => true,
			'unmapped' => ConfigboxAgentLogHelper::getUnmappedTools(),
			'tools' => ConfigboxAgentLogHelper::describeTools(),
			'recordedLevel' => ConfigboxAgentLogHelper::getRecordedLevel(),
			'retentionDays' => ConfigboxAgentLogHelper::getRetentionDays(),
			'detailRetentionDays' => ConfigboxAgentLogHelper::getDetailRetentionDays(),
		));
	}

	/**
	 * Read the current Commerce 2 lifecycle mode ('off' | 'eval' | 'live').
	 */
	public function getCommerce2Mode() {
		if (!$this->guard()) { return; }
		$this->sendJson(array('success' => true, 'mode' => ConfigboxCommerce2Settings::getMode()));
	}

	/**
	 * Set the Commerce 2 lifecycle mode. Delegates to the real ConfigboxCommerce2Settings::setMode() (the
	 * same seam the backend switch controller uses), so an invalid value is rejected exactly as in production.
	 * The setting is per-request cached and re-loaded on the next request, so a subsequent storefront request
	 * sees the new mode.
	 *
	 * Param: mode (off|eval|live). Returns the resulting mode.
	 */
	public function setCommerce2Mode() {
		if (!$this->guard()) { return; }

		$mode = KRequest::getString('mode', '');
		if (ConfigboxCommerce2Settings::setMode($mode) === false) {
			$this->refuse(400, 'INVALID_MODE', 'Unknown Commerce 2 mode "'.$mode.'". Valid: off, eval, live.');
			return;
		}
		$this->sendJson(array('success' => true, 'mode' => ConfigboxCommerce2Settings::getMode()));
	}

	/**
	 * Ensure a storefront customer account exists for the given e-mail, with the given password.
	 *
	 * This is what lets the suite run several Playwright workers at once. Every worker used to log in
	 * as the SAME customer, and ConfigBox hangs carts and orders off the user rather than the session
	 * — so two workers checking out concurrently fought over one cart, and the specs compared their
	 * neighbour's order ids (one run expected order 3 and read 15). One account per worker removes
	 * the contention instead of scheduling around it.
	 *
	 * Goes through the real registration seam (ConfigboxModelCustomers::registerPlatformUser), so the
	 * account is created exactly as a storefront registration would create it, then sets the password
	 * explicitly — registration mints a random one, and the suite needs a known credential.
	 *
	 * Idempotent, and non-destructive on an account that already exists: the password is only set
	 * when the account is created here. That matters because slot 0 is the pre-existing automation
	 * customer, and a re-run must not silently rewrite the credential a human also uses.
	 *
	 * Params: email (required), password (required), first_name, last_name.
	 * Returns {userId, platformUserId, created}.
	 */
	public function ensureCustomer() {
		if (!$this->guard()) { return; }

		$email = trim((string) KRequest::getString('email', ''));
		$password = (string) KRequest::getString('password', '');
		$firstName = trim((string) KRequest::getString('first_name', 'E2E'));
		$lastName = trim((string) KRequest::getString('last_name', 'Worker'));

		if ($email === '' || $password === '') {
			$this->refuse(422, 'MISSING_PARAMETER', 'Both email and password are required.');
			return;
		}

		$existingId = ConfigboxUserHelper::getUserIdByEmail($email);

		if ($existingId) {
			$user = ConfigboxUserHelper::getUser($existingId, NULL, false);
			$this->sendJson(array(
				'success' => true,
				'created' => false,
				'userId' => (int) $existingId,
				'platformUserId' => (!empty($user->platform_user_id)) ? (int) $user->platform_user_id : 0,
			));
			return;
		}

		try {
			$db = KenedoPlatform::getDb();

			$userId = ConfigboxUserHelper::createNewUser();
			if (!$userId) {
				throw new Exception('Could not create a ConfigBox user row for "' . $email . '".');
			}

			// The registration seam reads these off the record, so they have to be there first. And the
			// account is a real one: a storefront registration stores it through ConfigboxModelCustomers,
			// whose prepareForStorage() clears is_temporary; this row is written directly, so it says so
			// itself. (Joomla's user-save hook happened to clear it; on Magento it stayed temporary until the
			// first sign-in, and lookups by address - "add a colleague" - did not find the account.)
			$db->setPreparedQuery(
				"UPDATE `#__configbox_users`
				 SET `billing_email` = :email, `billing_first_name` = :first, `billing_last_name` = :last, `is_temporary` = 0
				 WHERE `id` = :id",
				array('email' => $email, 'first' => $firstName, 'last' => $lastName, 'id' => (int) $userId));
			$db->query();

			ConfigboxUserHelper::resetUserCache($userId);

			/** @var ConfigboxModelCustomers $model */
			$model = KenedoModel::getModel('ConfigboxModelCustomers');
			$model->registerPlatformUser($userId);

			// Registration generated its own password; replace it with the one the suite will use.
			ConfigboxUserHelper::changeUserPassword($userId, $password);

			// A registered shop account, as if it had signed in once: without this it stays a guest's
			// record (is_temporary) until its first sign-in - colleague forms say "no shop account", MCP
			// treats its key as a guest's, and getUserIdByEmail() above would not find it again, so a
			// second call would create a duplicate.
			$db->setPreparedQuery("UPDATE `#__configbox_users` SET `is_temporary` = '0' WHERE `id` = :id", array('id' => (int) $userId));
			$db->query();
			ConfigboxUserHelper::resetUserCache($userId);

			$user = ConfigboxUserHelper::getUser($userId, NULL, false);

			$this->sendJson(array(
				'success' => true,
				'created' => true,
				'userId' => (int) $userId,
				'platformUserId' => (!empty($user->platform_user_id)) ? (int) $user->platform_user_id : 0,
			));
		}
		catch (Exception $e) {
			KLog::logException($e);
			$this->refuse(500, 'INTERNAL_ERROR', $e->getMessage());
		}
	}

	/**
	 * The store's inbox of a spec as an account: since 3.8.285 only accounts are told about approvals
	 * (ConfigboxApprovalRecipients::setLegacyList() drops an address of nobody), so the setters of the old
	 * notify lists make a shop account for each address that has none - the spec's inbox stays what it
	 * reads, and the list names that account.
	 *
	 * @param string $list Addresses, separated by commas or line breaks
	 * @return string The list as given
	 */
	protected function ensureNotifyAccounts($list) {

		foreach (ConfigboxCommerce2PartnerMail::parseAddresses((string) $list) as $email) {

			if (ConfigboxApprovalRecipients::findAccountIdByEmail($email)) {
				continue;
			}

			try {
				$userId = ConfigboxUserHelper::createNewUser();
				$db = KenedoPlatform::getDb();
				$db->setPreparedQuery("UPDATE `#__configbox_users` SET `billing_email` = :email, `billing_first_name` = 'E2E', `billing_last_name` = 'Store inbox', `is_temporary` = 0 WHERE `id` = :id",
					array('email' => $email, 'id' => (int) $userId));
				$db->query();
				ConfigboxUserHelper::resetUserCache($userId);
				KenedoModel::getModel('ConfigboxModelCustomers')->registerPlatformUser($userId);
				$db->setPreparedQuery("UPDATE `#__configbox_users` SET `is_temporary` = '0' WHERE `id` = :id", array('id' => (int) $userId));
				$db->query();
				ConfigboxUserHelper::resetUserCache($userId);
			}
			catch (Throwable $e) {
				KLog::log('Test automation: no account could be made for the notify address '.$email.': '.$e->getMessage(), 'error');
			}
		}

		ConfigboxApprovalRecipients::flushCache();

		return (string) $list;
	}

	/**
	 * Resolve (creating if needed) the cbx_party for a CMS user by e-mail, and return its id. Mirrors what
	 * the storefront does lazily on first use (ConfigboxCommerce2Party::resolveOrCreateCurrentParty), but for
	 * an arbitrary account rather than "the logged-in user", so a spec can learn the party id of the customer
	 * it will act as. Idempotent: a second call returns the same party.
	 *
	 * Param: email (required). Returns {partyId, platformUserId}.
	 */
	public function ensureParty() {
		if (!$this->guard()) { return; }

		$email = KRequest::getString('email', '');
		$platformUserId = $this->platformUserIdForEmail($email);
		if (!$platformUserId) {
			$this->refuse(404, 'NOT_FOUND', 'No CMS user with that e-mail.');
			return;
		}

		try {
			$partyId = $this->ensurePartyForPlatformUser($platformUserId, $email);
			$this->sendJson(array('success' => true, 'partyId' => $partyId, 'platformUserId' => $platformUserId));
		}
		catch (Exception $e) {
			KLog::logException($e);
			$this->refuse(500, 'INTERNAL_ERROR', $e->getMessage());
		}
	}

	/**
	 * Make the party for the given e-mail act as a sales AGENT by ensuring it owns at least one customer party
	 * (the Phase-1 isAgent() heuristic: owns >= 1 party). Reuses the real ConfigboxCommerce2Party seam so the
	 * customer is created exactly as the storefront's "add customer" affordance would. Idempotent: if the
	 * agent already owns a customer with the requested display name, that one is returned rather than a
	 * duplicate.
	 *
	 * Params: email (required, the account that becomes the agent),
	 *         customer_name (optional, default 'E2E Agent Customer'),
	 *         customer_email (optional). Returns {agentPartyId, customerPartyId}.
	 */
	public function makePartyAgent() {
		if (!$this->guard()) { return; }

		$email = KRequest::getString('email', '');
		$customerName = trim((string) KRequest::getString('customer_name', 'E2E Agent Customer'));
		$customerEmail = trim((string) KRequest::getString('customer_email', ''));

		$platformUserId = $this->platformUserIdForEmail($email);
		if (!$platformUserId) {
			$this->refuse(404, 'NOT_FOUND', 'No CMS user with that e-mail.');
			return;
		}

		try {
			$agentPartyId = $this->ensurePartyForPlatformUser($platformUserId, $email);

			// Reuse an existing owned customer with this display name (idempotent), else create one.
			$db = KenedoPlatform::getDb();
			$db->setQuery("SELECT `id` FROM `#__cbx_party`
				WHERE `owner_agent_party_id` = ".(int) $agentPartyId."
				  AND `display_name` = '".$db->getEscaped($customerName)."' LIMIT 1");
			$customerPartyId = (int) $db->loadResult();

			if (!$customerPartyId) {
				$customerPartyId = ConfigboxCommerce2Party::createCustomerForAgent(
					$agentPartyId, $customerName, ($customerEmail !== '' ? $customerEmail : null), false);
			}

			$this->sendJson(array('success' => true, 'agentPartyId' => $agentPartyId, 'customerPartyId' => (int) $customerPartyId));
		}
		catch (Exception $e) {
			KLog::logException($e);
			$this->refuse(500, 'INTERNAL_ERROR', $e->getMessage());
		}
	}

	/**
	 * Ensure the party for the given e-mail has at least one saved address, creating a demo one if not (so a
	 * checkout spec has a selectable saved address). Idempotent. Returns the address id + party id.
	 *
	 * Param: email (required); country (optional, US or AT): without it, any address the party has is
	 * reused, else a US one is made; with it, the party's address in that country is reused, else one is
	 * made there (AT: Vienna) - so a spec can pick the buyer's country, which decides the order's VAT.
	 * Returns {addressId, partyId}.
	 */
	public function createAddressForParty() {
		if (!$this->guard()) { return; }

		$email = KRequest::getString('email', '');
		$platformUserId = $this->platformUserIdForEmail($email);
		if (!$platformUserId) {
			$this->refuse(404, 'NOT_FOUND', 'No CMS user with that e-mail.');
			return;
		}

		try {
			$partyId = $this->ensurePartyForPlatformUser($platformUserId, $email);

			// Reuse an existing address if the party already has one (in that country, if one is asked for)
			$country = strtoupper(KRequest::getString('country', ''));
			$db = KenedoPlatform::getDb();
			$db->setPreparedQuery("SELECT `id` FROM `#__cbx_address` WHERE `party_id` = :party AND (:country = '' OR `country_code` = :country2) ORDER BY `id` LIMIT 1",
				array('party' => (int) $partyId, 'country' => $country, 'country2' => $country));
			$addressId = (int) $db->loadResult();

			if (!$addressId) {
				if ($country === 'AT') {
					$addressId = $this->createDemoAddress($partyId, 'Home', 'Test Customer', '', 'Ringstrasse 1', 'Wien', '1010', 'AT', '');
				}
				else {
					$addressId = $this->createDemoAddress($partyId, 'Home', 'Test Customer', '', '12 Maple Street', 'Springfield', '11223', 'US', 'IL');
				}
			}

			$this->sendJson(array('success' => true, 'addressId' => (int) $addressId, 'partyId' => (int) $partyId));
		}
		catch (Exception $e) {
			KLog::logException($e);
			$this->refuse(500, 'INTERNAL_ERROR', $e->getMessage());
		}
	}

	/**
	 * Enable (create or update) a Commerce 2 payment provider row so the checkout offers it. Idempotent by
	 * provider_key. Optional settings JSON is stored as-is (e.g. bank details, Stripe keys).
	 *
	 * Params: provider_key (required), test_mode (0/1, default 1), settings (JSON string, optional),
	 *         title (optional). Returns {providerId, providerKey}.
	 */
	public function enablePaymentProvider() {
		if (!$this->guard()) { return; }

		$providerKey = Commerce2PaymentProviderRegistry::sanitizeKey(KRequest::getString('provider_key', ''));
		if ($providerKey === '' || !Commerce2PaymentProviderRegistry::getProvider($providerKey)) {
			$this->refuse(400, 'UNKNOWN_PROVIDER', 'No payment provider with that provider_key.');
			return;
		}

		$testMode = (KRequest::getInt('test_mode', 1) === 1) ? 1 : 0;
		$settings = KRequest::getString('settings', '');
		$title = KRequest::getString('title', '');

		try {
			$model = KenedoModel::getModel('ConfigboxModelPaymentProvider');

			$db = KenedoPlatform::getDb();
			$db->setQuery("SELECT `id` FROM `#__cbx_payment_provider` WHERE `provider_key` = '".$db->getEscaped($providerKey)."' ORDER BY `id` LIMIT 1");
			$id = (int) $db->loadResult();

			$data = new stdClass();
			foreach ($model->getProperties() as $name => $prop) {
				if ($prop->getPropertyDefinition('storeExternally')) { continue; }
				$data->$name = $prop->getPropertyDefinition('default');
			}
			$data->id = $id;
			$data->provider_key = $providerKey;
			$data->published = 1;
			$data->test_mode = $testMode;
			$data->title = ($title !== '') ? $title : null; // model fills the provider title if null
			$data->settings = ($settings !== '') ? $settings : null;

			$model->prepareForStorage($data);

			try {
				$model->store($data);
			}
			catch (KenedoException $e) {
				$this->refuse(500, 'INTERNAL_ERROR', $e->getMessage());
				return;
			}

			$this->sendJson(array('success' => true, 'providerId' => (int) $data->id, 'providerKey' => $providerKey));
		}
		catch (Exception $e) {
			KLog::logException($e);
			$this->refuse(500, 'INTERNAL_ERROR', $e->getMessage());
		}
	}

	/**
	 * The most recent payment-ledger row for an order (by the acting party's e-mail scope, via the latest
	 * order). Used to assert a payment's status/txn after a checkout or a simulated webhook.
	 *
	 * Params: email (required). Returns {payment} or success=false.
	 */
	public function getLatestPayment() {
		if (!$this->guard()) { return; }

		$partyId = $this->partyIdForEmail(KRequest::getString('email', ''));
		if (!$partyId) {
			// A presence read: no party means no payments, which is an answer.
			$this->sendJson(array('payment' => null));
			return;
		}

		$db = KenedoPlatform::getDb();
		$db->setQuery("SELECT p.`id`, p.`order_id`, p.`provider_key`, p.`status`, p.`amount`, p.`currency`, p.`transaction_id`
			FROM `#__cbx_payment` p
			INNER JOIN `#__cbx_order` o ON o.`id` = p.`order_id`
			WHERE o.`author_party_id` = ".(int) $partyId." OR o.`customer_party_id` = ".(int) $partyId."
			ORDER BY p.`id` DESC LIMIT 1");
		$payment = $db->loadAssoc();

		$this->sendJson(array('success' => (bool) $payment, 'payment' => $payment ?: null));
	}

	/**
	 * Simulate a provider webhook against an order: build a paid|pending|failed outcome and run it through the
	 * REAL Commerce2PaymentService::applyOutcome (the same money-truth path a live webhook uses), so a spec can
	 * assert the order flips to paid, and that a REPLAY (same txn) is a no-op. Amount defaults to the order's
	 * gross so the amount-check passes; pass a wrong amount to assert rejection.
	 *
	 * Params: order_id (required), status (paid|pending|failed, default paid), transaction_id (optional),
	 *         amount (optional override), currency (optional override). Returns {applied, paid} state.
	 */
	public function simulatePaymentWebhook() {
		if (!$this->guard()) { return; }

		$orderId = KRequest::getInt('order_id');
		$db = KenedoPlatform::getDb();
		$db->setQuery("SELECT * FROM `#__cbx_order` WHERE `id` = ".(int) $orderId);
		$order = $db->loadObject();
		if (!$order) {
			$this->refuse(404, 'NOT_FOUND', 'No such order.');
			return;
		}

		$status = KRequest::getString('status', 'paid');
		$txn = KRequest::getString('transaction_id', 'e2e-txn-'.(int) $orderId);
		$amount = KRequest::getString('amount', '') !== '' ? (float) KRequest::getString('amount') : (float) $order->total_gross;
		$currency = KRequest::getString('currency', '') !== '' ? KRequest::getString('currency') : (string) $order->currency;
		$providerKey = $order->payment_provider_key ? $order->payment_provider_key : 'invoice';

		if ($status === 'paid') {
			$outcome = Commerce2PaymentOutcome::paid($txn, $amount, $currency, array('e2e' => true));
		}
		elseif ($status === 'failed') {
			$outcome = Commerce2PaymentOutcome::failed('e2e simulated failure');
		}
		else {
			$outcome = Commerce2PaymentOutcome::pending($txn, 'e2e simulated pending');
		}

		$applied = Commerce2PaymentService::applyOutcome((int) $orderId, $outcome, $providerKey);

		// Read the order's paid state back.
		$db->setQuery("SELECT `paid`, `status`, `payment_transaction_id` FROM `#__cbx_order` WHERE `id` = ".(int) $orderId);
		$after = $db->loadAssoc();

		$this->sendJson(array(
			'success' => true,
			'applied' => (bool) $applied,
			'paid' => isset($after['paid']) ? (int) $after['paid'] : 0,
			'orderStatus' => isset($after['status']) ? $after['status'] : null,
			'transactionId' => isset($after['payment_transaction_id']) ? $after['payment_transaction_id'] : null,
		));
	}

	/**
	 * Read the most recent Commerce 2 quote back for assertions. Scoped to a party (by e-mail) as either its
	 * author or its customer, so a spec asserts the quote it just raised (and never sees another party's).
	 * Returns a safe subset of the frozen document plus its line count.
	 *
	 * Param: email (required — the acting party). Returns {quote} or success=false when none exists.
	 */
	public function getLatestCommerce2Quote() {
		if (!$this->guard()) { return; }

		$partyId = $this->partyIdForEmail(KRequest::getString('email', ''));
		if (!$partyId) {
			// A presence read: no party means no quotes, which is an answer.
			$this->sendJson(array('quote' => null));
			return;
		}

		$db = KenedoPlatform::getDb();
		$db->setQuery("SELECT `id`, `quote_number`, `status`, `author_party_id`, `customer_party_id`,
				`total_net`, `total_tax`, `total_gross`, `currency`, `valid_until`, `converted_order_id`, `source`
			FROM `#__cbx_quote`
			WHERE `author_party_id` = ".(int) $partyId." OR `customer_party_id` = ".(int) $partyId."
			ORDER BY `id` DESC LIMIT 1");
		$quote = $db->loadAssoc();

		if ($quote) {
			$db->setQuery("SELECT COUNT(*) FROM `#__cbx_quote_line` WHERE `quote_id` = ".(int) $quote['id']);
			$quote['line_count'] = (int) $db->loadResult();
		}

		$this->sendJson(array('success' => (bool) $quote, 'quote' => $quote ?: null));
	}

	/**
	 * Read the most recent Commerce 2 order back for assertions (mirror of getLatestCommerce2Quote). Used to
	 * assert both the direct checkout-order path and the accept→convert result (origin_quote_id links the two).
	 *
	 * Param: email (required — the acting party). Returns {order} or success=false when none exists.
	 */
	public function getLatestCommerce2Order() {
		if (!$this->guard()) { return; }

		$partyId = $this->partyIdForEmail(KRequest::getString('email', ''));
		if (!$partyId) {
			// A presence read: no party means no orders, which is an answer.
			$this->sendJson(array('order' => null));
			return;
		}

		$db = KenedoPlatform::getDb();
		$db->setQuery("SELECT `id`, `order_number`, `status`, `author_party_id`, `customer_party_id`,
				`total_net`, `total_tax`, `total_gross`, `currency`, `paid`, `origin_quote_id`, `source`
			FROM `#__cbx_order`
			WHERE `author_party_id` = ".(int) $partyId." OR `customer_party_id` = ".(int) $partyId."
			ORDER BY `id` DESC LIMIT 1");
		$order = $db->loadAssoc();

		if ($order) {
			$db->setQuery("SELECT COUNT(*) FROM `#__cbx_order_line` WHERE `order_id` = ".(int) $order['id']);
			$order['line_count'] = (int) $db->loadResult();
		}

		$this->sendJson(array('success' => (bool) $order, 'order' => $order ?: null));
	}

	/**
	 * Wipe ALL Commerce 2 data so a spec starts from a clean slate: every cbx_ document/party/address row, the
	 * two additive bookkeeping columns on the legacy carts, and the document-number counters in the sysvar KV
	 * (so numbering restarts predictably). Deliberately restores the mode flag it finds unless asked to keep
	 * it — a spec that enabled the subsystem resets to 'off' in teardown by passing keep_mode=0 (the default).
	 *
	 * Child rows are FK ON DELETE CASCADE, so deleting the document / party parents clears their trees. The
	 * delete order respects the cross-references (documents before parties; addresses before parties).
	 *
	 * Param: keep_mode (0/1, default 0). Returns the row counts cleared.
	 */
	public function resetCommerce2() {
		if (!$this->guard()) { return; }

		$keepMode = (KRequest::getInt('keep_mode', 0) === 1);
		$db = KenedoPlatform::getDb();

		$cleared = array();

		// Documents first (their lines/configs/tax rows cascade). Then addresses, then parties.
		foreach (array('#__cbx_payment', '#__cbx_order', '#__cbx_quote', '#__cbx_address', '#__cbx_party_relationship', '#__cbx_party', '#__cbx_payment_provider') as $table) {
			try {
				$db->setQuery("DELETE FROM `".$table."`");
				$db->query();
				$cleared[$table] = (int) $db->getAffectedRows();
			}
			catch (Exception $e) {
				// A table may not exist on an older schema — never let that abort the reset.
				$cleared[$table] = null;
			}
		}

		// Clear the additive cart-binding columns on the legacy carts (they are not cbx_ rows).
		try {
			$db->setQuery("UPDATE `#__configbox_carts` SET `cbx_author_party_id` = NULL, `cbx_customer_party_id` = NULL
				WHERE `cbx_author_party_id` IS NOT NULL OR `cbx_customer_party_id` IS NOT NULL");
			$db->query();
			$cleared['cart_bindings'] = (int) $db->getAffectedRows();
		}
		catch (Exception $e) {
			$cleared['cart_bindings'] = null;
		}

		// Reset the document-number counters (leave the 'mode'/'switched_at' rows unless clearing the mode).
		try {
			$db->setQuery("DELETE FROM `#__cbx_commerce2_sysvar` WHERE `k` LIKE 'number_seq_%'");
			$db->query();
			// What the partner application asks for, and whether territories are on, are settings a
			// spec changes for its own scenario. Back to the defaults - a VAT ID left "required" by one
			// spec is what the next person to open the form would be asked for.
			$db->setQuery("DELETE FROM `#__cbx_commerce2_sysvar` WHERE `k` IN ('partner_application_fields', 'partner_territories_enabled', 'partners_enabled', 'customers_enabled')");
			$db->query();
			ConfigboxCommerce2Settings::flushCache();
		}
		catch (Exception $e) { /* sysvar table may be absent on an older schema */ }

		if (!$keepMode) {
			ConfigboxCommerce2Settings::setMode('off');
			// setMode('off') doesn't touch switched_at; drop any stale go-live stamp so the state is pristine.
			try {
				$db->setQuery("DELETE FROM `#__cbx_commerce2_sysvar` WHERE `k` = 'switched_at'");
				$db->query();
			}
			catch (Exception $e) { /* ignore */ }
		}

		ConfigboxCommerce2Settings::flushCache();

		$this->sendJson(array('success' => true, 'cleared' => $cleared, 'mode' => ConfigboxCommerce2Settings::getMode()));
	}

	/**
	 * The Commerce 2 tables a spec's rows land in, children before their parents - the order
	 * restoreCommerce2Snapshot() deletes in (most children also go with their parent by FK cascade;
	 * naming them keeps a row whose parent is older than the snapshot from staying behind).
	 */
	const COMMERCE2_SNAPSHOT_TABLES = array(
		'#__cbx_payment', '#__cbx_order_line_bom', '#__cbx_order_line_config', '#__cbx_order_line', '#__cbx_order_tax_rate',
		'#__cbx_quote_line_config', '#__cbx_quote_line', '#__cbx_quote_tax_rate', '#__cbx_order', '#__cbx_quote',
		'#__cbx_agent_request', '#__cbx_agent_connection', '#__cbx_invitation', '#__cbx_idempotency_keys',
		'#__cbx_punchout_session', '#__cbx_punchout_account', '#__cbx_product_group_rate',
		'#__cbx_sales_partner_product', '#__cbx_sales_partner_territory', '#__cbx_company_user', '#__cbx_company',
		'#__cbx_party_relationship', '#__cbx_address', '#__cbx_party', '#__cbx_payment_provider',
		'#__cbx_regional_sales_manager',
	);

	/**
	 * What Commerce 2 holds right now, so a spec can put it back afterwards - restoreCommerce2Snapshot().
	 * The highest id of every Commerce 2 table, and every Commerce 2 setting (the mode among them).
	 *
	 * The alternative a spec used to have was resetCommerce2(): wipe everything and switch Commerce off.
	 * On a shared site that took the demo data and the shared accounts' companies with it and left the
	 * store with Commerce off. A snapshot cleans up only what the spec made.
	 *
	 * Returns {snapshot: {ids: {table: maxId}, settings: {key: value}}} - pass `snapshot` back as JSON.
	 */
	public function getCommerce2Snapshot() {
		if (!$this->guard()) { return; }

		$db = KenedoPlatform::getDb();
		$ids = array();

		foreach (self::COMMERCE2_SNAPSHOT_TABLES as $table) {
			try {
				$db->setQuery("SELECT IFNULL(MAX(`id`), 0) FROM `".$table."`");
				$ids[$table] = (int) $db->loadResult();
			}
			catch (Exception $e) {
				// A table an older schema does not have yet: nothing in it to clean up.
			}
		}

		$db->setQuery("SELECT `k`, `v` FROM `#__cbx_commerce2_sysvar`");
		$settings = array();
		foreach ((array) $db->loadAssocList() as $row) {
			$settings[$row['k']] = $row['v'];
		}

		$this->sendJson(array('success' => true, 'snapshot' => array('ids' => $ids, 'settings' => $settings)));
	}

	/**
	 * Puts Commerce 2 back the way getCommerce2Snapshot() found it, as far as a spec changes it:
	 *
	 *  - every row newer than the snapshot goes (a spec's documents, parties, companies, addresses,
	 *    payment methods, managers...); older rows - the demo data, the shared accounts - stay;
	 *  - the settings are what they were: the mode, the sales partner switches, what the application
	 *    asks for - a key the spec added goes, a key it changed or removed comes back. The document
	 *    number counters (number_seq_*) are left alone: numbers already handed out stay used;
	 *  - carts that pointed at a removed party lose the pointer.
	 *
	 * Rows older than the snapshot that the spec CHANGED are not put back - a spec that changes demo
	 * data puts it back itself.
	 *
	 * Param: snapshot (JSON, as getCommerce2Snapshot() returned it). Returns the row counts removed and
	 * the resulting mode.
	 */
	public function restoreCommerce2Snapshot() {
		if (!$this->guard()) { return; }

		$snapshot = json_decode((string) KRequest::getVar('snapshot', '', 'METHOD'), true);

		if (!is_array($snapshot) || !isset($snapshot['ids'], $snapshot['settings']) || !is_array($snapshot['ids']) || !is_array($snapshot['settings'])) {
			$this->refuse(400, 'INVALID_SNAPSHOT', 'snapshot must be the JSON getCommerce2Snapshot returned.');
			return;
		}

		$db = KenedoPlatform::getDb();
		$removed = array();

		// Carts first: they point at parties without a foreign key.
		if (isset($snapshot['ids']['#__cbx_party'])) {
			$maxParty = (int) $snapshot['ids']['#__cbx_party'];
			$db->setQuery("UPDATE `#__configbox_carts` SET `cbx_author_party_id` = NULL WHERE `cbx_author_party_id` > ".$maxParty);
			$db->query();
			$db->setQuery("UPDATE `#__configbox_carts` SET `cbx_customer_party_id` = NULL WHERE `cbx_customer_party_id` > ".$maxParty);
			$db->query();
		}

		foreach (self::COMMERCE2_SNAPSHOT_TABLES as $table) {
			if (!isset($snapshot['ids'][$table])) {
				continue;
			}
			try {
				$db->setQuery("DELETE FROM `".$table."` WHERE `id` > ".(int) $snapshot['ids'][$table]);
				$db->query();
				$removed[$table] = (int) $db->getAffectedRows();
			}
			catch (Exception $e) {
				$removed[$table] = null;
			}
		}

		$db->setQuery("SELECT `k` FROM `#__cbx_commerce2_sysvar`");
		$keysNow = (array) $db->loadResultList();

		foreach ($keysNow as $key) {
			if (strpos($key, 'number_seq_') === 0 || array_key_exists($key, $snapshot['settings'])) {
				continue;
			}
			$db->setPreparedQuery("DELETE FROM `#__cbx_commerce2_sysvar` WHERE `k` = :k", array('k' => $key));
			$db->query();
		}

		foreach ($snapshot['settings'] as $key => $value) {
			if (strpos($key, 'number_seq_') === 0) {
				continue;
			}
			$db->setPreparedQuery("REPLACE INTO `#__cbx_commerce2_sysvar` (`k`, `v`) VALUES (:k, :v)", array('k' => (string) $key, 'v' => $value));
			$db->query();
		}

		ConfigboxCommerce2Settings::flushCache();

		$this->sendJson(array('success' => true, 'removed' => $removed, 'mode' => ConfigboxCommerce2Settings::getMode()));
	}

	/**
	 * Populate Commerce 2 with a coherent, browsable demo dataset for manual testing, and switch the
	 * subsystem on. Builds a small cast and a spread of documents across statuses so every backend list and
	 * storefront screen has something real to show:
	 *
	 *   - the test customer's own party (linked to their CMS login, so logging in as the customer sees "their"
	 *     documents on the storefront), given two addresses;
	 *   - an AGENT party that owns two customer parties ("Northwind Traders", an org, and "Jane Contractor", a
	 *     person), each with an address;
	 *   - several QUOTES (draft / sent / accepted / expired) and ORDERS (pending / confirmed / completed), a
	 *     mix of self-documents (author == customer) and agent-raised documents (author = agent, customer =
	 *     owned party), each frozen from a real cart of the test product through the real freeze engine.
	 *
	 * Idempotent by wipe-and-rebuild: it clears existing Commerce 2 data first (like resetCommerce2 but keeps
	 * the mode), so calling it again gives the same fresh dataset. Sets the mode to the requested lifecycle
	 * (default 'eval'). Returns a summary the caller can eyeball.
	 *
	 * Params: mode (eval|live, default eval), quantity per demo cart (default 1). Requires the test product
	 * (25) to be buyable — it is (base price 100, no required selections).
	 */
	public function seedCommerce2Demo() {
		if (!$this->guard()) { return; }

		$mode = KRequest::getString('mode', 'eval');
		if ($mode !== 'eval' && $mode !== 'live') {
			$mode = 'eval';
		}

		try {
			// 1. Fresh slate (keep the mode; we set it explicitly below).
			$this->wipeCommerce2Data();

			// 2. The cast.
			//    a) The test customer's own party (linked to their CMS user, so the storefront shows these as
			//       "their" documents when they log in).
			$custEmail = 'test-automation-customer@rovexo.com';
			$custPlatformUserId = $this->platformUserIdForEmail($custEmail);
			$customerPartyId = $custPlatformUserId
				? $this->ensurePartyForPlatformUser($custPlatformUserId, $custEmail)
				: $this->createDemoParty('person', 'Test Customer', 'customer@example.test');

			//    b) A sales agent + two customers it owns.
			$agentPartyId = $this->createDemoParty('person', 'Alex Agent', 'alex.agent@example.test');
			$orgCustomerId = ConfigboxCommerce2Party::createCustomerForAgent($agentPartyId, 'Northwind Traders', 'orders@northwind.test', false);
			$this->setPartyKind($orgCustomerId, 'organization');
			$personCustomerId = ConfigboxCommerce2Party::createCustomerForAgent($agentPartyId, 'Jane Contractor', 'jane@contractor.test', false);

			// 3. Addresses (frozen into the documents by id, and shown in the address book).
			$custBilling  = $this->createDemoAddress($customerPartyId, 'Home', 'Test Customer', '', '12 Maple Street', 'Springfield', '11223', 'US', 'IL');
			$custShipping = $this->createDemoAddress($customerPartyId, 'Work', 'Test Customer', 'Acme Inc', '400 Industrial Way', 'Springfield', '11224', 'US', 'IL');
			$orgAddress   = $this->createDemoAddress($orgCustomerId, 'HQ', 'Receiving Dept', 'Northwind Traders', '1 Trade Plaza', 'Seattle', '98101', 'US', 'WA');
			$janeAddress  = $this->createDemoAddress($personCustomerId, 'Site', 'Jane Contractor', '', '88 Builder Rd', 'Portland', '97201', 'US', 'OR');

			// Default addresses on the parties (so the picker/preselect has something).
			$this->setPartyDefaultAddresses($customerPartyId, $custBilling, $custShipping);
			$this->setPartyDefaultAddresses($orgCustomerId, $orgAddress, $orgAddress);
			$this->setPartyDefaultAddresses($personCustomerId, $janeAddress, $janeAddress);

			// 4. Documents. Each is frozen from a real cart of the test product through the real engine, then
			//    nudged to the target status/paid/valid_until so the lists show a realistic spread. author ==
			//    customer is a self-document; author != customer is an agent-raised one.
			$qty = max(1, KRequest::getInt('quantity', 1));
			$docs = array();

			// The customer's own quotes + orders (what they see logged in on the storefront).
			$docs[] = $this->freezeDemoDoc('quote', $customerPartyId, $customerPartyId, $custBilling, $custShipping, $qty, array('status' => 'draft'));
			$docs[] = $this->freezeDemoDoc('quote', $customerPartyId, $customerPartyId, $custBilling, $custShipping, $qty, array('status' => 'sent'));
			$docs[] = $this->freezeDemoDoc('order', $customerPartyId, $customerPartyId, $custBilling, $custShipping, $qty, array('status' => 'pending'));
			$docs[] = $this->freezeDemoDoc('order', $customerPartyId, $customerPartyId, $custBilling, $custShipping, $qty, array('status' => 'completed', 'paid' => 1));

			// Agent-raised documents FOR the owned customers.
			$docs[] = $this->freezeDemoDoc('quote', $agentPartyId, $orgCustomerId, $orgAddress, $orgAddress, $qty * 3, array('status' => 'sent'));
			$docs[] = $this->freezeDemoDoc('quote', $agentPartyId, $orgCustomerId, $orgAddress, $orgAddress, $qty, array('status' => 'accepted'));
			$docs[] = $this->freezeDemoDoc('quote', $agentPartyId, $personCustomerId, $janeAddress, $janeAddress, $qty * 2, array('status' => 'expired', 'valid_until' => KenedoTimeHelper::getFormattedOnly('-5 days', 'Y-m-d')));
			$docs[] = $this->freezeDemoDoc('order', $agentPartyId, $orgCustomerId, $orgAddress, $orgAddress, $qty * 3, array('status' => 'confirmed'));

			// 5. Switch the subsystem on.
			ConfigboxCommerce2Settings::setMode($mode);
			ConfigboxCommerce2Settings::flushCache();

			$quoteCount = 0; $orderCount = 0;
			foreach ($docs as $d) { if ($d['type'] === 'quote') { $quoteCount++; } else { $orderCount++; } }

			$this->sendJson(array(
				'success'   => true,
				'mode'      => ConfigboxCommerce2Settings::getMode(),
				'parties'   => array(
					'customer'      => (int) $customerPartyId,
					'agent'         => (int) $agentPartyId,
					'orgCustomer'   => (int) $orgCustomerId,
					'personCustomer'=> (int) $personCustomerId,
				),
				'addresses' => 4,
				'quotes'    => $quoteCount,
				'orders'    => $orderCount,
				'documents' => $docs,
				'loginHint' => 'Log in as '.$custEmail.' on the storefront to see this party\'s quotes/orders.',
			));
		}
		catch (Exception $e) {
			KLog::logException($e);
			$this->refuse(500, 'INTERNAL_ERROR', $e->getMessage());
		}
	}

	// --- Commerce 2 demo-seed helpers -----------------------------------------------------------

	/**
	 * Decide a person's request for a sales partner account, as the store's admin would on the Sales
	 * partners screen - through the same ConfigboxCommerce2Partner::decideEmployee().
	 *
	 * Params: email (the person's CMS account), status (approved|rejected|suspended), note,
	 * partner_id (approve for this company; left out, a company is added from what the person said -
	 * or, when they already work for one, that one is used), company_name (the name of an added
	 * company), partner_code, may_place_orders (0|1), pricing_mode (inherit|auto|on_request),
	 * customer_disclosure, commission_percent, overage_percent - the last six are written to the
	 * company. `suspended` pauses the person's company.
	 * Returns {partnerId, employeeId, status, employeeStatus, welcomeSentAt, mails}.
	 */
	public function decideCommerce2Partner() {
		if (!$this->guard()) { return; }

		$partyId = $this->partyIdForEmail(KRequest::getString('email', ''));
		$employee = $partyId ? ConfigboxCommerce2Partner::getEmployee($partyId) : null;
		$partner = $partyId ? ConfigboxCommerce2Partner::getPartnerForParty($partyId) : null;

		if (!$employee && !$partner) {
			$this->refuse(404, 'NO_PARTNER', 'That account has not asked for a sales partner account.');
			return;
		}

		$status = KRequest::getString('status', 'approved');

		try {

			if ($status === ConfigboxCommerce2Partner::STATUS_REJECTED) {

				$employee = ConfigboxCommerce2Partner::decideEmployee((int) $employee->id, $status, KRequest::getString('note', ''), 0);

				$this->sendJson(array(
					'success'        => true,
					'partnerId'      => 0,
					'employeeId'     => (int) $employee->id,
					'status'         => (string) $employee->status,
					'employeeStatus' => (string) $employee->status,
					'welcomeSentAt'  => null,
					'mails'          => ConfigboxCommerce2PartnerMail::$dispatched,
				));
				return;
			}

			// Which company: the one named, the one they already work for, or one added now.
			if (KRequest::getInt('partner_id')) {
				$partner = ConfigboxCommerce2Partner::getPartner(KRequest::getInt('partner_id'));
			}

			if (!$partner) {
				$partner = ConfigboxCommerce2Partner::createPartnerForEmployee((int) $employee->id, KRequest::getString('company_name', ''));
			}

			$db = KenedoPlatform::getDb();
			$sets = array();

			if (KRequest::getString('may_place_orders', '') !== '') {
				$sets[] = "`may_place_orders` = ".(KRequest::getInt('may_place_orders') ? 1 : 0);
			}

			$pricingMode = KRequest::getString('pricing_mode', '');
			if ($pricingMode !== '' && ConfigboxCommerceEnums::isValid('salesPartnerPricingMode', $pricingMode)) {
				$sets[] = "`pricing_mode` = '".$db->getEscaped($pricingMode)."'";
			}

			$disclosure = KRequest::getString('customer_disclosure', '');
			if ($disclosure !== '' && ConfigboxCommerceEnums::isValid('salesPartnerCustomerDisclosure', $disclosure)) {
				$sets[] = "`customer_disclosure` = '".$db->getEscaped($disclosure)."'";
			}

			// '' leaves a percentage alone, 'null' clears it (= the store's), a number sets it.
			foreach (array('commission_percent', 'overage_percent') as $column) {
				$raw = KRequest::getString($column, '');
				$switch = ($column === 'commission_percent') ? 'override_commission' : 'override_overage';
				if ($raw === 'null') {
					$sets[] = "`".$column."` = NULL";
					$sets[] = "`".$switch."` = 0";
				}
				elseif ($raw !== '' && is_numeric($raw)) {
					$sets[] = "`".$column."` = ".Commerce2CommissionService::percent($raw);
					$sets[] = "`".$switch."` = 1";
				}
			}

			if (KRequest::getString('partner_code', '') !== '') {
				$sets[] = "`partner_code` = '".$db->getEscaped(KRequest::getString('partner_code', ''))."'";
			}

			if ($sets) {
				$db->setQuery("UPDATE `#__cbx_company` SET ".implode(', ', $sets)." WHERE `id` = ".(int) $partner->id);
				$db->query();
				ConfigboxCommerce2Partner::flushCache();
			}

			// The person first (while their company is active, so the welcome goes out), then the company.
			if ($employee && ($employee->status !== ConfigboxCommerce2Partner::STATUS_APPROVED || (int) $employee->company_id !== (int) $partner->id)) {
				$employee = ConfigboxCommerce2Partner::decideEmployee((int) $employee->id, ConfigboxCommerce2Partner::STATUS_APPROVED, KRequest::getString('note', ''), 0, (int) $partner->id);
			}

			$companyStatus = ($status === ConfigboxCommerce2Partner::STATUS_SUSPENDED) ? ConfigboxCommerce2Partner::STATUS_SUSPENDED : ConfigboxCommerce2Partner::STATUS_APPROVED;
			$row = ConfigboxCommerce2Partner::getPartner((int) $partner->id);

			if ($row->status !== $companyStatus) {
				$row = ConfigboxCommerce2Partner::setStatus((int) $partner->id, $companyStatus, KRequest::getString('note', ''), 0);
			}

			$employee = ConfigboxCommerce2Partner::getEmployee($partyId);

			$this->sendJson(array(
				'success'        => true,
				'partnerId'      => (int) $row->id,
				'employeeId'     => $employee ? (int) $employee->id : 0,
				'status'         => (string) $row->status,
				'employeeStatus' => $employee ? (string) $employee->status : '',
				'welcomeSentAt'  => $employee ? $employee->welcome_sent_at : null,
				// Every e-mail this decision sent (or tried to): to, subject, body, sent.
				'mails'          => ConfigboxCommerce2PartnerMail::$dispatched,
			));
		}
		catch (Exception $e) {
			$this->refuse(422, 'DECISION_REFUSED', $e->getMessage());
		}
	}

	/**
	 * Release the prices of a requested quote, as the store's admin would on the quote screen - through
	 * the same Commerce2QuoteService::release().
	 *
	 * Params: quote_id, unit_prices (JSON object lineId => net unit price, optional), valid_until (optional).
	 * Returns {quote} - the STORE's projection (prices included).
	 */
	public function releaseCommerce2Quote() {
		if (!$this->guard()) { return; }

		$quoteId = KRequest::getInt('quote_id');
		$prices = json_decode((string) KRequest::getVar('unit_prices', ''), true);

		try {
			Commerce2QuoteService::release($quoteId, is_array($prices) ? $prices : array(), KRequest::getString('valid_until', '') ?: null, 0, 'testautomation');
			$this->sendJson(array('success' => true, 'quote' => Commerce2QuoteService::projectQuote($quoteId, false)));
		}
		catch (Exception $e) {
			$this->refuse(422, 'RELEASE_REFUSED', $e->getMessage());
		}
	}

	/**
	 * The HTML a quote's PDF is rendered from, and which layout was chosen for it - as the BUYER gets it
	 * (so a quote without released prices carries none).
	 *
	 * Param: quote_id (or order_id: the order confirmation); with_pdf=1 adds the PDF, base64-encoded.
	 * Returns {layout, html, pdfBytes[, pdf]}.
	 */
	/**
	 * A quote as one reader sees it (ConfigboxLinePrices, 3.8.205): the projection for a party
	 * (Commerce2QuoteService::projectQuoteForParty), the buyer's and the store's document HTML, the
	 * partner's customer copy, and the store's figures (ConfigboxLinePrices::figures).
	 *
	 * Request: quote_id, party_id (0: none)
	 * Response: {viewer, projection, buyerHtml, storeHtml, customerHtml, figures}
	 */
	public function getQuoteLinePriceViews() {
		if (!$this->guard()) { return; }

		$quoteId = KRequest::getInt('quote_id');
		$partyId = KRequest::getInt('party_id');
		$row = ConfigboxQuotePricing::getQuoteRow($quoteId);

		if (!$row) {
			$this->refuse(404, 'NOT_FOUND', 'There is no quote with ID '.$quoteId.'.');
			return;
		}

		// order_id: the order made from it, as the storefront's getOrder() answers that party.
		$orderId = KRequest::getInt('order_id');
		$orderProjection = null;
		if ($orderId) {
			$db = KenedoPlatform::getDb();
			$db->setPreparedQuery("SELECT * FROM `#__cbx_order` WHERE `id` = :id", array('id' => $orderId));
			$orderRow = $db->loadObject();
			$orderProjection = ConfigboxStorefrontCommerceHelper::projectOrder($orderId);
			if ($orderRow && $partyId && ConfigboxLinePrices::viewerOf($orderRow, $partyId) === ConfigboxLinePrices::VIEWER_PARTNER_CUSTOMER) {
				$orderProjection = ConfigboxLinePrices::atCustomerPrices($orderProjection, 'order');
			}
		}

		$this->sendJson(array(
			'orderProjection' => $orderProjection,
			'viewer'       => ConfigboxLinePrices::viewerOf($row, $partyId ? $partyId : null),
			'projection'   => $partyId ? Commerce2QuoteService::projectQuoteForParty($quoteId, $partyId) : Commerce2QuoteService::projectQuote($quoteId, false),
			'buyerHtml'    => Commerce2QuoteDocument::getHtml($quoteId, true),
			'storeHtml'    => Commerce2QuoteDocument::getHtml($quoteId, false),
			'customerHtml' => Commerce2QuoteDocument::getHtml($quoteId, true, 'customer'),
			'figures'      => ConfigboxLinePrices::figures($quoteId),
		));
	}

	public function getCommerce2QuoteDocument() {
		if (!$this->guard()) { return; }

		$quoteId = KRequest::getInt('quote_id');
		$withPdf = (KRequest::getInt('with_pdf', 0) === 1);

		// order_id instead: the order confirmation.
		if (KRequest::getInt('order_id') > 0) {
			try {
				$answer = array('layout' => 'order', 'html' => Commerce2QuoteDocument::getOrderHtml(KRequest::getInt('order_id')), 'pdfBytes' => 0);
				if ($withPdf) {
					$pdf = Commerce2QuoteDocument::getOrderPdf(KRequest::getInt('order_id'));
					$answer['pdfBytes'] = strlen($pdf);
					$answer['pdf'] = base64_encode($pdf);
				}
				$this->sendJson($answer);
			}
			catch (Exception $e) {
				$this->refuse(422, 'DOCUMENT_FAILED', $e->getMessage());
			}
			return;
		}

		try {
			$pdf = Commerce2QuoteDocument::getPdf($quoteId, true);
			$answer = array(
				'success' => true,
				'layout'  => Commerce2QuoteDocument::getLayout($quoteId),
				'html'    => Commerce2QuoteDocument::getHtml($quoteId, true),
				'pdfBytes' => strlen($pdf),
			);
			if ($withPdf) {
				$answer['pdf'] = base64_encode($pdf);
			}
			$this->sendJson($answer);
		}
		catch (Exception $e) {
			$this->refuse(422, 'DOCUMENT_FAILED', $e->getMessage());
		}
	}

	/**
	 * Set how the store prices quotes: 'auto' (the calculation's prices, at once) or 'on_request'
	 * (a request without prices that an admin releases).
	 *
	 * Param: mode. Returns the resulting mode.
	 */
	/**
	 * The sales-partner settings, and the percentages of single products - everything a test needs
	 * to set up around applications, the two e-mails, commission and overage.
	 *
	 * Params (all optional): `notify_emails`, `welcome_auto` (0|1), `welcome_subject`, `welcome_body`
	 * (stored for every active language), `commission_percent`, `overage_percent` (the store's
	 * defaults), `application_fields` (JSON: field => required|optional|hidden),
	 * `product_id` with `product_commission_percent` / `product_overage_percent` ('null' clears),
	 * and `partner_email` + `product_id` with `partner_product_commission_percent` /
	 * `partner_product_overage_percent` for that partner's own row for the product.
	 */
	public function setCommerce2PartnerSettings() {
		if (!$this->guard()) { return; }

		$db = KenedoPlatform::getDb();

		foreach (array('notify_emails' => 'partner_notify_emails', 'commission_percent' => 'partner_commission_percent', 'overage_percent' => 'partner_overage_percent') as $param => $key) {
			if (KRequest::getString($param, null) !== null && $key === 'partner_notify_emails') {
				ConfigboxApprovalRecipients::setLegacyList($key, $this->ensureNotifyAccounts(KRequest::getString($param, '')));
			}
			elseif (KRequest::getString($param, null) !== null) {
				ConfigboxCommerce2Settings::set($key, KRequest::getString($param, ''));
			}
		}

		if (KRequest::getString('welcome_auto', '') !== '') {
			ConfigboxCommerce2Settings::set('partner_welcome_auto', KRequest::getInt('welcome_auto') ? '1' : '0');
		}

		foreach (array_keys(KenedoLanguageHelper::getActiveLanguages()) as $tag) {
			if (KRequest::getString('welcome_subject', null) !== null) {
				ConfigboxCommerce2Settings::set('partner_welcome_subject_'.$tag, KRequest::getString('welcome_subject', ''));
			}
			if (KRequest::getString('welcome_body', null) !== null) {
				ConfigboxCommerce2Settings::set('partner_welcome_body_'.$tag, KRequest::getVar('welcome_body', ''));
			}
		}

		$fields = json_decode((string) KRequest::getVar('application_fields', ''), true);
		if (is_array($fields)) {
			ConfigboxCommerce2Partner::setApplicationFieldModes($fields);
		}

		$productId = KRequest::getInt('product_id');

		if ($productId) {

			foreach (array('product_commission_percent' => 'partner_commission_percent', 'product_overage_percent' => 'partner_overage_percent') as $param => $column) {
				$raw = KRequest::getString($param, '');
				if ($raw !== '') {
					$db->setQuery("UPDATE `#__configbox_products` SET `".$column."` = ".(($raw === 'null') ? 'NULL' : Commerce2CommissionService::percent($raw))." WHERE `id` = ".$productId);
					$db->query();
				}
			}

			$partyId = $this->partyIdForEmail(KRequest::getString('partner_email', ''));
			$partner = $partyId ? ConfigboxCommerce2Partner::getPartnerForParty($partyId) : null;

			if ($partner) {

				$commission = KRequest::getString('partner_product_commission_percent', '');
				$overage = KRequest::getString('partner_product_overage_percent', '');

				$db->setQuery("DELETE FROM `#__cbx_sales_partner_product` WHERE `sales_partner_id` = ".(int) $partner->id." AND `product_id` = ".$productId);
				$db->query();

				if ($commission !== '' || $overage !== '') {
					$row = new stdClass();
					$row->id = null;
					$row->sales_partner_id = (int) $partner->id;
					$row->product_id = $productId;
					$row->commission_percent = ($commission !== '' && $commission !== 'null') ? Commerce2CommissionService::percent($commission) : null;
					$row->overage_percent = ($overage !== '' && $overage !== 'null') ? Commerce2CommissionService::percent($overage) : null;
					$row->created_at = KenedoTimeHelper::getFormattedOnly('now', 'datetime');
					$row->updated_at = $row->created_at;
					$db->insertObject('#__cbx_sales_partner_product', $row, 'id');
				}

				// The product's percentages for the partner's customer group. A partner without a
				// group is put in the store's first one, so there is a group to write the row for.
				$groupCommission = KRequest::getString('group_commission_percent', '');
				$groupOverage = KRequest::getString('group_overage_percent', '');

				if ($groupCommission !== '' || $groupOverage !== '') {

					$groupId = (int) $partner->customer_group_id;

					if (!$groupId) {
						$db->setQuery("SELECT MIN(`id`) FROM `#__configbox_groups`");
						$groupId = (int) $db->loadResult();
						$db->setQuery("UPDATE `#__cbx_company` SET `customer_group_id` = ".$groupId." WHERE `id` = ".(int) $partner->id);
						$db->query();
					}

					$db->setQuery("DELETE FROM `#__cbx_product_group_rate` WHERE `product_id` = ".$productId." AND `group_id` = ".$groupId);
					$db->query();

					if ($groupCommission !== 'null' || ($groupOverage !== 'null' && $groupOverage !== '')) {
						$row = new stdClass();
						$row->id = null;
						$row->product_id = $productId;
						$row->group_id = $groupId;
						$row->commission_percent = ($groupCommission !== '' && $groupCommission !== 'null') ? Commerce2CommissionService::percent($groupCommission) : null;
						$row->overage_percent = ($groupOverage !== '' && $groupOverage !== 'null') ? Commerce2CommissionService::percent($groupOverage) : null;
						$row->created_at = KenedoTimeHelper::getFormattedOnly('now', 'datetime');
						$row->updated_at = $row->created_at;
						$db->insertObject('#__cbx_product_group_rate', $row, 'id');
					}
				}
			}
		}

		ConfigboxCommerce2Settings::flushCache();

		$this->sendJson(array(
			'success'           => true,
			'storeRates'        => Commerce2CommissionService::getStoreRates(),
			'notifyAddresses'   => ConfigboxCommerce2PartnerMail::getNotifyAddresses(),
			'applicationFields' => ConfigboxCommerce2Partner::getApplicationFields(false),
		));
	}

	/**
	 * File a request for a sales partner account for a customer account, as the storefront page and the
	 * assistant tool do - in THIS request, so the answer can carry the e-mails it sent.
	 * Params: `email` (the applicant's account), `fields` (JSON: the company profile by property name).
	 */
	public function applyCommerce2Partner() {
		if (!$this->guard()) { return; }

		$partyId = $this->partyIdForEmail(KRequest::getString('email', ''));

		if (!$partyId) {
			$this->refuse(404, 'NO_ACCOUNT', 'There is no customer account with that address.');
			return;
		}

		$fields = json_decode((string) KRequest::getVar('fields', ''), true);

		try {
			$employee = ConfigboxCommerce2Partner::apply($partyId, is_array($fields) ? $fields : array());
			$this->sendJson(array(
				'filed'      => true,
				'employeeId' => (int) $employee->id,
				// The company only once the store approved the person for one.
				'partnerId'  => (int) $employee->company_id,
				'status'     => (string) $employee->status,
				'mails'      => ConfigboxCommerce2PartnerMail::$dispatched,
			));
		}
		catch (KenedoValidationException $e) {
			$this->sendJson(array('filed' => false, 'error' => $e->getMessage(), 'problems' => $e->getMessages()));
		}
	}

	/**
	 * How a customer who buys for themselves gets a company account, and who is told about a request.
	 *
	 * Params (all optional): `mode` (open|request), `notify_emails`.
	 * Response: {mode, onRequest, notifyAddresses}
	 */
	public function setCommerce2CompanyAccounts() {
		if (!$this->guard()) { return; }

		$mode = KRequest::getString('mode', '');

		if (isset(ConfigboxCommerce2CustomerArea::getModes()[$mode])) {
			ConfigboxCommerce2Settings::set('company_accounts_mode', $mode);
		}

		if (KRequest::getString('notify_emails', null) !== null) {
			ConfigboxApprovalRecipients::setLegacyList('company_request_notify_emails', $this->ensureNotifyAccounts(KRequest::getString('notify_emails', '')));
		}

		ConfigboxCommerce2Settings::flushCache();

		$this->sendJson(array(
			'mode'            => ConfigboxCommerce2CustomerArea::getCompanyAccountMode(),
			'onRequest'       => ConfigboxCommerce2CustomerArea::isOnRequest(),
			'notifyAddresses' => ConfigboxCommerce2CustomerArea::getNotifyAddresses(),
		));
	}

	/**
	 * File a request for a company account for a customer account, as the storefront page does - in
	 * THIS request, so the answer can carry the e-mails it sent.
	 *
	 * Params: `email` (the applicant's account), `fields` (JSON: ConfigboxCommerce2CustomerArea::getRequestFields()).
	 * Response: {filed, requestId, status, requestType, mails[{to, subject, body, sent, kind}]} or {filed: false, error}
	 */
	public function applyCommerce2CompanyAccount() {
		if (!$this->guard()) { return; }

		$email = KRequest::getString('email', '');
		$partyId = $this->partyIdForEmail($email);

		// An account that never signed in has no party yet - the storefront makes it on the first visit.
		if (!$partyId && $this->platformUserIdForEmail($email)) {
			$partyId = $this->ensurePartyForPlatformUser($this->platformUserIdForEmail($email), $email);
		}

		if (!$partyId) {
			$this->refuse(404, 'NO_ACCOUNT', 'There is no customer account with that address.');
			return;
		}

		$fields = json_decode((string) KRequest::getVar('fields', ''), true);

		try {
			$request = ConfigboxCommerce2CustomerArea::apply($partyId, is_array($fields) ? $fields : array());
			$this->sendJson(array(
				'filed'       => true,
				'requestId'   => (int) $request->id,
				'status'      => (string) $request->status,
				'requestType' => (string) $request->request_type,
				'mails'       => ConfigboxCommerce2CustomerMail::$dispatched,
			));
		}
		catch (KenedoValidationException $e) {
			$this->sendJson(array('filed' => false, 'error' => $e->getMessage(), 'problems' => $e->getIssues()));
		}
	}

	/**
	 * Decide a request for a company account, as the store's admin would on the Account requests
	 * screen - through the same ConfigboxCommerce2CustomerArea::decide().
	 *
	 * Params: `email` (the applicant's account), `status` (approved|rejected), `note`, and for an
	 * approval `company_id` (an existing company) or - left out - `company_name` and
	 * `customer_group_id` for the company made from the request.
	 * Response: {requestId, status, companyId, companyName, role, mails[{to, subject, body, sent, kind}]}
	 */
	public function decideCommerce2CompanyRequest() {
		if (!$this->guard()) { return; }

		$partyId = $this->partyIdForEmail(KRequest::getString('email', ''));
		$request = $partyId ? ConfigboxCommerce2CustomerArea::getRequest($partyId) : null;

		if (!$request) {
			$this->refuse(404, 'NO_REQUEST', 'That account has not asked for a company account.');
			return;
		}

		try {

			$status = KRequest::getString('status', 'approved');
			$companyId = 0;

			if ($status === ConfigboxCommerce2Partner::STATUS_APPROVED) {
				$companyId = KRequest::getInt('company_id');
				if (!$companyId) {
					$company = ConfigboxCommerce2CustomerArea::createCompanyForRequest((int) $request->id, KRequest::getString('company_name', ''), KRequest::getInt('customer_group_id'));
					$companyId = (int) $company->id;
				}
			}

			$request = ConfigboxCommerce2CustomerArea::decide((int) $request->id, $status, KRequest::getString('note', ''), 0, $companyId);
			$membership = ConfigboxCommerce2Mandate::getMembership($partyId);

			$this->sendJson(array(
				'requestId'   => (int) $request->id,
				'status'      => (string) $request->status,
				'companyId'   => (int) $request->company_id,
				'companyName' => (string) $request->partner_name,
				'role'        => $membership ? (string) $membership->role : '',
				'mails'       => ConfigboxCommerce2CustomerMail::$dispatched,
			));
		}
		catch (KenedoValidationException $e) {
			$this->refuse(422, 'REFUSED', $e->getMessage());
		}
	}

	/**
	 * Take a customer account back to "no company account, never asked": its request is removed, it
	 * leaves the company it belongs to, and companies named `company_names` (JSON list of exact
	 * names, companies that buy for themselves only) are deleted - so a spec starts from the same
	 * place every run.
	 *
	 * Params: `email`, `company_names` (optional).
	 * Response: {partyId, companiesRemoved}
	 */
	public function resetCommerce2CompanyAccount() {
		if (!$this->guard()) { return; }

		$partyId = $this->partyIdForEmail(KRequest::getString('email', ''));
		$db = KenedoPlatform::getDb();

		if ($partyId) {
			$db->setPreparedQuery("DELETE FROM `#__cbx_company_user` WHERE `party_id` = :party", array('party' => $partyId));
			$db->query();
			$db->setPreparedQuery("DELETE FROM `#__cbx_party_relationship` WHERE `from_party_id` = :party AND `relation` = 'works_at'", array('party' => $partyId));
			$db->query();
		}

		$removed = 0;
		$names = json_decode((string) KRequest::getVar('company_names', ''), true);

		foreach (is_array($names) ? $names : array() as $name) {

			$db->setPreparedQuery("SELECT `id`, `party_id` FROM `#__cbx_company` WHERE `company_name` = :name AND `company_type` = :type",
				array('name' => (string) $name, 'type' => ConfigboxCommerce2Company::TYPE_DIRECT_CUSTOMER));

			foreach ((array) $db->loadObjectList() as $company) {
				$db->setQuery("DELETE FROM `#__cbx_party_relationship` WHERE `to_party_id` = ".(int) $company->party_id);
				$db->query();
				$db->setQuery("DELETE FROM `#__cbx_company` WHERE `id` = ".(int) $company->id);
				$db->query();
				$db->setQuery("DELETE FROM `#__cbx_party` WHERE `id` = ".(int) $company->party_id);
				$db->query();
				$removed++;
			}
		}

		ConfigboxCommerce2Partner::flushCache();
		ConfigboxCommerce2Mandate::flushCache();
		ConfigboxCommerce2Company::flushCache();

		$this->sendJson(array('partyId' => (int) $partyId, 'companiesRemoved' => $removed));
	}

	/**
	 * Something to look at in the customer area of a company account: two addresses (one German, one
	 * Austrian), a colleague who buys with a limit, quotes (draft, sent, one of the colleague's waiting
	 * for approval) and orders (pending, completed) - each frozen from a real cart of the test product.
	 * Run again it replaces what it made before: the account's own quotes, orders and addresses, and
	 * the colleague.
	 *
	 * Params: `email` (an administrator of a company that buys for itself).
	 * Response: {companyId, colleaguePartyId, addresses[], quotes[{id, number, status}], orders[...], waitingQuoteId}
	 */
	public function seedCommerce2CustomerArea() {
		if (!$this->guard()) { return; }

		$partyId = $this->partyIdForEmail(KRequest::getString('email', ''));
		$membership = $partyId ? ConfigboxCommerce2Mandate::getMembership($partyId) : null;

		if (!$membership) {
			$this->refuse(404, 'NO_COMPANY', 'That account belongs to no company account.');
			return;
		}

		$db = KenedoPlatform::getDb();
		$companyPartyId = (int) $membership->to_party_id;
		$colleagueEmail = 'lena.einkauf@customer-area-demo.example';

		try {

			// What an earlier run left.
			$db->setPreparedQuery("SELECT `id` FROM `#__cbx_party` WHERE `email` = :email", array('email' => $colleagueEmail));
			$authors = array_map('intval', (array) $db->loadResultList());
			$authors[] = (int) $partyId;
			$in = implode(',', $authors);

			$db->setQuery("DELETE FROM `#__cbx_order` WHERE `author_party_id` IN (".$in.")");
			$db->query();
			$db->setQuery("DELETE FROM `#__cbx_quote` WHERE `author_party_id` IN (".$in.")");
			$db->query();
			$db->setQuery("UPDATE `#__cbx_party` SET `default_billing_address_id` = NULL, `default_shipping_address_id` = NULL WHERE `id` IN (".$in.")");
			$db->query();
			$db->setQuery("DELETE FROM `#__cbx_address` WHERE `party_id` IN (".$in.")");
			$db->query();
			$db->setPreparedQuery("DELETE FROM `#__cbx_party` WHERE `email` = :email", array('email' => $colleagueEmail));
			$db->query();

			// The cast: the account itself, and a colleague who may order up to 150 net on their own.
			$colleagueId = $this->createDemoParty('person', 'Lena Einkauf', $colleagueEmail);

			$now = KenedoTimeHelper::getFormattedOnly('now', 'datetime');
			$row = new stdClass();
			$row->id = null;
			$row->from_party_id = $colleagueId;
			$row->to_party_id = $companyPartyId;
			$row->relation = 'works_at';
			$row->is_primary = '1';
			$row->role = ConfigboxCommerce2Mandate::ROLE_BUYER;
			$row->order_limit_net = 150;
			$row->order_limit_month_net = 2000;
			$row->created_at = $now;
			$row->updated_at = $now;
			$db->insertObject('#__cbx_party_relationship', $row, 'id');
			ConfigboxCommerce2Mandate::flushCache();

			$db->setQuery("SELECT `display_name` FROM `#__cbx_party` WHERE `id` = ".(int) $partyId);
			$name = (string) $db->loadResult();
			$db->setQuery("SELECT `display_name` FROM `#__cbx_party` WHERE `id` = ".$companyPartyId);
			$companyName = (string) $db->loadResult();

			$office = $this->createDemoAddress($partyId, 'Zentrale', $name, $companyName, 'Getreidegasse 9', 'Salzburg', '5020', 'AT', 'AT-5');
			$warehouse = $this->createDemoAddress($partyId, 'Lager', 'Warenannahme', $companyName, 'Industriestraße 14', 'Freilassing', '83395', 'DE', 'DE-BY');
			$this->setPartyDefaultAddresses($partyId, $office, $warehouse);

			$quotes = array();
			$quotes[] = $this->freezeDemoDoc('quote', $partyId, $partyId, $office, $warehouse, 1, array('status' => 'draft'));
			$quotes[] = $this->freezeDemoDoc('quote', $partyId, $partyId, $office, $warehouse, 3, array('status' => 'sent'));
			$quotes[] = $this->freezeDemoDoc('quote', $partyId, $partyId, $office, $office, 2, array('status' => 'expired', 'valid_until' => KenedoTimeHelper::getFormattedOnly('-5 days', 'Y-m-d')));

			// The colleague's quote is above her limit and waits for an approver.
			$waiting = $this->freezeDemoDoc('quote', $colleagueId, $colleagueId, $office, $warehouse, 4, array('status' => 'sent'));
			$db->setQuery("SELECT `total_net` FROM `#__cbx_quote` WHERE `id` = ".(int) $waiting['id']);
			$excess = ConfigboxCommerce2Mandate::getExcess($colleagueId, (float) $db->loadResult());

			if ($excess) {
				ConfigboxCommerce2Mandate::requestApproval((int) $waiting['id'], $colleagueId, $excess, 'Für die Baustelle Freilassing, Lieferung bis Monatsende.');
			}

			$quotes[] = $waiting;

			$orders = array();
			$orders[] = $this->freezeDemoDoc('order', $partyId, $partyId, $office, $warehouse, 2, array('status' => 'pending'));
			$orders[] = $this->freezeDemoDoc('order', $partyId, $partyId, $office, $office, 1, array('status' => 'completed', 'paid' => 1));

			$db->setQuery("SELECT `id` FROM `#__cbx_company` WHERE `party_id` = ".$companyPartyId);
			$companyId = (int) $db->loadResult();

			$this->sendJson(array(
				'companyId'        => $companyId,
				'colleaguePartyId' => $colleagueId,
				'addresses'        => array($office, $warehouse),
				'quotes'           => $quotes,
				'orders'           => $orders,
				'waitingQuoteId'   => $excess ? (int) $waiting['id'] : 0,
			));
		}
		catch (Exception $e) {
			KLog::logException($e);
			$this->refuse(500, 'INTERNAL_ERROR', $e->getMessage());
		}
	}

	/**
	 * A priced, open quote that a sales partner's employee raised for one of the partner's customers -
	 * for the specs of the quote page (its unit prices, reference, cost centre, accepting). Frozen from
	 * a real cart of the test product through the real engine, so the partner's commission is on it.
	 * Run again it removes the quotes it made before (and the orders they became).
	 *
	 * Params: `email` (an approved partner employee), `quantity` (default 2), `status` (draft|sent, default sent),
	 * `test_product_id` (the product to quote where the install's test product is not 25 - see getProductId()).
	 * Response: {quoteId, number, customerPartyId, lines[{lineId, quantity, unitNet}]}
	 */
	public function seedCommerce2PartnerQuote() {
		if (!$this->guard()) { return; }

		$email = KRequest::getString('email', '');
		$partyId = $this->partyIdForEmail($email);

		if (!$partyId || !ConfigboxCommerce2Partner::getApprovedPartnerForParty($partyId)) {
			$this->refuse(404, 'NOT_A_PARTNER', 'That account is no approved employee of a sales partner.');
			return;
		}

		$status = (KRequest::getKeyword('status', 'sent') === 'draft') ? 'draft' : 'sent';
		$quantity = max(1, (int) KRequest::getInt('quantity', 2));
		$marker = 'e2e-quote-page';
		$customerEmail = 'quote-page-customer@partner-demo.example';
		$db = KenedoPlatform::getDb();

		try {

			// What an earlier run left: its quotes, and the orders they were turned into.
			$db->setPreparedQuery("SELECT `id` FROM `#__cbx_quote` WHERE `buyer_note` = :marker AND `author_party_id` = :author", array('marker' => $marker, 'author' => $partyId));
			$oldQuoteIds = array_map('intval', (array) $db->loadResultList());

			if ($oldQuoteIds) {
				$in = implode(',', $oldQuoteIds);
				$db->setQuery("UPDATE `#__cbx_quote` SET `converted_order_id` = NULL WHERE `id` IN (".$in.")");
				$db->query();
				$db->setQuery("SELECT `id` FROM `#__cbx_order` WHERE `origin_quote_id` IN (".$in.")");
				$orderIds = array_map('intval', (array) $db->loadResultList());
				if ($orderIds) {
					$db->setQuery("DELETE FROM `#__cbx_payment` WHERE `order_id` IN (".implode(',', $orderIds).")");
					$db->query();
					$db->setQuery("DELETE FROM `#__cbx_order` WHERE `id` IN (".implode(',', $orderIds).")");
					$db->query();
				}
				$db->setQuery("DELETE FROM `#__cbx_quote` WHERE `id` IN (".$in.")");
				$db->query();
			}

			// The customer the quote is for: one the partner keeps, with an address.
			$db->setPreparedQuery("SELECT `id` FROM `#__cbx_party` WHERE `email` = :email ORDER BY `id` LIMIT 1", array('email' => $customerEmail));
			$customerId = (int) $db->loadResult();

			if (!$customerId) {
				$customerId = (int) ConfigboxCommerce2Party::saveCustomerForAgent($partyId, array('display_name' => 'Seitenwerk Kunde GmbH', 'email' => $customerEmail));
			}

			$db->setQuery("SELECT `id` FROM `#__cbx_address` WHERE `party_id` = ".$customerId." ORDER BY `id` LIMIT 1");
			$addressId = (int) $db->loadResult();

			if (!$addressId) {
				$addressId = $this->createDemoAddress($customerId, 'Zentrale', 'Petra Seitenwerk', 'Seitenwerk Kunde GmbH', 'Linzer Gasse 12', 'Salzburg', '5020', 'AT', 'AT-5');
			}

			$doc = $this->freezeDemoDoc('quote', $partyId, $customerId, $addressId, $addressId, $quantity, array('status' => $status));

			$db->setPreparedQuery("UPDATE `#__cbx_quote` SET `buyer_note` = :marker WHERE `id` = :id", array('marker' => $marker, 'id' => (int) $doc['id']));
			$db->query();

			$db->setQuery("SELECT * FROM `#__cbx_quote_line` WHERE `quote_id` = ".(int) $doc['id']." ORDER BY `id`");
			$lines = array();

			foreach ((array) $db->loadObjectList() as $line) {
				$lines[] = array('lineId' => (int) $line->id, 'quantity' => (int) $line->quantity, 'unitNet' => Commerce2QuoteService::decimal(Commerce2QuoteService::effectiveUnitNet($line), 4));
			}

			$this->sendJson(array('quoteId' => (int) $doc['id'], 'number' => $doc['number'], 'customerPartyId' => $customerId, 'lines' => $lines));
		}
		catch (Exception $e) {
			KLog::logException($e);
			$this->refuse(500, 'INTERNAL_ERROR', $e->getMessage());
		}
	}

	/**
	 * A priced, open quote with many lines - for the specs of the quote PDF over several pages. Frozen
	 * from a real cart of the test product, then its one line is copied until there are `lines` of them
	 * (with their selections and tax rows; the totals are the sums of the copies). With `tall` = 1, the
	 * second line carries so long a configuration that it is taller than a page on its own.
	 * Run again it removes the quotes it made before.
	 *
	 * Params: `email` (an account whose party has default addresses, e.g. after seedCommerce2CustomerArea),
	 *         `lines` (1-120, default 60), `tall` (0|1, default 0).
	 * Response: {quoteId, number, lines}
	 */
	public function seedCommerce2LongQuote() {
		if (!$this->guard()) { return; }

		$partyId = $this->partyIdForEmail(KRequest::getString('email', ''));
		$count = min(120, max(1, (int) KRequest::getInt('lines', 60)));
		$tall = (KRequest::getInt('tall', 0) === 1);
		$marker = 'e2e-long-quote';
		$db = KenedoPlatform::getDb();

		if (!$partyId) {
			$this->refuse(404, 'NO_PARTY', 'That account has no party.');
			return;
		}

		try {

			$db->setPreparedQuery("DELETE FROM `#__cbx_quote` WHERE `buyer_note` = :marker AND `author_party_id` = :author", array('marker' => $marker, 'author' => $partyId));
			$db->query();

			$db->setPreparedQuery("SELECT `default_billing_address_id`, `default_shipping_address_id` FROM `#__cbx_party` WHERE `id` = :id", array('id' => $partyId));
			$party = $db->loadAssoc();

			if (!$party || !(int) $party['default_billing_address_id']) {
				$this->refuse(409, 'NO_ADDRESS', 'That account has no default billing address.');
				return;
			}

			$billingId = (int) $party['default_billing_address_id'];
			$shippingId = (int) $party['default_shipping_address_id'] ? (int) $party['default_shipping_address_id'] : $billingId;
			$doc = $this->freezeDemoDoc('quote', $partyId, $partyId, $billingId, $shippingId, 1, array('status' => 'sent'));
			$quoteId = (int) $doc['id'];

			$db->setPreparedQuery("UPDATE `#__cbx_quote` SET `buyer_note` = :marker WHERE `id` = :id", array('marker' => $marker, 'id' => $quoteId));
			$db->query();

			$db->setQuery("SELECT * FROM `#__cbx_quote_line` WHERE `quote_id` = ".$quoteId." ORDER BY `id` LIMIT 1");
			$line = $db->loadObject();
			$db->setQuery("SELECT * FROM `#__cbx_quote_line_config` WHERE `line_id` = ".(int) $line->id." ORDER BY `ordering`, `id`");
			$configs = (array) $db->loadObjectList();
			$db->setQuery("SELECT * FROM `#__cbx_quote_tax_rate` WHERE `quote_id` = ".$quoteId." AND `line_id` = ".(int) $line->id);
			$taxRows = (array) $db->loadObjectList();

			for ($i = 2; $i <= $count; $i++) {

				$copy = clone $line;
				$copy->id = null;
				$copy->ordering = $i;
				$db->insertObject('#__cbx_quote_line', $copy, 'id');
				$copyId = (int) $copy->id;

				// Every copy reads like a configured product (a few answers); the tall line has 90 of them,
				// more than a page holds.
				$copyConfigs = $configs;
				$answers = ($tall && $i === 2) ? 90 : ($configs ? 0 : 3);

				for ($n = 1; $n <= $answers; $n++) {
					$config = new stdClass();
					$config->question_id = null;
					$config->answer_id = null;
					$config->question_snapshot = json_encode(array('question_id' => 0, 'question_type' => 'textbox', 'question_title' => 'Option group '.$n));
					$config->value = ($answers > 3) ? 'A deliberately long answer '.$n.' - oak top, powder-coated frame, soft-close drawers on both sides' : 'Answer '.$n.' of line '.$i;
					$config->output_value = $config->value;
					$config->ordering = $n;
					$config->show_in_overviews = '1';
					$copyConfigs[] = $config;
				}

				foreach ($copyConfigs as $config) {
					$copyConfig = clone $config;
					$copyConfig->id = null;
					$copyConfig->line_id = $copyId;
					$db->insertObject('#__cbx_quote_line_config', $copyConfig, 'id');
				}

				foreach ($taxRows as $taxRow) {
					$copyTax = clone $taxRow;
					$copyTax->id = null;
					$copyTax->line_id = $copyId;
					$db->insertObject('#__cbx_quote_tax_rate', $copyTax, 'id');
				}
			}

			// The totals: the sums of the lines.
			$db->setQuery("UPDATE `#__cbx_quote` SET `total_net` = `total_net` * ".$count.", `total_tax` = `total_tax` * ".$count.", `total_gross` = `total_gross` * ".$count." WHERE `id` = ".$quoteId);
			$db->query();

			$this->sendJson(array('quoteId' => $quoteId, 'number' => $doc['number'], 'lines' => $count));
		}
		catch (Exception $e) {
			KLog::logException($e);
			$this->refuse(500, 'INTERNAL_ERROR', $e->getMessage());
		}
	}

	/**
	 * Gives documents without a currency id the id of their ISO code (ConfigboxDocumentCurrency::backfill(),
	 * what update 3.8.195 and the dashboard's setup checklist run), and lists what the checklist says.
	 *
	 * Response: {mapped, unmapped: {table: {code: rows}}, checklist: [keys of the setup items shown]}
	 */
	public function documentCurrencyBackfill() {
		if (!$this->guard()) { return; }

		$result = ConfigboxDocumentCurrency::backfill();
		$keys = array();
		foreach (ConfigboxSetupChecks::getItems() as $item) {
			$keys[] = $item->key;
		}

		$this->sendJson(array('mapped' => (int) $result['mapped'], 'unmapped' => (object) $result['unmapped'], 'checklist' => $keys));
	}

	/**
	 * A document discount split over tax rates, as ConfigboxDiscountSplit::byRate() works it out.
	 *
	 * Request: discount (amount), net_by_rate (JSON {"19": 300, "7": 100})
	 * Response: {split: {rateKey: {rate, net, discount, taxable, tax}}}
	 */
	public function splitDiscountByRate() {
		if (!$this->guard()) { return; }

		$netByRate = json_decode((string) KRequest::getVar('net_by_rate', ''), true);
		$keyed = array();
		foreach (is_array($netByRate) ? $netByRate : array() as $rate => $net) {
			$keyed[ConfigboxDiscountSplit::rateKey($rate)] = (float) $net;
		}

		$this->sendJson(array('split' => ConfigboxDiscountSplit::byRate((float) KRequest::getVar('discount', 0), $keyed)));
	}

	/**
	 * Each position's share of a cart discount, as the classic cart works it out
	 * (ConfigboxModelCart::getDiscountShares) - on positions given here, not a stored cart.
	 *
	 * Request: positions (JSON [{net, tax, rate}]), type (amount|percentage), value (the group's
	 *          discount amount / factor - negative for a discount, as the group stores it)
	 * Response: {shares: [share per position, in order]}
	 */
	public function cartDiscountShares() {
		if (!$this->guard()) { return; }

		$given = json_decode((string) KRequest::getVar('positions', ''), true);

		$cart = new stdClass();
		$cart->positions = array();
		foreach (is_array($given) ? $given : array() as $index => $row) {
			$position = new stdClass();
			$position->baseTotalUnreducedNet = (float) $row['net'];
			$position->baseTotalUnreducedTax = (float) $row['tax'];
			$position->productData = new stdClass();
			$position->productData->taxRate = (float) $row['rate'];
			$cart->positions[100 + $index] = $position;
		}

		$discount = new stdClass();
		$discount->level = 1;
		$discount->type = (KRequest::getKeyword('type', 'amount') === 'percentage') ? 'percentage' : 'amount';
		$discount->amount = ($discount->type === 'amount') ? (float) KRequest::getVar('value', 0) : null;
		$discount->percentage = ($discount->type === 'percentage') ? (float) KRequest::getVar('value', 0) : null;

		// The cart's own (protected) method, on these positions.
		$model = KenedoModel::getModel('ConfigboxModelCart');
		$method = new ReflectionMethod($model, 'getDiscountShares');
		$method->setAccessible(true);
		$shares = $method->invoke($model, $cart, $discount, 'baseTotalUnreducedNet', false);

		$this->sendJson(array('shares' => array_values($shares)));
	}

	/**
	 * Puts a discount on a Commerce 2 quote or order (ConfigboxDocumentDiscount::apply - what the freeze
	 * does with a cart's group discount) and answers the store's projection.
	 *
	 * Request: doc_type (quote|order), doc_id, amount
	 */
	public function applyCommerce2DocumentDiscount() {
		if (!$this->guard()) { return; }

		$type = (KRequest::getKeyword('doc_type', 'quote') === 'order') ? 'order' : 'quote';
		$docId = KRequest::getInt('doc_id');

		ConfigboxDocumentDiscount::apply($type, $docId, (float) KRequest::getVar('amount', 0));

		$this->sendJson(array('document' => ConfigboxApiRepresentation::get($type, $docId)));
	}

	/**
	 * Puts a customer into a customer group that takes a percentage off (the group "E2E-Group Percent <p>",
	 * made here with the percentage entered as a POSITIVE number, as the guide tells store owners - the
	 * group helper counts both signs as a discount), or back into a group named by id.
	 *
	 * Request: email (or cb_user_id, where an e-mail has several accounts), percent (e.g. 10) - or group_id to restore
	 * Response: {groupId (now), previousGroupId}
	 */
	public function setCustomerGroupPercent() {
		if (!$this->guard()) { return; }

		$userId = KRequest::getInt('cb_user_id', 0) ?: $this->cbUserIdForEmail(KRequest::getString('email', ''));
		if (!$userId) {
			$this->refuse(404, 'NOT_FOUND', 'No customer with that e-mail.');
			return;
		}

		$db = KenedoPlatform::getDb();
		$db->setPreparedQuery("SELECT `group_id` FROM `#__configbox_users` WHERE `id` = :id", array('id' => $userId));
		$previous = (int) $db->loadResult();

		$groupId = KRequest::getInt('group_id', 0);
		if (!$groupId) {
			$percent = abs((float) KRequest::getString('percent', '10'));
			$title = 'E2E-Group Percent '.rtrim(rtrim(number_format($percent, 2, '.', ''), '0'), '.');
			$db->setPreparedQuery("SELECT `id` FROM `#__configbox_groups` WHERE `title` = :title", array('title' => $title));
			$groupId = (int) $db->loadResult();
			if (!$groupId) {
				$db->setPreparedQuery("SELECT * FROM `#__configbox_groups` WHERE `id` = :id", array('id' => $previous));
				$model = $db->loadObject();
				$db->setPreparedQuery("INSERT INTO `#__configbox_groups` (`title`, `custom_1`, `custom_2`, `custom_3`, `custom_4`, `b2b_mode`, `discount_start_1`, `discount_type_1`, `discount_factor_1`)
					VALUES (:title, '', '', '', '', :b2b, 0.01, 'percentage', :percent)",
					array('title' => $title, 'b2b' => $model ? (int) $model->b2b_mode : 1, 'percent' => $percent));
				$db->query();
				$groupId = (int) $db->insertid();
			}
		}

		$db->setPreparedQuery("UPDATE `#__configbox_users` SET `group_id` = :g WHERE `id` = :u", array('g' => $groupId, 'u' => $userId));
		$db->query();
		ConfigboxCacheHelper::purgeCache();

		$this->sendJson(array('groupId' => $groupId, 'previousGroupId' => $previous));
	}

	/**
	 * Makes one of a customer's saved addresses their default billing and delivery address - the one a
	 * cart's tax is shown for before checkout (Commerce2FreezeService::defaultAddressIds()). With
	 * billing_id/shipping_id instead of address_id, sets those (0 clears) - to restore.
	 *
	 * Request: email, address_id | billing_id + shipping_id
	 * Response: {partyId, previous: {billingId, shippingId}}
	 */
	public function setPartyDefaultAddress() {
		if (!$this->guard()) { return; }

		$partyId = $this->partyIdForEmail(KRequest::getString('email', ''));
		if (!$partyId) {
			$this->refuse(404, 'NO_PARTY', 'That account has no party.');
			return;
		}

		$db = KenedoPlatform::getDb();
		$db->setPreparedQuery("SELECT `default_billing_address_id`, `default_shipping_address_id` FROM `#__cbx_party` WHERE `id` = :id", array('id' => $partyId));
		$row = $db->loadObject();

		$addressId = KRequest::getInt('address_id', 0);
		$billing = $addressId ?: KRequest::getInt('billing_id', 0);
		$shipping = $addressId ?: KRequest::getInt('shipping_id', 0);

		// Explicit SQL: updateObject() skips NULLs, and 0 means "no default"
		$db->setPreparedQuery("UPDATE `#__cbx_party` SET `default_billing_address_id` = NULLIF(:b, 0), `default_shipping_address_id` = NULLIF(:s, 0) WHERE `id` = :id",
			array('b' => $billing, 's' => $shipping, 'id' => $partyId));
		$db->query();

		$this->sendJson(array(
			'partyId'  => $partyId,
			'previous' => array('billingId' => $row ? (int) $row->default_billing_address_id : 0, 'shippingId' => $row ? (int) $row->default_shipping_address_id : 0),
		));
	}

	/**
	 * A quote frozen from a cart whose customer group takes an amount off (the "E2E-Group Discount"
	 * group, made here: 40 off from the first cent) - the freeze has to carry the cart's discount over.
	 *
	 * Request: quantity
	 * Response: {quoteId, cart: {unreducedNet, discountNet}}
	 */
	public function seedGroupDiscountQuote() {
		if (!$this->guard()) { return; }

		$db = KenedoPlatform::getDb();

		try {
			$db->setPreparedQuery("SELECT `id` FROM `#__configbox_groups` WHERE `title` = :title", array('title' => 'E2E-Group Discount'));
			$groupId = (int) $db->loadResult();
			if (!$groupId) {
				$db->setPreparedQuery("INSERT INTO `#__configbox_groups` (`title`, `custom_1`, `custom_2`, `custom_3`, `custom_4`, `discount_start_1`, `discount_type_1`, `discount_amount_1`) VALUES (:title, '', '', '', '', 0.01, 'amount', -40)", array('title' => 'E2E-Group Discount'));
				$db->query();
				$groupId = (int) $db->insertid();
				// The groups are cached: a group made now is unknown to the cart until the cache is rebuilt
				// (the cart then priced the account without the discount - DISC-03 on a fresh slot)
				ConfigboxCacheHelper::purgeCache();
			}

			$tempUserId = ConfigboxUserHelper::createNewUser();
			ConfigboxUserHelper::setUserId($tempUserId);
			$db->setPreparedQuery("UPDATE `#__configbox_users` SET `group_id` = :g WHERE `id` = :u", array('g' => $groupId, 'u' => $tempUserId));
			$db->query();

			$cartId = $this->buildDemoCart(max(1, KRequest::getInt('quantity', 2)));
			$cart = KenedoModel::getModel('ConfigboxModelCart')->getCartDetails($cartId);

			$partyId = $this->partyIdForEmail(KRequest::getString('email', 'test-automation-partner@rovexo.com'));
			if (!$partyId) {
				$this->refuse(404, 'NO_PARTY', 'That account has no party.');
				return;
			}

			$spec = new stdClass();
			$spec->cartId = $cartId;
			$spec->targetType = 'quote';
			$spec->authorPartyId = $partyId;
			// A partner's quote names its customer: the one the quote-page seed keeps (made there if missing).
			$db->setPreparedQuery("SELECT `id` FROM `#__cbx_party` WHERE `email` = :email ORDER BY `id` LIMIT 1", array('email' => 'quote-page-customer@partner-demo.example'));
			$customerId = (int) $db->loadResult();
			if (!$customerId) {
				$customerId = (int) ConfigboxCommerce2Party::saveCustomerForAgent($partyId, array('display_name' => 'Seitenwerk Kunde GmbH', 'email' => 'quote-page-customer@partner-demo.example'));
			}
			$spec->customerPartyId = $customerId;
			$spec->source = 'native';
			$quoteId = Commerce2FreezeService::freeze($spec);

			$this->sendJson(array(
				'quoteId' => (int) $quoteId,
				'cart'    => array('unreducedNet' => round((float) $cart->baseTotalUnreducedNet, 2), 'discountNet' => round((float) $cart->baseTotalDiscountNet, 2)),
				'quote'   => ConfigboxApiRepresentation::get('quote', $quoteId),
			));
		}
		catch (Exception $e) {
			KLog::logException($e);
			$this->refuse(500, 'INTERNAL_ERROR', $e->getMessage());
		}
	}

	/**
	 * Run ONE core update script again, as the migration runner does (a plain require) - so a spec can
	 * put data in front of a migration and see what it makes of it. Update scripts are idempotent by
	 * rule; this is also how a spec holds one to that.
	 *
	 * Request: version (e.g. 3.8.46)
	 * Response: {ran}
	 */
	public function rerunCoreUpdate() {
		if (!$this->guard()) { return; }

		$version = KRequest::getString('version', '');
		$file = KenedoPlatform::p()->getComponentDir('com_configbox').'/helpers/updates/'.$version.'.php';

		if (!preg_match('/^\d+(\.\d+){1,3}$/', $version) || !is_file($file)) {
			$this->refuse(404, 'NO_SUCH_UPDATE', 'There is no core update script '.$version.'.');
			return;
		}

		require($file);

		ConfigboxCommerce2Partner::flushCache();

		$this->sendJson(array('ran' => $version));
	}

	/**
	 * What a customer account gets from its company: the customer group that counts for it, the group
	 * on the account itself, and the company. Read in a fresh request, the way the shop reads it.
	 *
	 * Request: email
	 * Response: {cbUserId, groupId, ownGroupId, companyId, companyType, companyName, role}
	 */
	public function getCommerce2CustomerCompany() {
		if (!$this->guard()) { return; }

		$db = KenedoPlatform::getDb();
		$db->setPreparedQuery("SELECT `id` FROM `#__configbox_users` WHERE `billing_email` = :email AND `is_temporary` = 0 AND `platform_user_id` > 0 ORDER BY `id` LIMIT 1",
			array('email' => KRequest::getString('email', '')));
		$cbUserId = (int) $db->loadResult();

		if (!$cbUserId) {
			$this->refuse(404, 'NO_ACCOUNT', 'There is no customer account with that address.');
			return;
		}

		$user = ConfigboxUserHelper::getUser($cbUserId);
		$company = ConfigboxCommerce2Company::getCompanyForCbUser($cbUserId);
		$partyId = ConfigboxCommerce2Party::getPartyIdForCbUser($cbUserId, false);
		$membership = $partyId ? ConfigboxCommerce2Mandate::getMembership($partyId) : null;

		$this->sendJson(array(
			'cbUserId'    => $cbUserId,
			'groupId'     => (int) $user->group_id,
			'ownGroupId'  => (int) $user->own_group_id,
			'companyId'   => $company ? (int) $company->id : 0,
			'companyType' => $company ? (string) $company->company_type : '',
			'companyName' => $company ? (string) $company->company_name : '',
			'role'        => $membership ? (string) $membership->role : '',
		));
	}

	/**
	 * Set up a buying company and its members.
	 *
	 * Request: founder_email, name, members (JSON: [{email, role, order_limit_net, order_limit_month_net}])
	 * Response: {company, members[{partyId, email, role, orderLimitNet, orderLimitMonthNet}]}
	 */
	public function setCommerce2Company() {
		if (!$this->guard()) { return; }

		$founderId = $this->partyIdForEmail(KRequest::getString('founder_email', ''));

		if (!$founderId) {
			$this->refuse(404, 'NO_ACCOUNT', 'There is no customer account with that address.');
			return;
		}

		try {

			if (!ConfigboxCommerce2Mandate::getMembership($founderId)) {
				ConfigboxCommerce2Mandate::createCompany($founderId, KRequest::getString('name', 'Test company'));
			}

			$members = json_decode((string) KRequest::getVar('members', ''), true);

			foreach (is_array($members) ? $members : array() as $member) {
				ConfigboxCommerce2Mandate::saveMember(
					$founderId,
					isset($member['email']) ? (string) $member['email'] : '',
					isset($member['role']) ? (string) $member['role'] : ConfigboxCommerce2Mandate::ROLE_BUYER,
					isset($member['order_limit_net']) ? $member['order_limit_net'] : null,
					isset($member['order_limit_month_net']) ? $member['order_limit_month_net'] : null
				);
			}

			ConfigboxCommerce2Mandate::flushCache();
			$membership = ConfigboxCommerce2Mandate::getMembership($founderId);
			$out = array();

			foreach (ConfigboxCommerce2Mandate::getMembers((int) $membership->to_party_id) as $row) {
				$out[] = array(
					'partyId'            => (int) $row->from_party_id,
					'email'              => (string) $row->email,
					'role'               => (string) $row->role,
					'orderLimitNet'      => ($row->order_limit_net !== null) ? (float) $row->order_limit_net : null,
					'orderLimitMonthNet' => ($row->order_limit_month_net !== null) ? (float) $row->order_limit_month_net : null,
				);
			}

			$this->sendJson(array('company' => (string) $membership->company_name, 'companyPartyId' => (int) $membership->to_party_id, 'members' => $out));
		}
		catch (KenedoValidationException $e) {
			$this->refuse(400, 'INVALID_COMPANY', $e->getMessage());
		}
	}

	/**
	 * Accept a quote as a customer, in person (no connection ceiling) - and report what the approval
	 * flow e-mailed, which a later request could not see.
	 *
	 * Request: email, quote_id
	 * Response: {ordered, orderId} | {ordered: false, awaitingApproval, reason, limitNet, mails} | {ordered: false, error}
	 */
	public function acceptCommerce2QuoteAs() {
		if (!$this->guard()) { return; }

		$partyId = $this->partyIdForEmail(KRequest::getString('email', ''));
		$quoteId = KRequest::getInt('quote_id');

		try {
			$orderId = Commerce2QuoteService::accept($quoteId, (int) $partyId);
			$this->sendJson(array('ordered' => true, 'orderId' => (int) $orderId, 'mails' => ConfigboxCommerce2Mandate::$dispatched));
		}
		catch (ConfigboxCommerce2ApprovalRequired $e) {
			$this->sendJson(array(
				'ordered'          => false,
				'awaitingApproval' => true,
				'reason'           => (string) $e->excess['reason'],
				'limitNet'         => (float) $e->excess['limit'],
				'mails'            => ConfigboxCommerce2Mandate::$dispatched,
			));
		}
		catch (Exception $e) {
			$this->sendJson(array('ordered' => false, 'awaitingApproval' => false, 'error' => $e->getMessage()));
		}
	}

	/**
	 * Approve or decline a waiting order as a customer, in person.
	 *
	 * Request: email, quote_id, decision (approve|decline), note
	 * Response: {decided: true, orderId, mails} | {decided: false, error}
	 */
	public function decideCommerce2Approval() {
		if (!$this->guard()) { return; }

		$partyId = $this->partyIdForEmail(KRequest::getString('email', ''));

		try {
			$orderId = ConfigboxCommerce2Mandate::decide(KRequest::getInt('quote_id'), (int) $partyId, (KRequest::getString('decision', '') === 'approve'), KRequest::getString('note', ''));
			$this->sendJson(array('decided' => true, 'orderId' => (int) $orderId, 'mails' => ConfigboxCommerce2Mandate::$dispatched));
		}
		catch (ConfigboxCommerce2ApprovalRequired $e) {
			// Approved by the person; the store holds agent orders and looks at it next.
			$this->sendJson(array('decided' => true, 'orderId' => 0, 'awaitingStoreApproval' => true, 'mails' => ConfigboxCommerce2PartnerMail::$dispatched));
		}
		catch (Exception $e) {
			$this->sendJson(array('decided' => false, 'error' => $e->getMessage()));
		}
	}

	/**
	 * Create a machine client (OAuth client_credentials) for a customer.
	 *
	 * Request: email, name, scopes (space separated), order_limit_net
	 * Response: {clientId, clientSecret, scopes, orderLimitNet}
	 */
	public function createMachineClient() {
		if (!$this->guard()) { return; }

		$db = KenedoPlatform::getDb();
		$db->setQuery("SELECT `id` FROM `#__configbox_users` WHERE `billing_email` = '".$db->getEscaped(KRequest::getString('email', ''))."' AND `is_temporary` = 0 ORDER BY `id` DESC LIMIT 1");
		$cbUserId = (int) $db->loadResult();

		try {
			$client = ConfigboxOauthHelper::createMachineClient(KRequest::getString('name', 'Test machine client'), $cbUserId, preg_split('/[\s,]+/', trim(KRequest::getString('scopes', ''))), KRequest::getString('order_limit_net', ''));
			$this->sendJson(array('clientId' => $client['client_id'], 'clientSecret' => $client['client_secret'], 'scopes' => $client['scopes'], 'orderLimitNet' => $client['order_limit_net']));
		}
		catch (KenedoValidationException $e) {
			$this->refuse(400, 'INVALID_CLIENT', $e->getMessage());
		}
	}

	/**
	 * Run the OAuth clean-up the scheduled clean-up pass runs: registered clients nobody uses and
	 * expired authorization codes.
	 *
	 * Response: {clients, codes, refreshTokens} - how many rows of each were removed.
	 */
	public function pruneOauth() {
		if (!$this->guard()) { return; }

		$this->sendJson(ConfigboxOauthHelper::prune());
	}

	/**
	 * Time zones (helpers/timezone.php): what ConfigBox's own DB connection and PHP say the time is, and which
	 * zone the resolution gives a customer (by e-mail, without a browser - as for a mail to them) or a place.
	 *
	 * Params: email (optional), country_code + state_code (optional, ISO codes; state as in the store's list).
	 * Answer: db {sessionTimeZone, globalTimeZone, now, utcNow}, php {defaultZone, nowUtc, gmdate},
	 *         storeZone, siteZone (the platform's), customerZone (when email), placeZone (when country_code).
	 */
	public function probeTimeZones() {
		if (!$this->guard()) { return; }

		$db = KenedoPlatform::getDb();
		$db->setQuery("SELECT @@session.time_zone AS sessionTimeZone, @@global.time_zone AS globalTimeZone, NOW() AS now, UTC_TIMESTAMP() AS utcNow");
		$dbTimes = $db->loadAssoc();

		$answer = array(
			'success' => true,
			'db' => $dbTimes,
			'php' => array(
				'defaultZone' => date_default_timezone_get(),
				'nowUtc' => KenedoTimeHelper::nowUtc(),
				'gmdate' => gmdate('Y-m-d H:i:s'),
			),
			'storeZone' => ConfigboxTimeZoneHelper::getStoreZoneName(),
			'siteZone' => KenedoPlatform::p()->getSiteTimezoneName(),
		);

		$email = trim(KRequest::getString('email', ''));
		if ($email !== '') {
			$answer['customerZone'] = ConfigboxTimeZoneHelper::getZoneForEmail($email);
		}

		$countryCode = strtoupper(trim(KRequest::getString('country_code', '')));
		if ($countryCode !== '') {
			$db->setPreparedQuery("SELECT `id` FROM `#__configbox_countries` WHERE `country_2_code` = :code LIMIT 1", array('code' => $countryCode));
			$countryId = (int) $db->loadResult();
			$stateId = 0;
			$stateCode = trim(KRequest::getString('state_code', ''));
			if ($countryId && $stateCode !== '') {
				$db->setPreparedQuery("SELECT `id` FROM `#__configbox_states` WHERE `country_id` = :country AND (`iso_code` = :code OR `name` = :name) LIMIT 1", array('country' => $countryId, 'code' => $stateCode, 'name' => $stateCode));
				$stateId = (int) $db->loadResult();
			}
			$answer['placeZone'] = ConfigboxTimeZoneHelper::getZoneForPlace($countryId, $stateId);
		}

		$this->sendJson($answer);
	}

	public function setCommerce2QuotePricing() {
		if (!$this->guard()) { return; }

		$mode = KRequest::getString('mode', '');

		if (!ConfigboxCommerceEnums::isValid('quotePricingMode', $mode)) {
			$this->refuse(400, 'INVALID_MODE', 'Unknown quote pricing mode "'.$mode.'". Valid: auto, on_request.');
			return;
		}

		ConfigboxCommerce2Settings::set('quote_pricing_mode', $mode);

		// Optional second switch on the same seam: the store default for naming a partner's customer.
		$disclosure = KRequest::getString('customer_disclosure', '');
		if (ConfigboxCommerceEnums::isValid('customerDisclosure', $disclosure)) {
			ConfigboxCommerce2Settings::set('partner_customer_disclosure', $disclosure);
		}

		$this->sendJson(array('success' => true, 'mode' => Commerce2QuoteService::getStorePricingMode()));
	}

	/**
	 * Shared wipe used by resetCommerce2 and the demo seeder: clear every cbx_ document/party/address row and
	 * the cart bindings + number counters, WITHOUT touching the mode flag. Returns nothing.
	 */
	protected function wipeCommerce2Data() {
		$db = KenedoPlatform::getDb();
		foreach (array('#__cbx_payment', '#__cbx_order', '#__cbx_quote', '#__cbx_address', '#__cbx_party_relationship', '#__cbx_party', '#__cbx_payment_provider') as $table) {
			try { $db->setQuery("DELETE FROM `".$table."`"); $db->query(); } catch (Exception $e) { /* table may be absent */ }
		}
		try {
			$db->setQuery("UPDATE `#__configbox_carts` SET `cbx_author_party_id` = NULL, `cbx_customer_party_id` = NULL
				WHERE `cbx_author_party_id` IS NOT NULL OR `cbx_customer_party_id` IS NOT NULL");
			$db->query();
		} catch (Exception $e) { /* additive columns may be absent */ }
		// Sales partners go with their parties (FK cascade); the replay keys and the pricing switch do not.
		try { $db->setQuery("DELETE FROM `#__cbx_idempotency_keys`"); $db->query(); } catch (Exception $e) { /* table may be absent */ }
		try { $db->setQuery("DELETE FROM `#__cbx_commerce2_sysvar` WHERE `k` IN ('quote_pricing_mode', 'quote_validity_days') OR `k` LIKE 'partner\\_%'"); $db->query(); ConfigboxCommerce2Settings::flushCache(); } catch (Exception $e) { /* sysvar may be absent */ }
		try { $db->setQuery("DELETE FROM `#__cbx_commerce2_sysvar` WHERE `k` LIKE 'number_seq_%'"); $db->query(); } catch (Exception $e) { /* sysvar may be absent */ }
	}

	/**
	 * Create a bare demo party (person or organization) not linked to any CMS user. Returns its id.
	 *
	 * @param string      $kind 'person'|'organization'
	 * @param string      $displayName
	 * @param string|null $email
	 * @return int
	 * @throws Exception
	 */
	protected function createDemoParty($kind, $displayName, $email = null) {
		$model = KenedoModel::getModel('ConfigboxModelParty');

		$data = new stdClass();
		foreach ($model->getProperties() as $name => $prop) {
			if ($prop->getPropertyDefinition('storeExternally')) { continue; }
			$data->$name = $prop->getPropertyDefinition('default');
		}
		$data->id = 0;
		$data->kind = ($kind === 'organization') ? 'organization' : 'person';
		$data->display_name = $displayName;
		$data->email = $email;
		$data->is_anonymous = 0;
		$data->platform_user_id = null;

		$model->prepareForStorage($data);
		$model->store($data);
		return (int) $data->id;
	}

	/** Set a party's kind directly (createCustomerForAgent always makes a person; used to make the org one). */
	protected function setPartyKind($partyId, $kind) {
		$db = KenedoPlatform::getDb();
		$db->setQuery("UPDATE `#__cbx_party` SET `kind` = '".$db->getEscaped($kind)."' WHERE `id` = ".(int) $partyId);
		$db->query();
	}

	/** Set a party's default billing/shipping address ids. */
	protected function setPartyDefaultAddresses($partyId, $billingId, $shippingId) {
		$db = KenedoPlatform::getDb();
		$db->setQuery("UPDATE `#__cbx_party` SET `default_billing_address_id` = ".(int) $billingId.", `default_shipping_address_id` = ".(int) $shippingId." WHERE `id` = ".(int) $partyId);
		$db->query();
	}

	/**
	 * Create a demo address for a party through the real address model. Returns its id.
	 *
	 * @return int
	 * @throws Exception
	 */
	protected function createDemoAddress($partyId, $label, $recipient, $organization, $line1, $city, $postal, $country, $subdivision) {
		$model = KenedoModel::getModel('ConfigboxModelAddress');

		$data = new stdClass();
		foreach ($model->getProperties() as $name => $prop) {
			if ($prop->getPropertyDefinition('storeExternally')) { continue; }
			$data->$name = $prop->getPropertyDefinition('default');
		}
		$data->id = 0;
		$data->party_id = (int) $partyId;
		$data->label = $label;
		$data->recipient_name = $recipient;
		$data->organization = $organization;
		$data->line1 = $line1;
		$data->city = $city;
		$data->postal_code = $postal;
		$data->country_code = $country;
		$data->subdivision_code = $subdivision;

		$model->prepareForStorage($data);
		$model->store($data);
		return (int) $data->id;
	}

	/**
	 * Build a real cart of the test product and freeze it into a quote/order through the real engine, then
	 * apply the demo overrides (status / paid / valid_until) that the freeze engine can't set on its own
	 * (it always starts a quote 'draft' and an order 'pending'). Returns a small descriptor.
	 *
	 * @param string $type 'quote'|'order'
	 * @param int    $authorPartyId
	 * @param int    $customerPartyId
	 * @param int    $billingAddressId
	 * @param int    $shippingAddressId
	 * @param int    $quantity
	 * @param array  $overrides {status?, paid?, valid_until?}
	 * @return array {type, id, number, status}
	 * @throws Exception
	 */
	protected function freezeDemoDoc($type, $authorPartyId, $customerPartyId, $billingAddressId, $shippingAddressId, $quantity, $overrides) {

		$cartId = $this->buildDemoCart($quantity);

		$spec = new stdClass();
		$spec->cartId = $cartId;
		$spec->targetType = $type;
		$spec->authorPartyId = (int) $authorPartyId;
		$spec->customerPartyId = (int) $customerPartyId;
		$spec->billingAddressId = (int) $billingAddressId;
		$spec->shippingAddressId = (int) $shippingAddressId;
		$spec->createdByPartyId = (int) $authorPartyId;
		$spec->source = 'native';
		if ($type === 'quote') {
			$spec->validUntil = KenedoTimeHelper::getFormattedOnly('+30 days', 'Y-m-d');
		}

		$docId = Commerce2FreezeService::freeze($spec);

		// Apply the demo status / paid / valid_until overrides directly on the frozen row.
		$db = KenedoPlatform::getDb();
		$table = ($type === 'quote') ? '#__cbx_quote' : '#__cbx_order';
		$sets = array();
		if (!empty($overrides['status'])) {
			$sets[] = "`status` = '".$db->getEscaped($overrides['status'])."'";
		}
		if ($type === 'order' && isset($overrides['paid'])) {
			$sets[] = "`paid` = ".((int) $overrides['paid']);
			if ((int) $overrides['paid'] === 1) {
				$sets[] = "`paid_on` = '".$db->getEscaped(KenedoTimeHelper::getFormattedOnly('now', 'datetime'))."'";
			}
		}
		if ($type === 'quote' && !empty($overrides['valid_until'])) {
			$sets[] = "`valid_until` = '".$db->getEscaped($overrides['valid_until'])."'";
		}
		if ($sets) {
			$db->setQuery("UPDATE `".$table."` SET ".implode(', ', $sets)." WHERE `id` = ".(int) $docId);
			$db->query();
		}

		$db->setQuery("SELECT ".($type === 'quote' ? '`quote_number`' : '`order_number`')." FROM `".$table."` WHERE `id` = ".(int) $docId);
		$number = (string) $db->loadResult();

		return array(
			'type'   => $type,
			'id'     => (int) $docId,
			'number' => $number,
			'status' => isset($overrides['status']) ? $overrides['status'] : ($type === 'quote' ? 'draft' : 'pending'),
		);
	}

	/**
	 * Build a finished legacy cart holding one position of the test product, for the freeze engine to consume.
	 * Returns the new cart id. Runs headless (no session user) → an anonymous cart, which freeze reads by id.
	 *
	 * @param int $quantity
	 * @return int
	 * @throws Exception
	 */
	protected function buildDemoCart($quantity) {
		$cartModel = KenedoModel::getModel('ConfigboxModelCart');
		$positionModel = KenedoModel::getModel('ConfigboxModelCartposition');

		// configbox_carts.user_id is FK'd to configbox_users; a headless request has no session user, so make
		// a temporary ConfigBox user first (exactly what cart::addProductToCart does before creating a cart).
		if (ConfigboxUserHelper::getUserId() == 0) {
			$tempUserId = ConfigboxUserHelper::createNewUser();
			ConfigboxUserHelper::setUserId($tempUserId);
		}

		$cartId = $cartModel->createCart();
		$positionId = $positionModel->createPosition($cartId, $this->getProductId());
		$edit = array('finished' => 1);
		if ((int) $quantity > 1) {
			$edit['quantity'] = (int) $quantity;
		}
		$positionModel->editPosition($positionId, $edit);

		return (int) $cartId;
	}

	// --- Commerce 2 helpers ---------------------------------------------------------------------

	/**
	 * The CMS (platform) user id behind a ConfigBox account e-mail, or 0. Commerce 2 parties key off the
	 * platform user id (not the ConfigBox user id), matching ConfigboxCommerce2Party.
	 *
	 * @param string $email
	 * @return int
	 */
	protected function platformUserIdForEmail($email) {
		$userId = ($email !== '') ? ConfigboxUserHelper::getUserIdByEmail($email) : 0;
		if (!$userId) {
			return 0;
		}
		$user = ConfigboxUserHelper::getUser($userId, NULL, false);
		return ($user && !empty($user->platform_user_id)) ? (int) $user->platform_user_id : 0;
	}

	/**
	 * Resolve the cbx_party id for an e-mail's CMS user without creating one (0 if absent).
	 *
	 * @param string $email
	 * @return int
	 */
	protected function partyIdForEmail($email) {
		$platformUserId = $this->platformUserIdForEmail($email);
		if (!$platformUserId) {
			return 0;
		}
		$partyId = ConfigboxCommerce2Party::getPartyIdByPlatformUserId($platformUserId);
		return $partyId ? (int) $partyId : 0;
	}

	/**
	 * Ensure a person-party exists for a given platform user id, creating one the same way the storefront
	 * does lazily (ConfigboxModelParty store), and return its id. Idempotent.
	 *
	 * @param int    $platformUserId
	 * @param string $email  used only as a display-name fallback
	 * @return int
	 * @throws Exception on a storage failure
	 */
	protected function ensurePartyForPlatformUser($platformUserId, $email) {

		$existing = ConfigboxCommerce2Party::getPartyIdByPlatformUserId($platformUserId);
		if ($existing) {
			return (int) $existing;
		}

		$model = KenedoModel::getModel('ConfigboxModelParty');

		$data = new stdClass();
		foreach ($model->getProperties() as $name => $prop) {
			if ($prop->getPropertyDefinition('storeExternally')) {
				continue;
			}
			$data->$name = $prop->getPropertyDefinition('default');
		}

		$data->id = 0;
		$data->kind = 'person';
		$data->display_name = ($email !== '') ? $email : null; // model fills a placeholder if null
		$data->platform_user_id = (string) $platformUserId;
		$data->is_anonymous = 0;

		$model->prepareForStorage($data);
		$model->store($data);

		return (int) $data->id;
	}

	// --------------------------------------------------------------------------------------------
	// Product-list E2E tasks
	//
	// These support the product-list spec, which drives the admin UI to create a product and a list
	// and assign one to the other. The parts that are NOT the point of those UI assertions - creating a
	// Joomla menu item to a list, making a product configurable, reading back state, and teardown - live
	// here so the spec stays focused on the behaviour it asserts.
	// --------------------------------------------------------------------------------------------

	/**
	 * Create a product-list, a product, and assign the product to the list — all in one call, directly
	 * (no admin UI). Used by the front-end product-list spec to provision its scenario. Titles must
	 * start with PRODUCT_LIST_E2E_MARKER so teardown can find them. Idempotent by title: re-using the
	 * same titles returns the existing rows.
	 *
	 * Params: list_title (required), product_title (required).
	 * Returns: {listId, productId}.
	 */
	public function createListWithProduct() {
		if (!$this->guard()) { return; }

		$listTitle    = KRequest::getString('list_title', '');
		$productTitle = KRequest::getString('product_title', '');

		if ($listTitle === '' || $productTitle === '') {
			$this->refuse(400, 'MISSING_PARAMETER', 'list_title and product_title are required.');
			return;
		}

		try {
			$languages = $this->getPublishedLanguageTags();

			$listId    = $this->ensureList($listTitle, $languages);
			$productId = $this->ensureProduct($productTitle, $languages);
			$this->ensureListAssignment($listId, $productId);

			ConfigboxCacheHelper::purgeCache();
			$this->sendJson(array('success' => true, 'listId' => $listId, 'productId' => $productId));
		}
		catch (Exception $e) {
			KLog::logException($e);
			$this->refuse(500, 'INTERNAL_ERROR', $e->getMessage());
		}
	}

	/**
	 * Look up a product-list by its (English) title. Used by the spec to resolve the id of the list it
	 * just created through the admin form. Returns {id, title} or success=false.
	 */
	public function getListByTitle() {
		if (!$this->guard()) { return; }

		$title = KRequest::getString('title', '');
		$listId = $title ? $this->findListIdByTitle($title) : 0;

		if (!$listId) {
			// A presence read: an unknown title is an answer, not a failure.
			$this->sendJson(array('list' => null));
			return;
		}

		$this->sendJson(array('success' => true, 'list' => array('id' => $listId, 'title' => $title)));
	}

	/**
	 * Look up a product by its (English) title. Mirror of getListByTitle for the product the spec
	 * creates through the admin form. Returns {id, title} or success=false.
	 */
	public function getProductByTitle() {
		if (!$this->guard()) { return; }

		$title = KRequest::getString('title', '');
		$productId = $title ? $this->findStringKey(self::STR_PRODUCT_TITLE, $title) : 0;

		if (!$productId) {
			// A presence read: an unknown title is an answer, not a failure.
			$this->sendJson(array('product' => null));
			return;
		}

		$this->sendJson(array('success' => true, 'product' => array('id' => $productId, 'title' => $title)));
	}

	/**
	 * Return the product ids assigned to a given list (rows in the list<->product xref). The spec uses
	 * this to assert that saving the admin form actually persisted the assignment.
	 */
	/**
	 * Counts the rows the copy recursion creates, so a spec can assert that a failed copy left NOTHING
	 * behind at any depth - not just that the top-level record is absent.
	 *
	 * Copy recurses product -> pages -> questions. Checking only the product would pass even if a
	 * half-finished page or question had survived a broken rollback, which is precisely the failure
	 * this is here to catch.
	 */
	public function getCopyDepthCounts() {
		if (!$this->guard()) { return; }

		$db = KenedoPlatform::getDb();

		$counts = array();

		foreach (array('products' => '#__configbox_products', 'pages' => '#__configbox_pages', 'questions' => '#__configbox_questions') as $key => $table) {
			$db->setQuery("SELECT COUNT(*) FROM `".$table."`");
			$counts[$key] = (int) $db->loadResult();
		}

		$this->sendJson(array('success' => true, 'counts' => $counts));
	}

	/**
	 * Makes every INSERT into `#__configbox_questions` fail, so a spec can force a failure DEEP IN THE
	 * COPY RECURSION - at product -> page -> question, two levels below the task the caller invoked.
	 *
	 * WHY A TRIGGER. Nothing in the shipped data can fail there naturally: only the currencies table
	 * has a unique constraint and it is a top-level model, customization models cannot shadow stock
	 * ones (KenedoModel::getModel prefers the regular path), and the child models have no NOT NULL
	 * column a copy would leave empty. A trigger is the only way to induce the real thing - a genuine
	 * DB failure inside a child model's own copy() - rather than a simulation of it.
	 *
	 * Safe because a background session runs against its own database (see WORKTREE-SITE.md); it is
	 * still scoped to one spec, which removes it in a finally.
	 *
	 * @see removeChildCopyFailure()
	 */
	public function installChildCopyFailure() {
		if (!$this->guard()) { return; }

		$db = KenedoPlatform::getDb();

		$db->setQuery("DROP TRIGGER IF EXISTS `cb_e2e_fail_question_insert`");
		$db->query();

		$db->setQuery("
			CREATE TRIGGER `cb_e2e_fail_question_insert` BEFORE INSERT ON `#__configbox_questions`
			FOR EACH ROW SIGNAL SQLSTATE '45000'
			SET MESSAGE_TEXT = 'cb-e2e induced child copy failure'");
		$db->query();

		$this->sendJson(array('success' => true, 'installed' => true));
	}

	/**
	 * Removes the trigger installed by installChildCopyFailure(). Safe to call when none is installed.
	 */
	public function removeChildCopyFailure() {
		if (!$this->guard()) { return; }

		$db = KenedoPlatform::getDb();
		$db->setQuery("DROP TRIGGER IF EXISTS `cb_e2e_fail_question_insert`");
		$db->query();

		$this->sendJson(array('success' => true, 'installed' => false));
	}

	public function getListAssignments() {
		if (!$this->guard()) { return; }

		$listId = KRequest::getInt('list_id', 0);
		if (!$listId) {
			$this->refuse(400, 'MISSING_PARAMETER', 'list_id is required.');
			return;
		}

		$db = KenedoPlatform::getDb();
		$db->setQuery("SELECT `product_id` FROM `#__configbox_xref_list_product` WHERE `list_id` = " . (int) $listId . " ORDER BY `product_id`");
		$productIds = array_map('intval', $db->loadResultList());

		$this->sendJson(array('success' => true, 'listId' => $listId, 'productIds' => $productIds));
	}

	/**
	 * Make a product configurable by giving it a configurator page with one question - the same shape as
	 * the main fixture, but on an arbitrary product id. A product with at least one page renders a
	 * "Configure" button in a product list, which the spec then clicks.
	 *
	 * Idempotent: if the product already has an E2E configurator page (our marker), returns it as-is.
	 */
	public function addConfiguratorToProduct() {
		if (!$this->guard()) { return; }

		$productId = KRequest::getInt('product_id', 0);
		if (!$productId) {
			$this->refuse(400, 'MISSING_PARAMETER', 'product_id is required.');
			return;
		}

		try {
			$languages = $this->getPublishedLanguageTags();
			$db = KenedoPlatform::getDb();

			// Already added? Detect our marker page on this product.
			$db->setQuery("SELECT `id` FROM `#__configbox_pages`
				WHERE `product_id` = " . (int) $productId . " AND `css_classes` = '" . $db->getEscaped(self::FIXTURE_MARKER) . "' ORDER BY `id` LIMIT 1");
			$pageId = (int) $db->loadResult();

			if (!$pageId) {
				$db->setQuery("SELECT COALESCE(MAX(`ordering`),0) FROM `#__configbox_pages` WHERE `product_id` = " . (int) $productId);
				$pageOrdering = (int) $db->loadResult() + 10;

				$db->setQuery("INSERT INTO `#__configbox_pages` (`product_id`, `published`, `ordering`, `css_classes`, `visualization_view`, `layoutname`)
					VALUES (" . (int) $productId . ", '1', " . $pageOrdering . ", '" . $db->getEscaped(self::FIXTURE_MARKER) . "', '', '')");
				$db->query();
				$pageId = (int) $db->insertid();

				$this->setLabel(self::STR_PAGE_NAME, $pageId, 'E2E Configurator Page', $languages);
				$this->setLabel(self::STR_PAGE_SEF, $pageId, 'e2e-configurator-page', $languages);

				$this->createQuestion($pageId, 'textbox', 10, 'E2E Configurable Question', $languages);
			}

			ConfigboxCacheHelper::purgeCache();
			$this->sendJson(array('success' => true, 'productId' => $productId, 'pageId' => $pageId));
		}
		catch (Exception $e) {
			KLog::logException($e);
			$this->refuse(500, 'INTERNAL_ERROR', $e->getMessage());
		}
	}

	/**
	 * Create a published Joomla menu item that points at a product list, so the list is reachable on the
	 * front end under a real SEF URL. Uses Joomla's Menu table (not raw SQL) so the nested-set tree
	 * (lft/rgt/level/path) is rebuilt correctly. Idempotent by alias - returns the existing item if the
	 * alias is already taken.
	 *
	 * Params: list_id (required), title (required), menutype (optional, default mainmenu-en),
	 *         language (optional, default '*').
	 * Returns: {id, alias, menutype, link}.
	 */
	public function createProductListMenuItem() {
		if (!$this->guard()) { return; }

		$listId   = KRequest::getInt('list_id', 0);
		$title    = KRequest::getString('title', '');
		$menutype = KRequest::getString('menutype', 'mainmenu-en');
		$language = KRequest::getString('language', '*');

		if (!$listId || $title === '') {
			$this->refuse(400, 'MISSING_PARAMETER', 'list_id and title are required.');
			return;
		}

		try {
			$alias = $this->slugify($title);
			$link  = 'index.php?option=com_configbox&view=productlist&list_id=' . (int) $listId;

			/** @var \Joomla\CMS\Table\Nested $table */
			$table = \Joomla\CMS\Table\Table::getInstance('Menu');

			// Idempotent: reuse an existing item with the same alias in this menutype.
			if ($table->load(array('alias' => $alias, 'menutype' => $menutype))) {
				$this->sendJson(array('success' => true, 'created' => false, 'menuItem' => array(
					'id' => (int) $table->id, 'alias' => $table->alias, 'menutype' => $table->menutype, 'link' => $table->link,
				)));
				return;
			}

			$componentId = $this->getConfigboxComponentId();

			$data = array(
				'menutype'     => $menutype,
				'title'        => $title,
				'alias'        => $alias,
				'link'         => $link,
				'type'         => 'component',
				'component_id' => $componentId,
				'published'    => 1,
				'parent_id'    => 1,
				'language'     => $language,
				'access'       => 1,
				'params'       => '{"menu_text":1,"show_page_heading":1}',
			);

			// setLocation + bind + check + store keeps the nested set consistent.
			$table->setLocation(1, 'last-child');
			if (!$table->bind($data) || !$table->check() || !$table->store()) {
				throw new Exception('Menu table store failed: ' . $table->getError());
			}

			// A new menu item requires a menu cache clear before routing/SEF sees it.
			$this->cleanJoomlaMenuCache();

			$this->sendJson(array('success' => true, 'created' => true, 'menuItem' => array(
				'id' => (int) $table->id, 'alias' => $table->alias, 'menutype' => $table->menutype, 'link' => $table->link,
			)));
		}
		catch (Exception $e) {
			KLog::logException($e);
			$this->refuse(500, 'INTERNAL_ERROR', $e->getMessage());
		}
	}

	/**
	 * Delete a Joomla menu item by id (product-list E2E teardown). Uses the Menu table so the nested set
	 * is repaired after removal.
	 */
	public function deleteMenuItem() {
		if (!$this->guard()) { return; }

		$id = KRequest::getInt('id', 0);
		if (!$id) {
			$this->refuse(400, 'MISSING_PARAMETER', 'id is required.');
			return;
		}

		try {
			/** @var \Joomla\CMS\Table\Nested $table */
			$table = \Joomla\CMS\Table\Table::getInstance('Menu');
			$deleted = $table->delete($id);
			$this->cleanJoomlaMenuCache();
			$this->sendJson(array('deleted' => (bool) $deleted, 'deletedId' => $id));
		}
		catch (Exception $e) {
			KLog::logException($e);
			$this->refuse(500, 'INTERNAL_ERROR', $e->getMessage());
		}
	}

	/**
	 * Build a FULL configurator product for a frontend click-through: a product (with a base price) and a
	 * product list it is assigned to, a configurator page carrying one question of every question type
	 * (with the type-specific properties that `appliesWhen` requires filled and a couple of optional ones
	 * exercised), predefined answers with a designated default for the answer-taking types, a couple of
	 * rules, a price-calculation formula attached to one question, and a published Joomla menu item to the
	 * list. Idempotent by title (reuses an existing build; pass `rebuild=1` to tear it down and recreate).
	 *
	 * Params: list_title, product_title (both must start with PRODUCT_LIST_E2E_MARKER), optional rebuild.
	 * Returns a rich descriptor the frontend spec drives.
	 */
	public function buildFullProduct() {
		if (!$this->guard()) { return; }

		$listTitle    = KRequest::getString('list_title', '');
		$productTitle = KRequest::getString('product_title', '');
		$rebuild      = KRequest::getInt('rebuild', 0);

		if (strpos($listTitle, self::PRODUCT_LIST_E2E_MARKER) !== 0 || strpos($productTitle, self::PRODUCT_LIST_E2E_MARKER) !== 0) {
			$this->refuse(400, 'MISSING_PARAMETER',
				'list_title and product_title are required and must start with "' . self::PRODUCT_LIST_E2E_MARKER . '".');
			return;
		}

		try {
			$languages = $this->getPublishedLanguageTags();

			// If asked to rebuild, remove any prior product with this title first (fresh structure).
			if ($rebuild) {
				$existingProductId = $this->findStringKey(self::STR_PRODUCT_TITLE, $productTitle);
				if ($existingProductId) {
					$this->deleteProductStructure($existingProductId);
				}
			}

			$listId    = $this->ensureList($listTitle, $languages);
			$productId = $this->ensureProduct($productTitle, $languages);
			$this->ensureListAssignment($listId, $productId);

			// Give the product a base price so the front end shows a running total that answers move.
			$db = KenedoPlatform::getDb();
			$db->setQuery("UPDATE `#__configbox_products` SET `baseprice` = '100.0000' WHERE `id` = " . (int) $productId . " AND `baseprice` = '0.0000'");
			$db->query();

			// Reuse an existing marker page on this product, or make one.
			$db->setQuery("SELECT `id` FROM `#__configbox_pages`
				WHERE `product_id` = " . (int) $productId . " AND `css_classes` = '" . $db->getEscaped(self::FIXTURE_MARKER) . "' ORDER BY `id` LIMIT 1");
			$pageId = (int) $db->loadResult();

			$alreadyBuilt = false;
			if ($pageId) {
				// Already has our page + questions -> return as-is (idempotent).
				$db->setQuery("SELECT COUNT(*) FROM `#__configbox_questions` WHERE `page_id` = " . (int) $pageId);
				$alreadyBuilt = ((int) $db->loadResult() > 0);
			}

			if (!$alreadyBuilt) {
				$db->setQuery("SELECT COALESCE(MAX(`ordering`),0) FROM `#__configbox_pages` WHERE `product_id` = " . (int) $productId);
				$pageOrdering = (int) $db->loadResult() + 10;
				$db->setQuery("INSERT INTO `#__configbox_pages` (`product_id`, `published`, `ordering`, `css_classes`, `visualization_view`, `layoutname`)
					VALUES (" . (int) $productId . ", '1', " . $pageOrdering . ", '" . $db->getEscaped(self::FIXTURE_MARKER) . "', '', '')");
				$db->query();
				$pageId = (int) $db->insertid();
				$this->setLabel(self::STR_PAGE_NAME, $pageId, 'E2E Full Page', $languages);
				$this->setLabel(self::STR_PAGE_SEF, $pageId, 'e2e-full-page', $languages);

				$questions = $this->createAllQuestionTypes($pageId, $productId, $languages);
				$rulesInfo = $this->addRulesAndCalculation($questions, $productId, $languages);
			}
			else {
				$questions = $this->describeQuestions($pageId);
				$rulesInfo = $this->describeRules($questions);
			}

			// Publish a Joomla menu item to the list so the front end can reach it.
			$menuItem = $this->ensureProductListMenuItem($listId, $listTitle);

			ConfigboxCacheHelper::purgeCache();

			$this->sendJson(array(
				'success'     => true,
				'listId'      => $listId,
				'productId'   => $productId,
				'pageId'      => $pageId,
				'menuItem'    => $menuItem,
				'questions'   => $questions,
				'rules'       => $rulesInfo['rules'],
				'calculation' => $rulesInfo['calculation'],
			));
		}
		catch (Exception $e) {
			KLog::logException($e);
			$this->refuse(500, 'INTERNAL_ERROR', $e->getMessage());
		}
	}

	/**
	 * Create one question of every question type on the page, filling the type-specific properties that
	 * the property definitions require via `appliesWhen`, and adding predefined answers (one flagged as
	 * default) for the answer-taking types (checkbox / radiobuttons / dropdown / images). Returns a list
	 * of question descriptors.
	 *
	 * @param int      $pageId
	 * @param int      $productId
	 * @param string[] $languages
	 * @return array[]
	 */
	protected function createAllQuestionTypes($pageId, $productId, $languages) {

		$db = KenedoPlatform::getDb();

		// The answer-taking types (see adminquestions 'assignments' appliesWhen).
		$answerTypes = array('checkbox', 'radiobuttons', 'dropdown', 'images');

		// type => [label, per-type column overrides applied after the baseline INSERT, #answers to add,
		//          optional 'required'=>true to make the question a mandatory selection]
		$plan = array(
			'textbox'        => array('label' => 'E2E Text Box',        'cols' => array('input_restriction' => 'integer', 'set_min_value' => 'static', 'minval' => '0', 'show_unit' => '1'), 'answers' => 0, 'unit' => 'cm', 'required' => true),
			'textarea'       => array('label' => 'E2E Text Area',       'cols' => array(), 'answers' => 0),
			'checkbox'       => array('label' => 'E2E Checkbox',        'cols' => array(), 'answers' => 2),
			'radiobuttons'   => array('label' => 'E2E Radio Buttons',   'cols' => array(), 'answers' => 3),
			'dropdown'       => array('label' => 'E2E Dropdown',        'cols' => array(), 'answers' => 3),
			'upload'         => array('label' => 'E2E Upload',          'cols' => array('upload_extensions' => 'png, jpg, jpeg', 'upload_size_mb' => '2'), 'answers' => 0),
			'calendar'       => array('label' => 'E2E Calendar',        'cols' => array('calendar_first_day' => 'monday', 'calendar_validation_type_min' => 'days', 'calendar_days_min' => '1', 'calendar_validation_type_max' => 'days', 'calendar_days_max' => '30'), 'answers' => 0),
			'colorpicker'    => array('label' => 'E2E Color Picker',    'cols' => array('default_value' => '#3366cc'), 'answers' => 0),
			'ralcolorpicker' => array('label' => 'E2E RAL Color',       'cols' => array(), 'answers' => 0),
			'images'         => array('label' => 'E2E Image Choice',    'cols' => array(), 'answers' => 2),
			'slider'         => array('label' => 'E2E Slider',          'cols' => array('slider_steps' => '5', 'default_value' => '10'), 'answers' => 0),
			'choices'        => array('label' => 'E2E Choices',         'cols' => array('choices' => "Small\nMedium\nLarge"), 'answers' => 0),
		);

		// The CUSTOM question type, included only when this store can actually render it.
		//
		// `dimensions` comes from the customization the suite installs (tests/fixtures/customization).
		// Seeding it unconditionally would break every frontend spec on a store without that
		// customization: ConfigboxViewConfiguratorpage instantiates
		// ConfigboxViewQuestion_<Ucfirst(type)> for each question, and a missing view class throws, so
		// the whole configurator page would fail rather than just this one question.
		//
		// The view file is the right thing to test for — the type class alone makes the engine work
		// but leaves the page unrenderable, which is exactly the half-installed state to avoid.
		$dimensionsView = KenedoPlatform::p()->getDirCustomization() . '/views/question_dimensions/view.html.php';

		// Defensive: php-fpm workers are long-lived and PHP caches stat results per process, so a
		// worker that checked this path before the customization existed could keep answering "no".
		// (The delay actually measured here was DDEV's host→container sync rather than this cache —
		// the installer waits that out on its side — but the cache is a real hazard for the same
		// install-then-immediately-ask pattern, and clearing one path costs nothing.)
		clearstatcache(true, $dimensionsView);

		if (is_file($dimensionsView)) {
			// `unit` is TRANSLATABLE (string type 54), not a column — it goes in the plan's own `unit`
			// key, which setLabel() handles, not in `cols`, which is written straight into the INSERT.
			// `show_unit` IS a column, and it is what makes the unit apply: the admin form gates the
			// unit field on it (`appliesWhen` in models/adminquestions.php), so seeding a unit string
			// without it leaves a question whose unit an operator can neither see nor edit.
			$plan['dimensions'] = array(
				'label'   => 'E2E Dimensions',
				'cols'    => array('show_unit' => '1'),
				'answers' => 0,
				'unit'    => 'mm',
			);
		}

		$questions = array();
		$ordering = 10;

		// One question carries an illustration, so the decoration path is covered at all.
		//
		// It was not, and that is how `elementImageSrc` came to be declared, read by
		// views/question/tmpl/question_decoration.php and assigned by nothing anywhere — every
		// question image on every site rendered with an empty src, and no fixture had an el_image
		// to notice it with. The first type in the plan gets one.
		$decorationImage = $this->ensureQuestionDecorationImage();
		$decorationQuestionId = 0;

		foreach ($plan as $type => $spec) {

			$elImage = ($decorationQuestionId === 0) ? $decorationImage : '';
			$questionId = $this->createQuestion($pageId, $type, $ordering, $spec['label'], $languages, $elImage);

			if ($elImage !== '') {
				$decorationQuestionId = $questionId;
			}

			$ordering += 10;

			// Apply the type-specific column values (all have safe defaults, so only overrides are set).
			if (!empty($spec['cols'])) {
				$sets = array();
				foreach ($spec['cols'] as $col => $val) {
					$sets[] = "`" . $col . "` = '" . $db->getEscaped($val) . "'";
				}
				$db->setQuery("UPDATE `#__configbox_questions` SET " . implode(', ', $sets) . " WHERE `id` = " . (int) $questionId);
				$db->query();
			}

			// Translatable unit (langType 54) if this type shows a unit.
			if (!empty($spec['unit'])) {
				$this->setLabel(54, $questionId, $spec['unit'], $languages);
			}

			// Mark the question required if the plan says so (a required, applying, unanswered question
			// blocks add-to-cart — see cartposition::getMissingSelections).
			$required = !empty($spec['required']);
			if ($required) {
				$db->setQuery("UPDATE `#__configbox_questions` SET `required` = 1 WHERE `id` = " . (int) $questionId);
				$db->query();
			}

			// Add predefined answers (one default) for answer-taking types.
			$answerIds = array();
			$defaultAnswerId = 0;
			if (in_array($type, $answerTypes, true) && $spec['answers'] > 0) {
				for ($i = 1; $i <= $spec['answers']; $i++) {
					$answerId = $this->createOption($questionId, $i * 10, $spec['label'] . ' Answer ' . $i, $languages);
					// Give each answer a small surcharge so picking one moves the total.
					$db->setQuery("UPDATE `#__configbox_answers` SET `price` = '" . (5 * $i) . ".0000' WHERE `id` = " . (int) $answerId);
					$db->query();
					$answerIds[] = $answerId;
				}
				// Designate the first answer as the default.
				$defaultAnswerId = $answerIds[0];
				$db->setQuery("UPDATE `#__configbox_answers` SET `default` = '1' WHERE `id` = " . (int) $defaultAnswerId);
				$db->query();
			}

			$questions[] = array(
				'id'              => $questionId,
				'type'            => $type,
				'label'           => $spec['label'],
				'answerIds'       => $answerIds,
				'defaultAnswerId' => $defaultAnswerId,
				'required'        => $required,
				// '' for every question but the one carrying the illustration.
				'decorationImage' => ($questionId === $decorationQuestionId) ? $decorationImage : '',
			);
		}

		return $questions;
	}

	/**
	 * Put a question-decoration image in the data store and return its file name.
	 *
	 * The record stores only the name; `el_image_href` is derived from it against
	 * <data store>/public/question_decorations, so the FILE has to exist or the rendered src is a
	 * URL that 404s — which would make a decoration spec pass on the markup and fail on the asset.
	 *
	 * A literal 8x8 PNG rather than a GD call: the fixture must not depend on the GD extension,
	 * and the bytes are what the assertion is about, not the picture.
	 *
	 * @return string The file name, or '' when the directory could not be written (the caller then
	 *                simply builds questions without an illustration rather than failing the build).
	 */
	protected function ensureQuestionDecorationImage() {

		$dir = KenedoPlatform::p()->getDirDataStore() . '/public/question_decorations';
		$fileName = 'e2e-question-decoration.png';
		$path = $dir . '/' . $fileName;

		if (is_file($path)) {
			return $fileName;
		}

		if (!is_dir($dir) && !mkdir($dir, 0777, true) && !is_dir($dir)) {
			KLog::log('Could not create "' . $dir . '" for the E2E question decoration image.', 'warning');
			return '';
		}

		$png = base64_decode(
			'iVBORw0KGgoAAAANSUhEUgAAAAgAAAAICAYAAADED76LAAAAG0lEQVQoz2NkYPjPQApgYhg'
			. 'FowaMGjBqwCgAAAzOAQF0/HpBAAAAAElFTkSuQmCC'
		);

		if (@file_put_contents($path, $png) === false) {
			KLog::log('Could not write the E2E question decoration image to "' . $path . '".', 'warning');
			return '';
		}

		return $fileName;
	}

	/**
	 * Set up several show/hide rules across the built questions and a price-calculation formula, and
	 * REMEMBER each rule so the spec can assert it later (the returned descriptors carry the target
	 * question, a human-readable description, the exact stored rule JSON, and — for the deterministic
	 * on-load assertions — whether the rule applies with no selections made yet).
	 *
	 * Each rule is a single QuestionProperty condition of the form
	 *   { type:'QuestionProperty', questionId:<subject>, field:<...>, operator:<...>, value:<...> }
	 * chosen to exercise a range of operators on the `selected` field (==/!= on an answer, >=/< on a number) and to have
	 * a KNOWN applies-on-load state (rules that reference an answer/entry are non-applying until selected;
	 * a "!=" against a specific answer applies on load because nothing is selected yet).
	 *
	 * @param array[]  $questions descriptors from createAllQuestionTypes()
	 * @param int      $productId
	 * @param string[] $languages
	 * @return array[] the remembered rule descriptors (also the calculation info under 'calculation')
	 */
	protected function addRulesAndCalculation($questions, $productId, $languages) {

		$db = KenedoPlatform::getDb();

		$byType = array();
		foreach ($questions as $q) {
			$byType[$q['type']] = $q;
		}

		$rules = array();

		/**
		 * Store a single-condition rule on $target and remember it.
		 *
		 * @param array  $target       question descriptor the rule is stored ON (this question shows/hides)
		 * @param array  $subject      question descriptor the condition READS (the trigger)
		 * @param string $field        a rule field of the subject, normally 'selected'
		 * @param string $operator     '=='/'!='/'>='/'<' …
		 * @param string $value        comparison value
		 * @param string $description  human-readable summary
		 * @param bool   $appliesOnLoad whether the rule is true with NO selections made (server render on load)
		 */
		$makeRule = function($target, $subject, $field, $operator, $value, $description, $appliesOnLoad) use ($db, &$rules) {
			$rule = array(array(
				'type'       => 'QuestionProperty',
				'questionId' => (int) $subject['id'],
				'field'      => $field,
				'operator'   => $operator,
				'value'      => (string) $value,
			));
			$json = json_encode($rule);
			$db->setQuery("UPDATE `#__configbox_questions` SET `rules` = '" . $db->getEscaped($json) . "' WHERE `id` = " . (int) $target['id']);
			$db->query();

			$rules[] = array(
				'targetQuestionId'  => (int) $target['id'],
				'targetType'        => $target['type'],
				'subjectQuestionId' => (int) $subject['id'],
				'subjectType'       => $subject['type'],
				'field'             => $field,
				'operator'          => $operator,
				'value'             => (string) $value,
				'description'       => $description,
				'appliesOnLoad'     => (bool) $appliesOnLoad,
				'rule'              => $rule,
			);
		};

		// Rule 1: dropdown shows when the radio's FIRST answer is selected. That answer is the radio's
		// default, so this APPLIES on load.
		if (isset($byType['radiobuttons'], $byType['dropdown']) && !empty($byType['radiobuttons']['answerIds'])) {
			$makeRule(
				$byType['dropdown'], $byType['radiobuttons'], 'selected', '==', $byType['radiobuttons']['answerIds'][0],
				'Show the dropdown when the radio\'s first answer is selected', true
			);
		}

		// Rule 2: checkbox shows when the slider value is >= 5. No slider selection on load -> does NOT apply.
		if (isset($byType['slider'], $byType['checkbox'])) {
			$makeRule(
				$byType['checkbox'], $byType['slider'], 'selected', '>=', '5',
				'Show the checkbox when the slider value is at least 5', false
			);
		}

		// Rule 3: textarea shows when the radio's SECOND answer is NOT selected. With nothing selected the
		// "!=" is true -> APPLIES on load.
		if (isset($byType['radiobuttons'], $byType['textarea']) && count($byType['radiobuttons']['answerIds']) >= 2) {
			$makeRule(
				$byType['textarea'], $byType['radiobuttons'], 'selected', '!=', $byType['radiobuttons']['answerIds'][1],
				'Show the textarea unless the radio\'s second answer is selected', true
			);
		}

		// Rule 4: images question shows when the dropdown's LAST answer is selected. Nothing selected on
		// load -> does NOT apply.
		if (isset($byType['dropdown'], $byType['images']) && !empty($byType['dropdown']['answerIds'])) {
			$lastDropdownAnswer = $byType['dropdown']['answerIds'][count($byType['dropdown']['answerIds']) - 1];
			$makeRule(
				$byType['images'], $byType['dropdown'], 'selected', '==', $lastDropdownAnswer,
				'Show the images question when the dropdown\'s last answer is selected', false
			);
		}

		// --- Price calculation (formula): slider price = slider value * 3. ---
		$calculation = null;
		if (isset($byType['slider'])) {
			$slider = $byType['slider'];

			// A calculation row (type=formula) + its formula terms.
			$db->setQuery("INSERT INTO `#__configbox_calculations` (`name`, `type`, `product_id`)
				VALUES ('" . $db->getEscaped(self::FIXTURE_MARKER . ' slider price') . "', 'formula', " . (int) $productId . ")");
			$db->query();
			$calcId = (int) $db->insertid();

			$formula = array(
				array('type' => 'QuestionProperty', 'questionId' => (int) $slider['id'], 'field' => 'selected', 'fallbackValue' => '0'),
				array('type' => 'operator',         'value' => '*'),
				array('type' => 'number',           'value' => '3'),
			);
			$db->setQuery("INSERT INTO `#__configbox_calculation_formulas` (`id`, `calc`) VALUES (" . (int) $calcId . ", '" . $db->getEscaped(json_encode($formula)) . "')");
			$db->query();

			// Attach the calculation to the slider question's regular price.
			$db->setQuery("UPDATE `#__configbox_questions` SET `calcmodel` = " . (int) $calcId . " WHERE `id` = " . (int) $slider['id']);
			$db->query();

			$calculation = array(
				'calcId'           => $calcId,
				'attachedToId'     => (int) $slider['id'],
				'description'      => 'Slider regular price = slider value * 3',
				'formula'          => $formula,
			);
		}

		return array('rules' => $rules, 'calculation' => $calculation);
	}

	/**
	 * Describe the questions already present on a built page (idempotent-return path). Mirrors the shape
	 * createAllQuestionTypes() returns, reading answers + default back from the DB.
	 *
	 * @param int $pageId
	 * @return array[]
	 */
	protected function describeQuestions($pageId) {

		$db = KenedoPlatform::getDb();

		$db->setQuery("SELECT `id`, `question_type`, `required`, `el_image` FROM `#__configbox_questions` WHERE `page_id` = " . (int) $pageId . " ORDER BY `ordering`");
		$rows = $db->loadAssocList();

		$questions = array();
		foreach ($rows as $row) {
			$qid = (int) $row['id'];
			$db->setQuery("SELECT `id` FROM `#__configbox_answers` WHERE `question_id` = " . $qid . " ORDER BY `ordering`");
			$answerIds = array_map('intval', $db->loadResultList());

			$db->setQuery("SELECT `id` FROM `#__configbox_answers` WHERE `question_id` = " . $qid . " AND `default` = '1' LIMIT 1");
			$defaultAnswerId = (int) $db->loadResult();

			$questions[] = array(
				'id'              => $qid,
				'type'            => $row['question_type'],
				'label'           => ConfigboxCacheHelper::getTranslation('#__configbox_strings', self::STR_QUESTION_LABEL, $qid),
				'answerIds'       => $answerIds,
				'defaultAnswerId' => $defaultAnswerId,
				'required'        => (bool) $row['required'],
				// Reported here too, not only on a fresh build: a reused fixture must describe the
				// same shape, or a spec passes on a rebuild and fails on the very next run.
				'decorationImage' => (string) $row['el_image'],
			);
		}

		return $questions;
	}

	/**
	 * Read the rules + calculation of an already-built product back from the DB (idempotent-return path),
	 * reconstructing the same descriptor shape addRulesAndCalculation() returns. The remembered
	 * "appliesOnLoad" flag is re-derived from the operator/field the same way the builder decided it.
	 *
	 * @param array[] $questions descriptors from describeQuestions()
	 * @return array{rules: array[], calculation: array|null}
	 */
	protected function describeRules($questions) {

		$db = KenedoPlatform::getDb();

		$byId = array();
		foreach ($questions as $q) {
			$byId[$q['id']] = $q;
		}

		$rules = array();
		foreach ($questions as $target) {
			$db->setQuery("SELECT `rules` FROM `#__configbox_questions` WHERE `id` = " . (int) $target['id']);
			$raw = (string) $db->loadResult();
			if ($raw === '' || $raw === '[]') {
				continue;
			}
			$decoded = json_decode($raw, true);
			if (!is_array($decoded) || empty($decoded[0]) || ($decoded[0]['type'] ?? '') !== 'QuestionProperty') {
				continue;
			}
			$cond      = $decoded[0];
			$subjectId = (int) ($cond['questionId'] ?? 0);
			$subject   = $byId[$subjectId] ?? array('id' => $subjectId, 'type' => 'unknown');
			$field     = (string) ($cond['field'] ?? '');
			$operator  = (string) ($cond['operator'] ?? '');
			$value     = (string) ($cond['value'] ?? '');

			// With no selections made, an answer/entry field is empty: an "==" against a non-empty value is
			// false (does not apply); a "!=" against a non-empty value is true (applies).
			$appliesOnLoad = ($operator === '!=' && $value !== '');

			$rules[] = array(
				'targetQuestionId'  => (int) $target['id'],
				'targetType'        => $target['type'],
				'subjectQuestionId' => $subjectId,
				'subjectType'       => $subject['type'],
				'field'             => $field,
				'operator'          => $operator,
				'value'             => $value,
				'description'       => 'Stored rule on ' . $target['type'],
				'appliesOnLoad'     => $appliesOnLoad,
				'rule'              => $decoded,
			);
		}

		// The calculation attached to the slider (if any).
		$calculation = null;
		$db->setQuery("SELECT q.`calcmodel`, f.`calc` FROM `#__configbox_questions` q
			LEFT JOIN `#__configbox_calculation_formulas` f ON f.`id` = q.`calcmodel`
			WHERE q.`page_id` IN (SELECT `page_id` FROM `#__configbox_questions` WHERE `id` = " . (int) ($questions[0]['id'] ?? 0) . ")
			  AND q.`calcmodel` > 0 LIMIT 1");
		$calcRow = $db->loadAssoc();
		if ($calcRow && !empty($calcRow['calcmodel'])) {
			$calculation = array(
				'calcId'      => (int) $calcRow['calcmodel'],
				'attachedToId'=> 0,
				'description' => 'Attached price calculation',
				'formula'     => json_decode((string) $calcRow['calc'], true),
			);
		}

		return array('rules' => $rules, 'calculation' => $calculation);
	}

	/**
	 * Ensure a published Joomla menu item points at the given list. Thin wrapper reusing the same logic as
	 * createProductListMenuItem() so buildFullProduct() can wire the menu in one call. Returns the item.
	 *
	 * @param int    $listId
	 * @param string $title
	 * @return array {id, alias, menutype, link}
	 */
	protected function ensureProductListMenuItem($listId, $title) {

		$menutype = 'mainmenu-en';
		$alias    = $this->slugify($title);
		$link     = 'index.php?option=com_configbox&view=productlist&list_id=' . (int) $listId;

		/** @var \Joomla\CMS\Table\Nested $table */
		$table = \Joomla\CMS\Table\Table::getInstance('Menu');

		if ($table->load(array('alias' => $alias, 'menutype' => $menutype))) {
			return array('id' => (int) $table->id, 'alias' => $table->alias, 'menutype' => $table->menutype, 'link' => $table->link);
		}

		$data = array(
			'menutype'     => $menutype,
			'title'        => $title,
			'alias'        => $alias,
			'link'         => $link,
			'type'         => 'component',
			'component_id' => $this->getConfigboxComponentId(),
			'published'    => 1,
			'parent_id'    => 1,
			'language'     => '*',
			'access'       => 1,
			'params'       => '{"menu_text":1,"show_page_heading":1}',
		);

		$table->setLocation(1, 'last-child');
		if (!$table->bind($data) || !$table->check() || !$table->store()) {
			throw new Exception('Menu table store failed: ' . $table->getError());
		}

		$this->cleanJoomlaMenuCache();

		return array('id' => (int) $table->id, 'alias' => $table->alias, 'menutype' => $table->menutype, 'link' => $table->link);
	}

	/**
	 * Tear down everything the product-list E2E created: any product / product-list whose title starts
	 * with PRODUCT_LIST_E2E_MARKER, their xref rows, labels, pages, and any menu item pointing at a
	 * removed list. Safe to call repeatedly; only ever touches marker-titled rows.
	 */
	public function teardownProductListE2e() {
		if (!$this->guard()) { return; }

		$db = KenedoPlatform::getDb();

		// An optional prefix scopes teardown to one spec's data (so specs running in parallel only ever
		// remove their own rows). It must still start with the suite marker, so teardown can never reach
		// outside E2E-created records. Defaults to the bare marker (removes all product-list E2E data).
		$prefix = KRequest::getString('prefix', self::PRODUCT_LIST_E2E_MARKER);
		if (strpos($prefix, self::PRODUCT_LIST_E2E_MARKER) !== 0) {
			$prefix = self::PRODUCT_LIST_E2E_MARKER;
		}
		$marker = $db->getEscaped($prefix) . '%';

		// Lists whose title (type 20) starts with the marker.
		$db->setQuery("SELECT DISTINCT `key` FROM `#__configbox_strings` WHERE `type` = " . self::STR_LIST_TITLE . " AND `text` LIKE '" . $marker . "'");
		$listIds = array_map('intval', $db->loadResultList());

		// Products whose title (type 1) starts with the marker.
		$db->setQuery("SELECT DISTINCT `key` FROM `#__configbox_strings` WHERE `type` = " . self::STR_PRODUCT_TITLE . " AND `text` LIKE '" . $marker . "'");
		$productIds = array_map('intval', $db->loadResultList());

		$removedMenuItems = 0;

		foreach ($listIds as $listId) {
			// Menu items pointing at this list.
			$db->setQuery("SELECT `id` FROM `#__menu` WHERE `link` LIKE '%view=productlist%list_id=" . (int) $listId . "%'");
			foreach (array_map('intval', $db->loadResultList()) as $menuId) {
				try {
					$table = \Joomla\CMS\Table\Table::getInstance('Menu');
					if ($table->delete($menuId)) { $removedMenuItems++; }
				}
				catch (Exception $e) { /* leave a broken menu item rather than abort teardown */ }
			}

			$db->setQuery("DELETE FROM `#__configbox_xref_list_product` WHERE `list_id` = " . (int) $listId);
			$db->query();
			$db->setQuery("DELETE FROM `#__configbox_lists` WHERE `id` = " . (int) $listId);
			$db->query();
			$this->deleteTranslations('ConfigboxModelLists', array($listId), array(self::STR_LIST_TITLE));
		}

		foreach ($productIds as $productId) {
			// The product's pages/elements reference it with NO ACTION FKs, so remove that structure
			// (pages -> elements -> option xref) bottom-up before the product row itself.
			$this->deleteProductStructure($productId);

			$db->setQuery("DELETE FROM `#__configbox_xref_list_product` WHERE `product_id` = " . (int) $productId);
			$db->query();
			$db->setQuery("DELETE FROM `#__configbox_products` WHERE `id` = " . (int) $productId);
			$db->query();
			$this->deleteTranslations('ConfigboxModelProducts', array($productId), array(self::STR_PRODUCT_TITLE, self::STR_PRODUCT_SEF));
		}

		$this->cleanJoomlaMenuCache();
		ConfigboxCacheHelper::purgeCache();

		$this->sendJson(array('success' => true,
			'removedLists' => count($listIds), 'removedProducts' => count($productIds), 'removedMenuItems' => $removedMenuItems));
	}

	// --------------------------------------------------------------------------------------------
	// Fixture helpers
	// --------------------------------------------------------------------------------------------

	/**
	 * Detect an already-seeded fixture by our internal_name marker and return its descriptor, or NULL.
	 *
	 * @return array|null
	 */
	protected function findFixture() {

		$db = KenedoPlatform::getDb();

		$db->setQuery("SELECT `id` FROM `#__configbox_pages`
			WHERE `product_id` = " . (int) $this->getProductId() . " AND `css_classes` = '" . $db->getEscaped(self::FIXTURE_MARKER) . "'
			ORDER BY `id` LIMIT 1");
		$pageId = (int) $db->loadResult();

		if (!$pageId) {
			return NULL;
		}

		$db->setQuery("SELECT `id`, `question_type` FROM `#__configbox_questions`
			WHERE `page_id` = " . $pageId . " ORDER BY `ordering`");
		$elements = $db->loadAssocList();

		$questions = array();
		foreach ($elements as $el) {
			$db->setQuery("SELECT `id` FROM `#__configbox_answers`
				WHERE `question_id` = " . (int) $el['id'] . " ORDER BY `ordering`");
			$optionIds = array_map('intval', $db->loadResultList());

			$questions[] = array(
				'id'        => (int) $el['id'],
				'type'      => $el['question_type'],
				'optionIds' => $optionIds,
			);
		}

		$fixture = array(
			'productId' => (int) $this->getProductId(),
			'pageId'    => $pageId,
			'questions' => $questions,
		);

		// Include the cross-page visibility extension if it has been seeded. The controlling question is
		// the base page's radiobuttons question; its first answer is the trigger (matches createFixture).
		$controlling = NULL;
		foreach ($questions as $q) {
			if ($q['type'] === 'radiobuttons' && count($q['optionIds']) >= 2) {
				$controlling = $q;
				break;
			}
		}
		if ($controlling) {
			$visibility = $this->findVisibilityExtension($controlling['id'], $controlling['optionIds'][0]);
			if ($visibility) {
				$fixture['visibility'] = $visibility;
			}
		}

		return $fixture;
	}

	/**
	 * Create the fixture: one published page with a text-box question and a two-option radio question.
	 * All labels are written for every published language. Returns the descriptor.
	 *
	 * @return array
	 * @throws Exception
	 */
	protected function createFixture() {

		$db = KenedoPlatform::getDb();
		$languages = $this->getPublishedLanguageTags();

		// --- Page ---
		$db->setQuery("SELECT COALESCE(MAX(`ordering`),0) FROM `#__configbox_pages` WHERE `product_id` = " . (int) $this->getProductId());
		$pageOrdering = (int) $db->loadResult() + 10;

		$db->setQuery("INSERT INTO `#__configbox_pages` (`product_id`, `published`, `ordering`, `css_classes`, `visualization_view`, `layoutname`)
			VALUES (" . (int) $this->getProductId() . ", '1', " . $pageOrdering . ", '" . $db->getEscaped(self::FIXTURE_MARKER) . "', '', '')");
		$db->query();
		$pageId = (int) $db->insertid();

		$this->setLabel(self::STR_PAGE_NAME, $pageId, 'E2E Test Page', $languages);
		$this->setLabel(self::STR_PAGE_SEF, $pageId, 'e2e-test-page', $languages);

		// --- Question 1: text box ---
		$q1 = $this->createQuestion($pageId, 'textbox', 10, 'E2E Text Question', $languages);

		// --- Question 2: radio with two options ---
		$q2 = $this->createQuestion($pageId, 'radiobuttons', 20, 'E2E Choice Question', $languages);
		$opt1 = $this->createOption($q2, 10, 'E2E Option A', $languages);
		$opt2 = $this->createOption($q2, 20, 'E2E Option B', $languages);

		// --- Second page with a rule-driven question (cross-page visibility) ---
		// Mirrors the real "Rims -> Rim Design" shape: a question on ANOTHER page that only applies when
		// a page-1 answer is selected, and that auto-selects its default answer on activation. This is
		// what makes the page-switch store re-seed (stale pageId) regression testable end to end.
		$visibility = $this->ensureVisibilityExtension($q2, $opt1, $languages);

		return array(
			'productId' => (int) $this->getProductId(),
			'pageId'    => $pageId,
			'questions' => array(
				array('id' => $q1, 'type' => 'textbox', 'optionIds' => array()),
				array('id' => $q2, 'type' => 'radiobuttons', 'optionIds' => array($opt1, $opt2)),
			),
			'visibility' => $visibility,
		);
	}

	/**
	 * CSS-class marker on the second (visibility) fixture page, so it is discoverable and distinct from
	 * the base fixture page (which carries FIXTURE_MARKER alone).
	 */
	const FIXTURE_MARKER_VISIBILITY = 'cb-e2e-fixture-visibility';

	/**
	 * Idempotently ensure the second fixture page exists: one radio question that only APPLIES when the
	 * page-1 controlling question's trigger answer is selected, auto-selecting its default answer on
	 * activation. Together with the page-1 controlling question this reproduces the cross-page
	 * visibility scenario. Safe to call repeatedly — if the visibility page already exists it is
	 * re-discovered rather than duplicated.
	 *
	 * @param int      $controllingQuestionId page-1 radio question whose selection drives visibility
	 * @param int      $triggerOptionId       the page-1 answer that makes the dependent question apply
	 * @param string[] $languages
	 * @return array visibility descriptor (see keys in the return statement)
	 */
	protected function ensureVisibilityExtension($controllingQuestionId, $triggerOptionId, $languages) {

		$db = KenedoPlatform::getDb();

		// Re-use an existing visibility page (idempotency for repeated seeds / getFixture).
		$existing = $this->findVisibilityExtension($controllingQuestionId, $triggerOptionId);
		if ($existing) {
			return $existing;
		}

		// --- Second page ---
		$db->setQuery("SELECT COALESCE(MAX(`ordering`),0) FROM `#__configbox_pages` WHERE `product_id` = " . (int) $this->getProductId());
		$pageOrdering = (int) $db->loadResult() + 10;

		$db->setQuery("INSERT INTO `#__configbox_pages` (`product_id`, `published`, `ordering`, `css_classes`, `visualization_view`, `layoutname`)
			VALUES (" . (int) $this->getProductId() . ", '1', " . $pageOrdering . ", '" . $db->getEscaped(self::FIXTURE_MARKER_VISIBILITY) . "', '', '')");
		$db->query();
		$page2Id = (int) $db->insertid();

		$this->setLabel(self::STR_PAGE_NAME, $page2Id, 'E2E Visibility Page', $languages);
		$this->setLabel(self::STR_PAGE_SEF, $page2Id, 'e2e-visibility-page', $languages);

		// --- Dependent radio question on page 2 (auto-select default on activation) ---
		$depQuestion = $this->createQuestion($page2Id, 'radiobuttons', 10, 'E2E Visibility Question', $languages);
		$depDefault  = $this->createOption($depQuestion, 10, 'E2E Visibility Default', $languages);
		$depOther    = $this->createOption($depQuestion, 20, 'E2E Visibility Other', $languages);

		// Designate the first answer as the default and auto-select it when the question activates.
		$db->setQuery("UPDATE `#__configbox_answers` SET `default` = '1' WHERE `id` = " . (int) $depDefault);
		$db->query();
		$db->setQuery("UPDATE `#__configbox_questions` SET `behavior_on_activation` = 'select_default' WHERE `id` = " . (int) $depQuestion);
		$db->query();

		// Rule: applies only when the controlling question's selected answer is the trigger option. Same
		// single-condition QuestionProperty shape the rule editor renders in the UI.
		$rule = array(array(
			'type'       => 'QuestionProperty',
			'questionId' => (int) $controllingQuestionId,
			'field'      => 'selected',
			'operator'   => '==',
			'value'      => (string) $triggerOptionId,
		));
		$db->setQuery("UPDATE `#__configbox_questions` SET `rules` = '" . $db->getEscaped(json_encode($rule)) . "' WHERE `id` = " . (int) $depQuestion);
		$db->query();

		return array(
			'page2Id'                  => $page2Id,
			'controllingQuestionId'    => (int) $controllingQuestionId,
			'triggerOptionId'          => (int) $triggerOptionId,
			'dependentQuestionId'      => $depQuestion,
			'dependentDefaultOptionId' => $depDefault,
			'dependentOtherOptionId'   => $depOther,
		);
	}

	/**
	 * Discover an already-seeded visibility page and its question/answers, or NULL if absent.
	 *
	 * @param int $controllingQuestionId
	 * @param int $triggerOptionId
	 * @return array|null
	 */
	protected function findVisibilityExtension($controllingQuestionId, $triggerOptionId) {

		$db = KenedoPlatform::getDb();

		$db->setQuery("SELECT `id` FROM `#__configbox_pages`
			WHERE `product_id` = " . (int) $this->getProductId() . " AND `css_classes` = '" . $db->getEscaped(self::FIXTURE_MARKER_VISIBILITY) . "'
			ORDER BY `id` LIMIT 1");
		$page2Id = (int) $db->loadResult();
		if (!$page2Id) {
			return NULL;
		}

		$db->setQuery("SELECT `id` FROM `#__configbox_questions` WHERE `page_id` = " . $page2Id . " ORDER BY `ordering` LIMIT 1");
		$depQuestion = (int) $db->loadResult();
		if (!$depQuestion) {
			return NULL;
		}

		$db->setQuery("SELECT `id` FROM `#__configbox_answers` WHERE `question_id` = " . $depQuestion . " ORDER BY `ordering`");
		$answerIds = array_map('intval', $db->loadResultList());
		if (count($answerIds) < 2) {
			return NULL;
		}

		$db->setQuery("SELECT `id` FROM `#__configbox_answers` WHERE `question_id` = " . $depQuestion . " AND `default` = '1' LIMIT 1");
		$depDefault = (int) $db->loadResult();
		$depDefault = $depDefault ?: $answerIds[0];
		$depOther   = ($answerIds[0] === $depDefault) ? $answerIds[1] : $answerIds[0];

		return array(
			'page2Id'                  => $page2Id,
			'controllingQuestionId'    => (int) $controllingQuestionId,
			'triggerOptionId'          => (int) $triggerOptionId,
			'dependentQuestionId'      => $depQuestion,
			'dependentDefaultOptionId' => $depDefault,
			'dependentOtherOptionId'   => $depOther,
		);
	}

	/**
	 * Insert a question (element) and its label. Returns the new element id.
	 *
	 * @param int      $pageId
	 * @param string   $type
	 * @param int      $ordering
	 * @param string   $label
	 * @param string[] $languages
	 * @return int
	 */
	protected function createQuestion($pageId, $type, $ordering, $label, $languages, $elImage = '') {

		$db = KenedoPlatform::getDb();

		$db->setQuery("INSERT INTO `#__configbox_questions`
			(`page_id`, `question_type`, `published`, `ordering`, `required`, `validate`, `multiplicator`, `internal_name`,
			 `el_image`, `default_value`, `rules`, `choices`)
			VALUES (" . (int) $pageId . ", '" . $db->getEscaped($type) . "', 1, " . (int) $ordering . ", 0, 0, 1, '" . $db->getEscaped(self::FIXTURE_MARKER) . "',
			 '" . $db->getEscaped($elImage) . "', '', '', '')");
		$db->query();
		$elementId = (int) $db->insertid();

		$this->setLabel(self::STR_QUESTION_LABEL, $elementId, $label, $languages);

		return $elementId;
	}

	/**
	 * Insert an answer for a question and set its label. Returns the new answer id.
	 *
	 * @param int      $elementId
	 * @param int      $ordering
	 * @param string   $label
	 * @param string[] $languages
	 * @return int
	 */
	protected function createOption($elementId, $ordering, $label, $languages) {

		$db = KenedoPlatform::getDb();

		// Every NOT NULL column without a DB default is supplied explicitly. The app connection runs
		// strict sql_mode now, and TEXT columns cannot carry defaults - an INSERT omitting one is
		// refused with error 1364 rather than silently storing ''.
		$db->setQuery("INSERT INTO `#__configbox_answers`
			(`question_id`, `default`, `ordering`, `published`, `rules`, `price`, `available`,
			 `price_overrides`, `price_recurring_overrides`, `price_calculation_overrides`, `price_recurring_calculation_overrides`)
			VALUES (" . (int) $elementId . ", 0, " . (int) $ordering . ", 1, '', 0, '1', '', '', '', '')");
		$db->query();
		$answerId = (int) $db->insertid();

		$this->setLabel(self::STR_OPTION_LABEL, $answerId, $label, $languages);

		return $answerId;
	}

	/**
	 * Write a translated label into #__configbox_strings for every given language (same text for all
	 * — fixtures don't need real translations). Idempotent via REPLACE on the (type,key,language_tag)
	 * primary key.
	 *
	 * @param int      $type
	 * @param int      $key
	 * @param string   $text
	 * @param string[] $languages
	 */
	protected function setLabel($type, $key, $text, $languages) {
		$db = KenedoPlatform::getDb();
		foreach ($languages as $tag) {
			$db->setQuery("REPLACE INTO `#__configbox_strings` (`type`, `key`, `language_tag`, `text`)
				VALUES (" . (int) $type . ", " . (int) $key . ", '" . $db->getEscaped($tag) . "', '" . $db->getEscaped($text) . "')");
			$db->query();
		}
	}

	/**
	 * @return string[] published language tags (falls back to the current platform language).
	 */
	protected function getPublishedLanguageTags() {
		$db = KenedoPlatform::getDb();
		$db->setQuery("SELECT `lang_code` FROM `#__languages` WHERE `published` = 1");
		$tags = $db->loadResultList();
		if (!$tags) {
			$tags = array(KenedoPlatform::p()->getLanguageTag());
		}
		return $tags;
	}

	// --------------------------------------------------------------------------------------------
	// Product-list E2E helpers
	// --------------------------------------------------------------------------------------------

	/**
	 * Find the row key (id) for a #__configbox_strings entry of the given type whose text matches
	 * exactly, in any language. Used to resolve product/list ids by their (unique) E2E title.
	 *
	 * @param int    $type
	 * @param string $text
	 * @return int   the key, or 0 if none
	 */
	protected function findStringKey($type, $text) {
		$db = KenedoPlatform::getDb();
		$db->setQuery("SELECT `key` FROM `#__configbox_strings`
			WHERE `type` = " . (int) $type . " AND `text` = '" . $db->getEscaped($text) . "' ORDER BY `key` LIMIT 1");
		return (int) $db->loadResult();
	}

	/**
	 * Resolve a product-list id from its title (string type 20). Only returns the id if the list row
	 * still exists, so a stale label never resolves to a deleted list.
	 *
	 * @param string $title
	 * @return int
	 */
	protected function findListIdByTitle($title) {
		$listId = $this->findStringKey(self::STR_LIST_TITLE, $title);
		if (!$listId) {
			return 0;
		}
		$db = KenedoPlatform::getDb();
		$db->setQuery("SELECT `id` FROM `#__configbox_lists` WHERE `id` = " . (int) $listId . " LIMIT 1");
		return (int) $db->loadResult();
	}

	/**
	 * Turn a title into a URL-safe alias (lowercase, ASCII, dash-separated) for a menu item.
	 *
	 * @param string $title
	 * @return string
	 */
	protected function slugify($title) {
		$alias = strtolower(trim($title));
		$alias = preg_replace('/[^a-z0-9]+/', '-', $alias);
		$alias = trim($alias, '-');
		return ($alias !== '') ? $alias : 'e2e-list';
	}

	/**
	 * @return int the extension_id of com_configbox (used as a menu item's component_id).
	 */
	protected function getConfigboxComponentId() {
		$db = KenedoPlatform::getDb();
		$db->setQuery("SELECT `extension_id` FROM `#__extensions` WHERE `type` = 'component' AND `element` = 'com_configbox' LIMIT 1");
		return (int) $db->loadResult();
	}

	/**
	 * Delete a product's configurator structure (pages, their elements, and the elements' answers)
	 * bottom-up, so the product row can then be removed. These tables reference the product/page/element
	 * with NO ACTION foreign keys, so the order matters.
	 *
	 * @param int $productId
	 */
	protected function deleteProductStructure($productId) {
		$db = KenedoPlatform::getDb();

		// BEFORE the page lookup below, and therefore before its early return. These references do
		// not depend on the product having pages, and a product with none is not hypothetical: it is
		// exactly what a teardown that failed halfway leaves behind, so putting them after the return
		// made the FIRST failure permanent — every later run tripped over the same rows.
		//
		// `information_schema` lists seven foreign keys pointing at a product: pages and the list
		// xref are handled elsewhere in this teardown, calculations below (they reference the
		// QUESTIONS too, so their order matters), and these three are the rest. A product only
		// acquires panes, reviews or cart positions once something exercises those features, which is
		// why an incomplete list survived until a test built and then CONFIGURED a product the way a
		// real one is used.
		$db->setQuery("DELETE FROM `#__configbox_product_detail_panes` WHERE `product_id` = " . (int) $productId);
		$db->query();

		$db->setQuery("DELETE FROM `#__configbox_reviews` WHERE `product_id` = " . (int) $productId);
		$db->query();

		// A cart position's configuration rows reference the position AND the questions, so they go
		// before both.
		$db->setQuery("SELECT `id` FROM `#__configbox_cart_positions` WHERE `prod_id` = " . (int) $productId);
		$positionIds = array_map('intval', $db->loadResultList());

		if ($positionIds) {
			$positionList = implode(',', $positionIds);
			$db->setQuery("DELETE FROM `#__configbox_cart_position_configurations` WHERE `cart_position_id` IN (" . $positionList . ")");
			$db->query();
			$db->setQuery("DELETE FROM `#__configbox_cart_positions` WHERE `id` IN (" . $positionList . ")");
			$db->query();
		}

		// CALCULATIONS FIRST, because they point AT the questions we are about to remove:
		// calculation_codes.question_id_a..d and calculation_matrices' row/column/multi question ids
		// are real foreign keys. Deleting the questions while a calculation still references one
		// fails with a raw "Cannot delete or update a parent row" from MySQL, which surfaces as a
		// 500 with an HTML body and leaves the whole product behind for the next run to collide with.
		// A product only gets calculations once something authors them, which is why this went
		// unnoticed until a test built a product the way an operator does.
		$db->setQuery("SELECT `id` FROM `#__configbox_calculations` WHERE `product_id` = " . (int) $productId);
		$calculationIds = array_map('intval', $db->loadResultList());

		if ($calculationIds) {

			$calculationList = implode(',', $calculationIds);

			foreach (array('calculation_codes', 'calculation_formulas', 'calculation_matrices') as $childTable) {
				$db->setQuery("DELETE FROM `#__configbox_" . $childTable . "` WHERE `id` IN (" . $calculationList . ")");
				$db->query();
			}

			// The matrix cells are keyed by the matrix id, which is the calculation id.
			$db->setQuery("DELETE FROM `#__configbox_calculation_matrices_data` WHERE `id` IN (" . $calculationList . ")");
			$db->query();

			$db->setQuery("DELETE FROM `#__configbox_calculations` WHERE `id` IN (" . $calculationList . ")");
			$db->query();
		}

		$db->setQuery("SELECT `id` FROM `#__configbox_pages` WHERE `product_id` = " . (int) $productId);
		$pageIds = array_map('intval', $db->loadResultList());
		if (!$pageIds) {
			return;
		}
		$pageList = implode(',', $pageIds);

		$db->setQuery("SELECT `id` FROM `#__configbox_questions` WHERE `page_id` IN (" . $pageList . ")");
		$elementIds = array_map('intval', $db->loadResultList());

		if ($elementIds) {

			$elementList = implode(',', $elementIds);

			// Answer ids are collected rather than deleted by question_id in one go, because their
			// translations are keyed by answer id and have to go with them.
			$db->setQuery("SELECT `id` FROM `#__configbox_answers` WHERE `question_id` IN (" . $elementList . ")");
			$answerIds = array_map('intval', $db->loadResultList());

			$this->deleteTranslations('ConfigboxModelAnswers', $answerIds, array(self::STR_OPTION_LABEL));

			$db->setQuery("DELETE FROM `#__configbox_answers` WHERE `question_id` IN (" . $elementList . ")");
			$db->query();

			$this->deleteTranslations('ConfigboxModelQuestions', $elementIds, array(self::STR_QUESTION_LABEL));

			$db->setQuery("DELETE FROM `#__configbox_questions` WHERE `id` IN (" . $elementList . ")");
			$db->query();
		}

		$this->deleteTranslations('ConfigboxModelPages', $pageIds, array(self::STR_PAGE_NAME, self::STR_PAGE_SEF));

		$db->setQuery("DELETE FROM `#__configbox_pages` WHERE `id` IN (" . $pageList . ")");
		$db->query();
	}

	/**
	 * Removes the `#__configbox_strings` rows belonging to records of one model.
	 *
	 * Teardown deletes with raw SQL rather than through the models — it has to, because it removes
	 * whole structures bottom-up and the models refuse deletes that would orphan a child. The price
	 * is that KenedoPropertyTranslatable::delete() never runs, so the strings stay behind forever:
	 * this install reached 3,338 orphaned question titles against 37 real ones, and since the
	 * translation cache loads the ENTIRE strings table for a language, that garbage is re-read into
	 * memory on every request that renders anything.
	 *
	 * The string types are read off the model's own translatable properties rather than listed here.
	 * A hand-kept list is the kind that silently stops covering a field somebody added later, and the
	 * symptom — a slowly growing table nobody looks at — would never point back to this method.
	 *
	 * $extraTypes is a safety net, not the source of truth. Some translatable properties are defined
	 * CONDITIONALLY — the product's SEF label only exists when the platform is not Magento — so a type
	 * this fixture definitely wrote can be absent from the definitions at teardown time. Passing the
	 * seeder's own constants alongside the derived set covers that without going back to a hand list.
	 *
	 * @param string $modelName e.g. 'ConfigboxModelQuestions'
	 * @param int[]  $ids
	 * @param int[]  $extraTypes string types this fixture writes itself
	 * @return void
	 */
	protected function deleteTranslations($modelName, $ids, $extraTypes = array()) {

		$ids = array_filter(array_map('intval', (array) $ids));

		if (!$ids) {
			return;
		}

		$langTypes = array();

		foreach ($extraTypes as $extraType) {
			$extraType = (int) $extraType;
			if ($extraType) {
				$langTypes[$extraType] = $extraType;
			}
		}

		foreach (KenedoModel::getModel($modelName)->getProperties() as $property) {

			if ($property->getType() !== 'translatable') {
				continue;
			}

			$langType = (int) $property->getPropertyDefinition('langType', 0);

			if ($langType) {
				$langTypes[$langType] = $langType;
			}

		}

		if (!$langTypes) {
			return;
		}

		$db = KenedoPlatform::getDb();
		$db->setQuery("DELETE FROM `#__configbox_strings`
			WHERE `type` IN (" . implode(',', $langTypes) . ")
			AND `key` IN (" . implode(',', $ids) . ")");
		$db->query();

	}

	/**
	 * Creates one record through the entity API's store pipeline and returns its id.
	 *
	 * THE POINT OF GOING THROUGH IT. A hand-written INSERT has to REPRODUCE what a real save
	 * produces - every property default, every JSON column's empty shape, the cache purge - and each
	 * of those is a fact duplicated outside the code that owns it. This calls the same
	 * ConfigboxEntityApiHelper::createForModel() the REST controller, the MCP tools and the admin
	 * forms reach, so a fixture is built the way a record is built, and a fixture the pipeline
	 * refuses is a fixture that was wrong.
	 *
	 * In-process rather than over HTTP on purpose: this controller is already authenticated by its
	 * own superuser guard, and a loopback request would need a token minted, carried and revoked to
	 * arrive at the same pipeline.
	 *
	 * @param string $entity Entity name as the API knows it (product, page, question, answer, ...)
	 * @param array  $fields Field name => value, in the API's write shape
	 * @return int The new record's id
	 * @throws Exception carrying the pipeline's own message when the write is refused
	 */
	protected function createThroughApi($entity, array $fields) {

		$model = ConfigboxEntityApiHelper::getModelForEntity($entity);
		$record = ConfigboxEntityApiHelper::createForModel($model, $entity, $fields);

		return (int) $record[$model->getTableKey()];
	}

	/**
	 * Adds one `<field>_<languageKey>` entry per active language.
	 *
	 * A required translatable needs EVERY active language on create - that is the model's own
	 * validation - so a fixture that sets only en-GB is refused on a two-language store. The key
	 * shape comes from KenedoLanguageHelper::getTranslationKey(), the single derivation the record
	 * keys, the admin form names and the API all share.
	 *
	 * @param array    $fields    Fields so far
	 * @param string   $field     The translatable property name
	 * @param string   $text      The same text for every language - a fixture needs recognisable, not realistic
	 * @param string[] $languages Active language tags
	 * @return array
	 */
	protected function withTitles(array $fields, $field, $text, array $languages) {

		foreach ($languages as $tag) {
			$fields[KenedoLanguageHelper::getTranslationKey($field, $tag)] = $text;
		}

		return $fields;
	}

	/**
	 * Ensure a product-list with the given title exists; return its id. Idempotent by title.
	 *
	 * @param string   $title
	 * @param string[] $languages
	 * @return int
	 */
	protected function ensureList($title, $languages) {
		$existing = $this->findListIdByTitle($title);
		if ($existing) {
			return $existing;
		}

		return $this->createThroughApi('product-list', $this->withTitles(array('published' => '1'), 'title', $title, $languages));
	}

	/**
	 * Ensure a product with the given title exists; return its id. Idempotent by title. Provides the
	 * NOT-NULL-without-default columns the strict SQL mode requires, and writes the title + a SEF slug.
	 *
	 * @param string   $title
	 * @param string[] $languages
	 * @return int
	 */
	protected function ensureProduct($title, $languages) {
		$existing = $this->findStringKey(self::STR_PRODUCT_TITLE, $title);
		if ($existing) {
			return $existing;
		}

		// Through the STORE PIPELINE, not an INSERT. This used to be a hand-written INSERT, and it
		// had to reproduce what the write path produces rather than go through it - which it got
		// wrong: the override columns are JSON, NOT NULL and have no DB default, so omitting them
		// stored '' and json_decode('') is NULL, which 500ed the product-list page on count(NULL).
		// The fix at the time was to hardcode '[]' here, duplicating a fact about the groupPrice
		// property outside it. Creating through the entity API applies every property's default,
		// runs the real validation and purges cache, so there is nothing left to keep in step.
		$fields = $this->withTitles(array('published' => '1'), 'title', $title, $languages);
		$fields = $this->withTitles($fields, 'label', $this->slugify($title), $languages);

		return $this->createThroughApi('product', $fields);
	}

	/**
	 * Ensure the given product is assigned to the given list (a row in the list<->product xref).
	 * Idempotent.
	 *
	 * @param int $listId
	 * @param int $productId
	 */
	protected function ensureListAssignment($listId, $productId) {
		$db = KenedoPlatform::getDb();

		$db->setQuery("SELECT COUNT(*) FROM `#__configbox_xref_list_product`
			WHERE `list_id` = " . (int) $listId . " AND `product_id` = " . (int) $productId);
		if ((int) $db->loadResult() > 0) {
			return;
		}

		$this->createThroughApi('product-list-assignment', array(
			'list_id' => (int) $listId,
			'product_id' => (int) $productId,
		));
	}

	/**
	 * Diffs every entity's REAL record against the artifacts that claim to describe it.
	 *
	 * `configbox:generate-types --check` proves the artifacts match the GENERATOR. It cannot prove
	 * either matches reality, and the difference is where the bugs have actually been: a property
	 * type that puts `<field>_href` on a record, a model that appends its own key in a getRecord()
	 * override (ConfigboxModelShopData does), a projection that reshapes a field on the way out.
	 * Reading the property classes cannot answer it either - only a hydrated record can.
	 *
	 * Two comparisons, because two different objects are being described:
	 *
	 *   raw getRecord()   vs  generated/records/read/*.php  and  generated/js/records.d.ts
	 *   API projection    vs  generated/schemas/read/*.json
	 *
	 * Both directions each time: a key on the record no artifact mentions, and a key an artifact
	 * declares that no record carries. `writeOnly` schema properties are excluded from the second -
	 * they are meant to be absent from a response.
	 *
	 * Entities the install has no rows for get a throwaway row built from their own SHOW COLUMNS
	 * metadata (declared default where there is one, a type-appropriate zero for a NOT NULL column
	 * without one) with FOREIGN_KEY_CHECKS off for the FK chains. Everything happens inside a
	 * transaction that is rolled back in a finally, so the task is read-only in effect.
	 *
	 * @see tests/specs/api/record-shape-contract.spec.ts
	 */
	public function auditRecordShapes() {

		if (!$this->guard()) { return; }

		require_once(KenedoPlatform::p()->getComponentDir('com_configbox').'/helpers/typegen/ConfigboxTypeGenerator.php');

		$base = KenedoPlatform::p()->getComponentDir('com_configbox');
		$db = KenedoPlatform::getDb();

		$generator = new ConfigboxTypeGenerator();
		$entities = $generator->collect('base');
		$dts = @file_get_contents($base.'/generated/js/records.d.ts');

		$mismatches = array();
		$checked = array();
		$skipped = array();
		$synthesised = array();

		$db->setQuery("SET FOREIGN_KEY_CHECKS = 0");
		$db->query();
		$db->startTransaction();

		try {

			foreach ($entities as $entity => $descriptor) {

				$model = KenedoModel::getModel($descriptor['model']);
				$key = $model->getTableKey();

				$db->setQuery("SELECT ".$db->getQuoted($key)." FROM ".$db->getQuoted($model->getTableName())
					." ORDER BY ".$db->getQuoted($key)." LIMIT 1");
				$id = $db->loadResult();

				if ($id === null || $id === '') {
					try {
						$id = $this->insertBareRow($model->getTableName(), $key);
						$synthesised[] = $entity;
					}
					catch (Exception $e) { $skipped[$entity] = 'could not synthesise a row: '.$e->getMessage(); continue; }
					if (!$id) { $skipped[$entity] = 'insert produced no id'; continue; }
				}

				try { $record = $model->getRecord($id); }
				catch (Exception $e) { $skipped[$entity] = 'getRecord threw: '.$e->getMessage(); continue; }

				if (!$record) { $skipped[$entity] = 'getRecord returned nothing'; continue; }

				$checked[] = $entity;
				$rawKeys = array_keys(get_object_vars($record));

				// --- the raw object: PHP stub and the TypeScript twin ------------------------------
				$stubFile = $base.'/generated/records/read/'.$entity.'.php';
				$inStub = array();
				if (is_file($stubFile) && preg_match_all('/@property\s+\S+\s+\$(\w+)/', file_get_contents($stubFile), $m)) {
					$inStub = $m[1];
				}

				$inTs = array();
				if ($dts && preg_match('/interface '.preg_quote($descriptor['className'], '/').'\s*\{(.*?)\n\}/s', $dts, $tm)) {
					preg_match_all('/^\s*(\w+)\??\s*:/m', $tm[1], $tsm);
					$inTs = $tsm[1];
				}

				foreach (array('phpstub' => $inStub, 'typescript' => $inTs) as $where => $documented) {
					$this->noteShapeDiff($mismatches, $entity, $where, $rawKeys, $documented);
				}

				// --- the wire: the read JSON schema ------------------------------------------------
				$schemaFile = $base.'/generated/schemas/read/'.$entity.'.json';
				if (!is_file($schemaFile)) { continue; }

				try { $projected = ConfigboxEntityApiHelper::getOneForModel($model, $entity, $id); }
				catch (Exception $e) { $skipped[$entity.' (api)'] = $e->getMessage(); continue; }

				$schema = json_decode(file_get_contents($schemaFile), true);
				$props = isset($schema['properties']) ? $schema['properties'] : array();

				// A writeOnly field is meant never to appear in a response.
				$expected = array();
				foreach ($props as $name => $definition) {
					if (empty($definition['writeOnly'])) { $expected[] = $name; }
				}

				// A key matched by `patternProperties` is declared, just not by name - that is how the
				// per-language `title_en_GB` keys are stated without baking this store's languages into
				// a committed artifact. Counting them as undocumented would report every translatable
				// on every entity and make the audit useless.
				$patterns = isset($schema['patternProperties']) ? array_keys($schema['patternProperties']) : array();
				$responseKeys = array();

				foreach (array_keys((array) $projected) as $responseKey) {
					if ($this->matchesAnySchemaPattern($responseKey, $patterns)) { continue; }
					$responseKeys[] = $responseKey;
				}

				$this->noteShapeDiff($mismatches, $entity, 'readschema', $responseKeys, $expected);
			}

		}
		finally {
			$db->rollbackTransaction();
			$db->setQuery("SET FOREIGN_KEY_CHECKS = 1");
			$db->query();
		}

		$this->sendJson(array(
			'success' => count($mismatches) === 0,
			'checked' => $checked,
			'synthesised' => $synthesised,
			'skipped' => $skipped,
			'mismatches' => $mismatches,
		));

	}

	/**
	 * Records both directions of one comparison. Kept separate so "the record has a key nobody
	 * documents" and "an artifact declares a key no record carries" stay distinguishable - the first
	 * is a missing doc, the second is a stale one, and they get fixed differently.
	 *
	 * @param array    $mismatches Collected, by reference
	 * @param string   $entity
	 * @param string   $where      Which artifact
	 * @param string[] $actual     Keys the object really carries
	 * @param string[] $documented Keys the artifact declares
	 */
	protected function noteShapeDiff(array &$mismatches, $entity, $where, array $actual, array $documented) {

		$undocumented = array_values(array_diff($actual, $documented));
		$stale = array_values(array_diff($documented, $actual));

		if ($undocumented) {
			$mismatches[] = array('entity' => $entity, 'artifact' => $where, 'problem' => 'undocumented', 'keys' => $undocumented);
		}
		if ($stale) {
			$mismatches[] = array('entity' => $entity, 'artifact' => $where, 'problem' => 'stale', 'keys' => $stale);
		}
	}

	/**
	 * Is this response key declared by one of the schema's `patternProperties` regexes?
	 *
	 * JSON Schema patterns are ECMA-262 and unanchored; PHP wants a delimiter. `#` is used and any
	 * literal `#` in the pattern escaped, so a pattern containing a slash (none do today) cannot
	 * break the delimiter either.
	 *
	 * @param string   $key
	 * @param string[] $patterns
	 * @return bool
	 */
	protected function matchesAnySchemaPattern($key, array $patterns) {

		foreach ($patterns as $pattern) {
			if (preg_match('#'.str_replace('#', '\#', $pattern).'#', $key)) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Inserts a row carrying nothing but what the table itself demands, so an entity with no data can
	 * still be hydrated. Asks SHOW COLUMNS rather than guessing: strict SQL mode is on, so a NOT NULL
	 * column without a default has to be given something of the right type.
	 *
	 * Only ever called inside the rolled-back transaction of auditRecordShapes().
	 *
	 * @param string $table
	 * @param string $key
	 * @return int The new row's id
	 */
	protected function insertBareRow($table, $key) {

		$db = KenedoPlatform::getDb();

		$db->setQuery("SHOW COLUMNS FROM ".$db->getQuoted($table));
		$columns = $db->loadObjectList();

		$names = array();
		$values = array();

		foreach ($columns as $column) {

			if ($column->Field === $key) { continue; }
			if ($column->Null === 'YES' || $column->Default !== null) { continue; }
			if (stripos($column->Extra, 'auto_increment') !== false) { continue; }

			$type = strtolower($column->Type);

			if (preg_match('/^(tinyint|smallint|mediumint|int|bigint|decimal|float|double|year)/', $type)) { $value = '0'; }
			elseif (preg_match('/^(datetime|timestamp)/', $type)) { $value = "'2026-01-01 00:00:00'"; }
			elseif (strpos($type, 'date') === 0) { $value = "'2026-01-01'"; }
			elseif (strpos($type, 'time') === 0) { $value = "'00:00:00'"; }
			else { $value = "''"; }

			$names[] = $db->getQuoted($column->Field);
			$values[] = $value;
		}

		$sql = $names
			? "INSERT INTO ".$db->getQuoted($table)." (".implode(', ', $names).") VALUES (".implode(', ', $values).")"
			: "INSERT INTO ".$db->getQuoted($table)." () VALUES ()";

		$db->setQuery($sql);
		$db->query();

		return (int) $db->insertid();
	}

	/**
	 * Clear Joomla's menu cache so a just-created/removed menu item is seen by routing and the front end
	 * on the very next request. Best-effort - never let a cache hiccup fail the operation itself.
	 */
	protected function cleanJoomlaMenuCache() {
		try {
			$cache = \Joomla\CMS\Factory::getCache('com_menus');
			if (method_exists($cache, 'clean')) {
				$cache->clean('mod_menu');
			}
			\Joomla\CMS\Factory::getCache('mod_menu')->clean();
		}
		catch (Exception $e) { /* best-effort cache clear */ }
	}

	// --------------------------------------------------------------------------------------------
	// AI assistant: the conversation review and the backlog, with the model left out
	// --------------------------------------------------------------------------------------------

	/**
	 * Stores a conversation's review from a Messages API response handed in - the half of the
	 * analysis that comes after the model call, run on an answer no model was asked for.
	 *
	 * Params: id (conversation), response (the response as JSON).
	 */
	public function chatStoreAnalysisResponse() {
		if (!$this->guard()) { return; }

		$id = KRequest::getInt('id', 0);
		$response = json_decode(KRequest::getVar('response', '', 'METHOD'), true);

		$db = KenedoPlatform::getDb();
		$db->setQuery("SELECT * FROM `#__configbox_chat_conversations` WHERE `id` = ".(int) $id);
		$conversation = $db->loadObject();

		if (!$conversation || !is_array($response)) {
			$this->refuse(400, 'INVALID_INPUT', 'Needs the id of an existing conversation and a response as JSON.');
			return;
		}

		try {
			$lessons = ConfigboxChatAdvisorHelper::storeAnalysisResponse($conversation, $response);
		}
		catch (Exception $e) {
			$this->refuse(422, 'ANALYSIS_NOT_STORED', $e->getMessage());
			return;
		}

		$this->sendJson(array('lessons' => $lessons));
	}

	/**
	 * Runs one reviewed conversation through the reconciler with the model left out: answers with
	 * the prompt the model would get and, when an answer is handed in, applies it.
	 *
	 * Params: id (conversation), answer (optional - the text the model would have answered).
	 */
	public function chatReconcileWithAnswer() {
		if (!$this->guard()) { return; }

		$answer = KRequest::getVar('answer', null, 'METHOD');

		try {
			$result = ConfigboxChatReconcilerHelper::reconcileOneWithAnswer(KRequest::getInt('id', 0), ($answer !== null && $answer !== '') ? (string) $answer : null);
		}
		catch (Exception $e) {
			$this->refuse(422, 'NOT_RECONCILED', $e->getMessage());
			return;
		}

		$this->sendJson($result);
	}

	// --------------------------------------------------------------------------------------------
	// Host accounts (KenedoPlatform::createPlatformUser / ConfigboxInvitationHelper::setHostPassword)
	// --------------------------------------------------------------------------------------------

	/**
	 * Calls the platform seam that creates a host account, and answers with exactly what it returned
	 * plus what the host then holds - so a spec can pin the contract without a browser.
	 *
	 * Params: email, firstname, lastname, locale, send_host_mail (0|1, default 1), context.
	 */
	public function createPlatformUser() {
		if (!$this->guard()) { return; }

		$platform = KenedoPlatform::p();

		$result = $platform->createPlatformUser(array(
			'email'        => KRequest::getString('email', ''),
			'firstname'    => KRequest::getString('firstname', ''),
			'lastname'     => KRequest::getString('lastname', ''),
			'locale'       => KRequest::getString('locale', ''),
			'sendHostMail' => (KRequest::getString('send_host_mail', '1') !== '0'),
		), KRequest::getString('context', 'invitation'));

		$platformUserId = (int) $result['platformUserId'];

		$this->sendJson(array(
			'result'          => $result,
			'hostName'        => $platformUserId ? (string) $platform->getUserFullName($platformUserId) : '',
			'hostUsername'    => $platformUserId ? (string) $platform->getUserName($platformUserId) : '',
			'hasPasswordHash' => $platformUserId ? ((string) $platform->getUserPasswordEncoded($platformUserId) !== '') : false,
			// The seam must not create ConfigBox's own customer record.
			'shopUserId'      => $platformUserId ? (int) ConfigboxUserHelper::getUserIdByPlatformUserId($platformUserId) : 0,
		));
	}

	/**
	 * Sets a host account's password the way accepting an invitation does (the wrapper around
	 * KenedoPlatform::changeUserPassword), and says whether the host then accepts that password and
	 * no other.
	 *
	 * Params: platform_user_id, password.
	 */
	public function setHostPassword() {
		if (!$this->guard()) { return; }

		$platform = KenedoPlatform::p();
		$platformUserId = KRequest::getInt('platform_user_id');
		$password = (string) KRequest::getVar('password', '', 'METHOD', 'string');

		$result = ConfigboxInvitationHelper::setHostPassword($platformUserId, $password);
		$hash = !empty($result['ok']) ? (string) $platform->getUserPasswordEncoded($platformUserId) : '';

		$this->sendJson(array(
			'result'         => $result,
			'matches'        => ($hash !== '') ? (bool) $platform->passwordsMatch($password, $hash) : false,
			'matchesAnother' => ($hash !== '') ? (bool) $platform->passwordsMatch($password.'x', $hash) : false,
			// The clear text must never be what is stored.
			'storedClear'    => ($hash !== '' && $hash === $password),
		));
	}

	/**
	 * What ConfigboxPasswordRules says about a password - the rules of the "choose a password" page.
	 *
	 * Params: password, email.
	 */
	public function checkPassword() {
		if (!$this->guard()) { return; }

		$this->sendJson(array(
			'failed'    => ConfigboxPasswordRules::getFailedRules((string) KRequest::getVar('password', '', 'METHOD', 'string'), KRequest::getString('email', '')),
			'minLength' => ConfigboxPasswordRules::getMinLength(),
			'rules'     => array_map(function($rule) { return $rule['key']; }, ConfigboxPasswordRules::getRules()),
		));
	}

	// ================================================================================================
	// AI agent access and the store's approval of agent orders (ConfigboxAgentAccess)
	// ================================================================================================

	/**
	 * @param string $email
	 * @return int The ConfigBox user id of the customer with that e-mail; 0 when there is none.
	 */
	protected function cbUserIdForEmail($email) {
		$db = KenedoPlatform::getDb();
		$db->setPreparedQuery("SELECT `id` FROM `#__configbox_users` WHERE `billing_email` = ? AND `is_temporary` = 0 ORDER BY `id` DESC LIMIT 1", array((string) $email));
		return (int) $db->loadResult();
	}

	/**
	 * Set who may use an AI agent and how agent orders are treated, the overrides of a customer group
	 * and a company, and (optionally) one account's field.
	 *
	 * Request: mode (everyone|on_request|none: for every kind of customer), mode_personal, mode_company,
	 *          mode_partners (one kind; mode_direct = personal and company), group_id + group_access,
	 *          company_id + company_access (inherit|everyone|on_request|none), approver (staff|manager),
	 *          order_approval (auto|hold), notify_emails, email + use (inherit|everyone|on_request|none;
	 *          the old default|enabled|blocked are read too) for one account. Each is optional.
	 * Response: {mode (personal accounts'), modes: {personal, company, partner}, approver, holdsOrders,
	 *           switchedOn, account: {cbUserId, use, kind, state, mayUse, mode, level, reason,
	 *           cascade: [{level, label, value, decides}]}|null}
	 */
	public function setAgentAccess() {
		if (!$this->guard()) { return; }

		$pick = function($value) {
			return array_key_exists((string) $value, ConfigboxAgentAccess::getModes()) ? (string) $value : ConfigboxAgentAccess::MODE_EVERYONE;
		};
		$setKinds = function(array $kinds, $value) use ($pick) {
			foreach ($kinds as $kind) {
				ConfigboxCommerce2Settings::set(ConfigboxAgentAccess::getModeSettingKey($kind), $pick($value));
			}
		};

		if (KRequest::getString('mode', '') !== '') {
			$setKinds(array_keys(ConfigboxAgentAccess::getKinds()), KRequest::getString('mode'));
		}

		if (KRequest::getString('mode_direct', '') !== '') {
			$setKinds(array(ConfigboxAgentAccess::KIND_PERSONAL, ConfigboxAgentAccess::KIND_COMPANY), KRequest::getString('mode_direct'));
		}

		foreach (array('mode_personal' => ConfigboxAgentAccess::KIND_PERSONAL, 'mode_company' => ConfigboxAgentAccess::KIND_COMPANY, 'mode_partners' => ConfigboxAgentAccess::KIND_PARTNER) as $param => $kind) {
			if (KRequest::getString($param, '') !== '') {
				$setKinds(array($kind), KRequest::getString($param));
			}
		}

		$db = KenedoPlatform::getDb();

		if (KRequest::getInt('group_id', 0) > 0 && KRequest::getString('group_access', '') !== '') {
			$db->setPreparedQuery("UPDATE `#__configbox_groups` SET `agent_access` = ? WHERE `id` = ?", array(ConfigboxAgentAccess::normaliseOverride(KRequest::getString('group_access')), KRequest::getInt('group_id')));
			$db->query();
		}

		if (KRequest::getInt('company_id', 0) > 0 && KRequest::getString('company_access', '') !== '') {
			$db->setPreparedQuery("UPDATE `#__cbx_company` SET `agent_access` = ? WHERE `id` = ?", array(ConfigboxAgentAccess::normaliseOverride(KRequest::getString('company_access')), KRequest::getInt('company_id')));
			$db->query();
		}

		if (KRequest::getString('approver', '') !== '') {
			ConfigboxCommerce2Settings::set('agent_request_approver', (KRequest::getString('approver') === 'manager') ? 'manager' : 'staff');
		}

		if (KRequest::getString('order_approval', '') !== '') {
			ConfigboxCommerce2Settings::set('agent_order_approval', (KRequest::getString('order_approval') === 'hold') ? 'hold' : 'auto');
		}

		if (KRequest::getString('notify_emails', null) !== null) {
			ConfigboxApprovalRecipients::setLegacyList('agent_notify_emails', $this->ensureNotifyAccounts(KRequest::getString('notify_emails', '')));
		}

		ConfigboxAgentAccess::flushCache();

		$account = null;
		$email = KRequest::getString('email', '');

		if ($email !== '') {

			$cbUserId = $this->cbUserIdForEmail($email);

			if (!$cbUserId) {
				$this->refuse(422, 'UNKNOWN_CUSTOMER', 'There is no customer with that e-mail address.');
				return;
			}

			if (KRequest::getString('use', '') !== '') {
				ConfigboxAgentAccess::setAccountUse($cbUserId, KRequest::getString('use'));
			}

			ConfigboxAgentAccess::flushCache();
			$resolved = ConfigboxAgentAccess::resolve($cbUserId);
			$cascade = array();
			foreach ($resolved['steps'] as $step) {
				$cascade[] = array('level' => $step['level'], 'label' => $step['label'], 'value' => $step['value'], 'decides' => $step['decides']);
			}
			$context = ConfigboxAgentAccess::getKind($cbUserId);

			$account = array(
				'cbUserId' => $cbUserId,
				'use'      => ConfigboxAgentAccess::getAccountUse($cbUserId),
				'kind'     => $context,
				'state'    => ConfigboxAgentAccess::getState($cbUserId),
				'mayUse'   => ConfigboxAgentAccess::mayUseAgents($cbUserId),
				'mode'     => $resolved['mode'],
				'level'    => $resolved['level'],
				'reason'   => ConfigboxAgentAccess::getReason($cbUserId),
				'cascade'  => $cascade,
			);
		}

		$this->sendJson(array(
			'mode'        => ConfigboxAgentAccess::getModeFor(ConfigboxAgentAccess::KIND_PERSONAL),
			'modes'       => array(
				'personal' => ConfigboxAgentAccess::getModeFor(ConfigboxAgentAccess::KIND_PERSONAL),
				'company'  => ConfigboxAgentAccess::getModeFor(ConfigboxAgentAccess::KIND_COMPANY),
				'partner'  => ConfigboxAgentAccess::getModeFor(ConfigboxAgentAccess::KIND_PARTNER),
			),
			'approver'    => ConfigboxAgentAccess::getApprover(),
			'holdsOrders' => ConfigboxAgentAccess::holdsAgentOrders(),
			'switchedOn'  => ConfigboxAgentAccess::isSwitchedOn(),
			'account'     => $account,
		));
	}

	/**
	 * Every storefront tool and the permission level it needs (ConfigboxAgentPermission) - null for a
	 * tool that has none, which would be refused to every customer's agent.
	 *
	 * Response: {tools: {name: level|null}, levels: [read, configure, quotes, orders]}
	 */
	public function getAgentToolLevels() {
		if (!$this->guard()) { return; }

		$tools = array();

		foreach (array_keys(ConfigboxStorefrontMcpHelper::getTools()) as $name) {
			$tools[$name] = ConfigboxAgentPermission::getToolLevel($name);
		}

		$this->sendJson(array('tools' => $tools, 'levels' => array_keys(ConfigboxAgentPermission::getRanks())));
	}

	/**
	 * Run one core update script again - they are idempotent, so a spec can put old data in place and
	 * check what the script makes of it.
	 *
	 * Request: version (e.g. 3.8.95)
	 * Response: {ran: version}
	 */
	public function rerunUpdateScript() {
		if (!$this->guard()) { return; }

		$version = KRequest::getString('version', '');
		$file = __DIR__.'/../helpers/updates/'.$version.'.php';

		if (!preg_match('/^\d+\.\d+\.\d+$/', $version) || !is_file($file)) {
			$this->refuse(422, 'UNKNOWN_SCRIPT', 'There is no update script with that version.');
			return;
		}

		require($file);
		ConfigboxAgentAccess::flushCache();

		$this->sendJson(array('ran' => $version));
	}

	/**
	 * Remove every request to use an AI agent, every connection and every pending store approval, and
	 * put the settings back to the defaults: the three kinds on everyone, every customer group, company
	 * and customer on inherit, staff decide, auto. For a spec's clean start.
	 *
	 * Response: {reset: true}
	 */
	public function resetAgentAccess() {
		if (!$this->guard()) { return; }

		$db = KenedoPlatform::getDb();

		$statements = array("DELETE FROM `#__cbx_agent_request`", "DELETE FROM `#__cbx_agent_connection`",
			"UPDATE `#__configbox_users` SET `agent_use` = 'inherit' WHERE `agent_use` != 'inherit'",
			"UPDATE `#__cbx_quote` SET `store_approval_status` = NULL WHERE `store_approval_status` = 'pending'");

		// Every customer group and company back to "As the level above".
		foreach (array('#__configbox_groups', '#__cbx_company') as $table) {
			if (ConfigboxUpdateHelper::tableFieldExists($table, 'agent_access')) {
				$statements[] = "UPDATE `".$table."` SET `agent_access` = 'inherit' WHERE `agent_access` != 'inherit'";
			}
		}

		foreach ($statements as $sql) {
			$db->setQuery($sql);
			$db->query();
		}

		ConfigboxCommerce2Settings::set('agent_access_mode', 'everyone');
		ConfigboxCommerce2Settings::set('agent_access_direct', 'everyone');
		foreach (array_keys(ConfigboxAgentAccess::getKinds()) as $kind) {
			ConfigboxCommerce2Settings::set(ConfigboxAgentAccess::getModeSettingKey($kind), 'everyone');
		}
		ConfigboxCommerce2Settings::set('agent_request_approver', 'staff');
		ConfigboxCommerce2Settings::set('agent_order_approval', 'auto');
		ConfigboxApprovalRecipients::setLegacyList('agent_notify_emails', '');
		ConfigboxAgentAccess::flushCache();

		// The test-only allowance for downloads from the site itself does not outlive a reset.
		ConfigboxSystemVars::setVar(ConfigboxRemoteFileHelper::OWN_HOST_VAR, '0');

		$this->sendJson(array('reset' => true));
	}

	/**
	 * Lets the store download a file for an upload question from its OWN host name, which is
	 * otherwise refused like every loopback or private address. The suite serves its fixture files
	 * from the site; nothing else switches this on.
	 *
	 * Request: allow (1|0)
	 * Response: {allowed: bool}
	 */
	public function setRemoteFileOwnHost() {
		if (!$this->guard()) { return; }

		$allow = (KRequest::getInt('allow', 0) === 1);

		ConfigboxSystemVars::setVar(ConfigboxRemoteFileHelper::OWN_HOST_VAR, $allow ? '1' : '0');

		$this->sendJson(array('allowed' => $allow));
	}

	/**
	 * Runs the store's checks on AI agents' calls (ConfigboxAgentCheckHelper) on a made-up call with a
	 * made-up history, and answers what they found. Nothing is stored. This is how every check is
	 * pinned on its own - also the ones for faults the store no longer produces.
	 *
	 * Request: input (JSON: call {tool, args, result, outcome, reason}, history [the same], facts
	 *          {carts, positions, currentCartId, closedNow, callCount, addedToCart, unknownArguments},
	 *          only [check ids])
	 * Response: {findings: [{check, kind, severity, description, step, key}], checks: {id: {kind, severity, title}}}
	 */
	public function runAgentChecks() {
		if (!$this->guard()) { return; }

		$input = json_decode((string) KRequest::getVar('input', '{}', 'METHOD', 'raw'), true);

		$this->sendJson(array(
			'findings' => ConfigboxAgentCheckHelper::runIsolated(is_array($input) ? $input : array()),
			'checks'   => ConfigboxAgentCheckHelper::describeChecks(),
		));
	}

	/**
	 * The latest session of an AI agent's connection as its review would read it: the text
	 * ConfigboxAgentJournalHelper::buildTranscript() gives the model, and whether the session is due
	 * for a review. No model is called.
	 *
	 * Request: connection (the connection's name)
	 * Response: {found, id, reference, turnCount, findingCount, due, transcript}
	 */
	public function getAgentSessionTranscript() {
		if (!$this->guard()) { return; }

		$db = KenedoPlatform::getDb();
		$db->setPreparedQuery("SELECT `id` FROM `#__configbox_chat_conversations` WHERE `persona` = ? AND `connection_name` = ? ORDER BY `id` DESC LIMIT 1",
			array(ConfigboxAgentJournalHelper::PERSONA, KRequest::getString('connection', '')));
		$id = (int) $db->loadResult();

		$session = $id ? KenedoModel::getModel('ConfigboxModelChatConversations')->getJournalConversation($id) : null;

		if (!$session) {
			$this->sendJson(array('found' => false));
			return;
		}

		$this->sendJson(array(
			'found'        => true,
			'id'           => $id,
			'reference'    => (string) $session->reference,
			'turnCount'    => (int) $session->turn_count,
			'findingCount' => (int) $session->finding_count,
			'due'          => ConfigboxChatAdvisorHelper::isConversationDue($id),
			'transcript'   => ConfigboxAgentJournalHelper::buildTranscript($session),
		));
	}

	/**
	 * File a customer's request to use an AI agent, as the storefront form does.
	 *
	 * Request: email, purpose, software, intent, company
	 * Response: {filed, requestId, state, mails[]} or {filed: false, error}
	 */
	public function fileAgentRequest() {
		if (!$this->guard()) { return; }

		$cbUserId = $this->cbUserIdForEmail(KRequest::getString('email', ''));

		try {
			$request = ConfigboxAgentAccess::fileRequest($cbUserId, array(
				'purpose'      => KRequest::getString('purpose', ''),
				'software'     => KRequest::getString('software', ''),
				'intent'       => KRequest::getString('intent', 'read'),
				'company_name' => KRequest::getString('company', ''),
			));
			$this->sendJson(array('filed' => true, 'requestId' => (int) $request->id, 'state' => ConfigboxAgentAccess::getState($cbUserId), 'mails' => ConfigboxCommerce2PartnerMail::$dispatched));
		}
		catch (Exception $e) {
			$this->sendJson(array('filed' => false, 'error' => $e->getMessage()));
		}
	}

	/**
	 * Decide a request to use an AI agent, as the back office's Account requests screen does.
	 *
	 * Request: request_id, decision (approve|reject), note
	 * Response: {decided, status, use, mails[]} or {decided: false, error}
	 */
	public function decideAgentRequest() {
		if (!$this->guard()) { return; }

		try {
			$request = ConfigboxAgentAccess::decideRequest(KRequest::getInt('request_id'), (KRequest::getString('decision', '') === 'approve'), KRequest::getString('note', ''), 0);
			$this->sendJson(array('decided' => true, 'status' => (string) $request->status, 'use' => ConfigboxAgentAccess::getAccountUse((int) $request->cb_user_id), 'mails' => ConfigboxCommerce2PartnerMail::$dispatched));
		}
		catch (Exception $e) {
			$this->sendJson(array('decided' => false, 'error' => $e->getMessage()));
		}
	}

	/**
	 * What waits: the requests to use an AI agent and the agent orders the store holds.
	 *
	 * Response: {requests: [{id, customerId, email, purpose}], orders: [{quoteId, quoteNumber, agent, totalNet}]}
	 */
	public function getAgentQueues() {
		if (!$this->guard()) { return; }

		$requests = array();
		foreach (ConfigboxAgentAccess::getPendingRequests() as $row) {
			$requests[] = array('id' => (int) $row->id, 'customerId' => (int) $row->cb_user_id, 'email' => (string) $row->email, 'purpose' => (string) $row->purpose);
		}

		$orders = array();
		foreach (ConfigboxAgentAccess::getPendingStoreApprovals() as $row) {
			$orders[] = array('quoteId' => (int) $row->id, 'quoteNumber' => (string) $row->quote_number, 'agent' => ConfigboxAgentAccess::getAgentLabel($row), 'totalNet' => (string) $row->total_net);
		}

		$this->sendJson(array('requests' => $requests, 'orders' => $orders));
	}

	/**
	 * The store approves or declines an agent's order, as "Agent orders waiting for approval" does.
	 *
	 * Request: quote_id, decision (approve|decline), note
	 * Response: {decided, orderId, mails[]} or {decided: false, error}
	 */
	public function decideAgentOrder() {
		if (!$this->guard()) { return; }

		try {
			$orderId = ConfigboxAgentAccess::decideStoreApproval(KRequest::getInt('quote_id'), (KRequest::getString('decision', '') === 'approve'), KRequest::getString('note', ''), 0);
			$this->sendJson(array('decided' => true, 'orderId' => (int) $orderId, 'mails' => ConfigboxCommerce2PartnerMail::$dispatched));
		}
		catch (Exception $e) {
			$this->sendJson(array('decided' => false, 'error' => $e->getMessage()));
		}
	}

	/**
	 * Set the limits of a customer's connection, as the storefront's "AI agents" page does.
	 *
	 * Request: email, client_id (the OAuth or machine client), order_limit_net, order_limit_month_net
	 * Response: {saved, limits: {perOrder, perMonth}}
	 */
	public function setAgentConnectionLimits() {
		if (!$this->guard()) { return; }

		$cbUserId = $this->cbUserIdForEmail(KRequest::getString('email', ''));

		$db = KenedoPlatform::getDb();
		$db->setPreparedQuery("SELECT `id`, `client_id`, `cb_user_id` FROM `#__configbox_api_tokens` WHERE `client_id` = ? AND `cb_user_id` = ? ORDER BY `id` DESC LIMIT 1", array(KRequest::getString('client_id', ''), $cbUserId));
		$token = $db->loadObject();

		if (!$token) {
			$this->refuse(422, 'UNKNOWN_CONNECTION', 'That client holds no token for that customer.');
			return;
		}

		$saved = ConfigboxAgentAccess::saveConnectionLimits((int) $token->id, $cbUserId, KRequest::getString('order_limit_net', ''), KRequest::getString('order_limit_month_net', ''));

		$this->sendJson(array('saved' => $saved, 'limits' => ConfigboxAgentAccess::getConnectionLimits(ConfigboxApiTokenHelper::getConnectionKey($token))));
	}

	/**
	 * Which storefront tools are listed, and which are refused by name, on a host platform that owns
	 * the cart and/or the checkout - without being on one.
	 *
	 * Request: owns_cart, owns_checkout, may_place_host_orders (0|1 each), call (optional tool name to run)
	 * Response: {tools: string[], refused: string|null}
	 */
	public function getStorefrontToolsForHost() {
		if (!$this->guard()) { return; }

		ConfigboxStorefrontCommerceHelper::$hostFacts = array(
			'ownsCart'           => (KRequest::getInt('owns_cart') === 1),
			'ownsCheckout'       => (KRequest::getInt('owns_checkout') === 1),
			'mayPlaceHostOrders' => (KRequest::getInt('may_place_host_orders') === 1),
		);

		$names = array();
		foreach (ConfigboxStorefrontMcpHelper::getToolDefinitions() as $definition) {
			$names[] = $definition['name'];
		}

		$refused = null;
		$call = KRequest::getString('call', '');

		if ($call !== '') {
			try {
				ConfigboxStorefrontMcpHelper::run($call, array());
			}
			catch (Exception $e) {
				$refused = $e->getMessage();
			}
		}

		ConfigboxStorefrontCommerceHelper::$hostFacts = null;

		$this->sendJson(array('tools' => $names, 'refused' => $refused));
	}

	// --- System accesses for purchasing and ERP systems (ConfigboxMachineAccess) -------------------

	/**
	 * One access as a spec reads it: the row's projection, the setup values, the check, the service
	 * account's party and its place in the company.
	 *
	 * @param object|null $access
	 * @return array|null
	 */
	protected function describeMachineAccess($access) {

		if (!$access) {
			return null;
		}

		$membership = $access->service_party_id ? ConfigboxCommerce2Mandate::getMembership((int) $access->service_party_id) : null;

		return array(
			'access'         => ConfigboxMachineAccess::project($access),
			'serviceUserId'  => (int) $access->service_cb_user_id,
			'servicePartyId' => (int) $access->service_party_id,
			'membership'     => $membership ? array('role' => (string) $membership->role, 'orderLimitNet' => $membership->order_limit_net, 'orderLimitMonthNet' => $membership->order_limit_month_net, 'companyPartyId' => (int) $membership->to_party_id) : null,
			'setup'          => ($access->status === ConfigboxMachineAccess::STATUS_ACTIVE) ? ConfigboxMachineAccess::getSetupValues($access) : null,
			'checks'         => ConfigboxMachineAccess::checkSetup($access),
			'lastUsed'       => ConfigboxMachineAccess::getLastUsed($access),
		);
	}

	/**
	 * What the "Purchasing and ERP systems" part offers one customer, and set the per-kind setting
	 * where the store has one (job U, 3.8.80).
	 *
	 * Request: email; kind_setting (direct|partners) + kind_mode (everyone|on_request|none), optional
	 * Response: {context, perKindSupported}
	 */
	public function getMachineAccessContext() {
		if (!$this->guard()) { return; }

		$perKind = method_exists('ConfigboxAgentAccess', 'getModeForUser');
		$setting = KRequest::getKeyword('kind_setting', '');

		if ($perKind && $setting !== '') {
			ConfigboxCommerce2Settings::set(($setting === 'partners') ? 'agent_access_partners' : 'agent_access_direct', KRequest::getKeyword('kind_mode', 'everyone'));
			ConfigboxAgentAccess::flushCache();
		}

		$this->sendJson(array('context' => ConfigboxMachineAccess::getContext($this->cbUserIdForEmail(KRequest::getString('email', ''))), 'perKindSupported' => $perKind));
	}

	/**
	 * Ask for (or set up) an access as the customer's form does.
	 *
	 * Request: email, fields (JSON: name, software, purpose, contact_name, contact_email, volume, powers,
	 *          order_limit_net, order_limit_month_net, punchout, ip_allowlist)
	 * Response: {filed, id, created, secret, punchoutSecret, described, mails[]} or {filed: false, error, issues}
	 */
	public function requestMachineAccess() {
		if (!$this->guard()) { return; }

		$fields = json_decode(KRequest::getVar('fields', '{}', 'METHOD'), true);

		try {
			$result = ConfigboxMachineAccess::request($this->cbUserIdForEmail(KRequest::getString('email', '')), is_array($fields) ? $fields : array());
			$this->sendJson(array(
				'filed'          => true,
				'id'             => (int) $result['access']->id,
				'created'        => (bool) $result['created'],
				'secret'         => $result['secret'],
				'punchoutSecret' => $result['punchoutSecret'],
				'described'      => $this->describeMachineAccess(ConfigboxMachineAccess::get((int) $result['access']->id)),
				'mails'          => ConfigboxCommerce2PartnerMail::$dispatched,
			));
		}
		catch (KenedoValidationException $e) {
			$this->sendJson(array('filed' => false, 'error' => $e->getMessage(), 'issues' => $e->getMessagesByField()));
		}
	}

	/**
	 * The store decides a request, as its card under Account requests does.
	 *
	 * Request: id, decision (approve|reject), note
	 * Response: {decided, described, mails[]} or {decided: false, error}
	 */
	public function decideMachineAccess() {
		if (!$this->guard()) { return; }

		try {
			$access = ConfigboxMachineAccess::decide(KRequest::getInt('id'), (KRequest::getString('decision', '') === 'approve'), KRequest::getString('note', ''), 0);
			$this->sendJson(array('decided' => true, 'described' => $this->describeMachineAccess($access), 'mails' => ConfigboxCommerce2PartnerMail::$dispatched));
		}
		catch (Exception $e) {
			$this->sendJson(array('decided' => false, 'error' => $e->getMessage()));
		}
	}

	/**
	 * A new secret, as the customer's button makes it.
	 *
	 * Request: email, id, which (client|punchout)
	 * Response: {secret, described, mails[]} or {secret: null, error}
	 */
	public function machineAccessSecret() {
		if (!$this->guard()) { return; }

		try {
			$secret = ConfigboxMachineAccess::newSecret(KRequest::getInt('id'), $this->cbUserIdForEmail(KRequest::getString('email', '')), KRequest::getKeyword('which', 'client'), KRequest::getInt('overlap', 0));
			$access = ConfigboxMachineAccess::get(KRequest::getInt('id'));
			$this->sendJson(array('secret' => $secret, 'previousUntil' => array('client' => $access->secret_prev_until, 'punchout' => $access->punchout_prev_until), 'described' => $this->describeMachineAccess($access), 'mails' => ConfigboxCommerce2PartnerMail::$dispatched));
		}
		catch (Exception $e) {
			$this->sendJson(array('secret' => null, 'error' => $e->getMessage()));
		}
	}

	/**
	 * How the system signs in, as the customer's form switches it.
	 *
	 * Request: email, id, auth_method (client_secret|private_key_jwt|api_key), public_key_pem, jwks_url
	 * Response: {switched, secret (new secret or API key, else null), authMethod} or {switched: false, error}
	 */
	public function machineAccessSignIn() {
		if (!$this->guard()) { return; }

		try {
			$secret = ConfigboxMachineAccess::setSignIn(KRequest::getInt('id'), $this->cbUserIdForEmail(KRequest::getString('email', '')), KRequest::getKeyword('auth_method', ''), array(
				'public_key_pem' => KRequest::getVar('public_key_pem', '', 'METHOD'),
				'jwks_url'       => KRequest::getString('jwks_url', ''),
			));
			$access = ConfigboxMachineAccess::get(KRequest::getInt('id'));
			$this->sendJson(array('switched' => true, 'secret' => $secret, 'authMethod' => $access->auth_method, 'setup' => ConfigboxMachineAccess::getSetupValues($access)));
		}
		catch (Exception $e) {
			$this->sendJson(array('switched' => false, 'error' => $e->getMessage()));
		}
	}

	/**
	 * Limits and the address list, as the customer's form saves them.
	 *
	 * Request: email, id, order_limit_net, order_limit_month_net, ip_allowlist
	 * Response: {saved, described} or {saved: false, error}
	 */
	public function machineAccessSettings() {
		if (!$this->guard()) { return; }

		try {
			$access = ConfigboxMachineAccess::saveSettings(KRequest::getInt('id'), $this->cbUserIdForEmail(KRequest::getString('email', '')), array(
				'order_limit_net'       => KRequest::getString('order_limit_net', ''),
				'order_limit_month_net' => KRequest::getString('order_limit_month_net', ''),
				'ip_allowlist'          => KRequest::getString('ip_allowlist', ''),
			));
			$this->sendJson(array('saved' => true, 'described' => $this->describeMachineAccess($access)));
		}
		catch (Exception $e) {
			$this->sendJson(array('saved' => false, 'error' => $e->getMessage()));
		}
	}

	/**
	 * End an access - as the customer (email given) or as the store (no email).
	 *
	 * Request: id, email (optional)
	 * Response: {revoked, described, mails[]} or {revoked: false, error}
	 */
	public function revokeMachineAccess() {
		if (!$this->guard()) { return; }

		$email = KRequest::getString('email', '');

		try {
			$access = ($email !== '')
				? ConfigboxMachineAccess::revoke(KRequest::getInt('id'), 'customer', $this->cbUserIdForEmail($email))
				: ConfigboxMachineAccess::revoke(KRequest::getInt('id'), 'store');
			$this->sendJson(array('revoked' => true, 'described' => $this->describeMachineAccess($access), 'mails' => ConfigboxCommerce2PartnerMail::$dispatched));
		}
		catch (Exception $e) {
			$this->sendJson(array('revoked' => false, 'error' => $e->getMessage()));
		}
	}

	/**
	 * One access, and the queue the store sees.
	 *
	 * Request: id
	 * Response: {described, queue: [ids]}
	 */
	public function getMachineAccess() {
		if (!$this->guard()) { return; }

		$queue = array();
		foreach (ConfigboxMachineAccess::getQueueRows() as $row) {
			$queue[] = (int) $row->id;
		}

		$this->sendJson(array('described' => $this->describeMachineAccess(ConfigboxMachineAccess::get(KRequest::getInt('id'))), 'queue' => $queue));
	}

	// ---------------------------------------------------------------------------------------------
	// PunchOut orders and documents (ConfigboxPunchoutOrderHelper, ConfigboxPunchoutDocuments)
	// ---------------------------------------------------------------------------------------------

	/**
	 * Sets an account's PunchOut settings as the back office does.
	 *
	 * Request: account_id, fields (JSON - ConfigboxPunchoutHelper::saveAccountSettings())
	 * Response: {account} or {error, issues}
	 */
	public function punchoutAccountSettings() {
		if (!$this->guard()) { return; }

		$fields = json_decode(KRequest::getVar('fields', '{}', 'METHOD'), true);

		try {
			ConfigboxPunchoutHelper::saveAccountSettings(KRequest::getInt('account_id'), is_array($fields) ? $fields : array());
		}
		catch (KenedoValidationException $e) {
			$this->sendJson(array('error' => $e->getMessage(), 'issues' => $e->getMessagesByField()));
			return;
		}

		$this->sendJson(array('account' => ConfigboxPunchoutHelper::getAccount(KRequest::getInt('account_id'))));
	}

	/**
	 * Sets the store's supplier network account (fields JSON: enabled, anid, senderIdentity, orderUrl,
	 * testUrl, secret); with `clear`, switches it off and forgets the secret.
	 */
	public function punchoutNetworkSettings() {
		if (!$this->guard()) { return; }

		if (KRequest::getInt('clear', 0)) {
			ConfigboxSystemVars::setVar('punchout_network_enabled', '0');
			ConfigboxSystemVars::setVar('punchout_network_secret', '');
			$this->sendJson(array('network' => ConfigboxPunchoutHelper::getNetworkSettings()));
			return;
		}

		$fields = json_decode(KRequest::getVar('fields', '{}', 'METHOD'), true);

		try {
			ConfigboxPunchoutHelper::saveNetworkSettings(is_array($fields) ? $fields : array());
		}
		catch (KenedoValidationException $e) {
			$this->sendJson(array('error' => $e->getMessage(), 'issues' => $e->getMessagesByField()));
			return;
		}

		$this->sendJson(array('network' => ConfigboxPunchoutHelper::getNetworkSettings()));
	}

	/** A new secret for a PunchOut account (account_id, overlap seconds). Response: {secret, previousUntil}. */
	public function punchoutSetSecret() {
		if (!$this->guard()) { return; }
		$this->sendJson(ConfigboxPunchoutHelper::setSecret(KRequest::getInt('account_id'), '', KRequest::getInt('overlap', 0)));
	}

	/**
	 * Moves an order on as the back office would: status (pending, confirmed, shipped, completed,
	 * cancelled), carrier, tracking_number, paid (1). Through the order model's store(), so webhooks
	 * and the documents back follow exactly as they do there.
	 */
	public function punchoutOrderChange() {
		if (!$this->guard()) { return; }

		$orderId = KRequest::getInt('order_id');
		$model = KenedoModel::getModel('ConfigboxModelSalesOrder');
		$record = $model->getRecord($orderId);

		if (!$record) {
			$this->refuse(404, 'NO_ORDER', 'There is no order '.$orderId.'.');
			return;
		}

		foreach (array('status', 'carrier', 'tracking_number') as $key) {
			$value = KRequest::getString($key, '');
			if ($value !== '') {
				$record->$key = $value;
			}
		}

		if (KRequest::getInt('paid', 0)) {
			$record->paid = 1;
			$record->paid_on = KenedoTimeHelper::getFormattedOnly('now', 'datetime');
		}

		$model->prepareForStorage($record);
		$model->store($record);

		$this->sendJson(array('order' => ConfigboxApiRepresentation::get('order', $orderId)));
	}

	/**
	 * What came of a purchase order: the order requests of an account, the documents sent back, and an
	 * order's row (order_id).
	 */
	public function punchoutOrders() {
		if (!$this->guard()) { return; }

		$accountId = KRequest::getInt('account_id');
		$orderId = KRequest::getInt('order_id');
		$order = null;

		if ($orderId) {
			$db = KenedoPlatform::getDb();
			$db->setQuery("SELECT `id`, `order_number`, `status`, `customer_reference`, `source`, `paid`, `total_net`, `shipping_address_snapshot`, `billing_address_snapshot`, `origin_quote_id` FROM `#__cbx_order` WHERE `id` = ".$orderId);
			$order = $db->loadAssoc();
		}

		$documents = array();
		foreach (ConfigboxPunchoutDocuments::getLog($accountId, 50) as $row) {
			$documents[] = (array) $row;
		}

		$requests = array();
		foreach (ConfigboxPunchoutOrderHelper::getOrderRequests($accountId, 50) as $row) {
			$requests[] = (array) $row;
		}

		$this->sendJson(array('requests' => $requests, 'documents' => $documents, 'order' => $order));
	}

	/** Sends a test document to an account's address (account_id). */
	public function punchoutSendTest() {
		if (!$this->guard()) { return; }
		try {
			$this->sendJson(array('document' => ConfigboxPunchoutDocuments::sendTest(KRequest::getInt('account_id'))));
		}
		catch (KenedoValidationException $e) {
			$this->refuse(422, 'PUNCHOUT_REFUSED', $e->getMessage());
		}
	}

	/** Runs the documents' delivery pass now, everything waiting included (force). */
	public function punchoutDeliverDue() {
		if (!$this->guard()) { return; }
		if (KRequest::getInt('force', 0)) {
			$db = KenedoPlatform::getDb();
			$db->setQuery("UPDATE `#__cbx_punchout_document` SET `next_attempt_at` = '".gmdate('Y-m-d H:i:s')."' WHERE `status` IN ('pending', 'retrying')");
			$db->query();
		}
		$this->sendJson(ConfigboxPunchoutDocuments::deliverDue(100));
	}

	/**
	 * Sign-in security for the account security specs (tests/specs/frontend/account-security.spec.ts).
	 *
	 * Params: op and
	 *   - policies                     -> {policies: {kind: policy}}
	 *   - setPolicy  kind, policy      -> {policies}            (policy '' removes the key: the default again)
	 *   - state      email             -> {userId, platformUserId, kind, policy, factors, resets, promptMode}
	 *   - clear      email             -> {removed}             (every factor, the prompt state, the use
	 *                                                            records and the reset log of that account)
	 *   - managerSwitch value          -> {on}                  (regional managers' `security_reset`; '' = default)
	 *   - joinCompany / leaveCompany  email, company_name -> {companyId}
	 *   - ownStore   action, user, ... -> ConfigBox's own factor store (WordPress, Magento, standalone),
	 *                driven through the STANDALONE platform's account security methods on this site (see
	 *                ownStore() below). `user` must start with "e2e-" - it is a platform user id of the
	 *                store, no account of this site.
	 * Factors are listed as getFactors() lists them - no secrets.
	 */
	public function accountSecurity() {
		if (!$this->guard()) { return; }

		$op = KRequest::getKeyword('op', '');
		$db = KenedoPlatform::getDb();

		if ($op === 'ownStore') {
			$this->ownStore();
			return;
		}

		if ($op === 'policies' || $op === 'setPolicy') {

			if ($op === 'setPolicy') {
				$kind = KRequest::getKeyword('kind', '');
				$policy = KRequest::getKeyword('policy', '');
				if (!in_array($kind, ConfigboxAccountSecurity::KINDS, true) || ($policy !== '' && !array_key_exists($policy, ConfigboxAccountSecurity::getPolicies()))) {
					$this->refuse(422, 'INVALID', 'Unknown kind or policy.');
					return;
				}
				if ($policy === '') {
					$db->setPreparedQuery("DELETE FROM `#__cbx_commerce2_sysvar` WHERE `k` = :key", array('key' => ConfigboxAccountSecurity::getPolicySettingKey($kind)));
					$db->query();
					ConfigboxCommerce2Settings::flushCache();
				}
				else {
					ConfigboxCommerce2Settings::set(ConfigboxAccountSecurity::getPolicySettingKey($kind), $policy);
				}
			}

			$policies = array();
			foreach (ConfigboxAccountSecurity::KINDS as $kind) {
				$policies[$kind] = ConfigboxAccountSecurity::getPolicy($kind);
			}
			$this->sendJson(array('policies' => $policies));
			return;
		}

		if ($op === 'managerSwitch') {
			// The regional sales managers' switch `security_reset`: '1', '0', or '' for the default (off).
			$value = KRequest::getString('value', '');
			$key = ConfigboxCommerce2ManagerScope::getSwitchSettingKey('security_reset');
			if ($value === '') {
				$db->setPreparedQuery("DELETE FROM `#__cbx_commerce2_sysvar` WHERE `k` = :key", array('key' => $key));
				$db->query();
				ConfigboxCommerce2Settings::flushCache();
			}
			else {
				ConfigboxCommerce2Settings::set($key, ($value === '1') ? '1' : '0');
			}
			$this->sendJson(array('on' => ConfigboxCommerce2ManagerScope::isSwitchedOn('security_reset')));
			return;
		}

		$email = KRequest::getString('email', '');
		$cbUserId = (int) ConfigboxUserHelper::getUserIdByEmail($email);
		$platformUserId = $cbUserId ? ConfigboxAccountSecurity::getPlatformUserId($cbUserId) : '';

		if (!$cbUserId || $platformUserId === '') {
			$this->refuse(404, 'NOT_FOUND', 'No customer account with a login for that e-mail.');
			return;
		}

		if ($op === 'state') {
			$this->sendJson(array(
				'userId' => $cbUserId,
				'platformUserId' => $platformUserId,
				'kind' => ConfigboxAccountSecurity::getAccountKind($cbUserId),
				'policy' => ConfigboxAccountSecurity::getPolicyFor($cbUserId),
				'factors' => ConfigboxAccountSecurity::getFactors($cbUserId),
				'resets' => ConfigboxAccountSecurity::getResets($cbUserId),
				'promptMode' => ConfigboxAccountSecurity::getPromptMode($cbUserId),
			));
			return;
		}

		if ($op === 'joinCompany' || $op === 'leaveCompany') {
			// The account as one of the people of a company (by name) - for the regional manager's case.
			$db->setPreparedQuery("SELECT `id` FROM `#__cbx_company` WHERE `company_name` = :name ORDER BY `id` LIMIT 1", array('name' => KRequest::getString('company_name', '')));
			$companyId = (int) $db->loadResult();
			if (!$companyId) {
				$this->refuse(404, 'NOT_FOUND', 'No company of that name.');
				return;
			}
			if ($op === 'joinCompany') {
				ConfigboxCommerce2Partner::addPersonByCbUser($companyId, $cbUserId);
			}
			else {
				foreach (ConfigboxCommerce2Partner::getPeople($companyId) as $person) {
					if ((int) $person->shop_user_id === $cbUserId) {
						ConfigboxCommerce2Partner::removePersonParty($companyId, (int) $person->party_id);
					}
				}
			}
			ConfigboxCommerce2Partner::flushCache();
			$this->sendJson(array('companyId' => $companyId));
			return;
		}

		if ($op === 'clear') {
			$removed = KenedoPlatform::p()->removeAllSignInFactors($platformUserId);
			$db->setPreparedQuery("DELETE FROM `#__configbox_signin_security` WHERE `user_id` = :id", array('id' => $cbUserId));
			$db->query();
			$db->setPreparedQuery("DELETE FROM `#__configbox_signin_security_resets` WHERE `user_id` = :id", array('id' => $cbUserId));
			$db->query();
			$db->setPreparedQuery("DELETE FROM `#__configbox_signin_factor_use` WHERE `platform_user_id` = :id", array('id' => $platformUserId));
			$db->query();
			ConfigboxRateLimitHelper::reset('signin_second_step', 'account:'.$platformUserId);
			ConfigboxRateLimitHelper::reset('signin_second_step', 'setup:'.$platformUserId);
			$this->sendJson(array('removed' => (bool) $removed));
			return;
		}

		$this->refuse(422, 'INVALID', 'Unknown op.');
	}

	/**
	 * ConfigBox's own factor store through the standalone platform's methods - the same delegation
	 * WordPress and Magento 2 have - so the store (TOTP, hashed backup codes, the WebAuthn subset, the
	 * encryption) is proven on this site's PHP and database. Pending secrets and passkey challenges
	 * are in ConfigBox's session: call it with the cookies of the page that runs the ceremony.
	 *
	 * Params: user (platform user id, "e2e-..."), action and
	 *   - reset                          -> {removed}
	 *   - factors                        -> {factors, needsSecondStep}
	 *   - rows                           -> {rows: [{kind, secretPrefix, secretLength, hashes?}]} - the stored
	 *                                        form, to prove encryption / hashing (never the secret itself)
	 *   - totpStart                      -> {secret, uri}
	 *   - totpConfirm  code, title       -> confirmAuthenticatorSetup()
	 *   - check        kind, code        -> {ok}
	 *   - backupCodes                    -> {codes}
	 *   - remove       factor_id         -> {ok}
	 *   - rename       factor_id, title  -> {ok}
	 *   - passkeyCreateOptions           -> {options, relyingParty}
	 *   - passkeySave  response, title   -> savePasskey()
	 *   - passkeyGetOptions              -> {options}
	 *   - passkeyCheck response          -> {ok}
	 */
	protected function ownStore() {

		$user = KRequest::getString('user', '');
		$action = KRequest::getKeyword('action', '');

		if (strpos($user, 'e2e-') !== 0) {
			$this->refuse(422, 'INVALID', 'user must start with e2e-.');
			return;
		}

		if (!class_exists('KenedoPlatformStandalone', false)) {
			require_once __DIR__.'/../external/kenedo/platforms/standalone/general.php';
		}
		$platform = new KenedoPlatformStandalone();
		$store = new ConfigboxSignInFactorStore($platform);

		switch ($action) {

			case 'reset':
				$this->sendJson(array('removed' => $platform->removeAllSignInFactors($user)));
				return;

			case 'factors':
				$this->sendJson(array('factors' => $platform->getSignInFactors($user), 'needsSecondStep' => $platform->needsSecondSignInStep($user), 'support' => $platform->getAccountSecuritySupport()));
				return;

			case 'rows':
				$db = KenedoPlatform::getDb();
				$db->setPreparedQuery("SELECT `kind`, `secret`, `credential_id`, `sign_count`, `last_step` FROM `".ConfigboxSignInFactorStore::TABLE."` WHERE `platform_user_id` = :user ORDER BY `id`", array('user' => $user));
				$rows = array();
				foreach ($db->loadObjectList() ?: array() as $row) {
					$entry = array('kind' => $row->kind, 'secretPrefix' => substr((string) $row->secret, 0, 7), 'secretLength' => strlen((string) $row->secret), 'signCount' => (int) $row->sign_count, 'lastStep' => (int) $row->last_step);
					if ($row->kind === 'backup_codes') {
						$entry['hashes'] = json_decode((string) $row->secret, true);
					}
					$rows[] = $entry;
				}
				$this->sendJson(array('rows' => $rows));
				return;

			case 'totpStart':
				$this->sendJson($platform->startAuthenticatorSetup($user, $user.'@example.test', 'E2E store'));
				return;

			case 'totpConfirm':
				$this->sendJson($platform->confirmAuthenticatorSetup($user, KRequest::getString('code', ''), KRequest::getString('title', '')));
				return;

			case 'check':
				$this->sendJson(array('ok' => $platform->checkSecondFactorCode($user, KRequest::getKeyword('kind', ''), KRequest::getString('code', ''))));
				return;

			case 'backupCodes':
				$this->sendJson(array('codes' => $platform->createBackupCodes($user)));
				return;

			case 'remove':
				$this->sendJson(array('ok' => $platform->removeSignInFactor($user, KRequest::getString('factor_id', ''))));
				return;

			case 'rename':
				$this->sendJson(array('ok' => $platform->renamePasskey($user, KRequest::getString('factor_id', ''), KRequest::getString('title', ''))));
				return;

			case 'passkeyCreateOptions':
				$this->sendJson(array('options' => $platform->getPasskeyRegistrationOptions($user), 'relyingParty' => $store->getRelyingParty()));
				return;

			case 'passkeySave':
				$this->sendJson($platform->savePasskey($user, (string) KRequest::getVar('response', '', 'METHOD', 'raw'), KRequest::getString('title', '')));
				return;

			case 'passkeyGetOptions':
				$this->sendJson(array('options' => $platform->getPasskeySignInOptions($user)));
				return;

			case 'passkeyCheck':
				$this->sendJson(array('ok' => $platform->checkPasskeySignIn($user, (string) KRequest::getVar('response', '', 'METHOD', 'raw'))));
				return;
		}

		$this->refuse(422, 'INVALID', 'Unknown action.');
	}

	/**
	 * Approvals (3.8.162) - one probe for the approvals model, its recipients and the setup groups.
	 * `action`:
	 *   setup       ensureAll() as install/upgrade runs it. `remove_role` deletes that role's group first;
	 *               `pretend_missing` treats that role's parent group as missing. Answers the result, the
	 *               roles without a parent, the groups and access levels by role, the approvals
	 *               permission's rule and the setup checklist's keys.
	 *   recipients  `config` (JSON) replaces the recipients when given; answers the resolved recipients of
	 *               `type`: email, platformUserId, canDecide, language.
	 *   notify      tells the recipients of a sales partner request (`employee_id`) the real way;
	 *               answers the e-mails (to, subject).
	 *   pending     as `as_user`: what waits for that account (type, id).
	 *   decide      as `as_user`: decides `type` `id` (`decision` approve | decline); answers decided,
	 *               error, alreadyDecided.
	 *   backfill    ConfigboxGroupBackfill::run(`dry_run`); answers the report.
	 *   legacy      reads `partner_notify_emails` etc. as the settings API does now (`key`).
	 *   import      the upgrade's import of the old e-mail lists: empties the recipients, writes the
	 *               lists given (comma-separated), imports them and moves them to accounts (3.8.285);
	 *               answers the config and what was converted and dropped.
	 *   convert     the move to accounts only (3.8.285): writes `raw` (JSON, groups and emails allowed)
	 *               as it stands and converts it; answers result, config and the one-time notice.
	 *   menu        creates the missing storefront menu items; answers the Approvals items and the
	 *               access level they should carry.
	 */
	public function approvalsProbe() {
		if (!$this->guard()) { return; }

		$action = KRequest::getKeyword('action', '');
		$asUser = KRequest::getInt('as_user');

		if ($asUser) {
			ConfigboxApprovals::actAs($asUser);
		}

		try {

			switch ($action) {

				case 'setup':
					$removeRole = KRequest::getKeyword('remove_role', '');
					if ($removeRole !== '') {
						$groupId = ConfigboxSetupGroups::getStoredGroupId($removeRole);
						if ($groupId) {
							$db = \Joomla\CMS\Factory::getContainer()->get(\Joomla\Database\DatabaseInterface::class);
							$table = new \Joomla\CMS\Table\Usergroup($db);
							$table->delete((int) $groupId);
						}
						ConfigboxSystemVars::setVar(ConfigboxSetupGroups::VAR_PREFIX.$removeRole, '');
						ConfigboxSetupGroups::flushCache();
					}
					if (KRequest::getKeyword('pretend_missing', '') !== '') {
						ConfigboxSetupGroups::$pretendParentMissing = array(KRequest::getKeyword('pretend_missing', ''));
					}
					$result = ConfigboxSetupGroups::ensureAll();
					ConfigboxSetupGroups::$pretendParentMissing = array();
					ConfigboxSetupGroups::flushCache();

					$groups = array();
					foreach (ConfigboxSetupGroups::ROLES as $role) {
						$groups[$role] = (int) ConfigboxSetupGroups::getStoredGroupId($role);
					}
					$levels = array();
					foreach (ConfigboxSetupGroups::LEVEL_ROLES as $role) {
						$levels[$role] = (int) ConfigboxSetupGroups::getLevelId($role);
					}
					$db = KenedoPlatform::getDb();
					$db->setQuery("SELECT `rules` FROM `#__assets` WHERE `name` = 'com_configbox'");
					$rules = json_decode((string) $db->loadResult(), true);
					$checks = array();
					foreach (ConfigboxSetupChecks::getItems() as $item) {
						$checks[$item->key] = array_keys($item->problemItems);
					}
					$this->sendJson(array('result' => $result, 'missingParent' => ConfigboxSetupGroups::getMissingParentRoles(), 'groups' => $groups, 'levels' => $levels,
						'approvalsRule' => isset($rules['configbox.approvals']) ? $rules['configbox.approvals'] : null, 'checks' => $checks));
					return;

				case 'recipients':
					if (KRequest::getString('config', '') !== '') {
						ConfigboxApprovalRecipients::setConfig((array) json_decode(KRequest::getString('config', ''), true));
					}
					ConfigboxApprovalRecipients::flushCache();
					$out = array();
					foreach (ConfigboxApprovalRecipients::resolve(KRequest::getKeyword('type', ConfigboxApprovals::TYPE_SALES_PARTNER)) as $recipient) {
						$out[] = array('email' => $recipient->email, 'platformUserId' => (int) $recipient->platformUserId, 'canDecide' => (bool) $recipient->canDecide, 'language' => $recipient->language);
					}
					$this->sendJson(array('config' => ConfigboxApprovalRecipients::getConfig(), 'recipients' => $out));
					return;

				case 'notify':
					ConfigboxCommerce2PartnerMail::$dispatched = array();
					$told = ConfigboxCommerce2PartnerMail::notifyStoreOfApplication(KRequest::getInt('employee_id'));
					$mails = array();
					foreach (ConfigboxCommerce2PartnerMail::$dispatched as $mail) {
						$mails[] = array('to' => $mail['to'], 'subject' => $mail['subject'], 'body' => $mail['body']);
					}
					$this->sendJson(array('told' => (int) $told, 'mails' => $mails));
					return;

				case 'pending':
					$items = array();
					foreach (ConfigboxApprovals::getPending() as $item) {
						$items[] = array('type' => $item->type, 'id' => $item->id);
					}
					$this->sendJson(array('mayDecideStore' => ConfigboxApprovals::mayDecideStore(), 'items' => $items));
					return;

				case 'decide':
					try {
						$result = ConfigboxApprovals::decide(KRequest::getKeyword('type', ''), KRequest::getInt('id'), (KRequest::getKeyword('decision', '') === 'approve'), KRequest::getString('note', ''), array(
							'mode' => KRequest::getKeyword('mode', 'existing'),
							'existing_partner_id' => KRequest::getInt('existing_partner_id'),
							'company_name' => KRequest::getString('company_name', ''),
						));
						$this->sendJson(array('decided' => true, 'error' => '', 'alreadyDecided' => false, 'orderId' => (int) $result['orderId']));
					}
					catch (ConfigboxApprovalDecidedException $e) {
						$this->sendJson(array('decided' => false, 'error' => $e->getMessage(), 'alreadyDecided' => true, 'decidedBy' => $e->state->decidedBy));
					}
					catch (Exception $e) {
						$this->sendJson(array('decided' => false, 'error' => $e->getMessage(), 'alreadyDecided' => false));
					}
					return;

				case 'backfill':
					$report = ConfigboxGroupBackfill::run((bool) KRequest::getInt('dry_run', 1));
					$this->sendJson(array('report' => $report));
					return;

				case 'import':
					// The upgrade's import of the e-mail lists of before, from a clean start.
					ConfigboxCommerce2Settings::set(ConfigboxApprovalRecipients::SETTING_KEY, '');
					foreach (array('partner_notify_emails', 'company_request_notify_emails', 'agent_notify_emails') as $key) {
						ConfigboxCommerce2Settings::set($key, str_replace(',', "\n", KRequest::getString($key, '')));
					}
					ConfigboxApprovalRecipients::flushCache();
					$imported = ConfigboxApprovalRecipients::importLegacyLists();
					$this->sendJson(array('imported' => $imported, 'converted' => ConfigboxApprovalRecipients::convertToAccountsOnly(), 'config' => ConfigboxApprovalRecipients::getConfig()));
					return;

				case 'convert':
					// The move to accounts only (3.8.285) over a setting of before: `raw` is written as it
					// stands (users, groups, emails), then converted. Answers what was converted and dropped,
					// the lists after it, and the notice Settings › Approvals shows once.
					ConfigboxSystemVars::setVar(ConfigboxApprovalRecipients::NOTICE_VAR, '');
					ConfigboxCommerce2Settings::set(ConfigboxApprovalRecipients::SETTING_KEY, KRequest::getString('raw', '{}'));
					ConfigboxApprovalRecipients::flushCache();
					$result = ConfigboxApprovalRecipients::convertToAccountsOnly();
					$this->sendJson(array('result' => $result, 'config' => ConfigboxApprovalRecipients::getConfig(), 'notice' => ConfigboxApprovalRecipients::getConversionNotice()));
					return;

				case 'menu':
					ConfigboxSetupMenu::createMissing();
					$db = KenedoPlatform::getDb();
					$db->setPreparedQuery("SELECT `id`, `access`, `path`, `language`, `menutype` FROM `#__menu` WHERE `client_id` = 0 AND `published` = 1 AND `link` = :link ORDER BY `language`", array('link' => ConfigboxApprovals::getPageLink()));
					$items = $db->loadAssocList();
					$this->sendJson(array('items' => $items, 'level' => (int) ConfigboxSetupGroups::getLevelId('approvers')));
					return;

				case 'legacy':
					$model = KenedoModel::getModel('ConfigboxModelConfig');
					$props = $model->getProperties();
					$key = KRequest::getKeyword('key', 'partner_notify_emails');
					$this->sendJson(array('value' => ConfigboxCommerce2SettingsFields::load($props[$key])));
					return;
			}

			$this->sendJson(array('error' => 'Unknown action.'), 400);
		}
		finally {
			ConfigboxApprovals::actAs(null);
		}
	}

	/**
	 * Manual pricing (3.8.190, ConfigboxQuotePricing): who prices requested quotes, the request e-mails,
	 * declining / returning, the internal note, amending and copying, the list filters.
	 *
	 * Params: action and, per action:
	 *   settings  mode (manager|accounts, optional), accounts (JSON list of platform user ids, optional)
	 *             -> {mode, accounts, pricers: [{id, name}]}
	 *   seed      email (the person asking - a sales partner's employee raises it for the partner's demo
	 *             customer, anyone else for themselves), note (the buyer's note, also the marker: an
	 *             earlier quote with the same note by the same person is removed first)
	 *             -> {quoteId, number, status, pricingMode, requestedAt, mails: [{to, subject, html}]}
	 *             The quote goes through Commerce2QuoteService::createFromCart() with manual pricing
	 *             (the partner's / store's mode is set for the call and put back).
	 *   decide    as_user, id, decision (approve|decline), outcome (declined|returned), note,
	 *             unit_prices (JSON) -> {decided, error, alreadyDecided, status, mails}
	 *   note      as_user, id, note -> {note, by, at}
	 *   amend / copy  email (the buyer), id -> {quoteId, number, revision, status, linesCopied, lines}
	 *   find      as_user, filters (JSON) -> {total, ids}
	 *   access    as_user, id -> {mayPrice, mayPriceQuote, mayViewQuote, recipients: [emails]}
	 */
	public function quotePricingProbe() {
		if (!$this->guard()) { return; }

		$action = KRequest::getKeyword('action', '');
		$asUser = KRequest::getInt('as_user');

		if ($asUser) {
			ConfigboxApprovals::actAs($asUser);
		}

		ConfigboxQuotePricing::$dispatched = array();
		$mails = function() {
			return array_map(function($mail) {
				return array('to' => $mail['to'], 'subject' => $mail['subject'], 'html' => $mail['html']);
			}, ConfigboxQuotePricing::$dispatched);
		};
		$db = KenedoPlatform::getDb();

		try {

			switch ($action) {

				case 'settings':
					if (KRequest::getKeyword('mode', '') !== '') {
						ConfigboxCommerce2Settings::set(ConfigboxQuotePricing::SETTING_MODE, KRequest::getKeyword('mode', ''));
					}
					if (KRequest::getString('accounts', '') !== '') {
						ConfigboxQuotePricing::setAccountIds((array) json_decode(KRequest::getString('accounts', ''), true));
					}
					ConfigboxCommerce2Settings::flushCache();
					ConfigboxQuotePricing::flushCache();
					$pricers = array();
					foreach (ConfigboxQuotePricing::getPricerAccounts() as $pricer) {
						$pricers[] = array('id' => (int) $pricer->id, 'name' => (string) $pricer->name);
					}
					$this->sendJson(array('mode' => ConfigboxQuotePricing::getMode(), 'accounts' => ConfigboxQuotePricing::getAccountIds(), 'pricers' => $pricers));
					return;

				case 'seed':
					$email = KRequest::getString('email', '');
					$note = KRequest::getString('note', 'e2e-quote-pricing');
					$partyId = $this->partyIdForEmail($email);
					if (!$partyId) {
						$this->refuse(404, 'NO_PARTY', 'That account has no party.');
						return;
					}

					$db->setPreparedQuery("SELECT `id` FROM `#__cbx_quote` WHERE `buyer_note` = :note AND `author_party_id` = :author", array('note' => $note, 'author' => $partyId));
					foreach (array_map('intval', (array) $db->loadResultList()) as $oldId) {
						$db->setQuery("DELETE FROM `#__cbx_quote` WHERE `id` = ".$oldId." AND `converted_order_id` IS NULL");
						$db->query();
					}

					$partner = ConfigboxCommerce2Partner::getApprovedPartnerForParty($partyId);
					$customerId = $partyId;
					$addressId = null;
					if ($partner) {
						$customerEmail = 'quote-pricing-customer@partner-demo.example';
						$db->setPreparedQuery("SELECT `id` FROM `#__cbx_party` WHERE `email` = :email ORDER BY `id` LIMIT 1", array('email' => $customerEmail));
						$customerId = (int) $db->loadResult();
						if (!$customerId) {
							$customerId = (int) ConfigboxCommerce2Party::saveCustomerForAgent($partyId, array('display_name' => 'Preiswerk Kunde GmbH', 'email' => $customerEmail));
						}
						$db->setQuery("SELECT `id` FROM `#__cbx_address` WHERE `party_id` = ".$customerId." ORDER BY `id` LIMIT 1");
						$addressId = (int) $db->loadResult();
						if (!$addressId) {
							$addressId = $this->createDemoAddress($customerId, 'Zentrale', 'Paula Preiswerk', 'Preiswerk Kunde GmbH', 'Grabenweg 3', 'Innsbruck', '6020', 'AT', 'AT-7');
						}
					}

					// Manual pricing for this one request: the partner's mode, else the store's - put back after.
					$storeMode = ConfigboxCommerce2Settings::get('quote_pricing_mode', '');
					$partnerMode = $partner ? (string) $partner->pricing_mode : null;
					if ($partner) {
						$db->setPreparedQuery("UPDATE `#__cbx_company` SET `pricing_mode` = 'on_request' WHERE `id` = :id", array('id' => (int) $partner->id));
						$db->query();
					}
					ConfigboxCommerce2Settings::set('quote_pricing_mode', 'on_request');
					ConfigboxCommerce2Settings::flushCache();
					ConfigboxCommerce2Partner::flushCache();

					try {
						$quoteId = Commerce2QuoteService::createFromCart(array(
							'cartId' => $this->buildDemoCart(2),
							'authorPartyId' => $partyId,
							'customerPartyId' => $customerId,
							'billingAddressId' => $addressId,
							'shippingAddressId' => $addressId,
							'buyerNote' => $note,
						));
					}
					finally {
						if ($partner) {
							$db->setPreparedQuery("UPDATE `#__cbx_company` SET `pricing_mode` = :mode WHERE `id` = :id", array('mode' => $partnerMode, 'id' => (int) $partner->id));
							$db->query();
						}
						ConfigboxCommerce2Settings::set('quote_pricing_mode', ($storeMode !== '' && $storeMode !== null) ? $storeMode : 'auto');
						ConfigboxCommerce2Settings::flushCache();
						ConfigboxCommerce2Partner::flushCache();
					}

					$row = ConfigboxQuotePricing::getQuoteRow($quoteId);
					$this->sendJson(array('quoteId' => (int) $quoteId, 'number' => $row->quote_number, 'status' => $row->status, 'pricingMode' => $row->pricing_mode,
						'requestedAt' => $row->requested_at, 'customerPartyId' => (int) $customerId, 'mails' => $mails()));
					return;

				case 'decide':
					$options = array(
						'outcome' => KRequest::getKeyword('outcome', 'declined'),
						'reason' => 'testautomation',
					);
					if (KRequest::getString('unit_prices', '') !== '') {
						$options['unit_prices'] = (array) json_decode(KRequest::getString('unit_prices', ''), true);
					}
					$out = array('decided' => false, 'error' => '', 'alreadyDecided' => false);
					try {
						ConfigboxApprovals::decide(ConfigboxApprovals::TYPE_PRICE_RELEASE, KRequest::getInt('id'), KRequest::getKeyword('decision', '') === 'approve', KRequest::getString('note', ''), $options);
						$out['decided'] = true;
					}
					catch (ConfigboxApprovalDecidedException $e) {
						$out['alreadyDecided'] = true;
						$out['error'] = $e->getMessage();
					}
					catch (Exception $e) {
						$out['error'] = $e->getMessage();
					}
					$row = ConfigboxQuotePricing::getQuoteRow(KRequest::getInt('id'));
					$out['status'] = $row ? $row->status : '';
					$out['releasedBy'] = $row ? (int) $row->released_by_user_id : 0;
					$out['mails'] = $mails();
					$this->sendJson($out);
					return;

				case 'note':
					ConfigboxQuotePricing::setInternalNote(KRequest::getInt('id'), KRequest::getString('note', ''), (int) ConfigboxApprovals::getCurrentUserId());
					$row = ConfigboxQuotePricing::getQuoteRow(KRequest::getInt('id'));
					$this->sendJson(array('note' => $row->internal_note, 'by' => (int) $row->internal_note_updated_by_user_id, 'at' => $row->internal_note_updated_at));
					return;

				case 'amend':
				case 'copy':
					$partyId = $this->partyIdForEmail(KRequest::getString('email', ''));
					$source = ConfigboxQuotePricing::getQuoteRow(KRequest::getInt('id'));
					if (!$partyId || !$source) {
						$this->refuse(404, 'NOT_FOUND', 'No such buyer or quote.');
						return;
					}
					if (ConfigboxUserHelper::getUserId() == 0) {
						ConfigboxUserHelper::setUserId(ConfigboxUserHelper::createNewUser());
					}
					$copied = Commerce2QuoteService::copyToCart((int) $source->id, $partyId, $action === 'amend');
					$quoteId = Commerce2QuoteService::createFromCart(array(
						'cartId' => (int) $copied['cartId'],
						'authorPartyId' => (int) $source->author_party_id,
						'customerPartyId' => (int) $source->customer_party_id,
						'billingAddressId' => $source->billing_address_id ? (int) $source->billing_address_id : null,
						'shippingAddressId' => $source->shipping_address_id ? (int) $source->shipping_address_id : null,
					));
					$row = ConfigboxQuotePricing::getQuoteRow($quoteId);
					$db->setQuery("SELECT COUNT(*) FROM `#__cbx_quote_line` WHERE `quote_id` = ".(int) $quoteId);
					$this->sendJson(array('quoteId' => (int) $quoteId, 'number' => $row->quote_number, 'revision' => (int) $row->revision, 'status' => $row->status,
						'linesCopied' => (int) $copied['linesCopied'], 'lines' => (int) $db->loadResult(), 'revisions' => count(Commerce2QuoteService::getRevisions($quoteId)), 'mails' => $mails()));
					return;

				case 'find':
					$found = ConfigboxQuotePricing::find((array) json_decode(KRequest::getString('filters', '{}'), true), 500, 0);
					$this->sendJson(array('total' => (int) $found['total'], 'ids' => array_map(function($row) { return (int) $row->id; }, $found['rows'])));
					return;

				case 'access':
					$row = ConfigboxQuotePricing::getQuoteRow(KRequest::getInt('id'));
					$this->sendJson(array(
						'mayPrice' => ConfigboxQuotePricing::mayPrice(),
						'mayPriceQuote' => $row ? ConfigboxQuotePricing::mayPriceQuote($row) : false,
						'mayViewQuote' => $row ? ConfigboxQuotePricing::mayViewQuote($row) : false,
						'recipients' => $row ? array_map(function($recipient) { return $recipient->email; }, ConfigboxQuotePricing::getRecipients($row)) : array(),
					));
					return;
			}

			$this->sendJson(array('error' => 'Unknown action.'), 400);
		}
		catch (Throwable $e) {
			KLog::log($e->getMessage().' '.$e->getFile().':'.$e->getLine(), 'error');
			$this->refuse(500, 'INTERNAL_ERROR', $e->getMessage().' ('.basename($e->getFile()).':'.$e->getLine().')');
		}
		finally {
			ConfigboxApprovals::actAs(null);
		}
	}


	/**
	 * The recommendation workflow (ConfigboxRecommendationWorkflow, 3.8.290) for the specs:
	 *   settings  supervised ('0'|'1'), supervisor (id), vendor_reviewer (id), recipients (JSON map) - any
	 *             given is written -> {supervised, supervisor, vendorReviewer, recipients}
	 *   seed      title, stakeholder, quote -> {id}: a recommendation as the analysis writes it, with one
	 *             evidence row
	 *   remove    id -> {removed}
	 *   remind    today (Y-m-d, optional) -> {result, mails}: the daily reminders, as the scheduled job
	 *             runs them, with the e-mails they sent
	 *   access    as_user, id -> {maySeeList, maySee, mayManage, mayWork, allowed}
	 *   convert   -> {converted, dropped}: the move of the e-mail contacts to accounts (3.8.290) again,
	 *             after the recipients setting was cleared
	 */
	public function recommendationsProbe() {
		if (!$this->guard()) { return; }

		$action = KRequest::getKeyword('action', '');
		$asUser = KRequest::getInt('as_user');

		if ($asUser) {
			ConfigboxRecommendationWorkflow::actAs($asUser);
		}

		ConfigboxRecommendationWorkflow::$dispatched = array();
		$db = KenedoPlatform::getDb();

		try {

			switch ($action) {

				case 'settings':
					foreach (array('supervised' => ConfigboxRecommendationWorkflow::SETTING_SUPERVISED, 'supervisor' => ConfigboxRecommendationWorkflow::SETTING_SUPERVISOR, 'vendor_reviewer' => ConfigboxRecommendationWorkflow::SETTING_VENDOR_REVIEWER) as $param => $key) {
						if (KRequest::getVar($param, NULL) !== NULL) {
							ConfigboxCommerce2Settings::set($key, KRequest::getString($param, ''));
						}
					}
					if (KRequest::getVar('recipients', NULL) !== NULL) {
						ConfigboxRecommendationWorkflow::setRecipientConfig((array) json_decode(KRequest::getString('recipients', '{}'), true));
					}
					ConfigboxRecommendationWorkflow::flushCache();
					$this->sendJson(array(
						'supervised' => (string) ConfigboxCommerce2Settings::get(ConfigboxRecommendationWorkflow::SETTING_SUPERVISED, '0'),
						'supervisor' => ConfigboxRecommendationWorkflow::getSupervisorId(),
						'vendorReviewer' => (int) ConfigboxCommerce2Settings::get(ConfigboxRecommendationWorkflow::SETTING_VENDOR_REVIEWER, '0'),
						'recipients' => ConfigboxRecommendationWorkflow::getRecipientConfig(),
						'recipientsRaw' => (string) ConfigboxCommerce2Settings::get(ConfigboxRecommendationWorkflow::SETTING_RECIPIENTS, ''),
					));
					return;

				case 'seed':
					$now = KenedoTimeHelper::nowUtc();
					$rec = new stdClass();
					$rec->stakeholder = KRequest::getString('stakeholder', 'developers');
					$rec->title = KRequest::getString('title', 'Test recommendation');
					$rec->body = 'Seeded by the test suite.';
					$rec->effect = 4;
					$rec->effort = 2;
					$rec->ratio = 2;
					$rec->status = 'open';
					$rec->status_source = 'reconciler';
					$rec->occurrences = 1;
					$rec->first_seen_at = $now;
					$rec->last_evidenced_at = $now;
					$rec->created_at = $now;
					$rec->updated_at = $now;
					if ($rec->stakeholder === 'vendor' && !ConfigboxChatVendorRelayHelper::isEnabled()) {
						$rec->vendor_review = 'pending';
					}
					$db->insertObject('#__configbox_chat_recommendations', $rec, 'id');
					$evidence = new stdClass();
					$evidence->recommendation_id = (int) $rec->id;
					$evidence->conversation_ref = 'CADV-TEST-'.(int) $rec->id;
					$evidence->quote = KRequest::getString('quote', 'Where can I see this?');
					$evidence->created_at = $now;
					$db->insertObject('#__configbox_chat_recommendation_evidence', $evidence, 'id');
					$this->sendJson(array('id' => (int) $rec->id, 'evidenceId' => (int) $evidence->id));
					return;

				case 'remove':
					$db->setPreparedQuery("DELETE FROM `#__configbox_chat_recommendations` WHERE `id` = :id", array('id' => KRequest::getInt('id')));
					$db->query();
					$this->sendJson(array('removed' => true));
					return;

				case 'remind':
					$today = KRequest::getString('today', '');
					$result = ConfigboxRecommendationWorkflow::sendReminders($today !== '' ? $today : null);
					$this->sendJson(array('result' => $result, 'mails' => ConfigboxRecommendationWorkflow::$dispatched));
					return;

				// The reminders as their own scheduled job - the path WP-Cron and Magento's cron take
				// (ConfigboxScheduledJobsHelper::run() with their trigger), independent of the assistant.
				case 'runJob':
					$job = ConfigboxScheduledJobsHelper::JOB_RECOMMENDATION_REMINDERS;
					$result = ConfigboxScheduledJobsHelper::run($job, KRequest::getString('trigger', ConfigboxScheduledJobsHelper::TRIGGER_WP_CRON));
					$this->sendJson(array(
						'registered' => (ConfigboxScheduledJobsHelper::getJob($job) !== null),
						'needed' => ConfigboxScheduledJobsHelper::isNeeded($job),
						'result' => $result,
						'lastRun' => ConfigboxScheduledJobsHelper::getLastRun($job, true),
						'mails' => ConfigboxRecommendationWorkflow::$dispatched,
					));
					return;

				case 'access':
					$rec = ConfigboxRecommendationWorkflow::getRecommendation(KRequest::getInt('id'));
					$this->sendJson(array(
						'maySeeList' => ConfigboxRecommendationWorkflow::maySeeList(),
						'maySee' => $rec ? ConfigboxRecommendationWorkflow::maySee($rec) : false,
						'mayManage' => $rec ? ConfigboxRecommendationWorkflow::mayManage($rec) : false,
						'mayWork' => $rec ? ConfigboxRecommendationWorkflow::mayWork($rec) : false,
						'allowed' => $rec ? ConfigboxRecommendationWorkflow::getAllowedStatuses($rec) : array(),
					));
					return;

				case 'convert':
					$this->sendJson(ConfigboxRecommendationWorkflow::convertContactsToAccounts());
					return;
			}

			$this->sendJson(array('error' => 'Unknown action.'), 400);
		}
		catch (Throwable $e) {
			KLog::log($e->getMessage().' '.$e->getFile().':'.$e->getLine(), 'error');
			$this->refuse(500, 'INTERNAL_ERROR', $e->getMessage().' ('.basename($e->getFile()).':'.$e->getLine().')');
		}
		finally {
			ConfigboxRecommendationWorkflow::actAs(null);
		}
	}

	/**
	 * Logging behaviour for logging.spec.ts (docs/technical/com_configbox_logging.md):
	 *   handler   -> {phpLog, ownLogged, platformLogged}: one notice raised in a file outside ConfigBox and
	 *             one in this controller, with PHP's error_log pointed at a scratch file. The foreign one
	 *             must reach PHP's log (handed back), the own one only ConfigBox's.
	 *   addons    times -> {warnings, otherKeyWarnings, dayLaterWarnings}: the engine's legacy add-on list
	 *             asked `times` times against an unreachable licence manager, then twice with another
	 *             licence key, then once a day later.
	 *   settings  -> {dbErrorLines, warningLines, agentEnabledAfter}: the settings read during update script
	 *             3.8.18 with the storefront MCP settings table missing (renamed for the call, restored).
	 */
	public function loggingProbe() {
		if (!$this->guard()) { return; }

		$action = KRequest::getKeyword('action', '');
		$db = KenedoPlatform::getDb();
		$logDir = KenedoPlatform::p()->getLogPath().'/configbox/';

		$lineCount = function ($file) use ($logDir) {
			return is_file($logDir.$file) ? substr_count((string) file_get_contents($logDir.$file), "\n") : 0;
		};
		$newText = function ($file, $offsetLines) use ($logDir) {
			if (!is_file($logDir.$file)) {
				return '';
			}
			$lines = explode("\n", (string) file_get_contents($logDir.$file));
			// Every entry starts with a newline, so the first new one is one past the count.
			return implode("\n", array_slice($lines, $offsetLines + 1));
		};

		try {

			switch ($action) {

				case 'handler':
					$marker = 'E2E-LOG-'.mt_rand(100000, 999999);
					$phpLog = sys_get_temp_dir().'/cbx-e2e-php-error-'.$marker.'.log';
					$foreignFile = sys_get_temp_dir().'/cbx-e2e-foreign-'.$marker.'.php';
					file_put_contents($foreignFile, '<?php trigger_error('.var_export($marker.' foreign', true).', E_USER_NOTICE);');

					$before = array('own' => $lineCount('configbox_php_messages.log'), 'platform' => $lineCount('configbox_php_platform_errors.log'));
					$ini = array('log_errors' => ini_get('log_errors'), 'display_errors' => ini_get('display_errors'), 'error_log' => ini_get('error_log'));

					ini_set('log_errors', '1');
					ini_set('display_errors', '0');
					ini_set('error_log', $phpLog);

					try {
						include $foreignFile;
						trigger_error($marker.' own', E_USER_NOTICE);
					}
					finally {
						foreach ($ini as $key => $value) {
							ini_set($key, (string) $value);
						}
					}

					$phpLogText = is_file($phpLog) ? (string) file_get_contents($phpLog) : '';
					@unlink($phpLog);
					@unlink($foreignFile);

					$this->sendJson(array(
						'marker' => $marker,
						'phpLog' => $phpLogText,
						'ownLogged' => strpos($newText('configbox_php_messages.log', $before['own']), $marker.' own') !== false,
						'platformLogged' => strpos($newText('configbox_php_platform_errors.log', $before['platform']), $marker.' foreign') !== false,
					));
					return;

				case 'addons':
					$times = max(1, KRequest::getInt('times', 5));
					$method = new ReflectionMethod('ConfigboxAddonHelper', 'loadActivatedAddons');
					$method->setAccessible(true);
					$countWarnings = function ($from) use ($newText) {
						return substr_count($newText('configbox_warnings.log', $from), 'no usable add-on list');
					};
					$clear = function () use ($db) {
						$db->setQuery("DELETE FROM `#__configbox_system_vars` WHERE `key` = 'addons_check_warned'");
						$db->query();
					};

					$clear();
					$settings = CbSettings::getInstance();
					$settings->override('license_manager_satellites', 'unreachable.invalid');

					try {
						$from = $lineCount('configbox_warnings.log');
						for ($i = 0; $i < $times; $i++) {
							$method->invoke(null);
						}
						$warnings = $countWarnings($from);

						// Another licence key is another state: said at once.
						$settings->override('product_key', 'E2E-OTHER-KEY-'.mt_rand(1000, 9999));
						$from = $lineCount('configbox_warnings.log');
						$method->invoke(null);
						$method->invoke(null);
						$otherKeyWarnings = $countWarnings($from);

						// A day later: said again.
						$db->setQuery("SELECT `value` FROM `#__configbox_system_vars` WHERE `key` = 'addons_check_warned'");
						$warned = json_decode((string) $db->loadResult(), true);
						$warned['at'] = time() - 90000;
						$db->setPreparedQuery("UPDATE `#__configbox_system_vars` SET `value` = :value WHERE `key` = 'addons_check_warned'", array('value' => json_encode($warned)));
						$db->query();
						$from = $lineCount('configbox_warnings.log');
						$method->invoke(null);
						$dayLaterWarnings = $countWarnings($from);
					}
					finally {
						$clear();
						CbSettings::reload();
					}

					$this->sendJson(array(
						'warnings' => $warnings,
						'otherKeyWarnings' => $otherKeyWarnings,
						'dayLaterWarnings' => $dayLaterWarnings,
					));
					return;

				case 'settings':
					$table = '#__configbox_config_storefront_mcp';
					$aside = '#__configbox_config_storefront_mcp_e2e';
					$before = array('db' => $lineCount('configbox_db_errors.log'), 'warn' => $lineCount('configbox_warnings.log'));
					$scriptInProgress = new ReflectionProperty('ConfigboxUpdateHelper', 'scriptInProgress');
					$scriptInProgress->setAccessible(true);

					$db->setQuery("RENAME TABLE `".$table."` TO `".$aside."`");
					$db->query();

					try {
						$scriptInProgress->setValue(null, '3.8.18');
						CbSettings::reload();
						ConfigboxUserHelper::initUserRecord();
					}
					finally {
						$scriptInProgress->setValue(null, null);
						$db->setQuery("RENAME TABLE `".$aside."` TO `".$table."`");
						$db->query();
						CbSettings::reload();
					}

					$this->sendJson(array(
						'dbErrorLines' => substr_count($newText('configbox_db_errors.log', $before['db']), 'storefront_mcp'),
						'warningLines' => substr_count($newText('configbox_warnings.log', $before['warn']), 'storefront_mcp'),
						'agentEnabledAfter' => CbSettings::getInstance()->get('agent_enabled', null),
					));
					return;
			}

			$this->sendJson(array('error' => 'Unknown action.'), 400);
		}
		catch (Throwable $e) {
			KLog::log($e->getMessage().' '.$e->getFile().':'.$e->getLine(), 'error');
			$this->refuse(500, 'INTERNAL_ERROR', $e->getMessage().' ('.basename($e->getFile()).':'.$e->getLine().')');
		}
	}

}
