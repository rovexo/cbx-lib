<?php
require __DIR__.'/guard/older_cbx.php';
/**
 * Update 3.6.4 — store RAL colour selections as the bare code.
 *
 * A RAL colour picker stored its selection as the string "RAL 1000". Every consumer of a selection
 * reads it as a NUMBER — the calculation engine does floatval($selection) when a question feeds a
 * matrix axis or a formula term, and rules compare the same way. floatval('RAL 1000') is 0, so a RAL
 * question has been worth exactly nothing in every calculation and rule it took part in, silently:
 * no error, just a colour that always reads as zero. It also made the type unusable as a matrix axis,
 * because every colour collapsed onto the same coordinate.
 *
 * The colour codes are already numbers (1000 … 9023). Storing the code on its own makes a RAL
 * question behave like any other numeric question everywhere at once. The 'RAL ' prefix was never
 * data — it is presentation, and the question view adds it back for display, so nothing the customer
 * or the shop owner looks at changes.
 *
 * WHAT IS REWRITTEN, and what deliberately is not:
 *
 *   #__configbox_cart_position_configurations.selection   live configurations — rewritten. These are
 *                                                         re-priced on every render, so they must be
 *                                                         readable by the engine.
 *   #__cbcheckout_order_configurations.value              frozen orders — rewritten. `value` is the
 *                                                         raw selection; anything that recalculates
 *                                                         or reports on an order reads it as a number.
 *   #__cbcheckout_order_configurations.output_value       NOT touched. That column is the human
 *                                                         readable text of what was ordered, so
 *                                                         "RAL 1000" is correct there and rewriting it
 *                                                         would alter what past orders say.
 *   #__configbox_questions.default_value                  rewritten, same reason as the live selections.
 *
 * Matched with a LIKE on the prefix rather than by question type: the cart and order tables are also
 * written by imports and by older code paths, and a value that starts with "RAL " followed by digits
 * is unambiguous. The question view tolerates the old form anyway, so a row this misses still works.
 */
defined('CB_VALID_ENTRY') or die();

$db = KenedoPlatform::getDb();

/**
 * Strips the prefix off every value in a column that still carries it.
 *
 * Idempotent by construction: it only touches rows that still match "RAL <digits>", so a re-run after
 * a partial failure (there is no transaction around an update script) finds nothing left to do. The
 * TRIM handles "RAL  1000" and the LIKE keeps it off anything that merely mentions RAL in free text.
 *
 * @param string $table
 * @param string $column
 */
$stripRalPrefix = function($table, $column) use ($db) {

	if (ConfigboxUpdateHelper::tableExists($table) == false) {
		return;
	}

	if (ConfigboxUpdateHelper::tableFieldExists($table, $column) == false) {
		return;
	}

	$quotedColumn = $db->getQuoted($column);

	$query = "
	UPDATE " . $db->getQuoted($table) . "
	SET " . $quotedColumn . " = TRIM(SUBSTRING(" . $quotedColumn . ", 4))
	WHERE " . $quotedColumn . " REGEXP '^RAL[[:space:]]+[0-9]+$'";

	$db->setQuery($query);
	$db->query();

};

$stripRalPrefix('#__configbox_cart_position_configurations', 'selection');
$stripRalPrefix('#__cbcheckout_order_configurations', 'value');
$stripRalPrefix('#__configbox_questions', 'default_value');
