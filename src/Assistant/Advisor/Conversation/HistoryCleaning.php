<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Assistant\Advisor\Conversation;

use Rovexo\CbxCore\Assistant\Advisor\Tools\Loose;
use Rovexo\CbxCore\Framework\Compat\LegacyName;

/**
 * The conversation so far, as the model's API accepts it.
 */
class HistoryCleaning
{
    /** The most rounds of tool calls one visitor message may take */
    public const MAX_TOOL_ROUNDS = 8;

    /** The most messages of the conversation that are sent */
    public const MAX_HISTORY_MESSAGES = 16;

    /** The most bytes of one message that are sent */
    public const MAX_MESSAGE_CHARS = 4000;

    /**
     * History as the API accepts it: user/assistant roles alternating or not (the API tolerates
     * repeats), string content, capped in count and per-message size.
     *
     * @param array<array-key, mixed> $history
     * @return list<array{role: string, content: string}>
     */
    #[LegacyName('ConfigboxChatAdvisorHelper::sanitizeHistory')]
    public function clean(array $history): array
    {
        $messages = [];

        foreach ($history as $message) {
            if (!\is_array($message) || empty($message['role']) || !isset($message['content'])) {
                continue;
            }

            $role = $message['role'];

            if ($role !== 'user' && $role !== 'assistant') {
                continue;
            }

            $content = \trim(Loose::text($message['content']));

            if ($content === '') {
                continue;
            }

            if (\strlen($content) > self::MAX_MESSAGE_CHARS) {
                $content = \substr($content, 0, self::MAX_MESSAGE_CHARS);
            }

            $messages[] = ['role' => $role, 'content' => $content];
        }

        return \array_slice($messages, -self::MAX_HISTORY_MESSAGES);
    }
}
