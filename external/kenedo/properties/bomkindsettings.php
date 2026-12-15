<?php
defined('CB_VALID_ENTRY') or die();

/**
 * The settings blob of a materials row's custom kind - the one writer of `kind_settings`, built
 * from the `providersetting` rows with `settingsRegistry => 'bomkinds'` exactly as a part source's
 * blob is built from its adapter's rows.
 *
 * @see KenedoPropertyPartsourcesettings for the writing; only the registry differs
 * @see ConfigboxBomRowKind
 */
class KenedoPropertyBomkindsettings extends KenedoPropertyPartsourcesettings {

	protected function getRegistryName() {
		return 'bomkinds';
	}

}
