<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Framework\Spreadsheet;

/**
 * A file that cannot be read as a table. The message is for the log; `getReason()` says which case
 * it is, for the text shown to the person who uploaded it.
 */
class SpreadsheetException extends \RuntimeException
{
    public const UNREADABLE = 'unreadable';
    public const UNKNOWN_FORMAT = 'unknown_format';
    public const OLD_EXCEL = 'old_excel';
    public const PROTECTED = 'protected';
    public const TOO_LARGE = 'too_large';

    public function __construct(string $message, protected string $reason = self::UNREADABLE)
    {
        parent::__construct($message);
    }

    public function getReason(): string
    {
        return $this->reason;
    }
}
