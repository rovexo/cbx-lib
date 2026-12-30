<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Assistant\Advisor\Replies;

use Rovexo\CbxCore\Framework\Compat\LegacyName;

/**
 * Puts a reply together from what the model said in the rounds of a turn, and cleans what the visitor never asked
 * for: decoration, links the panel cannot show, an offer to do what the turn already did.
 *
 * A store replaces this class with `CbxCustom\Assistant\Advisor\Replies\ReplyAssembly`.
 */
class ReplyAssembly
{
    /**
     * Joins the texts of a turn's rounds; a text a later one repeats is dropped.
     *
     * @param array<array-key, string> $parts
     */
    #[LegacyName('ConfigboxChatAdvisorHelper::assembleSpokenReply')]
    public function assemble(array $parts): string
    {
        $parts = \array_values(\array_filter(\array_map('trim', $parts), static fn (string $part): bool => $part !== ''));

        $kept = [];
        $count = \count($parts);

        for ($i = 0; $i < $count; $i++) {
            $superseded = false;

            for ($j = $i + 1; $j < $count; $j++) {
                if (\strpos($parts[$j], $parts[$i]) !== false) {
                    $superseded = true;

                    break;
                }
            }

            if (!$superseded) {
                $kept[] = $parts[$i];
            }
        }

        return \implode("\n\n", $kept);
    }

    /**
     * The reply without decoration the visitor never asked for: check marks and similar symbols, a cheer that
     * opens a paragraph ("Perfect!", "Done.", "Erledigt!") and a closing wish. Only whole interjections are
     * taken, at the start of a paragraph or a list item - "Done" inside a sentence stays.
     */
    #[LegacyName('ConfigboxChatAdvisorHelper::plainReply')]
    public function plain(string $text): string
    {
        $original = $text;

        // Ticks used as bullets or decoration, with the space after them
        $text = (string) \preg_replace('/[ \t]*[\x{2713}\x{2714}\x{2705}\x{2611}]\x{FE0F}?(?=[ \t]*$)/mu', '', $text);
        $text = (string) \preg_replace('/[\x{2713}\x{2714}\x{2705}\x{2611}]\x{FE0F}?[ \t]?/u', '', $text);

        // The cheers seen, and their kin. Not "Gerne", "Sehr gut", "Alles klar", "Got it": those can be answers.
        $cheers = 'Perfect|Done|Excellent|Wonderful|All set|All done'
            . '|Perfekt|Erledigt|Wunderbar|Ausgezeichnet|Fertig|Super|Prima'
            . '|Parfait|Perfetto|Perfecto|Perfeito|Perfekt';

        // At the start of a paragraph or list item, possibly bold, with text after it: "**Done!** Your cabinet"
        // -> "Your cabinet"; the letter after it becomes a capital
        $text = (string) \preg_replace_callback(
            '/(^|\n)([ \t]*(?:[-*]|\d+\.)?[ \t]*)(?:\*\*)?(?:' . $cheers . ')(?:\*\*)?[ \t]*(?:[!.,:]|[ \t][\x{2013}\x{2014}-])(?:\*\*)?[ \t]*(\n*)(\p{L})?/iu',
            static function (array $m): string {
                $letter = $m[4] ?? '';

                return $m[1] . $m[2] . $m[3] . \mb_strtoupper(\mb_substr($letter, 0, 1)) . \mb_substr($letter, 1);
            },
            $text
        );

        // Closing wishes - "Viel Erfolg mit Ihrer Molkerei!", "Good luck with the plant!": a sentence that is one
        // goes, and one tacked onto a sentence ("..., viel Erfolg!") leaves its full stop
        $wishes = 'Viel Erfolg|Viel Spaß|Viel Freude|Alles Gute|Gutes Gelingen|Frohes Schaffen|Good luck|Best of luck|Have fun|Enjoy your'
            . '|Bonne chance|Buona fortuna|Mucha suerte|Boa sorte|Veel succes|Lycka till|Held og lykke|Lykke til|Powodzenia|Hodně štěstí|Veľa šťastia';
        $text = (string) \preg_replace('/(^|(?<=[.!?])[ \t]+|\n)[ \t]*(?:\*\*)?(?:' . $wishes . ')(?!\p{L})[^.!?\n]*[.!]+(?:\*\*)?[ \t]*/iu', '$1', $text);
        $text = (string) \preg_replace('/[ \t]*(?:,|[ \t][\x{2013}\x{2014}-])[ \t]*(?:' . $wishes . ')(?!\p{L})[^.!?\n]*!/iu', '.', $text);
        $text = (string) \preg_replace('/[ \t]+\n/', "\n", $text);

        // A paragraph left empty by that
        $text = \trim((string) \preg_replace('/\n{3,}/', "\n\n", $text));

        // Nothing left: the cheer was the whole answer - keep it rather than say nothing
        return ($text === '') ? \trim($original) : $text;
    }

    /**
     * Puts a link the model wrote with doubled parentheses - `[label]((url))` - into the plain form
     * `[label](url)`, for every reader of the stored reply.
     */
    #[LegacyName('ConfigboxChatAdvisorHelper::normalizeLinks')]
    public function normalizeLinks(string $text): string
    {
        return (string) \preg_replace('/\[([^\]\n]+)\]\(\(([^()\s]+)\)\)/u', '[$1]($2)', $text);
    }

    /**
     * Markdown links the panel can show as links stay; any other keeps only its label. Kept: http(s), a site
     * path ("/..."), a back-office "index.php?...", a tel: link around a real phone number (written without its
     * spaces) and a mailto: link around an e-mail address. The panel's script renders exactly these.
     */
    #[LegacyName('ConfigboxChatAdvisorHelper::sanitizeLinks')]
    public function sanitizeLinks(string $text): string
    {
        return (string) \preg_replace_callback('/\[([^\]\n]+)\]\(([^)\n]*)\)/u', static function (array $m): string {
            $label = \trim($m[1]);
            $href = \trim($m[2]);

            if (\preg_match('/^(?:https?:\/\/\S+|\/(?![\/\\\\])\S*|index\.php\?\S+)$/i', $href)) {
                return $m[0];
            }

            if (\preg_match('/^tel:\s*(\+?\d[\d \t().\/-]*)$/i', $href, $tel) && \strlen((string) \preg_replace('/\D/', '', $tel[1])) >= 5) {
                return '[' . $label . '](tel:' . \preg_replace('/[^\d+]/', '', $tel[1]) . ')';
            }

            if (\preg_match('/^mailto:[^\s@()<>]+@[^\s@()<>]+\.[a-z]{2,}$/i', $href)) {
                return '[' . $label . '](' . $href . ')';
            }

            return $label;
        }, $text);
    }

    /**
     * The reply of a turn that opened a configurator, without an offer to open it: "Shall I open the
     * configurator for you?" after it was opened. A sentence that offers or asks to open or take the visitor
     * there goes; a German statement written verb-first ("Öffne ich den Konfigurator für Sie -") is put in order
     * ("Ich öffne ...").
     */
    #[LegacyName('ConfigboxChatAdvisorHelper::dropOpenOffer')]
    public function dropOpenOffer(string $text): string
    {
        $original = $text;

        $asks = 'Shall I|Should I|Would you like me to|Do you want me to|May I|Can I|Shall we|Should we'
            . '|Soll ich|Darf ich|Möchten Sie,? dass ich|Wollen Sie,? dass ich|Öffne ich|Sollen wir|Bringe ich';
        $opens = 'open|opening|take you|bring you|öffne|öffnen|bringe|bringen|hinbringen';

        $text = (string) \preg_replace('/(^|(?<=[.!?:])[ \t]+|\n)[^.!?\n]*(?<!\p{L})(?:' . $asks . ')(?!\p{L})[^.!?\n]*(?<!\p{L})(?:' . $opens . ')(?!\p{L})[^.!?\n]*\?[ \t]*/iu', '$1', $text);

        // The verb is in the question itself: "Öffne ich den Konfigurator für Sie?"
        $text = (string) \preg_replace('/(^|(?<=[.!?:])[ \t]+|\n)(?:Öffne ich|Bringe ich)(?!\p{L})[^.!?\n]*\?[ \t]*/iu', '$1', $text);

        // German verb-first statement
        $text = (string) \preg_replace('/(^|[.!?:][ \t]+|\n)Öffne ich(?!\p{L})/u', '$1Ich öffne', $text);

        $text = \trim((string) \preg_replace('/\n{3,}/', "\n\n", (string) \preg_replace('/[ \t]+\n/', "\n", $text)));

        return ($text === '') ? \trim($original) : $text;
    }
}
