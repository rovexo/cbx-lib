<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Framework\Database;

use RuntimeException;

/**
 * A statement failed: the database refused it, or it never got there (a placeholder without a
 * value, an empty list for IN, no connection).
 *
 * getCode() is the database's error number - 1062 for a duplicate key, 1213 for a deadlock - and 0
 * for a statement that never reached the database. getMessage() says what went wrong in the
 * database's own words, which can quote a value (a duplicate key names the entry).
 *
 * It does not keep the exception of the database class it came from: that one's message holds the
 * values, and a log that prints the whole chain would print them.
 */
class DatabaseException extends RuntimeException
{
    /**
     * @param string $sql The statement as it was written: with `#__` and its placeholders, without the values
     * @param int $code The database's error number; 0 when the statement never reached it
     */
    public function __construct(string $message, protected string $sql = '', int $code = 0)
    {
        parent::__construct($message, $code);
    }

    /**
     * @return string The statement as it was written: with `#__` and its placeholders, without the values
     */
    public function getSql(): string
    {
        return $this->sql;
    }
}
