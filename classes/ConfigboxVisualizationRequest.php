<?php
defined('CB_VALID_ENTRY') or die();

/**
 * What a picture is to be made of: one product with one set of selections. A renderer class gets this object, an image
 * endpoint gets toArray() as JSON - the same data either way, described by
 * ConfigboxVisualizationSchemas::getRequestSchema().
 *
 * It carries no customer, no price and no cart: a picture depends on the configuration alone, and is kept and shown
 * again to anybody who configures the same.
 *
 * @see ConfigboxVisualizationRenderer::render()
 */
class ConfigboxVisualizationRequest {

	/** The version of the shape. It goes up only when a field changes its meaning or goes away; new fields may come any time. */
	const VERSION = 1;

	/** The size asked for, in pixels. */
	const WIDTH = 1200;
	const HEIGHT = 1200;

	/** @var array */
	protected $data;

	/**
	 * @param array $data In the shape of toArray(), complete
	 */
	protected function __construct(array $data) {
		$this->data = $data;
	}

	/**
	 * @param object $product The product's data, with its title
	 * @param string[] $selections question id => selection
	 * @param bool $isTest
	 * @return ConfigboxVisualizationRequest
	 */
	public static function fromConfiguration($product, array $selections, $isTest = false) {

		$productId = (int) $product->id;
		$names = array_flip(ConfigboxBomHelper::questionsByInternalName($productId));
		$list = array();

		foreach (ConfigboxAssignmentsHelper::getProductQuestionIds($productId) as $questionId) {

			$selection = isset($selections[$questionId]) ? (string) $selections[$questionId] : '';

			if ($selection === '') {
				continue;
			}

			$question = ConfigboxQuestion::getQuestion($questionId);
			$isAnswer = isset($question->answers[$selection]);

			$list[] = array(
				'questionId'   => (int) $questionId,
				'internalName' => isset($names[$questionId]) ? (string) $names[$questionId] : '',
				'type'         => (string) $question->question_type,
				'title'        => (string) $question->title,
				// The public form: an upload without the server's path
				'selection'    => (string) ConfigboxConfiguratorApiHelper::projectSelection($selection, $question),
				'answerId'     => $isAnswer ? (int) $selection : null,
				'sku'          => trim((string) $question->getSku($selection)),
				'text'         => trim(html_entity_decode(strip_tags((string) $question->getOutputValue($selection)), ENT_QUOTES, 'UTF-8')),
			);
		}

		return new self(array(
			'version'    => self::VERSION,
			'test'       => (bool) $isTest,
			'language'   => (string) KText::getLanguageTag(),
			'product'    => array(
				'id'    => $productId,
				'sku'   => isset($product->sku) ? trim((string) $product->sku) : '',
				'title' => isset($product->title) ? (string) $product->title : '',
			),
			'selections' => $list,
			'size'       => array('width' => self::WIDTH, 'height' => self::HEIGHT),
			'extra'      => array(),
		));
	}

	/**
	 * From JSON somebody sent (POST /cbx-api/v1/visualizations/{renderer}): checks it, fills what may be left out.
	 *
	 * @param mixed $data The decoded JSON
	 * @return ConfigboxVisualizationRequest
	 * @throws KenedoValidationException Naming every field that does not fit
	 */
	public static function fromArray($data) {

		$issues = array();
		$refuse = function($field, $message) use (&$issues) { $issues[] = array('field' => $field, 'label' => $field, 'message' => $message); };

		if (!is_array($data)) {
			$data = array();
			$refuse('product', 'The body has to be a JSON object with "product" and "selections".');
		}

		$version = $data['version'] ?? self::VERSION;
		if ($version !== self::VERSION) {
			$refuse('version', 'This store reads version '.self::VERSION.' of the request.');
		}

		$product = isset($data['product']) && is_array($data['product']) ? $data['product'] : array();
		if (!isset($product['id']) || !is_int($product['id']) || $product['id'] < 1) {
			$refuse('product.id', '"product.id" has to be a whole number above 0.');
		}

		$rows = $data['selections'] ?? array();
		if (!is_array($rows) || count($rows) > 1000) {
			$refuse('selections', '"selections" has to be a list of at most 1000 selections.');
			$rows = array();
		}

		$list = array();
		foreach (array_values($rows) as $index => $row) {
			if (!is_array($row) || !isset($row['selection']) || !is_scalar($row['selection']) || (!isset($row['questionId']) && !isset($row['internalName']))) {
				$refuse('selections.'.$index, 'Selection '.($index + 1).' needs "selection", and "questionId" or "internalName".');
				continue;
			}
			$text = function($name, $fallback = '') use ($row) { return (isset($row[$name]) && is_scalar($row[$name])) ? (string) $row[$name] : $fallback; };
			$list[] = array(
				'questionId'   => (int) $text('questionId', '0'),
				'internalName' => $text('internalName'),
				'type'         => $text('type'),
				'title'        => $text('title'),
				'selection'    => (string) $row['selection'],
				'answerId'     => is_numeric($text('answerId')) ? (int) $text('answerId') : null,
				'sku'          => $text('sku'),
				'text'         => $text('text', (string) $row['selection']),
			);
		}

		$size = isset($data['size']) && is_array($data['size']) ? $data['size'] : array();
		foreach (array('width' => self::WIDTH, 'height' => self::HEIGHT) as $side => $default) {
			$size[$side] = $size[$side] ?? $default;
			if (!is_int($size[$side]) || $size[$side] < 16 || $size[$side] > ConfigboxVisualizationResult::MAX_PIXELS) {
				$refuse('size.'.$side, '"size.'.$side.'" has to be a whole number from 16 to '.ConfigboxVisualizationResult::MAX_PIXELS.'.');
			}
		}

		if ($issues) {
			throw new KenedoValidationException('', $issues);
		}

		return new self(array(
			'version'    => self::VERSION,
			'test'       => !empty($data['test']),
			'language'   => (isset($data['language']) && is_string($data['language'])) ? $data['language'] : (string) KText::getLanguageTag(),
			'product'    => array(
				'id'    => $product['id'],
				'sku'   => (isset($product['sku']) && is_scalar($product['sku'])) ? (string) $product['sku'] : '',
				'title' => (isset($product['title']) && is_scalar($product['title'])) ? (string) $product['title'] : '',
			),
			'selections' => $list,
			'size'       => array('width' => $size['width'], 'height' => $size['height']),
			'extra'      => (isset($data['extra']) && is_array($data['extra'])) ? $data['extra'] : array(),
		));
	}

	/**
	 * @return array The request as an image endpoint gets it
	 */
	public function toArray() {
		$data = $this->data;
		// An empty list would become [] in JSON, where the shape promises an object
		$data['extra'] = (object) $data['extra'];
		return $data;
	}

	/**
	 * @return int
	 */
	public function getProductId() {
		return $this->data['product']['id'];
	}

	/**
	 * @return string '' when the product has none
	 */
	public function getProductSku() {
		return $this->data['product']['sku'];
	}

	/**
	 * @return string In the language of the request
	 */
	public function getProductTitle() {
		return $this->data['product']['title'];
	}

	/**
	 * @return string e.g. en-GB
	 */
	public function getLanguage() {
		return $this->data['language'];
	}

	/**
	 * @return int The width asked for, in pixels
	 */
	public function getWidth() {
		return $this->data['size']['width'];
	}

	/**
	 * @return int The height asked for, in pixels
	 */
	public function getHeight() {
		return $this->data['size']['height'];
	}

	/**
	 * @return bool Whether staff are trying the renderer out in the back office
	 */
	public function isTest() {
		return $this->data['test'];
	}

	/**
	 * @return array[] Everything chosen, in the order of the questions: questionId, internalName, type, title, selection,
	 *                 answerId, sku, text
	 */
	public function getSelections() {
		return $this->data['selections'];
	}

	/**
	 * @param string $internalName A question's internal name
	 * @return array|null One entry of getSelections(), null when nothing is chosen
	 */
	protected function find($internalName) {
		foreach ($this->data['selections'] as $selection) {
			if ($selection['internalName'] !== '' && $selection['internalName'] === (string) $internalName) {
				return $selection;
			}
		}
		return null;
	}

	/**
	 * @param string $internalName A question's internal name
	 * @return string The chosen answer's id or the entered value, '' for nothing
	 */
	public function getSelection($internalName) {
		return $this->find($internalName)['selection'] ?? '';
	}

	/**
	 * @param string $internalName A question's internal name
	 * @return string The chosen answer's SKU, '' for none
	 */
	public function getSku($internalName) {
		return $this->find($internalName)['sku'] ?? '';
	}

	/**
	 * @param string $internalName A question's internal name
	 * @return string What a person reads: the answer's title, the entered value; '' for nothing
	 */
	public function getText($internalName) {
		return $this->find($internalName)['text'] ?? '';
	}

	/**
	 * @param string $internalName A question's internal name
	 * @param float|null $fallback
	 * @return float|null The entered number, or the chosen answer's SKU where that is a number; else $fallback
	 */
	public function getNumber($internalName, $fallback = null) {
		$selection = $this->find($internalName);
		if (!$selection) {
			return $fallback;
		}
		$value = str_replace(',', '.', $selection['answerId'] === null ? $selection['selection'] : $selection['sku']);
		return is_numeric($value) ? (float) $value : $fallback;
	}

	/**
	 * @return array What the store's own code added (event onConfigboxVisualizationRequest)
	 */
	public function getExtra() {
		return $this->data['extra'];
	}

	/**
	 * Adds data of the store's own under `extra`. It decides the picture like a selection does: other data, another
	 * picture - so never add a time or a customer.
	 *
	 * @param string $name
	 * @param mixed $value Anything json_encode() takes
	 */
	public function setExtra($name, $value) {
		$this->data['extra'][(string) $name] = $value;
	}

}
