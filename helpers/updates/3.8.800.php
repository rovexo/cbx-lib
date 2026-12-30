<?php
require __DIR__.'/guard/older_cbx.php';
defined('CB_VALID_ENTRY') or die();
/**
 * 3.8.800 - the component's tables get their new names: `#__configbox_...` and `#__cbcheckout_...` become `#__cbx_...`.
 *
 * - The pairs are the list in compat/table-names.php (125) and the store's own in <customization>/database/table_names.php.
 *   A store's table that is in neither keeps its name.
 * - One RENAME TABLE for all of them; foreign keys follow. Nothing is dropped, no row is moved.
 * - A small table stays under `#__configbox_system_vars` for releases from before this script: it keeps them from
 *   installing a new store beside the data.
 * - From here on a statement may say either name of a table: the database class sends the one the database has
 *   (Rovexo\CbxCore\Framework\Database\TableNames). Scripts below this one go on running as they were written.
 *
 * - A view of the store that names a renamed table is made again with the new names (CREATE OR REPLACE, all else as
 *   it was). One the server refuses, and a trigger whose statements name a renamed table by its old name, are
 *   reported and left: in the upgrade log, in what configbox:migrate prints and on the dashboard.
 *
 * Can run again from any state: all old, all new, some of each. It stops, with nothing renamed, when a table is there
 * under both names with rows in both, or when the tables stay busy.
 * The work and its reasons: Rovexo\CbxCore\Framework\Updates\TableRename. Notes: docs/internal/modernization/table-rename.md.
 *
 * (Numbered against every branch and worktree on 2026-12-26: the highest was 3.8.790. A table made by a script above
 * this one is named `#__cbx_...` from the start and never enters the list.)
 */
\Rovexo\CbxCore\Cbx::get(\Rovexo\CbxCore\Framework\Updates\TableRename::class)->run(basename(__FILE__, '.php'));
