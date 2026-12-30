<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Access\Staff\Readiness;

use ConfigboxSetupMenu;
use Rovexo\CbxCore\Framework\Errors\ValidationException;
use Rovexo\CbxCore\Framework\Texts\Text as KText;

/**
 * The website's page Approvals in the menu: how somebody without the back office finds what waits for them.
 */
class ApprovalsPage
{
    protected const PAGE = 'approvals';

    protected ?bool $isFound = null;

    /**
     * Whether a menu leads there in every language; also where CBX cannot tell, because the website has no menu it knows.
     */
    public function isInMenu(): bool
    {
        return $this->isFound ??= !ConfigboxSetupMenu::isAvailable()
            || !\in_array(self::PAGE, \array_column(ConfigboxSetupMenu::getMissing(), 'key'), true);
    }

    /**
     * @throws ValidationException When the website did not take the menu item
     */
    public function addToMenu(): void
    {
        $result = ConfigboxSetupMenu::createMissing([self::PAGE]);
        $this->isFound = null;
        $failed = \is_array($result['failed'] ?? null) ? \array_filter($result['failed'], '\is_string') : [];

        if ($failed !== []) {
            throw new ValidationException(\sprintf(KText::_('SETUP_CHECK_MENU_FAILED', 'These menu items could not be created: %s'), \implode('; ', $failed)));
        }
    }
}
