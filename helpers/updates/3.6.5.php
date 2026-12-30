<?php
require __DIR__.'/guard/older_cbx.php';
defined('CB_VALID_ENTRY') or die();

/**
 * Update 3.6.5 — bring the columns in line with the property definitions.
 *
 * The property definitions became the authoritative description of storage (each KenedoProperty type
 * now declares a column type, and a definition overrides it where the column genuinely differs). This
 * script closes the remaining gap in the other direction: columns whose type was an accident of
 * history rather than a decision.
 *
 * WHAT IT NORMALISES, and why each is safe:
 *
 *   varchar(N) -> varchar(255)    plain text columns, unified at one width instead of a dozen
 *                                 arbitrary ones. Not wider: utf8mb4 charges 4 bytes per character,
 *                                 so varchar(1000) would cost 4000 bytes of the 65535-byte row limit
 *                                 and the wide tables cannot fit that.
 *   varchar(N) -> varchar(50)     dropdown columns. A dropdown stores one of its own choice keys,
 *                                 which are short tokens; 50 fits every key in use.
 *   varchar(N) -> varchar(100)    pseudo-join columns (template folder / connector names).
 *   int        -> varchar(1)      booleans. ConfigBox stores booleans as varchar(1) throughout - the
 *                                 indexed `published` columns already do - and these were the
 *                                 stragglers still sitting on int.
 *   varchar    -> TEXT            the serialised price-override blobs, which outgrew varchar(1024).
 *   int        -> int unsigned    three `ordering` columns that were the only signed ones.
 *   varchar    -> decimal(20,8)   the question min/max bounds, which are numbers that were
 *                                 stored as text. Non-numeric values are nulled first.
 *
 * WHAT IT DELIBERATELY DOES NOT TOUCH:
 *
 *   - Indexed columns. varchar(1000) in utf8mb4 is 4000 bytes, past InnoDB's 3072-byte key limit, so
 *     widening an indexed column would fail outright - and narrowing one that backs a UNIQUE key
 *     (order_number, the payment transaction key) would risk the constraint. Those columns keep their
 *     width and say so with an explicit 'dataType' in the property definition instead.
 *   - Any column that would have to NARROW below the data it holds. The two narrowings here
 *     (question_type 64->50, layoutname 128->100) are checked against the real data first and skipped
 *     with a log line if anything would not fit.
 *   - Nullability. Every ALTER preserves the column's existing NULL/NOT NULL and default, because
 *     changing that is a behaviour change, not a type normalisation.
 *   - A column that holds a foreign key of its own. No stock column in the list does, so it is a column
 *     a site retyped and keyed to its own table; it is skipped with a log line, since forcing the stock
 *     type onto it would fail against the key and freeze the updates.
 *
 * IDEMPOTENCE. Every column is read back from information_schema first and skipped when it already has
 * the target type, so a re-run after a partial failure is a no-op for what already applied. There is no
 * transaction around an update script, which is exactly why this is done per column rather than in one
 * batch.
 *
 * @see docs/technical/com_configbox_type_generation.md  where the target types come from
 */

$db = KenedoPlatform::getDb();

/**
 * Target column type per table. Generated from the property definitions and verified against the live
 * schema; the trailing comment on each line is the type the column had when this script was written.
 */
$targets = array(
	'#__cbx_address' => array(
		'city' => 'varchar(255)',                              // was varchar(255)
		'email' => 'varchar(255)',                             // was varchar(255)
		'label' => 'varchar(255)',                             // was varchar(64)
		'line1' => 'varchar(255)',                             // was varchar(255)
		'line2' => 'varchar(255)',                             // was varchar(255)
		'organization' => 'varchar(255)',                      // was varchar(255)
		'phone' => 'varchar(255)',                             // was varchar(64)
		'postal_code' => 'varchar(255)',                       // was varchar(32)
		'recipient_name' => 'varchar(255)',                    // was varchar(255)
		'subdivision_code' => 'varchar(255)',                  // was varchar(6)
		'tax_id' => 'varchar(255)',                            // was varchar(64)
		'tax_id_type' => 'varchar(50)',                         // was varchar(32)
	),
	'#__cbx_order' => array(
		'import_batch_id' => 'varchar(255)',                   // was varchar(40)
		'paid' => 'varchar(1)',                                 // was tinyint(1)
	),
	'#__cbx_order_line' => array(
		'override_reason' => 'varchar(255)',                   // was varchar(255)
		'tax_behavior' => 'varchar(50)',                        // was varchar(12)
		'tax_category' => 'varchar(255)',                      // was varchar(64)
		'tax_status' => 'varchar(50)',                          // was varchar(16)
		'taxability_reason' => 'varchar(255)',                 // was varchar(64)
	),
	'#__cbx_order_line_config' => array(
		'show_in_overviews' => 'varchar(1)',                    // was tinyint(1)
	),
	'#__cbx_order_tax_rate' => array(
		'jurisdiction' => 'varchar(255)',                      // was varchar(64)
		'tax_name' => 'varchar(255)',                          // was varchar(64)
	),
	'#__cbx_party' => array(
		'display_name' => 'varchar(255)',                      // was varchar(255)
		'email' => 'varchar(255)',                             // was varchar(255)
		'first_name' => 'varchar(255)',                        // was varchar(255)
		'is_anonymous' => 'varchar(1)',                         // was tinyint(1)
		'last_name' => 'varchar(255)',                         // was varchar(255)
		'phone' => 'varchar(255)',                             // was varchar(64)
		'tax_id' => 'varchar(255)',                            // was varchar(64)
		'tax_id_type' => 'varchar(50)',                         // was varchar(32)
	),
	'#__cbx_party_relationship' => array(
		'is_primary' => 'varchar(1)',                           // was tinyint(1)
		'relation' => 'varchar(50)',                            // was varchar(32)
	),
	'#__cbx_payment_provider' => array(
		'test_mode' => 'varchar(1)',                            // was tinyint(1)
		'title' => 'varchar(255)',                             // was varchar(255)
	),
	'#__cbx_quote' => array(
		'discount_reason' => 'varchar(255)',                   // was varchar(255)
	),
	'#__cbx_quote_line' => array(
		'override_reason' => 'varchar(255)',                   // was varchar(255)
		'tax_behavior' => 'varchar(50)',                        // was varchar(12)
		'tax_category' => 'varchar(255)',                      // was varchar(64)
		'tax_status' => 'varchar(50)',                          // was varchar(16)
		'taxability_reason' => 'varchar(255)',                 // was varchar(64)
	),
	'#__cbx_quote_line_config' => array(
		'show_in_overviews' => 'varchar(1)',                    // was tinyint(1)
	),
	'#__cbx_quote_tax_rate' => array(
		'jurisdiction' => 'varchar(255)',                      // was varchar(64)
		'tax_name' => 'varchar(255)',                          // was varchar(64)
	),
	'#__configbox_answers' => array(
		'assignment_custom_1' => 'varchar(255)',               // was varchar(255)
		'assignment_custom_2' => 'varchar(255)',               // was varchar(255)
		'assignment_custom_3' => 'varchar(255)',               // was varchar(255)
		'assignment_custom_4' => 'varchar(255)',               // was varchar(255)
		'default' => 'varchar(1)',                              // was int unsigned
		'desc_display_method' => 'varchar(50)',                 // was varchar(16)
		'display_while_disabled' => 'varchar(50)',              // was varchar(16)
		'internal_name' => 'varchar(255)',                     // was varchar(63)
		'option_custom_1' => 'varchar(255)',                   // was varchar(255)
		'option_custom_2' => 'varchar(255)',                   // was varchar(255)
		'option_custom_3' => 'varchar(255)',                   // was varchar(255)
		'option_custom_4' => 'varchar(255)',                   // was varchar(255)
		'option_image' => 'varchar(255)',                      // was varchar(200)
		'option_picker_image' => 'varchar(255)',               // was varchar(255)
		'price_calculation_overrides' => 'text',                // was varchar(1024)
		'price_overrides' => 'text',                            // was varchar(1024)
		'price_recurring_calculation_overrides' => 'text',      // was varchar(1024)
		'price_recurring_overrides' => 'text',                  // was varchar(1024)
		'shapediver_choice_value' => 'varchar(255)',           // was varchar(512)
		'visualization_image' => 'varchar(255)',               // was varchar(255)
	),
	'#__configbox_calculation_matrices' => array(
		'column_type' => 'varchar(255)',                       // was varchar(16)
		'lookup_value' => 'varchar(50)',                        // was int
		'row_type' => 'varchar(255)',                          // was varchar(16)
	),
	'#__configbox_calculations' => array(
		'name' => 'varchar(255)',                              // was varchar(200)
		'type' => 'varchar(50)',                                // was varchar(10)
	),
	'#__configbox_cities' => array(
		'city_name' => 'varchar(255)',                         // was varchar(200)
		'ordering' => 'int unsigned',                           // was int
	),
	'#__configbox_connectors' => array(
		'after_system' => 'varchar(1)',                         // was int unsigned
		'file' => 'varchar(255)',                              // was varchar(500)
		'name' => 'varchar(255)',                              // was varchar(100)
	),
	'#__configbox_counties' => array(
		'county_name' => 'varchar(255)',                       // was varchar(200)
		'ordering' => 'int unsigned',                           // was int
	),
	'#__configbox_countries' => array(
		'country_3_code' => 'varchar(255)',                    // was varchar(3)
	),
	'#__configbox_currencies' => array(
		'base' => 'varchar(1)',                                 // was int
		'default' => 'varchar(1)',                              // was int
		'symbol' => 'varchar(255)',                            // was varchar(10)
	),
	'#__configbox_examples' => array(
		'ordering' => 'int unsigned',                           // was int
		'published' => 'varchar(1)',                            // was int unsigned
	),
	'#__configbox_lists' => array(
		'layoutname' => 'varchar(100)',                         // was varchar(128)
		'product_sorting' => 'varchar(50)',                     // was varchar(1)
	),
	'#__configbox_notifications' => array(
		'name' => 'varchar(255)',                              // was varchar(40)
		'send_customer' => 'varchar(1)',                        // was int
		'send_manager' => 'varchar(1)',                         // was int
	),
	'#__configbox_pages' => array(
		'css_classes' => 'varchar(255)',                       // was varchar(255)
	),
	'#__configbox_payment_methods' => array(
		'connector_name' => 'varchar(100)',                     // was varchar(50)
	),
	'#__configbox_product_detail_panes' => array(
		'css_classes' => 'varchar(255)',                       // was varchar(255)
		'heading_icon_filename' => 'varchar(255)',             // was varchar(30)
	),
	'#__configbox_products' => array(
		'baseimage' => 'varchar(255)',                         // was varchar(100)
		'baseprice_overrides' => 'text',                        // was varchar(1024)
		'baseprice_recurring_overrides' => 'text',              // was varchar(1024)
		'enable_reviews' => 'varchar(50)',                      // was varchar(1)
		'external_reviews_id' => 'varchar(255)',               // was varchar(200)
		'page_nav_block_on_missing_selections' => 'varchar(50)',// was varchar(1)
		'page_nav_cart_button_last_page_only' => 'varchar(50)', // was varchar(1)
		'page_nav_show_buttons' => 'varchar(50)',               // was varchar(1)
		'page_nav_show_tabs' => 'varchar(50)',                  // was varchar(1)
		'pm_recurring_expand_categories' => 'varchar(50)',      // was int
		'pm_recurring_show_cart_button' => 'varchar(50)',       // was varchar(1)
		'pm_recurring_show_categories' => 'varchar(50)',        // was int
		'pm_recurring_show_overview' => 'varchar(50)',          // was int
		'pm_recurring_show_prices' => 'varchar(50)',            // was int
		'pm_recurring_show_questionprices' => 'varchar(50)',    // was int
		'pm_recurring_show_questions' => 'varchar(50)',         // was int
		'pm_recurring_show_taxes' => 'varchar(50)',             // was varchar(1)
		'pm_regular_expand_categories' => 'varchar(50)',        // was int
		'pm_regular_show_cart_button' => 'varchar(50)',         // was varchar(1)
		'pm_regular_show_categories' => 'varchar(50)',          // was int
		'pm_regular_show_overview' => 'varchar(50)',            // was int
		'pm_regular_show_prices' => 'varchar(50)',              // was int
		'pm_regular_show_questionprices' => 'varchar(50)',      // was int
		'pm_regular_show_questions' => 'varchar(50)',           // was int
		'pm_regular_show_taxes' => 'varchar(50)',               // was varchar(1)
		'pm_show_delivery_options' => 'varchar(50)',            // was varchar(1)
		'pm_show_net_in_b2c' => 'varchar(50)',                  // was varchar(1)
		'pm_show_payment_options' => 'varchar(50)',             // was varchar(1)
		'pm_show_regular_first' => 'varchar(50)',               // was int
		'prod_image' => 'varchar(255)',                        // was varchar(50)
		'product_detail_panes_method' => 'varchar(50)',         // was varchar(16)
		'product_details_page_type' => 'varchar(50)',           // was varchar(16)
		'sku' => 'varchar(255)',                               // was varchar(60)
		'visualization_type' => 'varchar(50)',                  // was varchar(16)
	),
	'#__configbox_questions' => array(
		'maxval' => 'decimal(20,8)',                            // was varchar(255) - a numeric bound stored as text
		'minval' => 'decimal(20,8)',// was varchar(255) - a numeric bound stored as text
		'asproducttitle' => 'varchar(1)',                       // was int unsigned
		'behavior_on_activation' => 'varchar(50)',              // was varchar(16)
		'behavior_on_changes' => 'varchar(50)',                 // was varchar(16)
		'behavior_on_inconsistency' => 'varchar(50)',           // was varchar(32)
		'calendar_first_day' => 'varchar(50)',                  // was varchar(10)
		'calendar_validation_type_max' => 'varchar(50)',        // was varchar(16)
		'calendar_validation_type_min' => 'varchar(50)',        // was varchar(16)
		'desc_display_method' => 'varchar(50)',                 // was varchar(1)
		'display_while_disabled' => 'varchar(50)',              // was varchar(16)
		'el_image' => 'varchar(255)',                          // was varchar(100)
		'input_restriction' => 'varchar(50)',                   // was varchar(16)
		'internal_name' => 'varchar(255)',                     // was varchar(255)
		'question_css_classes' => 'varchar(255)',              // was varchar(100)
		'question_custom_1' => 'varchar(255)',                 // was varchar(255)
		'question_custom_2' => 'varchar(255)',                 // was varchar(255)
		'question_custom_3' => 'varchar(255)',                 // was varchar(255)
		'question_custom_4' => 'varchar(255)',                 // was varchar(255)
		'question_type' => 'varchar(50)',                       // was varchar(64)
		'required' => 'varchar(1)',                             // was int
		'set_max_value' => 'varchar(50)',                       // was varchar(16)
		'set_min_value' => 'varchar(50)',                       // was varchar(16)
		'shapediver_parameter_id' => 'varchar(255)',           // was varchar(255)
		'show_in_overview' => 'varchar(1)',                     // was int
		'text_calcmodel' => 'varchar(1)',                       // was int
		'title_display' => 'varchar(50)',                       // was varchar(16)
		'upload_extensions' => 'varchar(255)',                 // was varchar(255)
		'upload_mime_types' => 'varchar(255)',                 // was varchar(255)
		'validate' => 'varchar(1)',                             // was int
	),
	'#__configbox_reviews' => array(
		'name' => 'varchar(255)',                              // was varchar(100)
	),
	'#__configbox_salutations' => array(
		'gender' => 'varchar(50)',                              // was varchar(1)
	),
	'#__configbox_states' => array(
		'custom_1' => 'varchar(255)',                          // was varchar(255)
		'custom_2' => 'varchar(255)',                          // was varchar(255)
		'custom_3' => 'varchar(255)',                          // was varchar(255)
		'custom_4' => 'varchar(255)',                          // was varchar(255)
		'name' => 'varchar(255)',                              // was varchar(50)
	),
	'#__configbox_tax_classes' => array(
		'id_external' => 'varchar(255)',                       // was varchar(100)
		'title' => 'varchar(255)',                             // was varchar(255)
	),
	'#__configbox_users' => array(
		'address1' => 'varchar(255)',                          // was varchar(255)
		'address2' => 'varchar(255)',                          // was varchar(255)
		'billingaddress1' => 'varchar(255)',                   // was varchar(255)
		'billingaddress2' => 'varchar(255)',                   // was varchar(255)
		'billingcity' => 'varchar(255)',                       // was varchar(255)
		'billingcompanyname' => 'varchar(255)',                // was varchar(255)
		'billingemail' => 'varchar(255)',                      // was varchar(255)
		'billingfirstname' => 'varchar(255)',                  // was varchar(255)
		'billinglastname' => 'varchar(255)',                   // was varchar(255)
		'billingphone' => 'varchar(255)',                      // was varchar(255)
		'billingzipcode' => 'varchar(255)',                    // was varchar(15)
		'city' => 'varchar(255)',                              // was varchar(255)
		'companyname' => 'varchar(255)',                       // was varchar(255)
		'custom_1' => 'varchar(255)',                          // was varchar(255)
		'custom_2' => 'varchar(255)',                          // was varchar(255)
		'custom_3' => 'varchar(255)',                          // was varchar(255)
		'custom_4' => 'varchar(255)',                          // was varchar(255)
		'email' => 'varchar(255)',                             // was varchar(255)
		'firstname' => 'varchar(255)',                         // was varchar(255)
		'lastname' => 'varchar(255)',                          // was varchar(255)
		'newsletter' => 'varchar(1)',                           // was int unsigned
		'phone' => 'varchar(255)',                             // was varchar(255)
		'samedelivery' => 'varchar(1)',                         // was int
		'vatin' => 'varchar(255)',                             // was varchar(200)
		'zipcode' => 'varchar(255)',                           // was varchar(15)
	),
	'#__configbox_zones' => array(
		'label' => 'varchar(255)',                             // was varchar(100)
	),
);

/**
 * Changes a column, bringing any foreign key that points at it along.
 *
 * WHY THIS EXISTS. Both sides of a foreign key must have the same column type, and MySQL will not
 * even let a referenced column change while a key still expects the old one. The keys that matter
 * here are the ones this release cannot see: a site's own customization tables may reference
 * ConfigBox columns, so a change that is fine on a stock install can fail on a customer's - and
 * nowhere else. Rather than assume the schema is only what ships, the referencing side is looked up
 * in information_schema and moved with it.
 *
 * @param string $tableName  Table holding the column, with the #__ placeholder
 * @param string $columnName Column to change
 * @param string $newType    Its new column type
 * @param string $tail       The rest of the definition (nullability and default), leading space included
 * @return void
 */
$alterColumnWithReferences = function($tableName, $columnName, $newType, $tail) use ($db) {

	$alterParent = function() use ($db, $tableName, $columnName, $newType, $tail) {
		$db->setQuery("ALTER TABLE ".$db->getQuoted($tableName)
			." MODIFY ".$db->getQuoted($columnName)." ".$newType.$tail);
		$db->query();
	};

	// Only integer keys are worth probing: both sides of a foreign key must have the same type, and
	// it is the integer changes (int -> int unsigned above all) that break one. The text columns this
	// script touches are not key targets, and asking about all of them would cost a query each to
	// learn nothing.
	if (preg_match('/^(tiny|small|medium|big)?int\b/i', $newType) !== 1) {
		$alterParent();
		return;
	}

	// information_schema does not know the #__ placeholder; SHOW CREATE TABLE reports the real name
	// after the driver has substituted the prefix.
	$db->setQuery("SHOW CREATE TABLE ".$db->getQuoted($tableName));
	$created = $db->loadRow();
	$physicalTable = $created ? $created[0] : '';

	$referencing = array();

	if ($physicalTable) {
		// Single-column keys only. A composite key would have to be rebuilt column by column in the
		// right order, and getting that wrong silently weakens a constraint - so a composite is left
		// alone and reported instead.
		$db->setQuery("
			SELECT k.TABLE_NAME, k.COLUMN_NAME, k.CONSTRAINT_NAME, r.DELETE_RULE, r.UPDATE_RULE
			FROM information_schema.KEY_COLUMN_USAGE k
			JOIN information_schema.REFERENTIAL_CONSTRAINTS r
				ON r.CONSTRAINT_SCHEMA = k.CONSTRAINT_SCHEMA AND r.CONSTRAINT_NAME = k.CONSTRAINT_NAME
			WHERE k.TABLE_SCHEMA = DATABASE()
			AND k.REFERENCED_TABLE_NAME = '".$db->getEscaped($physicalTable)."'
			AND k.REFERENCED_COLUMN_NAME = '".$db->getEscaped($columnName)."'
			AND (SELECT COUNT(*) FROM information_schema.KEY_COLUMN_USAGE c
				 WHERE c.CONSTRAINT_SCHEMA = k.CONSTRAINT_SCHEMA
				 AND c.CONSTRAINT_NAME = k.CONSTRAINT_NAME) = 1");
		$referencing = $db->loadObjectList();
	}

	if (!$referencing) {
		$alterParent();
		return;
	}

	// Something points at this column, and what points at it may well be a site's own customization
	// table - the schema a release cannot see from here. MySQL refuses to change a referenced column
	// while a key expects the old type, and turning FOREIGN_KEY_CHECKS off does NOT lift that: the
	// type compatibility of a key is structural, not a runtime check. So each key is dropped, both
	// sides are moved, and the key is put back with the same delete/update rules.
	$db->setQuery("SET FOREIGN_KEY_CHECKS = 0");
	$db->query();

	$dropped = array();

	try {

		foreach ($referencing as $reference) {
			$db->setQuery("ALTER TABLE ".$db->getQuoted($reference->TABLE_NAME)
				." DROP FOREIGN KEY ".$db->getQuoted($reference->CONSTRAINT_NAME));
			$db->query();
			$dropped[] = $reference;
		}

		$alterParent();

		foreach ($dropped as $reference) {

			$db->setQuery("SHOW COLUMNS FROM ".$db->getQuoted($reference->TABLE_NAME)
				." LIKE '".$db->getEscaped($reference->COLUMN_NAME)."'");
			$child = $db->loadObject();

			if ($child && strcasecmp($child->Type, $newType) !== 0) {

				// The child keeps its own nullability and default: a foreign key may legitimately be
				// optional where the column it points at is not. Only the type is aligned.
				$childTail = ($child->Null === 'YES') ? ' NULL' : ' NOT NULL';
				if ($child->Default !== null) {
					$childTail .= " DEFAULT '".$db->getEscaped($child->Default)."'";
				}
				elseif ($child->Null === 'YES') {
					$childTail .= ' DEFAULT NULL';
				}

				$db->setQuery("ALTER TABLE ".$db->getQuoted($reference->TABLE_NAME)
					." MODIFY ".$db->getQuoted($reference->COLUMN_NAME)." ".$newType.$childTail);
				$db->query();
			}

		}

	}
	finally {

		// Put every key back, whatever happened above - a dropped constraint that never returns is a
		// far worse outcome than a column left at the wrong type.
		foreach ($dropped as $reference) {
			try {
				$db->setQuery("ALTER TABLE ".$db->getQuoted($reference->TABLE_NAME)
					." ADD CONSTRAINT ".$db->getQuoted($reference->CONSTRAINT_NAME)
					." FOREIGN KEY (".$db->getQuoted($reference->COLUMN_NAME).")"
					." REFERENCES ".$db->getQuoted($tableName)." (".$db->getQuoted($columnName).")"
					." ON DELETE ".$reference->DELETE_RULE." ON UPDATE ".$reference->UPDATE_RULE);
				$db->query();

				KLog::log('Update 3.6.5 realigned '.$reference->TABLE_NAME.'.'.$reference->COLUMN_NAME
					.' to '.$newType.' and restored foreign key "'.$reference->CONSTRAINT_NAME.'".', 'error');
			}
			catch (Throwable $e) {
				KLog::log('Update 3.6.5 could NOT restore foreign key "'.$reference->CONSTRAINT_NAME.'" on '
					.$reference->TABLE_NAME.'.'.$reference->COLUMN_NAME.' after realigning it to '.$newType
					.': '.$e->getMessage().'. That constraint is now missing and must be recreated by hand.', 'error');
			}
		}

		$db->setQuery("SET FOREIGN_KEY_CHECKS = 1");
		$db->query();
	}

};

/**
 * Foreign keys HELD BY the columns of our tables - the outbound direction, where
 * $alterColumnWithReferences above deals with the inbound one. Keyed by physical table name, then by
 * column name; the value says what the key is and where it points, for the log.
 *
 * No stock column in $targets holds a foreign key, so whatever turns up here was put there by the
 * site: it took a column ConfigBox ships - a custom_N text field, typically - retyped it and keyed it
 * to a table of its own. One query for the whole schema rather than one per table or column:
 * information_schema is asked once, and a stock install gets an answer without a single hit for
 * the tables below.
 */
$db->setQuery("
	SELECT k.TABLE_NAME, k.COLUMN_NAME, k.CONSTRAINT_NAME, k.REFERENCED_TABLE_NAME, k.REFERENCED_COLUMN_NAME
	FROM information_schema.KEY_COLUMN_USAGE k
	WHERE k.TABLE_SCHEMA = DATABASE()
	AND k.REFERENCED_TABLE_NAME IS NOT NULL");

$heldForeignKeys = array();

foreach ((array)$db->loadObjectList() as $held) {
	$heldForeignKeys[strtolower($held->TABLE_NAME)][strtolower($held->COLUMN_NAME)] =
		'"'.$held->CONSTRAINT_NAME.'" -> '.$held->REFERENCED_TABLE_NAME.'.'.$held->REFERENCED_COLUMN_NAME;
}

foreach ($targets as $tableName => $columns) {

	if (ConfigboxUpdateHelper::tableExists($tableName) == false) {
		continue;
	}

	// information_schema does not know the #__ placeholder.
	$physicalTableKey = strtolower(str_replace('#__', $db->getPrefix(), $tableName));

	// The text, decimal and boolean columns of a table are changed in ONE statement at the end of
	// its loop: every ALTER TABLE rebuilds the table, and 158 columns across 27 tables as one ALTER
	// each cost 12 s on a large catalogue. Integer columns keep going through
	// $alterColumnWithReferences one at a time - a foreign key may point at them, and that dance
	// (drop the keys, move both sides, restore) cannot be folded into a batch.
	$batchedModifies = array();

	foreach ($columns as $columnName => $targetType) {

		if (ConfigboxUpdateHelper::tableFieldExists($tableName, $columnName) == false) {
			continue;
		}

		// Read the column as it stands. SHOW COLUMNS keeps the #__ prefix substitution in the DB
		// layer's hands rather than requiring us to know the real prefix.
		$db->setQuery("SHOW COLUMNS FROM ".$db->getQuoted($tableName)." LIKE '".$db->getEscaped($columnName)."'");
		$column = $db->loadObject();

		if (!$column) {
			continue;
		}

		// Already the target type - nothing to do. This is what makes a re-run a no-op.
		if (strcasecmp($column->Type, $targetType) === 0) {
			continue;
		}

		// A column that HOLDS a foreign key keeps the type it has. Both ends of a key must agree on
		// the type, so MySQL refuses the MODIFY ("Referencing column ... and referenced column ...
		// are incompatible") - and one refused statement freezes every update behind this one, on a
		// site that cannot even fix it first, because the core scripts run before its own. The key
		// could be dropped to get the change through, but that would be siding with an accident of
		// history against a decision: someone retyped this column on purpose and tied it to their
		// own table, and their model customization declares what it is now. The type this script
		// wants is only right for the column as shipped. Left alone on every run, so a re-run is
		// the same no-op.
		if (isset($heldForeignKeys[$physicalTableKey][strtolower($columnName)])) {
			KLog::log('Update 3.6.5 skipped '.$tableName.'.'.$columnName.' - it holds the foreign key '
				.$heldForeignKeys[$physicalTableKey][strtolower($columnName)].', which no stock install has: the column was '
				.'retyped and keyed by a customization. Changing it to the intended '.$targetType.' would break that key, '
				.'so the column keeps its current type ('.$column->Type.'). Make sure the customization\'s '
				.'property definition declares that type.', 'error');
			continue;
		}

		// Preserve nullability and default exactly; this script normalises TYPES, nothing else.
		$nullClause = ($column->Null === 'YES') ? 'NULL' : 'NOT NULL';

		// MySQL does not allow a DEFAULT on BLOB/TEXT/JSON columns, so a varchar that carried one and
		// is becoming TEXT has to drop it. Everything else keeps its default exactly.
		$targetTakesDefault = (preg_match('/^(tiny|medium|long)?(text|blob)$/i', $targetType) !== 1);

		$defaultClause = '';
		if ($targetTakesDefault) {
			if ($column->Default !== null) {
				$defaultClause = " DEFAULT '".$db->getEscaped($column->Default)."'";
			}
			elseif ($column->Null === 'YES') {
				$defaultClause = ' DEFAULT NULL';
			}
		}

		// Never truncate. If the target is narrower than something already stored, leave the column
		// alone and say so - a migration that silently shortens customer data is worse than one that
		// reports it could not finish a step.
		$targetLength = null;
		if (preg_match('/^varchar\((\d+)\)$/i', $targetType, $matches)) {
			$targetLength = (int)$matches[1];
		}

		if ($targetLength !== null) {
			$db->setQuery("SELECT MAX(CHAR_LENGTH(".$db->getQuoted($columnName).")) FROM ".$db->getQuoted($tableName));
			$longest = (int)$db->loadResult();

			if ($longest > $targetLength) {
				KLog::log('Update 3.6.5 skipped '.$tableName.'.'.$columnName.' - it holds a value of '.$longest
					.' characters, which would not fit the intended '.$targetType.'. The column keeps its current type.', 'error');
				continue;
			}
		}

		// A text column becoming numeric has to be cleaned first: under strict mode a non-numeric
		// string ('', 'auto', a stray label) makes the ALTER fail outright, and without strict mode
		// it would silently land as 0 - which for a min/max bound is a wrong answer, not a missing
		// one. Anything that is not a number becomes NULL where the column allows it.
		if (preg_match('/^decimal\\(/i', $targetType) === 1 && stripos($column->Type, 'char') !== false) {

			$replacement = ($column->Null === 'YES') ? 'NULL' : '0';

			$db->setQuery("UPDATE ".$db->getQuoted($tableName)
				." SET ".$db->getQuoted($columnName)." = ".$replacement
				." WHERE ".$db->getQuoted($columnName)." IS NOT NULL"
				." AND TRIM(".$db->getQuoted($columnName).") NOT REGEXP '^-?[0-9]+(\\\\.[0-9]+)?$'");
			$db->query();

		}

		// Booleans move from an integer column to varchar(1). Normalise the values FIRST: a stray
		// NULL or an out-of-range number would either survive as something no longer readable as a
		// boolean, or (for a negative) be truncated to '-' by the narrowing itself.
		if (strcasecmp($targetType, 'varchar(1)') === 0 && stripos($column->Type, 'int') !== false) {
			$db->setQuery("UPDATE ".$db->getQuoted($tableName)
				." SET ".$db->getQuoted($columnName)." = 0"
				." WHERE ".$db->getQuoted($columnName)." IS NULL"
				." OR ".$db->getQuoted($columnName)." NOT IN (0, 1)");
			$db->query();
		}

		if (preg_match('/^(tiny|small|medium|big)?int\b/i', $targetType) === 1) {
			$alterColumnWithReferences($tableName, $columnName, $targetType, ' '.$nullClause.$defaultClause);
		}
		else {
			$batchedModifies[] = "MODIFY ".$db->getQuoted($columnName)." ".$targetType.' '.$nullClause.$defaultClause;
		}

	}

	if (count($batchedModifies)) {
		$db->setQuery("ALTER TABLE ".$db->getQuoted($tableName)." ".implode(", ", $batchedModifies));
		$db->query();
	}

}

/**
 * Columns that must become NOT NULL with a default, mapped to that default.
 *
 * Booleans and orderings are never genuinely "unknown": a flag is on or off, and an unsorted row is
 * position 0. Their columns nevertheless allowed NULL, which is why a boolean could come back as
 * neither '0' nor '1'. The default here is the property definition's own declared default, so the
 * column agrees with what the form would have stored anyway - it is not invented.
 *
 * Existing NULLs are backfilled with that default before the column is tightened, because MySQL
 * would otherwise refuse the change (or, worse, coerce them to something arbitrary).
 */
$notNullDefaults = array(
	'#__configbox_answers' => array(
		'internal_name' => '',
		'ordering' => '0',
		'visualization_stacking' => '1',
	),
	'#__configbox_cities' => array(
		'ordering' => '0',
	),
	'#__configbox_connectors' => array(
		'after_system' => '1',
		'ordering' => '0',
		'published' => '1',
	),
	'#__configbox_counties' => array(
		'ordering' => '0',
	),
	'#__configbox_countries' => array(
		'ordering' => '0',
	),
	'#__configbox_currencies' => array(
		'base' => '0',
		'default' => '0',
		'published' => '1',
	),
	'#__configbox_examples' => array(
		'published' => '1',
	),
	'#__configbox_notifications' => array(
		'send_customer' => '1',
		'send_manager' => '1',
	),
	'#__configbox_pages' => array(
		'ordering' => '0',
	),
	'#__configbox_payment_methods' => array(
		'ordering' => '0',
	),
	'#__configbox_product_detail_panes' => array(
		'ordering' => '0',
	),
	'#__configbox_products' => array(
		'pm_recurring_expand_categories' => '3',
		'pm_recurring_show_categories' => '2',
		'pm_recurring_show_overview' => '2',
		'pm_recurring_show_prices' => '2',
		'pm_recurring_show_questionprices' => '2',
		'pm_recurring_show_questions' => '2',
		'pm_regular_expand_categories' => '3',
		'pm_regular_show_categories' => '2',
		'pm_regular_show_overview' => '2',
		'pm_regular_show_prices' => '2',
		'pm_regular_show_questionprices' => '2',
		'pm_regular_show_questions' => '2',
		'pm_show_regular_first' => '2',
	),
	'#__configbox_questions' => array(
		'asproducttitle' => '0',
		'ordering' => '0',
		'published' => '1',
		'required' => '0',
		'show_in_overview' => '1',
		'text_calcmodel' => '1',
		'validate' => '0',
	),
	'#__configbox_shipping_methods' => array(
		'ordering' => '0',
	),
	'#__configbox_states' => array(
		'ordering' => '0',
	),
	'#__configbox_users' => array(
		'is_temporary' => '0',
		'newsletter' => '0',
		'samedelivery' => '1',
	),
);

foreach ($notNullDefaults as $tableName => $columns) {

	if (ConfigboxUpdateHelper::tableExists($tableName) == false) {
		continue;
	}

	// As above: the backfills run per column, the tightening is one ALTER per table.
	$batchedModifies = array();

	foreach ($columns as $columnName => $default) {

		if (ConfigboxUpdateHelper::tableFieldExists($tableName, $columnName) == false) {
			continue;
		}

		$db->setQuery("SHOW COLUMNS FROM ".$db->getQuoted($tableName)." LIKE '".$db->getEscaped($columnName)."'");
		$column = $db->loadObject();

		if (!$column) {
			continue;
		}

		// Already NOT NULL with this default - nothing to do, so a re-run costs one SHOW COLUMNS.
		if ($column->Null === 'NO' && (string)$column->Default === (string)$default) {
			continue;
		}

		// Backfill first: a NULL left in place would make the tightening fail.
		$db->setQuery("UPDATE ".$db->getQuoted($tableName)
			." SET ".$db->getQuoted($columnName)." = '".$db->getEscaped($default)."'"
			." WHERE ".$db->getQuoted($columnName)." IS NULL");
		$db->query();

		$batchedModifies[] = "MODIFY ".$db->getQuoted($columnName)." ".$column->Type." NOT NULL DEFAULT '".$db->getEscaped($default)."'";

	}

	if (count($batchedModifies)) {
		$db->setQuery("ALTER TABLE ".$db->getQuoted($tableName)." ".implode(", ", $batchedModifies));
		$db->query();
	}

}


/**
 * Columns that must become NOT NULL but take no default.
 *
 * These are foreign keys and identifying text where "absent" was never a real state: a city belongs
 * to a county, a list assignment names both sides, a country has a name. A default would be wrong
 * here - 0 in a foreign key points at no row while looking like it does - so instead of inventing
 * one, the column is only tightened when it holds no NULLs.
 *
 * If an install does have NULLs, the change is SKIPPED and logged rather than forced: five of these
 * columns carry a real FK constraint, so backfilling a 0 would fail against it, and guessing a
 * different value would be inventing data. The site owner can clean the rows and re-run.
 */
$notNullNoDefault = array(
	'#__configbox_answers' => array('question_id'),
	'#__configbox_pages' => array('product_id'),
	'#__configbox_shipping_methods' => array('shipper_id', 'zone_id'),
	'#__configbox_users' => array('language_tag'),
	'#__cbx_address' => array('city', 'country_code', 'email', 'label', 'line1', 'line2', 'organization',
		'phone', 'postal_code', 'recipient_name', 'subdivision_code', 'tax_id', 'tax_id_type'),
	'#__configbox_cities' => array('county_id'),
	'#__configbox_counties' => array('state_id'),
	'#__configbox_countries' => array('country_2_code', 'country_3_code', 'country_name'),
	'#__configbox_notifications' => array('statuscode'),
	'#__configbox_questions' => array('page_id'),
	'#__configbox_xref_list_product' => array('list_id', 'product_id'),
);

foreach ($notNullNoDefault as $tableName => $columns) {

	if (ConfigboxUpdateHelper::tableExists($tableName) == false) {
		continue;
	}

	foreach ($columns as $columnName) {

		if (ConfigboxUpdateHelper::tableFieldExists($tableName, $columnName) == false) {
			continue;
		}

		$db->setQuery("SHOW COLUMNS FROM ".$db->getQuoted($tableName)." LIKE '".$db->getEscaped($columnName)."'");
		$column = $db->loadObject();

		if (!$column || $column->Null === 'NO') {
			// Already NOT NULL - a re-run costs one SHOW COLUMNS and nothing else.
			continue;
		}

		$db->setQuery("SELECT COUNT(*) FROM ".$db->getQuoted($tableName)
			." WHERE ".$db->getQuoted($columnName)." IS NULL");
		$nulls = (int)$db->loadResult();

		if ($nulls > 0) {
			KLog::log('Update 3.6.5 left '.$tableName.'.'.$columnName.' nullable - it holds '.$nulls
				.' NULL value(s) and the column takes no default, so tightening it would mean inventing data. '
				.'Fill or remove those rows and re-run the update to apply it.', 'error');
			continue;
		}

		// MySQL refuses to MODIFY a column that backs a foreign key, even for a change as narrow as
		// NULL -> NOT NULL. Five of these columns do (cities.county_id, counties.state_id,
		// questions.page_id and both sides of the list/product cross-reference), so the check is
		// lifted for the statement itself. That is safe here precisely because the guard above
		// already established the column holds no NULLs: no value changes, so no reference can be
		// broken. The setting is session-scoped and restored immediately, including on failure.
		$db->setQuery("SET FOREIGN_KEY_CHECKS = 0");
		$db->query();

		try {
			$db->setQuery("ALTER TABLE ".$db->getQuoted($tableName)
				." MODIFY ".$db->getQuoted($columnName)." ".$column->Type." NOT NULL");
			$db->query();
		}
		finally {
			$db->setQuery("SET FOREIGN_KEY_CHECKS = 1");
			$db->query();
		}

	}

}
