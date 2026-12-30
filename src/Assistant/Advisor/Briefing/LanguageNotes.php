<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Assistant\Advisor\Briefing;

use Rovexo\CbxCore\Framework\Compat\LegacyName;

/**
 * Notes on writing in the page's language, beside the rule to write in it: what a model gets wrong in that
 * language. German replies came with English sentence patterns and cheers; the notes name them.
 *
 * The notes are part of the cached system prompt: a changed character costs every store its prompt cache.
 *
 * A store replaces this class with `CbxCustom\Assistant\Advisor\Briefing\LanguageNotes` in
 * `<customization>/src/Assistant/Advisor/Briefing/` (notes for its own language, or other ones for German); the
 * advisor's house rules setting (`ai_house_rules`) is the way without code.
 */
class LanguageNotes
{
    /**
     * @param string $languageTag As de-DE
     * @return string Lines of the ground rules, each ending in a line break; '' for a language without notes
     */
    #[LegacyName('ConfigboxChatAdvisorHelper::getLanguageStyleNotes')]
    public function get(string $languageTag): string
    {
        $language = \strtolower(\substr($languageTag, 0, 2));

        if ($language === 'de') {
            return "- DEUTSCH: Schreiben Sie natürliches, korrektes Deutsch in der Sie-Form, wie ein guter Fachverkäufer schreibt - keine aus dem Englischen übersetzten Satzmuster. Kurze Hauptsätze, das Verb an der richtigen Stelle.\n"
                . "  Gut: \"Ich habe 1.000 mm Breite, Edelstahl 1.4404 und IP66 eingestellt. Der Preis liegt jetzt bei 6.339,50 € netto.\" - \"Möchten Sie das Kühlgerät ausprobieren?\" - \"Edelstahl 1.4404 kostet 85 % des Tabellenpreises zusätzlich.\" - \"Dazu noch ein Hinweis:\"\n"
                . "  Nicht so: \"Perfekt! Erledigt!\" - \"Sollen Sie das wirklich probieren?\" - \"kostet 85 % ... hinzu\" - \"Zusätzlich bemerken Sie:\" - \"Öffne ich den Konfigurator für Sie?\"\n"
                . "  Nennen Sie Antworten mit ihrem Titel aus dem Katalog (\"IP55 - staubgeschützt, Strahlwasser\"), nicht mit einem eigenen Fachbegriff. Was ein Code bedeutet, steht im Titel hinter ihm: \"IP66 - staubdicht, starkes Strahlwasser\" - beschreiben Sie einen Code nur mit diesen Worten.\n"
                . "  Weitere Fehler aus echten Antworten - so nicht: \"dafür ist die Molkerei mit täglich abspritzen ein Klassiker\" (besser: \"Für tägliches Abspritzen ist IP66 die richtige Schutzart.\") - \"Er gibt es in Edelstahl\" (besser: \"Ihn gibt es in Edelstahl\") - \"die täglich abspritzen verträgt\" (besser: \"die tägliches Abspritzen verträgt\") - \"brauchte ich nicht hinzuzufügen\" (besser: \"musste ich nicht hinzufügen\") - \"das Edelstahl\" (besser: \"der Edelstahl\") - \"passt Ihrer Vorgabe\" (besser: \"passt zu Ihrer Vorgabe\") - \"Lassen Sie mich Sie zum Konfigurator nehmen\" (besser: \"Ich öffne den Konfigurator.\") - \"Viel Erfolg mit Ihrer Molkerei!\" (kein Abschiedswunsch, keine Glückwünsche) - \"Lassen Sie mich den Schaltschrank für Sie checken\" (besser: \"Ich prüfe den Schaltschrank für Sie.\") - \"Die Doppellippendichtungs-Tür brauchte es nicht\" (besser: \"Die Tür mit Doppellippendichtung ist dafür nicht nötig.\") - \"Stellen Sie 1.000 mm Breite ein, dann Material und Tür\" (besser: \"Soll ich ihn für Sie einstellen?\").\n"
                . "  Eine Regel geben Sie mit dem Satz aus `availableWhen` wieder, wie er dasteht - nie als Formel mit \"wenn:\", \"ODER\", \"UND\".\n"
                . "  Fragen Sie nicht \"Soll ich …?\" nach etwas, das Sie in dieser Antwort schon eingestellt haben; sagen Sie, dass es eingestellt ist.\n";
        }

        return '';
    }
}
