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
				'note'     => self::str('What a list leaves out.'),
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
				'created' => self::bool('Whether the record was created with this call.'),
				'warning' => self::str('Only when the field is not in use on this record: what it would need.'),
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
				'isHidden'             => self::bool('Whether the products are hidden until they are released in the product builder.'),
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
				'platform'        => self::str('The host: joomla, wordpress, magento2, laravel or symfony.'),
				'languages'       => self::any('The active languages and the one this request resolved to.', 'object'),
				'migrations'      => self::any('The migration state: versions, what is pending, whether updates are frozen and why.', 'object'),
				'charset'         => self::any('Whether every table is utf8mb4_unicode_ci, and which are not.', 'object'),
				'orphanedStrings' => self::any('Translation rows whose record is gone.', 'object'),
				'systemVars'      => self::any('The internal system variables and their values.'),
			)),

			// The back-office map, links, documentation and Commerce (ConfigboxMcpBackOfficeHelper).
			// cbx_describe_backoffice answers either the map or one screen, so nothing is required.
			'cbx_describe_backoffice' => self::obj(array(), array(
				'screens'       => self::arr(self::any('screen, title, menu, entity, guide.'), 'The map: every screen, its place in the menu, the entity it edits and its guide article.'),
				'howTo'         => self::any('Which tools do what on the screens, in sentences.', 'object'),
				'documentation' => self::arr(self::any('collection, label, for, documents.'), 'The documentation collections.'),
				'screen'        => self::any('With `screen`: that screen in detail - its groups with their fields, its record screen, its url.', 'object'),
			)),

			'cbx_backoffice_link' => self::obj(array('url', 'label', 'markdown', 'screen'), array(
				'url'      => self::str('The absolute address in the back office.'),
				'label'    => self::str('What to call the link: the record\'s title, else the screen\'s.'),
				'markdown' => self::str('The link as Markdown, ready to put in a reply.'),
				'screen'   => self::str('The screen it opens.'),
				'opens'    => self::arr(self::str(''), 'The groups of the form it unfolds.'),
				'focus'    => self::any('The field it points at, if any.'),
			)),

			'cbx_search_docs' => self::obj(array('query', 'results'), array(
				'query'   => self::str('The words searched for.'),
				'results' => self::arr(self::any('doc, collection, title, description, excerpt, score, url (the page on the documentation website).'), 'The best matches, best first.'),
			)),

			'cbx_read_doc' => self::obj(array('doc', 'markdown'), array(
				'doc'               => self::str('The document\'s name.'),
				'collection'        => self::str('Its collection.'),
				'title'             => self::str('Its title.'),
				'url'               => self::any('Its page on the public documentation website; null for an article of the store\'s own.'),
				'markdown'          => self::str('This part of the document.'),
				'length'            => self::int('The whole document\'s length in characters.'),
				'offset'            => self::int('Where this part starts.'),
				'nextOffset'        => self::any('Where the next part starts; absent or null at the end.'),
				'backOfficeHelpUrl' => self::any('An admin guide article\'s address in the back office\'s own help.'),
			)),

			'cbx_list_docs' => self::obj(array(), array(
				'collections' => self::arr(self::any('collection, label, for, documents.'), 'Without `collection`: the collections.'),
				'collection'  => self::any('With `collection`: its name.'),
				'docs'        => self::arr(self::any('doc, title, description.'), 'With `collection`: its documents.'),
			)),

			'cbx_describe_commerce' => self::obj(array('commerceSwitchedOn'), array(
				'commerceSwitchedOn' => self::bool('Whether Commerce is on in this store.'),
				'types'              => self::any('Without `type`: every record type with its area, writes and actions.'),
				'type'               => self::any('With `type`: its filters, writable fields and actions with their arguments.', 'object'),
			)),

			'cbx_list_commerce_records' => self::obj(array('type', 'total', 'offset', 'returned', 'records'), array(
				'type'     => self::str('The record type.'),
				'total'    => self::int('How many records match altogether.'),
				'offset'   => self::int('Where this page starts.'),
				'returned' => self::int('How many records this page holds.'),
				'records'  => self::arr(self::any('One record, whole.'), 'The records of this page, newest first.'),
			)),

			'cbx_get_commerce_record' => self::obj(array('type', 'record'), array(
				'type'   => self::str('The record type.'),
				'record' => self::any('The record, whole.'),
			)),

			'cbx_change_commerce_record' => self::obj(array('type', 'id'), array(
				'type'    => self::str('The record type.'),
				'id'      => self::int('The record changed or made.'),
				'change'  => self::str('What was done.'),
				'record'  => self::any('The record as it is now.'),
				'deleted' => self::bool('True when the record was deleted.'),
			)),

			// Conversations, insights and the recommendations workflow (ConfigboxMcpInsightsHelper).
			'cbx_get_insights' => self::obj(array('assistant', 'backlog', 'demand'), array(
				'source'      => self::str('Whose conversations: both, human or agent.'),
				'assistant'   => self::any('periods (one row per 30-day period with its rates) and satisfaction (each judgement with how often it reached the cart).', 'object'),
				'backlog'     => self::any('Recommendations new, completed and come back in 30 days.', 'object'),
				'demand'      => self::any('The demand ledger: days, signals, conversationCount, categories with their groups (title, count, quotes, products, conversations).', 'object'),
				'vendorRelay' => self::any('The relay to the software vendor: on, pending, rejected, lastAt, lastError.', 'object'),
				'screen'      => self::str('The Recommendations screen at the demand section.'),
				'note'        => self::str('Whose words the quotes are.'),
			)),

			'cbx_list_conversations' => self::obj(array('total', 'conversations'), array(
				'total'         => self::int('How many match.'),
				'offset'        => self::int('Where this page starts.'),
				'returned'      => self::int('How many this page holds.'),
				'totals'        => self::any('Sums over the same filter: conversations, turns, selections, refusals, wishes, errors, carts ...', 'object'),
				'conversations' => self::arr(self::any('id, reference, who, product, turns, refusals, wishes, errors, addedToCart, satisfaction, analyzed, url.'), 'Newest activity first.'),
				'note'          => self::str('Whose words they are.'),
			)),

			'cbx_get_conversation' => self::obj(array('id', 'reference', 'turns'), array(
				'id'        => self::int('The conversation.'),
				'reference' => self::str('Its reference.'),
				'product'   => self::str('The product it was about.'),
				'lessons'   => self::str('The lessons learned, once analysed.'),
				'findings'  => self::any('The structured analysis, once analysed.'),
				'turns'     => self::arr(self::any('turn, at, wrote, answer, error, noted (what the assistant recorded in that turn).'), 'Turn by turn.'),
				'url'       => self::str('The conversation in the journal.'),
				'note'      => self::str('Whose words they are.'),
			)),

			'cbx_fold_in_conversations' => self::obj(array('result'), array(
				'result' => self::any('processed, failed, opened, attached, regressed.', 'object'),
			)),

			'cbx_describe_recommendations' => self::obj(array('statuses', 'groups', 'routing'), array(
				'statuses' => self::arr(self::any('status, label, means.'), 'The statuses.'),
				'howToWorkThem' => self::str('How to take recommendations from the list to done, step by step.'),
				'groups'   => self::arr(self::any('group, label, about, receivedBy, worked.'), 'Who recommendations are for, and who receives each group.'),
				'routing'  => self::any('mode (supervised or direct), supervisor, vendorReviewer, howToChange, settingsLink.', 'object'),
				'you'      => self::any('The caller: groups, roles, what they may do and what waits for them.'),
				'screen'   => self::str('The Recommendations screen.'),
			)),

			'cbx_find_people' => self::obj(array('people'), array(
				'query'  => self::str('What was searched for.'),
				'people' => self::arr(self::any('id, name (with the e-mail address).'), 'Back-office accounts.'),
			)),

			'cbx_list_recommendations' => self::obj(array('total', 'recommendations'), array(
				'total'           => self::int('How many match.'),
				'offset'          => self::int('Where this page starts.'),
				'returned'        => self::int('How many this page holds.'),
				'recommendations' => self::arr(self::any('id, title, status, group, assignedTo, deadline, overdue, effect, effort, evidence, quote, url.'), 'In the screen\'s order.'),
				'note'            => self::str('Whose words the quotes are.'),
			)),

			'cbx_get_recommendation' => self::obj(array('id', 'title', 'status'), array(
				'id'       => self::int('The recommendation.'),
				'title'    => self::str('Its title.'),
				'status'   => self::str('Its status.'),
				'body'     => self::str('What it says.'),
				'evidence' => self::arr(self::any('conversation, quote, note, source, at.'), 'What it rests on.'),
				'notes'    => self::arr(self::any('by, text, at.'), 'The notes thread.'),
				'history'  => self::arr(self::any('event, from, to, note, by, at.'), 'What happened to it.'),
				'youMay'   => self::any('setStatuses, handOut, work.', 'object'),
				'url'      => self::str('The recommendation on the screen.'),
			)),

			'cbx_change_recommendation' => self::obj(array('change', 'id', 'status'), array(
				'change' => self::str('What was done.'),
				'id'     => self::int('The recommendation.'),
				'title'  => self::str('Its title.'),
				'status' => self::str('Its status now.'),
				'url'    => self::str('The recommendation on the screen.'),
			)),

			'cbx_outreach_email' => self::obj(array('action'), array(
				'action'            => self::str('compose or send.'),
				'to'                => self::any('name, email (and on compose whether the contact is complete).', 'object'),
				'subject'           => self::str('Composed subject.'),
				'body'              => self::str('Composed body.'),
				'recommendationIds' => self::arr(self::int(''), 'What the e-mail covers.'),
				'sent'              => self::bool('Whether it was sent.'),
			)),

			// The store-setup screens (ConfigboxMcpStoreSetupHelper).
			'cbx_get_store_health' => self::obj(array('legalAndTax'), array(
				'warnings'  => self::arr(self::any('key, source (critical, warning, setup, licence, tip), level, title, problem, solution, who, details, link, ignored, fix (kind: here, tool, setting, host, server or developer, with what it takes).'), 'Everything the dashboard warns about.'),
				'counts'    => self::any('How many items per source, ignored ones left out.', 'object'),
				'setup'     => self::any('features chosen and available, and steps with their state, what is open and the settings each asks for.', 'object'),
				'jobs'      => self::arr(self::any('job, name, state, warning, text.'), 'The scheduled jobs.'),
				'legalAndTax' => self::any('For law and tax questions: country, rulesLastChecked, features (feature, label, setting, on, requiredByLaw - null without country rules, needs), buyerTypes, deliveryAreas, ossThreshold (EU stores), ordersThisYear (consumer, business, counted, capped), guide, howToChange.', 'object'),
				'dashboard' => self::str('The dashboard.'),
				'howToFix'  => self::str('How fixes are made.'),
				'leftOut'   => self::str('Only where the back office\'s assistant may change the store\'s settings but not read its health: what is missing here and what opens it.'),
			)),

			'cbx_fix_store_issue' => self::obj(array('key', 'action', 'resolved'), array(
				'key'      => self::str('The item.'),
				'action'   => self::str('fix, run-job, ignore or unignore.'),
				'done'     => self::str('What was done.'),
				'resolved' => self::bool('Whether the dashboard no longer shows it.'),
				'item'     => self::any('The item as it is now; null once resolved.'),
			)),

			'cbx_change_setup_step' => self::obj(array('action'), array(
				'action'   => self::str('What was done.'),
				'step'     => self::str('The step.'),
				'state'    => self::str('Its state now.'),
				'label'    => self::str('The state in words.'),
				'open'     => self::arr(self::str(''), 'What is still open in it.'),
				'features' => self::arr(self::str(''), 'choose-features: the features now chosen.'),
				'steps'    => self::arr(self::str(''), 'choose-features: the steps the store now has.'),
			)),

			'cbx_translation_status' => self::obj(array('live', 'translated', 'whatNow'), array(
				'mainLanguage' => self::str('The main language of the store.'),
				'live'         => self::arr(self::str(''), 'The languages customers can choose.'),
				'translated'   => self::arr(self::any('language, from, live, translator (agent or cbx; for cbx also the model and where it is changed), status, texts, open, sentBack (open again, a person did not like them), approved, worthALook; for one language also its settings and the counts by kind.'), 'The languages that are translated by machine.'),
				'whatNow'      => self::str('The next step.'),
			)),
			'cbx_translation_setup' => self::obj(array('language', 'texts', 'open', 'whatNow'), array(
				'language' => self::str('The language that was prepared.'),
				'texts'    => self::int('How many texts it has in the source languages.'),
				'open'     => self::int('How many wait for a translation.'),
				'kinds'    => self::any('The counts by kind of text.'),
				'whatNow'  => self::str('The next step.'),
			)),
			'cbx_translation_next' => self::obj(array('language', 'rules'), array(
				'language'   => self::str('The language to translate into.'),
				'rules'      => self::arr(self::str(''), 'How to translate.'),
				'texts'      => self::arr(self::any('One place: where, texts (id => words), alsoWritten (language => id => words), nearby (other answers => translation), writtenIn.'), 'The portion.'),
				'products'   => self::any('Product => what it is, to understand its texts.'),
				'fixedTerms' => self::any('Term => its translation, those that are in the portion.'),
				'openTexts'  => self::int('How many texts are not finished, the portion among them.'),
				'finished'   => self::bool('Only when there is no portion: whether everything is done.'),
				'whatNow'    => self::str('Only when there is no portion: the next step.'),
			)),
			'cbx_translation_submit' => self::obj(array('stored'), array(
				'stored'     => self::int('How many texts were stored.'),
				'fix'        => self::any('Text id => problem and texts: to be sent again.'),
				'leftAlone'  => self::any('Text id => why it stays as it is.'),
				'texts'      => self::arr(self::any('As for cbx_translation_next.'), 'The next portion.'),
				'fixedTerms' => self::any('As for cbx_translation_next.'),
				'openTexts'  => self::int('As for cbx_translation_next.'),
				'finished'   => self::bool('Only when there is no portion: whether everything is done.'),
				'whatNow'    => self::str('Only when there is no portion: the next step.'),
			)),
			'cbx_translation_review' => self::obj(array('accepted', 'givenOutAgain', 'texts'), array(
				'accepted'      => self::int('How many translations were approved.'),
				'givenOutAgain' => self::int('How many refused texts are open again.'),
				'texts'         => self::arr(self::any('id, field, source, translation, why.'), 'What a person should look at.'),
			)),
			'cbx_translation_switch' => self::obj(array('language', 'live'), array(
				'language' => self::str('The language.'),
				'live'     => self::bool('Whether customers can choose it now.'),
			)),

			'cbx_list_agent_activity' => self::obj(array('total', 'entries'), array(
				'total'     => self::int('How many entries match.'),
				'offset'    => self::int('Where this page starts.'),
				'returned'  => self::int('How many this page holds.'),
				'entries'   => self::arr(self::any('id, at, sentence, tool, outcome, reason, who, connection, subject, detail.'), 'Newest first.'),
				'recording' => self::str('What the store records.'),
				'keptDays'  => self::int('How long entries are kept.'),
				'screen'    => self::str('The Agent activity screen.'),
				'note'      => self::str('Whose words they are.'),
			)),

			'cbx_list_payments' => self::obj(array(), array(
				'total'    => self::int('How many match.'),
				'offset'   => self::int('Where this page starts.'),
				'returned' => self::int('How many this page holds.'),
				'payments' => self::arr(self::any('id, orderId, provider, flow, state, amount, currency, testMode, providerRef, created, settledAt.'), 'Newest first.'),
				'payment'  => self::any('With id: one payment with its timeline.', 'object'),
				'screen'   => self::str('The Payments screen.'),
			)),

			'cbx_change_payment' => self::obj(array('action', 'payment'), array(
				'action'  => self::str('settle, fail or note.'),
				'payment' => self::any('The payment as it is now.', 'object'),
			)),

			'cbx_get_customer_fields' => self::obj(array('fields'), array(
				'fields' => self::any('Field name => show_/require_ switches per form.', 'object'),
				'forms'  => self::arr(self::str(''), 'The forms.'),
			)),

			'cbx_set_customer_fields' => self::obj(array('fields', 'changed'), array(
				'fields'  => self::any('The changed fields as they are now.', 'object'),
				'changed' => self::arr(self::str(''), 'Their names.'),
			)),

			'cbx_list_customer_webhooks' => self::obj(array(), array(
				'switchedOn' => self::bool('Whether customers may set up webhooks.'),
				'total'      => self::int('How many there are.'),
				'webhooks'   => self::arr(self::any('id, name, url, events, status, pausedBy, lastDelivery ...'), 'The webhooks.'),
				'webhook'    => self::any('With id: one, with its deliveries.', 'object'),
				'screen'     => self::str('The Customer webhooks screen.'),
			)),

			'cbx_change_customer_webhook' => self::obj(array('id', 'action'), array(
				'id'      => self::int('The webhook.'),
				'action'  => self::str('pause, resume or delete.'),
				'webhook' => self::any('As it is now; null once deleted.'),
			)),

			'cbx_run_part_source' => self::obj(array('id', 'action'), array(
				'id'      => self::int('The part source.'),
				'action'  => self::str('test or sync.'),
				'answers' => self::bool('test: whether the source answered.'),
				'status'  => self::str('sync: ok, skipped or failed.'),
				'run'     => self::int('sync: the recorded run.'),
				'message' => self::str('What the source or the import said.'),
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
				'notes'                 => self::arr(self::any(''), 'What the scripts left to read, each with a level (note or warning) and a text: the views the table rename made again, a view it could not make again, a trigger that names a renamed table.'),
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
