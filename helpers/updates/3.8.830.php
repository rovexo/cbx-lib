<?php
require __DIR__.'/guard/older_cbx.php';
defined('CB_VALID_ENTRY') or die();
/**
 * 3.8.830 - the table of the parts (materials lists) is named `cbx_bom_parts`, not `cbx_parts`.
 *
 * The list of new names (compat/table-names.php) said `cbx_parts` for `configbox_parts` at first: one letter from
 * `cbx_party`, the parties of Commerce. It says `cbx_bom_parts` now. A database that 3.8.800 renames from here on
 * gets that name at once and has nothing to do here. A database that was renamed with the earlier list - no
 * release had it, only development sites of the branch - has a table `cbx_parts`: it is renamed, with the same
 * short wait and the same tries as in 3.8.800. Foreign keys follow the table; a foreign key or index with `parts`
 * in a name somebody gave keeps its name.
 *
 * The two names are handed over without the installation's prefix and without the placeholder for it: the service
 * names the tables as the database has them and sends its statements as written, so nothing is translated on the
 * way. The earlier name is in no list: a statement that still says it is not translated.
 *
 * Can run again: with no table under the earlier name there is nothing to do; with both there nothing is renamed
 * and the log says so. The work: Rovexo\CbxCore\Framework\Updates\TableRename::correct().
 *
 * (Numbered against every branch and worktree on 2026-12-26: 3.8.820 was the highest of this branch, 3.8.840 and
 * above belong to other branches. A site whose database is past 3.8.830 already never runs this script.)
 */
\Rovexo\CbxCore\Cbx::get(\Rovexo\CbxCore\Framework\Updates\TableRename::class)->correct(array('cbx_parts' => 'cbx_bom_parts'));
