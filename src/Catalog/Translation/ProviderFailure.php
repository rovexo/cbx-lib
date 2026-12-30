<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Catalog\Translation;

use ConfigboxAiProviderException;
use KText;
use Throwable;

/**
 * What an administrator is told when the AI provider did not translate. The gateway's own message is for visitors of the
 * shop: it does not say what to put right.
 */
class ProviderFailure
{
    /**
     * @return bool Whether it is over by itself: the same request works a little later
     */
    public function isTemporary(Throwable $e): bool
    {
        return $e instanceof ConfigboxAiProviderException && \in_array($e->getKind(), [
            ConfigboxAiProviderException::KIND_RATE_LIMITED, ConfigboxAiProviderException::KIND_TIMEOUT,
            ConfigboxAiProviderException::KIND_UNREACHABLE, ConfigboxAiProviderException::KIND_BUSY,
        ], true);
    }

    /**
     * @param string $otherwise   What is said when it was not the provider
     * @param bool   $goesOn      Whether it is tried again without the person doing anything
     */
    public function getText(Throwable $e, string $otherwise, bool $goesOn = false): string
    {
        if (!$e instanceof ConfigboxAiProviderException) {
            return $otherwise;
        }

        if ($e->isKeyProblem()) {
            return KText::_('CBX_TRANSLATE_FAIL_KEY', 'The AI provider does not accept the key of your store, or there is none. Please check it in the AI settings.');
        }

        if ($this->isTemporary($e)) {
            return $goesOn
                ? KText::_('CBX_TRANSLATE_FAIL_WAITS', 'The AI provider does not answer at the moment. The translation goes on by itself as soon as it does.')
                : KText::_('CBX_TRANSLATE_FAIL_BUSY', 'The AI provider does not answer at the moment. Please try again in a few minutes.');
        }

        return \sprintf(KText::_('CBX_TRANSLATE_FAIL_REFUSED', 'The AI provider refused the request (%s). Often the credit is used up, or the model is not available. Please check both.'), $e->getReason());
    }
}
