<?php
defined('CB_VALID_ENTRY') or die();

/**
 * What the back-office MCP tools answer with: one `outputSchema` per tool, for tools/list.
 *
 * MCP lets a tool declare the shape of its answer, and a client that knows it can read fields instead
 * of parsing prose; the generated reference pages (ConfigboxDocsReferenceHelper) list them too. The
 * storefront tools declare theirs next to their definitions (ConfigboxStorefrontMcpHelper::getTools()).
 *
 * KEPT DELIBERATELY LOOSE. A client may validate every answer against the declared schema and refuse
 * the answer when it does not match, so a schema stricter than the code turns a working tool into a
 * broken one. Therefore: no `additionalProperties: false`, `required` only for the keys the tool's
 * code always sets, a type only where the code casts to it, and nested structures typed as object or
 * array without a full description of their insides where those come from elsewhere (a record's fields
 * depend on the entity, a rule schema on the product).
 *
 * Every tool here answers with a JSON object; an error answer (isError) carries no structured content
 * and is not held to the schema.
 *
 * @see ConfigboxMcpHelper::filterToolsByGrant() where they are attached
 */
class ConfigboxMcpOutputSchemas {

	/**
	 * @return array<string, array> Tool name => outputSchema
	 */
	public static function getSchemas() {

		$schemas = array(

			'cbx_describe_entity' => self::obj(array('entity', 'label', 'fields'), array(
				'entity'        => self::str('The entity name.'),
				'label'         => self::str('What the entity is, in words.'),
				'model'         => self::str('The model class behind it.'),
				'writable'      => self::bool('Whether this connection may create, update and delete records of it.'),
				'area'          => self::str('The scope area it belongs to, e.g. catalog, store, orders.'),
				'scopes'        => self::obj(array(), array(
					'read'  => self::any('The scope reading it needs.'),
					'write' => self::any('The scope writing it needs.'),
				), 'The scopes for reading and writing it.'),
				'languages'     => self::arr(self::str(''), 'The store\'s active languages; a translatable field has one key per language.'),
				'fields'        => self::any('Field name => its JSON schema (type, label, description, enum, whether it is translatable).'),
				'required'      => self::arr(self::str(''), 'The fields a create must carry.'),
				'readOnly'      => self::arr(self::str(''), 'The fields that are never written.'),
				'listingFields' => self::arr(self::str(''), 'The fields cbx_list_entities returns.'),
				'filters'       => self::arr(self::str(''), 'The filter names cbx_list_entities accepts.'),
				'unsupportedFields' => self::any('Fields the API cannot write (uploads and the like), with the reason.'),
				'siblingKeyedFields' => self::any('Fields whose value names a sibling record (a question of the same product), with how to find it.'),
			)),

			'cbx_list_entities' => self::obj(array('entity', 'total', 'offset', 'limit', 'returned', 'fields', 'records'), array(
				'entity'   => self::str('The entity listed.'),
				'total'    => self::int('How many records match the filters altogether.'),
				'offset'   => self::any('Where this page starts.'),
				'limit'    => self::any('The page size asked for.'),
				'returned' => self::int('How many records this page holds.'),
				'fields'   => self::arr(self::str(''), 'The fields every record carries - the columns of the admin listing.'),
				'records'  => self::arr(self::any('One record, keyed by the fields above.'), 'The records of this page.'),
			)),

			'cbx_get_entity' => self::obj(array('entity', 'id', 'record'), array(
				'entity' => self::str('The entity read.'),
				'id'     => self::any('The record\'s id.'),
				'record' => self::any('Every field of the record, as cbx_describe_entity lists them; translatable fields once per active language.'),
			)),

			'cbx_create_entity' => self::obj(array('entity', 'created', 'id', 'record'), array(
				'entity'  => self::str('The entity written.'),
				'created' => self::bool('Always true on success.'),
				'id'      => self::int('The new record\'s id.'),
				'record'  => self::any('The record as stored, read back.'),
			)),

			'cbx_update_entity' => self::obj(array('entity', 'updated', 'id', 'record'), array(
				'entity'  => self::str('The entity written.'),
				'updated' => self::bool('Always true on success.'),
				'id'      => self::any('The record\'s id.'),
				'record'  => self::any('The record as stored, read back.'),
			)),

			'cbx_delete_entity' => self::obj(array('entity', 'deleted', 'id'), array(
				'entity'  => self::str('The entity the record belonged to.'),
				'deleted' => self::bool('Always true on success.'),
				'id'      => self::any('The id of the record removed.'),
			)),

			'cbx_attach_image' => self::obj(array('entity', 'id', 'field'), array(
				'entity' => self::str('The entity the image was stored on.'),
				'id'     => self::any('The record\'s id.'),
				'field'  => self::str('The image field.'),
				'stored' => self::any('What the field holds now (the stored file name).'),
				'type'   => self::any('The image\'s MIME type.'),
				'bytes'  => self::any('The file size in bytes.'),
				'width'  => self::any('Width in pixels.'),
				'height' => self::any('Height in pixels.'),
				'note'   => self::str('How it was stored.'),
			)),

			'cbx_describe_authoring' => self::obj(array('order'), array(
				'order'        => self::arr(self::any('One step: entity, label, parentField, writable, required, translatable, note.', 'object'), 'The entities to create, in the order a product is built.'),
				'languages'    => self::any('The active languages and how translatable fields are written.', 'object'),
				'vocabularies' => self::any('Which tool describes which vocabulary (rules, calculations, types, materials).', 'object'),
				'traps'        => self::arr(self::str(''), 'Mistakes that are easy to make, and how to avoid them.'),
				'afterwards'   => self::str('What to call when the product is built.'),
			)),

			'cbx_describe_customization' => self::obj(array('isCustomized'), array(
				'directory'         => self::any('Where the customization layer lives on the server.'),
				'isCustomized'      => self::any('Whether the store has a customization layer at all (true or false).'),
				'questionTypes'     => self::any('Every question type, stock and custom, and whether it describes its own selection format.', 'object'),
				'conditionTypes'    => self::any('The rule condition types, core and custom.', 'object'),
				'calcTermTypes'     => self::any('The calculation term types, core and custom.', 'object'),
				'materialsRowKinds' => self::any('The materials-row kinds beyond the stock ones.', 'object'),
				'seams'             => self::any('Per customization seam: what it means, whether it is in use, and its files.', 'object'),
				'migrationTrack'    => self::any('The store\'s own migration track.', 'object'),
				'howToUseThis'      => self::any('How far each part can be relied on.', 'object'),
			)),

			'cbx_describe_rules' => self::obj(array('productId'), array(
				'productId'      => self::int('The product described.'),
				'operators'      => self::arr(self::any(''), 'The comparison operators a condition may use.'),
				'questionFields' => self::str('How to read the fields each question offers.'),
				'conditionTypes' => self::any('The condition types available, stock and custom.', 'object'),
				'questions'      => self::arr(self::any('One question: questionId, title, type, answers, fields.', 'object'), 'The product\'s questions and what a condition may compare on each.'),
				'schema'         => self::any('The JSON schema of a rule as the rules field takes it.', 'object'),
				'examples'       => self::arr(self::any('One example: meaning and rule.', 'object'), 'Worked examples.'),
			)),

			'cbx_describe_calculations' => self::obj(array('productId'), array(
				'productId'      => self::int('The product described.'),
				'types'          => self::any('The calculation types: formula, matrix, code.', 'object'),
				'operators'      => self::arr(self::any(''), 'The operators a formula may use.'),
				'functions'      => self::any('Function name => title and parameters.', 'object'),
				'questionFields' => self::str('How to read the fields each question offers.'),
				'termTypes'      => self::any('The term types available, core and custom.', 'object'),
				'lookupModes'    => self::arr(self::any(''), 'How a matrix looks a value up.'),
				'questions'      => self::arr(self::any('One question: questionId, title, type, fields.', 'object'), 'The product\'s questions and what a term may read from each.'),
				'calculations'   => self::arr(self::any(''), 'The product\'s calculations.'),
				'examples'       => self::arr(self::any('One example: meaning, type, body.', 'object'), 'Worked examples.'),
			)),

			'cbx_get_calculation' => self::obj(array('calculationId', 'name', 'productId', 'type'), array(
				'calculationId' => self::int('The calculation.'),
				'name'          => self::str('Its name.'),
				'productId'     => self::int('The product it belongs to.'),
				'type'          => self::str('formula, matrix or code - which of the next three keys holds the body.'),
				'formula'       => self::any('A formula\'s terms, in the form cbx_set_calculation takes; null when none is stored yet.'),
				'matrix'        => self::any('A matrix\'s axes and cells; null when none is stored yet.'),
				'code'          => self::any('A code calculation\'s PHP; null when none is stored yet.'),
			)),

			'cbx_search_products' => self::obj(array('query', 'products', 'total'), array(
				'query'      => self::str('What was searched for.'),
				'products'   => self::arr(self::any('One product that matches.'), 'The matches, best first.'),
				'total'      => self::int('How many matches there are.'),
				'searchedBy' => self::str('Which search found them (the built-in search, the site search).'),
			)),

			'cbx_verify_product' => self::obj(array('productId'), array(
				'productId'     => self::int('The product checked.'),
				'title'         => self::any('Its title.'),
				'published'     => self::any('Whether it is published.'),
				'configuration' => self::any('Question id => the selection the check ended with.'),
				'pages'         => self::arr(self::any('One page: id, title, published, questionCount.'), 'The configurator pages.'),
				'questions'     => self::arr(self::any('One question: id, title, type, published, required, reachable, answered, selection, selectableCount.'), 'Every question and how a visitor meets it.'),
				'calculations'  => self::arr(self::any(''), 'Every calculation and what it evaluates to.'),
				'pricing'       => self::any('The price of the configuration: quantity, perItem and total, each as net, gross, tax, currency, formatted.'),
				'openQuestions' => self::arr(self::any(''), 'Required questions left without an answer.'),
				'buyable'       => self::any('Whether a visitor could put this configuration in the cart.'),
				'findings'      => self::arr(self::any('One finding: its level (blocker, warning, note) and what is wrong.'), 'What the check found.'),
				'summary'       => self::any('How many blockers, warnings and notes.', 'object'),
			)),

			'cbx_resolve_materials' => self::obj(array(), array(
				'productId'        => self::any('The product.'),
				'revision'         => self::any('The revision of its materials list.'),
				'status'           => self::any('The list\'s status (draft, active).'),
				'positionQuantity' => self::any('How many configured units the list is for.'),
				'lines'            => self::arr(self::any('One part: part number, quantity, unit, the row that put it there and why.'), 'One line per part that applies.'),
				'skipped'          => self::arr(self::any(''), 'The rows that did not apply, each with why.'),
				'problems'         => self::arr(self::any(''), 'What needs a person, beyond the per-line problems.'),
				'flattened'        => self::arr(self::any(''), 'Identical parts summed; cut pieces kept apart by dimension.'),
				'cutList'          => self::arr(self::any(''), 'The cut lines only.'),
				'totals'           => self::any('lines, weight, cost (when this connection may see costs) and problems.', 'object'),
				'finishedItem'     => self::any('The line flagged as the finished product, when one applies.'),
			)),

			'cbx_check_materials' => self::obj(array('productId', 'listReady', 'references', 'findings'), array(
				'productId'  => self::int('The product.'),
				'listReady'  => self::bool('Whether its materials list is active.'),
				'references' => self::arr(self::any('One reference configuration: id, title, result, difference.'), 'The reference configurations, re-run.'),
				'findings'   => self::arr(self::any(''), 'Gaps in the list.'),
			)),

			'cbx_export_product' => self::obj(array('path', 'products', 'fileCount'), array(
				'path'      => self::str('Where the package was written on the server.'),
				'bytes'     => self::any('Its size in bytes.'),
				'products'  => self::any('The products in it.'),
				'fileCount' => self::any('How many files it carries.'),
				'note'      => self::str('What the package does not contain.'),
			)),

			'cbx_check_product_package' => self::obj(array('path', 'mode', 'canProceed', 'findings'), array(
				'path'           => self::str('The package checked.'),
				'mode'           => self::str('The import mode checked for: exact or new.'),
				'canProceed'     => self::bool('Whether an import in this mode would go ahead.'),
				'findings'       => self::arr(self::any(''), 'Errors, warnings and notes about the package.'),
				'warningKinds'   => self::arr(self::any(''), 'The kinds of warning an import must acknowledge.'),
				'products'       => self::arr(self::any(''), 'The products in the package.'),
				'hasIdConflicts' => self::any('Whether ids in the package are taken here.'),
				'carriesCode'    => self::any('Whether the package carries PHP (code calculations).'),
				'installsCode'   => self::any('Whether the import would install that PHP.'),
				'needsScopes'    => self::arr(self::str(''), 'The scopes the import needs.'),
				'nextStep'       => self::any('What to do next.'),
			)),

			'cbx_import_product_package' => self::obj(array('mode', 'imported'), array(
				'mode'                 => self::str('The mode imported in: exact or new.'),
				'imported'             => self::any('What was imported: the products and their ids here.'),
				'warningsAcknowledged' => self::arr(self::any(''), 'The warning kinds the import went ahead despite.'),
			)),

			'cbx_list_product_snapshots' => self::obj(array('snapshots'), array(
				'snapshots' => self::arr(self::obj(array(), array(
					'name'    => self::str('The snapshot\'s name - what cbx_restore_product_snapshot takes.'),
					'path'    => self::any('Where it lies on the server.'),
					'bytes'   => self::any('Its size.'),
					'takenAt' => self::str('When it was taken (UTC).'),
				)), 'The automatic copies of the product, newest first. Empty when there are none.'),
			)),

			'cbx_restore_product_snapshot' => self::obj(array('mode', 'imported', 'restoredFrom', 'takenAt'), array(
				'mode'                 => self::str('Always exact.'),
				'imported'             => self::any('What was put back.'),
				'warningsAcknowledged' => self::arr(self::any(''), 'The warning kinds it went ahead despite.'),
				'restoredFrom'         => self::str('The snapshot restored.'),
				'takenAt'              => self::str('When that snapshot was taken.'),
			)),

			'cbx_set_calculation' => self::obj(array('calculationId', 'name', 'productId', 'type'), array(
				'calculationId' => self::int('The calculation written.'),
				'name'          => self::str('Its name.'),
				'productId'     => self::int('The product it belongs to.'),
				'type'          => self::str('formula, matrix or code.'),
				'formula'       => self::any('The stored formula, read back.'),
				'matrix'        => self::any('The stored matrix, read back.'),
				'code'          => self::any('The stored code, read back.'),
			)),

			'cbx_delete_product_deep' => self::obj(array('product', 'deleted'), array(
				'product'  => self::arr(self::any('id and title.'), 'The product.'),
				'deleted'  => self::any('false on a dry run; otherwise what was removed.'),
				'wouldGo'  => self::any('Dry run only: how many records of each kind would go.'),
				'blockers' => self::arr(self::any(''), 'Dry run only: what stops the deletion.'),
			)),

			'cbx_describe_install' => self::obj(array('version', 'platform'), array(
				'version'         => self::str('The CBX version.'),
				'platform'        => self::str('The host: joomla, wordpress or magento2.'),
				'languages'       => self::any('The active languages and the one this request resolved to.', 'object'),
				'migrations'      => self::any('The migration state: versions, what is pending, whether updates are frozen and why.', 'object'),
				'charset'         => self::any('Whether every table is utf8mb4_unicode_ci, and which are not.', 'object'),
				'orphanedStrings' => self::any('Translation rows whose record is gone.', 'object'),
				'systemVars'      => self::any('The internal system variables and their values.'),
			)),

		);

		foreach (self::getOperationResults() as $operation => $result) {
			$schemas[ConfigboxMcpAdminHelper::toolNameFor($operation)] = self::obj(array('operation', 'result'), array(
				'operation' => self::str('The operation that ran.'),
				'result'    => $result,
			));
		}

		return $schemas;

	}

	/**
	 * The `result` of each admin operation.
	 *
	 * @return array<string, array>
	 */
	protected static function getOperationResults() {

		return array(
			'clear_cache' => self::obj(array(), array(
				'cleared'  => self::bool('Whether the caches were cleared.'),
				'warnings' => self::arr(self::any(''), 'What could not be cleared.'),
			), 'What was cleared.'),
			'apply_migrations' => self::obj(array(), array(
				'ran'                   => self::any('Whether the run happened.'),
				'skipped_reason'        => self::any('Why it did not, when it did not.'),
				'cleared_failed_flag'   => self::any('Whether the failed-update freeze was cleared first.'),
				'status'                => self::any('The outcome, e.g. nothing_pending, applied, failed.'),
				'applied_core'          => self::arr(self::any(''), 'The core scripts that ran.'),
				'applied_customization' => self::arr(self::any(''), 'The customization scripts that ran.'),
				'fresh_install'         => self::any('Whether this was a fresh install.'),
			), 'What ran.'),
			'unblock_migrations' => self::any('What was cleared and where the version pointer stands now.'),
			'convert_charset' => self::obj(array(), array(
				'target'    => self::any('The target collation.'),
				'converted' => self::arr(self::any(''), 'The tables converted.'),
				'total'     => self::any('How many.'),
			), 'What was converted.'),
			'purge_orphaned_strings' => self::obj(array(), array(
				'deleted' => self::any('How many rows went.'),
				'types'   => self::any('Per translation type: how many went.'),
			), 'What was removed.'),
			'set_system_var' => self::obj(array(), array(
				'key'   => self::str('The variable.'),
				'value' => self::any('Its value now, read back.'),
			), 'The variable as stored.'),
			'set_order_status' => self::obj(array(), array(
				'orderId'        => self::any('The order.'),
				'status'         => self::any('Its status now.'),
				'previousStatus' => self::any('Its status before.'),
			), 'The order\'s status change.'),
			'poll_payments' => self::obj(array(), array(
				'minutes'      => self::any('The age a payment needed to be polled.'),
				'limit'        => self::any('The cap used.'),
				'polledCount'  => self::any('How many payments were asked about.'),
				'changedCount' => self::any('How many changed.'),
				'payments'     => self::arr(self::any(''), 'One row per payment polled.'),
			), 'What the poll found.'),
			'analyze_conversations' => self::obj(array(), array(
				'configured'  => self::any('Whether the AI assistant is set up; without it nothing is analysed.'),
				'message'     => self::any('Only when not configured: what to set up.'),
				'autoAnalyze' => self::any('Whether the store analyses on its own.'),
				'idleMinutes' => self::any('The idle time used.'),
				'max'         => self::any('The cap used.'),
				'source'      => self::any('Whose conversations: both, human or agent.'),
				'analyzed'    => self::arr(self::any(''), 'What was analysed.'),
				'failed'      => self::arr(self::any(''), 'What failed, and why.'),
			), 'What was analysed.'),
			'list_punchout_accounts' => self::obj(array('count', 'accounts'), array(
				'count'    => self::int('How many accounts are listed.'),
				'accounts' => self::arr(self::obj(array('id', 'protocol', 'identity', 'state'), array(
					'id'               => self::int('The account\'s id.'),
					'title'            => self::str('Its name in the store\'s list.'),
					'protocol'         => self::str('oci or cxml.'),
					'identity'         => self::str('What the purchasing system signs in as.'),
					'customerId'       => self::int('The customer it shops as.'),
					'customer'         => self::str('That customer in words.'),
					'state'            => self::str('on or off.'),
					'lastUsed'         => self::any('When a purchasing system last signed in with it.'),
					'createdAt'        => self::any('When it was set up.'),
					'systemAccessId'   => self::any('The system access it belongs to, if the customer set it up themselves.'),
					'systemAccessName' => self::any('That access\'s name.'),
				)), 'The accounts, newest first; never a secret.'),
			), 'The PunchOut accounts.'),
			'create_punchout_account' => self::obj(array('id', 'protocol', 'identity', 'secret', 'handOff'), array(
				'id'        => self::int('The new account\'s id.'),
				'protocol'  => self::str('oci or cxml.'),
				'identity'  => self::str('What the purchasing system signs in as.'),
				'secret'    => self::str('The password (OCI) or shared secret (cXML). In this answer only - it cannot be read again.'),
				'shownOnce' => self::bool('Always true: the secret is not shown again.'),
				'handOff'   => self::any('What to give the customer: protocol, address, secureOciAddress (OCI), signIn (field => what goes in).', 'object'),
				'next'      => self::str('What to do next.'),
			), 'The account and its secret, once.'),
			'revoke_punchout_account' => self::obj(array('id', 'state'), array(
				'id'       => self::int('The account.'),
				'identity' => self::str('Its identity.'),
				'protocol' => self::str('oci or cxml.'),
				'state'    => self::str('off.'),
			), 'The account, turned off.'),
			'new_punchout_secret' => self::obj(array('id', 'secret'), array(
				'id'            => self::int('The account.'),
				'identity'      => self::str('Its identity.'),
				'protocol'      => self::str('oci or cxml.'),
				'secret'        => self::str('The new secret. In this answer only.'),
				'previousUntil' => self::any('Until when the old secret keeps working (store time), or null when it stopped at once.'),
				'shownOnce'     => self::bool('Always true.'),
				'handOff'       => self::any('What to give the customer, as for a new account.', 'object'),
			), 'The new secret, once.'),
			'list_api_keys' => self::obj(array('count', 'keys'), array(
				'count' => self::int('How many keys are listed.'),
				'keys'  => self::arr(self::obj(array('id', 'name', 'scopes', 'status'), array(
					'id'             => self::int('The key\'s id.'),
					'name'           => self::str('What it is for.'),
					'scopes'         => self::arr(self::str(''), 'What it may do.'),
					'status'         => self::str('active, expired or revoked.'),
					'customerId'     => self::any('The customer it acts as, if any.'),
					'created'        => self::any('When it was made.'),
					'expires'        => self::any('When it stops working, if ever.'),
					'lastUsed'       => self::any('When it was last used.'),
					'madeVia'        => self::any('How it was made: backoffice, cli, customer, system, agent.'),
					'systemAccessId' => self::any('The system access it belongs to, if any.'),
				)), 'The keys, newest first; never the key itself.'),
			), 'The API keys.'),
			'create_api_key' => self::obj(array('id', 'name', 'scopes', 'token'), array(
				'id'         => self::int('The new key\'s id.'),
				'name'       => self::str('What it is for.'),
				'scopes'     => self::arr(self::str(''), 'What it may do.'),
				'expires'    => self::any('When it stops working, if ever.'),
				'customerId' => self::any('The customer it acts as, if any.'),
				'token'      => self::str('The key. In this answer only - it cannot be read again.'),
				'shownOnce'  => self::bool('Always true.'),
				'next'       => self::str('How it is used.'),
			), 'The key, once.'),
			'revoke_api_key' => self::obj(array('id', 'revoked'), array(
				'id'                => self::int('The key.'),
				'name'              => self::str('What it was for.'),
				'revoked'           => self::bool('False when it did not work any more anyway.'),
				'endedSystemAccess' => self::bool('Whether it was a system access\'s key, and the access ended with it.'),
			), 'The revocation.'),
		);

	}

	/**
	 * @param string[] $required
	 * @param array $properties
	 * @param string $description
	 * @return array
	 */
	protected static function obj(array $required, array $properties, $description = '') {
		$schema = array('type' => 'object', 'properties' => $properties);
		if ($required) {
			$schema['required'] = $required;
		}
		if ($description !== '') {
			$schema['description'] = $description;
		}
		return $schema;
	}

	/**
	 * @param array $items
	 * @param string $description
	 * @return array
	 */
	protected static function arr(array $items, $description) {
		$schema = array('type' => 'array', 'items' => $items ? $items : new stdClass());
		if ($description !== '') {
			$schema['description'] = $description;
		}
		return $schema;
	}

	/** @return array */
	protected static function str($description) {
		return self::typed('string', $description);
	}

	/** @return array */
	protected static function int($description) {
		return self::typed('integer', $description);
	}

	/** @return array */
	protected static function bool($description) {
		return self::typed('boolean', $description);
	}

	/**
	 * A field whose type the schema does not pin (it varies, or comes from elsewhere). With $type, a
	 * documentation hint only - nothing a client validates.
	 *
	 * @param string $description
	 * @param string $type
	 * @return array
	 */
	protected static function any($description, $type = '') {
		$schema = array();
		if ($type === 'object') {
			$schema['type'] = 'object';
		}
		if ($description !== '') {
			$schema['description'] = $description;
		}
		return $schema;
	}

	/**
	 * @param string $type
	 * @param string $description
	 * @return array
	 */
	protected static function typed($type, $description) {
		$schema = array('type' => $type);
		if ($description !== '') {
			$schema['description'] = $description;
		}
		return $schema;
	}

}
