<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Framework\Platform;

use Attribute;

/**
 * Says which method of the platform object from before the interfaces an interface method stands for:
 * `#[PlatformMethod('getDebug')]` on `HostSettings::isDebugOn()` reads "what `KenedoPlatform::p()->getDebug()`
 * answered".
 *
 * It is on every method of the platform interfaces, renamed or not, so that the old and the new name of a
 * call can be looked up from code, and a test can say which methods of `InterfaceKenedoPlatform` have no
 * interface yet.
 *
 * Not `#[LegacyName]`: that one ties a service method to an old STATIC method which still exists and
 * forwards (`compat/map.php`, the stand-in for a store's `system_overrides/` copy). A platform method is
 * called on an object, and nothing forwards from it.
 */
#[Attribute(Attribute::TARGET_METHOD | Attribute::IS_REPEATABLE)]
class PlatformMethod
{
    public function __construct(public readonly string $name)
    {
    }
}
