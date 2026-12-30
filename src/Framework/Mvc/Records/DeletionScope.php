<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Framework\Mvc\Records;

use Rovexo\CbxCore\Framework\Errors\SystemException;
use Rovexo\CbxCore\Framework\Mvc\ClassNames;

/**
 * The records a cascading delete is taking down right now.
 *
 * A record that something still points at must not be deleted: a page with questions, an answer that a rule names. In
 * a cascade the thing that points at it is on its way out itself. So a cascade says up front what it will remove, and
 * every `canDelete()` asks of what it finds in the way: is it in the plan too? Then it is no reason to stop. What is
 * outside the plan still is, which keeps a record that another product uses.
 *
 * Model names are taken in every spelling: `ConfigboxModelQuestions`, `adminquestions`, `questions`.
 */
class DeletionScope
{
    /** @var array<string, array<int, true>> Model name => the ids */
    protected array $ids = [];

    /**
     * Pair it with `end()` in a finally block: a scope left standing makes later deletes skip refusals they must
     * honour.
     *
     * @param array<string, iterable<int|string>> $idsByModel
     * @throws SystemException when there is one already: two that overlap would end each other's
     */
    public function begin(array $idsByModel): void
    {
        if ($this->ids !== []) {
            throw SystemException::logged('A deletion scope is already active. Nesting them is not supported - see ' . self::class . '.');
        }

        foreach ($idsByModel as $modelName => $ids) {
            $name = $this->getKey((string) $modelName);

            foreach ($ids as $id) {
                $this->ids[$name][(int) $id] = true;

                // Under the name with the old prefix as well, as the ids of a copy are kept
                if (!\str_starts_with($name, 'admin')) {
                    $this->ids['admin' . $name][(int) $id] = true;
                }
            }
        }
    }

    public function end(): void
    {
        $this->ids = [];
    }

    public function isActive(): bool
    {
        return $this->ids !== [];
    }

    /**
     * @return bool Whether the record goes in the cascade under way; never outside of one
     */
    public function has(string $modelName, int $id): bool
    {
        return $this->ids !== [] && $id !== 0 && isset($this->ids[$this->getKey($modelName)][$id]);
    }

    /**
     * @return string One lower-case key for whatever names a model
     */
    public function getKey(string $modelName): string
    {
        // A namespaced class says its name itself: the cut below would find the word in its namespace
        if (\str_contains($modelName, '\\')) {
            return ClassNames::slugOf($modelName, ClassNames::MODEL);
        }

        $position = \strpos($modelName, 'Model');

        return \strtolower($position === false ? $modelName : \substr($modelName, $position + 5));
    }
}
