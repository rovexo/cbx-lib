<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Framework\Platform;

/**
 * Where the menu of CBX is in the back office. A host that leaves it out gets the menu in a column of its own beside
 * the content.
 */
interface BackOfficeMenu
{
    public const PLACE_COLUMN = 'column';

    /** In the host's sidebar, under the entry of CBX: a script of the page moves it there */
    public const PLACE_SIDEBAR = 'sidebar';

    /** The host's own menu has the entries, CBX prints none */
    public const PLACE_HOST = 'host';

    /**
     * @return string One of the constants
     */
    public function getPlace(): string;
}
