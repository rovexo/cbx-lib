<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Sales\Approvals\Recipients;

use KText;

/**
 * The language the texts of this request are written in, and the switch to the language of a person who is
 * told about an approval.
 *
 * It asks the text class from before the namespaces (KText), which loads a language's texts when it is
 * switched to. A language the store has not switched on becomes the store's own language there.
 *
 * A store replaces this class with `CbxCustom\Sales\Approvals\Recipients\RecipientLanguage`.
 */
class RecipientLanguage
{
    /**
     * @return string The language of the request, as its tag (de-DE)
     */
    public function getTag(): string
    {
        $tag = KText::getLanguageTag();

        return \is_string($tag) ? $tag : '';
    }

    /**
     * @param string $tag A language's tag; what names no language of the store ('' as well) is the store's own
     */
    public function switchTo(string $tag): void
    {
        KText::setLanguage($tag);
    }
}
