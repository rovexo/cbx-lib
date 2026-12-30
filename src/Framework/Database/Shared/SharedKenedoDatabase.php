<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Framework\Database\Shared;

use KenedoDatabase;
use KLog;
use mysqli;
use PDO;
use Rovexo\CbxCore\Catalog\Cache\CacheAfterChanges;
use Rovexo\CbxCore\Cbx;
use Rovexo\CbxCore\Framework\Data\TableUse;
use Rovexo\CbxCore\Framework\Database\DatabaseException;
use Rovexo\CbxCore\Framework\Platform\DatabaseAccess;
use Rovexo\CbxCore\Framework\Platform\SharedConnection;
use Throwable;

/**
 * CBX's database class on the host's connection (SharedConnection). It opens none and closes none, and its transactions
 * are levels of the host's.
 */
class SharedKenedoDatabase extends KenedoDatabase
{
    protected const ASKS_FOR_THE_TIME = '~\b(?:NOW|CURDATE|CURTIME|SYSDATE|LOCALTIME|LOCALTIMESTAMP|CURRENT_TIMESTAMP|CURRENT_DATE|CURRENT_TIME|UNIX_TIMESTAMP|FROM_UNIXTIME)\b~i';

    /** Not the ones with TEMPORARY: they leave a transaction open */
    protected const CHANGES_A_TABLE = '~^\s*(?:CREATE|ALTER|DROP|RENAME|TRUNCATE)\s+(?!TEMPORARY\b)~i';

    /** The time zone of the application's session where it is not UTC, else '' */
    protected string $zone = '';

    /** While the host ends a level CBX has asked it to end */
    protected bool $isEnding = false;

    /** The host's connection $link was made of */
    protected mysqli|PDO|null $connection = null;

    /** Whether the end of the host's transaction that is open now will be told to transactionEnded() */
    protected bool $isFollowing = false;

    public function __construct(protected SharedConnection $host, protected DatabaseAccess $access, protected ConnectionNeeds $needs, protected TableUse $tables)
    {
        // Not the parent's: it connects. Nothing is asked of the host's connection before the first statement
        $this->prefix = $access->getDbConnectionData()->prefix;
    }

    public function __destruct()
    {
        // The connection stays open: it is the host's
        $this->forgetPreparedStatements();
    }

    /**
     * The host may have connected anew since the last statement.
     */
    protected function getLink(): mysqli|PdoLink
    {
        $connection = $this->host->getConnection();

        if ($connection !== $this->connection || !\is_object($this->link)) {
            return $this->takeOver($connection);
        }

        return $this->link;
    }

    /**
     * @throws DatabaseException When CBX cannot work on the connection as it is
     */
    protected function takeOver(mysqli|PDO $connection): mysqli|PdoLink
    {
        $this->forgetPreparedStatements();

        // A transaction does not survive its connection
        $this->transactionLost = $this->savepointIds !== [];
        $this->connection = null;
        $this->link = null;

        $link = ($connection instanceof PDO) ? new PdoLink($connection) : $connection;
        $found = $this->needs->look($link);

        if ($found['problems'] !== []) {
            throw new DatabaseException('CBX cannot work on the database connection of the application. ' . \implode(' ', $found['problems']));
        }

        $this->sessionSqlMode = $found['mode'];
        $this->zone = $found['zone'];
        $this->database = $found['database'];
        $this->connection = $connection;
        $this->link = $link;

        return $link;
    }

    /**
     * @return string
     */
    public function getSchemaName()
    {
        $this->getLink();

        return parent::getSchemaName();
    }

    /**
     * @return string
     */
    public function getSessionSqlMode()
    {
        $this->getLink();

        return parent::getSessionSqlMode();
    }

    /**
     * @return bool
     */
    public function isInHostTransaction()
    {
        return $this->host->isInTransaction();
    }

    /**
     * A statement that asks for the time gets it in UTC, as CBX stores every time, whatever the application's time zone.
     */
    public function query()
    {
        $this->followTransaction();
        $this->refuseChangeOfTables();
        $link = $this->getLink();

        if ($this->zone === '' || \preg_match(self::ASKS_FOR_THE_TIME, (string) $this->query) !== 1) {
            return parent::query();
        }

        $link->query("SET SESSION time_zone = '+00:00'");

        try {
            $result = parent::query();

            // Now: the next statement on the connection makes it forget them
            $this->lastStmtAffectedRows = (int) $this->getAffectedRows();
            $this->lastStmtInsertId = (int) $this->insertid();

            return $result;
        } finally {
            $link->query("SET SESSION time_zone = '" . $link->real_escape_string($this->zone) . "'");
        }
    }

    /**
     * @param callable $work
     * @return void
     */
    public function deferUntilCommit($work)
    {
        if (!$this->host->isInTransaction()) {
            $this->runAfterCommitItem($work);

            return;
        }

        // The host knows of levels CBX has not opened, so it does the waiting
        $this->host->afterCommit(function () use ($work): void {
            $this->runAfterCommitItem($work);
        });
    }

    /**
     * @param int|string $errorNum
     * @return void
     */
    protected function noteLostTransaction($errorNum)
    {
        // Also one that only the host has begun: what CBX sent next would be kept without the rest
        if ((int) $errorNum === 1213 && $this->host->isInTransaction()) {
            $this->transactionLost = true;
        }
    }

    protected function openLevel($savePointId)
    {
        $this->refuseAfterLostTransaction();
        $this->getLink();
        $this->askHost('START TRANSACTION', $this->host->begin(...));
        $this->followTransaction();
    }

    protected function keepLevel($savePointId)
    {
        $this->refuseAfterLostTransaction();

        $this->isEnding = true;

        try {
            $this->askHost('COMMIT', $this->host->commit(...));
        } catch (DatabaseException $refused) {
            throw $refused;
        } catch (Throwable $failure) {
            if ($this->host->isInTransaction()) {
                throw $failure;
            }

            // Committed, and then something the application does after a commit failed. What CBX wrote is kept, and
            // saying otherwise would make its callers undo the rest of their work
            KLog::log('Something the application does after a commit failed: ' . $failure->getMessage(), 'error');
        } finally {
            $this->isEnding = false;
        }
    }

    protected function takeBackLevel($savePointId, $isLost)
    {
        $this->isEnding = true;

        try {
            // Not open any more: the host has counted off all levels of a transaction that was gone
            if ($this->host->isInTransaction()) {
                $this->askHost('ROLLBACK', $this->host->rollBack(...));
            }
        } catch (Throwable $failure) {
            // 1305: there is no such savepoint. The transaction is gone, and there is nothing left to take back
            if (!$isLost && (int) $failure->getCode() !== 1305) {
                throw $failure;
            }

            $isLost = true;
        } finally {
            $this->isEnding = false;
        }

        $isOpen = $this->host->isInTransaction();

        // Lost for the levels of CBX that are still open around this one; and where the host has begun the transaction,
        // until the host has ended it
        $this->transactionLost = ($savePointId === '') ? ($isLost && $isOpen) : ($isLost || !$isOpen);
    }

    /**
     * Has the host do its part. A refusal of the database is logged and thrown as that of any statement.
     *
     * @param callable(): void $work
     */
    protected function askHost(string $sql, callable $work): void
    {
        try {
            $work();
        } catch (Throwable $failure) {
            $number = PdoLink::getNumberOf($failure);

            if ($number <= 0) {
                throw $failure;
            }

            $this->recordQueryFailure($sql, $number, $failure->getMessage());
            $this->noteLostTransaction($number);

            throw new DatabaseException('The database refused the statement: ' . $failure->getMessage() . ' (error ' . $number . ')', $sql, $number);
        }
    }

    protected function isOnHostConnection()
    {
        return true;
    }

    /**
     * @throws DatabaseException For a statement that would end the application's transaction and keep half of it
     */
    protected function refuseChangeOfTables(): void
    {
        if ($this->isFollowing && \preg_match(self::CHANGES_A_TABLE, (string) $this->query) === 1) {
            throw new DatabaseException('A statement that changes a table ends the transaction that is open on the connection of the application. It was not sent.', (string) $this->query);
        }
    }

    /**
     * The cache has to know that a transaction is open, and when it ends - also of one CBX has not begun: until then
     * others do not see what is written now.
     */
    protected function followTransaction(): void
    {
        if ($this->isFollowing || !$this->host->isInTransaction()) {
            return;
        }

        $this->isFollowing = true;
        $this->tables->transactionBegan();
        $this->host->afterTransaction($this->transactionEnded(...));
    }

    protected function transactionEnded(): void
    {
        $this->isFollowing = false;
        // With levels of CBX still open, nothing they write now would be taken back with them
        $this->transactionLost = \count($this->savepointIds) > ($this->isEnding ? 1 : 0);
        $this->tables->transactionEnded();

        try {
            if ($this->tables->mustBeToldAgain()) {
                Cbx::get(CacheAfterChanges::class)->purge();
            }
        } catch (Throwable $failure) {
            KLog::log('The cache could not be told of a transaction that has ended: ' . $failure->getMessage(), 'error');
        }
    }
}
