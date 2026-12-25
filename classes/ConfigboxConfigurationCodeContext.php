<?php
defined('CB_VALID_ENTRY') or die();

/**
 * What a configuration code generator gets to work with: the product and one configuration of it.
 *
 * From ConfigboxBomRowKindContext it has the lookups by a question's internal name: getProductId(), getSelection(),
 * getSku(), getNumber() (also of a calculation, `calc:12`) and hasPart().
 *
 * @see ConfigboxConfigurationCodeGenerator::generate()
 */
class ConfigboxConfigurationCodeContext extends ConfigboxBomRowKindContext {

	/** @var object The product's row */
	protected $product;

	/** @var int */
	protected $quantity;

	/** @var int */
	protected $cartPositionId;

	/** @var bool */
	protected $isExample;

	/**
	 * @param object $product The product's row
	 * @param string[] $selections question id => selection
	 * @param int $quantity
	 * @param int $cartPositionId 0 when there is no cart line (an example, a line of an existing quote or order)
	 * @param bool $isExample
	 */
	public function __construct($product, array $selections, $quantity = 1, $cartPositionId = 0, $isExample = false) {
		parent::__construct((int) $product->id, $selections);
		$this->product = $product;
		$this->quantity = max(1, (int) $quantity);
		$this->cartPositionId = (int) $cartPositionId;
		$this->isExample = (bool) $isExample;
	}

	/**
	 * @return object The product's row - every column, a store's own fields included
	 */
	public function getProduct() {
		return $this->product;
	}

	/**
	 * @return string '' when the product has none
	 */
	public function getProductSku() {
		return isset($this->product->sku) ? trim((string) $this->product->sku) : '';
	}

	/**
	 * @return int How many configured units the line is for
	 */
	public function getQuantity() {
		return $this->quantity;
	}

	/**
	 * @return int The cart line, 0 when there is none (an example, a line of an existing quote or order)
	 */
	public function getCartPositionId() {
		return $this->cartPositionId;
	}

	/**
	 * Whether this is the example on the product form: no number should be used up for it.
	 * @return bool
	 */
	public function isExample() {
		return $this->isExample;
	}

	/**
	 * @return string[] question id => selection (an answer's id, or what the customer entered)
	 */
	public function getSelections() {
		return $this->selections;
	}

	/**
	 * What was chosen, in the order of the questions on the product's pages; questions without a selection are left out.
	 *
	 * @return array[] questionId, internalName, title, selection, answerId (null for an entered value), sku ('' for
	 *                 none), text (what a person reads)
	 */
	public function getAnswers() {

		$names = array_flip(ConfigboxBomHelper::questionsByInternalName($this->productId));
		$answers = array();

		foreach (ConfigboxAssignmentsHelper::getProductQuestionIds($this->productId) as $questionId) {

			$selection = isset($this->selections[$questionId]) ? (string) $this->selections[$questionId] : '';

			if ($selection === '') {
				continue;
			}

			$question = ConfigboxQuestion::getQuestion($questionId);

			$answers[] = array(
				'questionId'   => (int) $questionId,
				'internalName' => isset($names[$questionId]) ? (string) $names[$questionId] : '',
				'title'        => (string) $question->title,
				'selection'    => $selection,
				'answerId'     => isset($question->answers[$selection]) ? (int) $selection : null,
				'sku'          => trim((string) $question->getSku($selection)),
				'text'         => (string) $question->getOutputValue($selection),
			);
		}

		return $answers;
	}

}
