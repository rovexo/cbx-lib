<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Framework\Mvc\Screens;

use KenedoPlatform;
use Rovexo\CbxCore\Framework\Http\Request;
use Rovexo\CbxCore\Framework\Mvc\View;
use Rovexo\CbxCore\Store\Views\AdminView;

/**
 * Shows a view, with the back office's frame (the view `admin`: menu and head) around a screen of the back office. A
 * request that asks for the view alone or in a bare document gets no frame.
 */
class BackOfficeFrame
{
    /**
     * @param View $view
     */
    public function show(object $view): void
    {
        $frame = $this->isWanted($view) ? View::getView('ConfigboxViewAdmin') : null;

        if (!$frame instanceof AdminView) {
            $view->display();

            return;
        }

        $frame->contentHtml = $view->getHtml();
        $frame->display();
    }

    /**
     * @param View $view One of a store may ask for the frame with a property `usesAdminFrame`
     */
    protected function isWanted(object $view): bool
    {
        if (\in_array(KenedoPlatform::p()->getOutputMode(), [Request::OUTPUT_ALONE, Request::OUTPUT_DOCUMENT], true)) {
            return false;
        }

        $name = (string) $view->view;

        return (\str_starts_with($name, 'admin') && $name !== 'admin')
            || (!empty($view->usesAdminFrame) && KenedoPlatform::p()->isAdminArea());
    }
}
