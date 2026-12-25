<?php
defined('CB_VALID_ENTRY') or die();

/**
 * ConfigboxVisualization - the pictures (and 3D models) of products with the visualization type "Generated image". The
 * configurator, the cart, the checkout, orders, AI assistants and the runtime API all ask here.
 *
 * Who makes them is a renderer (ConfigboxVisualizationRendererRegistry): the store's, set in the Settings, or the
 * product's own. What it made is kept in <customer data>/public/visualizations and shown again for the same
 * configuration, to anybody. The file name is a hash with a secret in it (EPOCH_VAR), so nobody can work out the address
 * of somebody's configuration.
 *
 * - A renderer that is out of order is left alone for PAUSE_SECONDS; so is one configuration it could not make. Placing
 *   an order asks again.
 * - No picture never stops anything: the product's own picture shows, on an order as well. Why there is none is in the
 *   log and on the forms (getLastProblem()), never in the shop.
 *
 * Events:
 * - onConfigboxVisualizationRequest (&$request, $rendererKey)       what the renderer will get; add data with setExtra()
 * - onConfigboxBeforeVisualization (&$result, $request, $rendererKey)   set a ConfigboxVisualizationResult and the
 *                                                                   renderer is not asked
 * - onConfigboxVisualizationMade (&$result, $request, $rendererKey)     what it made (null for no picture), may be changed
 */
class ConfigboxVisualization {

	/** The value of a product's `visualization_type` */
	const TYPE = 'generated';

	/** The value of a product's `visualization_renderer` that means: the one of the Settings */
	const STORE = 'store';

	const DEFAULT_RENDERER = 'endpoint';

	/** Only look whether there is a picture already */
	const MODE_KEPT = 'kept';

	/** Make it if there is none, within the limit for one visitor */
	const MODE_VISITOR = 'visitor';

	/** Make it if there is none, even if that just failed: an order needs it now */
	const MODE_ORDER = 'order';

	const STATE_READY = 'ready';
	/** There is none of this configuration, the renderer says */
	const STATE_NONE = 'none';
	/** Not made yet */
	const STATE_PENDING = 'pending';
	const STATE_FAILED = 'failed';

	/** Seconds a failing renderer, or a configuration that failed, is left alone */
	const PAUSE_SECONDS = 30;

	/** Days a picture is kept. After that the next visitor who needs it has it made again. */
	const KEEP_DAYS = 30;

	/** Seconds one request waits for another that makes the same picture */
	const LOCK_SECONDS = 20;

	/** System var: the last failure, JSON (at, fingerprint, product_id, outage, message) */
	const PROBLEM_VAR = 'visualization_problem';

	/** System var: a random text in every file name. Another one means: all pictures are made again. */
	const EPOCH_VAR = 'visualization_epoch';

	/** Its own log file, custom_visualization.log */
	const LOG_CHANNEL = 'custom_visualization';

	const RATE_LIMIT = 'visualization';

	/** @var object[] product id => row */
	protected static $rows = array();

	// ================================================================================================
	// Which renderer
	// ================================================================================================

	/**
	 * @param object|null $product Anything with the product's `visualization_type`
	 * @return bool
	 */
	public static function isGenerated($product) {
		return isset($product->visualization_type) && $product->visualization_type === self::TYPE;
	}

	/**
	 * @return string
	 */
	public static function getStoreRendererKey() {
		$key = trim((string) CbSettings::getInstance()->get('visualization_renderer', ''));
		return ($key === '') ? self::DEFAULT_RENDERER : $key;
	}

	/**
	 * @param object $product The product's row
	 * @return bool Whether the product takes the renderer of the Settings
	 */
	public static function usesStoreRenderer($product) {
		$key = isset($product->visualization_renderer) ? trim((string) $product->visualization_renderer) : '';
		return $key === '' || $key === self::STORE;
	}

	/**
	 * @param object $product The product's row
	 * @return array{0: string, 1: string} The renderer's key and its settings as they are stored
	 */
	protected static function getSetup($product) {

		if (self::usesStoreRenderer($product)) {
			return array(self::getStoreRendererKey(), (string) CbSettings::getInstance()->get('visualization_settings', ''));
		}

		return array(trim((string) $product->visualization_renderer), isset($product->visualization_settings) ? (string) $product->visualization_settings : '');
	}

	/**
	 * @param ConfigboxVisualizationRenderer $renderer
	 * @param string $blob
	 * @return KStorage Secrets decrypted, missing settings at their default
	 */
	public static function readSettings($renderer, $blob) {

		$settings = ConfigboxProviderSettings::readBlob($blob);

		foreach ($renderer->getConfigFields() as $field) {
			if (($field['type'] ?? '') !== 'info' && $settings->get($field['name'], null) === null) {
				$settings->set($field['name'], (string) ($field['default'] ?? ''));
			}
		}

		return $settings;
	}

	/**
	 * What is wrong with a renderer's settings, for the forms' check before they are stored.
	 *
	 * @param string $key
	 * @param string $blob The settings as they will be stored
	 * @param bool $mayBeUntouched Whether settings that are all at their default are fine, complete or not
	 * @return string '' when they are fine, or the renderer is not installed (anymore)
	 */
	public static function getSetupProblem($key, $blob, $mayBeUntouched = false) {

		$renderer = ConfigboxVisualizationRendererRegistry::getRenderer($key);

		if (!$renderer) {
			return '';
		}

		$settings = self::readSettings($renderer, $blob);

		if ($mayBeUntouched && $settings->data == self::readSettings($renderer, '')->data) {
			return '';
		}

		return $renderer->getConfigurationProblem($settings);
	}

	/**
	 * @param string $key
	 * @return ConfigboxVisualizationRenderer
	 * @throws ConfigboxVisualizationException
	 */
	protected static function requireRenderer($key) {

		$renderer = ConfigboxVisualizationRendererRegistry::getRenderer($key);

		if (!$renderer) {
			throw new ConfigboxVisualizationException(sprintf(KText::_('VISUALIZATION_RENDERER_GONE', 'The way to make the image (%s) is not installed anymore.'), $key), true);
		}

		return $renderer;
	}

	/**
	 * The settings column holds secrets, so it is read here and not taken from the product data the shop passes around.
	 *
	 * @param int $productId
	 * @return object|null
	 */
	protected static function getProductRow($productId) {

		$productId = (int) $productId;

		if (!isset(self::$rows[$productId])) {
			$db = KenedoPlatform::getDb();
			$db->setPreparedQuery("SELECT `id`, `sku`, `visualization_type`, `visualization_renderer`, `visualization_settings` FROM `#__configbox_products` WHERE `id` = :id", array('id' => $productId));
			$row = $db->loadObject();
			if (!$row) {
				return null;
			}
			self::$rows[$productId] = $row;
		}

		// The title is the visitor's language's
		$product = clone self::$rows[$productId];
		$product->title = (string) (ConfigboxCacheHelper::getProduct($productId)->title ?? '');

		return $product;
	}

	// ================================================================================================
	// The picture of a configuration
	// ================================================================================================

	/**
	 * The picture of a cart line, or of the configuration in progress. Never throws.
	 *
	 * @param int $positionId
	 * @param string $mode MODE_KEPT | MODE_VISITOR | MODE_ORDER
	 * @return object state, imagePath, imageUrl, modelPath, modelUrl - '' for a file there is none of
	 */
	public static function getForPosition($positionId, $mode = self::MODE_KEPT) {
		$configuration = ConfigboxConfiguration::getInstance((int) $positionId);
		return self::getForSelections((int) $configuration->getProductId(), (array) $configuration->getSelections(), $mode);
	}

	/**
	 * The picture of any set of selections. Never throws.
	 *
	 * @param int $productId
	 * @param string[] $selections question id => selection
	 * @param string $mode MODE_KEPT | MODE_VISITOR | MODE_ORDER
	 * @return object As getForPosition()
	 */
	public static function getForSelections($productId, array $selections, $mode = self::MODE_KEPT) {

		try {

			$product = self::getProductRow($productId);

			if (!$product || !self::isGenerated($product)) {
				return self::makePicture(self::STATE_NONE);
			}

			return self::getPicture($product, $selections, $mode);
		}
		catch (Throwable $e) {
			if ($mode !== self::MODE_KEPT) {
				KLog::log('No image of a configuration of product '.(int) $productId.': '.$e->getMessage(), self::LOG_CHANNEL);
			}
			return self::makePicture(self::STATE_FAILED);
		}
	}

	/**
	 * @param object $product The product's row
	 * @param string[] $selections
	 * @param string $mode
	 * @return object
	 * @throws Throwable
	 */
	protected static function getPicture($product, array $selections, $mode) {

		list($key, $blob) = self::getSetup($product);

		$renderer = self::requireRenderer($key);
		$settings = self::readSettings($renderer, $blob);
		$request = self::makeRequest($product, $selections, $key);

		$setupKey = sha1($key.'|'.serialize($settings->data));
		$name = hash('sha256', implode('|', array(self::getEpoch(), $setupKey, $renderer->getVersion(), json_encode($renderer->getPictureKey($request, $settings), JSON_INVALID_UTF8_SUBSTITUTE))));

		$kept = self::readKept($name, $mode);

		if ($kept || $mode === self::MODE_KEPT) {
			return $kept ?: self::makePicture(self::STATE_PENDING);
		}

		if ($mode !== self::MODE_ORDER && self::isPaused($setupKey)) {
			return self::makePicture(self::STATE_FAILED);
		}

		if ($mode === self::MODE_VISITOR && !ConfigboxRateLimitHelper::hit(self::RATE_LIMIT)['allowed']) {
			return self::makePicture(self::STATE_FAILED);
		}

		$lock = 'cbx_vis_'.substr($name, 0, 40);
		self::lock($lock);

		try {

			// Another request may have made it while this one waited
			$kept = self::readKept($name, $mode);

			if ($kept) {
				return $kept;
			}

			try {
				$problem = $renderer->getConfigurationProblem($settings);
				if ($problem !== '') {
					throw new ConfigboxVisualizationException($problem, true);
				}
				$result = self::render($renderer, $request, $settings);
				self::keep($name, $result);
				self::forgetProblem($setupKey);
			}
			catch (Throwable $e) {
				$isOutage = ($e instanceof ConfigboxVisualizationException) && $e->isOutage();
				self::noteProblem($setupKey, (int) $product->id, $e->getMessage(), $isOutage);
				if (!$isOutage) {
					self::writeMarker($name, array('state' => self::STATE_FAILED));
				}
				throw $e;
			}

			return self::readKept($name, $mode) ?: self::makePicture(self::STATE_FAILED);
		}
		finally {
			self::unlock($lock);
		}
	}

	/**
	 * @param object $product
	 * @param string[] $selections
	 * @param string $rendererKey
	 * @param bool $isTest
	 * @return ConfigboxVisualizationRequest
	 */
	protected static function makeRequest($product, array $selections, $rendererKey, $isTest = false) {
		$request = ConfigboxVisualizationRequest::fromConfiguration($product, $selections, $isTest);
		KenedoObserver::triggerEvent('onConfigboxVisualizationRequest', array(&$request, $rendererKey));
		return $request;
	}

	/**
	 * Asks the renderer. Keeps nothing.
	 *
	 * @param ConfigboxVisualizationRenderer $renderer
	 * @param ConfigboxVisualizationRequest $request
	 * @param KStorage $settings
	 * @return ConfigboxVisualizationResult|null
	 * @throws Throwable
	 */
	public static function render($renderer, ConfigboxVisualizationRequest $request, $settings) {

		$result = null;
		KenedoObserver::triggerEvent('onConfigboxBeforeVisualization', array(&$result, $request, $renderer->getKey()));

		if (!$result instanceof ConfigboxVisualizationResult) {
			$result = $renderer->render($request, $settings);
		}

		KenedoObserver::triggerEvent('onConfigboxVisualizationMade', array(&$result, $request, $renderer->getKey()));

		if ($result !== null && !$result instanceof ConfigboxVisualizationResult) {
			throw new ConfigboxVisualizationException(KText::_('VISUALIZATION_NO_RESULT', 'The renderer returned something that is no image.'));
		}

		return ($result && ($result->hasImage() || $result->hasModel())) ? $result : null;
	}

	/**
	 * What POST /cbx-api/v1/visualizations/{renderer} answers: another program's selections, one of this store's
	 * renderers. The settings are the product's where it uses this renderer, else those of the Settings where they name
	 * it, else the renderer's defaults. Keeps nothing.
	 *
	 * @param string $rendererKey
	 * @param ConfigboxVisualizationRequest $request
	 * @return ConfigboxVisualizationResult|null Null when there is no picture of these selections
	 * @throws KenedoNotFoundException When there is no such renderer, or it is not for others
	 * @throws ConfigboxVisualizationException When it fails
	 */
	public static function renderOverApi($rendererKey, ConfigboxVisualizationRequest $request) {

		$renderer = ConfigboxVisualizationRendererRegistry::getRenderer($rendererKey);

		if (!$renderer || !$renderer->isAvailableOverApi()) {
			$keys = array_keys(self::getApiRenderers());
			throw new KenedoNotFoundException('No visualization renderer "'.$rendererKey.'" here. '
				.($keys ? 'This store has: '.implode(', ', $keys).'.' : 'This store has none yet: they come from visualization_renderers/ in its customization folder.'));
		}

		$product = self::getProductRow($request->getProductId());
		$blob = '';

		if ($product && (string) $product->visualization_renderer === $rendererKey) {
			$blob = (string) $product->visualization_settings;
		}
		elseif (self::getStoreRendererKey() === $rendererKey) {
			$blob = (string) CbSettings::getInstance()->get('visualization_settings', '');
		}

		$settings = self::readSettings($renderer, $blob);
		$problem = $renderer->getConfigurationProblem($settings);

		if ($problem !== '') {
			throw new ConfigboxVisualizationException($problem);
		}

		KenedoObserver::triggerEvent('onConfigboxVisualizationRequest', array(&$request, $rendererKey));

		return self::render($renderer, $request, $settings);
	}

	/**
	 * @return ConfigboxVisualizationRenderer[] key => the renderers POST /cbx-api/v1/visualizations/{key} answers for
	 */
	public static function getApiRenderers() {
		return array_filter(ConfigboxVisualizationRendererRegistry::getRenderers(), function($renderer) {
			return $renderer->isAvailableOverApi();
		});
	}

	// ================================================================================================
	// "Try it" on the forms
	// ================================================================================================

	/**
	 * One picture of the configuration a new visitor starts with, with the settings as they are typed. Keeps nothing.
	 *
	 * @param int $productId
	 * @param string $rendererKey STORE for the one of the Settings
	 * @param string[] $typed Setting => value as the form holds it; an untouched secret comes empty
	 * @param string|null $storedBlob Where the untouched secrets are; null for the product's own
	 * @return array{request: array, result: ConfigboxVisualizationResult|null, milliseconds: int, problem: string}
	 * @throws KenedoNotFoundException When there is no such product
	 */
	public static function tryOut($productId, $rendererKey, array $typed, $storedBlob = null) {

		$product = self::getProductRow($productId);

		if (!$product) {
			throw new KenedoNotFoundException(KText::_('VISUALIZATION_NO_PRODUCT', 'The product does not exist anymore.'));
		}

		$answer = array('request' => array(), 'result' => null, 'milliseconds' => 0, 'problem' => '');

		try {

			if ($rendererKey === self::STORE || $rendererKey === '') {
				$rendererKey = self::getStoreRendererKey();
				$blob = (string) CbSettings::getInstance()->get('visualization_settings', '');
			}
			else {
				$isStored = $storedBlob !== null || (string) $product->visualization_renderer === $rendererKey;
				$blob = $isStored ? (string) ($storedBlob ?? $product->visualization_settings) : '';
				$blob = ConfigboxProviderSettings::buildBlobFromFields(self::requireRenderer($rendererKey)->getConfigFields(), $typed, $blob);
			}

			$renderer = self::requireRenderer($rendererKey);
			$settings = self::readSettings($renderer, $blob);
			$request = self::makeRequest($product, self::getInitialSelections((int) $product->id), $rendererKey, true);
			$answer['request'] = $request->toArray();

			$problem = $renderer->getConfigurationProblem($settings);

			if ($problem !== '') {
				throw new ConfigboxVisualizationException($problem);
			}

			$start = microtime(true);
			$answer['result'] = self::render($renderer, $request, $settings);
			$answer['milliseconds'] = (int) round((microtime(true) - $start) * 1000);
		}
		catch (Throwable $e) {
			$answer['problem'] = (trim($e->getMessage()) !== '') ? $e->getMessage() : get_class($e);
		}

		return $answer;
	}

	/**
	 * tryOut() as the forms get it.
	 *
	 * @param int $productId
	 * @param string $rendererKey
	 * @param string $typedJson
	 * @param string|null $storedBlob
	 * @return ConfigboxApiResponse 200 {state: ready|none|failed, problem, milliseconds, request, image, model}; image and
	 *                              model as in VisualizationResponse. 404 when there is no such product.
	 */
	public static function tryOutForForm($productId, $rendererKey, $typedJson, $storedBlob = null) {

		$typed = json_decode($typedJson, true);
		$typed = is_array($typed) ? array_map('strval', array_filter($typed, 'is_scalar')) : array();

		try {
			$answer = self::tryOut($productId, $rendererKey, $typed, $storedBlob);
		}
		catch (KenedoNotFoundException $e) {
			return ConfigboxApiResponse::notFound('PRODUCT_NOT_FOUND', $e->getMessage());
		}

		$result = $answer['result'];

		return ConfigboxApiResponse::ok(array(
			'state' => ($answer['problem'] !== '') ? self::STATE_FAILED : ($result ? self::STATE_READY : self::STATE_NONE),
			'problem' => $answer['problem'],
			'milliseconds' => $answer['milliseconds'],
			'request' => $answer['request'],
		) + ($result ? $result->toArray() : array('image' => null, 'model' => null)));
	}

	/**
	 * @param int $productId
	 * @return string[] question id => selection, as a new visitor finds the product
	 */
	public static function getInitialSelections($productId) {

		$selections = array();

		foreach (ConfigboxAssignmentsHelper::getProductQuestionIds((int) $productId) as $questionId) {
			$value = ConfigboxQuestion::getQuestion($questionId)->getInitialValue();
			if ($value !== null && $value !== '') {
				$selections[(int) $questionId] = (string) $value;
			}
		}

		return $selections;
	}

	/**
	 * @return int The product "Try it" in the Settings uses: one with the store's renderer, else any published one, 0 for none
	 */
	public static function getSampleProductId() {
		$db = KenedoPlatform::getDb();
		$db->setPreparedQuery("SELECT `id` FROM `#__configbox_products` WHERE `published` = '1'
			ORDER BY (`visualization_type` = :type AND `visualization_renderer` = :store) DESC, `id` LIMIT 1", array('type' => self::TYPE, 'store' => self::STORE));
		return (int) $db->loadResult();
	}

	// ================================================================================================
	// Kept pictures
	// ================================================================================================

	/**
	 * @return string
	 */
	protected static function getDir() {
		return KenedoPlatform::p()->getDirDataCustomer().'/public/visualizations';
	}

	/**
	 * @return string
	 */
	protected static function getEpoch() {

		$epoch = (string) ConfigboxSystemVars::getVar(self::EPOCH_VAR);

		if ($epoch === '') {
			$epoch = bin2hex(random_bytes(16));
			ConfigboxSystemVars::setVar(self::EPOCH_VAR, $epoch);
		}

		return $epoch;
	}

	/**
	 * Has every picture made again, for when the program behind an endpoint draws differently now. Pictures on orders
	 * are copies and stay.
	 */
	public static function discardKept() {
		ConfigboxSystemVars::setVar(self::EPOCH_VAR, bin2hex(random_bytes(16)));
		ConfigboxSystemVars::setVar(self::PROBLEM_VAR, '');
		// Pages that are open show the old files for a while: those go with the rest after an hour
		self::prune(3600);
	}

	/**
	 * @param int|null $seconds Files older than this go; null for KEEP_DAYS
	 * @return int How many files
	 */
	public static function prune($seconds = null) {

		$before = time() - (($seconds === null) ? self::KEEP_DAYS * 86400 : (int) $seconds);
		$count = 0;

		foreach (glob(self::getDir().'/*') ?: array() as $file) {
			if (is_file($file) && filemtime($file) < $before && @unlink($file)) {
				$count++;
			}
		}

		return $count;
	}

	/**
	 * @param string $name
	 * @param string $mode
	 * @return object|null null when it has to be made
	 */
	protected static function readKept($name, $mode) {

		$file = self::getDir().'/'.$name.'.json';
		$marker = is_file($file) ? json_decode((string) @file_get_contents($file), true) : null;

		if (!is_array($marker) || !isset($marker['state'])) {
			return null;
		}

		if ($marker['state'] === self::STATE_FAILED) {
			$isFresh = $mode !== self::MODE_ORDER && filemtime($file) > time() - self::PAUSE_SECONDS;
			return $isFresh ? self::makePicture(self::STATE_FAILED) : null;
		}

		foreach (array('image', 'model') as $kind) {
			if (!empty($marker[$kind]) && !is_file(self::getDir().'/'.$name.'.'.$marker[$kind])) {
				return null;
			}
		}

		return self::makePicture($marker['state'], $name, $marker['image'] ?? '', $marker['model'] ?? '');
	}

	/**
	 * The marker comes last: a picture without one is not finished.
	 *
	 * @param string $name
	 * @param ConfigboxVisualizationResult|null $result
	 * @throws ConfigboxVisualizationException
	 */
	protected static function keep($name, $result) {

		$marker = array('state' => $result ? self::STATE_READY : self::STATE_NONE, 'image' => '', 'model' => '');

		if ($result && $result->hasImage()) {
			$marker['image'] = $result->getImageExtension();
			self::writeFile($name.'.'.$marker['image'], $result->getImage());
		}

		if ($result && $result->hasModel()) {
			$marker['model'] = 'glb';
			self::writeFile($name.'.glb', $result->getModel());
		}

		self::writeMarker($name, $marker);
	}

	/**
	 * @param string $name
	 * @param array $marker
	 * @throws ConfigboxVisualizationException
	 */
	protected static function writeMarker($name, array $marker) {
		self::writeFile($name.'.json', json_encode($marker));
	}

	/**
	 * @param string $fileName
	 * @param string $content
	 * @throws ConfigboxVisualizationException
	 */
	protected static function writeFile($fileName, $content) {

		$dir = self::getDir();
		$temporary = $dir.'/'.$fileName.'.'.bin2hex(random_bytes(4)).'.tmp';

		// Under another name first: nobody gets half a picture
		if ((!is_dir($dir) && !@mkdir($dir, 0755, true) && !is_dir($dir))
			|| @file_put_contents($temporary, $content) !== strlen($content)
			|| !@rename($temporary, $dir.'/'.$fileName)) {
			@unlink($temporary);
			throw new ConfigboxVisualizationException(sprintf(KText::_('VISUALIZATION_NOT_WRITABLE', 'The image could not be saved in %s. Check that the folder is writable and the disk is not full.'), $dir), true);
		}

		@chmod($dir.'/'.$fileName, 0644);
	}

	/**
	 * @param string $state
	 * @param string $name
	 * @param string $imageExtension
	 * @param string $modelExtension
	 * @return object
	 */
	protected static function makePicture($state, $name = '', $imageExtension = '', $modelExtension = '') {

		$url = ($name !== '') ? KenedoPlatform::p()->getUrlDataCustomer().'/public/visualizations/' : '';
		$path = self::getDir().'/';

		$picture = new stdClass();
		$picture->state = $state;
		$picture->imagePath = ($imageExtension !== '') ? $path.$name.'.'.$imageExtension : '';
		$picture->imageUrl = ($imageExtension !== '') ? $url.$name.'.'.$imageExtension : '';
		$picture->modelPath = ($modelExtension !== '') ? $path.$name.'.'.$modelExtension : '';
		$picture->modelUrl = ($modelExtension !== '') ? $url.$name.'.'.$modelExtension : '';

		return $picture;
	}

	/**
	 * @param string $name Not getting it in time only means the picture is made twice
	 */
	protected static function lock($name) {
		$db = KenedoPlatform::getDb();
		$db->setPreparedQuery("SELECT GET_LOCK(?, ".self::LOCK_SECONDS.")", array($name));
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

	// ================================================================================================
	// Failures
	// ================================================================================================

	/**
	 * The last failure, for the forms - as long as the setup it happened with is still the one in use.
	 *
	 * @param object|null $product The product's record, null for the Settings
	 * @return array|null at (unix time), product_id, message
	 */
	public static function getLastProblem($product = null) {

		$problem = self::readProblem();

		if (!$problem || ($product && (int) $product->id !== (int) $problem['product_id'])) {
			return null;
		}

		// For the Settings: any product that leaves it to the store
		$setup = $product ? self::getSetup($product) : array(self::getStoreRendererKey(), (string) CbSettings::getInstance()->get('visualization_settings', ''));
		$renderer = ConfigboxVisualizationRendererRegistry::getRenderer($setup[0]);

		if (!$renderer || sha1($setup[0].'|'.serialize(self::readSettings($renderer, $setup[1])->data)) !== $problem['fingerprint']) {
			return null;
		}

		return $problem;
	}

	/**
	 * @return array|null
	 */
	protected static function readProblem() {
		$problem = json_decode((string) ConfigboxSystemVars::getVar(self::PROBLEM_VAR), true);
		return (is_array($problem) && isset($problem['at'], $problem['fingerprint'], $problem['message'], $problem['product_id'])) ? $problem : null;
	}

	/**
	 * @param string $setupKey Of the renderer and its settings
	 * @return bool
	 */
	protected static function isPaused($setupKey) {
		$problem = self::readProblem();
		return $problem && !empty($problem['outage']) && $problem['fingerprint'] === $setupKey && (int) $problem['at'] > time() - self::PAUSE_SECONDS;
	}

	/**
	 * It works again.
	 *
	 * @param string $setupKey
	 */
	protected static function forgetProblem($setupKey) {
		$problem = self::readProblem();
		if ($problem && $problem['fingerprint'] === $setupKey) {
			ConfigboxSystemVars::setVar(self::PROBLEM_VAR, '');
		}
	}

	/**
	 * @param string $setupKey
	 * @param int $productId
	 * @param string $message
	 * @param bool $isOutage
	 */
	protected static function noteProblem($setupKey, $productId, $message, $isOutage) {
		ConfigboxSystemVars::setVar(self::PROBLEM_VAR, json_encode(array(
			'at' => time(),
			'fingerprint' => $setupKey,
			'product_id' => $productId,
			'outage' => $isOutage,
			'message' => mb_substr((string) $message, 0, 300),
		), JSON_INVALID_UTF8_SUBSTITUTE));
	}

}
