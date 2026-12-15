<?php
defined('CB_VALID_ENTRY') or die();

/**
 * Who looks at a commerce representation - the input of ConfigboxApiRepresentation::filter().
 *
 * The STORE viewer is every REST token, every webhook and the back office: it sees the canonical
 * representation whole. A PARTY viewer is a customer (or an agent acting for one): it sees only what
 * it is part of, and only what it may see of that. There is no third kind - a back-office user's
 * narrower view (a regional sales manager's partners) is a question of which ROWS are listed, which
 * the back office already answers with ConfigboxCommerce2ManagerScope.
 */
class ConfigboxApiViewer {

	/** @var int 0 for the store */
	protected $partyId = 0;

	/** @var int[]|null */
	protected $visiblePartyIds = null;

	/**
	 * @return ConfigboxApiViewer
	 */
	public static function store() {
		return new self(0);
	}

	/**
	 * @param int $partyId The person the viewer is (or acts for)
	 * @return ConfigboxApiViewer
	 */
	public static function party($partyId) {
		if ((int) $partyId <= 0) {
			throw new InvalidArgumentException('A party viewer needs a party id.');
		}
		return new self((int) $partyId);
	}

	/**
	 * @param int $partyId
	 */
	protected function __construct($partyId) {
		$this->partyId = (int) $partyId;
	}

	/**
	 * @return bool
	 */
	public function isStore() {
		return $this->partyId === 0;
	}

	/**
	 * @return int 0 for the store
	 */
	public function getPartyId() {
		return $this->partyId;
	}

	/**
	 * The parties this viewer may see: itself, the colleagues of its company, and - for a sales
	 * partner's person - the customers it keeps.
	 *
	 * @return int[]
	 */
	public function getVisiblePartyIds() {

		if ($this->visiblePartyIds === null) {

			$ids = array($this->partyId);

			foreach (ConfigboxCommerce2Mandate::getColleagueIds($this->partyId) as $id) {
				$ids[] = (int) $id;
			}

			foreach (ConfigboxCommerce2Party::listCustomersForAgent($this->partyId) as $row) {
				$ids[] = (int) $row->id;
			}

			$this->visiblePartyIds = array_values(array_unique(array_map('intval', $ids)));
		}

		return $this->visiblePartyIds;

	}

}
