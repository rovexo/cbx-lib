<?php
defined('CB_VALID_ENTRY') or die();

/**
 * Strips from a Kenedo record what an API caller must not see.
 *
 * WHAT THIS NO LONGER DOES
 * -----------------------
 * It used to reshape translatable fields on the way out: the flat `<field>_<languageKey>` keys were
 * dropped and the plain key replaced with a nested map, `title: {"en_GB": "…", "de_DE": "…"}`. That
 * is gone. A read now returns exactly what KenedoModel::getRecord() carries - the plain `title`
 * holding the requested language, alongside `title_en_GB` and `title_de_DE`.
 *
 * The map was a defensible idea and it cost more than it was worth. It meant the wire shape and the
 * in-process shape were different objects, so every artifact describing a record had to declare
 * WHICH one it meant, and three separate rounds of development went wrong on exactly that: the
 * hyphen-to-underscore key conversion, a read schema that had been describing the model record
 * rather than the response for as long as it had existed, and a schema description still naming
 * `getRecord()` as its producer while declaring a shape `getRecord()` does not return. One shape
 * cannot drift from itself.
 *
 * The trade the map was making, for the record: it fixed the fact that `title` shadows
 * `title_en_GB` and means "whichever language was asked for", and it gave a field list that does not
 * grow when a store adds a language. Both are real, and both are now handled where they belong -
 * the `language` parameter says which language `title` holds, and the committed JSON schema states
 * the per-language keys by PATTERN rather than naming an install's tags.
 *
 * WHAT IT STILL DOES
 * ------------------
 * Withholds `apiSensitive` fields. They stay writable and stay on the server-side record; no read
 * returns them, which is what `writeOnly` says in the schema.
 *
 * @see ConfigboxApiResponse  the envelope these records travel in
 */
class ConfigboxApiRecord {

	/**
	 * One Kenedo record as an API caller may see it - the same keys, minus the withheld ones.
	 *
	 * @param KenedoModel $model  The model the record came from — it knows which fields are sensitive.
	 * @param object|null $record As returned by KenedoModel::getRecord().
	 * @return array|null Null in, null out, so a "not found" stays distinguishable from an empty record.
	 */
	public static function project($model, $record) {

		if ($record === null) {
			return null;
		}

		$sensitive = self::getSensitiveFieldNames($model);

		$projected = array();

		foreach (get_object_vars($record) as $key => $value) {

			// A sensitive field (apiSensitive in the definition) never leaves through the API - it
			// stays writable and stays on the server-side record, but no read returns it. The read
			// schema says the same thing as `writeOnly`.
			if (isset($sensitive[$key])) {
				continue;
			}

			$projected[$key] = $value;
		}

		return $projected;
	}

	/**
	 * Projects a list of records.
	 *
	 * @param KenedoModel $model
	 * @param array       $records
	 * @return array
	 */
	public static function projectMany($model, $records) {

		$projected = array();

		foreach ((array) $records as $record) {
			$projected[] = self::project($model, $record);
		}

		return $projected;
	}

	/**
	 * The field names of a model's sensitive properties (apiSensitive), as a name => true map.
	 *
	 * Shared with the LIST path deliberately: a secret that getOne() withholds must not slip out
	 * through a listing column.
	 *
	 * @param KenedoModel $model
	 * @return array<string, bool>
	 */
	public static function getSensitiveFieldNames($model) {

		$names = array();

		foreach ($model->getProperties() as $name => $property) {
			// A layout-kind property is a form row, not a field of the record: a provider's or
			// adapter's setting rows put their form value on the record for the admin form
			// (appendDataForGetRecord), and that value is a presence flag for a secret. None of it
			// is in the record's published shape, so none of it leaves through the API - the
			// artifacts say those keys are "written by sibling keys", and reads stay consistent.
			if ($property->isApiSensitive() || $property->getStorageKind() === 'layout') {
				$names[$name] = true;
			}
		}

		return $names;
	}

}
