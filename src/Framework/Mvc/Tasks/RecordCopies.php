<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Framework\Mvc\Tasks;

use KenedoPlatform;
use KLog;
use KText;
use Rovexo\CbxCore\Framework\Errors\NotFoundException;
use Rovexo\CbxCore\Framework\Mvc\Model;
use Rovexo\CbxCore\Framework\Texts\Languages;
use Throwable;

/**
 * Copies records with all that belongs to them: all of them, or none.
 */
class RecordCopies
{
    /**
     * @param Model $model
     * @param list<int> $ids
     * @param string $startedBy For the log
     * @return list<int|string> The ids of the copies
     * @throws Throwable what stopped a copy; nothing is copied then
     */
    public function copy(object $model, array $ids, string $startedBy): array
    {
        KLog::log('"' . $startedBy . '" copies ' . \implode(', ', $ids) . ', in a transaction. ' . KLog::time('ModelCopyMethod'), 'custom_copying');

        $database = KenedoPlatform::getDb();
        $database->startTransaction();

        try {
            $copies = \array_map(fn (int $id): int|string => $this->copyOne($model, $id), $ids);
            $database->commitTransaction();
        } catch (Throwable $error) {
            KLog::log('"' . $startedBy . '" takes the copies back: ' . $error->getMessage(), 'custom_copying');
            $database->rollbackTransaction();

            throw $error;
        }

        KLog::log('"' . $startedBy . '" is done copying.', 'custom_copying');

        return $copies;
    }

    /**
     * @param Model $model
     */
    protected function copyOne(object $model, int $id): int|string
    {
        $record = $model->getRecord($id);

        if (!$record) {
            throw new NotFoundException(KText::sprintf('There is no record with ID %s to copy.', $id));
        }

        $this->markAsCopy($record);

        // Which old id became which new one: of this record's copy, not of the one before
        Model::$copyIds = [];

        return $model->copy($record);
    }

    /** " (Copy)" behind the title, or the name, in each language */
    protected function markAsCopy(object $record): void
    {
        foreach (Languages::getActiveLanguageTags() as $tag) {
            foreach (['title-' . $tag, 'name-' . $tag] as $field) {
                if (!empty($record->$field)) {
                    $record->$field .= ' (' . KText::_('COPY_NOUN') . ')';

                    break;
                }
            }
        }
    }
}
