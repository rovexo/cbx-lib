<?php

declare(strict_types=1);

/**
 * The host for whoever starts CBX in WordPress with initKenedo() and names none (LegacyHost::find()) - an older plugin
 * file, such as the one PHP still holds for a moment while new files are copied over the plugin by hand. Its start()
 * refuses a WordPress that is too old before anything touches the database.
 *
 * @return \Rovexo\CbxCore\Framework\Platform\Host
 */
defined('ABSPATH') or die();

$autoload = dirname(__DIR__, 4) . '/src/autoload.php';

// The plugin's files are still being copied: no host to start with, and nothing starts
if (!is_file($autoload) || !is_file(dirname(__DIR__, 4) . '/src/Host/WordPressHost.php')) {
	throw new \Rovexo\CbxCore\Framework\Platform\HostRefused('CBX was not started: the files of the plugin in wp-content/plugins/configbox are incomplete or belong to an older CBX. The database was not changed. Copy all files of the package, then open the website again. To go back to the previous CBX instead, delete the folder wp-content/plugins/configbox on the server (by FTP or the file manager of your hosting), then copy the folder configbox of the previous CBX there. Do not use "Delete" on the Plugins page: it removes all of CBX\'s data. Your customization (wp-content/plugins/configbox-customization) and your pictures and files (wp-content/uploads/cb-store-data, cb-customer-data) are outside that folder and stay.');
}

require_once $autoload;

return new \Rovexo\CbxWordpress\WordPressHost();
