<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Assistant\Advisor\Replies;

use Rovexo\CbxCore\Assistant\BackOffice\Screens\ScreenBriefing;
use Rovexo\CbxCore\Framework\Compat\LegacyName;

/**
 * A model's text as safe HTML for the screens of the back office: escaped, then the inline Markdown the models
 * actually write (bold, italic, inline code) rendered, line breaks kept, tables as tables.
 *
 * Markdown links `[label](url)` become `<a class="cb-model-link">` for http(s), `index.php?`, site paths and the
 * back-office assistant's `#cb-part-<id>` only - rendered on the already-escaped text, so a `javascript:` address
 * stays text.
 *
 * A store replaces this class with `CbxCustom\Assistant\Advisor\Replies\ModelTextRenderer`.
 */
class ModelTextRenderer
{
    public function __construct(protected ScreenBriefing $screenBriefing, protected ReplyAssembly $assembly)
    {
    }

    /**
     * @return string HTML
     */
    #[LegacyName('ConfigboxChatAdvisorHelper::renderModelText')]
    public function render(string $text): string
    {
        $html = \hsc($this->assembly->normalizeLinks($text));

        // Links - the back-office assistant points the administrator to records and screens with them. Rendered
        // on the ESCAPED text, so the label and the address are harmless already. "#cb-part-p3" is the back-office
        // assistant's "Show me": a part of the screen beside the panel, outlined by the panel's script.
        $html = (string) \preg_replace_callback('/\[([^\]\n]+)\]\(((?:https?:\/\/|index\.php\?|\/)[^\s()]+|#cb-part-[a-z0-9]+)\)/', function (array $matches): string {
            $label = $matches[1];

            // A "Show me" the model wrote in English in an answer in another language: in the reader's language
            if (\strpos($matches[2], '#cb-part-') !== false && \strcasecmp(\trim($label), 'Show me') === 0) {
                $label = \hsc($this->screenBriefing->getShowMeLabel());
            }

            return '<a href="' . $matches[2] . '" class="cb-model-link">' . $label . '</a>';
        }, $html);

        $html = (string) \preg_replace('/\*\*([^*\n]+)\*\*/', '<strong>$1</strong>', $html);
        $html = (string) \preg_replace('/(^|[^*\w])\*([^*\n]+)\*(?![\w*])/', '$1<em>$2</em>', $html);
        $html = (string) \preg_replace('/`([^`\n]+)`/', '<code>$1</code>', $html);

        return $this->renderTables($html);
    }

    /**
     * Line breaks kept, and Markdown tables (a header row, a row of dashes, rows) as HTML tables.
     *
     * @param string $html Escaped text with its inline Markdown rendered
     * @return string HTML
     */
    #[LegacyName('ConfigboxChatAdvisorHelper::renderModelTables')]
    public function renderTables(string $html): string
    {
        $getCells = static fn (string $line): array => \array_map('trim', \explode('|', (string) \preg_replace('/^\s*\||\|\s*$/', '', $line)));

        $lines = \preg_split('/\r\n|\r|\n/', $html) ?: [];
        $count = \count($lines);
        $out = '';
        $text = [];

        for ($i = 0; $i < $count; $i++) {
            $isTable = (\strpos(\ltrim($lines[$i]), '|') === 0 && isset($lines[$i + 1]) && \preg_match('/^\s*\|(\s*:?-+:?\s*\|)+\s*$/', $lines[$i + 1]));

            if (!$isTable) {
                $text[] = $lines[$i];

                continue;
            }

            $out .= \nl2br(\rtrim(\implode("\n", $text)));
            $text = [];

            $header = $getCells($lines[$i]);
            $out .= '<table class="cb-model-table"><thead><tr><th scope="col">' . \implode('</th><th scope="col">', $header) . '</th></tr></thead><tbody>';

            for ($i += 2; $i < $count && \strpos(\ltrim($lines[$i]), '|') === 0; $i++) {
                $out .= '<tr><td>' . \implode('</td><td>', $getCells($lines[$i])) . '</td></tr>';
            }

            $out .= '</tbody></table>';

            // The empty line after a table is Markdown's, not a gap to show
            if ($i < $count && \trim($lines[$i]) !== '') {
                $i--;
            }
        }

        return $out . \nl2br(\implode("\n", $text));
    }
}
