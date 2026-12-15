<?php
defined('CB_VALID_ENTRY') or die();

/**
 * What a materials row yields, in a listing cell: the part number of a fixed part, "chosen by
 * Surface x Frame" for a grid, the pattern, the kit's name - and, for a cut row, the cut instead of
 * a bare quantity. A read-only, derived column: nothing is stored or posted through it.
 *
 * @see ConfigboxModelBomItems
 */
class KenedoPropertyBomrowwhat extends KenedoProperty {

	public function getStorageKind() {
		return 'layout';
	}

	public function getSelectsForGetRecord($selectAliasPrefix = '', $selectAliasOverride = '') {
		return array();
	}

	function getDataKeysForBaseTable($data) {
		return array();
	}

	function getDataFromRequest(&$data) {
	}

	function check($data) {
		return true;
	}

	function getBodyAdmin() {
		return '';
	}

	function getOutputValueFromRecordData($record) {

		$kind = isset($record->kind) ? (string) $record->kind : '';

		if ($kind === ConfigboxModelBomItems::KIND_CHOICE) {
			$axes = array();
			foreach (array('row_question_id', 'column_question_id') as $key) {
				if (!empty($record->{$key})) {
					$axes[] = ConfigboxBomHelper::questionName($record->{$key});
				}
			}
			return hsc(KText::sprintf('Chosen by %s', count($axes) ? implode(' x ', $axes) : KText::_('an answer')));
		}

		if ($kind === ConfigboxModelBomItems::KIND_PATTERN) {
			return hsc((string) $record->part_number_pattern);
		}

		if ($kind === ConfigboxModelBomItems::KIND_KIT) {
			return hsc(KText::sprintf('Kit %s', !empty($record->kit_name) ? $record->kit_name : intval($record->kit_id)));
		}

		if (ConfigboxBomRowKindRegistry::hasKind($kind)) {
			$settings = ConfigboxProviderSettings::readBlob(isset($record->kind_settings) ? (string) $record->kind_settings : '');
			return hsc(ConfigboxBomRowKindRegistry::getKind($kind)->describe($record, $settings));
		}

		return hsc(!empty($record->part_number) ? (string) $record->part_number : KText::_('No part'));

	}

}
