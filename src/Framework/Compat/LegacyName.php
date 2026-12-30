<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Framework\Compat;

use Attribute;

/**
 * Says what a class or a method was called before the namespaces.
 *
 * On a class: its old name, which stays usable as an alias (`#[LegacyName('ConfigboxVatIdAnswer')]`).
 * On a method of a service: the static method it replaced
 * (`#[LegacyName('ConfigboxCurrencyHelper::getFormatted')]`); the old static class is still
 * there and forwards to it.
 *
 * `build/compat-map.php` reads these into `compat/map.php`, which the autoloader, the stand-in
 * for a store's `system_overrides/` copy and the customization check all work from. It is the one
 * place where an old name is tied to a new one.
 */
#[Attribute(Attribute::TARGET_CLASS | Attribute::TARGET_METHOD | Attribute::IS_REPEATABLE)]
class LegacyName
{
    public function __construct(public readonly string $name)
    {
    }
}
