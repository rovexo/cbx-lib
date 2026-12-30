<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Agents\WebMcp;

use CbSettings;
use ConfigboxLicense;
use ConfigboxStorefrontMcpHelper;
use Rovexo\CbxCore\Assistant\Advisor\Tools\Loose;

/**
 * Whether the configurator page offers itself to the assistant in the visitor's browser (WebMCP), and what that
 * assistant may do. An experiment: the store switches it on, and it is off by default.
 *
 * It does not depend on "Let customers connect their own AI assistant": nothing connects to the store here, the
 * browser's assistant works on the page the visitor has open, in the visitor's own session.
 */
class WebMcpAccess
{
    public function isEnabled(): bool
    {
        return $this->isLicensed() && $this->getSetting('webmcp_enabled') === '1';
    }

    /**
     * The store's word for all assistants ("Assistants may use the customer's cart") holds here too.
     */
    public function mayUseCart(): bool
    {
        return ConfigboxStorefrontMcpHelper::mayUseCart();
    }

    /**
     * The store's own trial tokens of the browsers' makers. They are public: each is bound to a domain.
     *
     * @return list<string>
     */
    public function getTrialTokens(): array
    {
        // What is no token was pasted by mistake and is not put on the page
        return \array_values(\array_unique(\array_filter($this->getWords($this->getSetting('webmcp_trial_tokens')), $this->isTrialToken(...))));
    }

    /**
     * The lines of the settings field that hold something else than tokens, counted from 1. The settings refuse to be
     * saved with them: such a line would be missing on the page without a word.
     *
     * @return list<int>
     */
    public function getLinesWithoutToken(string $trialTokens): array
    {
        $numbers = [];
        foreach (\preg_split('/\r\n|\r|\n/', $trialTokens) ?: [] as $index => $line) {
            $words = $this->getWords($line);
            if (\count(\array_filter($words, $this->isTrialToken(...))) < \count($words)) {
                $numbers[] = $index + 1;
            }
        }

        return $numbers;
    }

    /**
     * Whether it has the form of a token: base64. Whether it is valid for this domain only the browser can tell.
     */
    protected function isTrialToken(string $word): bool
    {
        return \preg_match('~^[A-Za-z0-9+/]{20,}={0,2}$~D', $word) === 1;
    }

    /**
     * @return list<string>
     */
    protected function getWords(string $text): array
    {
        return \preg_split('/\s+/', $text, -1, \PREG_SPLIT_NO_EMPTY) ?: [];
    }

    protected function isLicensed(): bool
    {
        return (bool) ConfigboxLicense::has(ConfigboxLicense::ADDON_AI);
    }

    protected function getSetting(string $name): string
    {
        return Loose::text(CbSettings::getInstance()->get($name, ''));
    }
}
