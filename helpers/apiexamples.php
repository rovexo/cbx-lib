<?php
defined('CB_VALID_ENTRY') or die();

/**
 * Turns a schema from the OpenAPI document into an example value.
 *
 * WHY THIS IS ITS OWN CLASS. Three artifacts need the same example: the Postman collection (as a
 * request body and as saved response examples), the HTML reference (as the sample block under each
 * operation) and, indirectly, anything else generated from the document later. Materialising a
 * schema is the kind of small logic that gets copied rather than shared, and two copies drift - one
 * gains the `<none|composite|shapediver>` treatment for closed sets and the other keeps saying
 * `<string>`. One class, one answer, and an example in the HTML cannot disagree with the one in
 * Postman.
 *
 * THE `<type>` CONVENTION. An optional field is rendered as `<string>`, `<integer>` and so on - the
 * spelling Postman's own generated collections use, and unambiguous in a way an invented value is
 * not: nobody mistakes `<integer>` for a default. A closed set is spelled out in full,
 * `<none|composite|shapediver>`, because there the placeholder documents more than any single value
 * would.
 *
 * REQUIRED FIELDS ARE DIFFERENT. They get a value that would actually be accepted, so a request body
 * is runnable after deleting the optional lines rather than needing every line rewritten.
 *
 * @see ConfigboxPostmanHelper  request bodies and saved response examples
 * @see ConfigboxApiHtmlHelper  the sample blocks in the reference
 * @see ConfigboxOpenApiHelper  the document these schemas come from
 */
class ConfigboxApiExampleHelper {

	/**
	 * The runaway guard, not a real limit - it also ends a self-referencing schema (a rule item's
	 * `conditions` hold rule items). The runtime shapes nest deepest: envelope, pages, questions,
	 * answers, price.
	 */
	const MAX_DEPTH = 10;

	/**
	 * A request body carrying every writable field.
	 *
	 * Required fields first and filled in, optional fields after as placeholders, read-only fields
	 * left out entirely - sending one of those is an error rather than a choice.
	 *
	 * @param array|null $schema A resolved write schema
	 * @return array|stdClass
	 */
	public static function forWriteSchema($schema) {

		if (!is_array($schema) || empty($schema['properties'])) {
			return new stdClass();
		}

		$required = isset($schema['required']) ? (array) $schema['required'] : array();
		$readOnly = isset($schema['x-configbox']['readOnly']) ? (array) $schema['x-configbox']['readOnly'] : array();

		$example = array();

		foreach ($required as $name) {
			if (isset($schema['properties'][$name]) && !in_array($name, $readOnly, true)) {
				$example[$name] = self::concrete($schema['properties'][$name]);
			}
		}

		foreach ($schema['properties'] as $name => $property) {
			if (array_key_exists($name, $example) || in_array($name, $readOnly, true)) {
				continue;
			}
			$example[$name] = self::placeholder($property);
		}

		return count($example) ? $example : new stdClass();
	}

	/**
	 * Materialises any schema, following local refs.
	 *
	 * A schema that states its own `examples` wins outright - that is how `Problem` contributes a
	 * real validation failure instead of a shape full of placeholders.
	 *
	 * @param array|null $schema
	 * @param array      $document
	 * @param int        $depth
	 * @return mixed
	 */
	public static function forSchema($schema, array $document, $depth = 0) {

		$schema = self::resolveSchema($schema, $document);

		if (!is_array($schema) || $depth > self::MAX_DEPTH) {
			return new stdClass();
		}

		$known = self::declaredExample($schema);

		if ($known !== null) {
			return $known;
		}

		// One of several shapes: the first stands for them all (an answer that was accepted, a line).
		foreach (array('oneOf', 'anyOf') as $keyword) {
			if (!empty($schema[$keyword]) && is_array($schema[$keyword])) {
				foreach ($schema[$keyword] as $alternative) {
					$resolved = self::resolveSchema($alternative, $document);
					if (is_array($resolved) && self::schemaType($resolved) !== 'null') {
						return self::forSchema($alternative, $document, $depth + 1);
					}
				}
			}
		}

		$type = self::schemaType($schema);

		if ($type === 'object' || isset($schema['properties'])) {

			if (empty($schema['properties'])) {
				return new stdClass();
			}

			$out = array();

			foreach ($schema['properties'] as $name => $property) {
				$out[$name] = self::forSchema($property, $document, $depth + 1);
			}

			return $out;
		}

		if ($type === 'array') {
			return array(self::forSchema(isset($schema['items']) ? $schema['items'] : array(), $document, $depth + 1));
		}

		return self::placeholder($schema);
	}

	/**
	 * A value that would actually be accepted.
	 *
	 * @param array $property
	 * @return mixed
	 */
	public static function concrete(array $property) {

		$known = self::declaredExample($property);

		if ($known !== null) {
			return $known;
		}

		if (!empty($property['enum'])) {
			return reset($property['enum']);
		}

		if (isset($property['default']) && $property['default'] !== '') {
			return $property['default'];
		}

		switch (self::schemaType($property)) {
			case 'integer': return 1;
			case 'number':  return 0;
			case 'boolean': return true;
			case 'array':   return array();
			case 'object':  return new stdClass();
			default:        return 'CHANGE ME';
		}
	}

	/**
	 * A typed placeholder.
	 *
	 * @param array $property
	 * @return mixed
	 */
	public static function placeholder(array $property) {

		if (!empty($property['enum'])) {
			return '<'.implode('|', array_map('strval', $property['enum'])).'>';
		}

		switch (self::schemaType($property)) {
			case 'integer': return '<integer>';
			case 'number':  return '<number>';
			case 'boolean': return '<boolean>';
			case 'array':   return array('<item>');
			case 'object':  return new stdClass();
			default:        return '<string>';
		}
	}

	/**
	 * The example a schema states about itself.
	 *
	 * Both spellings are honoured: `examples` is the JSON Schema 2020-12 keyword (an array), `example`
	 * the older OpenAPI 3.0 member several tools still write.
	 *
	 * @param array $schema
	 * @return mixed|null null when the schema offers neither
	 */
	public static function declaredExample(array $schema) {

		if (isset($schema['examples']) && is_array($schema['examples']) && count($schema['examples'])) {
			return reset($schema['examples']);
		}

		if (array_key_exists('example', $schema)) {
			return $schema['example'];
		}

		return null;
	}

	/**
	 * A schema's type as one string, collapsing the nullable `["string","null"]` form.
	 *
	 * @param array $schema
	 * @return string
	 */
	public static function schemaType(array $schema) {

		$type = isset($schema['type']) ? $schema['type'] : 'string';

		if (is_array($type)) {
			$first = count($type) ? reset($type) : 'string';
			// ["null","integer"] is a nullable integer; the interesting half is the other one.
			$type = ($first === 'null' && isset($type[1])) ? $type[1] : $first;
		}

		return (string) $type;
	}

	/**
	 * Follows a local `$ref` into components/schemas, once.
	 *
	 * The document has no remote refs by design (the description spec asserts it), so there is no
	 * fetching here.
	 *
	 * @param array|null $schema
	 * @param array      $document
	 * @return array|null
	 */
	public static function resolveSchema($schema, array $document) {

		if (!is_array($schema)) {
			return null;
		}

		if (isset($schema['$ref']) && strpos($schema['$ref'], '#/components/schemas/') === 0) {
			$name = substr($schema['$ref'], strrpos($schema['$ref'], '/') + 1);
			return isset($document['components']['schemas'][$name])
				? $document['components']['schemas'][$name] : null;
		}

		return $schema;
	}

}
