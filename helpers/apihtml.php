<?php
defined('CB_VALID_ENTRY') or die();

/**
 * Renders the OpenAPI document as a single, self-contained HTML reference.
 *
 * WHY NOT REDOC OR SWAGGER UI
 * ---------------------------
 * Both are excellent and both are a CDN script tag away - which is exactly the problem. This file is
 * meant to be opened from a support ticket, an offline laptop, or a customer's intranet, and a
 * reference that renders blank without a network is not a reference. Everything here is inline: no
 * script, no font, no stylesheet fetched from anywhere. Open it, and it works.
 *
 * It also lets the page say the things a generic renderer cannot - that a display value is read-only
 * and you write the id instead, that a create needs the default language while a PATCH does not - because
 * those live in the descriptions this component generates rather than in the OpenAPI vocabulary.
 *
 * Field tables sit in <details> elements. With 819 read fields and 612 write fields across 42
 * entities, everything open at once is a wall; everything closed is a table of contents you can
 * actually scan.
 *
 * @see ConfigboxOpenApiHelper  the source document
 */
class ConfigboxApiHtmlHelper {

	/** @var array<string,bool> Record schemas already rendered in full, so each is emitted once. */
	protected static $renderedRecordSchemas = array();

	/** @var array<string,bool> Named response shapes (components) already rendered, so each is emitted once. */
	protected static $renderedShapes = array();

	/**
	 * @param array|null $document
	 * @return string A complete HTML document
	 */
	public static function render($document = null, $fragment = false) {

		if ($document === null) {
			$document = ConfigboxOpenApiHelper::buildDocument();
		}

		// Reset, so rendering twice in one process produces the same bytes both times.
		self::$renderedRecordSchemas = array();
		self::$renderedShapes = array();

		$html = array();

		// FRAGMENT MODE omits the document wrapper, for a host that supplies its own <head> - a docs
		// site embedding this, or a hosted page whose skeleton is fixed. The stylesheet still comes
		// along, because the point of this renderer is that the markup and its styling travel
		// together; a fragment that inherits someone else's CSS is not the same page.
		if (!$fragment) {
			$html[] = '<!doctype html>';
			$html[] = '<html lang="en"><head><meta charset="utf-8">';
			$html[] = '<meta name="viewport" content="width=device-width, initial-scale=1">';
			$html[] = '<title>'.self::esc($document['info']['title'].' '.$document['info']['version']).' — API reference</title>';
			$html[] = '<style>'.self::getStyles().'</style>';
			$html[] = '</head><body>';
		}
		else {
			$html[] = '<style>'.self::getStyles().'</style>';
		}

		$html[] = '<div class="cbx-api-reference">';
		$html[] = self::renderSidebar($document);

		$html[] = '<main>';
		$html[] = self::renderHeader($document);
		$html[] = self::renderGroups($document);
		$html[] = '</main>';
		$html[] = '</div>';

		if (!$fragment) {
			$html[] = '</body></html>';
		}

		return implode("\n", $html);
	}

	/**
	 * @param array $document
	 * @return string
	 */
	protected static function renderHeader(array $document) {

		$server = isset($document['servers'][0]['variables']['baseUrl']['default'])
			? $document['servers'][0]['variables']['baseUrl']['default'].'/cbx-api' : '';

		$out = '<header class="page-head" id="top">';
		$out .= '<h1>'.self::esc($document['info']['title']).' <span class="ver">'.self::esc($document['info']['version']).'</span></h1>';
		$out .= '<p class="lede">'.self::esc($document['info']['summary']).'</p>';

		if ($server !== '') {
			$out .= '<p class="base">Base URL <code>'.self::esc($server).'</code></p>';
		}

		$out .= '<div class="prose">'.self::markdown($document['info']['description']).'</div>';
		$out .= '</header>';

		return $out;
	}

	/**
	 * @param array $document
	 * @return string
	 */
	protected static function renderSidebar(array $document) {

		$byTag = self::groupOperations($document);

		$out = '<nav class="sidebar"><a class="brand" href="#top">'.self::esc($document['info']['title']).'</a>';

		foreach ($document['tags'] as $tag) {

			if (empty($byTag[$tag['name']])) {
				continue;
			}

			$out .= '<div class="nav-group"><a class="nav-group-title" href="#'.self::slug($tag['name']).'">'
				.self::esc($tag['name']).' <span class="count">'.count($byTag[$tag['name']]).'</span></a><ul>';

			foreach ($byTag[$tag['name']] as $entry) {
				$out .= '<li><a href="#'.self::slug($entry['operation']['operationId']).'">'
					.'<span class="m m-'.strtolower($entry['method']).'">'.strtoupper($entry['method']).'</span> '
					.self::esc($entry['operation']['summary']).'</a></li>';
			}

			$out .= '</ul></div>';
		}

		$out .= '</nav>';

		return $out;
	}

	/**
	 * @param array $document
	 * @return string
	 */
	protected static function renderGroups(array $document) {

		$byTag = self::groupOperations($document);
		$out = '';

		foreach ($document['tags'] as $tag) {

			if (empty($byTag[$tag['name']])) {
				continue;
			}

			$out .= '<section class="group" id="'.self::slug($tag['name']).'">';
			$out .= '<h2>'.self::esc($tag['name']).'</h2>';

			if (!empty($tag['description'])) {
				$out .= '<div class="prose group-intro">'.self::markdown($tag['description']).'</div>';
			}

			foreach ($byTag[$tag['name']] as $entry) {
				$out .= self::renderOperation($entry, $document);
			}

			$out .= '</section>';
		}

		return $out;
	}

	/**
	 * @param array $entry
	 * @param array $document
	 * @return string
	 */
	protected static function renderOperation(array $entry, array $document) {

		$operation = $entry['operation'];
		$method = strtoupper($entry['method']);

		// `security: [{}]` means "no auth" - the session-based runtime calls. Which of the two an
		// endpoint uses is the first thing a client has to get right, and it is not guessable from
		// the path, so it is marked rather than left to the prose.
		$sessionBased = (isset($operation['security']) && $operation['security'] === array(array()));

		$out = '<article class="op" id="'.self::slug($operation['operationId']).'">';
		$out .= '<h3><span class="m m-'.strtolower($method).'">'.$method.'</span> '
			.self::esc($operation['summary']).'</h3>';
		$out .= '<p class="path"><code>'.$method.' /cbx-api'.self::esc($entry['path']).'</code>'
			.'<span class="auth auth-'.($sessionBased ? 'session' : 'token').'">'
			.($sessionBased ? 'session cookie' : 'bearer token').'</span></p>';

		if (!empty($operation['description'])) {
			$out .= '<div class="prose">'.self::markdown($operation['description']).'</div>';
		}

		$parameters = self::resolveParameters($operation, $document);

		if (count($parameters)) {
			$out .= '<h4>Parameters</h4><div class="table-wrap"><table class="fields"><thead><tr><th>Name</th><th>In</th><th>Type</th><th>Required</th><th>Description</th></tr></thead><tbody>';
			foreach ($parameters as $parameter) {
				$schema = isset($parameter['schema']) ? $parameter['schema'] : array();
				$out .= '<tr><td><code>'.self::esc($parameter['name']).'</code></td>'
					.'<td>'.self::esc(isset($parameter['in']) ? $parameter['in'] : '').'</td>'
					.'<td>'.self::esc(self::typeOf($schema)).'</td>'
					.'<td>'.(!empty($parameter['required']) ? '<span class="req">required</span>' : '—').'</td>'
					.'<td>'.self::markdownInline(isset($parameter['description']) ? $parameter['description'] : '').'</td></tr>';
			}
			$out .= '</tbody></table></div>';
		}

		$out .= self::renderSchemaTable($operation, $document, 'requestBody', 'Request body fields');
		$out .= self::renderExamples($operation, $document);
		$out .= self::renderResponses($operation, $document);

		$out .= '</article>';

		return $out;
	}

	/**
	 * A sample request body and a sample success response, side by side with the field tables.
	 *
	 * The tables above say what each field MEANS; these say what the whole thing LOOKS LIKE, which is
	 * the question a reader asks first and the one a table answers worst. Both come from
	 * ConfigboxApiExampleHelper, the same materialiser the Postman collection uses, so the sample in
	 * the reference and the sample in the app cannot differ.
	 *
	 * Collapsed by default. A product's record is 98 fields, and a page where every operation opens
	 * with a 98-line block is a page nobody scrolls.
	 *
	 * @param array $operation
	 * @param array $document
	 * @return string
	 */
	protected static function renderExamples(array $operation, array $document) {

		$blocks = array();

		if (isset($operation['requestBody']['content']['application/json']['schema'])) {

			$schema = ConfigboxApiExampleHelper::resolveSchema(
				$operation['requestBody']['content']['application/json']['schema'], $document);

			$body = ConfigboxApiExampleHelper::forWriteSchema($schema);

			if (!($body instanceof stdClass)) {
				$blocks[] = array('Request body', $body,
					'Required fields carry a usable value; optional ones a typed placeholder. Delete what you do not need.');
			}
		}

		foreach ((array) (isset($operation['responses']) ? $operation['responses'] : array()) as $code => $response) {

			if ((int) $code < 200 || (int) $code >= 300) {
				continue;
			}

			if (isset($response['$ref'])) {
				$response = self::resolveRef($response['$ref'], $document);
			}

			if (!isset($response['content']['application/json']['schema'])) {
				continue;
			}

			$blocks[] = array('Response '.$code,
				ConfigboxApiExampleHelper::forSchema($response['content']['application/json']['schema'], $document),
				'');
			break;
		}

		if (!count($blocks)) {
			return '';
		}

		$out = '<h4>Examples</h4>';

		foreach ($blocks as $block) {
			list($title, $value, $note) = $block;
			$json = json_encode($value, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
			$out .= '<details class="example"><summary>'.self::esc($title).'</summary>'
				.($note !== '' ? '<p class="note">'.self::esc($note).'</p>' : '')
				.'<pre class="sample"><code>'.self::esc($json).'</code></pre></details>';
		}

		return $out;
	}

	/**
	 * The write-schema field table for an operation that has a request body.
	 *
	 * @param array  $operation
	 * @param array  $document
	 * @param string $which
	 * @param string $title
	 * @return string
	 */
	protected static function renderSchemaTable(array $operation, array $document, $which, $title) {

		if ($which !== 'requestBody' || !isset($operation['requestBody']['content']['application/json']['schema']['$ref'])) {
			return '';
		}

		$schema = self::resolveRef($operation['requestBody']['content']['application/json']['schema']['$ref'], $document);

		if (!is_array($schema) || empty($schema['properties'])) {
			return '';
		}

		return self::fieldDetails($title, $schema, true);
	}

	/**
	 * @param array $operation
	 * @param array $document
	 * @return string
	 */
	protected static function renderResponses(array $operation, array $document) {

		$out = '<h4>Responses</h4><div class="table-wrap"><table class="fields codes"><tbody>';
		$readRef = null;
		$success = null;
		$problem = false;

		foreach ((array) $operation['responses'] as $code => $response) {

			if (isset($response['$ref'])) {
				$response = self::resolveRef($response['$ref'], $document);
			}

			$isSuccess = (substr((string) $code, 0, 1) === '2');
			$class = $isSuccess ? 'ok' : 'bad';
			$out .= '<tr><td><span class="code '.$class.'">'.self::esc((string) $code).'</span></td>'
				.'<td>'.self::markdownInline(isset($response['description']) ? $response['description'] : '').'</td></tr>';

			// Remember the record schema so the read fields can be listed once, below.
			if ($readRef === null && isset($response['content']['application/json']['schema']['properties']['data']['properties']['record']['$ref'])) {
				$readRef = $response['content']['application/json']['schema']['properties']['data']['properties']['record']['$ref'];
			}

			if ($isSuccess && $success === null && !empty($response['content'])) {
				$media = reset($response['content']);
				if (isset($media['schema']) && key($response['content']) !== 'text/html') {
					$success = $media['schema'];
				}
			}

			if (isset($response['content']['application/problem+json'])) {
				$problem = true;
			}
		}

		$out .= '</tbody></table></div>';

		// Every other operation: what the answer holds, field by field. A field whose shape is a named
		// component links to that shape's table, which is emitted once on the page.
		if ($readRef === null && $success !== null) {
			$out .= self::renderResponseFields($success, $document);
		}

		if ($problem) {
			$out .= self::renderShapeOnce('Problem', $document, 'Every error above answers with the problem shape');
		}

		// ONCE PER ENTITY, not once per operation. The same record schema is the response of the
		// list, the create, the read and the update - rendering it four times added a megabyte and
		// taught a reader nothing on the second reading. It is emitted against the single-record GET,
		// which is where someone looks for "what comes back", and the other three link to it.
		if ($readRef !== null) {

			$schema = self::resolveRef($readRef, $document);
			$anchor = self::slug($readRef);

			if (is_array($schema) && !empty($schema['properties'])) {

				if (empty(self::$renderedRecordSchemas[$readRef])) {
					self::$renderedRecordSchemas[$readRef] = true;
					$out .= '<div id="'.$anchor.'">'.self::fieldDetails('Response record fields', $schema, false).'</div>';
				}
				else {
					$out .= '<p class="xref">Returns the same record shape as '
						.'<a href="#'.$anchor.'">the read endpoint</a> — '
						.count($schema['properties']).' fields.</p>';
				}
			}
		}

		return $out;
	}

	/**
	 * A collapsible field table.
	 *
	 * @param string $title
	 * @param array  $schema
	 * @param bool   $showRequired
	 * @return string
	 */
	protected static function fieldDetails($title, array $schema, $showRequired) {

		$required = isset($schema['required']) ? (array) $schema['required'] : array();
		$count = count($schema['properties']);

		$out = '<details class="fieldset"><summary>'.self::esc($title).' <span class="count">'.$count.'</span></summary>';
		$out .= '<div class="table-wrap"><table class="fields"><thead><tr><th>Field</th><th>Type</th>'
			.($showRequired ? '<th>Required</th>' : '<th>Read-only</th>').'<th>Description</th></tr></thead><tbody>';

		foreach ($schema['properties'] as $name => $property) {

			$flag = $showRequired
				? (in_array($name, $required, true) ? '<span class="req">required</span>' : '—')
				: (!empty($property['readOnly']) ? '<span class="ro">read-only</span>' : '—');

			$out .= '<tr><td><code>'.self::esc($name).'</code></td>'
				.'<td>'.self::esc(self::typeOf($property)).'</td>'
				.'<td>'.$flag.'</td>'
				.'<td>'.self::markdownInline(isset($property['description']) ? $property['description'] : '').'</td></tr>';
		}

		$out .= '</tbody></table></div></details>';

		return $out;
	}

	/**
	 * The fields of a success answer: the members of `data` (or of the whole body, for the documents
	 * served bare), then the named shapes they use that the page has not shown yet.
	 *
	 * @param array $schema The response's media schema
	 * @param array $document
	 * @return string
	 */
	protected static function renderResponseFields(array $schema, array $document) {

		$body = self::resolveSchema($schema, $document);
		$title = 'Response fields';

		if (isset($body['properties']['data'])) {
			$data = $body['properties']['data'];
			$title = 'Response data fields';
		}
		else {
			$data = $schema;
		}

		$shapes = array();
		$rows = array();
		$name = self::shapeName($data);

		if ($name !== null) {
			// `data` IS a named shape: say so, and let the shape's own table do the listing.
			$shapes[$name] = true;
			$out = '<p class="xref">'.($title === 'Response data fields' ? '<code>data</code> is ' : 'The body is ')
				.self::shapeLinks(array($name)).'.</p>';
		}
		else {
			$resolved = self::resolveSchema($data, $document);
			if (!is_array($resolved) || empty($resolved['properties'])) {
				return '';
			}
			self::collectFieldRows($resolved, '', $document, $rows, $shapes, 0);
			$out = self::fieldRowsTable($title, $rows);
		}

		foreach (array_keys($shapes) as $shape) {
			$out .= self::renderShapeTree($shape, $document);
		}

		return $out;
	}

	/**
	 * Renders a named shape and, after it, every shape it uses - each once per page. A shape shown
	 * before is a link to where it was shown.
	 *
	 * @param string $name
	 * @param array $document
	 * @return string
	 */
	protected static function renderShapeTree($name, array $document) {

		$out = '';
		$queue = array($name);
		$linked = array();

		while (count($queue)) {

			$shape = array_shift($queue);

			if (!empty(self::$renderedShapes[$shape])) {
				if ($shape === $name && empty($linked[$shape])) {
					$out .= '<p class="xref">Shape <a href="#'.self::shapeAnchor($shape).'">'.self::esc($shape).'</a> is described above.</p>';
					$linked[$shape] = true;
				}
				continue;
			}

			$schema = self::resolveRef('#/components/schemas/'.$shape, $document);

			if (!is_array($schema)) {
				continue;
			}

			self::$renderedShapes[$shape] = true;

			$rows = array();
			$uses = array();
			$alternatives = self::alternatives($schema);

			if ($alternatives) {
				$out .= '<div id="'.self::shapeAnchor($shape).'" class="shape"><p class="xref"><strong>'.self::esc($shape).'</strong>: one of '
					.self::shapeLinks($alternatives).'. '.self::markdownInline(isset($schema['description']) ? $schema['description'] : '').'</p></div>';
				$uses = array_fill_keys($alternatives, true);
			}
			elseif (!empty($schema['properties'])) {
				self::collectFieldRows($schema, '', $document, $rows, $uses, 0);
				$title = $shape.(isset($schema['description']) && $schema['description'] !== '' ? ' — '.$schema['description'] : '');
				$out .= '<div id="'.self::shapeAnchor($shape).'" class="shape">'.self::fieldRowsTable($title, $rows).'</div>';
			}

			foreach (array_keys($uses) as $used) {
				if (empty(self::$renderedShapes[$used])) {
					$queue[] = $used;
				}
			}
		}

		return $out;
	}

	/**
	 * A named shape on its own (the problem body), once per page; a link to it afterwards.
	 *
	 * @param string $name
	 * @param array $document
	 * @param string $lead
	 * @return string
	 */
	protected static function renderShapeOnce($name, array $document, $lead) {

		if (!empty(self::$renderedShapes[$name])) {
			return '<p class="xref">'.self::esc($lead).': <a href="#'.self::shapeAnchor($name).'">'.self::esc($name).'</a>.</p>';
		}

		return '<p class="xref">'.self::esc($lead).':</p>'.self::renderShapeTree($name, $document);
	}

	/**
	 * Flattens an object schema into table rows. Inline objects and arrays of them are walked into
	 * (`price.net`, `pages[].title`); a named shape stops the walk and is collected for its own table.
	 *
	 * @param array $schema
	 * @param string $prefix
	 * @param array $document
	 * @param array $rows   by reference: [name, type html, required, description]
	 * @param array $shapes by reference: shape name => true
	 * @param int $depth
	 * @return void
	 */
	protected static function collectFieldRows(array $schema, $prefix, array $document, array &$rows, array &$shapes, $depth) {

		$required = isset($schema['required']) ? (array) $schema['required'] : array();

		foreach ((array) $schema['properties'] as $name => $property) {

			$path = $prefix.$name;
			$description = isset($property['description']) ? $property['description'] : '';
			$isRequired = in_array($name, $required, true);

			$named = self::shapeName($property);
			$items = (isset($property['items']) && is_array($property['items'])) ? $property['items'] : null;
			$itemName = ($items !== null) ? self::shapeName($items) : null;
			$alternatives = self::alternatives($property);

			if ($named !== null) {
				$shapes[$named] = true;
				$resolved = self::resolveRef('#/components/schemas/'.$named, $document);
				if ($description === '' && is_array($resolved) && isset($resolved['description'])) {
					$description = $resolved['description'];
				}
				$rows[] = array($path, self::shapeLinks(array($named)), $isRequired, $description);
				continue;
			}

			if ($itemName !== null) {
				$shapes[$itemName] = true;
				$rows[] = array($path, 'array of '.self::shapeLinks(array($itemName)), $isRequired, $description);
				continue;
			}

			if ($alternatives) {
				foreach ($alternatives as $alternative) {
					$shapes[$alternative] = true;
				}
				$rows[] = array($path, (count($alternatives) === 1 ? self::shapeLinks($alternatives).' or null' : 'one of '.self::shapeLinks($alternatives)), $isRequired, $description);
				continue;
			}

			$rows[] = array($path, self::esc(self::typeOf($property)), $isRequired, $description);

			// Walk into inline structure, a few levels deep - deeper than that is a named shape anyway.
			if ($depth < 4) {
				if (!empty($property['properties'])) {
					self::collectFieldRows($property, $path.'.', $document, $rows, $shapes, $depth + 1);
				}
				elseif ($items !== null && !empty($items['properties'])) {
					self::collectFieldRows($items, $path.'[].', $document, $rows, $shapes, $depth + 1);
				}
			}
		}
	}

	/**
	 * @param string $title
	 * @param array[] $rows
	 * @return string
	 */
	protected static function fieldRowsTable($title, array $rows) {

		$out = '<details class="fieldset"><summary>'.self::esc($title).' <span class="count">'.count($rows).'</span></summary>';
		$out .= '<div class="table-wrap"><table class="fields"><thead><tr><th>Field</th><th>Type</th><th>Always</th><th>Description</th></tr></thead><tbody>';

		foreach ($rows as $row) {
			list($name, $typeHtml, $isRequired, $description) = $row;
			$out .= '<tr><td><code>'.self::esc($name).'</code></td>'
				.'<td>'.$typeHtml.'</td>'
				.'<td>'.($isRequired ? 'yes' : '—').'</td>'
				.'<td>'.self::markdownInline($description).'</td></tr>';
		}

		$out .= '</tbody></table></div></details>';

		return $out;
	}

	/**
	 * The component name a schema refers to, or null when it is not a component reference.
	 *
	 * @param mixed $schema
	 * @return string|null
	 */
	protected static function shapeName($schema) {

		if (is_array($schema) && isset($schema['$ref']) && strpos($schema['$ref'], '#/components/schemas/') === 0) {
			return substr($schema['$ref'], strlen('#/components/schemas/'));
		}

		return null;
	}

	/**
	 * The named shapes of a oneOf/anyOf, when every alternative but `null` is one.
	 *
	 * @param array $schema
	 * @return string[]
	 */
	protected static function alternatives(array $schema) {

		foreach (array('oneOf', 'anyOf') as $keyword) {

			if (empty($schema[$keyword]) || !is_array($schema[$keyword])) {
				continue;
			}

			$names = array();

			foreach ($schema[$keyword] as $alternative) {
				$name = self::shapeName($alternative);
				if ($name !== null) {
					$names[] = $name;
				}
			}

			return $names;
		}

		return array();
	}

	/**
	 * @param string[] $names
	 * @return string
	 */
	protected static function shapeLinks(array $names) {

		$links = array();

		foreach ($names as $name) {
			$links[] = '<a href="#'.self::shapeAnchor($name).'">'.self::esc($name).'</a>';
		}

		return implode(' | ', $links);
	}

	/**
	 * @param string $name
	 * @return string
	 */
	protected static function shapeAnchor($name) {
		return 'shape-'.self::slug($name);
	}

	/**
	 * Resolves a component reference, or returns the schema as it is.
	 *
	 * @param array $schema
	 * @param array $document
	 * @return array|null
	 */
	protected static function resolveSchema(array $schema, array $document) {

		$name = self::shapeName($schema);

		return ($name === null) ? $schema : self::resolveRef('#/components/schemas/'.$name, $document);
	}

	// ---------------------------------------------------------------------------------------------
	// Plumbing
	// ---------------------------------------------------------------------------------------------

	/**
	 * @param array $document
	 * @return array<string, array[]>
	 */
	protected static function groupOperations(array $document) {

		$byTag = array();

		foreach ($document['paths'] as $path => $operations) {
			foreach ($operations as $method => $operation) {
				$tag = isset($operation['tags'][0]) ? $operation['tags'][0] : 'Other';
				$byTag[$tag][] = array('path' => $path, 'method' => $method, 'operation' => $operation);
			}
		}

		return $byTag;
	}

	/**
	 * @param array $operation
	 * @param array $document
	 * @return array[]
	 */
	protected static function resolveParameters(array $operation, array $document) {

		$out = array();

		foreach ((array) (isset($operation['parameters']) ? $operation['parameters'] : array()) as $parameter) {
			if (isset($parameter['$ref'])) {
				$parameter = self::resolveRef($parameter['$ref'], $document);
			}
			if (is_array($parameter) && isset($parameter['name'])) {
				$out[] = $parameter;
			}
		}

		return $out;
	}

	/**
	 * Follows a local `#/a/b/c` reference.
	 *
	 * @param string $ref
	 * @param array  $document
	 * @return array|null
	 */
	protected static function resolveRef($ref, array $document) {

		if (substr($ref, 0, 2) !== '#/') {
			return null;
		}

		$node = $document;

		foreach (explode('/', substr($ref, 2)) as $part) {
			$part = str_replace(array('~1', '~0'), array('/', '~'), $part);
			if (!is_array($node) || !array_key_exists($part, $node)) {
				return null;
			}
			$node = $node[$part];
		}

		return is_array($node) ? $node : null;
	}

	/**
	 * A readable type, including the `["string","null"]` unions the read schemas use.
	 *
	 * @param array $schema
	 * @return string
	 */
	protected static function typeOf(array $schema) {

		if (isset($schema['$ref'])) {
			return 'object';
		}

		if (!isset($schema['type'])) {
			return !empty($schema['enum']) ? 'enum' : 'any';
		}

		$type = is_array($schema['type']) ? implode(' | ', $schema['type']) : $schema['type'];

		if (!empty($schema['enum'])) {
			$type .= ' (enum)';
		}

		return $type;
	}

	/**
	 * The small subset of Markdown the descriptions actually use: paragraphs, bullets, `code`,
	 * **bold**. Deliberately not a Markdown library - there is none in the component, and a
	 * half-parser that renders the wrong thing is worse than plain text.
	 *
	 * @param string $text
	 * @return string
	 */
	public static function renderMarkdown($text) {
		return self::markdown($text);
	}

	/**
	 * @param string $text
	 * @return string
	 */
	protected static function markdown($text) {

		$blocks = preg_split('/\n\s*\n/', trim((string) $text));
		$out = '';

		foreach ($blocks as $block) {

			$block = trim($block);

			if ($block === '') {
				continue;
			}

			if (preg_match('/^[-*] /', $block)) {
				$out .= '<ul>';
				foreach (preg_split('/\n(?=[-*] )/', $block) as $line) {
					$out .= '<li>'.self::inline(preg_replace('/^[-*] /', '', trim($line))).'</li>';
				}
				$out .= '</ul>';
				continue;
			}

			if (preg_match('/^### (.*)$/', $block, $m)) {
				$out .= '<h4>'.self::inline($m[1]).'</h4>';
				continue;
			}

			$out .= '<p>'.self::inline($block).'</p>';
		}

		return $out;
	}

	/**
	 * @param string $text
	 * @return string
	 */
	protected static function markdownInline($text) {
		return self::inline(trim((string) $text));
	}

	/**
	 * @param string $text
	 * @return string
	 */
	protected static function inline($text) {

		$text = self::esc($text);
		$text = preg_replace('/`([^`]+)`/', '<code>$1</code>', $text);
		// Lazy rather than [^*]+: a bold run may hold code with a star in it - **`/cart/*`**.
		$text = preg_replace('/\*\*(.+?)\*\*/s', '<strong>$1</strong>', $text);
		$text = nl2br($text, false);

		return $text;
	}

	/**
	 * @param string $text
	 * @return string
	 */
	protected static function esc($text) {
		return htmlspecialchars((string) $text, ENT_QUOTES, 'UTF-8');
	}

	/**
	 * @param string $text
	 * @return string
	 */
	protected static function slug($text) {
		return trim(preg_replace('/[^a-z0-9]+/', '-', strtolower((string) $text)), '-');
	}

	/**
	 * The whole stylesheet, inline. Light and dark both, because a reference opened at night should
	 * not be a torch.
	 *
	 * @return string
	 */
	protected static function getStyles() {
		return <<<'CSS'
/* ---------------------------------------------------------------------------------------------
   A technical datasheet, not a brochure. The subject is constrained choice - a product whose whole
   domain is rules gating options - so the page is built like a specification sheet: hairline rules,
   tight uppercase labels, monospace for every identifier, and colour spent in exactly one place.

   THE METHOD CHIPS ARE THE COLOUR SYSTEM. GET/POST/PATCH/DELETE are the only saturated things on
   the page, because they are the only thing a reader scans for. The accent (ink blue) does links
   and the active nav state and nothing else. Neutrals carry everything between.
   --------------------------------------------------------------------------------------------- */
:root{
  --paper:#FCFCFA;          /* warm paper, not pure white */
  --surface:#F4F4F0;
  --ink:#14171B;            /* near-black, biased cool against the warm ground */
  --muted:#69707A;          /* grey with a blue lean - chosen, not inherited */
  --rule:#E4E5E1;
  --rule-strong:#CFD1CC;
  --accent:#2A4A7F;
  --code-bg:#F0F0EC;
  --get:#1F7A4C; --post:#2A4A7F; --patch:#8A5A12; --delete:#A32A31;
  --ok-bg:rgba(31,122,76,.10); --bad-bg:rgba(163,42,49,.10);
}
@media (prefers-color-scheme:dark){
  :root{
    --paper:#101317; --surface:#171B21; --ink:#E8EBEF; --muted:#99A2AD;
    --rule:#232830; --rule-strong:#333B45; --accent:#8FB3E8; --code-bg:#1B2027;
    --get:#4ECB86; --post:#7FA8E0; --patch:#D9A441; --delete:#F0716F;
    --ok-bg:rgba(78,203,134,.12); --bad-bg:rgba(240,113,111,.12);
  }
}
:root[data-theme="dark"]{
  --paper:#101317; --surface:#171B21; --ink:#E8EBEF; --muted:#99A2AD;
  --rule:#232830; --rule-strong:#333B45; --accent:#8FB3E8; --code-bg:#1B2027;
  --get:#4ECB86; --post:#7FA8E0; --patch:#D9A441; --delete:#F0716F;
  --ok-bg:rgba(78,203,134,.12); --bad-bg:rgba(240,113,111,.12);
}
:root[data-theme="light"]{
  --paper:#FCFCFA; --surface:#F4F4F0; --ink:#14171B; --muted:#69707A;
  --rule:#E4E5E1; --rule-strong:#CFD1CC; --accent:#2A4A7F; --code-bg:#F0F0EC;
  --get:#1F7A4C; --post:#2A4A7F; --patch:#8A5A12; --delete:#A32A31;
  --ok-bg:rgba(31,122,76,.10); --bad-bg:rgba(163,42,49,.10);
}

.cbx-api-reference *,.cbx-api-reference *::before,.cbx-api-reference *::after{box-sizing:border-box}
.cbx-api-reference{
  display:flex; align-items:flex-start;
  background:var(--paper); color:var(--ink);
  font:15px/1.65 -apple-system,BlinkMacSystemFont,"Segoe UI",Roboto,Helvetica,Arial,sans-serif;
  font-variant-numeric:tabular-nums;
}
.cbx-api-reference code,.cbx-api-reference .path code{
  font-family:ui-monospace,SFMono-Regular,Menlo,Consolas,"Liberation Mono",monospace;
  font-size:.86em; background:var(--code-bg); padding:.14em .4em; border-radius:3px;
}
.cbx-api-reference a{color:var(--accent);text-decoration:none}
.cbx-api-reference a:hover{text-decoration:underline}
.cbx-api-reference a:focus-visible{outline:2px solid var(--accent);outline-offset:2px;border-radius:2px}

/* ---- rail ------------------------------------------------------------------------------- */
.cbx-api-reference .sidebar{
  width:296px; flex:0 0 296px; position:sticky; top:0; max-height:100vh; overflow-y:auto;
  border-right:1px solid var(--rule); padding:26px 0 60px; background:var(--surface);
}
.cbx-api-reference .brand{
  display:block; padding:0 22px 4px; color:var(--ink);
  font-family:ui-serif,Georgia,"Times New Roman",serif; font-size:19px; font-weight:600;
  letter-spacing:-.01em;
}
.cbx-api-reference .brand+.nav-group{margin-top:18px}
.cbx-api-reference .nav-group{margin-bottom:2px}
.cbx-api-reference .nav-group-title{
  display:flex; align-items:center; justify-content:space-between; gap:8px;
  padding:9px 22px 6px; color:var(--muted); font-size:11px; font-weight:700;
  text-transform:uppercase; letter-spacing:.09em;
}
.cbx-api-reference .nav-group ul{list-style:none;margin:0 0 10px;padding:0}
.cbx-api-reference .nav-group li a{
  display:flex; align-items:baseline; gap:7px; padding:3px 22px;
  font-size:12.5px; color:var(--muted); white-space:nowrap; overflow:hidden; text-overflow:ellipsis;
}
.cbx-api-reference .nav-group li a:hover{background:var(--paper);color:var(--ink);text-decoration:none}
.cbx-api-reference .count{
  color:var(--muted); font-size:10.5px; font-weight:600; letter-spacing:0;
  border:1px solid var(--rule-strong); border-radius:2px; padding:0 5px;
}

/* ---- content ---------------------------------------------------------------------------- */
.cbx-api-reference main{flex:1;min-width:0;padding:38px 44px 140px;max-width:1010px}
.cbx-api-reference .page-head h1{
  margin:0 0 8px; font-family:ui-serif,Georgia,"Times New Roman",serif;
  font-size:33px; font-weight:600; letter-spacing:-.02em; text-wrap:balance;
}
.cbx-api-reference .ver{
  font-family:ui-monospace,SFMono-Regular,Menlo,monospace; font-size:13px; color:var(--muted);
  border:1px solid var(--rule-strong); border-radius:2px; padding:1px 7px; vertical-align:middle;
}
.cbx-api-reference .lede{font-size:17px;color:var(--muted);margin:0 0 16px;max-width:62ch;text-wrap:balance}
.cbx-api-reference .base{margin:0 0 22px;font-size:13.5px;color:var(--muted)}
.cbx-api-reference .prose p{margin:0 0 11px;max-width:68ch}
.cbx-api-reference .prose ul{margin:0 0 11px;padding-left:19px;max-width:68ch}
.cbx-api-reference .prose li{margin:4px 0}
.cbx-api-reference .prose h4{
  margin:20px 0 7px; font-size:11px; text-transform:uppercase; letter-spacing:.09em;
  color:var(--muted); font-weight:700;
}

/* ---- groups: a rule and a serif heading, no card ---------------------------------------- */
.cbx-api-reference .group{margin-top:58px;padding-top:26px;border-top:2px solid var(--rule-strong)}
.cbx-api-reference .group>h2{
  margin:0 0 10px; font-family:ui-serif,Georgia,"Times New Roman",serif;
  font-size:25px; font-weight:600; letter-spacing:-.015em;
}
.cbx-api-reference .group-intro{color:var(--muted);margin-bottom:8px;max-width:70ch}

/* ---- endpoints: hairline-ruled rows, deliberately not rounded cards --------------------- */
.cbx-api-reference .op{border-top:1px solid var(--rule);padding:22px 0 6px}
.cbx-api-reference .op h3{
  margin:0 0 7px; font-size:16.5px; font-weight:600; display:flex; align-items:center; gap:10px;
  letter-spacing:-.005em;
}
.cbx-api-reference .op h4{
  margin:18px 0 7px; font-size:11px; text-transform:uppercase; letter-spacing:.09em;
  color:var(--muted); font-weight:700;
}
.cbx-api-reference .path{margin:0 0 13px;display:flex;align-items:center;gap:10px;flex-wrap:wrap}
.cbx-api-reference .m{
  font-family:ui-monospace,SFMono-Regular,Menlo,monospace;
  font-size:10px; font-weight:700; letter-spacing:.08em; padding:3px 7px; border-radius:2px;
  color:var(--paper); flex:none;
}
.cbx-api-reference .m-get{background:var(--get)}
.cbx-api-reference .m-post{background:var(--post)}
.cbx-api-reference .m-patch{background:var(--patch)}
.cbx-api-reference .m-delete{background:var(--delete)}
.cbx-api-reference .auth{
  font-size:10.5px; text-transform:uppercase; letter-spacing:.07em; font-weight:600;
  color:var(--muted); border:1px solid var(--rule-strong); border-radius:2px; padding:1px 6px;
}
.cbx-api-reference .auth-session{border-style:dashed}
.cbx-api-reference .xref{margin:10px 0 0;font-size:13px;color:var(--muted)}

/* ---- tables ----------------------------------------------------------------------------- */
.cbx-api-reference .table-wrap{overflow-x:auto}
.cbx-api-reference table.fields{width:100%;border-collapse:collapse;font-size:13px;margin:0}
.cbx-api-reference table.fields th{
  text-align:left; font-size:10.5px; text-transform:uppercase; letter-spacing:.07em;
  color:var(--muted); font-weight:700; border-bottom:1px solid var(--rule-strong);
  padding:6px 14px 6px 0; white-space:nowrap;
}
.cbx-api-reference table.fields td{padding:7px 14px 7px 0;border-bottom:1px solid var(--rule);vertical-align:top}
.cbx-api-reference table.fields tr:last-child td{border-bottom:0}
.cbx-api-reference table.fields td:first-child{white-space:nowrap}
.cbx-api-reference table.codes td:first-child{width:70px}
.cbx-api-reference .code{
  font-family:ui-monospace,SFMono-Regular,Menlo,monospace;
  font-weight:700; font-size:12px; padding:2px 7px; border-radius:2px;
}
.cbx-api-reference .code.ok{background:var(--ok-bg);color:var(--get)}
.cbx-api-reference .code.bad{background:var(--bad-bg);color:var(--delete)}
.cbx-api-reference .req{color:var(--delete);font-weight:650;font-size:11px;text-transform:uppercase;letter-spacing:.05em}
.cbx-api-reference .ro{color:var(--muted);font-size:11px;text-transform:uppercase;letter-spacing:.05em}

/* ---- collapsible field sets ------------------------------------------------------------- */
.cbx-api-reference details.fieldset{margin:10px 0 0;border:1px solid var(--rule);border-radius:3px;background:var(--surface)}
.cbx-api-reference details.fieldset>summary{
  cursor:pointer; padding:10px 14px; font-size:11px; font-weight:700; color:var(--muted);
  text-transform:uppercase; letter-spacing:.09em; display:flex; align-items:center; gap:9px;
}
.cbx-api-reference details.fieldset>summary::-webkit-details-marker{display:none}
/* display:flex drops the native triangle: a chevron in its place says the set opens before a click. */
.cbx-api-reference details.fieldset>summary::before{
  content:""; flex:none; width:7px; height:7px; margin-right:2px;
  border-right:2px solid currentColor; border-bottom:2px solid currentColor;
  transform:rotate(-45deg); transition:transform .15s ease-in-out;
}
.cbx-api-reference details.fieldset[open]>summary::before{transform:rotate(45deg)}
.cbx-api-reference details.fieldset>summary:hover{color:var(--accent)}
.cbx-api-reference details.fieldset>summary:focus-visible{outline:2px solid var(--accent);outline-offset:-2px}
.cbx-api-reference details.fieldset[open]>summary{border-bottom:1px solid var(--rule)}
.cbx-api-reference details.fieldset .table-wrap{padding:4px 14px 10px}

/* Sample request/response blocks. Same chrome as a field table so an operation reads as one unit,
   with the code itself given the monospace treatment every identifier on the page gets. */
.cbx-api-reference details.example{margin:10px 0 0;border:1px solid var(--rule);border-radius:3px;background:var(--surface)}
.cbx-api-reference details.example>summary{
  cursor:pointer; padding:10px 14px; font-size:11px; font-weight:700; color:var(--muted);
  text-transform:uppercase; letter-spacing:.09em;
}
.cbx-api-reference details.example>summary:focus-visible{outline:2px solid var(--accent);outline-offset:-2px}
.cbx-api-reference details.example[open]>summary{border-bottom:1px solid var(--rule)}
.cbx-api-reference details.example .note{margin:10px 14px 0;font-size:12px;color:var(--muted)}
.cbx-api-reference pre.sample{
  margin:10px 14px 12px; padding:12px 14px; overflow-x:auto; background:var(--code-bg);
  border:1px solid var(--rule); border-radius:3px; max-height:420px; overflow-y:auto;
}
.cbx-api-reference pre.sample code{
  background:none; border:0; padding:0; font-size:12px; line-height:1.5; white-space:pre;
}

@media (max-width:920px){
  .cbx-api-reference{display:block}
  .cbx-api-reference .sidebar{display:none}
  .cbx-api-reference main{padding:24px 18px 90px}
}
@media (prefers-reduced-motion:reduce){
  .cbx-api-reference *{animation:none!important;transition:none!important}
}
CSS;
	}

}
