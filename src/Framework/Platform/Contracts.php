<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Framework\Platform;

use Rovexo\CbxCore\Framework\Database\Database;
use Rovexo\CbxCore\Framework\Http\Cookies;
use Rovexo\CbxCore\Framework\Http\HtmlFilter;
use Rovexo\CbxCore\Framework\Http\Request;
use Rovexo\CbxCore\Framework\Http\ResponseDelivery;
use Rovexo\CbxCore\Framework\Session\Session;

/**
 * The list of what a host can bring (Host::getServices()), and its version.
 */
class Contracts
{
    /**
     * Goes up by one whenever a host that was written for the version before would not work any more: a method
     * more in a contract, another type, another required contract. A new optional contract changes nothing for
     * the hosts that are there, and leaves the number as it is.
     */
    public const VERSION = 1;

    /** @var list<class-string> Without these CBX cannot work. (A host with an old platform class gets by without them.) */
    public const REQUIRED = [
        Paths::class,
        Urls::class,
        Languages::class,
        HostSettings::class,
        DatabaseAccess::class,
        ResponseHead::class,
        ResponseDelivery::class,
    ];

    /**
     * What CBX has of its own and a host may replace: the connection to the database, the visitor's session, the
     * request, the filter for HTML that people type, the way cookies go out.
     *
     * @var list<class-string>
     */
    public const REPLACEABLE = [Database::class, Session::class, Request::class, HtmlFilter::class, Cookies::class];

    /**
     * @return list<class-string> Every contract, whether a host has to bring it or not
     */
    public static function getAll(): array
    {
        return [...\array_keys(PlatformDefaults::ALWAYS), ...\array_keys(PlatformDefaults::OPTIONAL), ...PlatformDefaults::NEWER, ResponseDelivery::class];
    }
}
