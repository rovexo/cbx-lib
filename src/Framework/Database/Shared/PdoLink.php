<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Framework\Database\Shared;

use Closure;
use PDO;
use PDOStatement;
use Throwable;

/**
 * A PDO connection to MySQL or MariaDB that answers as PHP's mysqli does: the same method and property names (hence the
 * underscores), the same values of the same kinds, a refused statement as `false` with its error number. KenedoDatabase
 * works with either.
 *
 * The connection belongs to the host. Its settings are changed for one statement and put back.
 */
class PdoLink
{
    /** The database's number for the last failure, 0 after a statement that ran */
    public int $errno = 0;

    public string $error = '';

    public int $affected_rows = 0;

    public int $insert_id = 0;

    public string $server_info = '';

    public function __construct(protected PDO $pdo)
    {
        $version = $pdo->getAttribute(PDO::ATTR_SERVER_VERSION);
        $this->server_info = \is_string($version) ? $version : '';
    }

    /**
     * A statement without placeholders. The values come as the texts the server prints, as with mysqli.
     */
    public function query(string $sql): PdoResult|bool
    {
        if (Statement::isMoreThanOne($sql)) {
            // mysqli takes one statement at a time, and PDO would run them all
            $this->errno = 1064;
            $this->error = 'More than one statement in one call';

            return false;
        }

        // Emulated: sent as one text, without preparing it. Only then does the server print the numbers
        return $this->attempt(function () use ($sql): PdoResult|bool {
            $statement = $this->pdo->query($sql);

            return ($statement === false) ? false : $this->takeResult($statement, true);
        }, true);
    }

    /**
     * A statement with a ? for each value. It is sent when it runs first.
     */
    public function prepare(string $sql): PdoPrepared
    {
        return new PdoPrepared($this, $sql);
    }

    /**
     * For PdoPrepared.
     */
    public function prepareNow(string $sql): PDOStatement|false
    {
        $statement = $this->attempt(fn (): PDOStatement|false => $this->pdo->prepare($sql), false);

        return ($statement instanceof PDOStatement) ? $statement : false;
    }

    /**
     * For PdoPrepared.
     */
    public function execute(PDOStatement $statement): PdoResult|bool
    {
        return $this->attempt(fn (): PdoResult|bool => $statement->execute() ? $this->takeResult($statement, false) : false, false);
    }

    /**
     * What mysqli gives: the text between the quotes.
     */
    public function real_escape_string(string $text): string
    {
        return \substr((string) $this->pdo->quote($text), 1, -1);
    }

    /**
     * Does something with the connection set as CBX needs it, whatever the host has set.
     *
     * @template T
     * @param bool $asText Whether numbers come as text, as from a statement without placeholders
     * @param Closure(): T $work
     * @return T
     */
    public function withSettings(bool $asText, Closure $work): mixed
    {
        $before = [];

        try {
            foreach ($this->getSettings($asText) as $attribute => $value) {
                $is = $this->readSetting($attribute);

                // A number on one version of PHP, a boolean on another
                if (!\is_scalar($is) || (int) $is !== $value) {
                    $before[$attribute] = $is;
                    $this->pdo->setAttribute($attribute, $value);
                }
            }

            return $work();
        } finally {
            foreach (\array_reverse($before, true) as $attribute => $value) {
                $this->pdo->setAttribute($attribute, $value);
            }
        }
    }

    /**
     * The database's own number for a failure. PDO's exceptions have the letters of the SQL standard as their code.
     */
    public static function getNumberOf(Throwable $failure): int
    {
        if ($failure instanceof \PDOException && \is_array($failure->errorInfo ?? null) && \is_numeric($failure->errorInfo[1] ?? null)) {
            return (int) $failure->errorInfo[1];
        }

        return ($failure instanceof \PDOException) ? 0 : (int) $failure->getCode();
    }

    /**
     * @template T
     * @param Closure(): T $work
     * @return T|false
     */
    protected function attempt(Closure $work, bool $asText): mixed
    {
        $this->errno = 0;
        $this->error = '';

        try {
            return $this->withSettings($asText, $work);
        } catch (\PDOException $failure) {
            // -1: PDO itself refused it, and the database has no number for that
            $this->errno = self::getNumberOf($failure) ?: -1;
            $this->error = \is_string($failure->errorInfo[2] ?? null) ? $failure->errorInfo[2] : $failure->getMessage();
            $this->affected_rows = -1;

            return false;
        }
    }

    /**
     * Reads the counts now: the host may send a statement of its own next.
     */
    protected function takeResult(PDOStatement $statement, bool $asText): PdoResult|bool
    {
        $this->affected_rows = $statement->rowCount();
        $this->insert_id = (int) $this->pdo->lastInsertId();

        return ($statement->columnCount() === 0) ? true : new PdoResult($this, $statement, $asText);
    }

    /**
     * @return array<int, int>
     */
    protected function getSettings(bool $asText): array
    {
        return [
            // First: the others are read with it
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_EMULATE_PREPARES => (int) $asText,
            PDO::ATTR_STRINGIFY_FETCHES => (int) $asText,
            PDO::ATTR_CASE => PDO::CASE_NATURAL,
            PDO::ATTR_ORACLE_NULLS => PDO::NULL_NATURAL,
            self::getBufferSetting() => 1,
        ];
    }

    protected function readSetting(int $attribute): mixed
    {
        try {
            return $this->pdo->getAttribute($attribute);
        } catch (\PDOException) {
            // Cannot be read on this version of PHP: what a connection has when nobody sets it
            return false;
        }
    }

    protected static function getBufferSetting(): int
    {
        // Its name since PHP 8.4; the old one is on its way out
        $name = \class_exists(\Pdo\Mysql::class, false) ? 'Pdo\Mysql::ATTR_USE_BUFFERED_QUERY' : 'PDO::MYSQL_ATTR_USE_BUFFERED_QUERY';
        $setting = \constant($name);

        return \is_int($setting) ? $setting : 0;
    }
}
