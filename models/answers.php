<?php
defined('CB_VALID_ENTRY') or die();

/**
 * @method ConfigboxRecordAnswer|null getRecord($id, $languageTag = '')
 * @method ConfigboxRecordAnswer[]|int getRecords($filters = array(), $pagination = array(), $sortSpecs = array(), $languageTag = '', $countOnly = false)
 * @method ConfigboxWriteAnswer getDataFromRequest()
 */
class ConfigboxModelAnswers extends KenedoModel {

	/**
	 * @return string
	 */
	function getEntityName() {
		return 'answer';
	}

	/**
	 * @return string Table used for storage
	 */
	function getTableName() {
		return '#__configbox_answers';
	}

	/**
	 * @return string Name of the table's primary key
	 */
	function getTableKey() {
		return 'id';
	}

	/**
	 * The answers model absorbed three former models in ConfigBox 4:
	 *   - adminxrefelementoptions  (the old per-question answer / "xref")
	 *   - adminoptions             (the old shared "global option")
	 *   - adminoptionassignments   (the old xref+option assignment editor)
	 *
	 * So existing sites keep their model_property_customization files working without moving code,
	 * we also load those legacy files' customization functions and merge them here. See
	 * KenedoModel::getCustomPropertyDefinitions() and normaliseLegacyCustomPropertyDefinitions().
	 *
	 * parent:: adds adminanswers.php - what this model was called between the collapse and the removal of
	 * the admin prefix, and the name the migration guide told sites to move their option file to for a
	 * while. It comes first: a site that has it moved its definitions there on purpose. Being this model's
	 * own former name it is not normalised; the three below are.
	 *
	 * Migration guidance for site owners: docs/customization/migration-to-cb4/.
	 *
	 * @return string[]
	 */
	function getLegacyCustomizationAliases() {
		return array_merge(parent::getLegacyCustomizationAliases(), array(
			'adminxrefelementoptions',
			'adminoptions',
			'adminoptionassignments',
		));
	}

	/**
	 * Refuses to insert an answer that belongs to no question.
	 *
	 * This is the guard for the most dangerous failure mode of the option/answer collapse. Pre-CB4
	 * code created an answer in two steps - insert the "option", then insert the "xref" that links it
	 * to the question:
	 *
	 *   $opt = KenedoModel::getModel('ConfigboxModelAdminoptions')->initData();          // 1
	 *   $x   = KenedoModel::getModel('ConfigboxModelAdminxrefelementoptions')->initData(); // 2
	 *   $x->option_id = $opt->id;
	 *
	 * Both model names are now shimmed to THIS model, so that idiom still runs without error - but it
	 * writes TWO answer rows: an orphan with no question_id, plus a real one whose option_id points at
	 * the orphan. Silent, and it accumulates garbage on every create. The shims make the corruption
	 * invisible; without this guard, deleting the shims would have been the safer option.
	 *
	 * question_id is nullable in the schema (it carries no FK), so the database will not catch this.
	 * An update is left alone - only inserts are checked, so re-saving any pre-existing orphaned row
	 * to repair it stays possible.
	 *
	 * @param object $data
	 * @return bool
	 */
	function store($data) {

		if ($this->isInsert($data) && empty($data->question_id)) {

			$id = KLog::log(
				'Refused to insert an answer with no question_id. This is almost always pre-CB4 code creating an '
				.'option and an xref in two steps: both ConfigboxModelAdminoptions and '
				.'ConfigboxModelAdminxrefelementoptions are now shims for ConfigboxModelAnswers, so the '
				.'two-step idiom writes an orphan row plus a real one. Create the answer in ONE step with '
				.'question_id set. See docs/migration-to-cb4/answers-collapse-deep-dive.md. Data was '
				.var_export($data, true),
				'error'
			);

			throw $this->refuse('question_id', KText::_('An answer cannot be created without a question. See identifier "'.$id.'" in the ConfigBox error log.'));

		}

		// price_calculated and price_recurring_calculated each name the set of price fields that applies
		// (see getPropertyDefinitions). The form always sends them; a caller that does not gets the value
		// its calculation implies, so a calculation it set runs: data without the key at all (a transfer
		// package written before 3.8.27/3.8.28, code that still writes an answer the old way), or an insert
		// with the key at its default (the entity API's create seeds every field first). An update that
		// sends the switch is the admin's word - the form posts the inert value of a calculation field it
		// hides, and that must not flip it back.
		$switches = array('price_calculated' => 'calcmodel', 'price_recurring_calculated' => 'calcmodel_recurring');

		foreach ($switches as $switch => $calculationKey) {
			$switchUnsaid = (!isset($data->{$switch}) || ($this->isInsert($data) && empty($data->{$switch})));
			if ($switchUnsaid && !empty($data->{$calculationKey})) {
				$data->{$switch} = 1;
			}
		}

		return parent::store($data);

	}

	/**
	 * Fixes up property definitions from a legacy (pre-collapse) customization file so they attach
	 * to the single answers record.
	 *
	 * The load-bearing change is external storage: fields formerly stored against the option
	 * (foreignTableKey 'option_id') or the assignment now hang off the answer, whose key is the
	 * answer id. We repoint the base key to 'answer_id'. NOTE: this fixes the *code* mapping; the
	 * external table itself (e.g. #__configbox_external_option_appends) still needs an `answer_id`
	 * column and its rows re-keyed on the deployment - see the migration playbook. Definitions that
	 * cannot be salvaged (e.g. a re-export of the removed `option_id` join) are dropped with a log
	 * line rather than fataling the form.
	 *
	 * @param array[] $defs
	 * @param string  $legacyBase
	 * @return array[]
	 */
	function normaliseLegacyCustomPropertyDefinitions($defs, $legacyBase) {

		foreach ($defs as $key => $def) {

			// The removed 'option_id' join (Reused Answer) has no equivalent on the 1:n answer.
			if ($key === 'option_id') {
				KLog::log('Dropping legacy customization property "option_id" from "'.$legacyBase.'" - the option/answer join was removed in ConfigBox 4. See docs/customization/migration-to-cb4/.', 'error');
				unset($defs[$key]);
				continue;
			}

			// Re-point externally-stored fields from the old option/assignment key to the answer id.
			if (!empty($def['storeExternally']) && isset($def['foreignTableKey']) && $def['foreignTableKey'] === 'option_id') {
				$def['foreignTableKey'] = 'answer_id';
				$defs[$key] = $def;
			}

		}

		return $defs;

	}

	function getPropertyDefinitions() {

		$propDefs = array();

		$propDefs['id'] = array(
			'name'=>'id',
			'type'=>'id',
			'default'=>0,
			'positionList'=>10,
			'canSortBy'=>true,
			'label'=>KText::_('ID'),
			'positionForm'=>10000,
		);

		$propDefs['question_id'] = array(
			'name'=>'question_id', 'nullable' => false,
			'label'=>KText::_('Question'),
			'type'=>'join',

			'propNameKey'=>'id',
			'propNameDisplay'=>'title',
			'defaultlabel'=>KText::_('Select Question'),

			'modelClass'=>'ConfigboxModelQuestions',
			'modelMethod'=>'getFilterSelectData',

			'required'=>1,

			'joinAdditionalProps'=>array(
				array('propertyName'=>'question_type', 				'selectAliasOverride'=>'question_type'),
				array('propertyName'=>'is_shapediver_control', 		'selectAliasOverride'=>'is_shapediver_control'),
				array('propertyName'=>'shapediver_parameter_id', 	'selectAliasOverride'=>'shapediver_parameter_id'),
			),

			'parent'=>1,
			'canSortBy'=>true,
			'addDropdownFilter'=>true,
			'invisible'=>true,
			'positionForm'=>20000,
			'apiTitle'=>'Question',
			'apiDescription'=>'The question this answer belongs to. An answer cannot be moved between questions - create it under the target question instead.',
		);

		$propDefs['title'] = array(
			'name'=>'title',
			'label'=>KText::_('Title'),
			'type'=>'translatable',
			'langType'=>5,
			'required'=>1,
			'positionList'=>20,
			'makeEditLink'=>true,
			'component'=>'com_configbox',
			'controller'=>'adminanswers',
			'canSortBy'=>true,
			'addSearchBox'=>true,
			'listCellWidth'=>'150px',
			'positionForm'=>30000,
			'apiTitle'=>'Title',
			'apiDescription'=>'The answer as the customer reads it, in the input and in summaries.',
		);

		$propDefs['sku'] = array(
			'name'=>'sku', 'dataType' => 'varchar(60)',
			'label'=>KText::_('FIELD_LABEL_COMPONENT_SKU'),
			'tooltip'=>KText::_('TOOLTIP_COMPONENT_SKU'),
			'type'=>'string',
			'maxLength'=>'50',
			'required'=>0,
			'positionList'=>30,
			'canSortBy'=>true,
			'addSearchBox'=>true,
			'addDropdownFilter'=>true,
			'listCellWidth'=>'150px',
			'positionForm'=>35000,
			'apiTitle'=>'SKU',
			'apiDescription'=>'Stock keeping unit for the component this answer represents. Carried onto order lines, so it is what an ERP or fulfilment integration matches on.',
		);

		$propDefs['default'] = array(
			'name'=>'default',
			'label'=>KText::_('FIELD_LABEL_ANSWER_DEFAULT'),
			'labelList'=>KText::_('LISTING_LABEL_ANSWER_DEFAULT'),
			'tooltip'=>KText::_('TOOLTIP_ANSWER_DEFAULT'),
			'type'=>'boolean',
			'positionList'=>77,
			'positionForm'=>40000,
			'apiTitle'=>'Default answer',
			'apiDescription'=>'Whether the engine picks this answer automatically - on start when the question prefills, and whenever a rule\'s `behavior_on_activation` or `behavior_on_inconsistency` asks for the default. At most one answer per question should carry it.',
		);


		$propDefs['internal_name'] = array(
			'name'=>'internal_name', 'default' => '', 'nullable' => false,
			'label'=>KText::_('FIELD_LABEL_COMPONENT_INTERNAL_NAME'),
			'type'=>'string',
			'required'=>0,
			'canSortBy'=>true,
			'invisible'=>true,
			'listCellWidth'=>'150px',
			'positionForm'=>41000,
			'apiTitle'=>'Internal name',
			'apiDescription'=>'Stable identifier for this answer, used in calculation formulas and rule conditions instead of the numeric id. Not shown to customers.',
		);

		if (CbSettings::getInstance()->get('use_internal_answer_names')) {
			$propDefs['internal_name']['invisible'] = false;
			$propDefs['internal_name']['positionList'] = $propDefs['title']['positionList'];
			$propDefs['internal_name']['makeEditLink'] = true;
			$propDefs['internal_name']['component'] = $propDefs['title']['component'];
			$propDefs['internal_name']['controller'] = $propDefs['title']['controller'];
			unset($propDefs['title']['makeEditLink']);
			$propDefs['title']['positionList'] = 0;
		}


		$propDefs['published'] = array(
			'name'=>'published', 'dataType' => 'int unsigned',
			'label'=>KText::_('Enable this answer?'),
			'labelList'=>KText::_('Active'),
			'type'=>'published',
			'default'=>1,
			'positionList'=>80,
			'tooltip'=>KText::_('You can disable this answer temporarily.'),
			'listCellWidth'=>'60px',
			'positionForm'=>45000,
		);

		$propDefs['option_picker_image'] = array(
			'name'=>'option_picker_image', 'nullable' => true,
			'label'=>KText::_('Picker Image'),
			'type'=>'image',
			'appendSerial'=>1,
			'allowedExtensions'=>array('jpg','jpeg','gif','tif','bmp','png'),
			'allowedMimeTypes'=>array('image/pjpeg','image/jpg','image/jpeg','image/gif','image/tif','image/bmp','image/png'),
			'maxFileSizeKb'=>'2000',
			'dirBase'=>KenedoPlatform::p()->getDirDataStore().'/public/answer_picker_images',
			'urlBase'=>KenedoPlatform::p()->getUrlDataStore().'/public/answer_picker_images',
			'required'=>0,
			'tooltip'=>KText::_('Upload an image here and it will be shown instead of the radio button/checkbox. No effect on drop-down fields.'),
			'options'=>'FILENAME_TO_RECORD_ID',
			'positionForm'=>45500,
			'appliesWhen'=>array(
				'question_type' => 'images',
			),

		);

		$propDefs['component_pricing_start'] = array(
			'name'=>'component_pricing_start',
			'type'=>'groupstart',
			'title'=>KText::_('GROUP_TITLE_COMPONENT_PRICING'),
			'toggle'=>true,
			'defaultState'=>'closed',
			'positionForm'=>46000,
		);

		// A switch says which set of price fields applies: the static amount, or the calculation. The form
		// shows only that set (the appliesWhen below), the pricing cache reads only that set
		// (ConfigboxCacheHelper::writePricingCache), and the form blanks a field it hides, so switching
		// leaves no stale value behind. The recurring price has a switch of its own in its group; was_price
		// stands outside both: a struck-through reference price is display only.
		//
		// The static side reads '!1' rather than '0': applies() takes an empty value as null, which no
		// should-value but a negation can match.
		$propDefs['price_calculated'] = array(
			'name'=>'price_calculated', 'dataType' => 'tinyint(1) unsigned', 'nullable' => false,
			'label'=>KText::_('FIELD_LABEL_ANSWER_PRICE_CALCULATED'),
			'tooltip'=>KText::_('TOOLTIP_ANSWER_PRICE_CALCULATED'),
			'type'=>'boolean',
			'default'=>0,
			'positionForm'=>46100,
			'apiTitle'=>'Price is calculated',
			'apiDescription'=>'Which set of one-off price fields applies. 0 (the default) prices the answer with the static `price` and its group overrides. 1 prices it with the `calcmodel` calculation and its calculation overrides, and the static amount is ignored. Set it to 1 whenever you set `calcmodel` on an existing answer - a calculation on an answer priced statically is stored but never runs. On a create it is inferred from the calculation sent. The recurring price has its own switch, `price_recurring_calculated`.',
		);

		$propDefs['price'] = array (
			'name'=>'price',
			'label'=>KText::_('Price'),
			'type'=>'number', 'numberType' => 'money',
			'default'=>0,
			'unit'=>ConfigboxCurrencyHelper::getBaseCurrency()->symbol,
			'positionList'=>40,
			'canSortBy'=>true,
			'listCellWidth'=>'50px',
			'positionForm'=>46200,
			'appliesWhen'=>array(
				'price_calculated'=>'!1',
			),
			'apiTitle'=>'Price',
			'apiDescription'=>'Amount added to the configuration when this answer is selected, in the store\'s base currency and net of tax. Applies while `price_calculated` is 0; a calculated answer ignores it.',
		);

		// Declared, not branched: 'platforms' names where these exist, and the runtime filter in KenedoModel::getProperties() enforces it. Not on magento2.
		$propDefs['price_overrides'] = array(
			'name' => 'price_overrides',
			'platforms' => array('joomla', 'standalone', 'wordpress'),
			'label' => KText::_('Price Overrides'),
			'apiDescription'=>'Per customer group: a fixed price this answer has in that group instead of `price`. A group without an entry pays `price`.',
			'type' => 'groupPrice',
			'overridePropertyName' => 'price',
			'unit' => ConfigboxCurrencyHelper::getBaseCurrency()->symbol,
			'positionForm' => 46300,
			'appliesWhen'=>array(
				'price_calculated'=>'!1',
			),
		);

		$propDefs['calcmodel'] = array(
			'name'=>'calcmodel',
			'labelList'=>KText::_('Calculation'),
			'label'=>KText::_('Price Calculation'),
			'tooltip'=>KText::_('TOOLTIP_ANSWER_CALCMODEL'),
			'type'=>'calculation',
			'showLinks'=>true,

			'propNameKey'=>'id',
			'propNameDisplay'=>'name',
			'defaultlabel'=>KText::_('No Calculation'),

			'modelClass'=>'ConfigboxModelCalculations',
			'modelMethod'=>'getRecords',

			'positionList'=>75,
			'positionForm'=>46400,
			'appliesWhen'=>array(
				'price_calculated'=>'1',
			),
			'apiTitle'=>'Price calculation',
			'apiDescription'=>'Calculation producing this answer\'s price. Applies while `price_calculated` is 1 and takes the place of `price` entirely.',
		);

		// Declared, not branched: 'platforms' names where these exist, and the runtime filter in KenedoModel::getProperties() enforces it. Not on magento2.
		$propDefs['price_calculation_overrides'] = array(
			'name' => 'price_calculation_overrides',
			'platforms' => array('joomla', 'standalone', 'wordpress'),
			'label' => KText::_('Price Calculation Overrides'),
			'apiDescription'=>'Per customer group: a calculation that gives this answer\'s price in that group instead of `calcmodel`.',
			'type' => 'calculationOverride',
			'overridePropertyName' => 'calcmodel',
			'positionForm' => 46500,
			'appliesWhen'=>array(
				'price_calculated'=>'1',
			),
		);

		$propDefs['was_price'] = array (
			'name'=>'was_price',
			'label'=>KText::_('Was Price'),
			'tooltip'=>KText::_('The Was Price is the striked-through price when you set a price reduction. It is NOT the effective price.'),
			'type'=>'number', 'numberType' => 'money',
			'default'=>0,
			'unit'=>ConfigboxCurrencyHelper::getBaseCurrency()->symbol,
			'positionForm'=>46600,
			'apiTitle'=>'Reference price',
			'apiDescription'=>'Struck-through price shown beside the answer\'s price to indicate a reduction, whether that price is static or calculated. Display only - it never enters a total. Leave at 0 for no reduction.',
		);

		$propDefs['component_pricing_end'] = array(
			'name'=>'component_pricing_end',
			'type'=>'groupend',
			'positionForm'=>47000,
		);

		// Recurring (subscription) pricing, only for a product that uses it, with a static-or-calculated
		// switch of its own - a one-off surcharge priced by a calculation can go with a flat monthly amount,
		// and the other way round. The join-path key is how appliesWhen reads a field of a joined record; a
		// NEW answer has no joined product yet, so the group appears once the answer is saved - as its
		// calculation fields did before they had a group.
		$productUsesRecurringPricing = 'joinedby_question_id_to_questions_joinedby_page_id_to_pages_joinedby_product_id_to_products_use_recurring_pricing';

		$propDefs['recurring_pricing_start'] = array(
			'name'=>'recurring_pricing_start',
			'type'=>'groupstart',
			'title'=>KText::_('GROUP_TITLE_RECURRING_PRICING'),
			'toggle'=>true,
			'defaultState'=>'closed',
			'positionForm'=>47010,
			'appliesWhen'=>array(
				$productUsesRecurringPricing=>'1',
			),
		);

		$propDefs['price_recurring_calculated'] = array(
			'name'=>'price_recurring_calculated', 'dataType' => 'tinyint(1) unsigned', 'nullable' => false,
			'label'=>KText::_('FIELD_LABEL_ANSWER_PRICE_RECURRING_CALCULATED'),
			'tooltip'=>KText::_('TOOLTIP_ANSWER_PRICE_RECURRING_CALCULATED'),
			'type'=>'boolean',
			'default'=>0,
			'positionForm'=>47015,
			'appliesWhen'=>array(
				$productUsesRecurringPricing=>'1',
			),
			'apiTitle'=>'Recurring price is calculated',
			'apiDescription'=>'Which set of recurring price fields applies, independently of `price_calculated`. 0 (the default) prices the answer\'s recurring share with the static `price_recurring` and its group overrides. 1 prices it with the `calcmodel_recurring` calculation and its calculation overrides, and the static amount is ignored. Set it to 1 whenever you set `calcmodel_recurring` on an existing answer. On a create it is inferred from the calculation sent. Only meaningful when the product uses recurring pricing.',
		);

		$propDefs['price_recurring'] = array (
			'name'=>'price_recurring',
			'label'=>KText::_('Price Recurring'),
			'type'=>'number', 'numberType' => 'money',
			'default'=>0,
			'unit'=>ConfigboxCurrencyHelper::getBaseCurrency()->symbol,
			'positionForm'=>47020,
			'appliesWhen'=>array(
				$productUsesRecurringPricing=>'1',
				'price_recurring_calculated'=>'!1',
			),
			'apiTitle'=>'Recurring price',
			'apiDescription'=>'Amount added to the recurring (subscription) total when this answer is selected. Only used when the product has recurring pricing enabled, and only while `price_recurring_calculated` is 0.',
		);

		// Declared, not branched: 'platforms' names where these exist, and the runtime filter in KenedoModel::getProperties() enforces it. Not on magento2.
		$propDefs['price_recurring_overrides'] = array(
			'name' => 'price_recurring_overrides',
			'platforms' => array('joomla', 'standalone', 'wordpress'),
			'label' => KText::_('Price Recurring Overrides'),
			'apiDescription'=>'Per customer group: a fixed recurring price this answer has in that group instead of `price_recurring`.',
			'type' => 'groupPrice',
			'overridePropertyName' => 'price_recurring',
			'unit' => ConfigboxCurrencyHelper::getBaseCurrency()->symbol,
			'positionForm' => 47030,
			'appliesWhen'=>array(
				$productUsesRecurringPricing=>'1',
				'price_recurring_calculated'=>'!1',
			),
		);

		$propDefs['calcmodel_recurring'] = array(
			'name'=>'calcmodel_recurring',
			'label'=>KText::_('Recurring Price Calculation'),
			'tooltip'=>KText::_('TOOLTIP_ANSWER_CALCMODEL_RECURRING'),

			'type'=>'calculation',
			'showLinks'=>true,

			'propNameKey'=>'id',
			'propNameDisplay'=>'name',
			'defaultlabel'=>KText::_('No Calculation'),

			'modelClass'=>'ConfigboxModelCalculations',
			'modelMethod'=>'getRecords',

			'positionForm'=>47040,
			'appliesWhen'=>array(
				$productUsesRecurringPricing=>'1',
				'price_recurring_calculated'=>'1',
			),
			'apiTitle'=>'Recurring price calculation',
			'apiDescription'=>'Calculation producing this answer\'s recurring price. Applies while `price_recurring_calculated` is 1 and the product uses recurring pricing; takes the place of `price_recurring`.',
		);

		// Declared, not branched: 'platforms' names where these exist, and the runtime filter in KenedoModel::getProperties() enforces it. Not on magento2.
		$propDefs['price_recurring_calculation_overrides'] = array(
			'name' => 'price_recurring_calculation_overrides',
			'platforms' => array('joomla', 'standalone', 'wordpress'),
			'label' => KText::_('Recurring Price Calculation Overrides'),
			'apiDescription'=>'Per customer group: a calculation that gives this answer\'s recurring price in that group instead of `calcmodel_recurring`.',
			'type' => 'calculationOverride',
			'overridePropertyName' => 'calcmodel_recurring',
			'positionForm' => 47050,
			'appliesWhen'=>array(
				$productUsesRecurringPricing=>'1',
				'price_recurring_calculated'=>'1',
			),
		);

		$propDefs['was_price_recurring'] = array (
			'name'=>'was_price_recurring',
			'label'=>KText::_('Was Price Recurring'),
			'tooltip'=>KText::_('The Was Price is the striked-through price when you set a price reduction. It is NOT the effective price.'),
			'type'=>'number', 'numberType' => 'money',
			'unit'=>ConfigboxCurrencyHelper::getBaseCurrency()->symbol,
			'positionForm'=>47060,
			'appliesWhen'=>array(
				$productUsesRecurringPricing=>'1',
			),
			'apiTitle'=>'Recurring reference price',
			'apiDescription'=>'Struck-through price shown beside the answer\'s recurring price. Display only; never enters a total.',
		);

		$propDefs['recurring_pricing_end'] = array(
			'name'=>'recurring_pricing_end',
			'type'=>'groupend',
			'positionForm'=>47070,
		);

		// Weight has no switch: a calculation, when set, takes the place of the static amount.
		$propDefs['weight_start'] = array(
			'name'=>'weight_start',
			'type'=>'groupstart',
			'title'=>KText::_('Weight'),
			'toggle'=>true,
			'defaultState'=>'closed',
			'positionForm'=>47075,
		);

		$propDefs['weight'] = array (
			'name'=>'weight',
			'label'=>KText::_('Weight'),
			'type'=>'number',
			'default'=>0,
			'unit'=>CbSettings::getInstance()->get('weightunits'),
			'positionForm'=>47080,
			'apiTitle'=>'Weight',
			'apiDescription'=>'Weight this answer contributes to the configuration, in the store\'s weight unit, used for shipping. Overridden by `calcmodel_weight` when one is set.',
		);

		$propDefs['calcmodel_weight'] = array(
			'name'=>'calcmodel_weight',
			'label'=>KText::_('Weight Calculation'),
			'tooltip'=>KText::_('If you set a calculation, the weight will come from the calculation.'),

			'type'=>'calculation',
			'showLinks'=>true,

			'propNameKey'=>'id',
			'propNameDisplay'=>'name',
			'defaultlabel'=>KText::_('No Calculation'),

			'modelClass'=>'ConfigboxModelCalculations',
			'modelMethod'=>'getRecords',

			'positionForm'=>47085,
			'apiTitle'=>'Weight calculation',
			'apiDescription'=>'Calculation producing this answer\'s weight. Overrides `weight` when set.',
		);

		$propDefs['weight_end'] = array(
			'name'=>'weight_end',
			'type'=>'groupend',
			'positionForm'=>47090,
		);

		$propDefs['availability_start'] = array(
			'name'=>'availability_start',
			'type'=>'groupstart',
			'title'=>KText::_('Availability'),
			'toggle'=>true,
			'defaultState'=>'closed',
			'notes'=>KText::_('You can temporarily disable answers which are sold out or currently unavailable and set the date when they customers can select them again. The date is only informing the customer, you need to make the answer available manually.'),
			'positionForm'=>47100,
		);

		$propDefs['available'] = array(
			'name'=>'available',
			'label'=>KText::_('Available'),
			'type'=>'boolean',
			'default'=>1,
			'tooltip'=>KText::_('Set to no, if the answer is currently not available.'),
			'positionList'=>70,
			'canSortBy'=>true,
			'listCellWidth'=>'50px',
			'positionForm'=>47200,
			'apiTitle'=>'In stock',
			'apiDescription'=>'Whether this answer can currently be supplied. Availability is a SEPARATE axis from rules: an answer can pass every rule and still be unselectable because of this flag. The API reports the two independently as `applies` and `selectable`.',
		);

		$propDefs['disable_non_available'] = array(
			'name'=>'disable_non_available',
			'label'=>KText::_('Disable when not available'),
			'type'=>'boolean',
			'default'=>0,
			'tooltip'=>KText::_('When set to yes, the answer will be unselectable and greyed out.'),
			'positionForm'=>47300,
			'appliesWhen' => array(
				'available'=>'1',
			),
			'apiTitle'=>'Block when out of stock',
			'apiDescription'=>'Whether an unavailable answer is unselectable or merely marked. Off lets a customer order it anyway.',
		);

		$propDefs['availibility_date'] = array(
			'name'=>'availibility_date', 'dataType' => 'date',
			'label'=>KText::_('Availability date'),
			'type'=>'datetime',
			'default'=>NULL,
			'tooltip'=>KText::_('Set the date on which the part will be available again.'),
			'positionForm'=>47400,
			'appliesWhen'=>array(
				'available'=>'1',
			),
			'apiTitle'=>'Back in stock',
			'apiDescription'=>'Date this answer is expected to be available again, shown to customers while `available` is off. Informational - it does not switch availability back on by itself.',
		);

		$propDefs['availability_end'] = array(
			'name'=>'availability_end',
			'type'=>'groupend',
			'positionForm'=>47500,
		);

		$propDefs['description_start'] = array(
			'name'=>'description_start',
			'type'=>'groupstart',
			'title'=>KText::_('Description'),
			'toggle'=>true,
			'defaultState'=>'closed',
			'positionForm'=>47600,
		);

		$propDefs['desc_display_method'] = array(
			'name'=>'desc_display_method',
			'label'=>KText::_('LABEL_ANSWER_DESCRIPTION_DISPLAY_METHOD'),
			'type'=>'dropdown',
			'choices'=> array(
				'tooltip'=>KText::_('ANSWER_DESC_DISPLAY_TYPE_TOOLTIP'),
				'modal'=>KText::_('ANSWER_DESC_DISPLAY_TYPE_MODAL'),
			),
			'default'=>'tooltip',
			'positionForm'=>47650,
			'apiTitle'=>'Description placement',
			'apiDescription'=>'How the answer\'s description is presented - inline beside it, or behind a tooltip.',
		);

		$propDefs['description'] = array(
			'name'=>'description',
			'label'=>KText::_('Description'),
			'type'=>'translatable',
			'langType'=>15,
			'required'=>0,
			'tooltip'=>KText::_('Write a description here to display in a tooltip like this one.'),
			'options'=>'USE_HTMLEDITOR ALLOW_HTML',
			'positionForm'=>47700,
			'apiTitle'=>'Description',
			'apiDescription'=>'Explanatory text shown with the answer, rendered inline or as a tooltip depending on `desc_display_method`.',
		);


		$propDefs['option_image'] = array (
			'name'=>'option_image',
			'label'=>KText::_('Answer Image'),
			'type'=>'image',
			'appendSerial'=>1,
			'allowedExtensions'=>array('jpg','jpeg','gif','tif','bmp','png'),
			'allowedMimeTypes'=>array('image/pjpeg','image/jpg','image/jpeg','image/gif','image/tif','image/bmp','image/png','image/x-png'),
			'tooltip'=>KText::_('Not used in the built-in templates. You can use the data for custom templates.'),
			'required'=>0,
			'maxFileSizeKb'=>'1000',
			'dirBase'=>KenedoPlatform::p()->getDirDataStore().'/public/answer_images',
			'urlBase'=>KenedoPlatform::p()->getUrlDataStore().'/public/answer_images',
			'options'=>'FILENAME_TO_RECORD_ID',
			'positionForm'=>47750,
		);


		$propDefs['description_end'] = array(
			'name'=>'description_end',
			'type'=>'groupend',
			'positionForm'=>47800,
		);

		$propDefs['rule_start'] = array(
			'name'=>'rule_start',
			'type'=>'groupstart',
			'title'=>KText::_('Rule'),
			'toggle'=>true,
			'defaultState'=>'closed',
			'positionForm'=>50000,
		);

		$propDefs['rules'] = array(
			'name'=>'rules', 'dataType' => 'longtext',
			'label'=>KText::_('FIELD_LABEL_ANSWER_RULE'),
			'labelList'=>KText::_('Rule'),
			'tooltip'=>KText::_('TOOLTIP_ANSWER_RULE'),
			'type'=>'rule',
			'textWhenNoRule'=>KText::_('Show the answer in any case.'),
			'required'=>0,
			'options'=>'ALLOW_RAW',
			'positionList'=>70,
			'positionForm'=>60000,
			'apiTitle'=>'Visibility rule',
			'apiDescription'=>'Condition deciding whether this answer applies. Empty means it always applies. A question can apply while one of its answers does not, which is the case that most often needs explaining - `GET /configuratorpage/explainQuestion` reports both.',
		);

		$propDefs['display_while_disabled'] = array(
			'name'=>'display_while_disabled',
			'label'=>KText::_('FIELD_LABEL_ANSWER_DISPLAY_WHILE_DISABLED'),
			'tooltip'=>KText::_('TOOLTIP_ANSWER_DISPLAY_WHILE_DISABLED'),
			'type'=>'dropdown',
			'choices'=>array(
				'like_question' => KText::_('TOOLTIP_ANSWER_DISPLAY_WHILE_DISABLED_CHOICE_LIKE_QUESTION'),
				'hide' => KText::_('Hide the answer'),
				'grey_out' => KText::_('Grey out the answer'),
			),
			// Always settable, also before the answer has a rule: an answer saved without a rule
			// used to keep 'like_question' (the field was hidden then), so a rule added later hid the
			// answer (the question's own setting is usually 'hide') instead of greying it out. New
			// answers grey out by default, as the tooltip has always promised.
			'default'=>'grey_out',
			'positionForm'=>70000,
			'apiTitle'=>'Rendering while inapplicable',
			'apiDescription'=>'Whether an answer whose rule does not hold is hidden entirely (`hide`), shown greyed out (`grey_out`), or treated like its question (`like_question`). New answers default to `grey_out`. Storefront only - the API always reports it with `applies:false`.',
		);

		$propDefs['rule_end'] = array(
			'name'=>'rule_end',
			'type'=>'groupend',
			'positionForm'=>80000,
		);

		$propDefs['visualization_start'] = array(
			'name'=>'visualization_start',
			'type'=>'groupstart',
			'title'=>KText::_('Visualization'),
			'toggle'=>true,
			'defaultState'=>'closed',
			'positionForm'=>140000,
			'appliesWhen'=>array(
				'joinedby_question_id_to_questions_joinedby_page_id_to_pages_visualization_type'=>array('shapediver', 'composite'),
			),
		);



		$propDefs['visualization_image'] = array(
			'name'=>'visualization_image', 'nullable' => true,
			'label'=>KText::_('Visualization Image'),
			'type'=>'image',
			'appendSerial'=>1,
			'allowedExtensions'=>array('jpg','jpeg','png'),
			'allowedMimeTypes'=>array('image/pjpeg','image/jpg','image/jpeg','image/png'),
			'maxFileSizeKb'=>'2000',
			'dirBase'=>KenedoPlatform::p()->getDirDataStore().'/public/vis_answer_images',
			'urlBase'=>KenedoPlatform::p()->getUrlDataStore().'/public/vis_answer_images',
			'required'=>0,
			'tooltip'=>KText::_('This image will be inserted into the composite image once this answer gets selected. Please mind the stacking order value below.'),
			'options'=>'FILENAME_TO_RECORD_ID',
			'positionForm'=>160000,
			'appliesWhen'=>array(
				'joinedby_question_id_to_questions_joinedby_page_id_to_pages_visualization_type'=>'composite',
			),
		);

		$propDefs['visualization_stacking'] = array(
			'name'=>'visualization_stacking', 'numberType' => 'integer', 'nullable' => false, 'dataType' => 'int',
			'label'=>KText::_('Visualization Stacking Order'),
			'type'=>'number',
			'default'=>'1',
			'required'=>0,
			'tooltip'=>KText::_('Here you specify, where the image will be positioned in the stack. Higher numbers are layered higher.'),
			'positionForm'=>170000,
			'appliesWhen'=>array(
				'joinedby_question_id_to_questions_joinedby_page_id_to_pages_visualization_type'=>'composite',
			),
			'apiTitle'=>'Image layer',
			'apiDescription'=>'Z-order of this answer\'s image in a layered product visualisation. Higher numbers draw on top.',
		);

		$propDefs['shapediver_choice_value'] = array(
			'name'=>'shapediver_choice_value',
			'label'=>KText::_('Shapediver choice value'),
			'tooltip' => KText::_('If the question is used for controlling a ShapeDiver parameter, enter the choice value for this answer.'),
			'type'=>'shapediverparametervalue',

			'required'=>0,

			'positionForm'=>180500,

			'appliesWhen'=>array(
				'joinedby_question_id_to_questions_joinedby_page_id_to_pages_visualization_type'=>'shapediver',
				'is_shapediver_control'=>'1'
			),

		);

		$propDefs['visualization_end'] = array(
			'name'=>'visualization_end',
			'type'=>'groupend',
			'positionForm'=>190000,
		);

		$propDefs['custom_start'] = array(
			'name'=>'custom_start',
			'type'=>'groupstart',
			'title'=>KText::_('Custom Answer Fields'),
			'toggle'=>true,
			'defaultState'=>'closed',
			'positionForm'=>200000,
		);

		$label = CbSettings::getInstance()->get('label_assignment_custom_1');
		if (!$label) {
			$label = KText::_('Custom Field 1');
		}

		$propDefs['assignment_custom_1'] = array(
			'name'=>'assignment_custom_1',
			'label'=> $label,
			'type'=>'string',
			'default'=>'',
			'tooltip'=>KText::sprintf('You can access this field with the key %s','assignment_custom_1'),
			'positionForm'=>210000,
			'apiTitle'=>'Custom field 1 (this question only)',
			'apiDescription'=>'Free-text slot scoped to this answer\'s use in this question. Not interpreted by ConfigBox; readable in templates and formulas as `assignment_custom_1`.',
		);

		$label = CbSettings::getInstance()->get('label_assignment_custom_2');
		if (!$label) {
			$label = KText::_('Custom Field 2');
		}

		$propDefs['assignment_custom_2'] = array(
			'name'=>'assignment_custom_2',
			'label'=> $label,
			'type'=>'string',
			'default'=>'',
			'tooltip'=>KText::sprintf('You can access this field with the key %s','assignment_custom_2'),
			'positionForm'=>220000,
			'apiTitle'=>'Custom field 2 (this question only)',
			'apiDescription'=>'Free-text slot scoped to this answer\'s use in this question. Readable as `assignment_custom_2`.',
		);

		$label = CbSettings::getInstance()->get('label_assignment_custom_3');
		if (!$label) {
			$label = KText::_('Custom Field 3');
		}

		$propDefs['assignment_custom_3'] = array(
			'name'=>'assignment_custom_3',
			'label'=> $label,
			'type'=>'string',
			'default'=>'',
			'tooltip'=>KText::sprintf('You can access this field with the key %s','assignment_custom_3'),
			'positionForm'=>230000,
			'apiTitle'=>'Custom field 3 (this question only)',
			'apiDescription'=>'Free-text slot scoped to this answer\'s use in this question. Readable as `assignment_custom_3`.',
		);

		$label = CbSettings::getInstance()->get('label_assignment_custom_4');
		if (!$label) {
			$label = KText::_('Custom Field 4');
		}

		$propDefs['assignment_custom_4'] = array(
			'name'=>'assignment_custom_4',
			'label'=> $label,
			'type'=>'string',
			'default'=>'',
			'tooltip'=>KText::sprintf('You can access this field with the key %s','assignment_custom_4'),
			'positionForm'=>240000,
			'apiTitle'=>'Custom field 4 (this question only)',
			'apiDescription'=>'Free-text slot scoped to this answer\'s use in this question. Readable as `assignment_custom_4`.',
		);

		$label = CbSettings::getInstance()->get('label_option_custom_1');
		if (!$label) {
			$label = KText::_('Global Custom Field 1');
		}

		$propDefs['option_custom_1'] = array(
			'name'=>'option_custom_1',
			'label'=> $label,
			'type'=>'string',
			'default'=>'',
			'tooltip'=>KText::sprintf('You can access this field with the key %s','option_custom_1'),
			'positionForm'=>241000,
			'apiTitle'=>'Global custom field 1',
			'apiDescription'=>'Free-text slot on the answer itself, shared wherever it is used. Readable as `option_custom_1`.',
		);

		$label = CbSettings::getInstance()->get('label_option_custom_2');
		if (!$label) {
			$label = KText::_('Global Custom Field 2');
		}

		$propDefs['option_custom_2'] = array(
			'name'=>'option_custom_2',
			'label'=> $label,
			'type'=>'string',
			'default'=>'',
			'tooltip'=>KText::sprintf('You can access this field with the key %s','option_custom_2'),
			'positionForm'=>242000,
			'apiTitle'=>'Global custom field 2',
			'apiDescription'=>'Free-text slot on the answer itself, shared wherever it is used. Readable as `option_custom_2`.',
		);

		$label = CbSettings::getInstance()->get('label_option_custom_3');
		if (!$label) {
			$label = KText::_('Global Custom Field 3');
		}

		$propDefs['option_custom_3'] = array(
			'name'=>'option_custom_3',
			'label'=> $label,
			'type'=>'string',
			'default'=>'',
			'tooltip'=>KText::sprintf('You can access this field with the key %s','option_custom_3'),
			'positionForm'=>243000,
			'apiTitle'=>'Global custom field 3',
			'apiDescription'=>'Free-text slot on the answer itself, shared wherever it is used. Readable as `option_custom_3`.',
		);

		$label = CbSettings::getInstance()->get('label_option_custom_4');
		if (!$label) {
			$label = KText::_('Global Custom Field 4');
		}

		$propDefs['option_custom_4'] = array(
			'name'=>'option_custom_4',
			'label'=> $label,
			'type'=>'string',
			'default'=>'',
			'tooltip'=>KText::sprintf('You can access this field with the key %s','option_custom_4'),
			'positionForm'=>244000,
			'apiTitle'=>'Global custom field 4',
			'apiDescription'=>'Free-text slot on the answer itself, shared wherever it is used. Readable as `option_custom_4`.',
		);

		$label = CbSettings::getInstance()->get('label_option_custom_5');
		if (!$label) {
			$label = KText::_('Global Custom Field 5');
		}

		$propDefs['option_custom_5'] = array(
			'name'=>'option_custom_5',
			'label'=> $label,
			'type'=>'translatable',
			'langType'=>60,
			'required'=>0,
			'tooltip'=>KText::sprintf('You can access this field with the key %s','option_custom_5'),
			'positionForm'=>245000,
			'apiTitle'=>'Global custom field 5',
			'apiDescription'=>'Free-text slot carrying one value per active language. Readable as `option_custom_5`.',
		);

		$label = CbSettings::getInstance()->get('label_option_custom_6');
		if (!$label) {
			$label = KText::_('Global Custom Field 6');
		}

		$propDefs['option_custom_6'] = array(
			'name'=>'option_custom_6',
			'label'=> $label,
			'type'=>'translatable',
			'langType'=>61,
			'required'=>0,
			'tooltip'=>KText::sprintf('You can access this field with the key %s','option_custom_6'),
			'positionForm'=>246000,
			'apiTitle'=>'Global custom field 6',
			'apiDescription'=>'Free-text slot carrying one value per active language. Readable as `option_custom_6`.',
		);

		$propDefs['custom_end'] = array(
			'name'=>'custom_end',
			'type'=>'groupend',
			'positionForm'=>250000,
		);

		$propDefs['ordering'] = array(
			'name'=>'ordering', 'dataType' => 'int',
			'label'=>KText::_('Ordering'),
			'type'=>'ordering',
			'group'=>'question_id',
			'canSortBy'=>true,
			'positionList'=>15,
			'positionForm'=>260000,
		);

		// Fields that sat outside any group get one, so every field of the form lines up with the
		// grouped ones (a loose field and a grouped field are indented differently).
		$propDefs['general_start'] = array(
			'name'=>'general_start',
			'type'=>'groupstart',
			'title'=>KText::_('General'),
			'toggle'=>true,
			'defaultState'=>'opened',
			'positionForm'=>25000,
		);

		$propDefs['general_end'] = array(
			'name'=>'general_end',
			'type'=>'groupend',
			'positionForm'=>45900,
		);

		return $propDefs;
	}

	/**
	 * The product an answer's rules and calculations may refer to: its question's.
	 * @inheritDoc
	 */
	function getRuleScopeProductId($data) {

		if (is_object($data) && !empty($data->question_id)) {
			return ConfigboxRuleAuthoringHelper::getProductOfQuestion($data->question_id);
		}

		return 0;

	}

	function describeRecord($id) {

		$id = is_object($id) ? (int) $id->id : (int) $id;
		$question = ConfigboxAssignmentsHelper::getQuestionIdForAnswer($id);
		$answerTitle = ConfigboxCacheHelper::getTranslation('#__configbox_strings', 5, $id);
		$questionTitle = $question ? ConfigboxCacheHelper::getTranslation('#__configbox_strings', 4, $question) : '';

		return KText::sprintf('answer %s, ID %s in question %s', $answerTitle, intval($id), $questionTitle);

	}

	function canDelete($id) {

		// Every model that carries a rule is asked, not the two this used to name - the materials
		// list's rows say WHEN a part is needed in the same language, and an answer they name must
		// not go either. @see ConfigboxRuleReferencesHelper
		$holders = ConfigboxRuleReferencesHelper::findRulesNamingAnswer($id);

		if (count($holders)) {

			$refusal = null;

			foreach ($holders as $holder) {

				$message = KText::sprintf('You cannot remove %s, it is referenced in the rule of %s. Please change the rule first.', $this->describeRecord($id), $holder['description']);

				if ($refusal === null) {
					$refusal = new KenedoValidationException($message);
				}
				else {
					$refusal->absorb(new KenedoValidationException($message));
				}

			}

			throw $refusal;

		}

		// A grid cell of a materials row keyed on this answer: the cell would lose its meaning.
		$gridUses = ConfigboxBomHelper::describeUsesOfAnswer($id);

		if (count($gridUses)) {
			throw new KenedoValidationException(KText::sprintf('You cannot remove %s, it is used in %s. Please change the grid first.', $this->describeRecord($id), implode(', ', $gridUses)));
		}

		return true;

	}

}
