<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Configurator\Calculations;

/**
 * What a calculation's body looks like for whoever sends or reads one through the API: the JSON schema of the field `body`.
 */
class BodySchema
{
    /**
     * @return array<string, mixed>
     */
    public function get(): array
    {
        $terms = [
            'type' => 'array',
            'description' => 'The terms, in order. Each is one of {"number": "1.5"}, {"operator": "+"|"-"|"*"|"/"}, '
                .'{"question": <id>, "field": "selected", "answerId": <id>, "fallback": "0"}, {"calculation": <id>}, '
                .'{"customerGroup": "<field>"}, {"function": "round", "parameters": [[<terms>], …]}, {"group": [<terms>]} '
                .'(brackets) or {"term": "<TermType>", …} for a custom term type.',
            'items' => ['type' => 'object', 'additionalProperties' => true, 'description' => 'One term - its keys depend on its kind (see the list above).'],
        ];

        $axis = [
            'type' => ['object', 'null'],
            'description' => 'What the coordinates on this axis are compared with: {"question": <id>} (the customer\'s answer id, '
                .'or the number typed into a question without answers), {"calculation": <id>} (its result), or null for no axis.',
            'properties' => [
                'question' => ['type' => 'integer', 'description' => 'A question of the same product that can carry an axis.'],
                'calculation' => ['type' => 'integer', 'description' => 'Another calculation of the same product.'],
            ],
        ];

        return [
            'type' => ['object', 'null'],
            'description' => 'The calculation\'s body, keyed by its `type`: {"formula": …}, {"matrix": …} or {"code": …}. '
                .'NULL while it has none. Sent on a create or an update, it replaces the body in the same transaction '
                .'as the record (a refused body stores nothing); left out, the body stays as it is.',
            'examples' => [
                ['matrix' => [
                    'rows' => ['question' => 11], 'columns' => ['question' => 12], 'lookup' => 'nextHigher',
                    'cells' => [
                        ['row' => 501, 'column' => 100, 'value' => 10], ['row' => 501, 'column' => 200, 'value' => 20],
                        ['row' => 502, 'column' => 100, 'value' => 30], ['row' => 502, 'column' => 200, 'value' => 60],
                    ],
                ]],
                ['formula' => ['terms' => [
                    ['question' => 12], ['operator' => '*'], ['number' => '0.5'], ['operator' => '+'], ['calculation' => 88],
                ]]],
                ['code' => ['code' => ' A * 2 ', 'questions' => ['a' => 12]]],
            ],
            'properties' => [
                'formula' => [
                    'type' => 'object',
                    'description' => 'A formula in the authoring vocabulary. A stored formula the vocabulary cannot express '
                        .'reads as {"raw": "<stored JSON>", "reason": "…"} and may be sent back that way.',
                    'properties' => [
                        'terms' => $terms,
                        'raw' => ['type' => 'string', 'description' => 'The stored term list as a JSON string - what a read returns when the friendly form would lose something.'],
                        'reason' => ['type' => 'string', 'description' => 'Why a read returned `raw`.'],
                    ],
                ],
                'matrix' => [
                    'type' => 'object',
                    'description' => 'A lookup table. A key left out keeps what is stored (or the default on a new matrix); '
                        .'`cells: []` clears the table.',
                    'properties' => [
                        'rows' => $axis,
                        'columns' => $axis,
                        'lookup' => ['type' => 'string', 'enum' => ['exact', 'nextHigher', 'nextLower'], 'default' => 'nextHigher',
                            'description' => 'How a value between two coordinates is resolved. `nextHigher`/`nextLower` need a value axis '
                                .'(a question the customer types a number into, or a calculation); an answer axis takes `exact`.'],
                        'round' => ['type' => ['integer', 'null'], 'minimum' => 0, 'default' => 1,
                            'description' => 'With `exact`: the customer\'s value is rounded to this step first (1 = whole units, 10 = tens).'],
                        'multiplicator' => ['type' => 'number', 'default' => 1, 'description' => 'Fixed factor applied to the looked-up value.'],
                        'quantityQuestion' => ['type' => ['integer', 'null'], 'description' => 'A question the customer types a number into; its value multiplies the result. null clears it.'],
                        'multiplierCalculation' => ['type' => ['integer', 'null'], 'description' => 'A calculation whose result multiplies the result. null clears it.'],
                        'cells' => [
                            'type' => 'array',
                            'description' => 'The table. On an answer axis a coordinate is one of the question\'s answer ids; on a value axis a '
                                .'whole-number threshold; with no axis 0 (or left out). One cell per coordinate pair. A matched cell of 0 counts '
                                .'as "no price" and the lookup moves on.',
                            'items' => [
                                'type' => 'object',
                                'required' => ['value'],
                                'properties' => [
                                    'row' => ['type' => 'integer', 'description' => 'Coordinate on the rows axis.'],
                                    'column' => ['type' => 'integer', 'description' => 'Coordinate on the columns axis.'],
                                    'value' => ['type' => ['number', 'string'], 'description' => 'The value of the cell. Read back as a decimal string.'],
                                ],
                            ],
                        ],
                    ],
                ],
                'code' => [
                    'type' => 'object',
                    'description' => 'PHP the engine evaluates as ONE expression (it wraps it in `return ( … );`). Writing it needs the '
                        .'`code:manage` scope on top of `catalog:manage`.',
                    'required' => ['code'],
                    'properties' => [
                        'code' => ['type' => 'string', 'description' => 'An expression, e.g. "A * 2" - the placeholders A-D need a space on each side.'],
                        'questions' => [
                            'type' => 'object',
                            'description' => 'Which question each placeholder stands for: {"a": <id>, "b": <id>, "c": <id>, "d": <id>}; 0 for unused.',
                            'properties' => [
                                'a' => ['type' => 'integer', 'description' => 'Question id for the placeholder A.'],
                                'b' => ['type' => 'integer', 'description' => 'Question id for the placeholder B.'],
                                'c' => ['type' => 'integer', 'description' => 'Question id for the placeholder C.'],
                                'd' => ['type' => 'integer', 'description' => 'Question id for the placeholder D.'],
                            ],
                        ],
                    ],
                ],
            ],
        ];
    }
}
