<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Customization\Check;

/**
 * Finds the tasks of a store's own controllers that the request guard holds to a POST with the session's form
 * token for no other reason than the first word of their name (`sendQuote`, `importPrices`, `updateDeal`).
 *
 * A form or a script of the component's kind never notices. A webhook, a link or a scheduler that opens an
 * address gets 405 or 403, and nothing in the store says so. Which of them calls a task is not in the source, so
 * the finding is a note with the list of tasks: one look for the person who knows.
 *
 * Left out: a task the controller declares in getTaskGuards(), a task the component's class it extends has too
 * (its forms and scripts are the component's), and a controller with its own getRequestGuard().
 *
 * @phpstan-import-type ClassInfo from SourceParser
 */
class GuardedTasks
{
    /** Where the component's controller, and with it the list of verbs, is or was */
    protected const CONTROLLER_FILES = ['/src/Framework/Mvc/Controller.php', '/external/kenedo/classes/KenedoController.php'];

    /**
     * @param list<string> $verbs The first words that say a task changes something (readVerbs())
     */
    public function __construct(protected array $verbs)
    {
    }

    /**
     * @return list<string> The component's own list, Controller::STATE_CHANGING_VERBS; empty for a component without the guard
     */
    public static function readVerbs(string $componentDir): array
    {
        foreach (self::CONTROLLER_FILES as $file) {
            $source = is_file($componentDir . $file) ? (string) file_get_contents($componentDir . $file) : '';

            if (preg_match('/const\s+STATE_CHANGING_VERBS\s*=\s*(?:array\s*\(|\[)([^)\]]*)/', $source, $list) === 1
                && preg_match_all('/\'([a-z]+)\'/', $list[1], $verbs) > 0
            ) {
                return $verbs[1];
            }
        }

        return [];
    }

    /**
     * @return list<array{class: string, file: string, line: int, tasks: list<string>}> Per controller: the line of its first such task
     */
    public function find(SourceIndex $custom, SourceIndex $component): array
    {
        $found = [];

        if ($this->verbs === []) {
            return [];
        }

        foreach ($custom->getClasses() as $class) {
            $ancestor = $custom->findAncestorIn($class['name'], $component, [$component]);

            if ($ancestor === null || !str_contains($ancestor, 'Controller')
                || $custom->findMethod($class['name'], 'getRequestGuard') !== null
            ) {
                continue;
            }

            $declared = $this->getDeclaredTasks($class, $custom);
            $tasks = [];

            foreach ($class['methods'] as $method) {
                if ($method['visibility'] === 'public' && !$method['static']
                    && $this->isHeldByItsName($method['name'])
                    && !isset($declared[$method['name']])
                    && $component->findMethod($ancestor, $method['name']) === null
                ) {
                    $tasks[$method['name']] = $method['line'];
                }
            }

            if ($tasks !== []) {
                $found[] = ['class' => $class['name'], 'file' => $class['file'], 'line' => min($tasks), 'tasks' => array_keys($tasks)];
            }
        }

        return $found;
    }

    /**
     * As Controller::taskNameChangesState() decides: the first word, and `ajaxDelete` counts as `delete`
     */
    protected function isHeldByItsName(string $task): bool
    {
        $name = (str_starts_with($task, 'ajax') && \strlen($task) > 4) ? lcfirst(substr($task, 4)) : $task;

        return preg_match('/^[a-z]+/', $name, $word) === 1 && \in_array($word[0], $this->verbs, true);
    }

    /**
     * @param ClassInfo $class
     * @return array<string, true> The tasks named in getTaskGuards(), the class's own or that of a parent in the folder
     */
    protected function getDeclaredTasks(array $class, SourceIndex $custom): array
    {
        $declared = [];

        for ($depth = 0; $depth < 10; $depth++) {
            $source = (string) @file_get_contents($class['file']);

            if (preg_match('/function\s+getTaskGuards\s*\((.*?)(?:\bfunction\b|\z)/s', $source, $body) === 1
                && preg_match_all('/[\'"](\w+)[\'"]\s*=>/', $body[1], $names) > 0
            ) {
                $declared += array_fill_keys($names[1], true);
            }

            $parent = ($class['parent'] === null) ? null : $custom->get($class['parent']);

            if ($parent === null) {
                break;
            }

            $class = $parent;
        }

        return $declared;
    }
}
