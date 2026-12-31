<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Customization\Check;

/**
 * Finds the tasks of a store's own back-office controllers of which nobody can tell whether they change something:
 * the first word of the name is neither one that changes (GuardedTasks) nor one that reads, and getTaskGuards()
 * does not name them.
 *
 * Such a task counts as reading: it answers a plain address, and `<area>:view` is enough for it. One that writes
 * (`autopopulate`) has to be named in getTaskGuards().
 */
class TasksWithoutGuard extends GuardedTasks
{
    /** First words that say a task only reads */
    protected const READING = [
        'can', 'check', 'compare', 'count', 'describe', 'display', 'download', 'edit', 'export', 'fetch', 'filter', 'find', 'get', 'has', 'index', 'is',
        'list', 'load', 'look', 'open', 'preview', 'print', 'query', 'read', 'render', 'search', 'show', 'stream', 'view',
    ];

    public function find(SourceIndex $custom, SourceIndex $component): array
    {
        return \array_values(\array_filter(parent::find($custom, $component), fn (array $found): bool => $this->isOfBackOffice($found['class'])));
    }

    protected function isHeldByItsName(string $task): bool
    {
        if (\str_starts_with($task, '_') || parent::isHeldByItsName($task)) {
            return false;
        }

        $name = (\str_starts_with($task, 'ajax') && \strlen($task) > 4) ? \lcfirst(\substr($task, 4)) : $task;

        return \preg_match('/^[a-z]+/', $name, $word) !== 1 || !\in_array($word[0], self::READING, true);
    }

    protected function isOfBackOffice(string $class): bool
    {
        return \preg_match('/Controller_?Admin\w+$/i', $class) === 1 || \preg_match('/\\\\Admin\\\\\w+Controller$/', $class) === 1;
    }
}
