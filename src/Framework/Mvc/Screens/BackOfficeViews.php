<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Framework\Mvc\Screens;

use Rovexo\CbxCore\Framework\Platform\Urls;

/**
 * Whether a view is one of the back office: everything that is shown there, and the back office's own views wherever
 * they are shown.
 */
class BackOfficeViews
{
    public function __construct(protected Urls $urls)
    {
    }

    public function has(string $viewName): bool
    {
        return $this->urls->isAdminArea() || \str_starts_with($viewName, 'admin');
    }
}
