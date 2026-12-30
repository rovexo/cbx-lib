<?php

declare(strict_types=1);

/**
 * The host for whoever starts CBX in Joomla with initKenedo() and names none (LegacyHost::find()).
 *
 * @throws \Rovexo\CbxCore\Framework\Platform\HostRefused When the back office's part of CBX is not there
 * @return \Rovexo\CbxCore\Framework\Platform\Host
 */
defined('_JEXEC') or die();

$autoload = JPATH_ADMINISTRATOR . '/components/com_configbox/src/Host/autoload.php';

// Files copied by hand: this folder is new, the one of the back office is missing or of an older CBX
if (!is_file($autoload)) {
    throw new \Rovexo\CbxCore\Framework\Platform\HostRefused(
        'CBX was not started: its files in administrator/components/com_configbox are missing or belong to an older CBX. '
        . 'The database was not changed. Install the whole package. To go back to the previous CBX, first delete everything in components/com_configbox except the folder data, which holds your pictures, files and customization. Then copy the files of the previous CBX there.'
    );
}

require_once $autoload;

return new \Rovexo\CbxJoomla\JoomlaHost(dirname(__DIR__, 4));
