<?php

declare(strict_types=1);

use Rovexo\CbxCore\Framework\Http\ResponseDelivery;
use Rovexo\CbxCore\Framework\Platform;
use Rovexo\CbxCore\Framework\Platform\HostRefused;

/**
 * The host for whoever starts CBX in Magento with initKenedo() and names none (LegacyHost::find()). The class is the module's.
 *
 * A module older than this component is refused before anything is started, so before setup:upgrade changes a table of CBX:
 * the files of the library copied by hand, or a composer update that stopped half-way. The composer packages say which versions
 * belong together; this is for what composer does not see.
 *
 * @throws HostRefused When Magento is older than 2.4.4, or the module Rovexo_Cbx is older than this CBX
 * @return \Rovexo\CbxCore\Framework\Platform\Host
 */

/**
 * What the module answers since this component no longer does: a module without one of them would get the
 * defaults of a plain website in their place. Grows with each part that moves to the module, in the same commit.
 */
$fromTheModule = [
    Platform\Paths::class, Platform\Languages::class, Platform\HostSettings::class, Platform\DatabaseAccess::class,
    Platform\Urls::class, Platform\ResponseHead::class, ResponseDelivery::class, Platform\AccountSecurity::class,
    Platform\BackOfficeUsers::class, Platform\StaffRights::class, Platform\HostUsers::class, Platform\BackOfficeSignIn::class,
    Platform\TestPaths::class, Platform\Csrf::class, Platform\SearchIndex::class, Platform\Messages::class,
    Platform\ErrorHandling::class, Platform\Mailer::class, Platform\HostTaxes::class,
    Platform\HostPrices::class, Platform\AccountGroups::class, Platform\BackOfficeMenu::class, Platform\SampleData::class,
    Platform\HostCommerce::class, Platform\Document::class, Platform\HostOrders::class,
];

$refuse = static function (string $what): never {
    throw new HostRefused(
        'CBX was not started: the Magento module Rovexo_Cbx (package rovexo/cbx-magento) is older than this CBX (package rovexo/cbx-lib): '
        . $what . '. CBX\'s data was not changed. Update both packages together (composer update rovexo/cbx-magento rovexo/cbx-lib), '
        . 'then run bin/magento setup:upgrade.'
    );
};

// Files copied by hand skip Composer's check of the module's composer.json (magento/framework >=103.0.4): the same check
// here, before anything is started, so before setup:upgrade changes a table. 103.0.4 is the framework of Magento 2.4.4.
$framework = class_exists(\Composer\InstalledVersions::class) && \Composer\InstalledVersions::isInstalled('magento/framework')
    ? (string) \Composer\InstalledVersions::getVersion('magento/framework')
    : '';

// A Magento from a git checkout has a branch's name there ("dev-2.4-develop"), which version_compare() takes for older than any
// number: only a number counts
if (preg_match('/^\d/', $framework) === 1 && version_compare($framework, '103.0.4', '<')) {
    throw new HostRefused(
        'CBX was not started: this Magento is too old for it (magento/framework ' . \Composer\InstalledVersions::getPrettyVersion('magento/framework') . '; CBX needs Magento 2.4.4 or later, '
        . 'magento/framework 103.0.4). CBX\'s data was not changed. Update Magento first, or replace the folders app/code/Rovexo/Cbx '
        . '(or vendor/rovexo/cbx-magento) and vendor/rovexo/cbx-lib with those of the previous CBX.'
    );
}

if (!class_exists(\Rovexo\Cbx\Host\MagentoHost::class)) {
    $refuse('it has no Host\MagentoHost');
}

$host = new \Rovexo\Cbx\Host\MagentoHost(dirname(__DIR__, 4));
$missing = array_diff($fromTheModule, array_keys($host->getServices()));

if ($missing !== []) {
    $refuse('it does not bring ' . implode(', ', array_map(static fn (string $contract): string => substr(strrchr($contract, '\\') ?: $contract, 1) ?: $contract, $missing)));
}

return $host;
