<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Framework\Properties\Types;

use ConfigboxRulesHelper;
use ConfigboxRulesJsonHelper;
use KenedoPlatform;
use Rovexo\CbxCore\Cbx;
use Rovexo\CbxCore\Configurator\Rules\RuleProblems;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Errors\ValidationException as KenedoValidationException;
use Rovexo\CbxCore\Framework\Properties\Property as KenedoProperty;
use Rovexo\CbxCore\Framework\Properties\Storing\ColumnValues;
use Rovexo\CbxCore\Framework\Properties\Storing\SideColumn;
use Rovexo\CbxCore\Framework\Texts\Text as KText;

use function array_shift;
use function defined;
use function html_entity_decode;
use function is_scalar;
use function is_string;
use function preg_replace;
use function strip_tags;
use function trim;

defined('CB_VALID_ENTRY') or die();

/**
 * A rule: when a question, an answer or a line applies. Stored as a JSON list of conditions, groups and AND/OR.
 */
#[LegacyName('KenedoPropertyRule')]
class RuleProperty extends KenedoProperty
{
    /**
     * @var string|null Not used by the type itself; store templates may read it
     */
    protected $textWhenNoRule;

    public function getStyleSheetUrls()
    {
        return [KenedoPlatform::p()->getUrlAssets() . '/css/properties/rule.css'];
    }

    public function getJsInitCallsOnce()
    {
        return ['configbox/properties/rule::initOnce'];
    }

    public function getJsInitCallsEach()
    {
        return ['configbox/properties/rule::initEach'];
    }

    /**
     * A rule shows as a small icon with the rule as its tooltip; the toggle in the column header swaps the icons for the
     * full rule text. Both are in the markup, so the toggle is pure CSS - see .cb-list--rules-shown in admin.css.
     *
     * @param object $record
     * @return string
     */
    public function getCellContentInListingTable($record)
    {
        // No rule means an empty cell. 'textWhenNoRule' ("Always visible" …) still labels the form
        // field, but in a list it repeated on almost every row and took the column's width for nothing.
        $rule = $record->{$this->propertyName} ?? null;
        if (!$rule) {
            return '';
        }

        $ruleHtml = (string) ConfigboxRulesJsonHelper::getRuleHtml($rule, false);
        $ruleText = trim((string) preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags($ruleHtml), ENT_QUOTES, 'UTF-8')));

        // The cell's eye is the heading's eye for one row: it shows (and hides) this row's rule text.
        return '<span class="cb-list-rule">'
            .'<button type="button" class="cb-list-rule-toggle trigger-toggle-list-rule"'
            .' title="'.hsc($ruleText).'" aria-label="'.hsc(KText::_('LIST_RULE_SHOW')).'" aria-expanded="false">'
            .'<span class="fa fa-eye" aria-hidden="true"></span>'
            .'</button>'
            .'<span class="cb-list-rule-text">'.$ruleHtml.'</span>'
            .'</span>';
    }

    /**
     * @param array<array-key, array<string, string>> $orderingInstructions
     * @return string
     */
    public function getHeaderCellContentInListingTable($orderingInstructions)
    {
        $showTitle = KText::_('LIST_RULES_SHOW_ALL');
        $hideTitle = KText::_('LIST_RULES_SHOW_AS_ICONS');

        return '<span class="cb-list-rules-header">'
            .parent::getHeaderCellContentInListingTable($orderingInstructions)
            .'<button type="button" class="cb-list-rules-toggle trigger-toggle-list-rules"'
            .' title="'.hsc($showTitle).'" aria-label="'.hsc($showTitle).'"'
            .' data-title-show="'.hsc($showTitle).'" data-title-hide="'.hsc($hideTitle).'">'
            .'<span class="fa fa-eye" aria-hidden="true"></span>'
            .'</button>'
            .'</span>';
    }

    /**
     * Refuses a rule the engine could not evaluate, with everything that is wrong with it (RuleProblems).
     *
     * Only a rule that this save actually changes gets judged. KenedoController::store() and the MCP write path both
     * seed the request from the existing record, so an untouched rule is posted back verbatim on every partial update -
     * and a rule written by an older editor (or by an earlier vocabulary) would then block edits to fields that have
     * nothing to do with it.
     *
     * @param object $data
     * @return bool
     */
    public function check($data)
    {
        if (!parent::check($data)) {
            return false;
        }

        $rule = $data->{$this->propertyName} ?? null;
        $problems = $this->ruleIsUnchanged($data, $rule) ? [] : static::getRuleErrors($rule);

        if ($problems === []) {
            return true;
        }

        $failure = KenedoValidationException::forProperty($this, array_shift($problems));
        foreach ($problems as $problem) {
            $failure->absorb(KenedoValidationException::forProperty($this, $problem));
        }

        throw $failure;
    }

    /**
     * Tells if the given rule is the one already stored for that record, so an untouched rule can be
     * left alone. Reads the column directly - the model's getRecord() is memoized and cached, and the
     * cache differs between the web process and CLI.
     *
     * @param object $data
     * @param mixed $rule
     * @return bool false on inserts and whenever the stored value cannot be read
     */
    protected function ruleIsUnchanged($data, $rule)
    {
        $recordId = $this->readRecordId($data);

        if ($recordId === 0 || !($rule === null || is_string($rule))) {
            return false;
        }

        $stored = Cbx::get(ColumnValues::class)->get(SideColumn::ofProperty($this, $this->model), $recordId);

        return $stored !== null && $stored === (string) $rule;
    }

    /**
     * @param object|null $data
     * @return int 0 for a new record
     */
    protected function readRecordId($data)
    {
        $id = $data->{$this->model->getTableKey()} ?? 0;

        return is_scalar($id) ? (int) $id : 0;
    }

    /**
     * Tells what is wrong with a rule, in the form it is stored in.
     *
     * @param mixed $rule The rule as stored - a JSON list of items
     * @return string[] Localized error messages, empty when the rule is fine
     * @see RuleProblems::find()
     */
    public static function getRuleErrors($rule)
    {
        return Cbx::get(RuleProblems::class)->find($rule);
    }

    /**
     * Makes the rule of a copied record name the copies of what the original's names.
     *
     * @param object|null $record The copy
     * @param array<string, array<int, int>> $copyIds
     * @return void
     */
    public function copyRule($record, $copyIds)
    {
        $rule = $record->{$this->propertyName} ?? null;

        if (!$rule) {
            return;
        }

        $copy = ConfigboxRulesHelper::getRuleCopy($rule, $copyIds);

        if (is_string($copy) && $copy !== $rule) {
            Cbx::get(ColumnValues::class)->set(SideColumn::ofProperty($this, $this->model), $this->readRecordId($record), $copy);
        }
    }

    /**
     * @return string
     */
    public function getDefaultDataType()
    {
        return 'text';
    }
}
