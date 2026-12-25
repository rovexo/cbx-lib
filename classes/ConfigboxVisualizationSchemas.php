<?php
defined('CB_VALID_ENTRY') or die();

/**
 * The JSON shapes of generated visualizations, in one place: the OpenAPI document (components, the `visualizationRequest`
 * webhook and POST /visualizations/{renderer}), the schema files generated/schemas/visualization/*.json and
 * GET /cbx-api/v1/schemas/visualization/{name} all read them here.
 *
 * What they describe is made by ConfigboxVisualizationRequest::toArray() and read by
 * ConfigboxVisualizationRendererEndpoint. JSON Schema draft 2020-12, as OpenAPI 3.1 uses it.
 */
class ConfigboxVisualizationSchemas {

	/**
	 * @return array[] name in the OpenAPI components => schema
	 */
	public static function getComponents() {
		return array(
			'VisualizationRequest' => self::getRequestSchema('#/components/schemas/VisualizationSelection'),
			'VisualizationSelection' => self::getSelectionSchema(),
			'VisualizationResponse' => self::getResponseSchema('#/components/schemas/VisualizationFile'),
			'VisualizationFile' => self::getFileSchema(),
		);
	}

	/**
	 * @return array[] file name (without .json) => a schema document that stands alone
	 */
	public static function getDocuments() {

		$head = function($name) {
			return array('$schema' => 'https://json-schema.org/draft/2020-12/schema', '$id' => 'https://www.cbx-configurator.com/schemas/cbx/visualization/'.$name.'.json');
		};

		return array(
			'request' => $head('request') + self::getRequestSchema('#/$defs/VisualizationSelection') + array('$defs' => array('VisualizationSelection' => self::getSelectionSchema())),
			'response' => $head('response') + self::getResponseSchema('#/$defs/VisualizationFile') + array('$defs' => array('VisualizationFile' => self::getFileSchema())),
		);
	}

	/**
	 * @param string $selectionRef
	 * @return array
	 */
	public static function getRequestSchema($selectionRef) {
		return array(
			'title' => 'Visualization request',
			'description' => 'What CBX posts to an image endpoint: one product with one set of selections. No customer, no price and no cart. New fields may be added at any time - ignore what you do not know.',
			'type' => 'object',
			'required' => array('version', 'test', 'language', 'product', 'selections', 'size', 'extra'),
			'properties' => array(
				'version' => array('type' => 'integer', 'const' => ConfigboxVisualizationRequest::VERSION, 'description' => 'Version of this shape. It goes up only when a field changes its meaning or goes away.'),
				'test' => array('type' => 'boolean', 'description' => 'True when staff press "Try it" in the back office. Answer as always; it is there for your logs and statistics.'),
				'language' => array('type' => 'string', 'description' => 'Language of the texts, as a language tag.', 'examples' => array('en-GB')),
				'product' => array(
					'type' => 'object',
					'required' => array('id', 'sku', 'title'),
					'properties' => array(
						'id' => array('type' => 'integer', 'minimum' => 1, 'description' => 'The product\'s ID in CBX.'),
						'sku' => array('type' => 'string', 'description' => 'The product\'s SKU, empty when it has none.'),
						'title' => array('type' => 'string'),
					),
				),
				'selections' => array(
					'type' => 'array',
					'items' => array('$ref' => $selectionRef),
					'description' => 'Every question with a selection, in the order of the configurator. A question without one is left out.',
				),
				'size' => array(
					'type' => 'object',
					'required' => array('width', 'height'),
					'description' => 'The size the store would like, in pixels. Another size works too: the store fits the picture into its place.',
					'properties' => array(
						'width' => array('type' => 'integer', 'minimum' => 16, 'maximum' => ConfigboxVisualizationResult::MAX_PIXELS),
						'height' => array('type' => 'integer', 'minimum' => 16, 'maximum' => ConfigboxVisualizationResult::MAX_PIXELS),
					),
				),
				'extra' => array('type' => 'object', 'additionalProperties' => true, 'description' => 'What the store\'s own code added (event `onConfigboxVisualizationRequest`). Empty in a standard store.'),
			),
			'examples' => array(self::getExampleRequest()),
		);
	}

	/**
	 * @return array
	 */
	public static function getSelectionSchema() {
		return array(
			'title' => 'Visualization selection',
			'description' => 'One question and what is chosen or entered.',
			'type' => 'object',
			'required' => array('questionId', 'internalName', 'type', 'title', 'selection', 'answerId', 'sku', 'text'),
			'properties' => array(
				'questionId' => array('type' => 'integer', 'description' => 'The question\'s ID in CBX.'),
				'internalName' => array('type' => 'string', 'description' => 'The question\'s internal name, empty when it has none. The best thing to go by: it is the same in every language and survives a product copy.'),
				'type' => array('type' => 'string', 'description' => 'The question type.', 'examples' => array('radiobuttons', 'dropdown', 'textbox', 'slider', 'upload')),
				'title' => array('type' => 'string', 'description' => 'The question\'s title in `language`.'),
				'selection' => array('type' => 'string', 'description' => 'The chosen answer\'s ID, or what was entered. For an upload a JSON text about the file.'),
				'answerId' => array('type' => array('integer', 'null'), 'description' => 'The chosen answer\'s ID, null for an entered value.'),
				'sku' => array('type' => 'string', 'description' => 'The chosen answer\'s SKU, empty when it has none.'),
				'text' => array('type' => 'string', 'description' => 'What a person reads: the answer\'s title, or the entered value with its unit. In `language`.'),
			),
		);
	}

	/**
	 * @param string $fileRef
	 * @return array
	 */
	public static function getResponseSchema($fileRef) {
		$file = function($description) use ($fileRef) {
			return array('description' => $description, 'oneOf' => array(array('$ref' => $fileRef), array('type' => 'null')));
		};
		return array(
			'title' => 'Visualization response',
			'description' => 'The picture, the 3D model, or both. At least one of them; both null means the same as status 204: there is no picture of this configuration.',
			'type' => 'object',
			'properties' => array(
				'image' => $file('PNG, JPEG or WebP, at most '.(ConfigboxVisualizationResult::MAX_IMAGE_BYTES / 1048576).' MB and '.ConfigboxVisualizationResult::MAX_PIXELS.' pixels a side. Shown everywhere.'),
				'model' => $file('A GLB file (binary glTF 2.0) with everything embedded and no mesh or texture compression (Draco, meshopt, KTX2), at most '.(ConfigboxVisualizationResult::MAX_MODEL_BYTES / 1048576).' MB. Customers turn it around in the configurator; send `image` as well for the places that show no 3D.'),
			),
			'examples' => array(
				array('image' => array('url' => 'https://images.example.com/out/8f3a.png'), 'model' => null),
				array('image' => array('mimeType' => 'image/png', 'data' => 'iVBORw0KGgo...')),
			),
		);
	}

	/**
	 * @return array
	 */
	public static function getFileSchema() {
		return array(
			'title' => 'Visualization file',
			'description' => 'A file, either in the answer (`data`) or to be fetched (`url`).',
			'type' => 'object',
			'anyOf' => array(array('required' => array('data')), array('required' => array('url'))),
			'properties' => array(
				'data' => array('type' => 'string', 'contentEncoding' => 'base64', 'description' => 'The file in base64.'),
				'url' => array('type' => 'string', 'description' => 'Where CBX fetches the file, once and right away, without any login. An address of the public internet, or any address on the endpoint\'s own host; there a path beginning with "/" is enough.'),
				'mimeType' => array('type' => 'string', 'description' => 'Optional. CBX looks at the file itself.'),
			),
		);
	}

	/**
	 * @return array
	 */
	public static function getExampleRequest() {
		return array(
			'version' => ConfigboxVisualizationRequest::VERSION,
			'test' => false,
			'language' => 'en-GB',
			'product' => array('id' => 12, 'sku' => 'SHELF', 'title' => 'Shelf'),
			'selections' => array(
				array('questionId' => 81, 'internalName' => 'width', 'type' => 'textbox', 'title' => 'Width', 'selection' => '1200', 'answerId' => null, 'sku' => '', 'text' => '1200 mm'),
				array('questionId' => 82, 'internalName' => 'colour', 'type' => 'radiobuttons', 'title' => 'Colour', 'selection' => '417', 'answerId' => 417, 'sku' => 'OAK', 'text' => 'Oak'),
			),
			'size' => array('width' => ConfigboxVisualizationRequest::WIDTH, 'height' => ConfigboxVisualizationRequest::HEIGHT),
			'extra' => new stdClass(),
		);
	}

}
