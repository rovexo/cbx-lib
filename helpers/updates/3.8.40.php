<?php
require __DIR__.'/guard/older_cbx.php';
defined('CB_VALID_ENTRY') or die();

/**
 * Makes `#__configbox_session`.`user_agent` a TEXT column, so a long `User-Agent` header cannot turn a
 * visitor's first request into a 500.
 *
 * THE BUG. `KSession::loadSession()` creates the session row on a visitor's first request and writes
 * `$_SERVER['HTTP_USER_AGENT']` into it verbatim. The column has been `varchar(200)` since 2.6.0
 * created the table, and `KenedoDatabase::connect()` connects in MySQL's strict mode - so a longer
 * header is not cut to fit, it is refused:
 *
 *     Data too long for column 'user_agent' at row 1          (MySQL error 1406)
 *
 * The session cannot be created, so the request dies on the very first page the visitor asked for.
 * The cut-off is exactly 200 characters: a 200-character agent gets its page, a 201-character one
 * gets a 500. Nothing in the error log records it either - a database exception surfacing as the
 * platform's error page leaves no entry - so the only trace is the status in the web server's
 * access log.
 *
 * WHO HITS IT. Not browsers: a current desktop or mobile browser agent runs 110-150 characters. It is
 * the crawlers that append a product token and a URL to a full browser agent:
 *
 *     AdsBot-Google-Mobile        217     Google Ads' mobile landing-page checker
 *     bingbot                     273     sends its whole token twice
 *     meta-externalagent          215     and -webindexer / -externalads, 210-220
 *
 * On the store this was found on, 285 of one day's 419 responses with status 500 were
 * AdsBot-Google-Mobile. That one costs money rather than traffic: Google Ads checks the landing page
 * before it approves an ad, gets the 500 every time, and refuses the campaign - while the store's own
 * visitors see a site that works perfectly, which is what makes it hard to recognise. Desktop AdsBot
 * (50 characters) and Googlebot are under the limit, so it reads as one crawler being singled out.
 *
 * WHY TEXT AND NOT A WIDER VARCHAR. The length of a request header is the caller's choice, so no
 * fixed width is the right one - a wider `varchar` just moves the ceiling, and where that ceiling has
 * to be depends on the web server's own header limit, which differs per server and per config (nginx
 * passes 8 KB on its compiled default, and a host that raises it moves the goalposts again). TEXT
 * holds anything a web server will deliver, which ends the failure rather than making it rarer. Same
 * reasoning as the columns 3.8.3 could not fix with a width.
 *
 * WHY NOT CUT THE VALUE IN KSession. It would also stop the 500, and it is what a writer should do
 * when the column is genuinely bounded. This one is not: the agent is kept for diagnostics, and a
 * truncating writer would quietly throw away the identifying tail of exactly the agents that are
 * interesting - the long ones. The column is the thing that was wrong.
 *
 * WHY NO CHANGE TO 2.6.0's CREATE TABLE, unlike the split 3.8.25 and 3.8.3 made. A new install does
 * not run 2.6.0 - it starts from the `complete/3.6.3_ddl.sql` baseline, which declares the same
 * `varchar(200)` - and every install, new or upgrading, runs this script afterwards. Both paths
 * converge here, so there is nothing a second edit would reach.
 *
 * A TEXT column cannot carry a DEFAULT and does not need one: the INSERT in KSession is the only
 * statement in the codebase that writes this table, and it always supplies the column ('unknown'
 * when the header is absent).
 *
 * COST. Converting to TEXT rebuilds the table. It holds live sessions only - everything older than
 * `KSession::$maxAge` is deleted on the way in - so it is small: 26,937 rows and 13 MB on the store
 * this was found on, converted in seconds.
 *
 * Idempotent: it converts a char-family column and leaves anything already in the TEXT family alone,
 * so an install that has been converted, by this script or by hand, is a no-op.
 *
 * @see KSession::loadSession()   the INSERT this protects
 * @see 2.6.0                     the CREATE TABLE that set the width
 * @see 3.8.3                     the same argument about a width that cannot be right
 */

$db = KenedoPlatform::getDb();

$table = '#__configbox_session';
$column = 'user_agent';

if (ConfigboxUpdateHelper::tableFieldExists($table, $column) == false) {
	// No session table on this install yet; 2.6.0 and the 3.6.3 baseline both create it.
	return;
}

$db->setQuery("SHOW COLUMNS FROM `" . $table . "` LIKE '" . $db->getEscaped($column) . "'");
$existing = $db->loadObject();

if (!$existing) {
	return;
}

$baseType = strtolower(preg_replace('/\(.*$/', '', $existing->Type));

// Already wide enough to hold any header - this script has run, or an admin got there first.
if (in_array($baseType, array('text', 'mediumtext', 'longtext'), true)) {
	return;
}

// Only the char family is ours to convert. Anything else is not what this script was written for.
if (in_array($baseType, array('char', 'varchar', 'tinytext'), true) == false) {
	return;
}

// Spelled out rather than left to the table default: a MODIFY with no CHARACTER SET clause re-derives
// the column's charset from the table's, which is how a column drifts onto a server-dependent
// collation (the trap 3.8.3 exists to clean up).
$charset = ' CHARACTER SET ' . ConfigboxUpdateHelper::TARGET_CHARSET
		 . ' COLLATE ' . ConfigboxUpdateHelper::TARGET_COLLATION;

$db->setQuery("ALTER TABLE `" . $table . "` MODIFY `" . $column . "` TEXT" . $charset . " NOT NULL");
$db->query();
