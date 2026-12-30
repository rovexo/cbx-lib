<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Framework\Properties\Forms;

/**
 * The line under a field that says what applies while the field leaves the decision to a level above it: the answer of
 * a definition's `inheritedValue`, see Property::getInheritedValue().
 */
class InheritedHint
{
    /**
     * @param array<array-key, mixed> $answer
     * @return string HTML; '' when there is nothing to say
     */
    public function render(array $answer): string
    {
        $hint = $this->text($answer, 'hint');
        $warning = $this->text($answer, 'warning');
        // A contradiction between this field and what applies from elsewhere comes last
        $warning = ($warning === '') ? '' : '<div class="alert alert-warning py-1 px-2 mt-1 mb-0 small property-inherited-warning" role="note">' . $warning . '</div>';

        if (empty($answer['cascade']) || !\is_array($answer['cascade'])) {
            return (($hint === '') ? '' : '<div class="form-text property-inherited-hint">' . $hint . '</div>') . $warning;
        }

        $title = $this->text($answer, 'cascadeTitle');
        $steps = '';

        foreach ($answer['cascade'] as $step) {
            $steps .= \is_array($step) ? $this->renderStep($step, $this->text($answer, 'cascadeDecides')) : '';
        }

        return '<div class="form-text property-inherited-hint property-inherited-cascade">'
            . (($title === '') ? '' : '<div class="property-cascade-title">' . $title . '</div>')
            . '<ol class="property-cascade">' . $steps . '</ol>'
            . (($hint === '') ? '' : '<div class="property-cascade-result">' . $hint . '</div>')
            . '</div>' . $warning;
    }

    /**
     * @param array<array-key, mixed> $step One level: level, label, valueText, decides, self
     * @param string $badge HTML, for the level that decides
     */
    protected function renderStep(array $step, string $badge): string
    {
        $decides = !empty($step['decides']);
        $classes = 'property-cascade-step' . ($decides ? ' is-deciding' : '') . (!empty($step['self']) ? ' is-self' : '');

        return '<li class="' . $classes . '" data-level="' . $this->text($step, 'level') . '">'
            . '<span class="property-cascade-level">' . $this->text($step, 'label') . '</span>: '
            . '<span class="property-cascade-value">' . $this->text($step, 'valueText') . '</span>'
            . (($decides && $badge !== '') ? ' <span class="badge text-bg-primary property-cascade-decides">' . $badge . '</span>' : '')
            . '</li>';
    }

    /**
     * @param array<array-key, mixed> $values
     * @return string Escaped
     */
    protected function text(array $values, string $name): string
    {
        $value = $values[$name] ?? '';

        return \is_scalar($value) ? \hsc((string) $value) : '';
    }
}
