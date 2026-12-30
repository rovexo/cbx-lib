<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Framework\Mvc\Screens;

use Rovexo\CbxCore\Framework\Mvc\Controller;
use Rovexo\CbxCore\Store\BackOffice\ManagerScope\PageTaskFilter;

/**
 * The buttons of a list or a form, without those the signed-in person may not use: they lack the permission, or are a
 * regional sales manager whose screens leave it out. The controller refuses those tasks in any case.
 */
class PageButtons
{
    /** Leaving a form is always possible */
    protected const ALWAYS = ['', 'cancel'];

    public function __construct(protected PageTaskFilter $managerScope)
    {
    }

    /**
     * @param array<mixed> $buttons As `KenedoModel::getListingTasks()` and `getDetailsTasks()` give them
     * @return array<mixed>
     */
    public function filter(string $component, string $controllerName, array $buttons): array
    {
        $class = Controller::getControllerClass($component, $controllerName);

        if (Controller::controllerExists($class)) {
            $controller = Controller::getController($class);
            $buttons = \array_values(\array_filter($buttons, function (mixed $button) use ($controller): bool {
                $task = $this->getTask($button);

                return \in_array($task, self::ALWAYS, true) || $controller->mayRunTask($task);
            }));
        }

        return $this->managerScope->filter($controllerName, $buttons);
    }

    protected function getTask(mixed $button): string
    {
        $task = \is_array($button) ? ($button['task'] ?? '') : '';

        return \is_scalar($task) ? (string) $task : '';
    }
}
