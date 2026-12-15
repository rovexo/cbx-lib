<?php
defined('CB_VALID_ENTRY') or die();

/**
 * DEPRECATED - use ConfigboxRuleAuthoringHelper.
 *
 * The rule authoring vocabulary was written for the MCP server and named after it, which turned out
 * to be wrong: nothing in it is about tools, JSON-RPC or assistants. It is simply the form in which
 * a ConfigBox rule can be written down without the positional traps of the stored token stream, and
 * every surface that authors a rule needs it - the MCP tools, the REST API at /cbx-api/v1/, the CLI,
 * and eventually the rule editor.
 *
 * Leaving it under an MCP name meant the SHARED CRUD pipeline (ConfigboxEntityApiHelper) had to call
 * into something MCP-shaped in order to store a rule - a dependency pointing the wrong way, and the
 * kind of thing that makes a component look like it has two parallel systems when it has one.
 *
 * So the class moved to helpers/ruleauthoring.php under a name that says what it is. This subclass
 * exists so that existing callers and customization code naming the old class keep working; it adds
 * nothing and overrides nothing.
 *
 * @deprecated Use ConfigboxRuleAuthoringHelper.
 * @see ConfigboxRuleAuthoringHelper
 */
class ConfigboxMcpRulesHelper extends ConfigboxRuleAuthoringHelper {

}
