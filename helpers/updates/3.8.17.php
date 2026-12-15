<?php
defined('CB_VALID_ENTRY') or die();

/**
 * 3.8.17 - API token scopes move from read / write / admin to <area>:<level>.
 *
 * Two things, both idempotent:
 *
 * 1. `scopes` grows from VARCHAR(255) to VARCHAR(512). A token holding every grantable scope is about
 *    220 characters under the new vocabulary - it fit, barely, and the next area added would have
 *    truncated silently on a full-width token. Guarded by reading the current length, so a re-run is a
 *    no-op.
 *
 * 2. Every stored token's scopes are rewritten through ConfigboxApiTokenHelper::normaliseScopes(),
 *    which expands the legacy names to their equivalents and passes new-vocabulary names through
 *    unchanged. So a row already migrated is rewritten to itself, and a row that mixes old and new
 *    (a token minted with an alias after the code landed) comes out clean.
 *
 *    The mapping is the one expandLegacyScopes() documents: `read` becomes every read scope,
 *    `write` becomes catalog:write PLUS code:write (a `write` token could author PHP calculations,
 *    and keeping that is what makes the migration lossless), `admin` becomes the four store-running
 *    writes. Nothing is narrowed here - that is an admin's decision, not a migration's - but the log
 *    line names every token that came out holding code:write, because most of them should not.
 *
 * A token that was `write` without `read` widens slightly: catalog:write now covers catalog:read. That
 * is rule 1 of the vocabulary working as intended, and it is logged for the same reason.
 */

$db = KenedoPlatform::getDb();

// 1. The column. SHOW COLUMNS rather than information_schema, so the `#__` placeholder does the
// prefix work and nothing here has to know the real one.
$db->setQuery("SHOW COLUMNS FROM `#__configbox_api_tokens` LIKE 'scopes'");
$column = $db->loadAssoc();
$length = 0;

if ($column && isset($column['Type']) && preg_match('/^varchar\((\d+)\)/i', $column['Type'], $match)) {
	$length = (int) $match[1];
}

if ($length > 0 && $length < 512) {
	$db->setQuery("ALTER TABLE `#__configbox_api_tokens` MODIFY `scopes` VARCHAR(512) NOT NULL DEFAULT 'catalog:read'");
	$db->query();
}

// 2. The rows.
$db->setQuery("SELECT `id`, `name`, `scopes` FROM `#__configbox_api_tokens`");
$rows = $db->loadObjectList();

$rewritten = 0;
$withCode  = array();

foreach ($rows as $row) {

	$before = array_values(array_filter(array_map('trim', explode(',', (string) $row->scopes))));

	try {
		$after = ConfigboxApiTokenHelper::normaliseScopes($before);
	}
	catch (Exception $e) {
		// A row this cannot read (an empty scope list, or a name that was never valid) is left as it
		// is and named in the log. It could not authenticate anything before either.
		KLog::log('3.8.17: token #'.$row->id.' ("'.$row->name.'") has scopes that cannot be migrated: "'.$row->scopes.'" - '.$e->getMessage(), 'upgrade_errors');
		continue;
	}

	$afterString = implode(',', $after);

	if ($afterString === (string) $row->scopes) {
		continue;
	}

	$db->setQuery("UPDATE `#__configbox_api_tokens` SET `scopes` = '".$db->getEscaped($afterString)."' WHERE `id` = ".(int) $row->id);
	$db->query();

	$rewritten++;

	if (in_array(ConfigboxApiTokenHelper::scope(ConfigboxApiTokenHelper::AREA_CODE, ConfigboxApiTokenHelper::LEVEL_WRITE), $after, true)) {
		$withCode[] = '#'.$row->id.' "'.$row->name.'"';
	}

}

if ($rewritten) {
	KLog::log('3.8.17: rewrote the scopes of '.$rewritten.' API token(s) to the area:level vocabulary.', 'debug');
}

if ($withCode) {
	// A warning, not debug: this is the one line of the migration an admin should act on, and debug
	// lines are dropped unless debug mode is on.
	KLog::log('3.8.17: these tokens now hold code:write because they were minted with the legacy "write" scope, which included PHP calculations. Revoke it from any that do not need it: '.implode(', ', $withCode), 'warning');
}
