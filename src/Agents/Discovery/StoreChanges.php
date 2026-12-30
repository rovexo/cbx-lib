<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Agents\Discovery;

use KLog;
use Rovexo\CbxCore\Framework\Events\Observers;
use Throwable;

/**
 * Lets the store's observers change a finished document. One that throws, or leaves something else than an array,
 * changes nothing: a program must still be able to read what CBX itself says.
 */
class StoreChanges
{
    /**
     * @param string $event The observer's method gets the document by reference
     * @param array<array-key, mixed> $document
     * @return array<array-key, mixed>
     */
    public function apply(string $event, array $document): array
    {
        $changed = $document;

        try {
            Observers::triggerEvent($event, [&$changed]);
        } catch (Throwable $e) {
            KLog::log('An observer of ' . $event . ' threw, so the document is CBX\'s own. ' . $e->getMessage(), 'error');

            return $document;
        }

        return $this->isDocument($changed) ? $changed : $document;
    }

    protected function isDocument(mixed $changed): bool
    {
        return \is_array($changed);
    }
}
