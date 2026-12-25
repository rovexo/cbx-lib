<?php
defined('CB_VALID_ENTRY') or die();

/**
 * ConfigboxConfigurationCodes - the one place configuration codes come from: carts, quotes, orders, the materials list,
 * PunchOut, the shop tools and the product form all ask here. Which generator makes a product's code is set on the
 * product (`configuration_code_generator`, ConfigboxConfigurationCodeGeneratorRegistry).
 *
 * - A generator that works the code out here (isRepeatable()) is asked whenever the code is shown.
 * - Any other is asked once per configuration. Its code is kept with the cart line together with a fingerprint of what
 *   it was made from (product, generator, settings, selections and, if the generator says so, the quantity); another
 *   fingerprint means another code. MOMENT_DOCUMENT generators are asked when the quote or order is made, before its
 *   transaction, and a code used on a document is not used again.
 * - No code never stops an order. Why there is none is kept with the line (`configuration_code_problem`, `_problem_at`)
 *   for staff, who can have it made again (makeAgainForLine()). The customer is not told.
 *
 * Codes on quotes and orders are frozen: another generator or other settings change none of them.
 *
 * Events:
 * - onConfigboxBeforeConfigurationCode (&$code, $context, $generatorKey)  set $code and the generator is not asked
 * - onConfigboxConfigurationCodeMade (&$code, $context, $generatorKey)    the code that was made, may be changed.
 *                                                                         An exception thrown here means: no code
 */
class ConfigboxConfigurationCodes {

	/** What the columns hold. A longer code is refused rather than cut: a cut code names nothing. */
	const MAX_LENGTH = 255;

	/** Seconds before the cart asks again after a failure. Making a quote or order always asks again. */
	const RETRY_AFTER = 300;

	const LOG_CHANNEL = 'configuration_codes';

	// ================================================================================================
	// Making one
	// ================================================================================================

	/**
	 * @param int $productId
	 * @return object|null The product's row
	 */
	protected static function getProductRow($productId) {
		$db = KenedoPlatform::getDb();
		$db->setPreparedQuery("SELECT * FROM `#__configbox_products` WHERE `id` = :id", array('id' => (int) $productId));
		$product = $db->loadObject();
		return $product ? $product : null;
	}

	/**
	 * @param object $product The product's row
	 * @return string The key of its generator, 'none' for a product without codes
	 */
	public static function getGeneratorKey($product) {
		$key = isset($product->configuration_code_generator) ? trim((string) $product->configuration_code_generator) : '';
		return ($key === '') ? ConfigboxConfigurationCodeGeneratorRegistry::NONE : $key;
	}

	/**
	 * @param object $product The product's row
	 * @return KStorage The generator's settings, secrets decrypted, missing ones at their default
	 */
	protected static function getSettings($product) {

		$settings = ConfigboxProviderSettings::readBlob(isset($product->configuration_code_settings) ? (string) $product->configuration_code_settings : '');
		$generator = ConfigboxConfigurationCodeGeneratorRegistry::getGenerator(self::getGeneratorKey($product));

		foreach ($generator ? $generator->getConfigFields() : array() as $field) {
			if (($field['type'] ?? '') !== 'info' && $settings->get($field['name'], null) === null) {
				$settings->set($field['name'], (string) ($field['default'] ?? ''));
			}
		}

		return $settings;
	}

	/**
	 * Asks the product's generator. Never throws.
	 *
	 * @param object $product The product's row
	 * @param ConfigboxConfigurationCodeContext $context
	 * @return array{code: string, problem: string} one of them is ''
	 */
	protected static function make($product, ConfigboxConfigurationCodeContext $context) {

		$key = self::getGeneratorKey($product);

		try {

			$generator = ConfigboxConfigurationCodeGeneratorRegistry::getGenerator($key);

			if (!$generator) {
				throw new Exception(sprintf(KText::_('CONFIGURATION_CODE_GENERATOR_GONE', 'The way to make the code (%s) is not installed anymore.'), $key));
			}

			$code = null;
			KenedoObserver::triggerEvent('onConfigboxBeforeConfigurationCode', array(&$code, $context, $key));

			if ($code === null) {
				$code = $generator->generate($context, self::getSettings($product));
			}

			KenedoObserver::triggerEvent('onConfigboxConfigurationCodeMade', array(&$code, $context, $key));

			$code = trim(preg_replace('/[\x00-\x1F\x7F]+/', ' ', (string) $code));

			if ($code === '') {
				throw new Exception(KText::_('CONFIGURATION_CODE_EMPTY', 'No code came back.'));
			}

			if (mb_strlen($code) > self::MAX_LENGTH) {
				throw new Exception(sprintf(KText::_('CONFIGURATION_CODE_TOO_LONG', 'The code is longer than %s characters.'), self::MAX_LENGTH));
			}

			return array('code' => $code, 'problem' => '');
		}
		catch (Throwable $e) {

			if (!$context->isExample()) {
				KLog::log('No configuration code for product '.$context->getProductId().' (generator '.$key.', cart position '.$context->getCartPositionId().'): '.$e->getMessage(), 'warning', '', self::LOG_CHANNEL);
			}

			$problem = trim($e->getMessage());
			return array('code' => '', 'problem' => mb_substr(($problem !== '') ? $problem : get_class($e), 0, 500));
		}
	}

	/**
	 * The code of a configuration that is no cart line, from a generator that can say it at any time.
	 *
	 * @param int $productId
	 * @param string[] $selections question id => selection
	 * @param int $quantity
	 * @return array{code: string, problem: string} both '' when the product has no code, or its generator makes one only
	 *                                              for a cart line or a document
	 */
	public static function forSelections($productId, array $selections, $quantity = 1) {

		$product = self::getProductRow($productId);
		$generator = $product ? ConfigboxConfigurationCodeGeneratorRegistry::getGenerator(self::getGeneratorKey($product)) : null;

		if (!$generator || !$generator->isRepeatable()) {
			return array('code' => '', 'problem' => '');
		}

		return self::make($product, new ConfigboxConfigurationCodeContext($product, $selections, $quantity));
	}

	/**
	 * The code of a cart line as its state stands, without making one that is made once: from a repeatable generator,
	 * else the kept one if the configuration is still the one it was made for.
	 *
	 * @param int $positionId 0 when there is none
	 * @param int $productId
	 * @param string[] $selections question id => selection
	 * @param int $quantity
	 * @return string '' for none (yet)
	 */
	public static function peek($positionId, $productId, array $selections, $quantity = 1) {

		$product = self::getProductRow($productId);
		$generator = $product ? ConfigboxConfigurationCodeGeneratorRegistry::getGenerator(self::getGeneratorKey($product)) : null;

		if (!$generator) {
			return '';
		}

		$context = new ConfigboxConfigurationCodeContext($product, $selections, $quantity, (int) $positionId);

		if ($generator->isRepeatable()) {
			return self::make($product, $context)['code'];
		}

		$kept = $positionId ? self::getKept((int) $positionId, self::getFingerprint($product, $generator, $context), null) : null;

		return $kept ? $kept['code'] : '';
	}

	/**
	 * The example on the product form: the code of the configuration a new visitor starts with.
	 *
	 * @param object $product The product's row, with the generator, pattern and settings to try
	 * @return array{code: string, problem: string, warnings: string[]}
	 */
	public static function makeExample($product) {

		$key = self::getGeneratorKey($product);
		$generator = ConfigboxConfigurationCodeGeneratorRegistry::getGenerator($key);

		if (!$generator) {
			return array('code' => '', 'problem' => '', 'warnings' => array());
		}

		$problem = $generator->getConfigurationProblem(self::getSettings($product), $product);

		if ($problem !== '') {
			return array('code' => '', 'problem' => $problem, 'warnings' => array());
		}

		$selections = array();

		foreach (ConfigboxAssignmentsHelper::getProductQuestionIds((int) $product->id) as $questionId) {
			$value = ConfigboxQuestion::getQuestion($questionId)->getInitialValue();
			if ($value !== null && $value !== '') {
				$selections[(int) $questionId] = (string) $value;
			}
		}

		$result = self::make($product, new ConfigboxConfigurationCodeContext($product, $selections, 1, 0, true));

		try {
			$result['warnings'] = array_values($generator->getWarnings((int) $product->id, self::getSettings($product)));
		}
		catch (Throwable $e) {
			$result['warnings'] = array($e->getMessage());
		}

		return $result;
	}

	/**
	 * The example for values that are typed but not saved.
	 *
	 * @param int $productId
	 * @param string $generatorKey
	 * @param string $pattern
	 * @param string[] $settings setting name => value as the form holds it; an untouched secret comes empty
	 * @return array|null As makeExample(); null when there is no such product
	 */
	public static function makeExampleFromForm($productId, $generatorKey, $pattern, array $settings) {

		$product = self::getProductRow($productId);

		if (!$product) {
			return null;
		}

		$stored = (self::getGeneratorKey($product) === $generatorKey && isset($product->configuration_code_settings)) ? (string) $product->configuration_code_settings : '';
		$generator = ConfigboxConfigurationCodeGeneratorRegistry::getGenerator($generatorKey);

		$product->configuration_code_generator = (string) $generatorKey;
		$product->configuration_code_pattern = trim((string) $pattern);
		$product->configuration_code_settings = $generator ? ConfigboxProviderSettings::buildBlobFromFields($generator->getConfigFields(), $settings, $stored) : '';

		return self::makeExample($product);
	}

	// ================================================================================================
	// Cart lines
	// ================================================================================================

	/**
	 * Puts the code on every line of a cart: `configurationCode` for everybody ('' for none),
	 * `configurationCodeProblem` and `configurationCodeProblemAt` for staff only.
	 *
	 * @param object $cartDetails ConfigboxModelCart::getCartDetails()
	 */
	public static function applyToCart($cartDetails) {
		foreach (!empty($cartDetails->positions) ? $cartDetails->positions : array() as $position) {
			self::applyToPosition($position, false);
		}
	}

	/**
	 * Before a quote or order is made of cart lines - and before its transaction, another system's answer holds no
	 * locks: makes the codes that are due now, and tries again those that failed in the cart.
	 *
	 * @param object[] $positions
	 */
	public static function prepareForDocument(array $positions) {
		foreach ($positions as $position) {
			self::applyToPosition($position, true);
		}
	}

	/**
	 * Gives a new cart line the code of the quote or order line it was built from again (a PunchOut line reopened, a
	 * quote revised, an order repeated): the same configuration keeps its code, and a register gives out no second one.
	 * Not when anything is chosen differently, and not for a generator that numbers documents.
	 *
	 * The cart line keeps it as if made here: another selection, or other settings from now on, give a new one.
	 *
	 * @param int $positionId The new cart line
	 * @param object $line The quote or order line's row (product_id, quantity, configuration_code)
	 * @param string[] $lineSelections question id => selection, as frozen with the line
	 * @return string The code taken over, '' for none
	 */
	public static function takeOverFromLine($positionId, $line, array $lineSelections) {

		$code = isset($line->configuration_code) ? (string) $line->configuration_code : '';
		$product = ($code !== '') ? self::getProductRow((int) $line->product_id) : null;
		$generator = $product ? ConfigboxConfigurationCodeGeneratorRegistry::getGenerator(self::getGeneratorKey($product)) : null;

		if (!$generator || $generator->isRepeatable() || $generator->getMoment() === ConfigboxConfigurationCodeGenerator::MOMENT_DOCUMENT) {
			return '';
		}

		$selections = ConfigboxConfiguration::getInstance((int) $positionId)->getSelections();
		$before = new ConfigboxConfigurationCodeContext($product, $lineSelections, (int) $line->quantity, (int) $positionId);
		$now = new ConfigboxConfigurationCodeContext($product, array_map('strval', $selections), (int) $line->quantity, (int) $positionId);
		$fingerprint = self::getFingerprint($product, $generator, $now);

		if (self::getFingerprint($product, $generator, $before) !== $fingerprint) {
			return '';
		}

		self::keepWithPosition((int) $positionId, $fingerprint, array('code' => $code, 'problem' => ''));

		return $code;
	}

	/**
	 * The three columns a quote or order line gets.
	 *
	 * @param object $position A cart position, as applyToPosition() left it
	 * @return array{configuration_code: string|null, configuration_code_problem: string|null, configuration_code_problem_at: string|null}
	 */
	public static function getDocumentColumns($position) {

		if (!isset($position->configurationCode)) {
			self::applyToPosition($position, true);
		}

		$failed = ($position->configurationCode === '' && $position->configurationCodeProblem !== '');

		return array(
			'configuration_code'            => ($position->configurationCode !== '') ? $position->configurationCode : null,
			'configuration_code_problem'    => $failed ? $position->configurationCodeProblem : null,
			'configuration_code_problem_at' => $failed ? $position->configurationCodeProblemAt : null,
		);
	}

	/**
	 * Within the document's transaction: a code made for a document is used up. The next document of the same cart line
	 * gets one of its own, and one that was rolled back finds its code again.
	 *
	 * @param object $position
	 */
	public static function markUsedOnDocument($position) {

		$product = self::getProductRow((int) $position->prod_id);
		$generator = $product ? ConfigboxConfigurationCodeGeneratorRegistry::getGenerator(self::getGeneratorKey($product)) : null;

		if ($generator && !$generator->isRepeatable() && $generator->getMoment() === ConfigboxConfigurationCodeGenerator::MOMENT_DOCUMENT) {
			self::keepWithPosition((int) $position->id, null, array('code' => '', 'problem' => ''));
		}
	}

	/**
	 * @param object $position A cart position as getCartDetails() hands it (id, prod_id, quantity, selections)
	 * @param bool $forDocument A quote or order is being made of it
	 */
	protected static function applyToPosition($position, $forDocument) {

		$position->configurationCode = '';
		$position->configurationCodeProblem = '';
		$position->configurationCodeProblemAt = null;

		$product = self::getProductRow((int) $position->prod_id);
		$key = $product ? self::getGeneratorKey($product) : ConfigboxConfigurationCodeGeneratorRegistry::NONE;

		if ($key === ConfigboxConfigurationCodeGeneratorRegistry::NONE) {
			return;
		}

		$generator = ConfigboxConfigurationCodeGeneratorRegistry::getGenerator($key);

		if ($generator && !$generator->isRepeatable() && !$forDocument && $generator->getMoment() === ConfigboxConfigurationCodeGenerator::MOMENT_DOCUMENT) {
			return;
		}

		$selections = array();
		foreach (!empty($position->selections) ? $position->selections : array() as $selection) {
			$selections[(int) $selection->questionId] = (string) $selection->selection;
		}

		$context = new ConfigboxConfigurationCodeContext($product, $selections, isset($position->quantity) ? (int) $position->quantity : 1, (int) $position->id);

		if (!$generator || $generator->isRepeatable() || (int) $position->id < 1) {
			$result = self::make($product, $context);
			$result['at'] = KenedoTimeHelper::getFormattedOnly('now', 'datetime');
		}
		else {
			$result = self::getKeptOrMake($product, $generator, $context, $forDocument);
		}

		$position->configurationCode = $result['code'];
		$position->configurationCodeProblem = $result['problem'];
		$position->configurationCodeProblemAt = ($result['problem'] !== '') ? $result['at'] : null;
	}

	/**
	 * The code kept with the cart line when it still stands for this configuration, else a new one. Two requests at
	 * once (the cart page and the cart in the header) make one: the second waits and takes the first one's.
	 *
	 * @param object $product
	 * @param ConfigboxConfigurationCodeGenerator $generator
	 * @param ConfigboxConfigurationCodeContext $context
	 * @param bool $retryNow Ask again after a failure, however recent
	 * @return array{code: string, problem: string, at: string|null}
	 */
	protected static function getKeptOrMake($product, $generator, ConfigboxConfigurationCodeContext $context, $retryNow) {

		$positionId = $context->getCartPositionId();
		$fingerprint = self::getFingerprint($product, $generator, $context);
		$asked = KenedoTimeHelper::getFormattedOnly('now', 'datetime');
		$kept = self::getKept($positionId, $fingerprint, $retryNow ? $asked : null);

		if ($kept) {
			return $kept;
		}

		$lock = self::getLockName('cart', $positionId);
		self::lock($lock);

		try {

			$kept = self::getKept($positionId, $fingerprint, $retryNow ? $asked : null);

			if ($kept) {
				return $kept;
			}

			$result = self::make($product, $context);
			$result['at'] = KenedoTimeHelper::getFormattedOnly('now', 'datetime');
			self::keepWithPosition($positionId, $fingerprint, $result);

			return $result;
		}
		finally {
			self::unlock($lock);
		}
	}

	/**
	 * @param int $positionId
	 * @param string $fingerprint
	 * @param string|null $failedAfter A failure counts only if it is newer than this (UTC); null = for RETRY_AFTER seconds
	 * @return array{code: string, problem: string, at: string|null}|null
	 */
	protected static function getKept($positionId, $fingerprint, $failedAfter) {

		$db = KenedoPlatform::getDb();
		$db->setPreparedQuery("SELECT `configuration_code`, `configuration_code_key`, `configuration_code_problem`, `configuration_code_problem_at` FROM `#__configbox_cart_positions` WHERE `id` = :id", array('id' => (int) $positionId));
		$row = $db->loadObject();

		if (!$row || (string) $row->configuration_code_key !== $fingerprint) {
			return null;
		}

		if ((string) $row->configuration_code !== '') {
			return array('code' => (string) $row->configuration_code, 'problem' => '', 'at' => null);
		}

		$failedAt = (string) $row->configuration_code_problem_at;
		$limit = ($failedAfter !== null) ? $failedAfter : gmdate('Y-m-d H:i:s', time() - self::RETRY_AFTER);

		if ((string) $row->configuration_code_problem === '' || $failedAt <= $limit) {
			return null;
		}

		return array('code' => '', 'problem' => (string) $row->configuration_code_problem, 'at' => $failedAt);
	}

	/**
	 * @param int $positionId
	 * @param string|null $fingerprint
	 * @param array $result code, problem, at
	 */
	protected static function keepWithPosition($positionId, $fingerprint, array $result) {
		$db = KenedoPlatform::getDb();
		$db->setPreparedQuery("
			UPDATE `#__configbox_cart_positions`
			SET `configuration_code` = :code, `configuration_code_key` = :fingerprint, `configuration_code_problem` = :problem, `configuration_code_problem_at` = :at
			WHERE `id` = :id", array(
			'code'        => ($result['code'] !== '') ? $result['code'] : null,
			'fingerprint' => $fingerprint,
			'problem'     => ($result['problem'] !== '') ? $result['problem'] : null,
			'at'          => ($result['problem'] !== '') ? $result['at'] : null,
			'id'          => (int) $positionId,
		));
		$db->query();
	}

	/**
	 * What the code depends on, as a hash. Secrets stay out: they are encrypted anew with every save.
	 *
	 * @param object $product
	 * @param ConfigboxConfigurationCodeGenerator $generator
	 * @param ConfigboxConfigurationCodeContext $context
	 * @return string
	 */
	protected static function getFingerprint($product, $generator, ConfigboxConfigurationCodeContext $context) {

		$settings = self::getSettings($product);
		$values = array();

		foreach ($generator->getConfigFields() as $field) {
			if (!in_array($field['type'] ?? '', array('info', 'secret'), true)) {
				$values[$field['name']] = (string) $settings->get($field['name'], '');
			}
		}

		$selections = array_filter($context->getSelections(), function($selection) { return $selection !== ''; });
		ksort($selections);
		ksort($values);

		return sha1(json_encode(array(
			$context->getProductId(),
			self::getGeneratorKey($product),
			$values,
			$selections,
			$generator->dependsOnQuantity() ? $context->getQuantity() : null,
		)));
	}

	// ================================================================================================
	// Quote and order lines
	// ================================================================================================

	/**
	 * Makes a code anew for a line that already is a document's, and hands back what to store with it. For a host that
	 * keeps the lines itself (Magento's order items): nothing is read from or written to CBX's quotes, orders or carts.
	 *
	 * Asks the generator every time, so call it only for a line without a code, and within withLineLock(): two clicks
	 * would otherwise use up two numbers.
	 *
	 * @param int $productId
	 * @param string[] $selections question id => selection, as the line was made with
	 * @param int $quantity
	 * @return array{configuration_code: string|null, configuration_code_problem: string|null, configuration_code_problem_at: string|null} As getDocumentColumns(); the time is UTC
	 * @throws KenedoValidationException When the product is gone or has no configuration code (anymore); nothing to store
	 */
	public static function makeAgain($productId, array $selections, $quantity = 1) {

		$product = self::getProductRow((int) $productId);

		if (!$product) {
			throw new KenedoValidationException(KText::_('CONFIGURATION_CODE_PRODUCT_GONE', 'The product does not exist anymore.'));
		}

		if (self::getGeneratorKey($product) === ConfigboxConfigurationCodeGeneratorRegistry::NONE) {
			throw new KenedoValidationException(KText::_('CONFIGURATION_CODE_PRODUCT_NONE', 'The product is set to have no configuration code.'));
		}

		$result = self::make($product, new ConfigboxConfigurationCodeContext($product, $selections, (int) $quantity));

		return array(
			'configuration_code'            => ($result['code'] !== '') ? $result['code'] : null,
			'configuration_code_problem'    => ($result['problem'] !== '') ? $result['problem'] : null,
			'configuration_code_problem_at' => ($result['problem'] !== '') ? KenedoTimeHelper::getFormattedOnly('now', 'datetime') : null,
		);
	}

	/**
	 * Runs something for one line while nobody else does. Read the line within it: another request may just have given it
	 * a code.
	 *
	 * @param string $kind 'quote', 'order', or a host's own word (letters, digits, underscores)
	 * @param int $lineId
	 * @param callable $action
	 * @return mixed What $action returns
	 */
	public static function withLineLock($kind, $lineId, callable $action) {

		$lock = self::getLockName($kind, (int) $lineId);
		self::lock($lock);

		try {
			return $action();
		}
		finally {
			self::unlock($lock);
		}
	}

	/**
	 * Makes the missing code of a quote or order line from the line's own frozen configuration - staff's "Generate the
	 * code again". A line that has a code keeps it.
	 *
	 * @param string $type 'quote' or 'order'
	 * @param int $lineId
	 * @return string The line's code
	 * @throws KenedoNotFoundException When there is no such line
	 * @throws KenedoValidationException When there is still no code; the message is the reason, kept with the line
	 */
	public static function makeAgainForLine($type, $lineId) {

		$lineId = (int) $lineId;
		$table = ($type === 'quote') ? '#__cbx_quote_line' : '#__cbx_order_line';

		return self::withLineLock($type, $lineId, function() use ($type, $lineId, $table) {

			$db = KenedoPlatform::getDb();
			$db->setPreparedQuery("SELECT * FROM `".$table."` WHERE `id` = :id", array('id' => $lineId));
			$line = $db->loadObject();

			if (!$line) {
				throw new KenedoNotFoundException(KText::_('CONFIGURATION_CODE_NO_SUCH_LINE', 'There is no such line.'));
			}

			if ((string) $line->configuration_code !== '') {
				return (string) $line->configuration_code;
			}

			$db->setPreparedQuery("SELECT `question_id`, `value` FROM `".$table."_config` WHERE `line_id` = :line ORDER BY `ordering`", array('line' => $lineId));

			$selections = array();
			foreach ($db->loadObjectList() ?: array() as $config) {
				if ($config->question_id !== null) {
					$selections[(int) $config->question_id] = (string) $config->value;
				}
			}

			$columns = self::makeAgain((int) $line->product_id, $selections, (int) $line->quantity);

			$db->setPreparedQuery("UPDATE `".$table."` SET `configuration_code` = :code, `configuration_code_problem` = :problem, `configuration_code_problem_at` = :at WHERE `id` = :id", array(
				'code'    => $columns['configuration_code'],
				'problem' => $columns['configuration_code_problem'],
				'at'      => $columns['configuration_code_problem_at'],
				'id'      => $lineId,
			));
			$db->query();

			if ($columns['configuration_code_problem'] !== null) {
				throw new KenedoValidationException($columns['configuration_code_problem']);
			}

			if ($type === 'quote') {
				ConfigboxCommerceTouch::quoteLine($lineId);
			}
			else {
				ConfigboxBomHelper::setCodeOfFrozenMaterials($lineId, $columns['configuration_code']);
				ConfigboxCommerceTouch::orderLine($lineId);
			}

			return $columns['configuration_code'];
		});
	}

	/**
	 * The task behind "Generate the code again" (controllers quotes and salesorders): the line's code part, fresh, with
	 * the code - or with the new reason.
	 *
	 * @param string $type 'quote' or 'order'
	 * @param int $documentId
	 * @param int $lineId
	 * @return ConfigboxApiResponse code, html
	 */
	public static function answerGenerateTask($type, $documentId, $lineId) {

		if (!ConfigboxPermissionHelper::canMakeConfigurationCodes()) {
			return ConfigboxApiResponse::forbidden('NOT_PERMITTED', KText::_('You are not permitted to do this.'));
		}

		$load = function() use ($type, $documentId, $lineId) {
			$isQuote = ($type === 'quote');
			$db = KenedoPlatform::getDb();
			$db->setPreparedQuery("SELECT * FROM `".($isQuote ? '#__cbx_quote_line' : '#__cbx_order_line')."` WHERE `id` = :line AND `".($isQuote ? 'quote_id' : 'order_id')."` = :document", array('line' => (int) $lineId, 'document' => (int) $documentId));
			return $db->loadObject();
		};

		if (!$load()) {
			return ConfigboxApiResponse::notFound('LINE_NOT_FOUND', KText::_('CONFIGURATION_CODE_NO_SUCH_LINE', 'There is no such line.'));
		}

		$code = '';

		try {
			$code = self::makeAgainForLine($type, (int) $lineId);
		}
		catch (KenedoValidationException $e) {
			// The reason stands in the line's part
			$reason = $e->getMessage();
		}

		$line = $load();

		if ($code === '' && isset($reason)) {
			$line->configuration_code_problem = $reason;
		}

		return ConfigboxApiResponse::ok(array(
			'code' => $code,
			'html' => ConfigboxViewConfigurationcodeline::render($type, $line, true, ($code !== '')),
		));
	}

	// ================================================================================================
	// One at a time
	// ================================================================================================

	/**
	 * @param string $kind
	 * @param int $id
	 * @return string MySQL's lock names are shared by all databases of a server and at most 64 characters long
	 */
	protected static function getLockName($kind, $id) {
		return 'cbx_code_'.substr(sha1(KenedoPlatform::getDb()->getSchemaName()), 0, 12).'_'.$kind.'_'.(int) $id;
	}

	/**
	 * @param string $name Not getting it in time only means a second code may be made
	 */
	protected static function lock($name) {
		$db = KenedoPlatform::getDb();
		$db->setPreparedQuery("SELECT GET_LOCK(?, 30)", array($name));
		$db->loadResult();
	}

	/**
	 * @param string $name
	 */
	protected static function unlock($name) {
		$db = KenedoPlatform::getDb();
		$db->setPreparedQuery("SELECT RELEASE_LOCK(?)", array($name));
		$db->loadResult();
	}

}
