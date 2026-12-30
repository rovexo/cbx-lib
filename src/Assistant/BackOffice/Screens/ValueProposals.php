<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Assistant\BackOffice\Screens;

/**
 * propose_values: puts values on the form in front of the administrator as proposals. Each shows with the old
 * value and its source, the administrator accepts or undoes it, and the Save stays theirs - nothing is stored here.
 * Only fields the browser named are taken, and for a field with choices only one of its choices.
 *
 * A store replaces this class with `CbxCustom\Assistant\BackOffice\Screens\ValueProposals`.
 */
class ValueProposals
{
    public function __construct(protected ScreenContext $context)
    {
    }

    /**
     * @param array<array-key, mixed> $input values: a list of field, value and source
     * @return array{text: string, isError: bool, event: array<string, mixed>|null}
     */
    public function propose(array $input): array
    {
        $fields = $this->context->getFields();
        $values = (isset($input['values']) && \is_array($input['values'])) ? $input['values'] : [];
        $proposals = [];
        $refused = [];

        foreach ($values as $value) {
            $name = (\is_array($value) && isset($value['field'])) ? LooseInput::text($value['field']) : '';

            if (!\is_array($value) || !isset($fields[$name])) {
                $refused[] = '"' . $name . '" is not a field of this screen';
                continue;
            }

            $field = $fields[$name];
            $new = (isset($value['value']) && \is_scalar($value['value'])) ? (string) $value['value'] : '';

            if ($field['options'] && !\array_key_exists($new, $field['options'])) {
                $refused[] = '"' . $new . '" is not a choice of ' . $name . ' (choices: ' . \implode(', ', \array_keys($field['options'])) . ')';
                continue;
            }

            $proposals[] = [
                'field' => $name,
                'label' => $field['label'],
                'value' => \substr($new, 0, 2000),
                'valueLabel' => $field['options'] ? $field['options'][$new] : '',
                'was' => $field['value'],
                'source' => isset($value['source']) ? \substr(LooseInput::text($value['source']), 0, 200) : '',
            ];
        }

        if (!$proposals) {
            return ToolOutcomes::refuse('Nothing was proposed: ' . \implode('; ', $refused) . '.');
        }

        $text = \count($proposals) . ' values are on the form as proposals. The admin accepts or undoes each one and saves the form.';

        if ($refused) {
            $text .= ' Not proposed: ' . \implode('; ', $refused) . '.';
        }

        return [
            'text' => $text,
            'isError' => false,
            'event' => [
                'event_type' => 'propose',
                'tool_name' => 'propose_values',
                'detail' => \sprintf('Proposed %d values on the form', \count($proposals)),
                'payload' => ['label' => \sprintf('Proposed %d values on the form', \count($proposals)), 'proposals' => $proposals],
            ],
        ];
    }
}
