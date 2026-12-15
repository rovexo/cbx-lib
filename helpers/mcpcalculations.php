<?php
defined('CB_VALID_ENTRY') or die();

/**
 * DEPRECATED - use ConfigboxCalculationAuthoringHelper.
 *
 * The calculation authoring vocabulary (formula terms, matrix axes and cells, code bodies) was written
 * for the MCP tools and named after them. Since 3.8.160 the REST API writes calculation bodies through
 * it too (`body` on /cbx-api/v1/calculation), so it moved to helpers/calculationauthoring.php under a
 * name that says what it is - the same move the rule vocabulary made (ConfigboxMcpRulesHelper ->
 * ConfigboxRuleAuthoringHelper).
 *
 * This subclass keeps existing callers and customization code naming the old class working; it adds
 * nothing and overrides nothing.
 *
 * @deprecated Use ConfigboxCalculationAuthoringHelper.
 * @see ConfigboxCalculationAuthoringHelper
 */
class ConfigboxMcpCalculationsHelper extends ConfigboxCalculationAuthoringHelper {

}
