<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Framework\Platform;

/**
 * What the owner of the shop is asked for because the host does not know it. For a host that leaves it out: the
 * languages are chosen in CBX, and the host knows the shop's address, also in work without a visitor.
 */
interface SetupQuestions
{
    /**
     * @return bool False where the host has the choice of the shop's languages (WordPress)
     */
    public function asksForLanguages(): bool;

    /**
     * @return bool Whether a job of the server does not know the shop's address, so that the setting "Shop address"
     *              has to say it (Joomla, whose console has none)
     */
    public function asksForShopAddress(): bool;
}
