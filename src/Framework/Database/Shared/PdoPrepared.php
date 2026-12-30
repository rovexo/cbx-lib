<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Framework\Database\Shared;

use PDO;
use PDOStatement;

/**
 * A prepared statement on a PDO connection, with what CBX uses of mysqli_stmt.
 *
 * It is prepared when it runs first: only then the kinds of its values are known, and one that has numbers with decimals
 * is written differently.
 */
class PdoPrepared
{
    public int $errno = 0;

    public string $error = '';

    public int $affected_rows = 0;

    public int $insert_id = 0;

    protected ?PDOStatement $statement = null;

    /** The rows of the last run. They are read from the statement, so they are fetched before it runs again */
    protected ?PdoResult $result = null;

    protected string $kinds = '';

    /** @var list<bool|float|int|string|null> */
    protected array $values = [];

    public function __construct(protected PdoLink $link, protected string $sql)
    {
    }

    /**
     * @param string $kinds A letter for each value: i a whole number, d one with decimals, s everything else
     */
    public function bind_param(string $kinds, bool|float|int|string|null ...$values): bool
    {
        $this->kinds = $kinds;
        $this->values = \array_values($values);

        return true;
    }

    public function execute(): bool
    {
        $this->result?->fetchAll();
        $this->result = null;

        $answer = $this->run();

        $this->errno = $this->link->errno;
        $this->error = $this->link->error;
        $this->affected_rows = $this->link->affected_rows;
        $this->insert_id = $this->link->insert_id;
        $this->result = ($answer instanceof PdoResult) ? $answer : null;

        return $answer !== false;
    }

    /**
     * @return PdoResult|false false after a statement that has no rows to give
     */
    public function get_result(): PdoResult|false
    {
        return $this->result ?? false;
    }

    public function close(): bool
    {
        $this->result?->fetchAll();
        $this->result = null;
        $this->statement = null;

        return true;
    }

    protected function run(): PdoResult|bool
    {
        if ($this->statement === null) {
            $statement = $this->link->prepareNow(Statement::withDecimals($this->sql, $this->kinds));

            if ($statement === false) {
                return false;
            }

            $this->statement = $statement;
        }

        foreach ($this->values as $index => $value) {
            if ($value === null) {
                $this->statement->bindValue($index + 1, null, PDO::PARAM_NULL);
            } elseif (\is_int($value) || \is_bool($value)) {
                $this->statement->bindValue($index + 1, (int) $value, PDO::PARAM_INT);
            } else {
                // All digits a number with decimals has: (string) leaves some out
                $this->statement->bindValue($index + 1, \is_float($value) ? \var_export($value, true) : $value, PDO::PARAM_STR);
            }
        }

        return $this->link->execute($this->statement);
    }
}
