<?php
defined('CB_VALID_ENTRY') or die();

use Rovexo\CbxCore\Cbx;
use Rovexo\CbxCore\Framework\Runtime;

class KenedoDatabase {

	protected $db;

	protected $queryCount = 0;

	protected $failedQueryCount = 0;
	protected $failedQueryLog = array();

	/**
	 * TRUE from the moment the server took the transaction away by itself until the outermost level here has
	 * rolled back. A deadlock (error 1213) ends with the server rolling back the WHOLE transaction of one
	 * side, not the statement and not a savepoint. The levels of startTransaction() are still open in this
	 * object then, and with autocommit on every statement sent afterwards would be kept at once, without
	 * the rest of the transaction - and the outermost commitTransaction() would run the work queued for
	 * after the commit for rows that are gone. So nothing is sent while this is TRUE (query() throws, with
	 * the code 1213): code that caught the deadlock at an inner level and went on fails at its next
	 * statement, and the failure reaches the level that opened the transaction, whose rollback ends it.
	 * @var bool
	 * @see refuseAfterLostTransaction()
	 */
	protected $transactionLost = false;

	protected $queryList = array();

	/**
	 * @var mysqli|\Rovexo\CbxCore\Framework\Database\Shared\PdoLink|false|NULL The connection. A PdoLink where the host has
	 * handed over a PDO connection of its own: it has the methods and properties of mysqli that are used here. Ask
	 * getLink() for it.
	 */
	protected $link;

	/**
	 * @var string The SQL mode connect() set for this connection ('' before a connection is made)
	 * @see KenedoDatabase::getSessionSqlMode()
	 */
	protected $sessionSqlMode = '';
	protected $start = 0;
	protected $limit = NULL;

	protected $query;
	protected $result;

	/**
	 * @var array|NULL Bound parameters for the current query. Non-NULL switches query() to a
	 * prepared statement - see setPreparedQuery(). NULL means the classic string query path.
	 */
	protected $queryParams;

	/**
	 * @var int|NULL Affected rows of the last prepared statement. Captured from the statement
	 * before it closes, because the connection-level counter does not reliably cover prepared
	 * statements. NULL whenever the last query was a classic one.
	 */
	protected $lastStmtAffectedRows;

	/**
	 * @var int|NULL Insert id of the last prepared statement, same reasoning as $lastStmtAffectedRows.
	 */
	protected $lastStmtInsertId;

	/**
	 * @var array<string, mysqli_stmt|\Rovexo\CbxCore\Framework\Database\Shared\PdoPrepared> The prepared statements of this connection that are kept to be run again, by their SQL and the
	 * kinds of their values - the one used last at the end. See executePrepared().
	 */
	protected $preparedStatements = array();

	/**
	 * @var int How many prepared statements are kept at most; the one used longest ago is closed for a new one
	 */
	protected $preparedStatementsLimit = 64;

	/**
	 * @var \Rovexo\CbxCore\Framework\Data\TableUse|NULL Told every statement that runs, see query()
	 */
	protected static $tableUse;

	/**
	 * @var \Rovexo\CbxCore\Framework\Database\TableNames|NULL Puts the table names of every statement into the
	 * generation of names the database has (configbox_... or cbx_...), see nameTablesAsTheDatabaseDoes()
	 */
	protected static $tableNames;

	/**
	 * @var \Rovexo\CbxCore\Framework\Database\QueryReports|NULL See tellHost()
	 */
	protected static $hostQueries;

	/**
	 * @var float|NULL When the statement under way was sent
	 */
	protected $sentAt;

	/**
	 * @var string The last prepared statement as it was sent, with ? for each value
	 */
	protected $sentQuery = '';

	/**
	 * @var array The values of $sentQuery, in its order
	 */
	protected $sentValues = array();

	/**
	 * @var bool FALSE while a statement is to reach the server with the table names it was written with
	 * @see withTableNamesAsWritten()
	 */
	protected $translateTableNames = true;

	protected $hostname;
	protected $username;
	protected $password;
	protected $database;
	protected $prefix;
	protected $port;
	protected $socket;

	public function __construct() {

		$this->createDatabaseLink();
		return $this;

	}

	function __destruct() {
		$this->forgetPreparedStatements();
		if (is_a($this->link , 'mysqli') || is_resource($this->link)) {
			mysqli_close($this->link);
		}
	}

	/**
	 * Closes the prepared statements kept for this connection. Call it before the connection is closed or
	 * replaced (a platform's changeConnection()): a statement belongs to the connection it was prepared on.
	 */
	public function forgetPreparedStatements() {

		foreach ($this->preparedStatements as $stmt) {
			try {
				$stmt->close();
			}
			catch (Throwable $e) {
				// The connection is gone already - so is the statement
			}
		}

		$this->preparedStatements = array();

	}

	/**
	 * The SQL mode of ConfigBox's own connection for a database server: the default modes of MySQL 8.0, written
	 * out so that the component behaves the same on every host.
	 *
	 * On MariaDB without ONLY_FULL_GROUP_BY. MySQL (since 5.7.5) accepts a column that is not grouped when it
	 * depends on the grouped ones (`SELECT p.id, p.published ... GROUP BY p.id`, id being the key); MariaDB's
	 * mode of the same name knows no such dependence and refuses that statement with error 1055. With the mode
	 * on, statements of the component and of stores that are right on MySQL fail on MariaDB only.
	 *
	 * @param string $serverInfo What the server says about itself (mysqli's server_info, or VERSION())
	 * @return string The modes, separated by commas
	 */
	public function getSqlModeFor($serverInfo) {

		$modes = array('ONLY_FULL_GROUP_BY', 'STRICT_TRANS_TABLES', 'NO_ZERO_IN_DATE', 'NO_ZERO_DATE', 'ERROR_FOR_DIVISION_BY_ZERO', 'NO_ENGINE_SUBSTITUTION');

		if (stripos((string) $serverInfo, 'mariadb') !== false) {
			$modes = array_values(array_diff($modes, array('ONLY_FULL_GROUP_BY')));
		}

		return implode(',', $modes);

	}

	/**
	 * The SQL mode this connection runs in outside update scripts, as connect() set it. The update scripts run
	 * with an empty mode and put this one back (Rovexo\CbxCore\Framework\Updates\Updates).
	 *
	 * @return string The modes, separated by commas
	 */
	public function getSessionSqlMode() {

		// '' only where a subclass made its link without setting the mode: then the modes for an unknown server
		return ($this->sessionSqlMode !== '') ? $this->sessionSqlMode : $this->getSqlModeFor('');

	}

	/**
	 * @return mysqli|\Rovexo\CbxCore\Framework\Database\Shared\PdoLink The connection
	 * @throws Exception when there is none
	 */
	protected function getLink() {

		if (!$this->link) {
			throw new Exception('There is no connection to the database.');
		}

		return $this->link;

	}

	protected function createDatabaseLink() {

		$connectionData = KenedoPlatform::p()->getDbConnectionData();

		$this->hostname = $connectionData->hostname;
		$this->port     = $connectionData->port;
		$this->socket   = $connectionData->socket;
		$this->username = $connectionData->username;
		$this->password = $connectionData->password;
		$this->database = $connectionData->database;
		$this->prefix 	= $connectionData->prefix;

		$tls = $connectionData->tls ?? NULL;

		// Hosts from before the contracts give a plain object, without the encryption
		$this->link = ($connectionData instanceof \Rovexo\CbxCore\Framework\Platform\DatabaseCredentials && $tls !== NULL)
			? \Rovexo\CbxCore\Cbx::get(\Rovexo\CbxCore\Framework\Database\EncryptedLink::class)->open($connectionData, $tls)
			: mysqli_connect( $this->hostname, $this->username, $this->password, $this->database, $this->port, $this->socket );

		if ($this->link == false) {
			$internalLogMessage = 'Could not establish a connection to the database. Connection error message is "'.mysqli_connect_error().'".';
			KLog::log($internalLogMessage,'db_error');
			KLog::log($internalLogMessage,'error', 'Could not establish a connection to the database. Check the configbox error log file for more information.');
			return false;
		}


		$isolationVar = NULL;
		$result = $this->link->query("SHOW VARIABLES LIKE 'tx_isolation'");
		if ($result && $result->num_rows > 0) {
			$isolationVar = 'tx_isolation';
		}
		else {
			$result = $this->link->query("SHOW VARIABLES LIKE 'transaction_isolation'");
			if ($result && $result->num_rows > 0) {
				$isolationVar = 'transaction_isolation';
			}
		}

		// The MySQL 8.0 server default modes, set EXPLICITLY so ConfigBox behaves the same on every
		// host regardless of how the server's global is tuned. This used to be sql_mode = '' - lax
		// mode everywhere - which quietly converted real write errors into silent implicit defaults:
		// an INSERT omitting a NOT NULL column stored '' with a warning instead of refusing. Strict
		// mode is the standard since MySQL 5.7, every write path is expected to satisfy it, and the
		// platform-filtered-property fill in KenedoModel::store() covers the one case that could not.
		//
		// time_zone '+00:00': every time ConfigBox stores is UTC, so NOW(), CURDATE() and UNIX_TIMESTAMP(col)
		// must be UTC too. The session default is the server's zone (SYSTEM - CET on the dev boxes), which made
		// every NOW() write and every "DATE_SUB(NOW(), ...)" window an hour off against the UTC columns. An
		// offset, not 'UTC': named zones need MySQL's zone tables, which many servers never load. This is
		// ConfigBox's own connection, so the host's queries keep their zone.
		//
		// The modes are those of getSqlModeFor(): on MariaDB without ONLY_FULL_GROUP_BY, see there.
		$this->sessionSqlMode = $this->getSqlModeFor($this->link->server_info);
		$this->link->query("SET SESSION $isolationVar = 'REPEATABLE-READ', sql_mode = '".$this->sessionSqlMode."', group_concat_max_len = 20000, time_zone = '+00:00'");

		// utf8mb4, not mysql's "utf8" - which is utf8mb3 and cannot carry ANY four-byte character:
		// emoji, and plenty of CJK and historic scripts. The tables have been utf8mb4 for years, so
		// the three-byte connection was the only thing rejecting them, and it did so as a hard
		// "Incorrect string value" on write. Found through the chat advisor, whose replies contain
		// emoji: those turns vanished from the journal (the write threw, the visitor saw a normal
		// reply) - but the same trap sat under every product title, customer name and order comment
		// a customer could type an emoji into.
		mysqli_set_charset($this->link, "utf8mb4");

		// Custom init queries
		try {
			$path = KenedoPlatform::p()->getDirCustomization() .'/system_overrides/getInitQueries.php';
			if (is_file($path)) {
				include_once($path);
			}
			if (function_exists('getPostDbConnectQueries')) {
				$queries = getPostDbConnectQueries();
				foreach ($queries as $query) {
					$this->link->query($query);
				}
			}
		}
		catch (Throwable $e) {
			KLog::logException($e);
		}

		return true;

	}

	/**
	 * @return string
	 */
	public function getSchemaName() {
		return $this->database;
	}

	public function getQueryCount() {
		return $this->queryCount;
	}

	public function getTotalQueryTime() {
		$t = 0;
		foreach ($this->queryList as $caller=>$items) {
			foreach ($items as $item) {
				$t += $item['time'];
			}
		}
		return $t;
	}

	public function getQueryList() {
		$queryList = array();
		foreach ($this->queryList as $caller=>$items) {
			$t = 0;
			foreach ($items as $item) {
				$t += $item['time'];
			}
			$key = $t.'-'.count($items).'-'.$caller;
			$queryList[$key] = $items;
		}
		return $queryList;
	}

	public function getPrefix() {
		return $this->prefix;
	}

	public function getEscaped($text) {
		return $this->getLink()->real_escape_string((string)$text);
	}

	public function getQuoted($text) {
		return '`'.$text.'`';
	}

	public function getErrorNum() {
		return $this->getLink()->errno;
	}

	public function getErrorMsg() {
		return $this->getLink()->error;
	}

	public function splitSql($string) {
		return explode("\n",$string);
	}

	/**
	 * Sets the query to run. The classic Kenedo way: you build the full SQL string yourself,
	 * using getEscaped() for values and getQuoted() for identifiers. Pass $params to run it as a
	 * prepared statement instead - see setPreparedQuery() for the placeholder rules.
	 *
	 * @param string $query SQL, with #__ as the table prefix placeholder
	 * @param int $start LIMIT offset (both 0 = no limit clause)
	 * @param int $limit LIMIT row count
	 * @param array|NULL $params Optional bound parameters - non-NULL switches to a prepared statement
	 * @see KenedoDatabase::setPreparedQuery
	 */
	public function setQuery($query, $start = 0, $limit = 0, $params = NULL) {

		$this->query = $query;
		$this->queryParams = $params;

		if ($start > 0 || $limit > 0) {
			$limiter = ' LIMIT ' . max($start, 0) . ', ' . max($limit, 0);
			$this->query .= $limiter;
		}

	}

	/**
	 * Sets a query that runs as a mysqli prepared statement. The values never touch the SQL string,
	 * so there is nothing to escape and no way to forget escaping. Every load*() method works
	 * unchanged afterwards, as do getAffectedRows() and insertid().
	 *
	 * Named placeholders (recommended):
	 *
	 *     $db->setPreparedQuery("
	 *         SELECT * FROM #__cbx_questions
	 *         WHERE product_id = :productId AND published = :published
	 *     ", array('productId' => $productId, 'published' => 1));
	 *     $questions = $db->loadObjectList();
	 *
	 * Positional placeholders (a single scalar is treated as a one-element list):
	 *
	 *     $db->setPreparedQuery("UPDATE #__cbx_products SET title = ? WHERE id = ?", array($title, $id));
	 *     $db->query();
	 *
	 * IN lists - an array value expands to one placeholder per element:
	 *
	 *     $db->setPreparedQuery("SELECT * FROM #__cbcheckout_orders WHERE id IN (:ids)", array('ids' => $orderIds));
	 *
	 * The rules:
	 * - Use either :named placeholders (string keys) or ? placeholders (plain list), not both in one query.
	 * - Values may be scalars, NULL, or arrays of scalars (IN lists). Empty arrays throw - guard before
	 *   querying: an empty IN () is not valid SQL, and quietly making it "match nothing" would make
	 *   NOT IN mean the opposite of what the caller intended.
	 * - ints bind as ints, floats as doubles, bools as 0/1, everything else as string, NULL as SQL NULL.
	 * - Placeholders inside string literals, quoted identifiers and comments are left alone.
	 * - Every named parameter must have a placeholder and every placeholder a parameter - a typo
	 *   throws instead of silently binding nothing.
	 * - #__ prefixing and the $start/$limit LIMIT clause work exactly as in setQuery().
	 *
	 * @param string $query SQL with placeholders, #__ as the table prefix placeholder
	 * @param array|string|int|float|bool|NULL $params The values to bind
	 * @param int $start LIMIT offset (both 0 = no limit clause)
	 * @param int $limit LIMIT row count
	 * @return void
	 * @see KenedoDatabase::setQuery for the classic string-built path
	 */
	public function setPreparedQuery($query, $params, $start = 0, $limit = 0) {
		$this->setQuery($query, $start, $limit, is_array($params) ? $params : array($params));
	}

	public function getQuery() {
		return $this->query;
	}

	public function resetFailedQueryCount() {
		$this->failedQueryCount = 0;
	}

	public function resetFailedQueryLog() {
		$this->failedQueryLog = array();
	}

	public function getFailedQueryCount() {
		return $this->failedQueryCount;
	}

	public function getFailedQueryLog() {
		return $this->failedQueryLog;
	}

	/**
	 * Runs the query set with setQuery(). If parameters were set (setPreparedQuery(), or setQuery()'s
	 * $params argument), the query runs as a mysqli prepared statement; without them this is the
	 * classic string query, unchanged.
	 *
	 * @return bool|mysqli_result|\Rovexo\CbxCore\Framework\Database\Shared\PdoResult
	 * @throws Exception if the query went bad (or no query was set)
	 * @see KenedoDatabase::setQuery, KenedoDatabase::setPreparedQuery
	 */
	public function query() {

		// Return false if there is no query
		if (!$this->query) {
			throw new Exception('Query called, but no query set with setQuery().');
		}

		$this->refuseAfterLostTransaction();

		// Which tables the request reads and changes: the cache keeps an entry with the tables it was built from, and
		// after a save leaves behind only the entries made from the tables that changed (Framework\Data\TableUse)
		if (self::$tableUse === NULL) {
			self::$tableUse = \Rovexo\CbxCore\Cbx::get(\Rovexo\CbxCore\Framework\Data\TableUse::class);
		}
		self::$tableUse->observe($this->nameTablesForTheCache($this->query), (string) $this->prefix);

		// Replace the table prefix
		$query = str_replace('#__', $this->prefix, $this->nameTablesAsTheDatabaseDoes($this->query));

		// Increment the query count
		$this->queryCount++;

		$startTime = microtime(true);
		$this->sentAt = $startTime;

		if ($this->queryParams !== NULL) {
			// Prepared path. Failures throw in there, so $this->result is never false afterwards.
			$this->result = $this->executePrepared($query, $this->queryParams);
		}
		else {

			// The stmt-level counters apply to prepared queries only - unset them so the accessors
			// fall back to the connection-level ones
			$this->lastStmtAffectedRows = NULL;
			$this->lastStmtInsertId = NULL;

			// Do the query. Where the driver throws by itself (PHP's default since 8.1) a refused statement
			// is logged and counted here as the others are, and the driver's exception goes to the caller as it is.
			// At most twice: see getQueryAfterRename()
			for ($attempt = 1; ; $attempt++) {

				$refusal = NULL;

				try {
					$this->result = $this->getLink()->query($query);
				}
				catch (mysqli_sql_exception $e) {
					$refusal = $e;
				}

				if ($refusal === NULL && $this->result !== false) {
					break;
				}

				// Kept now: the look at the names is a statement on the same connection
				$errorNum = $refusal ? $refusal->getCode() : $this->getErrorNum();
				$errorMsg = $refusal ? $refusal->getMessage() : $this->getErrorMsg();

				$queryAfterRename = ($attempt == 1) ? $this->getQueryAfterRename($errorNum) : NULL;

				if ($queryAfterRename !== NULL) {
					$query = $queryAfterRename;
					continue;
				}

				if ($refusal) {
					$this->recordQueryFailure($query, $errorNum, $errorMsg);
					$this->noteLostTransaction($errorNum);
					throw $refusal;
				}

				// Logged with the caller; always throws
				$this->handleQueryFailure($query, $errorNum, $errorMsg);

			}
		}

		$this->tellHost(($this->queryParams !== NULL) ? $this->sentQuery : $query, ($this->queryParams !== NULL) ? $this->sentValues : array());

		// If it's a query that returns no result set, then log it right here
		if ($this->result === true) {
			$this->addQueryListItem($startTime);
		}

		return $this->result;
	}

	/**
	 * A host that wants to hear of the statements (Framework\Platform\HostQueries) is told of one that was sent.
	 *
	 * @param string $query The SQL as sent to the server
	 * @param array $values One for each ? in it
	 * @param int|string|NULL $errorNum The server's error number, NULL when the statement ran
	 * @param string $errorMsg
	 * @return void
	 */
	protected function tellHost($query, array $values = array(), $errorNum = NULL, $errorMsg = '') {

		if (self::$hostQueries === NULL) {
			self::$hostQueries = Cbx::get(\Rovexo\CbxCore\Framework\Database\QueryReports::class);
		}

		if (self::$hostQueries->areWanted()) {

			$now = microtime(true);
			$startedAt = $this->sentAt ?? $now;

			self::$hostQueries->tell(new \Rovexo\CbxCore\Framework\Platform\SentQuery(
				(string) $query,
				array_map(function($value) { return is_scalar($value) ? $value : NULL; }, array_values($values)),
				$startedAt,
				($now - $startedAt) * 1000,
				$this->isOnHostConnection(),
				($errorNum === NULL) ? NULL : (int) $errorNum,
				(string) $errorMsg
			));

		}

		$this->sentAt = NULL;

	}

	/**
	 * @return bool Whether the statements go over the connection of the application (Framework\Platform\SharedConnection)
	 */
	protected function isOnHostConnection() {
		return false;
	}

	/**
	 * The query that is set, for a second try after the server said that a table is not there (1146): with the names
	 * the database has now, when the tables were renamed after this process had asked for their names.
	 *
	 * The update that renames the tables runs in one process. Another one - a page somebody has open, a scheduled job -
	 * may have asked just before and would go on with the old names to its end. A statement refused with 1146 has
	 * changed nothing, so it can be sent again. Nor can a transaction be cut in two by it: the rename is one statement
	 * for all tables and waits for every transaction that has used one of them.
	 *
	 * @param int|string $errorNum The server's error number
	 * @return string|NULL The query with the prefix in place; NULL when the names are the same as before, so that the
	 *                     failure is a real one
	 * @see \Rovexo\CbxCore\Framework\Database\TableNames::hasChanged()
	 */
	protected function getQueryAfterRename($errorNum) {

		if ((int) $errorNum !== 1146 || !$this->translateTableNames || !$this->query) {
			return NULL;
		}

		if (!$this->getTableNames()->hasChanged()) {
			return NULL;
		}

		// They name tables that are gone
		$this->forgetPreparedStatements();

		return str_replace('#__', $this->prefix, $this->nameTablesAsTheDatabaseDoes($this->query));

	}

	/**
	 * The tables that are renamed from configbox_... and cbcheckout_... to cbx_... (the list:
	 * compat/table-names.php) are named in a statement as the database has them: on a database with the new
	 * names `#__configbox_products` is sent as `#__cbx_products`, on one with the old names `#__cbx_products` as
	 * `#__configbox_products`. A statement that names no such table comes back as it is.
	 *
	 * @param string $query A statement with #__ or the prefix itself before table names
	 * @return string
	 * @see \Rovexo\CbxCore\Framework\Database\TableNames::inStatement()
	 */
	protected function nameTablesAsTheDatabaseDoes($query) {

		if (!$this->translateTableNames) {
			return $query;
		}

		$tableNames = $this->getTableNames();
		$inUse = $tableNames->inStatement($query, (string) $this->prefix);

		// A statement that comes back changed on a database with the new names had an old name: a store's own SQL
		// from before the rename. It goes on working; the place gets a line in configbox_deprecated.log, once a day.
		// Not while update scripts run: they were written with the old names and keep them. Nothing is written
		// here, in the middle of a statement. @see \Rovexo\CbxCore\Framework\Compat\OldStyleUse
		if ($inUse !== $query && $tableNames->isRenamed()) {
			try {
				if (Cbx::get(\Rovexo\CbxCore\Framework\Updates\UpdateProgress::class)->getScript() === null) {
					Cbx::get(\Rovexo\CbxCore\Framework\Compat\OldStyleUse::class)->noteStatement((string) $query, (string) $this->prefix, $tableNames);
				}
			}
			catch (\Throwable $notInTheWay) {
				// A service cannot be made (a store's class in its place that fails): the statement is sent all the same
			}
		}

		return $inUse;

	}

	/**
	 * The statement as the cache reads its tables from it: with the old names, whatever the statement says and
	 * whatever the database has, so that a table has one name there.
	 *
	 * @param string $query
	 * @return string
	 * @see \Rovexo\CbxCore\Framework\Database\TableNames::inOldNames()
	 */
	protected function nameTablesForTheCache($query) {

		if (!$this->translateTableNames) {
			return $query;
		}

		return $this->getTableNames()->inOldNames($query, (string) $this->prefix);

	}

	/**
	 * @return \Rovexo\CbxCore\Framework\Database\TableNames
	 */
	protected function getTableNames() {

		if (self::$tableNames === NULL) {
			self::$tableNames = Cbx::get(\Rovexo\CbxCore\Framework\Database\TableNames::class);
		}

		return self::$tableNames;

	}

	/**
	 * Runs a piece of work whose statements reach the server with the table names they were written with: no
	 * name is translated between configbox_... and cbx_... meanwhile. For the one piece of code that has to
	 * tell the two generations apart - the update script that renames the tables (RENAME TABLE old TO new
	 * would otherwise name the same table twice) - and for a look at what is really there.
	 *
	 * @param callable $work Called without arguments
	 * @return mixed What the work returned
	 */
	public function withTableNamesAsWritten($work) {

		$before = $this->translateTableNames;
		$this->translateTableNames = false;

		try {
			return call_user_func($work);
		}
		finally {
			$this->translateTableNames = $before;
		}

	}

	/**
	 * Whether the database has a table under exactly this name: no name is translated. The connection is asked
	 * directly - the statement is not counted, not logged, and the query that is set stays the one that is
	 * set. TableNames asks this once per request, from inside query(), to learn which generation of names the
	 * database has.
	 *
	 * @param string $tableName With #__ for the prefix
	 * @return bool FALSE also when the database cannot be asked
	 */
	public function hasTableAsWritten($tableName) {

		return count($this->getTablesAsWritten(array($tableName))) > 0;

	}

	/**
	 * Whether a table can be read under exactly this name, asked by reading nothing from it. The quick question
	 * for a table that is nearly always there: on MySQL 8 the first look of a connection into information_schema
	 * takes two milliseconds. FALSE also when the database cannot be asked. Not counted and not logged, like
	 * hasTableAsWritten().
	 *
	 * @param string $tableName With #__ for the prefix
	 * @return bool
	 */
	public function canReadTableAsWritten($tableName) {

		$name = str_replace(array('#__', '`'), array((string) $this->prefix, '``'), (string) $tableName);

		try {
			return is_object($this->getLink()->query('SELECT 1 FROM `'.$name.'` LIMIT 0'));
		}
		catch (Throwable $e) {
			return false;
		}

	}

	/**
	 * Which of some tables the database has, each under exactly the name given: no name is translated. One
	 * statement for all of them, sent to the connection directly like hasTableAsWritten(). TableNames asks for
	 * the table of the system variables under both of its names this way: which generation the database has
	 * and whether that table is there at all are one look, once per request.
	 *
	 * @param string[] $tableNames With #__ for the prefix
	 * @return string[] The names of them that are there, as they were given; empty also when the database cannot be asked
	 */
	public function getTablesAsWritten($tableNames) {

		if (!$tableNames) {
			return array();
		}

		try {
			$link = $this->getLink();
		}
		catch (Throwable $e) {
			return array();
		}

		$asked = array();
		$quoted = array();

		foreach ($tableNames as $tableName) {
			// The name goes to the server as it was written; what comes back is matched whatever its case
			$name = str_replace('#__', (string) $this->prefix, (string) $tableName);
			$asked[strtolower($name)] = (string) $tableName;
			$quoted[] = "'".$link->real_escape_string($name)."'";
		}

		// Half the time of SHOW TABLES LIKE on MySQL 8.4 (0.2 against 0.5 milliseconds on the dev site)
		try {
			$result = $link->query("SELECT `TABLE_NAME` FROM `INFORMATION_SCHEMA`.`TABLES` WHERE `TABLE_SCHEMA` = DATABASE() AND `TABLE_NAME` IN (".implode(', ', $quoted).")");
		}
		catch (Throwable $e) {
			return array();
		}

		if (!is_object($result)) {
			return array();
		}

		$found = array();

		while ($row = $result->fetch_row()) {
			$name = strtolower((string) $row[0]);
			if (isset($asked[$name])) {
				$found[] = $asked[$name];
			}
		}

		$result->free();

		return $found;

	}

	/**
	 * Throws while the transaction this object still has levels open for is gone on the server
	 * ($transactionLost says why). Nothing is sent, so nothing is kept without the transaction.
	 *
	 * @return void
	 * @throws Exception with the code 1213, as the deadlock itself had
	 */
	protected function refuseAfterLostTransaction() {

		if ($this->transactionLost) {
			throw new Exception('The database rolled back this transaction after a deadlock (error 1213). No statement is sent until the transaction has been rolled back here too (rollbackTransaction() of the level that started it): what is written now would be kept without the rest.', 1213);
		}

	}

	/**
	 * A statement was refused: a deadlock (1213) inside a transaction means the server has rolled back the
	 * whole transaction. See $transactionLost.
	 *
	 * @param int|string $errorNum The server's error number
	 * @return void
	 */
	protected function noteLostTransaction($errorNum) {

		if ((int) $errorNum === 1213 && count($this->savepointIds) > 0) {
			$this->transactionLost = true;
		}

	}

	/**
	 * Logs a failed query (with the calling code figured out from the backtrace) and throws.
	 *
	 * @param string $query The SQL as sent to the server (prefix already replaced)
	 * @param int $errorNum
	 * @param string $errorMsg
	 * @param array|NULL $params The bound parameters, if the query was a prepared one
	 * @return void This method never returns
	 * @throws Exception always
	 */
	protected function handleQueryFailure($query, $errorNum, $errorMsg, $params = NULL) {

		$logEntry = $this->recordQueryFailure($query, $errorNum, $errorMsg, $params);

		$this->noteLostTransaction($errorNum);

		throw new Exception($logEntry, $errorNum);

	}

	/**
	 * Writes a failed query into the database error log (with the calling code figured out from the backtrace),
	 * counts it and keeps it in the list of failed queries. It does not throw: handleQueryFailure() does, and where
	 * the driver has thrown already, the caller gets the driver's exception.
	 *
	 * @param string $query The SQL as sent to the server (prefix already replaced)
	 * @param int $errorNum
	 * @param string $errorMsg
	 * @param array|NULL $params The bound parameters, if the query was a prepared one
	 * @return string The log entry
	 */
	protected function recordQueryFailure($query, $errorNum, $errorMsg, $params = NULL) {

		// Get the backtrace
		$stack = debug_backtrace(false);

		// Figure out which call started the query. Go into the stack and find the first entry that is outside this class
		$i = -1;
		foreach ($stack as $line) {
			if (empty($line['class']) || !is_a($line['class'], __CLASS__, true)) {
				break;
			}
			$i++;
		}

		// Prepare the caller info for the log entry
		$callerInfo = array(
			'file' => !empty($stack[$i]['file']) ? $stack[$i]['file'] : 'File unkown',
			'line' => !empty($stack[$i]['line']) ? $stack[$i]['line'] : 'Line unkown',
			'class' => !empty($stack[$i+1]['class']) ? $stack[$i+1]['class'] : 'No class',
			'function' => !empty($stack[$i+1]['function']) ? $stack[$i+1]['function'] : 'No function',
		);

		$data = array(
			'caller_file'=>$callerInfo['file'],
			'caller_line'=>$callerInfo['line'],
			'caller_class'=>$callerInfo['class'],
			'caller_function'=>$callerInfo['function'],
			'query'=>$query,
			'error_num'=>$errorNum,
			'error_msg'=>$errorMsg,
		);

		if ($params !== NULL) {
			$data['params'] = $params;
		}

		// Prepare the log entry
		$logEntry = $data['caller_class'].'::'.$data['caller_function'].'(), File '.$data['caller_file'].' on line: '.$data['caller_line'].', Error num: "'.$data['error_num'].'", error msg: "'.$data['error_msg'].'", query: "'.$data['query'].'"';

		if ($params !== NULL) {
			$logEntry .= ', params: '.var_export($params, true);
		}

		// Increment failed query count
		$this->failedQueryCount++;

		// Add to the failed query log
		$this->failedQueryLog[] = $data;

		KLog::log($logEntry, 'db_error');

		$this->tellHost($query, ($params !== NULL) ? $this->sentValues : array(), $errorNum, $errorMsg);

		return $logEntry;

	}

	/**
	 * Runs the current query as a mysqli prepared statement. Internal - set your query up with
	 * setPreparedQuery() (or setQuery() with $params) and call query() or any load*() method.
	 *
	 * A STATEMENT IS PREPARED ONCE PER CONNECTION AND KEPT. Preparing is a round trip to the server of its own,
	 * which made a prepared read cost twice a classic one (139 against 72 millionths of a second on the dev
	 * site). The same SQL run again - the next record by its id - only sends its values. The newest
	 * $preparedStatementsLimit statements are kept; a result stays readable after its statement ran again,
	 * since mysqlnd hands each result over whole.
	 *
	 * @param string $query SQL with placeholders, prefix already replaced
	 * @param array $params The values to bind
	 * @return bool|mysqli_result|\Rovexo\CbxCore\Framework\Database\Shared\PdoResult true for statements without a result set, mirroring mysqli_query()
	 * @throws Exception on prepare/execute failure (logged like any failed query) or bad parameters
	 */
	protected function executePrepared($query, $params) {

		$link = $this->getLink();

		if ($link instanceof mysqli && !function_exists('mysqli_stmt_get_result')) {
			throw new Exception('Prepared queries need the mysqlnd driver (mysqli_stmt_get_result() is missing in this PHP build). Use the classic setQuery() path on this host.');
		}

		list($sql, $values) = $this->compilePreparedQuery($query, $params);

		$types = '';
		foreach ($values as $value) {
			if (is_int($value)) {
				$types .= 'i';
			}
			elseif (is_float($value)) {
				$types .= 'd';
			}
			else {
				$types .= 's';
			}
		}

		// A statement is kept for its text AND the kinds of its values. MySQL 8 settles on the kind a placeholder
		// got: after `name = ?` once ran with a whole number, the same statement compares a text as a number
		// ('Wien' is 0, and so is every name that is no number: all rows match).
		$keptAs = $sql . "\0" . $types;

		$askedForNames = false;

		// A kept statement the server no longer takes is prepared again, once; and once a statement is sent with the
		// names the tables were given meanwhile
		for ($attempt = 1; ; $attempt++) {

			$stmt = NULL;
			$result = false;
			$wasKept = false;
			$errorNum = 0;
			$errorMsg = '';

			// The global mysqli report mode differs by host platform (Joomla and WordPress switch it
			// off, Magento and standalone keep PHP's strict default, which THROWS instead of returning
			// false). Handle both, so a failed prepared query always takes the same logged path as a
			// failed classic query.
			try {

				if (isset($this->preparedStatements[$keptAs])) {
					// Taken out while it runs; it goes back in at the end, as the one used last
					$stmt = $this->preparedStatements[$keptAs];
					unset($this->preparedStatements[$keptAs]);
					$wasKept = true;
				}
				else {
					$stmt = $link->prepare($sql);
				}

				if ($stmt === false) {
					$errorNum = $link->errno;
					$errorMsg = $link->error;
				}
				else {

					if (count($values)) {
						$stmt->bind_param($types, ...$values);
					}

					if ($stmt->execute() === false) {
						$errorNum = $stmt->errno;
						$errorMsg = $stmt->error;
					}
					else {

						$result = $stmt->get_result();

						if ($result === false) {

							if ($stmt->errno) {
								$errorNum = $stmt->errno;
								$errorMsg = $stmt->error;
							}

							// A statement without a result set (INSERT, UPDATE, DELETE, DDL) - mirror mysqli_query()
							$result = true;
						}
					}
				}

			}
			catch (mysqli_sql_exception $e) {
				$errorNum = $e->getCode() ? $e->getCode() : -1;
				$errorMsg = $e->getMessage();
			}
			catch (Throwable $e) {
				// Values that do not fit the placeholders, and the like: the statement is not kept
				$this->closePreparedStatement($stmt);
				throw $e;
			}

			if ($errorNum == 0 && $errorMsg === '') {
				break;
			}

			// A statement that failed is not kept: the next call prepares a fresh one
			$this->closePreparedStatement($stmt);

			// 1615: the statement has to be prepared again (a table it uses was changed); 1243: the server does
			// not know the statement any more. Both only say that the kept one is no good.
			if ($wasKept && $attempt == 1 && in_array($errorNum, array(1615, 1243))) {
				continue;
			}

			if (!$askedForNames) {
				$askedForNames = true;
				$queryAfterRename = $this->getQueryAfterRename($errorNum);
				if ($queryAfterRename !== NULL) {
					list($sql, $values) = $this->compilePreparedQuery($queryAfterRename, $params);
					$keptAs = $sql . "\0" . $types;
					continue;
				}
			}

			$this->sentValues = $values;
			$this->handleQueryFailure($sql, $errorNum, $errorMsg, $params);

			return false;

		}

		// The stmt-level counters - the connection-level ones do not reliably cover prepared statements
		$this->lastStmtAffectedRows = $stmt->affected_rows;
		$this->lastStmtInsertId = $stmt->insert_id;

		$this->sentQuery = $sql;
		$this->sentValues = $values;

		$this->preparedStatements[$keptAs] = $stmt;

		if (count($this->preparedStatements) > $this->preparedStatementsLimit) {
			$this->closePreparedStatement(array_shift($this->preparedStatements));
		}

		return $result;

	}

	/**
	 * @param mysqli_stmt|\Rovexo\CbxCore\Framework\Database\Shared\PdoPrepared|false|NULL $stmt
	 */
	protected function closePreparedStatement($stmt) {

		if (is_object($stmt)) {
			try {
				$stmt->close();
			}
			catch (Throwable $e) {
				// Closed or lost already
			}
		}

	}

	/**
	 * Turns a query with :named or ? placeholders into pure-? SQL plus the flat value list to bind,
	 * expanding array values into IN lists. String literals, quoted identifiers and comments are
	 * copied verbatim, so a colon in a time literal or a ? in a LIKE string never binds anything.
	 *
	 * @param string $query SQL with placeholders
	 * @param array $params The parameter values
	 * @return array [0 => SQL with ? placeholders only, 1 => flat array of values in binding order]
	 * @throws Exception on any mismatch between placeholders and parameters
	 */
	protected function compilePreparedQuery($query, $params) {

		$named = false;
		$positional = false;
		foreach ($params as $key => $unused) {
			if (is_string($key)) {
				$named = true;
			}
			else {
				$positional = true;
			}
		}

		if ($named && $positional) {
			throw new Exception('Prepared query parameters mix named (string) keys and numeric keys. Use either :name placeholders with an associative array or ? placeholders with a plain list.');
		}

		$sql = '';
		$values = array();
		$usedNames = array();
		$positionalIndex = 0;
		$length = strlen($query);
		$i = 0;

		while ($i < $length) {

			$char = $query[$i];

			// String literals and quoted identifiers get copied verbatim
			if ($char === "'" || $char === '"' || $char === '`') {
				$sql .= $char;
				$i++;
				while ($i < $length) {
					$c = $query[$i];
					$sql .= $c;
					$i++;
					// Backslash escapes only exist in string literals, not in `identifiers`
					if ($c === '\\' && $char !== '`' && $i < $length) {
						$sql .= $query[$i];
						$i++;
						continue;
					}
					if ($c === $char) {
						// A doubled quote is an escaped quote - still inside the literal
						if ($i < $length && $query[$i] === $char) {
							$sql .= $query[$i];
							$i++;
							continue;
						}
						break;
					}
				}
				continue;
			}

			// Line comments (-- and #) run to the end of the line
			if ($char === '#' || substr($query, $i, 2) === '--') {
				while ($i < $length && $query[$i] !== "\n") {
					$sql .= $query[$i];
					$i++;
				}
				continue;
			}

			// Block comments
			if (substr($query, $i, 2) === '/*') {
				$end = strpos($query, '*/', $i + 2);
				$end = ($end === false) ? $length : $end + 2;
				$sql .= substr($query, $i, $end - $i);
				$i = $end;
				continue;
			}

			// Positional placeholder
			if ($char === '?') {

				if ($named) {
					throw new Exception('Prepared query uses a ? placeholder, but the parameters are named. Use :name placeholders with named parameters.');
				}

				if (!array_key_exists($positionalIndex, $params)) {
					throw new Exception('Prepared query has more ? placeholders than parameters (ran out at placeholder #'.($positionalIndex + 1).').');
				}

				$sql .= $this->appendPreparedValue($values, $params[$positionalIndex], '#'.($positionalIndex + 1));
				$positionalIndex++;
				$i++;
				continue;
			}

			// Named placeholder. In positional mode a :word is copied as-is (it is not valid SQL
			// anyway, so a mistake surfaces as a server error rather than a silent bind).
			if ($char === ':' && $named && preg_match('/^:([A-Za-z_][A-Za-z0-9_]*)/', substr($query, $i, 65), $match)) {

				$name = $match[1];

				if (!array_key_exists($name, $params)) {
					throw new Exception('Prepared query names placeholder ":'.$name.'", but the parameters have no key "'.$name.'".');
				}

				$sql .= $this->appendPreparedValue($values, $params[$name], $name);
				$usedNames[$name] = true;
				$i += strlen($match[0]);
				continue;
			}

			$sql .= $char;
			$i++;

		}

		if ($named) {
			foreach ($params as $key => $unused) {
				if (!isset($usedNames[$key])) {
					throw new Exception('Prepared query parameter "'.$key.'" was passed, but the query has no placeholder ":'.$key.'". Check for a typo in the placeholder name.');
				}
			}
		}
		elseif ($positionalIndex !== count($params)) {
			throw new Exception('Prepared query has '.$positionalIndex.' ? placeholder(s), but '.count($params).' parameter(s) were passed.');
		}

		return array($sql, $values);

	}

	/**
	 * Validates one parameter value, pushes it onto the binding list and returns the placeholder
	 * text for it - '?' for a scalar, '?, ?, ...' for an array (IN list).
	 *
	 * @param array $values The flat binding list, appended to by reference
	 * @param string|int|float|bool|NULL|array $value
	 * @param string $name The parameter name (or '#position') for error messages
	 * @return string The placeholder text to splice into the SQL
	 * @throws Exception on empty arrays and non-scalar values
	 */
	protected function appendPreparedValue(&$values, $value, $name) {

		if (is_array($value)) {

			if (count($value) === 0) {
				throw new Exception('Prepared query parameter "'.$name.'" is an empty array. An empty IN () list is not valid SQL - guard the query before running it.');
			}

			$placeholders = array();
			foreach ($value as $item) {
				if (!is_scalar($item) && $item !== null) {
					throw new Exception('Prepared query parameter "'.$name.'" contains a value of type '.gettype($item).'. Arrays may only hold scalars and NULL.');
				}
				$values[] = is_bool($item) ? (int)$item : $item;
				$placeholders[] = '?';
			}

			return implode(', ', $placeholders);
		}

		if (!is_scalar($value) && $value !== null) {
			throw new Exception('Prepared query parameter "'.$name.'" is of type '.gettype($value).'. Only scalars, NULL and arrays of scalars can be bound.');
		}

		$values[] = is_bool($value) ? (int)$value : $value;

		return '?';

	}

	public function getAffectedRows() {
		if ($this->lastStmtAffectedRows !== NULL) {
			return $this->lastStmtAffectedRows;
		}
		return $this->getLink()->affected_rows;
	}

	public function getReturnedRows() {

		if (!is_object($this->result)) {
			throw new Exception('The last query has no rows to count.');
		}

		return $this->result->num_rows;

	}

	protected function addQueryListItem($startTime) {
		// The list is read by exactly one consumer, the configurator page's makeSelection response,
		// so on the command line nothing ever reads it - while a migration issues tens of thousands of
		// statements, each of which would take a debug_backtrace() and keep its SQL text in memory here.
		if (Cbx::get(Runtime::class)->isConsole()) {
			return;
		}
		if (defined('CONFIGBOX_ENABLE_PERFORMANCE_TRACKING') && CONFIGBOX_ENABLE_PERFORMANCE_TRACKING) {
			$timing['time'] = sprintf("%F", (microtime(true) - $startTime) * 1000);
			$timing['query'] = $this->getQuery();

			$stack = debug_backtrace(false);
			$info['class'] = isset($stack[2]['class']) ? $stack[2]['class'] : NULL;
			$info['method'] = isset($stack[2]['function']) ? $stack[2]['function'] : NULL;
			$info['line'] = isset($stack[1]['line']) ? $stack[1]['line'] : NULL;
			$info['file'] = isset($stack[1]['file']) ? $stack[1]['file'] : NULL;

			$timing['caller'] = $info['class'].':'.$info['method']. ' Line:'.$info['line'];

			$this->queryList[$timing['caller']][] = $timing;
		}
	}

	/**
	 * @return null|string
	 */
	public function loadResult() {

		$start = microtime(true);

		$res = $this->query();

		$ret = null;
		if ($row = $res->fetch_row()) {
			$ret = $row[0];
		}
		$res->free();

		$this->addQueryListItem($start);
		return $ret;

	}

	/**
	 * @return int
	 */
	public function getCount() {

		$start = microtime(true);

		if (!($res = $this->query())) {
			return null;
		}

		$count = $res->num_rows;

		$res->free();

		$this->addQueryListItem($start);
		return $count;

	}

	/**
	 * Gets you a flat array with the key as in $keyField and value as in $valueField
	 * You can omit both params, then you get a flat array with the first field coming out of the query
	 * @param string $indexField The column for writing the list's array keys. No key field gets you a numeric array.
	 * @param string $valueField The column for the list's values. No value field gets you the first column.
	 * @return string[]|int[]|float[]
	 */
	public function loadResultList($indexField = NULL, $valueField = NULL) {

		$start = microtime(true);

		$res = $this->query();
		$array = array();

		if (!empty($indexField)) {
			while ($row = $res->fetch_assoc()) {
				if ($valueField !== null) {
					$array[$row[$indexField]] = $row[$valueField];
				} else {
					$array[$row[$indexField]] = reset($row);
				}
			}
		}
		else {
			while ($row = $res->fetch_row()) {
				if (!empty($valueField)) {
					$array[] = $row[$valueField];
				} else {
					$array[] = $row[0];
				}
			}
		}

		$res->free();

		$this->addQueryListItem($start);
		return $array;
	}

	/**
	 * @return string[]
	 */
	public function loadAssoc() {

		$start = microtime(true);

		$res = $this->query();
		$ret = null;

		if ($array = $res->fetch_assoc()) {
			$ret = $array;
		}
		$res->free();

		$this->addQueryListItem($start);
		return $ret;
	}

	/**
	 * @param string $indexField The column for writing the list's array keys. No key field gets you a numeric array.
	 * @return string[][]
	 */
	public function loadAssocList($indexField = '') {

		$start = microtime(true);

		$res = $this->query();
		$array = array();

		while ($row = $res->fetch_assoc()) {
			if ($indexField) {
				$array[$row[$indexField]] = $row;
			} else {
				$array[] = $row;
			}
		}
		$res->free();

		$this->addQueryListItem($start);
		return $array;
	}

	/**
	 * @template T of object
	 * @param class-string<T> $class
	 * @return T|null
	 */
	public function loadObject($class = 'KenedoObject') {

		$start = microtime(true);

		$res = $this->query();
		$ret = null;

		if ($object = $res->fetch_object($class)) {
			$ret = $object;
		}
		$res->free();

		$this->addQueryListItem($start);
		return $ret;
	}

	/**
	 * @param string $indexField The column for writing the list's array keys. No key field gets you a numeric array.
	 * @template T of object
	 * @param class-string<T> $class Defaults to KenedoObject
	 * @return T[]
	 */
	public function loadObjectList($indexField = '', $class = 'KenedoObject') {

		$start = microtime(true);

		$res = $this->query();
		$array = array();

		while ($row = $res->fetch_object($class)) {
			if ($indexField) {
				$array[$row->$indexField] = $row;
			} else {
				$array[] = $row;
			}
		}
		$res->free();

		$this->addQueryListItem($start);
		return $array;
	}

	/**
	 * @return string[]
	 */
	public function loadRow() {

		$start = microtime(true);

		if (!($res = $this->query())) {
			return null;
		}
		$ret = null;

		if ($row = $res->fetch_row()) {
			$ret = $row;
		}
		$res->free();

		$this->addQueryListItem($start);
		return $ret;
	}

	/**
	 * @param string $indexField The column for writing the list's array keys. No key field gets you a numeric array.
	 * @return string[]
	 */
	public function loadRowList($indexField = '') {

		$start = microtime(true);

		if ($indexField == '') $indexField = NULL;

		$res = $this->query();

		$array = array();

		while ($row = $res->fetch_row()) {
			if ($indexField !== null) {
				$array[$row[$indexField]] = $row;
			} else {
				$array[] = $row;
			}
		}
		$res->free();

		$this->addQueryListItem($start);
		return $array;
	}

	public function replaceObject($table, &$object) {

		$fields = array();
		$values = array();
		$setPieces = array();

		foreach (get_object_vars( $object ) as $k => $v) {
			// skip Non-scalars
			if (!is_scalar($v) && $v !== null) {
				continue;
			}

			$fields[$k] = $this->getQuoted($k);
			$values[$k] = ($v === null) ? 'NULL' : "'".$this->getEscaped($v)."'";
			$setPieces[$k] = $fields[$k] .' = '.$values[$k];

		}

		$query = "REPLACE INTO `".$table."` (".implode(', ', $fields).") VALUES (".implode(', ', $values).")";
		$this->setQuery($query);
		$success = $this->query();

		if ($success === false) {
			return false;
		}

		return true;

	}

	public function insertObject($table, &$object, $keyName = NULL) {

		$fields = array();
		$values = array();
		$setPieces = array();

        $useDuplicateKey = true;

		foreach (get_object_vars( $object ) as $k => $v) {
			// skip Non-scalars
			if (!is_scalar($v) && $v !== null) {
				continue;
			}

			if ($k == $keyName && empty($v)) {
                $useDuplicateKey = false;
                continue;
            }

			$fields[$k] = $this->getQuoted($k);
			$values[$k] = ($v === null) ? 'NULL' : "'".$this->getEscaped($v)."'";
			$setPieces[$k] = $fields[$k] .' = '.$values[$k];

		}

		$query = "INSERT INTO `".$table."` (".implode(', ', $fields).") VALUES (".implode(', ', $values).")";

		if ($useDuplicateKey == true) {
            $query .= " ON DUPLICATE KEY UPDATE ".implode(",\n", $setPieces);
        }

		$this->setQuery($query);
		$success = $this->query();

		if ($success === false) {
			return false;
		}

		$insertId = $this->insertid();
		if ($keyName && $insertId) {
			$object->$keyName = $insertId;
		}

		return true;

	}

	/**
	 * @param string $table Using #__ as prefix placeholder
	 * @param object[] $objects Objects can't have properties that don't match table columns
	 * @param string $keyName Primary key of the table (optional)
	 * @param int|null $batchSize Number of objects to store at once (optional)
	 * @return void
	 * @throws Exception
	 */
	public function insertObjects($table, &$objects, $keyName = NULL, $batchSize = NULL) {

		$columns = [];

		// Get the columns
		foreach ($objects as $object) {
			foreach ($object as $col=>$value) {
				if (!isset($columns[$col])) {
					$columns[$col] = $this->getQuoted($col);
				}
			}
		}
		unset($object);

		if ($keyName and !in_array($keyName, $columns)) {
			$columns[$keyName] = $this->getQuoted($keyName);
		}

		$inserts = [];

		$colDef = '('.implode(',', $columns).')';

		foreach ($objects as $object) {
			$values = [];
			foreach ($columns as $column=>$columnQuoted) {
				if (isset($object->{$column})) {
					$value = "'".$this->getEscaped($object->{$column})."'";
				}
				else {
					$value = 'NULL';
				}
				$values[] = $value;
			}

			$inserts[] = '('.implode(',', $values).')';

		}

		if ($batchSize) {
			$insertBatches = array_chunk($inserts, $batchSize);
		}
		else {
			$insertBatches = [$inserts];
		}

		foreach ($insertBatches as $insertBatch) {

			$query = "
			INSERT INTO `$table`
			$colDef
			VALUES 
			".implode(",\n", $insertBatch)."
			";
			$this->setQuery($query);
			$this->query();

		}

	}

	public function updateObject($table, &$object, $keyName) {

		$fields = array();
		$values = array();
		$setPieces = array();

		foreach (get_object_vars( $object ) as $k => $v) {
			// skip Non-scalars
			if (!is_scalar($v)) {
				continue;
			}

			$fields[$k] = $this->getQuoted($k);
			$values[$k] = ($v === null) ? 'NULL' : "'".$this->getEscaped($v)."'";
			$setPieces[$k] = $fields[$k] .' = '.$values[$k];

		}

		$query = "
		UPDATE `".$table."` SET ".implode(",\n", $setPieces)."
		WHERE `".$keyName."` = '".$this->getEscaped($object->{$keyName})."'";
		$this->setQuery($query);
		$success = $this->query();

		if ($success === false) {
			return false;
		}

		$insertId = $this->insertid();
		if ($keyName && $insertId) {
			$object->$keyName = $insertId;
		}

		return true;

	}

	public function insertid() {
		if ($this->lastStmtInsertId !== NULL) {
			return $this->lastStmtInsertId;
		}
		return $this->getLink()->insert_id;
	}

	/**
	 * @param string $table Table name (with #__)
	 * @return string[][] Column information for the table (keys as in information_schema.columns)
	 */
	public function getColumnInfo($table) {

		$query = "
		SELECT *
		FROM `INFORMATION_SCHEMA`.`COLUMNS`
		WHERE `TABLE_NAME` = :tableName
  		AND `TABLE_SCHEMA` = :schemaName";
		// Bound values skip query()'s #__ replacement (it only sees the SQL string), so resolve
		// the prefix in the table name here
		// At most twice: a table that is not there under its name may have been renamed since the names were asked for.
		// The server gives no error here, see getQueryAfterRename()
		for ($attempt = 1; ; $attempt++) {

			$this->setPreparedQuery($query, array(
				'tableName'=>str_replace('#__', $this->prefix, $this->translateTableNames ? $this->getTableNames()->inUse((string) $table, (string) $this->prefix) : $table),
				'schemaName'=>$this->database,
			));
			$info = $this->loadAssocList('COLUMN_NAME');

			if ($info || $attempt == 2 || !$this->translateTableNames || !$this->getTableNames()->hasChanged()) {
				return $info;
			}

			$this->forgetPreparedStatements();

		}

	}

	/**
	 * @param $tables
	 * @param bool $typeOnly
	 * @return array
	 * @deprecated Use KenedoDatabase::getColumnInfo instead and mind the different signature and return values
	 */
	public function getTableFields($tables, $typeOnly = true) {

		settype($tables, 'array');
		$result = array();

		foreach ($tables as $tblval) {
			$query = 'SHOW FIELDS FROM ' . $tblval;
			$this->setQuery($query);
			$fields = $this->loadObjectList();

			if($typeOnly) {
				foreach ($fields as $field) {
					$result[$tblval][$field->Field] = preg_replace("/[(0-9)]/",'', $field->Type );
				}
			}
			else {
				foreach ($fields as $field) {
					$result[$tblval][$field->Field] = $field;
				}
			}
		}
		return $result;
	}

	/**
	 * @var string[] Each transaction start creates a savepoint id. The first one (the START TRANSACTION) creates an empty ID
	 * @see startTransaction, commitTransaction, rollbackTransaction, getNewSavepointId
	 */
	protected $savepointIds = array();

	/**
	 * Work that must happen only if the OUTERMOST transaction commits — the effects a rollback
	 * cannot undo.
	 *
	 * WHAT THIS IS FOR. A transaction rolls back rows, and only rows. Deleting a record also deletes
	 * the files hanging off it, and `unlink()` has no rollback: a delete that failed halfway used to
	 * restore every row while the uploaded images stayed gone, leaving records pointing at files
	 * that no longer exist. Queueing that work here instead means it happens once the outcome is
	 * settled, and not at all if the transaction is abandoned.
	 *
	 * @var callable[]
	 * @see deferUntilCommit
	 */
	protected $afterCommit = array();

	/**
	 * How long $afterCommit was when each nesting level began, so a level that rolls back discards
	 * exactly the work queued inside it and leaves its parent's alone. The savepoint idea applied to
	 * the queue.
	 *
	 * @var int[]
	 */
	protected $afterCommitMarks = array();

	/**
	 * Registers work to run when the outermost transaction commits — and to be dropped if it, or any
	 * enclosing level, rolls back instead.
	 *
	 * Use it for anything a rollback could not take back: removing files, clearing a directory,
	 * calling out to another system. Anything expressible in SQL belongs in the transaction itself,
	 * where it can be undone.
	 *
	 * OUTERMOST, not "the level that queued it". A nested `startTransaction()` is a savepoint, so an
	 * inner commit settles nothing — its parent can still roll the whole thing back. Running the
	 * work at the inner commit is exactly the bug this exists to prevent.
	 *
	 * With no transaction open the work runs immediately: there is nothing that could undo it, so
	 * deferring would only postpone it to a moment that never comes.
	 *
	 * A failure in one queued item is logged and the rest still run. By this point the transaction
	 * is committed and cannot be reconsidered, so giving up on the remaining items would leave more
	 * behind than carrying on does.
	 *
	 * @param callable $work
	 * @return void
	 */
	public function deferUntilCommit($work) {

		if (count($this->savepointIds) == 0) {
			$this->runAfterCommitItem($work);
			return;
		}

		$this->afterCommit[] = $work;

	}

	/**
	 * Runs one queued item, turning a failure into a log entry rather than an exception.
	 * @param callable $work
	 * @return void
	 */
	protected function runAfterCommitItem($work) {

		try {
			call_user_func($work);
		}
		catch (Throwable $e) {
			KLog::log('Post-commit work failed after the transaction had already been committed. It cannot be retried or undone here. Message was: '.$e->getMessage(), 'error');
		}

	}

	/**
	 * @return string New savepoint id (will be unique)
	 */
	protected function getNewSavepointId() {
		$savePointId = 'savepoint_'.rand(0, 2000);
		while (in_array($savePointId, $this->savepointIds)) {
			$savePointId = 'savepoint_'.rand(0, 2000);
		}
		return $savePointId;
	}

	/**
	 * @return bool Whether the host has a transaction open on this connection. Never on one of CBX's own
	 */
	public function isInHostTransaction() {
		return false;
	}

	/**
	 * Sends what begins a level of a transaction.
	 *
	 * @param string $savePointId '' for the outermost level, which is the transaction
	 * @return void
	 */
	protected function openLevel($savePointId) {
		$this->setQuery(($savePointId === '') ? 'START TRANSACTION' : 'SAVEPOINT '.$savePointId);
		$this->query();
	}

	/**
	 * Sends what ends a level of a transaction and keeps its changes.
	 *
	 * @param string $savePointId '' for the outermost level
	 * @return void
	 */
	protected function keepLevel($savePointId) {
		$this->setQuery(($savePointId === '') ? 'COMMIT' : 'RELEASE SAVEPOINT '.$savePointId);
		$this->query();
	}

	/**
	 * Sends what takes back the changes of a level.
	 *
	 * @param string $savePointId '' for the outermost level
	 * @param bool $isLost Whether the server has rolled back the whole transaction already ($transactionLost)
	 * @return void
	 */
	protected function takeBackLevel($savePointId, $isLost) {

		if ($savePointId === '') {
			$this->setQuery('ROLLBACK');
			$this->query();
			return;
		}

		if ($isLost) {
			// The savepoint went with the transaction: nothing to send, the level just closes
			return;
		}

		try {
			$this->setQuery('ROLLBACK TO SAVEPOINT ' . $savePointId);
			$this->query();
		}
		catch (Throwable $e) {
			// 1305: there is no such savepoint. After a deadlock MySQL has rolled back the WHOLE transaction,
			// so there is nothing left to undo - and throwing here would hide the deadlock from the caller.
			if ((int) $e->getCode() !== 1305) {
				throw $e;
			}
		}

	}

	/**
	 * Starts a transaction (or creates a SAVEPOINT if a transaction runs already)
	 */
	public function startTransaction() {

		$savePointId = (count($this->savepointIds) == 0) ? '' : $this->getNewSavepointId();

		$this->openLevel($savePointId);

		$this->savepointIds[] = $savePointId;

		// Where this level's post-commit work begins, so a rollback can discard exactly it.
		$this->afterCommitMarks[] = count($this->afterCommit);

	}

	/**
	 * Commits a transaction (or releases a SAVEPOINT if we deal with a 'nested transaction')
	 * @throws Exception If no transaction was started yet (using startTransaction)
	 */
	public function commitTransaction() {

		if (count($this->savepointIds) == 0) {
			throw new Exception('Transaction commit was called, but no transaction was started');
		}

		// POPPED ONLY ONCE THE STATEMENT HAS RUN. It used to pop first, so a COMMIT that threw left
		// the level off the stack while its caller still believed it was open - and that caller's
		// catch block would then roll back its PARENT's savepoint, or, at the outermost level, hit
		// "no transaction was started" and replace the real reason with that.
		$isOutermost = (count($this->savepointIds) == 1);

		$this->keepLevel(end($this->savepointIds));

		array_pop($this->savepointIds);
		array_pop($this->afterCommitMarks);

		// An inner commit settles nothing - its parent can still roll everything back - so the queue
		// simply carries over to that parent, and only the outermost commit is allowed to act on it.
		if ($isOutermost) {

			$work = $this->afterCommit;
			$this->afterCommit = array();

			foreach ($work as $item) {
				$this->runAfterCommitItem($item);
			}

			$this->tellCacheAgainAfterTransaction();

		}

	}

	/**
	 * After the outermost commit or rollback: when the cache was told of changes while the transaction was
	 * open (a record stored inside it), it is told again. Until the commit other requests read the tables
	 * as they were, and an entry built from that would have passed for current from then on; after a
	 * rollback, entries this request built meanwhile hold what is gone. Nothing happens otherwise.
	 *
	 * @return void
	 */
	protected function tellCacheAgainAfterTransaction() {

		if (self::$tableUse !== NULL && self::$tableUse->mustBeToldAgain()) {
			ConfigboxCacheHelper::purgeCacheAfterChanges();
		}

	}

	/**
	 * Rolls back a transaction (or rolls back to a savepoint if there is a 'nested transaction')
	 * @throws Exception If there was no transaction
	 */
	public function rollbackTransaction() {

		if (count($this->savepointIds) == 0) {
			throw new Exception('Transaction rollback was called, but no transaction was started');
		}

		// As in commitTransaction(): the level comes off the stack only once the statement has run,
		// so a failure here cannot silently shift every enclosing level by one.
		//
		// ROLLING BACK TO A SAVEPOINT DOES NOT RELEASE IT in MySQL, but this stack models nesting
		// rather than MySQL's savepoint list: one push per startTransaction(), one pop per commit or
		// rollback. A level that has rolled back is finished either way, and its caller is about to
		// roll back its own.
		$isLost = $this->transactionLost;

		if (count($this->savepointIds) == 1) {
			// The level that started the transaction ends a lost one too ($transactionLost): from here on
			// statements are sent again. The ROLLBACK itself undoes nothing then, and harms nothing.
			$this->transactionLost = false;
		}

		$this->takeBackLevel(end($this->savepointIds), $isLost);

		array_pop($this->savepointIds);

		// The rows queued inside this level are back, so the work that was to follow them must not
		// run. Truncating to the mark discards exactly this level's entries and leaves the parent's
		// intact - the queue's version of rolling back to a savepoint.
		$mark = array_pop($this->afterCommitMarks);

		if ($mark !== NULL) {
			$this->afterCommit = array_slice($this->afterCommit, 0, $mark);
		}

		if (count($this->savepointIds) == 0) {
			$this->tellCacheAgainAfterTransaction();
		}

	}

}

