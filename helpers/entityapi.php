<?php
defined('CB_VALID_ENTRY') or die();

/**
 * Entity CRUD, once, for every caller.
 *
 * WHAT THIS IS
 * ------------
 * The generic create / read / update / delete pipeline over ConfigBox's metadata-driven models,
 * with no transport of its own. THIS IS THE ONE PLACE ENTITY CRUD LIVES. Every surface is a thin
 * edge on top of it, and each edge owns only what is genuinely its own:
 *
 *   | Surface     | Where                       | What the edge adds and nothing more          |
 *   |-------------|-----------------------------|----------------------------------------------|
 *   | REST / HTTP | ConfigboxControllerApiv1    | bearer auth, status codes, RFC 9457 bodies   |
 *   | MCP / stdio | ConfigboxMcpHelper          | which entities are writable, read-only, prose|
 *   | Admin UI    | KenedoController::store()   | core.manage, reads the form post, renders    |
 *   | CLI         | configbox:run-task -> same  | argument parsing, exit codes                 |
 *   | in-process  | customizations, migrations  | nothing - they call it directly              |
 *
 * The rule that keeps it that way: an edge may translate (a status, a message, an argument), and it
 * may refuse (auth, a policy). It may NOT re-implement the registry or the pipeline. If a surface
 * needs behaviour they do not have, the behaviour belongs HERE, once, not beside it.
 *
 * TWO THINGS ARE SHARED, and it is worth naming them separately:
 *
 *   1. THE REGISTRY - getEntityModels(). Which entities exist and which model each one is. The type
 *      generator walks the same answer when it writes generated/records and generated/schemas, so
 *      the entity list, the shipped schemas and the record stubs cannot disagree. ConfigboxMcpHelper
 *      asks this class for the list and decides only POLICY on top of it (which are writable).
 *
 *   2. THE WRITE PIPELINE - runStorePipeline(). prepareForStorage / isInsert / validateData / store
 *      / purge, in that order, including the isInsert timing that decides whether a create reports
 *      itself as one.
 *
 * The only honest difference between surfaces is HOW A $data OBJECT IS OBTAINED: a form post has a
 * request to read, an API call has a JSON body, an MCP tool has an arguments map. That sits ABOVE
 * runStorePipeline(). Everything below it is identical by construction rather than by agreement -
 * which is the point, because agreement drifts and construction cannot.
 *
 * NOTHING HERE IS MCP-SHAPED, even though the code was extracted from the MCP helper - that was
 * simply where a generic pipeline had been written first. Its dependencies were renamed to match:
 * the rule vocabulary is `ConfigboxRuleAuthoringHelper` (helpers/ruleauthoring.php), not the old
 * `ConfigboxMcpRulesHelper`, because a shared core calling into something MCP-named is a dependency
 * pointing the wrong way and makes one system look like two.
 *
 * It was MOVED rather than rewritten, because that code carries fixes that were expensive to find
 * and are invisible in a reading: the memoised-record clone in decodeRuleFields(), the
 * initData()-vs-getDataFromRequest() split in buildDataFromFields(), the self-contradicting defaults
 * dropUnacceptableDefaults() clears. Every one of those comments is load-bearing. See each method.
 *
 * THE ADMIN UI IS ON IT TOO, since the pipeline was extracted. KenedoController::store() builds its
 * $data from the form post and then calls runStorePipeline(), so an admin save and an API write take
 * exactly the same path from that point on - and so does `configbox:run-task`, which reaches the
 * same controller. There is no longer a second copy to keep in step.
 *
 * @see KenedoController::store()  the admin/CLI edge, which now calls runStorePipeline()
 *
 * ERRORS ARE TYPED, NOT PROSE
 * ---------------------------
 * The one deliberate change made during the extraction. The MCP code caught
 * `KenedoValidationException` and rethrew it as a plain `Exception` carrying an imploded sentence,
 * because a JSON-RPC tool result is text. That threw away the per-field `issues`, which is exactly
 * what an HTTP 422 needs in order to tell a form WHERE the problem is.
 *
 * So the service lets the typed exceptions out:
 *
 *   | Thrown                       | Means                              | HTTP |
 *   |------------------------------|------------------------------------|------|
 *   | KenedoValidationException    | the caller's data was refused      | 422  |
 *   | KenedoNotFoundException      | no such entity or record           | 404  |
 *   | KenedoSystemException        | something broke on our side        | 500  |
 *
 * `ConfigboxMcpHelper` flattens them back to prose at its own boundary, so the MCP contract is
 * unchanged. See ConfigboxMcpHelper::flattenForTool().
 *
 * NO AUTHORIZATION LIVES HERE - ON PURPOSE
 * ----------------------------------------
 * Every caller has authorized before it gets here: the HTTP API and the MCP server with a key, a command with CBX_KEY or
 * the server key, the back office with the screen's permission. Authorization belongs to the transport.
 * See docs/technical/com_configbox_permissions.md.
 *
 * THE WIRE SHAPE IS DECIDED HERE TOO. Reads and writes return records already projected by
 * ConfigboxApiRecord - translations nested under their field, no flat per-language keys. It used to
 * be the HTTP controller's job, which meant MCP answered a bare string where HTTP answered a map,
 * and once list rows started nesting MCP disagreed with ITSELF. A surface may translate a status or
 * a message; it may not disagree about the shape of a record.
 *
 * @see ConfigboxApiRecord    the wire projection (nested translations), applied here
 * @see ConfigboxApiResponse  the HTTP envelope
 * @see docs/technical/com_configbox_entity_api.md
 */
class ConfigboxEntityApiHelper {

	/** Hard ceiling on a page of records, whatever the caller asks for. */
	const MAX_LIST_LIMIT = 200;

	/** Page size when the caller does not say. */
	const DEFAULT_LIST_LIMIT = 50;

	/** @var array<string, KenedoModel>|null Memoised entity name => model. */
	protected static $entityModels = null;

	// ---------------------------------------------------------------------------------------------
	// The registry
	// ---------------------------------------------------------------------------------------------

	/**
	 * Every entity that has opted in, as entity name => model.
	 *
	 * ONE REGISTRY, SHARED WITH THE GENERATED ARTIFACTS. A model joins by returning a name from
	 * `getEntityName()`, and that same answer is what `ConfigboxTypeGenerator` walks when it writes
	 * `generated/records/{read,write}/*.php` and `generated/schemas/{read,write}/*.json`. Deriving the API's
	 * entity list from anywhere else would let the two drift - and the failure mode is nasty, because
	 * a published schema for an entity the API refuses (or vice versa) is a documented lie rather
	 * than a visible error.
	 *
	 * Customization models take part exactly like stock ones; the generator globs them too.
	 *
	 * @return array<string, KenedoModel> Keyed by entity name, sorted by it
	 */
	public static function getEntityModels() {

		if (self::$entityModels === null) {
			$generator = new ConfigboxTypeGenerator();
			// A model whose getApiOperations() names none is no entity of the API: its records are read on their
			// screen. (The generator describes it all the same, for the PHP types of a store's own code.)
			self::$entityModels = array_filter($generator->getModels(), function ($model) {
				return count($model->getApiOperations()) > 0;
			});
		}

		return self::$entityModels;
	}

	/**
	 * Just the names, for a discovery response or an error message.
	 *
	 * @return string[]
	 */
	public static function getEntityNames() {
		return array_keys(self::getEntityModels());
	}

	/**
	 * Resolves a caller-supplied entity name to its model.
	 *
	 * The name is matched against the registry, never turned into a class name - so no caller input
	 * ever reaches an autoloader or a `new`.
	 *
	 * @param string $entity
	 * @return KenedoModel
	 * @throws KenedoNotFoundException If no entity goes by that name.
	 */
	public static function getModelForEntity($entity) {

		$models = self::getEntityModels();

		if (!is_string($entity) || !isset($models[$entity])) {
			$given = is_scalar($entity) ? (string) $entity : gettype($entity);
			throw new KenedoNotFoundException('Unknown entity "'.$given.'". Known entities are: '.implode(', ', array_keys($models)).'.');
		}

		return $models[$entity];
	}

	// ---------------------------------------------------------------------------------------------
	// Read
	// ---------------------------------------------------------------------------------------------

	/**
	 * A page of records, projected down to the entity's listing columns.
	 *
	 * Listing columns rather than full records, because a full record carries every joined and
	 * derived column - that is a lot of bytes for a caller that is deciding what to read next, and
	 * `getOne()` returns everything anyway.
	 *
	 * @param string $entity
	 * @param array  $filters  Model-specific filters; unknown keys are the model's business
	 * @param int    $limit    Clamped to [1, MAX_LIST_LIMIT]
	 * @param int    $offset   Clamped to >= 0
	 * @param string $language Empty means the store default
	 * @return array{entity:string, total:int, offset:int, limit:int, returned:int, fields:string[], records:array[]}
	 * @throws KenedoNotFoundException|KenedoValidationException
	 */
	public static function getMany($entity, array $filters = array(), $limit = self::DEFAULT_LIST_LIMIT, $offset = 0, $language = '') {
		$model = self::getModelForEntity($entity);
		self::assertOperation($model, $entity, 'list');
		return self::getManyForModel($model, $entity, $filters, $limit, $offset, $language);
	}

	/**
	 * As getMany(), for a caller that already holds a model.
	 *
	 * EVERY PUBLIC METHOD HERE COMES IN TWO FORMS, and the split is a resolver over a core rather
	 * than two implementations:
	 *
	 *   getMany($entity, ...)              resolves the name against the registry, then calls ->
	 *   getManyForModel($model, $entity, ...)   the actual work
	 *
	 * The name-taking form is for callers that speak entity names - the REST surface and the MCP
	 * tools. The model-taking form is for callers that already have a model and may not have a
	 * registry entry at all: KenedoController works for EVERY model in the component, including the
	 * many that never opted into type generation and so have no entity name. Routing those through
	 * the resolver would refuse them.
	 *
	 * (An earlier comment justified the split by MCP using different entity names - its `list` for
	 * this registry's `product-list`. That is no longer true; MCP adopted the registry's names. The
	 * split survives on the reason above, which is the better one.)
	 *
	 * @param KenedoModel $model
	 * @param string      $entity Caller's name for the entity; used only in the response and messages
	 * @param array       $filters
	 * @param int         $limit
	 * @param int         $offset
	 * @param string      $language
	 * @return array{entity:string, total:int, offset:int, limit:int, returned:int, fields:string[], records:array[]}
	 * @throws KenedoValidationException
	 */
	public static function getManyForModel($model, $entity, array $filters = array(), $limit = self::DEFAULT_LIST_LIMIT, $offset = 0, $language = '') {

		$limit  = max(1, min(self::MAX_LIST_LIMIT, (int) $limit));
		$offset = max(0, (int) $offset);

		self::assertLanguage($language);

		$records = $model->getRecords($filters, array('start' => $offset, 'limit' => $limit), array(), $language);
		$total   = $model->getRecords($filters, array(), array(), $language, true);

		$fields = array();
		$ruleFields = array();

		foreach ($model->getPropertiesForListing() as $property) {
			// A sensitive field never leaves through the API - not even as a listing column.
			// See ConfigboxApiRecord::getSensitiveFieldNames().
			if ($property->isApiSensitive()) {
				continue;
			}
			// A listing column that exists only to be rendered in the admin table (storage kind
			// 'layout', e.g. the materials rows' `what` and `how_many`) is on no record, so it is
			// no field of the API either. Announcing it in `fields` promised a column no row carries.
			if ($property->getStorageKind() === 'layout') {
				continue;
			}
			$fields[] = $property->propertyName;
			if ($property->getType() === 'rule') {
				$ruleFields[$property->propertyName] = true;
			}
		}

		if (!in_array($model->getTableKey(), $fields, true)) {
			array_unshift($fields, $model->getTableKey());
		}

		$rows = array();

		foreach ($records as $record) {

			$row = array();

			foreach ($fields as $field) {

				if (!property_exists($record, $field)) {
					continue;
				}

				// Rules are decoded on the LIST path too, not only on the single-record one. `rules`
				// IS a listing column on questions and answers, and leaving it raw here would hand
				// back the engine's own token stream under the very field name that getOne() fills
				// with the authoring vocabulary - one field, two shapes, depending on which call you
				// happened to make. Cheap: decode() is pure and issues no queries.
				if (isset($ruleFields[$field])) {
					$row[$field] = ConfigboxRuleAuthoringHelper::decode($record->{$field});
					continue;
				}

				// TRANSLATABLES need nothing special any more. A single read answers the plain key
				// with the requested language's text, so a listing column carrying the same plain
				// string is the SAME shape rather than a second one - which is what the map here
				// existed to prevent. A listing stays projected down to its listing columns, so the
				// per-language `title_en_GB` keys a single read also carries are not repeated here;
				// ask for the record when you want every language.

				$row[$field] = $record->{$field};

			}

			$rows[] = $row;
		}

		return array(
			'entity'   => $entity,
			'total'    => (int) $total,
			'offset'   => $offset,
			'limit'    => $limit,
			'returned' => count($rows),
			'fields'   => $fields,
			'records'  => $rows,
		);
	}

	/**
	 * One full record, with rule fields in their authoring form.
	 *
	 * @param string $entity
	 * @param int    $id
	 * @param string $language Empty means the store default
	 * @return object The record, as a stdClass - see generated/records/read/<entity>.php for its shape
	 * @throws KenedoNotFoundException|KenedoValidationException
	 */
	public static function getOne($entity, $id, $language = '') {
		$model = self::getModelForEntity($entity);
		self::assertOperation($model, $entity, 'read');
		return self::getOneForModel($model, $entity, $id, $language);
	}

	/**
	 * As getOne(), for a caller that resolved the model itself. See getManyForModel().
	 *
	 * @param KenedoModel $model
	 * @param string      $entity
	 * @param int         $id
	 * @param string      $language
	 * @return object
	 * @throws KenedoNotFoundException|KenedoValidationException
	 */
	public static function getOneForModel($model, $entity, $id, $language = '') {

		$id = (int) $id;

		if ($id <= 0) {
			throw new KenedoValidationException('The id must be a positive integer.');
		}

		self::assertLanguage($language);

		$record = $model->getRecord($id, $language);

		if (!$record) {
			throw KenedoNotFoundException::forRecord($entity, $id);
		}

		return self::project($model, self::decodeRuleFields($model, $record));
	}

	/**
	 * The wire shape of one record: translations nested, flat per-language keys gone.
	 *
	 * HERE, NOT AT EACH SURFACE. The projection used to live in the HTTP controller alone, so MCP
	 * returned a record whose `title` was a bare string with `title_en_GB` beside it while HTTP
	 * returned a map - and once list rows started nesting (getManyForModel, for the same reason rules
	 * are decoded there) MCP had the split INSIDE itself: a map from a list, a string from a read.
	 *
	 * A surface may translate a status or a message. It may not disagree about the shape of a record.
	 * So the shared layer decides, and every surface reading through it gets the same answer.
	 *
	 * @param KenedoModel $model
	 * @param object      $record
	 * @return array
	 */
	public static function project($model, $record) {
		return ConfigboxApiRecord::project($model, $record);
	}

	// ---------------------------------------------------------------------------------------------
	// Write
	// ---------------------------------------------------------------------------------------------

	/**
	 * Creates a record and returns it.
	 *
	 * @param string $entity
	 * @param array  $fields Field name => value, flat (translations already flattened by the caller)
	 * @return array The stored record, re-read and projected to the wire shape
	 * @throws KenedoNotFoundException|KenedoValidationException|KenedoSystemException
	 */
	public static function create($entity, array $fields) {
		return self::createForModel(self::getModelForEntity($entity), $entity, $fields);
	}

	/**
	 * As create(), for a caller that resolved the model itself. See getManyForModel().
	 *
	 * @param KenedoModel $model
	 * @param string      $entity
	 * @param array       $fields
	 * @return object
	 * @throws KenedoValidationException|KenedoSystemException
	 */
	public static function createForModel($model, $entity, array $fields) {

		self::assertOperation($model, $entity, 'create');

		// An id among the fields would silently turn a create into an update of THAT record.
		unset($fields[$model->getTableKey()]);

		self::assertKnownFields($model, $entity, $fields);

		// A rule may only reference questions of its own product, and on a create the product can
		// only come from the fields - the record does not exist yet.
		self::encodeRuleFields($model, $fields, self::getProductFromFields($model, $fields, null));

		$data = self::buildDataFromFields($model, $fields, null);
		$id   = self::storeData($model, $data);

		return self::project($model, self::decodeRuleFields($model, $model->getRecord($id)));
	}

	/**
	 * Changes an existing record, leaving unsupplied fields as they are, and returns it.
	 *
	 * PARTIAL BY CONSTRUCTION - see buildDataFromFields(), which seeds the request with the stored
	 * record before overlaying the caller's fields. Sending one field changes one field. Sending a
	 * field as empty still CLEARS it: that is how you clear one, and it is what a form post does.
	 *
	 * @param string $entity
	 * @param int    $id
	 * @param array  $fields
	 * @return array The stored record, re-read and projected to the wire shape
	 * @throws KenedoNotFoundException|KenedoValidationException|KenedoSystemException
	 */
	public static function update($entity, $id, array $fields) {
		return self::updateForModel(self::getModelForEntity($entity), $entity, $id, $fields);
	}

	/**
	 * As update(), for a caller that resolved the model itself. See getManyForModel().
	 *
	 * @param KenedoModel $model
	 * @param string      $entity
	 * @param int         $id
	 * @param array       $fields
	 * @return object
	 * @throws KenedoNotFoundException|KenedoValidationException|KenedoSystemException
	 */
	public static function updateForModel($model, $entity, $id, array $fields) {

		self::assertOperation($model, $entity, 'update');

		$id = (int) $id;

		if ($id <= 0) {
			throw new KenedoValidationException('The id must be a positive integer.');
		}

		$existing = $model->getRecord($id);

		if (!$existing) {
			throw KenedoNotFoundException::forRecord($entity, $id);
		}

		self::assertKnownFields($model, $entity, $fields, $existing);

		$fields[$model->getTableKey()] = $id;

		// On an update the product is known from the stored record, so a rule's references can be
		// checked against the product this question or answer actually belongs to.
		self::encodeRuleFields($model, $fields, self::getProductFromFields($model, $fields, $existing));

		$data = self::buildDataFromFields($model, $fields, $existing);

		self::storeData($model, $data);

		return self::project($model, self::decodeRuleFields($model, $model->getRecord($id)));
	}

	/**
	 * Refuses an operation the entity does not support (KenedoModel::getApiOperations()).
	 *
	 * HERE, IN THE SHARED LAYER, so HTTP and MCP refuse identically - and the OpenAPI document,
	 * which reads the same declaration, never advertises what this would refuse. Singletons
	 * (settings, store) are the motivating case: one row, seeded at install; a create or delete is
	 * not a permission problem but a request that cannot mean anything.
	 *
	 * @param KenedoModel $model
	 * @param string      $entity
	 * @param string      $operation 'list', 'read', 'create', 'update' or 'delete'
	 * @return void
	 * @throws KenedoValidationException Naming the operations the entity does support
	 */
	protected static function assertOperation($model, $entity, $operation) {

		$supported = $model->getApiOperations();

		if (self::$writingForResource > 0) {
			// A commerce resource's declared write (ConfigboxApiResourceActions) - the storage rows of
			// a Commerce document are read-only as entities, but the resource may change the fields
			// it declares, through this same pipeline.
			return;
		}

		if (!in_array($operation, $supported, true)) {
			$resource = method_exists($model, 'getApiResourcePath') ? $model->getApiResourcePath() : '';
			throw new KenedoValidationException(
				'The entity "'.$entity.'" does not support "'.$operation.'". It supports: '.implode(', ', $supported).'.'
				.($resource !== '' ? ' Change it through /cbx-api/v1/'.$resource.' - the commerce resource and its actions.' : '')
			);
		}
	}

	/** @var int Above 0 while a commerce resource writes through this layer. */
	protected static $writingForResource = 0;

	/**
	 * Runs a commerce resource's write through the entity pipeline, past the read-only declaration
	 * of the Commerce document entities. Only ConfigboxApiResourceActions calls this, with the
	 * fields the resource declares writable.
	 *
	 * @param callable $work
	 * @return mixed What $work returns
	 */
	public static function writeForResource(callable $work) {
		self::$writingForResource++;
		try {
			return $work();
		}
		finally {
			self::$writingForResource--;
		}
	}

	/**
	 * Deletes one record.
	 *
	 * ONE ID PER CALL, deliberately: a bulk delete is the single operation where a misunderstood
	 * instruction does unbounded damage. `KenedoModel::delete()` takes an array and pre-checks
	 * `canDelete()` for every id, collecting ALL blocking reasons - so a refusal arrives as "linked
	 * with these records: ..." rather than a bare false - and we hand it exactly one.
	 *
	 * @param string $entity
	 * @param int    $id
	 * @return void
	 * @throws KenedoNotFoundException|KenedoValidationException|KenedoSystemException
	 */
	public static function delete($entity, $id) {
		self::deleteForModel(self::getModelForEntity($entity), $entity, $id);
	}

	/**
	 * As delete(), for a caller that resolved the model itself. See getManyForModel().
	 *
	 * @param KenedoModel $model
	 * @param string      $entity
	 * @param int         $id
	 * @return void
	 * @throws KenedoNotFoundException|KenedoValidationException|KenedoSystemException
	 */
	public static function deleteForModel($model, $entity, $id) {

		self::assertOperation($model, $entity, 'delete');

		$id = (int) $id;

		if ($id <= 0) {
			throw new KenedoValidationException('The id must be a positive integer.');
		}

		if (!$model->getRecord($id)) {
			throw KenedoNotFoundException::forRecord($entity, $id);
		}

		self::deleteManyForModel($model, array($id));
	}

	/**
	 * The one place a delete actually happens - every surface funnels here, exactly like the store
	 * pipeline. The admin form's batch delete (KenedoController::delete()) passes several ids; the
	 * REST/MCP single-record paths pass one after their own existence check. No per-id existence
	 * check here: `KenedoModel::delete()` pre-checks `canDelete()` for every id and refuses the
	 * whole batch with every blocking reason, which is the aggregation the admin list relies on.
	 *
	 * @param KenedoModel $model
	 * @param int[]       $ids
	 * @return void
	 * @throws KenedoValidationException|KenedoSystemException
	 */
	public static function deleteManyForModel($model, array $ids) {

		// The cache check of test sites: nothing unless it is on
		ConfigboxCacheHelper::warmEntriesBeforeChanges();

		// Typed exceptions travel out untouched: a refusal ("it is still in use") is the caller's
		// problem to act on and must keep its field-level detail.
		$model->delete($ids);

		// Only the entries made from the tables the delete changed
		ConfigboxCacheHelper::purgeCacheAfterChanges();

		$model->forgetRecords();
	}

	// ---------------------------------------------------------------------------------------------
	// The storage pipeline
	// ---------------------------------------------------------------------------------------------

	/**
	 * What of a request says where it goes and which form it is, not what a record holds. Models read some of
	 * it while they read their fields.
	 */
	const REQUEST_CONTEXT = array('option', 'controller', 'task', 'view', 'format', 'lang', 'language', 'form_type');

	/**
	 * Takes everything out of the request but its context, for buildDataFromFields(), which puts it back. A
	 * request can hold values named like a field - its own id among them - that no caller sent as one.
	 *
	 * @param KenedoModel $model
	 * @param array       $snapshot KRequest::getSnapshot()
	 * @return void
	 */
	protected static function leaveOnlyContextInRequest($model, array $snapshot) {

		$context = array_diff_key(array_flip(self::REQUEST_CONTEXT), $model->getProperties());

		KRequest::restoreSnapshot(array_map(function($values) use ($context) {
			return array_intersect_key((array) $values, $context);
		}, $snapshot));

	}

	/**
	 * Builds the normalised data object the storage pipeline expects, out of the caller's fields.
	 *
	 * Kenedo has no "make me a record from an array" seam: every property reads ITSELF off the
	 * request (`KenedoProperty::getDataFromRequest`), which is what knows that a translatable field
	 * is really one request key per active language, that a boolean arrives as "1"/"0", and so on.
	 * Rather than reimplement all of that per property type - and drift from it - we put the
	 * caller's fields where the properties look, let the model read them, and put the request back.
	 * `KRequest::getSnapshot()` makes that safe: nothing of it is left for whatever runs next.
	 *
	 * $existingRecord is what makes a PARTIAL update possible. `getDataFromRequest()` reads every
	 * property, so a field the caller did not send would come back as its default and overwrite the
	 * stored value. Seeding the request with the current record first means "unsupplied" reads as
	 * "unchanged". `getRecord()` is the right seed because the translatable property appends its
	 * per-language keys to it (title_en_GB, title_de_DE, ...) - exactly the keys the properties look for.
	 *
	 * What the request held before is out of it meanwhile (leaveOnlyContextInRequest()): the record is made of
	 * the caller's fields and the stored record, and of nothing else.
	 *
	 * @param KenedoModel $model
	 * @param array       $fields         Caller-supplied field name => value
	 * @param object|null $existingRecord The current record for an update, NULL for a create
	 * @return object
	 */
	protected static function buildDataFromFields($model, array $fields, $existingRecord) {

		$snapshot = KRequest::getSnapshot();

		// Machine values: plain numbers with a decimal point, whatever the admin's language says
		// (a stored "1.500" is one and a half, not fifteen hundred). See KenedoPropertyNumber.
		$plainBefore = KenedoPropertyNumber::$readPlainNumbers;
		KenedoPropertyNumber::$readPlainNumbers = true;

		try {

			self::leaveOnlyContextInRequest($model, $snapshot);

			if ($existingRecord) {
				foreach (get_object_vars($existingRecord) as $key => $value) {
					if (is_scalar($value) || is_array($value) || $value === null) {
						KRequest::setVar($key, $value);
					}
				}
			}

			$properties = $model->getProperties();

			foreach ($fields as $key => $value) {
				// A translation sent as null is to be cleared. In the request NULL means "not sent", which keeps it
				KRequest::setVar($key, ($value === null && !isset($properties[$key])) ? '' : $value);
			}

			// A CREATE goes through initData() rather than getDataFromRequest(): it reads the request
			// the same way, then fills every field the request did NOT CARRY with that property's
			// declared default. It is the framework's own "new record" seam - KenedoView uses it to
			// render an empty admin form. Without it a field the caller did not send arrives as NULL
			// and a NOT NULL column rejects the insert (product.visualization_type, whose definition
			// declares 'none', is what caught this).
			//
			// "Did not carry" is NULL, not empty() - a field the caller sent as 0, '0' or '' keeps
			// that value. It read empty() until 2026-09-08, which made an explicit falsy value
			// indistinguishable from an absent one and silently replaced it with the default. See
			// KenedoModel::initData().
			//
			// An UPDATE must NOT use it: defaults would fight the seeded current values, and there is
			// nothing to default anyway because every field is already seeded.
			if ($existingRecord !== null) {
				return $model->getDataFromRequest();
			}

			$data = $model->initData();
			$data = self::dropUnacceptableDefaults($model, $data);
			$data = self::nullBaseTableValuesToEmptyStrings($model, $data);

			return $data;

		}
		finally {
			KRequest::restoreSnapshot($snapshot);
			KenedoPropertyNumber::$readPlainNumbers = $plainBefore;
		}

	}

	/**
	 * THE write. Every surface that stores a record goes through this method.
	 *
	 * Four callers reach it: the REST controller, the MCP tools, anything in-process, and -
	 * through KenedoController::store() - the admin UI and `configbox:run-task`. What differs
	 * between them is only how they obtain a `$data` object: a form post has a request to read, an
	 * API call has a JSON body. What must NOT differ is what happens to that object afterwards, and
	 * this is the one place it is written down.
	 *
	 * The order is not arbitrary and the middle step is the subtle one. `isInsert()` is asked AFTER
	 * prepareForStorage(), because a property may fill the table key in there, and BEFORE store(),
	 * because store() sets it on the way out - that window is the only place the answer is right.
	 * Getting it wrong makes a create report itself as an update, which is how a `201` silently
	 * becomes a `200`.
	 *
	 * Nothing is caught. prepareForStorage() / validateData() / store() already throw the typed
	 * exceptions the surfaces translate, and re-wrapping them here would cost the caller the
	 * field-level issues a 422 needs.
	 *
	 * @param KenedoModel $model
	 * @param object      $data As built from a request or from caller-supplied fields
	 * @return array{id:int, wasInsert:bool, notices:string[]} notices: see KenedoModel::addStoreNotice()
	 * @throws KenedoValidationException|KenedoSystemException
	 */
	public static function runStorePipeline($model, $data) {

		// A regional sales manager's record must not change a field the store keeps to itself
		// (Settings > Sales partners). Refuses by throwing, and puts the stored values on the record
		// so that what is prepared and validated below is what will be stored. Nothing happens for
		// anybody else. @see ConfigboxCommerce2ManagerScope::FIELD_SWITCHES
		ConfigboxCommerce2ManagerScope::assertMayChangeFields($model, $data);

		// The cache check of test sites: nothing unless it is on
		ConfigboxCacheHelper::warmEntriesBeforeChanges();

		$model->prepareForStorage($data);

		$wasInsert = (bool) $model->isInsert($data);

		$model->validateData($data);
		$model->store($data);

		// Only the entries made from the tables the save changed: the form, the REST API and the MCP tools
		// all save through here. @see ConfigboxCacheHelper::purgeCacheAfterChanges()
		ConfigboxCacheHelper::purgeCacheAfterChanges();

		// A model that stores a whole set of rows rather than one record (the customer fields, the
		// settings-style screens) has no table key, and so no id to give back. Reading $data->{''}
		// would warn, which a host that turns warnings into errors (Magento's developer mode)
		// answers with a 500 after the store had already succeeded.
		$key = (string) $model->getTableKey();

		return array(
			'id'        => ($key !== '' && isset($data->$key)) ? (int) $data->$key : 0,
			'wasInsert' => $wasInsert,
			'notices'   => $model->takeStoreNotices(),
		);
	}

	/**
	 * Convenience wrapper for the callers that only want the id back.
	 *
	 * @param KenedoModel $model
	 * @param object      $data
	 * @return int
	 * @throws KenedoValidationException|KenedoSystemException
	 */
	protected static function storeData($model, $data) {
		$result = self::runStorePipeline($model, $data);
		return $result['id'];
	}

	/**
	 * Refuses, naming them: fields the entity does not have, fields no value can be stored in this way (a picture, a
	 * list of records), and values outside a field's fixed choices.
	 *
	 * WHY REJECT RATHER THAN IGNORE. A silently dropped field is the worst outcome available: the
	 * caller is told 200, believes it set something, and the store disagrees. That is the same
	 * failure the API contract calls out for `setSelection` - "a success reported for a change that
	 * did not happen is worse than an error, because nothing looks wrong".
	 *
	 * The accepted set is the property definitions plus, for a translatable property, its per-language
	 * keys - the same derivation `KenedoLanguageHelper::getTranslationKey()` does everywhere else,
	 * rather than a second guess at the format. `additionalProperties: false` in the generated write
	 * schemas says the same thing to a client that validates before sending.
	 *
	 * @param KenedoModel $model
	 * @param string      $entity
	 * @param array       $fields
	 * @param object|null $existing The stored record on an update: a value that is stored already is never refused
	 * @return void
	 * @throws KenedoValidationException
	 */
	protected static function assertKnownFields($model, $entity, array $fields, $existing = null) {

		$known = array($model->getTableKey() => true);
		$tags  = KenedoLanguageHelper::getActiveLanguageTags();

		$translatable = array();

		$properties = $model->getProperties();

		foreach ($properties as $name => $property) {

			$known += array_fill_keys($property->getApiFieldNames(), true);

			if ($property->getType() === 'translatable') {
				$translatable[$name] = true;
				foreach ($tags as $tag) {
					$known[KenedoLanguageHelper::getTranslationKey($name, $tag)] = true;
				}
			}
		}

		$unknown = array();
		$issues = array();

		foreach ($fields as $name => $value) {

			if (!isset($known[$name])) {
				$unknown[] = $name;
				$issues[] = array(
					'field'   => $name,
					'label'   => $name,
					'message' => 'The '.$entity.' entity has no field called "'.$name.'".',
				);
				continue;
			}

			// A translatable's PLAIN key takes one language's text, not a map of them. The nested
			// `{"title": {"en_GB": "…"}}` form used to be accepted and flattened here; it is gone,
			// and a caller still sending it must be TOLD rather than have the whole field silently
			// dropped by the property (which reads a string and would store the array as garbage or
			// nothing). Refusing it by name is also what keeps the shape from creeping back.
			if (isset($translatable[$name]) && is_array($value)) {
				$unknown[] = $name;
				$issues[] = array(
					'field'   => $name,
					'label'   => $name,
					'message' => 'Field "'.$name.'" takes one language\'s text, not an object of languages. '
						.'Write each language through its own key, e.g. "'
						.KenedoLanguageHelper::getTranslationKey($name, reset($tags) ?: 'en-GB').'".',
				);
				continue;
			}

			$refusal = isset($properties[$name]) ? self::getValueRefusal($properties[$name], $value, $existing) : '';

			if ($refusal !== '') {
				$unknown[] = $name;
				$issues[] = array('field' => $name, 'label' => $name, 'message' => $refusal);
			}
		}

		if (!$unknown) {
			return;
		}

		throw new KenedoValidationException(
			'Unusable field'.(count($unknown) > 1 ? 's' : '').' for '.$entity.': '.implode(', ', $unknown).'.',
			$issues
		);
	}

	/**
	 * Why a value cannot be stored in a field, or an empty string when it can.
	 *
	 * @param KenedoProperty $property
	 * @param mixed          $value    As the caller sent it
	 * @param object|null    $existing The stored record on an update
	 * @return string
	 */
	protected static function getValueRefusal($property, $value, $existing) {

		$name = $property->propertyName;
		$isEmpty = ($value === null || $value === '' || $value === false || $value === array());
		$isStored = ($existing !== null && isset($existing->{$name}) && is_scalar($existing->{$name}) && is_scalar($value) && (string) $existing->{$name} === (string) $value);

		if ($isStored) {
			return '';
		}

		$reason = $property->getUnwritableReason();

		if ($reason !== '') {
			// Nothing sent for a field that holds nothing asks for no change
			$holdsNothing = ($existing === null || (property_exists($existing, $name) && empty($existing->{$name})));
			return ($isEmpty && $holdsNothing) ? '' : 'Field "'.$name.'" '.$reason.'.';
		}

		if ($isEmpty || !in_array($property->getType(), array('dropdown', 'radio'), true)) {
			return '';
		}

		$choices = self::getStaticChoices($property);

		if (count($choices) === 0 || (is_scalar($value) && array_key_exists((string) $value, $choices))) {
			return '';
		}

		return 'The value for "'.$name.'" is not one of the allowed options: '.implode(', ', array_keys($choices)).'.';
	}

	/**
	 * Clears any seeded default that the property itself would reject.
	 *
	 * `initData()` applies each property's declared `default` without checking it against that
	 * property's own rules, and some declarations disagree with themselves. On this store,
	 * product.detail_panes_display_method declares `default => 'accordeon'` while its `choices` list
	 * contains only 'tabs' - so a record seeded from the definition fails the definition's own
	 * validation with "The value for Product panes display method is not one of the allowed options."
	 *
	 * The admin form never trips over it because the field is `invisible`: nothing is rendered,
	 * nothing is posted, and `KenedoPropertyDropdown::check()` lets an EMPTY non-required value
	 * through. So clearing an out-of-set default reproduces what the form does, rather than inventing
	 * a value.
	 *
	 * Only closed enums are touched - a dropdown/radio with a static `choices` map. A dynamic
	 * (modelClass-driven) dropdown has no knowable set here and is left alone, exactly as its own
	 * check() leaves it alone.
	 *
	 * @param KenedoModel $model
	 * @param object      $data
	 * @return object The same object, with unacceptable defaults blanked
	 */
	protected static function dropUnacceptableDefaults($model, $data) {

		foreach ($model->getProperties() as $name => $property) {

			if (!in_array($property->getType(), array('dropdown', 'radio'), true)) {
				continue;
			}

			if (!isset($data->{$name}) || $data->{$name} === '' || $data->{$name} === null) {
				continue;
			}

			$choices = self::getStaticChoices($property);

			if (count($choices) === 0) {
				continue;
			}

			if (!array_key_exists((string) $data->{$name}, $choices)) {
				$data->{$name} = '';
			}

		}

		return $data;
	}

	/**
	 * A property's closed choice set, or an empty array when it has none.
	 *
	 * The three definition keys are the three spellings the property types actually use; a dynamic
	 * (modelClass-driven) dropdown declares none of them, which is how "no knowable set" is detected.
	 * A dropdown's `retiredChoices` belong to the set: no longer offered in the form, but a record may
	 * carry one and its own check() accepts it - blanking it here switched such a product silently.
	 *
	 * @param KenedoProperty $property
	 * @return array The choices map, value => label
	 */
	public static function getStaticChoices($property) {

		foreach (array('choices', 'items', 'radios') as $key) {
			$choices = $property->getPropertyDefinition($key, array());
			if (is_array($choices) && count($choices)) {
				$retired = $property->getPropertyDefinition('retiredChoices', array());
				return is_array($retired) ? $choices + $retired : $choices;
			}
		}

		return array();
	}

	/**
	 * Turns NULLs into empty strings for columns the base table declares NOT NULL.
	 *
	 * A property with no declared default seeds NULL, and a NOT NULL column rejects the insert. The
	 * admin form does not hit this because a rendered field always posts SOMETHING, even if empty.
	 *
	 * @param KenedoModel $model
	 * @param object      $data
	 * @return object
	 */
	protected static function nullBaseTableValuesToEmptyStrings($model, $data) {

		$notNullColumns = self::getNotNullColumns($model->getTableName());

		foreach ($model->getProperties() as $property) {

			foreach ($property->getDataKeysForBaseTable($data) as $key) {

				if (!isset($notNullColumns[$key])) {
					continue;
				}

				if (property_exists($data, $key) && $data->{$key} === null) {
					$data->{$key} = '';
				}

			}

		}

		return $data;
	}

	/**
	 * The NOT NULL columns of a table, as a name => true map.
	 *
	 * Asked of the schema rather than inferred from property definitions, because nullability is a
	 * property of the COLUMN and nothing in the definitions records it. Memoised per process.
	 *
	 * @param string $tableName Table name, possibly with the '#__' prefix placeholder
	 * @return array<string, bool>
	 */
	protected static function getNotNullColumns($tableName) {

		static $memo = array();

		if (isset($memo[$tableName])) {
			return $memo[$tableName];
		}

		$db = KenedoPlatform::getDb();

		// SHOW COLUMNS resolves the '#__' prefix through the same query path the models use, so there
		// is no prefix handling to get wrong here.
		$db->setQuery('SHOW COLUMNS FROM '.$db->getQuoted($tableName));

		$columns = $db->loadObjectList();

		$notNull = array();

		foreach ((array) $columns as $column) {
			// MySQL reports 'NO' in the Null field for a NOT NULL column.
			if (isset($column->Null) && strtoupper($column->Null) === 'NO') {
				$notNull[$column->Field] = true;
			}
		}

		$memo[$tableName] = $notNull;

		return $notNull;
	}

	// ---------------------------------------------------------------------------------------------
	// Rules
	// ---------------------------------------------------------------------------------------------

	/**
	 * Converts any rule-typed field from the authoring form into the string the engine stores.
	 *
	 * The nested authoring form becomes the engine's token stream (ConfigboxRuleAuthoringHelper), and that
	 * is all - the JSON is handed over unmodified.
	 *
	 * It used to be `addslashes`-ed here, to survive a `stripslashes()` that
	 * `KenedoProperty::getDataFromRequest()` ran over every ALLOW_RAW value. That call was
	 * magic_quotes compensation, dead since PHP 5.4, and it ate real backslashes: a rule whose value
	 * contained a quote reached the database as invalid JSON. It has been removed at the source, so
	 * compensating for it here would now double the escaping.
	 *
	 * @param KenedoModel $model
	 * @param array       $fields    by reference - rule fields are replaced with their stored form
	 * @param int         $productId for validating referenced questions/answers; 0 turns that off
	 * @return void
	 * @throws KenedoValidationException when a rule cannot be expressed
	 */
	protected static function encodeRuleFields($model, array &$fields, $productId) {

		foreach ($model->getProperties() as $name => $property) {

			if ($property->getType() !== 'rule' || !array_key_exists($name, $fields)) {
				continue;
			}

			$result = ConfigboxRuleAuthoringHelper::encode($fields[$name], $productId);

			if (count($result['errors'])) {
				throw new KenedoValidationException(
					'The rule for "'.$name.'" could not be used: '.implode(' ', $result['errors']),
					array(array(
						'field'   => $name,
						'label'   => (string) $property->getPropertyDefinition('label', $name),
						'message' => implode(' ', $result['errors']),
					))
				);
			}

			$fields[$name] = $result['json'];

		}

	}

	/**
	 * Replaces stored rule strings with the authoring form, so what a caller reads is what it can
	 * send back. A rule this vocabulary cannot express round-trips as `{"raw": "..."}`.
	 *
	 * @param KenedoModel $model
	 * @param object      $record
	 * @return object
	 */
	protected static function decodeRuleFields($model, $record) {

		if (!$record) {
			return $record;
		}

		// CLONE FIRST. getRecord() hands back a MEMOISED object, so decoding in place would rewrite
		// the model's own cached row - turning `rules` from the stored string into an array or NULL
		// for everyone who reads that record afterwards in this process.
		//
		// Not theoretical: a read followed by an update in the SAME process seeded the update from
		// the poisoned row and wrote NULL into a NOT NULL column, failing with "Column 'rules' cannot
		// be null" on an update that never mentioned rules. Invisible where every call is its own
		// process, reproducible in-process - which is exactly what the HTTP surface is.
		$record = clone $record;

		foreach ($model->getProperties() as $name => $property) {

			if ($property->getType() !== 'rule' || !isset($record->{$name})) {
				continue;
			}

			$record->{$name} = ConfigboxRuleAuthoringHelper::decode($record->{$name});

		}

		return $record;

	}

	/**
	 * Which product a rule-bearing record belongs to, so its references can be checked.
	 *
	 * The MODEL says (KenedoModel::getRuleScopeProductId), from the record as it will be after the
	 * write: the stored record with the incoming fields laid over it, or the fields alone on a
	 * create. This used to know only questions and answers and answered 0 for anything else, which
	 * turned reference checking off for exactly the records that came later.
	 *
	 * Returns 0 when it cannot be determined, which turns reference checking off rather than
	 * rejecting the write - better to store a rule than to refuse one over a lookup we could not do.
	 *
	 * @param KenedoModel $model
	 * @param array       $fields
	 * @param object|null $existing
	 * @return int
	 */
	protected static function getProductFromFields($model, array $fields, $existing) {

		$data = $existing ? (array) $existing : array();

		foreach ($fields as $name => $value) {
			$data[$name] = $value;
		}

		return (int) $model->getRuleScopeProductId((object) $data);

	}

	// ---------------------------------------------------------------------------------------------
	// Shared checks
	// ---------------------------------------------------------------------------------------------

	/**
	 * Rejects an unknown language tag here, with the valid set in the message, rather than letting
	 * KenedoModel fail with something the caller cannot act on.
	 *
	 * @param string $languageTag Empty means "store default", which is always fine
	 * @return void
	 * @throws KenedoValidationException
	 */
	public static function assertLanguage($languageTag) {

		if ($languageTag === '' || $languageTag === null) {
			return;
		}

		$active = KenedoLanguageHelper::getActiveLanguageTags();

		if (!in_array($languageTag, $active, true)) {
			throw new KenedoValidationException(
				'Language "'.$languageTag.'" is not active on this store. Active languages are: '.implode(', ', $active).'.',
				array(array('field' => 'language', 'label' => 'Language', 'message' => 'Not an active language on this store.'))
			);
		}
	}

}
