<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Framework\Properties\Forms;

use KText;

/**
 * The form field of a key or a password: it says that one is stored, and takes a new one. The stored one never gets into
 * the page, except for its last four characters.
 */
class SecretInput
{
    /** Values shorter than this show no ending: four characters would give away too much of them */
    public const MIN_LENGTH_FOR_ENDING = 12;

    /** The name of the request value (the input's name and this) that the Remove button sets to 1 */
    public const CLEAR_SUFFIX = '__secret_clear';

    /**
     * @return string The last four characters, '' for a short value
     */
    public function getEnding(string $secret): string
    {
        return (\strlen($secret) >= self::MIN_LENGTH_FOR_ENDING) ? \substr($secret, -4) : '';
    }

    /**
     * @param string|null $ending    null: none stored; '': stored; '1234': stored, and its ending
     * @param bool        $multiline A textarea instead of an input
     * @param bool        $removable Offers to remove it (only for a field that reads CLEAR_SUFFIX)
     */
    public function render(string $id, string $name, ?string $ending, bool $multiline = false, bool $removable = false): string
    {
        $isStored = $ending !== null;
        $attributes = 'class="form-control cb-secret-input' . ($isStored ? ' d-none' : '') . '"'
            . ($multiline ? '' : ' type="password"') . ' id="' . hsc($id) . '" name="' . hsc($name) . '"'
            . ($multiline ? ' rows="3" autocomplete="off" spellcheck="false"' : ' value="" autocomplete="new-password"')
            . ($isStored ? ' placeholder="' . hsc(KText::_('COMMERCE2_SECRET_REPLACE_PLACEHOLDER', 'Enter the new value')) . '" disabled' : '');

        return '<div class="cb-secret-field' . ($isStored ? ' cb-secret-field--stored' : '') . '">'
            . ($isStored ? $this->renderStored($id, $name, $ending, $removable) : '')
            . ($multiline ? '<textarea ' . $attributes . '></textarea>' : '<input ' . $attributes . ' />')
            . '</div>';
    }

    protected function renderStored(string $id, string $name, string $ending, bool $removable): string
    {
        $text = ($ending === '')
            ? KText::_('COMMERCE2_SECRET_STORED', 'Stored')
            : \sprintf(KText::_('COMMERCE2_SECRET_STORED_ENDING', 'Stored - ends in %s'), "\u{2027}\u{2027}\u{2027}\u{2027}" . $ending);

        $html = '<div class="cb-secret-stored d-flex align-items-center gap-2">'
            . '<span class="form-control-plaintext cb-secret-stored-text"><span class="fa fa-lock me-1" aria-hidden="true"></span>' . hsc($text) . '</span>'
            . '<button type="button" class="btn btn-sm btn-outline-secondary trigger-replace-secret" aria-controls="' . hsc($id) . '">' . hsc(KText::_('COMMERCE2_SECRET_REPLACE', 'Replace')) . '</button>';

        if (!$removable) {
            return $html . '</div>';
        }

        return $html
            . '<button type="button" class="btn btn-sm btn-outline-danger trigger-remove-secret">' . hsc(KText::_('COMMERCE2_SECRET_REMOVE', 'Remove')) . '</button>'
            . '<input type="hidden" class="cb-secret-clear" name="' . hsc($name . self::CLEAR_SUFFIX) . '" value="" disabled />'
            . '</div>'
            . '<div class="form-text cb-secret-removed d-none">' . hsc(KText::_('COMMERCE2_SECRET_REMOVED', 'Removed when you save.')) . '</div>';
    }

    /**
     * A button that asks a service whether the key works, and the place for the answer. It posts the key that was just
     * typed, or none: then the task checks the stored one. The task answers {ok: bool, message: string}.
     *
     * @param array<string, mixed> $params What the task is sent besides
     */
    public function renderCheckButton(string $controller, string $task, array $params = [], string $label = ''): string
    {
        $label = ($label !== '') ? $label : KText::_('KENEDO_SECRET_CHECK', 'Check key');

        return '<div class="cb-secret-check mt-2 d-flex align-items-start gap-2 flex-wrap">'
            . '<button type="button" class="btn btn-sm btn-outline-secondary trigger-check-secret"'
            . ' data-controller="' . hsc($controller) . '" data-task="' . hsc($task) . '" data-params="' . hsc((string) \json_encode((object) $params)) . '">'
            . '<span class="cb-idle"><span class="fa fa-plug me-1" aria-hidden="true"></span>' . hsc($label) . '</span>'
            . '<span class="cb-busy-label"><span class="spinner-border spinner-border-sm me-1" aria-hidden="true"></span>' . hsc(KText::_('KENEDO_SECRET_CHECKING', 'Checking…')) . '</span>'
            . '</button>'
            . '<div class="cb-secret-check-result small" role="status" aria-live="polite"></div>'
            . '</div>';
    }
}
