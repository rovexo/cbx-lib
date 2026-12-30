<?php
/**
 * Starts ConfigBox for whoever does not say which host this is: the platform class that was handed in
 * (KenedoPlatform::setPlatform()), or the one that fits what is loaded. May be called at any time and more than
 * once; a start that failed is tried again. Does nothing where a host has started ConfigBox with Cbx::boot().
 *
 * A host with a class of its own (Rovexo\CbxCore\Framework\Platform\Host) requires src/autoload.php and calls
 * \Rovexo\CbxCore\Cbx::boot() instead.
 *
 * @param string $component Not used any more
 */
function initKenedo($component = 'com_configbox') {

	// Most requests ask several times
	if (defined('KENEDO_INIT_DONE')) {
		return;
	}

	require_once(dirname(__DIR__, 3).'/src/autoload.php');

	\Rovexo\CbxCore\Cbx::boot(\Rovexo\CbxCore\Framework\Platform\LegacyHost::find());

}
