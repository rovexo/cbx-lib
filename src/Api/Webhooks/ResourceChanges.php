<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Api\Webhooks;

use Rovexo\CbxCore\Framework\Compat\LegacyName;

/**
 * What changed between two pictures of one resource, for the `changes` of an event.
 *
 * A store replaces this class with `CbxCustom\Api\Webhooks\ResourceChanges`.
 */
class ResourceChanges
{
    /**
     * @param mixed                  $before The resource before the change; what is no list has no changes
     * @param mixed                  $after  The resource after it
     * @param array<array-key, mixed> $ignore Keys that change with every write (updatedAt)
     * @return array<array-key, array{0: mixed, 1: mixed}> field => [from, to]
     */
    #[LegacyName('ConfigboxWebhookEvents::diff')]
    public function diff(mixed $before, mixed $after, array $ignore = ['updatedAt']): array
    {
        $changes = [];

        if (!\is_array($before) || !\is_array($after)) {
            return $changes;
        }

        foreach ($after as $key => $value) {
            if (\in_array($key, $ignore, true)) {
                continue;
            }

            $old = \array_key_exists($key, $before) ? $before[$key] : null;

            if ($old !== $value) {
                $changes[$key] = [$old, $value];
            }
        }

        return $changes;
    }
}
