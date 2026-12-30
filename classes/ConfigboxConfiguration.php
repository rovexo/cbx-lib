<?php
defined('CB_VALID_ENTRY') or die();

class ConfigboxConfiguration {

	protected static $instances;

	protected $positionId;
	protected $productId;
	protected $selections = array();
	protected $simSelections = array();

	/**
	 *
	 * @param int|string|null $positionId NULL for the position the visitor works on
	 * @return ConfigboxConfiguration
	 */
	static function &getInstance($positionId = NULL) {

		if ($positionId === NULL) {
			$positionModel = KenedoModel::getModel('ConfigboxModelCartposition');
			$positionId = $positionModel->getId();
		}

		// No position yet is NULL, which PHP 8.5 refuses as an array key.
		$positionId = (int) $positionId;

		if (!isset(self::$instances[$positionId]) ) {
			self::$instances[$positionId] = new self($positionId);
		}

		return self::$instances[$positionId];

	}

	public function getPositionId() {
		return $this->positionId;
	}

	public function getProductId() {
		return $this->productId;
	}

	protected function __construct($positionId) {

		$this->positionId = intval($positionId);

		if ($this->selectionAreSetInSession()) {
			$selections = $this->loadSelectionsFromSession();
		}
		else {
			$selections = $this->loadSelectionsFromDb();
		}

		if (!$this->productId) {
			$db = KenedoPlatform::getDb();
			$query = "SELECT `prod_id` FROM `#__cbx_cart_positions` WHERE `id` = ".intval($positionId);
			$db->setQuery($query);
			$this->productId = $db->loadResult();
		}

		$questionIds = ConfigboxAssignmentsHelper::getProductQuestionIds($this->productId);

		// Populate the selection (but leave out questions that have been deleted meanwhile)
		$this->selections = array();
		foreach ($selections as $questionId=>$selection) {

			if (isset($questionIds[$questionId])) {
				$this->selections[$questionId] = $selection;
			}

		}

	}

	/**
	 * Stores all selections in the session
	 */
	public function storeSelectionsInSession() {
		$selections = $this->getSelections(false);
		KSession::set('selections_'.$this->getPositionId(), json_encode($selections));
	}

	/**
	 * Removes selections for a the current position in session data
	 */
	public function deleteSelectionsFromSession() {
		KSession::delete('selections_'.$this->getPositionId());
	}

	/**
	 * Deletes selections from any position in session data
	 */
	public function deleteSelectionsFromSessionAnyPosition() {

		$sessionData = KSession::$data;
		foreach ($sessionData as $key=>$value) {
			if (strpos($key, 'selections_') === 0) {
				KSession::delete($key);
			}
		}

	}

	/**
	 * Checks if selections were set (even if empty) in session.
	 * @return bool
	 */
	public function selectionAreSetInSession() {
		$data = KSession::get('selections_'.$this->getPositionId(), NULL);
		return ($data !== null);
	}

	/**
	 * @return string[]
	 */
	public function loadSelectionsFromSession() {
		$data = KSession::get('selections_'.$this->getPositionId(), '');
		if (!empty($data)) {
			return json_decode($data, true);
		}
		else {
			return array();
		}
	}

	/**
	 * Makes selections permanent by storing them in the DB
	 */
	public function storeSelectionsInDb() {

		$db = KenedoPlatform::getDb();

		// Remove any existing selections for that position id
		$query = "DELETE FROM `#__cbx_cart_position_configurations` WHERE `cart_position_id` = ".intval($this->getPositionId());
		$db->setQuery($query);
		$success = $db->query();

		if (!$success) {
			throw new Exception('An error occurred during storing selections.');
		}

		$selections = $this->getSelections(false);

		foreach ($selections as $questionId=>$selection) {
			// Collect all selection data
			$record = new stdClass();
			$record->cart_position_id = $this->getPositionId();
			$record->prod_id = $this->getProductId();
			$record->question_id = $questionId;
			$record->selection = $selection;

			// Insert a row
			$success = $db->insertObject('#__cbx_cart_position_configurations', $record);

			if (!$success) {
				throw new Exception('An error occurred during storing selections.');
			}

		}

		// Just for keeping things slim in session data
		$this->deleteSelectionsFromSession();

	}

	public function deleteSelectionsFromDb() {

		// Remove any existing selections for that position id
		$db = KenedoPlatform::getDb();
		$query = "DELETE FROM `#__cbx_cart_position_configurations` WHERE `cart_position_id` = ".intval($this->getPositionId());
		$db->setQuery($query);
		$success = $db->query();

		if (!$success) {
			throw new Exception('An error occurred during storing selections.');
		}

	}

	/**
	 * Discards the position's selections for good: tells every question its stored selection is
	 * going away with the position (ConfigboxQuestion::onSelectionDiscarded - the upload type deletes
	 * its file), then removes the selections from the session and the database.
	 *
	 * For removing a position - the cart's remove, the cleanup. A store is not a discard: storing
	 * runs deleteSelectionsFromDb() directly and never comes through here.
	 *
	 * The hooks run over BOTH places a selection can live - the session, where a configuration
	 * being worked on keeps its selections until they are made permanent, and the database rows -
	 * and not over $this->selections, which drops the selections of questions that left the product
	 * while a type still has to release what such a selection owns. Where the session and the rows
	 * name different values for one question (a file replaced since the rows were written), each
	 * value is released once. A question that no longer exists is skipped - nothing knows how to
	 * read its selection. A hook that throws is logged and skipped, so one bad selection does not
	 * keep the position alive.
	 *
	 * @see ConfigboxModelCartposition::removePosition()
	 * @see ConfigboxModelCleanup::deleteCarts()
	 */
	public function discardSelections() {

		$db = KenedoPlatform::getDb();
		$db->setQuery("SELECT `question_id`, `selection` FROM `#__cbx_cart_position_configurations` WHERE `cart_position_id` = ".intval($this->getPositionId()));
		$stored = array((array) $db->loadResultList('question_id', 'selection'));

		if ($this->selectionAreSetInSession()) {
			$stored[] = (array) $this->loadSelectionsFromSession();
		}

		$released = array();

		foreach ($stored as $selections) {

			foreach ($selections as $questionId => $selection) {

				if ($selection === null || $selection === '' || isset($released[$questionId.'|'.$selection])) {
					continue;
				}

				$released[$questionId.'|'.$selection] = true;

				try {
					ConfigboxQuestion::getQuestion($questionId)->onSelectionDiscarded($selection, $this->getPositionId());
				}
				catch (Exception $e) {
					KLog::log('Discarding the selection of question '.$questionId.' on position '.$this->getPositionId().' - the question type\'s hook failed, the selection is removed anyway: '.$e->getMessage(), 'error');
				}

			}

		}

		$this->deleteSelectionsFromSession();
		$this->deleteSelectionsFromDb();
		$this->selections = array();

	}

	/**
	 * @return string[]
	 */
	public function loadSelectionsFromDb() {
		$positionId = $this->getPositionId();
		$db = KenedoPlatform::getDb();
		$query = "	SELECT o.`question_id`, o.`selection`
					FROM `#__cbx_cart_position_configurations` AS o
					LEFT JOIN `#__cbx_questions` AS q ON q.id = o.question_id
					WHERE o.`cart_position_id` = ".intval($positionId)." AND ".ConfigboxDraftVisibility::sqlVisible('question', 'q');
		$db->setQuery($query);
		$data = $db->loadResultList('question_id', 'selection');
		return $data;
	}

	/**
	 * @param string[] $simSelections See setSimSelection
	 * @see ConfigboxConfiguration::setSimSelection
	 */
	public function addSimSelections($simSelections) {
		foreach ($simSelections as $questionId => $simSelection) {
			$this->setSimSelection($questionId, $simSelection);
		}
	}

	/**
	 * Let's you set a 'faked' selection (used for simulating a configuration during rule processing).
	 * All functions returning configuration data will have simulated selections merged over the real ones.
	 *
	 * @see ConfigboxConfiguration::unsetSimSelections(), ConfigboxConfiguration::unsetSimSelection()
	 * @throws Exception if $questionId is invalid (int higher than 0)
	 * @param int $questionId
	 * @param string $selection
	 */
	public function setSimSelection($questionId, $selection) {

		if ($questionId == 0) {
			throw new Exception('Tried to set a simSelection with no question ID. Value was '.var_export($questionId, true));
		}

		// Setting NULL (instead of unsetting the entry) is important here. We need to 'mask' a real selection with an unset one with this
		if ($selection === null) {
			$this->simSelections[$questionId] = NULL;
		}
		else {
			$this->simSelections[$questionId] = $selection;
		}

	}

	/**
	 * Tells if selection for $question currently is a sim selection
	 * @param int $questionId
	 * @return bool
	 */
	public function isSimSelection($questionId) {
		return (!empty($this->simSelections[$questionId]));
	}

	/**
	 * Tells if selection for $questionId currently has an actual selection (no matter if a simSelection covers it)
	 * @param int $questionId
	 * @return bool
	 */
	public function hasRealSelection($questionId) {
		return (!empty($this->selections[$questionId]));
	}

	/**
	 * @return string[]|null[]
	 */
	public function getSimSelections() {
		return $this->simSelections;
	}

	/**
	 * @param int $questionId
	 *
	 * @return string|null
	 */
	public function getSimSelection($questionId) {
		return (!empty($this->simSelections[$questionId])) ? $this->simSelections[$questionId] : NULL;
	}


	/**
	 * Remove any simulated selections
	 */
	public function unsetSimSelections() {
		$this->simSelections = array();
	}

	/**
	 * Removed any simulated selection for the given question ID
	 * @param int $questionId
	 */
	public function unsetSimSelection($questionId) {
		unset($this->simSelections[$questionId]);
	}

	/**
	 * @param int $questionId
	 * @param string $selection
	 *
	 * @throws Exception
	 */
	public function setSelection($questionId, $selection) {

		if (empty($questionId)) {
			throw new Exception(__METHOD__.' called with no question id');
		}

		$prevSelection = $this->getSelection($questionId);

		$question = ConfigboxQuestion::getQuestion($questionId);
		$question->onBeforeSetSelection($selection, $prevSelection, $this->positionId);

		if ($selection === null) {
			unset($this->selections[$questionId]);
		}
		else {
			// The type's canonical storage form (base: passthrough). Custom types with a
			// structured selection normalize here so the store, rules, calc terms and every
			// read-back see ONE serialization no matter how a client shaped the value.
			$this->selections[$questionId] = $question->getStorableValue($selection);
		}

		$question->onAfterSetSelection($selection, $prevSelection, $this->positionId);

		$this->storeSelectionsInSession();

		// A question that DRIVES the cart quantity (see ConfigboxQuestion::providesCartQuantity)
		// keeps the position row in step on every store — this is the one write path every
		// selection change funnels through, so syncing here covers the configurator, the runtime
		// API, the chat advisor and the cart's routed quantity edit alike.
		if ($this->positionId && $question->providesCartQuantity()) {

			$quantity = $question->getCartQuantity($this->getSelection($questionId));

			if ($quantity !== null && $quantity >= 1) {

				$positionModel = KenedoModel::getModel('ConfigboxModelCartposition');
				$position = $positionModel->getPosition($this->positionId);

				if ($position && intval($position->quantity) !== intval($quantity)) {
					$positionModel->updateQuantity($this->positionId, intval($quantity));
				}

			}

		}

	}


	/**
	 * Use this to get the current selections in a cart position
	 *
	 * - Got the simulated selections merged in
	 * - Expects the instance to be set to the desired cart position id (see getInstance).
	 *
	 * @see ConfigboxConfiguration::getInstance for setting the right cart position ID
	 * @param bool $includeSimSelections If simulated selections should be merged in
	 * @return string[] Array of selections, key is the question id, value is the selection
	 */
	public function getSelections($includeSimSelections = true) {

		$selections = $this->selections;

		if ($includeSimSelections == true) {
			foreach ($this->simSelections as $questionId => $simSelection) {
				if ($simSelection === NULL) {
					// Mind that this unsets it in the COPY of $this->selections
					unset($selections[$questionId]);
				}
				else {
					$selections[$questionId] = $simSelection;
				}
			}
		}

		return $selections;

	}

	/**
	 * @param int $questionId
	 * @return null|string $selection
	 */
	public function getSelection($questionId) {

		if (isset($this->simSelections[$questionId])) {
			return $this->simSelections[$questionId];
		}
		elseif (isset($this->selections[$questionId])) {
			return $this->selections[$questionId];
		}
		else {
			return null;
		}

	}

	/**
	 * Use this to get the question IDs that have a selection currencly (including simulated selections)
	 * Expects the instance to be set to the desired cart position id (see getInstance).
	 * @param bool $includeSimSelections If simulated selections should be merged in
	 * @return int[] Array of question IDs
	 */
	public function getQuestionIdsWithSelection($includeSimSelections = true) {

		$selections = $this->getSelections($includeSimSelections);
		if (is_array($selections)) {
			return array_keys($selections);
		}
		else {
			return array();
		}

	}

}