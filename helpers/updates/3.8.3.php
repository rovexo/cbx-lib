<?php
require __DIR__.'/guard/older_cbx.php';
defined('CB_VALID_ENTRY') or die();

/**
 * Normalizes every CBX table to ConfigboxUpdateHelper::TARGET_CHARSET / TARGET_COLLATION
 * (utf8mb4 / utf8mb4_unicode_ci).
 *
 * Why this is needed at all: the fresh-install path already normalizes (installFresh runs the same
 * pass right after the collation-free baseline DDL), but the INCREMENTAL path never did. Four update
 * scripts - 3.7.2, 3.7.5, 3.7.6 and 3.7.7 - created their tables with `DEFAULT CHARSET=utf8mb4` and
 * no COLLATE clause. That is the trap: naming the charset but not the collation does NOT inherit the
 * database's collation, it takes the CHARSET's server-dependent default - utf8mb4_0900_ai_ci on
 * MySQL 8, utf8mb4_general_ci on 5.7, uca1400_ai_ci on new MariaDB. So the six chat-advisor and AI
 * config tables ended up on a different collation from the other ~64, on every install that came
 * through the update chain AND on every fresh install (the baseline is 3.6.3, so those scripts run
 * afterwards either way).
 *
 * Mixed collations are not cosmetic: joining or comparing a column across two of them fails outright
 * with "Illegal mix of collations", and it only shows up once someone writes the query that spans
 * them. Those four scripts now carry an explicit COLLATE, which keeps new installs clean; this script
 * is what repairs the installs that already ran them.
 *
 * Idempotent by construction: getNonConformingCharsetTables() returns only tables that actually
 * deviate (in their default OR in any text column), so on a conforming DB this is a no-op that
 * touches nothing. Each table is converted in its own guarded step, so a failure part-way through
 * leaves the rest re-runnable.
 */

$db = KenedoPlatform::getDb();

foreach (ConfigboxUpdateHelper::getNonConformingCharsetTables() as $tableName) {

	try {
		ConfigboxUpdateHelper::convertTableToTargetCharset($tableName);
	}
	catch (Exception $e) {
		// One unconvertible table must not freeze the whole update chain - a row whose data does not
		// survive the conversion, or an index that would exceed the key-length limit, is a site-
		// specific problem for the admin to look at, not a reason to block every later migration.
		// The dashboard's charset health check and the admin charset fixer both keep reporting it,
		// and re-running this conversion from there is safe.
		KLog::log('Could not convert table "'.$tableName.'" to '.ConfigboxUpdateHelper::TARGET_CHARSET.'/'
			.ConfigboxUpdateHelper::TARGET_COLLATION.': '.$e->getMessage(), 'upgrade_errors');
	}

}
