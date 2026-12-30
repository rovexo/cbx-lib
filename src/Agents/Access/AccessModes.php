<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Agents\Access;

use KText;
use Rovexo\CbxCore\Framework\Compat\LegacyName;

/**
 * What a level of the cascade can say about AI agents: always allowed, on request, not allowed - or, below the
 * store, "as the level above".
 *
 * The cascade (AccessCascade) reads the store's setting for the kind of account, the customer group, the
 * company and the person; each stores one of these words.
 */
class AccessModes
{
    public const EVERYONE = 'everyone';

    /** Not until a request is approved; approving sets the person's own level to EVERYONE */
    public const ON_REQUEST = 'on_request';

    public const NONE = 'none';

    /** Below the store: says nothing, the level above decides */
    public const INHERIT = 'inherit';

    /** What the person's own level stored before the cascade: read as the word of today */
    protected const FORMER_WORDS = ['default' => self::INHERIT, 'enabled' => self::EVERYONE, 'blocked' => self::NONE];

    /**
     * @return array<string, string> Mode => label
     */
    #[LegacyName('ConfigboxAgentAccess::getModes')]
    public function getLabels(): array
    {
        return [
            self::EVERYONE => KText::_('AGENT_ACCESS_MODE_ALWAYS', 'Always allowed'),
            self::ON_REQUEST => KText::_('AGENT_MODE_ON_REQUEST', 'On request'),
            self::NONE => KText::_('AGENT_ACCESS_MODE_NONE', 'Not allowed'),
        ];
    }

    /**
     * @return array<string, string> What a level below the store can be set to => label
     */
    #[LegacyName('ConfigboxAgentAccess::getOverrideChoices')]
    public function getOverrideChoices(): array
    {
        return [self::INHERIT => KText::_('AGENT_OVERRIDE_INHERIT', 'As the level above')] + $this->getLabels();
    }

    /**
     * @return bool Whether the word is a mode (INHERIT is none: it says nothing)
     */
    public function has(string $mode): bool
    {
        return \array_key_exists($mode, $this->getLabels());
    }

    /**
     * What a level below the store says, as one of the four words. Anything else - nothing stored, a typo, a
     * word of a later version - says nothing: the level above decides. It never becomes a permission.
     *
     * @param string $value As stored or posted
     * @return string INHERIT or a mode
     */
    #[LegacyName('ConfigboxAgentAccess::normaliseOverride')]
    public function normalise(string $value): string
    {
        if (isset(self::FORMER_WORDS[$value])) {
            return self::FORMER_WORDS[$value];
        }

        return $this->has($value) ? $value : self::INHERIT;
    }
}
