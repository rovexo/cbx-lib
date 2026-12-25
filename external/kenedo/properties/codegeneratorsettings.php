<?php
defined('CB_VALID_ENTRY') or die();

/**
 * The settings of a product's configuration code generator - the one writer of `configuration_code_settings`, built
 * from the `providersetting` rows with `settingsRegistry => 'codegenerators'` exactly as a part source's blob is built
 * from its adapter's rows.
 *
 * @see KenedoPropertyPartsourcesettings for the writing; only the registry differs
 * @see ConfigboxConfigurationCodeGenerator
 */
class KenedoPropertyCodegeneratorsettings extends KenedoPropertyPartsourcesettings {

	protected function getRegistryName() {
		return 'codegenerators';
	}

}
