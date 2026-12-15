<?php
defined('CB_VALID_ENTRY') or die();

/**
 * ConfigboxCommerceHelper — shared helpers for the Commerce 2 models.
 *
 * Small static builders for the property-definition fragments that repeat across the quote/order document
 * models and the line/config models (pseudo-joins to parties/addresses, money columns, invisible timestamp
 * props). Keeping them here — rather than as protected methods on one model — lets both document models and
 * the line models reuse them without a fragile cross-class dependency, and keeps each model concrete
 * (the framework has no abstract-model support). See docs/cb4-specs/com_configbox_commerce2_spec.md §8.
 */
class ConfigboxCommerceHelper {

	/**
	 * A display-only pseudo-join to a party. Used for duplicate-target FKs (author + customer on a document),
	 * where a stock `join` would collide on the parent-model SQL alias (join.php:230).
	 */
	public static function partyJoin($name, $labelKey, $required = 1, $positionList = 0, $positionForm = 0, $apiTitle = '', $apiDescription = '') {
		$def = array(
			'name' => $name, 'label' => KText::_($labelKey),
			'type' => 'join', 'isPseudoJoin' => true,
			'propNameKey' => 'id', 'propNameDisplay' => 'display_name',
			'defaultlabel' => KText::_('COMMERCE2_SELECT_PARTY'),
			'modelClass' => 'ConfigboxModelParty', 'modelMethod' => 'getRecords',
			'required' => $required,
			'positionForm' => $positionForm,
			'apiTitle' => $apiTitle,
			'apiDescription' => $apiDescription,
		);
		if ($positionList) {
			$def['positionList'] = $positionList;
			// A pseudo join selects no display column, so a list would show the party's ID.
			// (Named methods rather than a closure: property definitions are cached and exported.)
			$def['listValue'] = array('ConfigboxCommerceHelper', $name == 'author_party_id' ? 'getAuthorListValue' : 'getCustomerListValue');
		}
		return $def;
	}

	/** @param object $record A document record  @return string Who raised it */
	public static function getAuthorListValue($record) {
		return self::getPartyName($record->author_party_id ?? 0);
	}

	/** @param object $record A document record  @return string Who it is for */
	public static function getCustomerListValue($record) {
		return self::getPartyName($record->customer_party_id ?? 0);
	}

	/**
	 * @var string[] Party names by party ID, as far as a list asked for them
	 * @see ConfigboxCommerceHelper::getPartyName()
	 */
	protected static $partyNames = array();

	/**
	 * A party's name for a list cell. Looked up once per party and request - a list page names a
	 * few dozen parties, and they repeat.
	 *
	 * @param int $partyId
	 * @return string The display name, the e-mail address if there is none, or the "None" cell text
	 */
	public static function getPartyName($partyId) {

		$partyId = intval($partyId);

		if ($partyId == 0) {
			return KText::_('LIST_CELL_NONE');
		}

		if (!array_key_exists($partyId, self::$partyNames)) {

			$db = KenedoPlatform::getDb();
			$db->setPreparedQuery("SELECT `display_name`, `email` FROM `#__cbx_party` WHERE `id` = :id", array('id' => $partyId));
			$party = $db->loadObject();

			self::$partyNames[$partyId] = $party ? (trim((string)$party->display_name) !== '' ? $party->display_name : (string)$party->email) : '';

		}

		return self::$partyNames[$partyId] !== '' ? self::$partyNames[$partyId] : '#'.$partyId;

	}

	/** A display-only pseudo-join to an address (billing/shipping duplicate targets on a document). */
	public static function addressJoin($name, $labelKey, $positionForm = 0, $apiTitle = '', $apiDescription = '') {
		return array(
			'name' => $name, 'label' => KText::_($labelKey),
			'type' => 'join', 'isPseudoJoin' => true,
			'propNameKey' => 'id', 'propNameDisplay' => 'label',
			'defaultlabel' => KText::_('COMMERCE2_SELECT_ADDRESS'),
			'modelClass' => 'ConfigboxModelAddress', 'modelMethod' => 'getRecords',
			'required' => 0,
			// The address FKs are ON DELETE SET NULL, so the column cannot be NOT NULL - and a
			// document may legitimately have no address yet while it is being drafted.
			'nullable' => true,
			'positionForm' => $positionForm,
			'apiTitle' => $apiTitle,
			'apiDescription' => $apiDescription,
		);
	}

	/** A money (DECIMAL) column — the `number` property type in its `money` variant. */
	public static function money($name, $labelKey, $positionList = 0, $positionForm = 0, $apiTitle = '', $apiDescription = '') {
		$def = array(
			'name' => $name, 'label' => KText::_($labelKey),
			'type' => 'number', 'numberType' => 'money', 'default' => 0,
			'required' => 0, 'positionForm' => $positionForm,
			'apiTitle' => $apiTitle,
			'apiDescription' => $apiDescription,
		);
		if ($positionList) {
			$def['positionList'] = $positionList;
			$def['canSortBy'] = true;
			$def['listCellWidth'] = '120px';
		}
		return $def;
	}

	/** A plain, non-form column that must still persist (bookkeeping / programmatic value). */
	public static function hidden($name, $positionForm = 900000) {
		return array(
			'name' => $name, 'type' => 'string', 'default' => null,
			'required' => 0, 'invisible' => true, 'positionForm' => $positionForm,
		);
	}

	/** A non-form integer foreign key that must still persist (bookkeeping / programmatic value). */
	public static function hiddenId($name, $positionForm = 900000, $label = '', $tooltip = '') {

		// A LABEL EVEN THOUGH THE FIELD IS INVISIBLE. `invisible` keeps it off the admin form; it does
		// NOT keep it out of the API, where this id is a real, writable field. Without a label the
		// generated schemas described it with nothing at all, which is how a documented API ends up
		// with holes in exactly the places a reader most needs prose. Callers that pass none get a
		// readable fallback derived from the name rather than an empty string.
		if ($label === '') {
			$label = ucfirst(str_replace('_', ' ', preg_replace('/_id$/', '', $name)));
		}

		if ($tooltip === '') {
			$tooltip = 'Internal reference, set programmatically rather than through a form.';
		}

		return array(
			'name' => $name, 'type' => 'number', 'numberType' => 'integer', 'signed' => false,
			'dataType' => 'int unsigned', 'default' => null, 'nullable' => true,
			'required' => 0, 'invisible' => true, 'positionForm' => $positionForm,
			'label' => $label, 'tooltip' => $tooltip,
		);
	}

	/** The two invisible timestamp properties every table carries. Merge into a propDefs array. */
	public static function timestamps() {
		return array(
			'created_at' => array('name' => 'created_at', 'type' => 'datetime', 'default' => null, 'required' => 0, 'nullable' => true, 'invisible' => true, 'positionForm' => 900000,
				'label' => KText::_('COMMERCE2_LABEL_CREATED_AT', 'Created'),
				'tooltip' => KText::_('COMMERCE2_TOOLTIP_CREATED_AT', 'When this record was first written. Set once, on insert, and maintained automatically - never send it.')),
			'updated_at' => array('name' => 'updated_at', 'type' => 'datetime', 'default' => null, 'required' => 0, 'nullable' => true, 'invisible' => true, 'positionForm' => 900100,
				'label' => KText::_('COMMERCE2_LABEL_UPDATED_AT', 'Last changed'),
				'tooltip' => KText::_('COMMERCE2_TOOLTIP_UPDATED_AT', 'When this record was last written. Maintained automatically - never send it.')),
		);
	}

	/**
	 * Stamp created_at (on insert) + updated_at onto a data object during prepareForStorage(). Mutates in place.
	 * @param object $data
	 */
	public static function stampTimestamps($data) {
		$now = KenedoTimeHelper::getFormattedOnly('now', 'datetime');
		if (empty($data->id) && empty($data->created_at)) {
			$data->created_at = $now;
		}
		$data->updated_at = $now;
	}

}
