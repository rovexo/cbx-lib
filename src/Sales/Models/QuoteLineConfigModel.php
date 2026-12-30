<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Sales\Models;

use ConfigboxCommerceHelper;
use ConfigboxCommerceTouch;
use ConfigboxRecordQuoteLineConfig;
use ConfigboxWriteQuoteLineConfig;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Mvc\Model as KenedoModel;
use Rovexo\CbxCore\Framework\Texts\Text as KText;
use Rovexo\CbxCore\Sales\Models\QuoteLineConfigModel as ConfigboxModelQuoteLineConfig;
use stdClass;

use function array_merge;

/**
 * ConfigboxModelQuoteLineConfig — one answered question on a quote line (cbx_quote_line_config).
 *
 * The frozen per-line configuration: a question/answer reference + a question_snapshot (engine-owned JSON),
 * the value + its human-readable output_value, and this line's price/weight contribution.
 * line_id is a single FK to cbx_quote_line -> a normal join. The order-side twin points at cbx_order_line.
  * @method ConfigboxRecordQuoteLineConfig|null getRecord($id, $languageTag = '')
 * @method ($countOnly is true ? int : ConfigboxRecordQuoteLineConfig[]) getRecords($filters = [], $pagination = [], $sortSpecs = [], $languageTag = '', $countOnly = false)
 * @method ConfigboxWriteQuoteLineConfig getDataFromRequest()
 */
#[LegacyName('ConfigboxModelQuoteLineConfig')]
class QuoteLineConfigModel extends KenedoModel
{
    /** The short name: in addresses, permissions, template folders. It does not change with the name of the class. */
    public const SLUG = 'quotelineconfig';

    /**
     * @return string
     */
    /**
     * Read-only as an entity: a Commerce document changes through its services - raised, priced,
     * accepted, converted, paid - never by writing its storage rows. The commerce resource
     * (/cbx-api/v1/commerce/quotes) offers the writes and actions that exist.
     *
     * @return string[]
     */
    public function getApiOperations()
    {
        return ['list', 'read'];
    }

    /**
     * @return string Where the resource lives, for the refusal of a write
     */
    public function getApiResourcePath()
    {
        return 'commerce/quotes';
    }

    public function getEntityName()
    {
        return 'quote-line-config';
    }

    public function getTableName()
    {
        return '#__cbx_quote_line_config';
    }

    public function getTableKey()
    {
        return 'id';
    }

    public function getPropertyDefinitions()
    {
        return self::configProps('ConfigboxModelQuoteLine');
    }

    /**
     * The property block shared by the quote/order line-config models; the parent line model class differs.
     * @param string $lineModelClass
     * @return array<string, array<string, mixed>>
     */
    public static function configProps($lineModelClass)
    {

        $propDefs = [];

        $propDefs['id'] = [
            'name' => 'id', 'type' => 'id', 'default' => 0, 'label' => KText::_('ID'),
            'positionList' => 10, 'canSortBy' => true, 'positionForm' => 10000,
        ];

        $propDefs['line_id'] = [
            'name' => 'line_id', 'label' => KText::_('COMMERCE2_CONFIG_LABEL_LINE'),
            'type' => 'join', 'propNameKey' => 'id', 'propNameDisplay' => 'id',
            'modelClass' => $lineModelClass, 'modelMethod' => 'getRecords',
            'required' => 1,
            'positionList' => 20, 'positionForm' => 20000,
            'apiTitle' => 'Line',
            'apiDescription' => 'The document line this selection belongs to.',
        ];

        $propDefs['ordering'] = [
            'name' => 'ordering', 'type' => 'ordering', 'label' => KText::_('Ordering'),
            'positionList' => 25, 'positionForm' => 25000,
        ];

        $propDefs['question_id'] = ['name' => 'question_id', 'nullable' => true, 'dataType' => 'int unsigned', 'signed' => false, 'label' => KText::_('COMMERCE2_CONFIG_LABEL_QUESTION'), 'type' => 'number', 'numberType' => 'integer', 'required' => 0, 'positionForm' => 30000, 'apiTitle' => 'Question', 'apiDescription' => 'The question that was answered. A frozen reference: renaming or deleting the question does not alter this record.',];
        $propDefs['answer_id'] = ['name' => 'answer_id', 'nullable' => true, 'dataType' => 'int unsigned', 'signed' => false, 'label' => KText::_('COMMERCE2_CONFIG_LABEL_ANSWER'), 'type' => 'number', 'numberType' => 'integer', 'required' => 0, 'positionForm' => 30100, 'apiTitle' => 'Answer', 'apiDescription' => 'The answer chosen, for answer-based questions. Empty for free input.',];

        $propDefs['value'] = ['name' => 'value', 'nullable' => true, 'dataType' => 'text', 'label' => KText::_('COMMERCE2_CONFIG_LABEL_VALUE'), 'type' => 'string', 'required' => 0, 'positionForm' => 40000, 'apiTitle' => 'Stored value', 'apiDescription' => 'The raw selection as the engine recorded it - an answer id, or the literal input.',];
        $propDefs['output_value'] = ['name' => 'output_value', 'nullable' => true, 'dataType' => 'text', 'label' => KText::_('COMMERCE2_CONFIG_LABEL_OUTPUT_VALUE'), 'type' => 'string', 'required' => 0, 'positionList' => 40, 'positionForm' => 40100, 'apiTitle' => 'Displayed value', 'apiDescription' => 'The selection as it read to the customer at the time, frozen for reprinting the document.',];

        $propDefs['price_net'] = ConfigboxCommerceHelper::money('price_net', 'COMMERCE2_CONFIG_LABEL_PRICE', 50, 50000, 'Price contribution', 'What this selection added to the line, before tax. Stored as a decimal, in the document\'s currency.');
        $propDefs['weight'] = ['name' => 'weight', 'dataType' => 'decimal(20,3)', 'label' => KText::_('Weight'), 'type' => 'number', 'default' => 0, 'required' => 0, 'positionForm' => 50100, 'apiTitle' => 'Weight contribution', 'apiDescription' => 'What this selection added to the line\'s weight.',];

        $propDefs['show_in_overviews'] = ['name' => 'show_in_overviews', 'label' => KText::_('COMMERCE2_CONFIG_LABEL_SHOW_OVERVIEW'), 'type' => 'boolean', 'default' => 1, 'positionForm' => 60000, 'apiTitle' => 'Shown in summaries', 'apiDescription' => 'Whether this selection appeared in customer-facing summaries, frozen from the question\'s setting at the time.',];

        // question_snapshot: engine-owned JSON, no property.

        $propDefs = array_merge($propDefs, ConfigboxCommerceHelper::timestamps());

        return $propDefs;
    }

    /**
     * @param stdClass $data
     * @return bool
     */
    public function prepareForStorage($data)
    {
        ConfigboxCommerceHelper::stampTimestamps($data);
        return parent::prepareForStorage($data);
    }

    /**
     * What the record belongs to (its line, its quote or order) changed with it.
     * @param int  $id
     * @param bool $wasInsert
     * @return bool
     */
    public function afterStore($id, $wasInsert)
    {
        ConfigboxCommerceTouch::child('#__cbx_quote_line_config', $id);
        return true;
    }

    /**
     * Deleting it changes what it belonged to (its line, its quote or order).
     * @param int|int[] $ids
     * @return bool
     */
    public function delete($ids)
    {
        $touch = ConfigboxCommerceTouch::beforeChildDelete('#__cbx_quote_line_config', $ids);
        $deleted = parent::delete($ids);
        if ($deleted) {
            $touch();
        }
        return $deleted;
    }

}
