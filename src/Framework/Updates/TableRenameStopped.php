<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Framework\Updates;

use RuntimeException;

/**
 * The rename of the tables did not happen: a person has to look first (a table under both names with rows in
 * both), the tables stayed busy, or the server refused. The message says which and what to do. Nothing was
 * renamed when it is thrown.
 *
 * A view or a trigger of the store's that names a table is no reason for it: views are made again after the
 * rename, and what is left for a person is reported (`TableRenameResult::getProblems()`).
 *
 * Thrown out of the update script it stops all updates, like any failure of a script; the store goes on working
 * with the names it has.
 */
class TableRenameStopped extends RuntimeException
{
}
