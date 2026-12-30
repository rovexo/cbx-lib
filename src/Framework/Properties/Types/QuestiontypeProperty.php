<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Framework\Properties\Types;

use ConfigboxQuestion;
use KenedoPlatform;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Errors\ValidationException as KenedoValidationException;
use Rovexo\CbxCore\Framework\Mvc\Model as KenedoModel;
use Rovexo\CbxCore\Framework\Properties\Types\DropdownProperty as KenedoPropertyDropdown;
use Rovexo\CbxCore\Framework\Properties\Types\QuestiontypeProperty as KenedoPropertyQuestiontype;
use Rovexo\CbxCore\Framework\Texts\Text as KText;

use function count;
use function defined;
use function implode;
use function in_array;
use function sprintf;

defined('CB_VALID_ENTRY') or die();

/**
 * KenedoPropertyQuestiontype — a question's type: a choice on a new question, a fact about a saved one.
 *
 * A question's type decides what its selection IS (an answer id, a text, a number, a date, a file),
 * and everything written against the question - its rules, the formulas and calculation overrides
 * that read it, its per-type settings, the answers under it - assumes that kind of value. Changing
 * the type after the fact leaves all of it pointing at a value the new type never produces, and
 * nothing tells the admin: a rule on "the chosen answer" against a text box just never applies, a
 * slider's steps sit on a date. So once a question is saved its type stays, with one allowance: the
 * type's class may declare other types that read the same kind of selection and declare the same
 * fields (ConfigboxQuestion::getCompatibleTypes() - radio buttons, dropdown, images and checkbox
 * among themselves; text box, multi-line text box and choices among themselves), and a change to one
 * of those is a change of widget, not of meaning.
 *
 * This is the dropdown property with that rule, enforced where every writer passes:
 *   - check() refuses, on an existing record, any type the stored type's class does not declare
 *     compatible - the form, the entity API, the MCP tools and a product transfer all validate
 *     through the model, so they all hit it;
 *   - the form template (tmpl/questiontype.php) shows a saved question's type as text with only the
 *     compatible types to pick from, and the full list on a new question.
 *
 * getType() answers 'dropdown': everything that classifies properties by type - the API schemas and
 * their enum values, the type generator's writable set, the listings' value display, the entity
 * API's defaults check - treats this as the closed enum it is. Only the template lookup and the
 * wrapper's CSS class use the definition's own name.
 */
#[LegacyName('KenedoPropertyQuestiontype')]
class QuestiontypeProperty extends KenedoPropertyDropdown
{
    /**
     * @param array<string, mixed> $propertyDefinition
     */
    public function __construct($propertyDefinition, KenedoModel $model)
    {
        parent::__construct($propertyDefinition, $model);
        // The dropdown's CSS and its Tom Select enhancement (configbox/properties/dropdown::initEach)
        // find their selects by this wrapper class; the wrapper also keeps its own type class.
        $this->cssClasses[] = 'property-type-dropdown';
    }

    public function getType()
    {
        return 'dropdown';
    }

    /**
     * The type the record being saved or edited HAS, read from the table - '' for a new record.
     * Straight from the database rather than through the model's getRecord(), which builds the whole
     * joined record and is not what a validation pass should trigger.
     *
     * @param object $data The record as loaded or as posted; only its id is used
     * @return string
     */
    public function getStoredType($data)
    {
        if (empty($data->id)) {
            return '';
        }

        $db = KenedoPlatform::getDb();
        $db->setQuery('SELECT `'.$this->getTableColumnName().'` FROM `'.$this->model->getTableName().'` WHERE `id` = '.(int) $data->id);

        return (string) $db->loadResult();
    }

    /**
     * The choices a saved question of $storedType may carry: its own type first, then what its class
     * declares compatible. A stored type no choice knows (a custom type whose class is gone) stays
     * selectable as itself, labelled as the dropdown labels any stored-but-unknown value - saving it
     * unchanged must keep working.
     *
     * @param string $storedType
     * @return string[] Type => label, in display order
     */
    public function getChoicesForStoredType($storedType)
    {
        $choices = $this->getChoices();
        $storedType = (string) $storedType;

        if ($storedType === '') {
            return $choices;
        }

        $options = [];

        if (isset($choices[$storedType])) {
            $options[$storedType] = $choices[$storedType];
        } else {
            $options[$storedType] = KText::sprintf('JOIN_STORED_VALUE_NOT_IN_CHOICES', $storedType);
        }

        $className = ConfigboxQuestion::getTypeClassName($storedType);
        $compatible = ($className !== null) ? $className::getCompatibleTypes() : [];

        foreach ($choices as $type => $label) {
            if ($type !== $storedType && in_array($type, $compatible, true)) {
                $options[$type] = $label;
            }
        }

        return $options;
    }

    /**
     * The dropdown's checks (required, a known value), then the one this type adds: on an existing
     * record the type may only change to what the stored type's class declares compatible.
     *
     * @param object $data
     * @return bool
     * @throws KenedoValidationException
     */
    public function check($data)
    {
        if (!parent::check($data)) {
            return false;
        }

        $requested = isset($data->{$this->propertyName}) ? (string) $data->{$this->propertyName} : '';
        $stored = $this->getStoredType($data);

        if ($stored === '' || $requested === '' || $requested === $stored) {
            return true;
        }

        if (ConfigboxQuestion::typeChangeAllowed($stored, $requested)) {
            return true;
        }

        $choices = $this->getChoices();
        $labelOf = function ($type) use ($choices) {
            return isset($choices[$type]) ? $choices[$type] : $type;
        };

        $alternatives = $this->getChoicesForStoredType($stored);
        unset($alternatives[$stored]);

        // With the English text as fallback: the entity API stores outside the back office, where backend.ini is not
        // loaded, and its answer named the bare key (question-type-lock.spec.ts)
        if (count($alternatives)) {
            $message = sprintf(KText::_('QUESTION_TYPE_CHANGE_REFUSED_COMPATIBLE', 'The type cannot change from %s to %s once the question is saved. Its rules, calculations and settings depend on it. It can only become %s.'), $labelOf($stored), $labelOf($requested), implode(', ', $alternatives));
        } else {
            $message = sprintf(KText::_('QUESTION_TYPE_CHANGE_REFUSED', 'The type cannot change from %s to %s once the question is saved. Its rules, calculations and settings depend on it. Create a new question for the other type.'), $labelOf($stored), $labelOf($requested));
        }

        throw KenedoValidationException::forProperty($this, $message);
    }
}
