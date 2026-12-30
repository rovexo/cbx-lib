<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Framework\Platform;

/**
 * A statement CBX has sent to the database, as HostQueries hears of it. New facts about one become new properties here.
 */
class SentQuery
{
    /**
     * @param string $sql As it was sent. Statements without placeholders have their values in the text, customers' data
     *                    among them
     * @param list<bool|float|int|string|null> $values One for each ? in the statement
     * @param float $startedAt As microtime(true) gives it
     * @param bool $isOnHostConnection Whether it went over the application's connection (SharedConnection)
     * @param int|null $errorNumber The database's number when it refused the statement, null when it ran
     * @param string $errorMessage The database's text when it refused the statement
     */
    public function __construct(
        public readonly string $sql,
        public readonly array $values,
        public readonly float $startedAt,
        public readonly float $milliseconds,
        public readonly bool $isOnHostConnection = false,
        public readonly ?int $errorNumber = null,
        public readonly string $errorMessage = ''
    ) {
    }

    public function hasFailed(): bool
    {
        return $this->errorNumber !== null;
    }
}
