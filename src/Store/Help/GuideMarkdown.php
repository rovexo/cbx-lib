<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Store\Help;

use Rovexo\CbxCore\Framework\Compat\LegacyName;

/**
 * Renders guide Markdown to HTML: the blocks (headings, paragraphs, lists with nested content, tables,
 * blockquotes, admonitions, fenced code, pictures on a line of their own). What is inside a line is
 * GuideMarkdownInline's.
 *
 * The guide is authored in Markdown for Docusaurus (docs/admin-guide/_authoring-standard.md); the renderer
 * intentionally covers only the constructs the authoring standard allows.
 */
class GuideMarkdown
{
    /** Opening line of an admonition: the fence (3+ colons), the type, then a title in brackets or after a space. */
    public const ADMONITION_OPEN_PATTERN = '/^\s*(:{3,})([a-z]+)(?:\[([^\]]*)\])?(?:\s+(.*))?\s*$/i';

    /** @var array<string, string> Admonition types Docusaurus knows => the box drawn (class suffix). Unknown types draw a note. */
    protected const ADMONITION_TYPES = [
        'note' => 'note',
        'tip' => 'tip',
        'info' => 'info',
        'warning' => 'warning',
        'caution' => 'warning',
        'danger' => 'danger',
    ];

    public function __construct(protected GuideMarkdownInline $inline)
    {
    }

    /**
     * @param string      $baseRelDir The article's folder relative to docs/admin-guide ('' for root), for
     *                                resolving relative links and image paths
     * @param string|null $urlBase    URL base for images/assets. NULL means the component's guide;
     *                                customization-supplied content passes its own.
     */
    #[LegacyName('ConfigboxHelpHelper::renderMarkdown')]
    public function render(string $md, string $baseRelDir = '', ?string $urlBase = null): string
    {
        // Save/restore: a nested render must not leak its base to the content around it.
        $previousUrlBase = $this->inline->useUrlBase($urlBase);

        try {
            // Mind: not \R - without the u modifier it matches the lone byte 0x85, which also occurs
            // INSIDE multi-byte UTF-8 sequences (e.g. in a check mark), and splitting there mangles the text
            return $this->renderBlocks(\preg_split('/\r\n|\r|\n/', $md) ?: [], $baseRelDir);
        } finally {
            $this->inline->useUrlBase($previousUrlBase);
        }
    }

    /**
     * @param array<int, string> $lines
     */
    protected function renderBlocks(array $lines, string $baseRelDir): string
    {

        $html = '';
        $count = count($lines);
        $i = 0;

        while ($i < $count) {

            $line = $lines[$i];

            if (trim($line) === '') {
                $i++;
                continue;
            }

            // Fenced code block
            if (preg_match('/^\s*```/', $line)) {
                $code = [];
                $i++;
                while ($i < $count && !preg_match('/^\s*```/', $lines[$i])) {
                    $code[] = $lines[$i];
                    $i++;
                }
                $i++;
                $html .= '<pre class="cb-help-code"><code>'.htmlspecialchars(implode("\n", $code), ENT_QUOTES, 'UTF-8').'</code></pre>'."\n";
                continue;
            }

            // Admonition (Docusaurus): ":::warning Optional title" ... ":::"
            if (preg_match(self::ADMONITION_OPEN_PATTERN, $line, $matches)) {
                $html .= $this->renderAdmonition($lines, $i, $matches, $baseRelDir);
                continue;
            }

            // A closing fence without its opening one: dropped, not shown as text
            if (preg_match('/^\s*:{3,}\s*$/', $line)) {
                $i++;
                continue;
            }

            // Heading
            if (preg_match('/^(#{1,6})\s+(.*)$/', $line, $matches)) {
                $level = strlen($matches[1]);
                $text = trim($matches[2]);
                $id = $this->inline->slugify($text);
                $html .= '<h'.$level.' id="'.$id.'">'.$this->inline->render($text, $baseRelDir).'</h'.$level.'>'."\n";
                $i++;
                continue;
            }

            // Horizontal rule
            if (preg_match('/^\s*(-{3,}|\*{3,})\s*$/', $line)) {
                $html .= '<hr>'."\n";
                $i++;
                continue;
            }

            // Blockquote
            if (preg_match('/^\s*>/', $line)) {
                $quoteLines = [];
                while ($i < $count && (preg_match('/^\s*>/', $lines[$i]) || (trim($lines[$i]) !== '' && !empty($quoteLines)))) {
                    // Lazy continuation lines (no > marker) belong to the quote until a blank line
                    if (!preg_match('/^\s*>/', $lines[$i]) && trim($lines[$i]) === '') {
                        break;
                    }
                    $quoteLines[] = (string) preg_replace('/^\s*>\s?/', '', $lines[$i]);
                    $i++;
                }
                $html .= '<blockquote class="cb-help-note">'."\n".$this->renderBlocks($quoteLines, $baseRelDir).'</blockquote>'."\n";
                continue;
            }

            // Table
            if ($this->isTableStart($lines, $i)) {
                $tableLines = [];
                while ($i < $count && strpos(trim($lines[$i]), '|') === 0) {
                    $tableLines[] = trim($lines[$i]);
                    $i++;
                }
                $html .= $this->renderTable($tableLines, $baseRelDir);
                continue;
            }

            // List (ordered or unordered)
            if (preg_match('/^(\s*)([-*]|\d+\.)\s+/', $line)) {
                $html .= $this->renderList($lines, $i, $baseRelDir);
                continue;
            }

            // Standalone image on its own line gets a figure treatment
            if (preg_match('/^\s*!\[([^\]]*)\]\(([^)\s]+)\)\s*$/', $line, $matches)) {
                $html .= $this->inline->renderImage($matches[1], $matches[2], $baseRelDir)."\n";
                $i++;
                continue;
            }

            // Paragraph: gather until a blank line or the start of another block
            $paragraph = [];
            while ($i < $count && trim($lines[$i]) !== ''
                && !preg_match('/^(\s*)([-*]|\d+\.)\s+/', $lines[$i])
                && !preg_match('/^#{1,6}\s+/', $lines[$i])
                && !preg_match('/^\s*(>|```|:::)/', $lines[$i])
                && strpos(trim($lines[$i]), '|') !== 0) {
                $paragraph[] = trim($lines[$i]);
                $i++;
            }

            // A line no branch consumes (e.g. a lone | line that is not a table start) must
            // still advance, otherwise the loop would never end
            if (!$paragraph) {
                $paragraph[] = trim($lines[$i]);
                $i++;
            }

            $html .= '<p>'.$this->inline->render(implode(' ', $paragraph), $baseRelDir).'</p>'."\n";
        }

        return $html;
    }

    /**
     * Renders a Docusaurus admonition as a box: ":::note Title" (or ":::note[Title]") opens it, a line of the
     * same number of colons closes it. The body is Markdown of its own, so an admonition may hold lists, code or
     * another admonition fenced with more colons. Without a closing fence the box runs to the end of the content,
     * as in Docusaurus.
     *
     * Output: <aside class="cb-help-admonition cb-help-admonition--{type}"> with an optional
     * <p class="cb-help-admonition-title"> - help.css styles it per type through --cb-help-admonition-* tokens.
     *
     * @param array<int, string> $lines
     * @param int                $i       Index of the opening line; left at the line after the closing fence
     * @param array<int, string> $matches The match of ADMONITION_OPEN_PATTERN on the opening line
     */
    protected function renderAdmonition(array $lines, int &$i, array $matches, string $baseRelDir): string
    {

        $fence = $matches[1];
        $type = strtolower($matches[2]);
        $type = isset(self::ADMONITION_TYPES[$type]) ? self::ADMONITION_TYPES[$type] : 'note';
        // preg_match leaves out groups that took no part at the end of the match
        $title = (isset($matches[3]) && $matches[3] !== '') ? $matches[3] : (isset($matches[4]) ? $matches[4] : '');
        $title = trim($title);

        $body = [];
        $count = count($lines);
        $i++;
        while ($i < $count && !preg_match('/^\s*'.preg_quote($fence, '/').'\s*$/', $lines[$i])) {
            $body[] = $lines[$i];
            $i++;
        }
        $i++;

        $html = '<aside class="cb-help-admonition cb-help-admonition--'.$type.'" role="note">'."\n";
        if ($title !== '') {
            $html .= '<p class="cb-help-admonition-title">'.$this->inline->render($title, $baseRelDir).'</p>'."\n";
        }
        $html .= $this->renderBlocks($body, $baseRelDir);
        $html .= '</aside>'."\n";

        return $html;
    }

    /**
     * A table starts with a | line followed by a |---|---| separator line.
     *
     * @param array<int, string> $lines
     */
    protected function isTableStart(array $lines, int $i): bool
    {
        if (strpos(trim($lines[$i]), '|') !== 0) {
            return false;
        }
        return (isset($lines[$i + 1]) && preg_match('/^\s*\|?[\s:|-]+\|?\s*$/', $lines[$i + 1]) && strpos($lines[$i + 1], '-') !== false);
    }

    /**
     * @param array<int, string> $tableLines Trimmed lines, each starting with |
     */
    protected function renderTable(array $tableLines, string $baseRelDir): string
    {

        $html = '<div class="cb-help-table-wrap"><table class="cb-help-table">'."\n";

        foreach ($tableLines as $rowNumber => $rowLine) {

            // The |---|---| separator row
            if ($rowNumber == 1) {
                continue;
            }

            $cells = explode('|', trim($rowLine, '|'));
            $tag = ($rowNumber == 0) ? 'th' : 'td';

            if ($rowNumber == 0) {
                $html .= '<thead>';
            } elseif ($rowNumber == 2) {
                $html .= '<tbody>';
            }

            $html .= '<tr>';
            foreach ($cells as $cell) {
                $html .= '<'.$tag.'>'.$this->inline->render(trim($cell), $baseRelDir).'</'.$tag.'>';
            }
            $html .= '</tr>';

            if ($rowNumber == 0) {
                $html .= '</thead>'."\n";
            }
        }

        $html .= '</tbody></table></div>'."\n";

        return $html;
    }

    /**
     * Renders one list (with nested lists, and block content like images or tables inside items). Advances $i
     * past the list.
     *
     * @param array<int, string> $lines All lines of the current block scope
     * @param int                $i     Current position, must be a list item start
     */
    protected function renderList(array $lines, int &$i, string $baseRelDir): string
    {

        $count = count($lines);

        preg_match('/^(\s*)([-*]|\d+\.)\s+/', $lines[$i], $matches);
        $itemIndent = strlen($matches[1] ?? '');
        $ordered = (bool)preg_match('/^\d+\.$/', $matches[2] ?? '');

        $markerPattern = ($ordered) ? '/^(\s*)(\d+)\.\s+(.*)$/' : '/^(\s*)[-*]\s+(.*)$/';

        $items = [];
        $currentItem = null;
        $contentIndent = $itemIndent + (($ordered) ? 3 : 2);

        while ($i < $count) {

            $line = $lines[$i];

            if (trim($line) === '') {

                // A blank line ends the list unless what follows still belongs to it: deeper-indented
                // content (loose item content), or the next sibling item after a blank separator
                $j = $i + 1;
                while ($j < $count && trim($lines[$j]) === '') {
                    $j++;
                }

                if ($j >= $count) {
                    break;
                }

                $nextIndent = strlen($lines[$j]) - strlen(ltrim($lines[$j]));

                if ($nextIndent >= $contentIndent && $currentItem !== null) {
                    $currentItem[] = '';
                    $i++;
                    continue;
                }

                if ($nextIndent == $itemIndent && preg_match($markerPattern, $lines[$j])) {
                    $i = $j;
                    continue;
                }

                break;
            }

            $lineIndent = strlen($line) - strlen(ltrim($line));

            if ($lineIndent == $itemIndent && preg_match($markerPattern, $line, $matches)) {
                if ($currentItem !== null) {
                    $items[] = $currentItem;
                }
                $currentItem = [($ordered) ? ($matches[3] ?? '') : $matches[2]];
            } elseif ($lineIndent > $itemIndent && $currentItem !== null) {
                $currentItem[] = substr($line, min($contentIndent, $lineIndent));
            } else {
                break;
            }

            $i++;
        }

        if ($currentItem !== null) {
            $items[] = $currentItem;
        }

        $tag = ($ordered) ? 'ol' : 'ul';
        $html = '<'.$tag.'>'."\n";

        foreach ($items as $itemLines) {
            $html .= '<li>'.$this->renderListItemContent($itemLines, $baseRelDir).'</li>'."\n";
        }

        $html .= '</'.$tag.'>'."\n";

        return $html;
    }

    /**
     * An item that is a single plain paragraph renders inline (tight list). Anything more - nested lists, images,
     * tables, multiple paragraphs - goes through the block renderer.
     *
     * @param array<int, string> $itemLines Dedented content lines of one list item
     */
    protected function renderListItemContent(array $itemLines, string $baseRelDir): string
    {

        $hasBlockContent = false;

        foreach ($itemLines as $index => $line) {
            if ($index == 0) {
                continue;
            }
            if (trim($line) === ''
                || preg_match('/^\s*([-*]|\d+\.)\s+/', $line)
                || preg_match('/^\s*!\[/', $line)
                || strpos(trim($line), '|') === 0
                || preg_match('/^\s*```/', $line)) {
                $hasBlockContent = true;
                break;
            }
        }

        if (!$hasBlockContent) {
            return $this->inline->render(implode(' ', array_map('trim', $itemLines)), $baseRelDir);
        }

        // First line is the item's lead paragraph, the rest gets block treatment
        $leadLines = [];
        $restLines = [];
        $inLead = true;

        foreach ($itemLines as $index => $line) {
            if ($inLead && trim($line) !== ''
                && !preg_match('/^\s*([-*]|\d+\.)\s+/', $line)
                && !preg_match('/^\s*!\[/', $line)
                && strpos(trim($line), '|') !== 0
                && !preg_match('/^\s*```/', $line)) {
                $leadLines[] = trim($line);
            } else {
                $inLead = false;
                $restLines[] = $line;
            }
        }

        $html = '';
        if ($leadLines) {
            $html .= '<p>'.$this->inline->render(implode(' ', $leadLines), $baseRelDir).'</p>'."\n";
        }
        $html .= $this->renderBlocks($restLines, $baseRelDir);

        return $html;
    }
}
