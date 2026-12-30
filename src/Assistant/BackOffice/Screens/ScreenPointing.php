<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Assistant\BackOffice\Screens;

/**
 * The tools that show the administrator something on their page and change nothing: point_at outlines a part of
 * the screen, scroll_screen scrolls the page. Neither does it here - the answer carries the event the panel acts on.
 *
 * A store replaces this class with `CbxCustom\Assistant\BackOffice\Screens\ScreenPointing`.
 */
class ScreenPointing
{
    public function __construct(protected ScreenContext $context, protected ScreenAvailability $availability)
    {
    }

    /**
     * point_at: outlines one part of the screen.
     *
     * @param array<array-key, mixed> $input part (a part id of the screen), why (a sentence for the activity line)
     * @return array{text: string, isError: bool, event: array<string, mixed>|null}
     */
    public function pointAt(array $input): array
    {
        $part = isset($input['part']) ? LooseInput::text($input['part']) : '';
        $parts = $this->context->getParts();

        if (!isset($parts[$part])) {
            return ToolOutcomes::refuse('There is no part "' . $part . '" on this screen. The parts are: ' . \implode(', ', \array_keys($parts)) . '.');
        }

        $why = isset($input['why']) ? \substr(LooseInput::text($input['why']), 0, 200) : '';

        return [
            'text' => 'The part "' . $parts[$part] . '" is outlined on the admin\'s screen.',
            'isError' => false,
            'event' => [
                'event_type' => 'point',
                'tool_name' => 'point_at',
                'detail' => $parts[$part],
                'payload' => ['label' => $parts[$part], 'part' => $part, 'why' => $why],
            ],
        ];
    }

    /**
     * scroll_screen: to the top, to the bottom, up or down, and in the back office to a part or a field of the
     * screen. In the builder on the storefront the screen has neither.
     *
     * @param array<array-key, mixed> $input to (top, bottom, up, down, part, field), and part or field with the last two
     * @return array{text: string, isError: bool, event: array<string, mixed>|null}
     */
    public function scroll(array $input): array
    {
        $to = isset($input['to']) ? LooseInput::text($input['to']) : '';
        $target = '';

        if (!\in_array($to, ['top', 'bottom', 'up', 'down', 'part', 'field'], true)) {
            return ToolOutcomes::refuse('"to" is one of top, bottom, up, down, part, field.');
        }

        if ($to === 'part' || $to === 'field') {
            $target = isset($input[$to]) ? LooseInput::text($input[$to]) : '';
            $known = [];

            if ($this->availability->isOn()) {
                $known = ($to === 'part') ? $this->context->getParts() : $this->context->getFields();
            }

            if (!isset($known[$target])) {
                return ToolOutcomes::refuse('There is no ' . $to . ' "' . $target . '" on this screen.' . ($known ? ' There are: ' . \implode(', ', \array_keys($known)) . '.' : ''));
            }
        }

        return [
            'text' => 'Their page is scrolled.',
            'isError' => false,
            'event' => [
                'event_type' => 'scroll',
                'detail' => 'Scrolled the page',
                'payload' => ['label' => 'Scrolled the page', 'to' => $to, 'target' => $target],
            ],
        ];
    }
}
