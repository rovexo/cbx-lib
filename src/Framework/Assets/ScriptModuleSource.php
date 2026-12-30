<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Framework\Assets;

/**
 * An assets folder and the URL it is served at: the component's or the store's.
 */
class ScriptModuleSource
{
    /**
     * @param string $dir The folder on disk, without a slash at the end
     * @param string $url Its URL, without a slash at the end
     */
    public function __construct(public readonly string $dir, public readonly string $url)
    {
    }
}
