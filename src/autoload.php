<?php

declare(strict_types=1);

/**
 * Makes the classes of CBX known to PHP, and nothing else: no host is looked for, no settings are read, nothing is
 * started. A host requires this file first, writes its own class against the contracts (Framework\Platform\Host)
 * and starts CBX with it:
 *
 *     require_once $componentDir . '/src/autoload.php';
 *     \Rovexo\CbxCore\Cbx::boot(new MyHost());
 *
 * Enough by itself for what only names things: the console commands and their help. The old class names
 * (KenedoPlatform, KRequest) are known too; most of them can do nothing before the start.
 *
 * May be required again and at any time.
 */

if (!defined('CB_VALID_ENTRY')) {
    define('CB_VALID_ENTRY', true);
}

if (!defined('DS')) {
    define('DS', DIRECTORY_SEPARATOR);
}

if (!defined('CBX_CLASSES_KNOWN')) {

    define('CBX_CLASSES_KNOWN', true);

    require_once(dirname(__DIR__).'/external/kenedo/classes/KenedoAutoload.php');
    spl_autoload_register('KenedoAutoload::loadClass');

    // The namespaced code (src/, Rovexo\CbxCore), along with the class names from before the namespaces
    // (compat/map.php). In front of the other loaders. A store's own classes (CbxCustom) are found once CBX has
    // started: before that nobody knows where the store's folder is.
    require_once(__DIR__.'/Framework/Autoloader.php');
    \Rovexo\CbxCore\Framework\Autoloader::register(__DIR__, dirname(__DIR__).'/compat/map.php');

    KenedoAutoload::registerClass('InterfaceKenedoPlatform', dirname(__DIR__).'/external/kenedo/interfaces/KenedoPlatform.php');
    KenedoAutoload::registerClass('KenedoPlatform', dirname(__DIR__).'/external/kenedo/classes/KenedoPlatform.php');
    KenedoAutoload::registerClass('KenedoDatabase', dirname(__DIR__).'/external/kenedo/classes/KenedoDatabase.php');
    KenedoAutoload::registerClass('KRequest', dirname(__DIR__).'/external/kenedo/classes/KRequest.php');
    KenedoAutoload::registerClass('KSession', dirname(__DIR__).'/external/kenedo/classes/KSession.php');
}
