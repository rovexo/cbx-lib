<?php
defined('CB_VALID_ENTRY') or die();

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

	protected $link;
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
		if (is_a($this->link , 'mysqli') || is_resource($this->link)) {
			mysqli_close($this->link);
		}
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

		$this->link = mysqli_connect( $this->hostname, $this->username, $this->password, $this->database, $this->port, $this->socket );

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
		$this->link->query("SET SESSION $isolationVar = 'REPEATABLE-READ', sql_mode = 'ONLY_FULL_GROUP_BY,STRICT_TRANS_TABLES,NO_ZERO_IN_DATE,NO_ZERO_DATE,ERROR_FOR_DIVISION_BY_ZERO,NO_ENGINE_SUBSTITUTION', group_concat_max_len = 20000, time_zone = '+00:00'");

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
		return mysqli_real_escape_string($this->link, (string)$text);
	}

	public function getQuoted($text) {
		return '`'.$text.'`';
	}

	public function getErrorNum() {
		return mysqli_errno($this->link);
	}

	public function getErrorMsg() {
		return mysqli_error($this->link);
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
	 *         SELECT * FROM #__configbox_questions
	 *         WHERE product_id = :productId AND published = :published
	 *     ", array('productId' => $productId, 'published' => 1));
	 *     $questions = $db->loadObjectList();
	 *
	 * Positional placeholders (a single scalar is treated as a one-element list):
	 *
	 *     $db->setPreparedQuery("UPDATE #__configbox_products SET title = ? WHERE id = ?", array($title, $id));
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
	 * @return bool|mysqli_result
	 * @throws Exception if the query went bad (or no query was set)
	 * @see KenedoDatabase::setQuery, KenedoDatabase::setPreparedQuery
	 */
	public function query() {

		// Return false if there is no query
		if (!$this->query) {
			throw new Exception('Query called, but no query set with setQuery().');
		}

		$this->refuseAfterLostTransaction();

		// Replace the table prefix
		$query = str_replace('#__', $this->prefix, $this->query);

		// Increment the query count
		$this->queryCount++;

		$startTime = microtime(true);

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
			try {
				$this->result = mysqli_query($this->link, $query, MYSQLI_STORE_RESULT);
			}
			catch (mysqli_sql_exception $e) {
				$this->recordQueryFailure($query, $e->getCode(), $e->getMessage());
				$this->noteLostTransaction($e->getCode());
				throw $e;
			}
		}

		// If it's a query that returns no result set, then log it right here
		if ($this->result === true) {
			$this->addQueryListItem($startTime);
		}

		// Log failed queries including the caller
		if ($this->result === false) {
			$this->handleQueryFailure($query, $this->getErrorNum(), $this->getErrorMsg());
		}

		return $this->result;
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
			if (empty($line['class']) || $line['class'] != __CLASS__ ) {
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

		return $logEntry;

	}

	/**
	 * Runs the current query as a mysqli prepared statement. Internal - set your query up with
	 * setPreparedQuery() (or setQuery() with $params) and call query() or any load*() method.
	 *
	 * @param string $query SQL with placeholders, prefix already replaced
	 * @param array $params The values to bind
	 * @return bool|mysqli_result true for statements without a result set, mirroring mysqli_query()
	 * @throws Exception on prepare/execute failure (logged like any failed query) or bad parameters
	 */
	protected function executePrepared($query, $params) {

		if (!function_exists('mysqli_stmt_get_result')) {
			throw new Exception('Prepared queries need the mysqlnd driver (mysqli_stmt_get_result() is missing in this PHP build). Use the classic setQuery() path on this host.');
		}

		list($sql, $values) = $this->compilePreparedQuery($query, $params);

		$stmt = NULL;
		$result = false;

		// The global mysqli report mode differs by host platform (Joomla and WordPress switch it
		// off, Magento and standalone keep PHP's strict default, which THROWS instead of returning
		// false). Handle both, so a failed prepared query always takes the same logged path as a
		// failed classic query.
		try {

			$stmt = mysqli_prepare($this->link, $sql);

			if ($stmt === false) {
				$this->handleQueryFailure($sql, mysqli_errno($this->link), mysqli_error($this->link), $params);
			}

			if (count($values)) {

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

				$stmt->bind_param($types, ...$values);
			}

			if ($stmt->execute() === false) {
				$this->handleQueryFailure($sql, $stmt->errno, $stmt->error, $params);
			}

			$result = $stmt->get_result();

			if ($result === false) {

				if ($stmt->errno) {
					$this->handleQueryFailure($sql, $stmt->errno, $stmt->error, $params);
				}

				// A statement without a result set (INSERT, UPDATE, DELETE, DDL) - mirror mysqli_query()
				$result = true;
			}

			// Capture the stmt-level counters before the statement closes - the connection-level
			// ones do not reliably cover prepared statements
			$this->lastStmtAffectedRows = $stmt->affected_rows;
			$this->lastStmtInsertId = $stmt->insert_id;

		}
		catch (mysqli_sql_exception $e) {
			$this->handleQueryFailure($sql, $e->getCode(), $e->getMessage(), $params);
		}
		finally {
			if ($stmt instanceof mysqli_stmt) {
				$stmt->close();
			}
		}

		return $result;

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
		return mysqli_affected_rows($this->link);
	}

	public function getReturnedRows() {
		return mysqli_num_rows($this->result);
	}

	protected function addQueryListItem($startTime) {
		// The list is read by exactly one consumer, the configurator page's makeSelection response,
		// so on the command line nothing ever reads it - while a migration issues tens of thousands of
		// statements, each of which would take a debug_backtrace() and keep its SQL text in memory here.
		if (PHP_SAPI === 'cli') {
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
		if ($row = mysqli_fetch_row( $res )) {
			$ret = $row[0];
		}
		mysqli_free_result( $res );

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

		$count = mysqli_num_rows($res);

		mysqli_free_result( $res );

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
			while ($row = mysqli_fetch_assoc($res)) {
				if ($valueField !== null) {
					$array[$row[$indexField]] = $row[$valueField];
				} else {
					$array[$row[$indexField]] = reset($row);
				}
			}
		}
		else {
			while ($row = mysqli_fetch_row($res)) {
				if (!empty($valueField)) {
					$array[] = $row[$valueField];
				} else {
					$array[] = $row[0];
				}
			}
		}

		mysqli_free_result($res);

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

		if ($array = mysqli_fetch_assoc( $res )) {
			$ret = $array;
		}
		mysqli_free_result( $res );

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

		while ($row = mysqli_fetch_assoc( $res )) {
			if ($indexField) {
				$array[$row[$indexField]] = $row;
			} else {
				$array[] = $row;
			}
		}
		mysqli_free_result( $res );

		$this->addQueryListItem($start);
		return $array;
	}

	/**
	 * @param class-string $class
	 * @return object
	 */
	public function loadObject($class = 'KenedoObject') {

		$start = microtime(true);

		$res = $this->query();
		$ret = null;

		if ($object = mysqli_fetch_object( $res, $class )) {
			$ret = $object;
		}
		mysqli_free_result( $res );

		$this->addQueryListItem($start);
		return $ret;
	}

	/**
	 * @param string $indexField The column for writing the list's array keys. No key field gets you a numeric array.
	 * @param class-string $class Defaults to KenedoObject
	 * @return object[]
	 */
	public function loadObjectList($indexField = '', $class = 'KenedoObject') {

		$start = microtime(true);

		$res = $this->query();
		$array = array();

		while ($row = mysqli_fetch_object( $res , $class)) {
			if ($indexField) {
				$array[$row->$indexField] = $row;
			} else {
				$array[] = $row;
			}
		}
		mysqli_free_result( $res );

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

		if ($row = mysqli_fetch_row( $res )) {
			$ret = $row;
		}
		mysqli_free_result( $res );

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

		while ($row = mysqli_fetch_row( $res )) {
			if ($indexField !== null) {
				$array[$row[$indexField]] = $row;
			} else {
				$array[] = $row;
			}
		}
		mysqli_free_result( $res );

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
		return mysqli_insert_id( $this->link );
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
		$this->setPreparedQuery($query, array(
			'tableName'=>str_replace('#__', $this->prefix, $table),
			'schemaName'=>$this->database,
		));
		$info = $this->loadAssocList('COLUMN_NAME');

		return $info;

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
	 * Starts a transaction (or creates a SAVEPOINT if a transaction runs already)
	 */
	public function startTransaction() {

		if (count($this->savepointIds) == 0) {
			$this->setQuery('START TRANSACTION');
			$this->query();
			$savePointId = '';
		}
		else {
			$savePointId = $this->getNewSavepointId();
			$this->setQuery('SAVEPOINT '.$savePointId);
			$this->query();
		}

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

		if ($isOutermost) {
			$this->setQuery('COMMIT');
			$this->query();
		}
		else {
			$this->setQuery('RELEASE SAVEPOINT ' . end($this->savepointIds));
			$this->query();
		}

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
		if (count($this->savepointIds) == 1) {
			// The level that started the transaction ends a lost one too ($transactionLost): from here on
			// statements are sent again. The ROLLBACK itself undoes nothing then, and harms nothing.
			$this->transactionLost = false;
			$this->setQuery('ROLLBACK');
			$this->query();
		}
		elseif ($this->transactionLost) {
			// The savepoint went with the transaction: nothing to send, the level just closes
		}
		else {
			try {
				$this->setQuery('ROLLBACK TO SAVEPOINT ' . end($this->savepointIds));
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

		array_pop($this->savepointIds);

		// The rows queued inside this level are back, so the work that was to follow them must not
		// run. Truncating to the mark discards exactly this level's entries and leaves the parent's
		// intact - the queue's version of rolling back to a savepoint.
		$mark = array_pop($this->afterCommitMarks);

		if ($mark !== NULL) {
			$this->afterCommit = array_slice($this->afterCommit, 0, $mark);
		}

	}

}

