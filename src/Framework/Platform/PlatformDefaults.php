<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Framework\Platform;

use Rovexo\CbxCore\Framework\Cache\CacheStore;
use Rovexo\CbxCore\Framework\Container;
use Rovexo\CbxCore\Framework\Platform\Legacy\LegacyAccountSecurity;
use Rovexo\CbxCore\Framework\Platform\Legacy\LegacyBackOfficeSignIn;
use Rovexo\CbxCore\Framework\Platform\Legacy\LegacyBackOfficeUsers;
use Rovexo\CbxCore\Framework\Platform\Legacy\LegacyCsrf;
use Rovexo\CbxCore\Framework\Platform\Legacy\LegacyDatabaseAccess;
use Rovexo\CbxCore\Framework\Platform\Legacy\LegacyDocument;
use Rovexo\CbxCore\Framework\Platform\Legacy\LegacyErrorHandling;
use Rovexo\CbxCore\Framework\Platform\Legacy\LegacyHostCommerce;
use Rovexo\CbxCore\Framework\Platform\Legacy\LegacyHostGroups;
use Rovexo\CbxCore\Framework\Platform\Legacy\LegacyHostOrders;
use Rovexo\CbxCore\Framework\Platform\Legacy\LegacyHostSettings;
use Rovexo\CbxCore\Framework\Platform\Legacy\LegacyHostTaxes;
use Rovexo\CbxCore\Framework\Platform\Legacy\LegacyHostUsers;
use Rovexo\CbxCore\Framework\Platform\Legacy\LegacyLanguages;
use Rovexo\CbxCore\Framework\Platform\Legacy\LegacyMailer;
use Rovexo\CbxCore\Framework\Platform\Legacy\LegacyMessages;
use Rovexo\CbxCore\Framework\Platform\Legacy\LegacyPaths;
use Rovexo\CbxCore\Framework\Platform\Legacy\LegacyResponseHead;
use Rovexo\CbxCore\Framework\Platform\Legacy\LegacySampleData;
use Rovexo\CbxCore\Framework\Platform\Legacy\LegacySearchIndex;
use Rovexo\CbxCore\Framework\Platform\Legacy\LegacyStaffRights;
use Rovexo\CbxCore\Framework\Platform\Legacy\LegacyStorefrontMenu;
use Rovexo\CbxCore\Framework\Platform\Legacy\LegacyTestPaths;
use Rovexo\CbxCore\Framework\Platform\Legacy\LegacyUrls;
use Rovexo\CbxCore\Framework\Platform\Legacy\OptionalCapability;

/**
 * Names the component's own implementation of each platform interface: the one that asks the platform
 * object from before the interfaces (`KenedoPlatform::p()`).
 *
 * They are defaults (`Container::bindDefault()`): a host that binds its own class, and a store with a
 * class of its own, come first. Nothing is asked of the platform when they are registered. Whether
 * the platform has an optional capability is asked when somebody first wants to know
 * (`Cbx::container()->has(HostOrders::class)`), and only where nobody bound a class of their own.
 */
class PlatformDefaults
{
    /** @var array<class-string, class-string> What every host has: interface => default implementation */
    public const ALWAYS = [
        Paths::class => LegacyPaths::class,
        Urls::class => LegacyUrls::class,
        HostUsers::class => LegacyHostUsers::class,
        BackOfficeUsers::class => LegacyBackOfficeUsers::class,
        StaffRights::class => LegacyStaffRights::class,
        Languages::class => LegacyLanguages::class,
        Document::class => LegacyDocument::class,
        Mailer::class => LegacyMailer::class,
        HostSettings::class => LegacyHostSettings::class,
        HostCommerce::class => LegacyHostCommerce::class,
        Csrf::class => LegacyCsrf::class,
        Messages::class => LegacyMessages::class,
        ResponseHead::class => LegacyResponseHead::class,
        DatabaseAccess::class => LegacyDatabaseAccess::class,
        ErrorHandling::class => LegacyErrorHandling::class,
    ];

    /** @var array<class-string, class-string<OptionalCapability>> What only some hosts have: interface => default implementation, which says whether the platform has it */
    public const OPTIONAL = [
        HostGroups::class => LegacyHostGroups::class,
        AccountSecurity::class => LegacyAccountSecurity::class,
        BackOfficeSignIn::class => LegacyBackOfficeSignIn::class,
        HostOrders::class => LegacyHostOrders::class,
        HostTaxes::class => LegacyHostTaxes::class,
        StorefrontMenu::class => LegacyStorefrontMenu::class,
        SearchIndex::class => LegacySearchIndex::class,
        SampleData::class => LegacySampleData::class,
        TestPaths::class => LegacyTestPaths::class,
    ];

    /**
     * What only some hosts have too, asked since hosts bring classes: the platform classes have no methods for it. There
     * is no default; without the host's own class the container says that there is none (`has()`).
     *
     * @var list<class-string>
     */
    public const NEWER = [
        HostPrices::class,
        AccountGroups::class,
        RecordPages::class,
        BackOfficeMenu::class,
        SetupQuestions::class,
        MenuPages::class,
        SearchProviders::class,
        HostAccountOrders::class,
        HostEvents::class,
        HostLog::class,
        CacheStore::class,
        SharedConnection::class,
        HostQueries::class,
    ];

    public static function register(Container $container): void
    {
        foreach (self::ALWAYS as $interface => $class) {
            $container->bindDefault($interface, $class);
        }

        foreach (self::OPTIONAL as $interface => $class) {
            $container->bindDefault(
                $interface,
                static fn (Container $container): ?string => $class::isSupportedBy($container->get(LegacyPlatform::class)) ? $class : null
            );
        }

        foreach (self::NEWER as $interface) {
            $container->bindDefault($interface, static fn (): ?string => null);
        }
    }
}
