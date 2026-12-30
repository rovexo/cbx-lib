<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Framework\Platform\Check;

use CbSettings;
use Closure;
use DateTimeZone;
use PDO;
use Rovexo\CbxCore\Access\Permissions;
use Rovexo\CbxCore\Framework\Cache\CacheStore;
use Rovexo\CbxCore\Framework\Container;
use Rovexo\CbxCore\Framework\Database\Database;
use Rovexo\CbxCore\Framework\Database\Shared\ConnectionNeeds;
use Rovexo\CbxCore\Framework\Database\Shared\PdoLink;
use Rovexo\CbxCore\Framework\Platform\AccountGroups;
use Rovexo\CbxCore\Framework\Platform\BackOfficeMenu;
use Rovexo\CbxCore\Framework\Platform\Contracts;
use Rovexo\CbxCore\Framework\Platform\Csrf;
use Rovexo\CbxCore\Framework\Platform\DatabaseAccess;
use Rovexo\CbxCore\Framework\Platform\Document;
use Rovexo\CbxCore\Framework\Platform\HostEvents;
use Rovexo\CbxCore\Framework\Platform\HostGroups;
use Rovexo\CbxCore\Framework\Platform\HostPrices;
use Rovexo\CbxCore\Framework\Platform\HostSettings;
use Rovexo\CbxCore\Framework\Platform\HostUsers;
use Rovexo\CbxCore\Framework\Platform\Languages;
use Rovexo\CbxCore\Framework\Platform\LegacyPlatform;
use Rovexo\CbxCore\Framework\Platform\MenuPages;
use Rovexo\CbxCore\Framework\Platform\OldPlatform;
use Rovexo\CbxCore\Framework\Platform\Paths;
use Rovexo\CbxCore\Framework\Platform\RecordPages;
use Rovexo\CbxCore\Framework\Platform\SharedConnection;
use Rovexo\CbxCore\Framework\Platform\StaffRights;
use Rovexo\CbxCore\Framework\Platform\Urls;
use Throwable;

/**
 * Whether a host keeps to the contracts: the same checks for every host, run in the unit tests against the
 * standalone host and inside a running site against the real one.
 *
 *     foreach (Cbx::get(ContractChecks::class)->run(Cbx::container()) as $result) { ... }
 *
 * Nothing is written but two entries in the host's own cache, gone at once; no account is made, nobody is signed in and nothing is sent, so they may run on a live site. What
 * a host does with an answer (Http\ResponseDelivery) can only be seen from outside and is not checked here.
 *
 * A host with rules of its own extends this class, or a store replaces it with
 * `CbxCustom\Framework\Platform\Check\ContractChecks`.
 */
class ContractChecks
{
    /** The namespace of the component's bridges to a platform class from before the contracts */
    protected const BRIDGES = 'Rovexo\\CbxCore\\Framework\\Platform\\Legacy\\';

    protected const NOBODY = 'cbx-check-nobody@example.invalid';

    /** @var list<CheckResult> */
    protected array $results = [];

    /**
     * @param bool $withDatabase Whether to connect to the database
     * @return list<CheckResult>
     */
    public function run(Container $container, bool $withDatabase = true): array
    {
        $this->results = [];

        foreach (Contracts::getAll() as $contract) {
            $this->checkIsThere($container, $contract);
        }

        $this->with($container, Paths::class, $this->checkPaths(...));
        $this->with($container, Urls::class, $this->checkUrls(...));
        $this->with($container, Languages::class, $this->checkLanguages(...));
        $this->with($container, HostSettings::class, $this->checkHostSettings(...));
        $this->with($container, Document::class, $this->checkDocument(...));
        $this->with($container, Csrf::class, $this->checkCsrf(...));
        $this->with($container, HostUsers::class, $this->checkHostUsers(...));
        $this->with($container, StaffRights::class, $this->checkStaffRights(...));
        $this->with($container, HostGroups::class, $this->checkHostGroups(...));
        $this->with($container, AccountGroups::class, $this->checkAccountGroups(...));
        $this->with($container, HostPrices::class, $this->checkHostPrices(...));
        $this->with($container, RecordPages::class, $this->checkRecordPages(...));
        $this->with($container, MenuPages::class, $this->checkMenuPages(...));
        $this->with($container, BackOfficeMenu::class, $this->checkBackOfficeMenu(...));
        $this->with($container, HostEvents::class, $this->checkHostEvents(...));
        $this->with($container, CacheStore::class, $this->checkCacheStore(...));

        if ($withDatabase) {
            $this->with($container, DatabaseAccess::class, $this->checkDatabaseAccess(...));
            $this->with($container, SharedConnection::class, fn (SharedConnection $connection) => $this->checkSharedConnection($connection, $container->get(ConnectionNeeds::class)));
            $this->with($container, Database::class, $this->checkDatabase(...));
            $this->with($container, Paths::class, $this->checkMinifiedFiles(...));
        } else {
            $this->skip('DatabaseAccess', 'CBX gets into the database', 'not asked for');
        }

        return $this->results;
    }

    /**
     * @param class-string $contract
     */
    protected function checkIsThere(Container $container, string $contract): void
    {
        $name = $this->nameOf($contract);

        try {
            if (!$container->has($contract)) {
                $this->skip($name, 'It can be made', 'this host does not have it');

                return;
            }

            $service = $container->get($contract);
            $this->expect($name, 'It can be made', true, $service::class);

            if ($this->asksOldPlatformThatIsNotThere($container, $service)) {
                $this->expect($name, 'It answers by itself', false, $service::class . ' extends a class of Platform\\Legacy, which is for hosts with a platform class from before the contracts');
            } elseif ($this->hasPlatformClass($container) && $this->isBridge($service)) {
                $this->skip($name, 'A class of this host answers it', 'answered through the platform class from before the contracts');
            }
        } catch (Throwable $failure) {
            $this->fail($name, 'It can be made', $failure);
        }
    }

    /**
     * Whether a class of the host is built on one of the component's bridges to an old platform class, on a host that
     * has no such class. (The bridge itself is the default of what the host leaves out, and says that it is not there.)
     */
    protected function asksOldPlatformThatIsNotThere(Container $container, object $service): bool
    {
        return !$this->hasPlatformClass($container) && $this->isBridge($service) && !\str_starts_with($service::class, self::BRIDGES);
    }

    /**
     * Whether the host still has a platform class of its own from before the contracts.
     */
    protected function hasPlatformClass(Container $container): bool
    {
        return $container->get(LegacyPlatform::class)->get()::class !== OldPlatform::class;
    }

    /**
     * Whether a service is one of the component's bridges to a platform class from before the contracts, or built on one.
     */
    protected function isBridge(object $service): bool
    {
        foreach ([$service::class, ...\class_parents($service)] as $class) {
            if (\str_starts_with($class, self::BRIDGES)) {
                return true;
            }
        }

        return false;
    }

    protected function checkPaths(Paths $paths): void
    {
        $this->expect('Paths', 'The component\'s folder is the one CBX runs from', \realpath($paths->getComponentDir()) === \realpath(\dirname(__DIR__, 4)), $paths->getComponentDir());

        $folders = [
            'getRootDirectory' => $paths->getRootDirectory(),
            'getDirAssets' => $paths->getDirAssets(),
            'getDirCache' => $paths->getDirCache(),
            'getDirCustomization' => $paths->getDirCustomization(),
            'getDirCustomizationSettings' => $paths->getDirCustomizationSettings(),
            'getDirCustomizationAssets' => $paths->getDirCustomizationAssets(),
            'getDirDataCustomer' => $paths->getDirDataCustomer(),
            'getDirDataStore' => $paths->getDirDataStore(),
            'getTmpPath' => $paths->getTmpPath(),
            'getLogPath' => $paths->getLogPath(),
        ];

        foreach ($folders as $method => $folder) {
            $this->expect('Paths', $method . '() is a full path without a slash at its end', $this->isFullPath($folder), $folder);
        }

        $this->expect('Paths', 'The folder of the scripts and styles is there', \is_dir($folders['getDirAssets']), $folders['getDirAssets']);

        foreach (['getDirCache', 'getTmpPath', 'getLogPath'] as $method) {
            $this->expect('Paths', $method . '() can be written to', $this->canBeWritten($folders[$method]), $folders[$method]);
        }

        $addresses = [
            'getUrlAssets' => $paths->getUrlAssets(),
            'getUrlBaseAssets' => $paths->getUrlBaseAssets(),
            'getUrlCustomization' => $paths->getUrlCustomization(),
            'getUrlCustomizationAssets' => $paths->getUrlCustomizationAssets(),
            'getUrlDataCustomer' => $paths->getUrlDataCustomer(),
            'getUrlDataStore' => $paths->getUrlDataStore(),
        ];

        foreach ($addresses as $method => $address) {
            $this->expect('Paths', $method . '() has no slash at its end', !\str_ends_with($address, '/'), $address);
        }
    }

    protected function checkUrls(Urls $urls): void
    {
        $base = $urls->getUrlBase();
        $link = 'index.php?option=com_configbox&view=cart&page_id=1';

        $this->expect('Urls', 'The site\'s address is absolute, without a slash at its end', $base === '' || (\preg_match('#^https?://[^/]#', $base) === 1 && !\str_ends_with($base, '/')), $base);
        $this->expect('Urls', 'A request is in the back office or on the website, not both', $urls->isAdminArea() !== $urls->isSiteArea());

        $plain = $urls->getRoute($link, false);
        $encoded = $urls->getRoute($link, true);
        $this->expect('Urls', 'getRoute() writes & as &amp; for HTML', \preg_match('/&(?!amp;|#)/', $encoded) !== 1, $encoded);
        $this->expect('Urls', 'getRoute() gives the same address for HTML and without', \html_entity_decode($encoded) === $plain, $encoded . ' and ' . $plain);

        $endpoint = $urls->getEndpointUrl('system', 'checkOfTheHost');
        $this->expect('Urls', 'The address of a task names the controller and the task', \str_contains($endpoint, 'system') && \str_contains($endpoint, 'checkOfTheHost'), $endpoint);
        // The back office's addresses go another way on some hosts, and routing or not is about the website's
        $this->expect('Urls', 'The address of a task is under /cbx-api/ only where the host routes that', $urls->routesEndpointAddresses() || !\str_contains($endpoint, '/cbx-api/'), $endpoint);
    }

    protected function checkLanguages(Languages $languages): void
    {
        $all = $languages->getLanguages();
        $tag = $languages->getLanguageTag();

        $this->expect('Languages', 'The site has a language', $all !== []);
        $this->expect('Languages', 'The request\'s language is one of the site\'s', isset($all[$tag]), $tag . ' of ' . \implode(', ', \array_keys($all)));

        foreach ($all as $key => $language) {
            $fields = \get_object_vars($language);
            $this->expect('Languages', 'A language has its tag as its key, a tag like de-DE, and a name', ($fields['tag'] ?? null) === $key && \preg_match('/^[a-z]{2,3}-[A-Za-z0-9]{2,}$/', $key) === 1 && !empty($fields['label']), $key);
        }
    }

    protected function checkHostSettings(HostSettings $settings): void
    {
        $zone = $settings->getSiteTimezoneName();

        $this->expect('HostSettings', 'The version of CBX is known', $settings->getApplicationVersion() !== '');
        $this->expect('HostSettings', 'The time zone is one PHP knows', \in_array($zone, DateTimeZone::listIdentifiers(DateTimeZone::ALL_WITH_BC), true), $zone);
        $this->expect('HostSettings', 'The page\'s settings can be read with get()', \method_exists($settings->getAppParameters(), 'get'));
        $this->expect('HostSettings', 'The secret is the same each time', $settings->getSecret() === $settings->getSecret());
    }

    protected function checkDocument(Document $document): void
    {
        $this->expect('Document', 'The colour scheme is light, dark or auto', \in_array($document->getAdminColorScheme(), ['light', 'dark', 'auto'], true), $document->getAdminColorScheme());

        $editor = $document->renderHtmlEditor('cbx_check', '<p>5 < 6</p></textarea>', '100%', '200px', 40, 10);
        $this->expect('Document', 'The editor has the field\'s name', \str_contains($editor, 'cbx_check'));
        $this->expect('Document', 'The editor\'s content cannot end the field', \substr_count($editor, '</textarea>') <= 1);

        $text = '<p>A text without anything for an extension.</p>';
        $this->expect('Document', 'A text comes back from the host\'s extensions', \str_contains($document->processContentModifiers($text), 'A text without anything for an extension.'));
    }

    protected function checkCsrf(Csrf $csrf): void
    {
        $this->expect('Csrf', 'A token has a name', $csrf->getCsrfTokenValue() === '' || $csrf->getCsrfTokenName() !== '');
    }

    protected function checkHostUsers(HostUsers $users): void
    {
        $this->expect('HostUsers', 'Who is signed in has an id, and nobody else has', $users->isLoggedIn() === ($users->getUserId() > 0), (string) $users->getUserId());
        $this->expect('HostUsers', 'An unknown name belongs to nobody', $users->getUserIdByUsername(self::NOBODY) === 0);
        $this->expect('HostUsers', 'A password does not match an empty one', !$users->passwordsMatch('cbx-check', ''));
    }

    protected function checkStaffRights(StaffRights $rights): void
    {
        $this->expect('StaffRights', 'Nobody is no full administrator', !$rights->isFullAdministrator(0));
        $this->expect('StaffRights', 'Nobody may open CBX', !$rights->mayOpenCbx(0));

        $permissions = [Permissions::CUSTOMERS_APPROVE, Permissions::ORDERS_APPROVE, Permissions::QUOTES_PRICE, Permissions::CUSTOMERS_PRIVACY];

        foreach (Permissions::SENSITIVE_AREAS as $area) {
            $permissions[] = $area . Permissions::SEPARATOR . Permissions::LEVEL_VIEW;
        }

        foreach ($permissions as $permission) {
            if ($rights->holds($permission, 0)) {
                $this->expect('StaffRights', 'Nobody holds no permission', false, $permission);

                return;
            }
        }

        $this->expect('StaffRights', 'Nobody holds no permission', true);
    }

    protected function checkHostGroups(HostGroups $groups): void
    {
        $this->checkGroupRecords('HostGroups', $groups->listPlatformGroups());
        $this->expect('HostGroups', 'Nobody is in no group', $groups->getPlatformGroupIdsOfUser(0) === []);
    }

    protected function checkAccountGroups(AccountGroups $groups): void
    {
        $this->checkGroupRecords('AccountGroups', $groups->getAccountGroups());
    }

    /**
     * @param array<array-key, object> $groups
     */
    protected function checkGroupRecords(string $contract, array $groups): void
    {
        foreach ($groups as $group) {
            $fields = \get_object_vars($group);
            $id = $fields['id'] ?? null;
            $title = $fields['title'] ?? null;

            if ((!\is_int($id) && !\is_string($id)) || !\is_string($title) || $title === '') {
                $this->expect($contract, 'A group has an id and a title', false, (string) \json_encode($fields));

                return;
            }
        }

        $this->expect($contract, 'A group has an id and a title', true);
    }

    protected function checkHostPrices(HostPrices $prices): void
    {
        foreach (['The base currency' => $prices->getBaseCurrency(), 'The current currency' => $prices->getCurrentCurrency()] as $what => $currency) {
            $fields = \get_object_vars($currency);
            $code = $fields['code'] ?? null;
            $rate = $fields['multiplicator'] ?? null;

            $this->expect('HostPrices', $what . ' has the id 1, a code and a rate', ($fields['id'] ?? null) == 1 && \is_string($code) && \preg_match('/^[A-Z]{3}$/', $code) === 1 && \is_numeric($rate) && $rate > 0, (string) \json_encode($fields));
        }
    }

    protected function checkRecordPages(RecordPages $pages): void
    {
        $this->expect('RecordPages', 'An address word has no spaces', !\str_contains($pages->toAddressWord('Oak desk'), ' '), $pages->toAddressWord('Oak desk'));
        $this->expect('RecordPages', 'A record can be shown in a text of the website', \str_contains($pages->getEmbedCode('product', 17), '17'), $pages->getEmbedCode('product', 17));
    }

    protected function checkMenuPages(MenuPages $pages): void
    {
        $this->expect('MenuPages', 'No item has the number 0', $pages->getLinkOf(0) === null);

        foreach ($pages->getItems() as $item) {
            $this->expect('MenuPages', 'An item\'s link is found by its number', $pages->getLinkOf($item['id']) === $item['link'], (string) \json_encode($item));

            return;
        }
    }

    protected function checkBackOfficeMenu(BackOfficeMenu $menu): void
    {
        $this->expect('BackOfficeMenu', 'The menu has a place CBX knows', \in_array($menu->getPlace(), [BackOfficeMenu::PLACE_COLUMN, BackOfficeMenu::PLACE_SIDEBAR, BackOfficeMenu::PLACE_HOST], true), $menu->getPlace());
    }

    protected function checkHostEvents(HostEvents $events): void
    {
        $this->expect('HostEvents', 'An event nobody listens to has no answer', $events->handleEvent('onCbxNobodyListensToThis', []) === null);
    }

    /**
     * Under a key of its own, which is gone afterwards.
     */
    protected function checkCacheStore(CacheStore $store): void
    {
        $parent = 'cbx-check-' . \bin2hex(\random_bytes(6));
        $text = "Tisch \u{1F4A1} \0 end";

        $this->expect('CacheStore', 'An entry can be kept', $store->write($parent . '.old.entry', $text) && $store->write($parent . '.new.entry@a1', $text));
        $this->expect('CacheStore', 'An entry comes back as it was, whatever its bytes', $store->read($parent . '.new.entry@a1') === $text && $store->has($parent . '.new.entry@a1'));
        $store->deleteAllBut($parent, 'new');
        $this->expect('CacheStore', 'A purge keeps the new generation', $store->read($parent . '.new.entry@a1') === $text);
        $store->delete($parent . '.old.entry');
        $locked = $store->lock($parent . '.new.entry@a1', 5);
        $this->expect('CacheStore', 'A lock with the key of an entry leaves the entry as it is', $locked && $store->read($parent . '.new.entry@a1') === $text);
        $store->unlock($parent . '.new.entry@a1');
        $this->expect('CacheStore', 'A released lock leaves the entry as it is', $store->read($parent . '.new.entry@a1') === $text);
        $store->delete($parent . '.new.entry@a1');
        $this->expect('CacheStore', 'What is deleted is not there', $store->read($parent . '.new.entry@a1') === null && !$store->has($parent . '.new.entry@a1'));

        $first = $store->lock($parent . '.lock', 5);
        $second = $store->lock($parent . '.lock', 5);
        $store->unlock($parent . '.lock');
        $third = $store->lock($parent . '.lock', 5);
        $store->unlock($parent . '.lock');
        $this->expect('CacheStore', 'A lock is given to one at a time', $first && !$second && $third);
    }

    protected function checkDatabaseAccess(DatabaseAccess $access): void
    {
        $data = $access->getDbConnectionData();

        // The details stay out of the result: it is printed
        $this->expect('DatabaseAccess', 'The host, the user and the database are named', $data->username !== '' && $data->database !== '' && ($data->hostname !== '' || $data->socket !== null));
    }

    /**
     * The minified files are made for a package. Without them a page stays without its scripts, and nothing says why.
     * (A stylesheet without a minified copy is taken as it is.)
     */
    protected function checkMinifiedFiles(Paths $paths): void
    {
        $what = 'The scripts that the setting use_minified_js asks for are there';

        if (!(bool) CbSettings::getInstance()->get('use_minified_js')) {
            $this->skip('Paths', $what, 'the setting is off');

            return;
        }

        $this->expect('Paths', $what, \is_file($paths->getDirAssets() . '/main.min.js'), 'main.min.js; a checkout has none: switch the setting off there');
    }

    /**
     * Begins and ends transactions of its own, in which it writes nothing.
     */
    protected function checkSharedConnection(SharedConnection $host, ConnectionNeeds $needs): void
    {
        $name = 'SharedConnection';
        $connection = $host->getConnection();
        $problems = $needs->look(($connection instanceof PDO) ? new PdoLink($connection) : $connection)['problems'];

        $this->expect($name, 'CBX can work on the connection as the application has set it', $problems === [], \implode(' ', $problems));

        if ($host->isInTransaction()) {
            $this->skip($name, 'Transactions', 'the application has one open');

            return;
        }

        /** @var list<string> $done */
        $done = [];
        $note = static function (string $what) use (&$done): callable {
            return static function () use ($what, &$done): void {
                $done[] = $what;
            };
        };

        $host->afterCommit($note('at once'));
        $this->expect($name, 'Without a transaction the work for after the commit is done at once', $done === ['at once']);

        $done = [];
        $host->begin();
        $host->afterCommit($note('outer'));
        $host->afterTransaction($note('end'));
        $host->begin();
        $host->afterCommit($note('inner'));
        $host->rollBack();
        $isStillOpen = $host->isInTransaction();
        $host->begin();
        $host->commit();
        $isNothingDone = $done === [];
        $host->commit();
        \sort($done);

        $this->expect($name, 'An inner level leaves the transaction open', $isStillOpen && !$host->isInTransaction());
        $this->expect($name, 'The commit of an inner level is not the end', $isNothingDone);
        $this->expect($name, 'The work of a level that was rolled back is dropped, the rest is done once', $done === ['end', 'outer'], \implode(', ', $done));

        $done = [];
        $host->begin();
        $host->afterCommit($note('commit'));
        $host->afterTransaction($note('end'));
        $host->rollBack();

        $this->expect($name, 'After a rollback only the work for the end is done', $done === ['end'], \implode(', ', $done));
    }

    protected function checkDatabase(Database $database): void
    {
        $this->expect('Database', 'CBX gets into the database', $database->getValue('SELECT 1') === '1');
    }

    /**
     * Runs the checks of one contract, where the host has it. What it throws is a failure of the contract.
     *
     * @template T of object
     * @param class-string<T> $contract
     * @param Closure(T): void $check
     */
    protected function with(Container $container, string $contract, Closure $check): void
    {
        try {
            if ($container->has($contract)) {
                $check($container->get($contract));
            }
        } catch (Throwable $failure) {
            $this->fail($this->nameOf($contract), 'It answers without an error', $failure);
        }
    }

    protected function expect(string $contract, string $what, bool $holds, string $detail = ''): void
    {
        $this->results[] = new CheckResult($contract, $what, $holds, $detail);
    }

    protected function skip(string $contract, string $what, string $why): void
    {
        $this->results[] = new CheckResult($contract, $what, null, $why);
    }

    protected function fail(string $contract, string $what, Throwable $failure): void
    {
        $this->results[] = new CheckResult($contract, $what, false, $failure::class . ': ' . $failure->getMessage());
    }

    /**
     * @param class-string $contract
     */
    protected function nameOf(string $contract): string
    {
        return \substr((string) \strrchr($contract, '\\'), 1);
    }

    protected function isFullPath(string $path): bool
    {
        return \preg_match('#^(/|[A-Za-z]:[/\\\\])#', $path) === 1 && !\str_ends_with($path, '/');
    }

    /**
     * Whether files can be made in a folder, or the folder itself can be.
     */
    protected function canBeWritten(string $folder): bool
    {
        while ($folder !== \dirname($folder) && !\file_exists($folder)) {
            $folder = \dirname($folder);
        }

        return \is_dir($folder) && \is_writable($folder);
    }
}
