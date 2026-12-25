<?php
defined('CB_VALID_ENTRY') or die();

/**
 * The settings of a visualization renderer - the one writer of `visualization_settings` (of a product and of the
 * Settings), built from the `providersetting` rows with `settingsRegistry => 'visualization'` like a part source's blob.
 *
 * @see KenedoPropertyPartsourcesettings for the writing; only the registry differs
 * @see ConfigboxVisualizationRenderer
 */
class KenedoPropertyVisualizationsettings extends KenedoPropertyPartsourcesettings {

	protected function getRegistryName() {
		return 'visualization';
	}

}
