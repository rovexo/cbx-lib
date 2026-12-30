<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Framework\Mvc\Tasks;

use KRequest;
use Rovexo\CbxCore\Framework\Errors\NotFoundException;
use Rovexo\CbxCore\Framework\Mvc\Controller;
use Rovexo\CbxCore\Framework\Mvc\Model;
use Rovexo\CbxCore\Framework\Texts\Languages;

/**
 * Which records a request is about, and what it leaves unsaid about them.
 */
class RequestedRecords
{
    /**
     * @param Model|null $model The controller's
     * @return Model
     * @throws NotFoundException 404 for a controller without records
     */
    public function needModel(?object $model): object
    {
        return $model ?? throw new NotFoundException('This controller has no records: getDefaultModel() gives no model.', 404);
    }

    /**
     * From `ids` (comma-separated, the back office's lists), `id` (one record) or the old `cid` (one, or a list
     * `cid[]=12`).
     *
     * @return list<int> Without zeros: a stray comma ("1,,2") names no record
     */
    public function getIds(): array
    {
        $ids = KRequest::getString('ids');

        if (!empty($ids)) {
            return $this->toIds(\explode(',', (string) $ids));
        }

        $id = (int) KRequest::getInt('id');
        $older = KRequest::getVar('cid', null);

        if ($id === 0 && \is_array($older)) {
            return $this->toIds($older);
        }

        return $this->toIds([$id !== 0 ? $id : KRequest::getInt('cid')]);
    }

    /**
     * @return string|null Null for a language that is not active; empty when the request names none
     */
    public function getLanguageTag(): ?string
    {
        $tag = (string) KRequest::getString('language', '');

        return $tag === '' || \in_array($tag, Languages::getActiveLanguageTags(), true) ? $tag : null;
    }

    /**
     * @return array{start: int, limit: int}
     */
    public function getPage(): array
    {
        $limit = (int) KRequest::getInt('limit', Controller::RECORDS_DEFAULT_LIMIT);

        return [
            'start' => \max(0, (int) KRequest::getInt('offset', 0)),
            'limit' => \max(1, \min(Controller::RECORDS_MAX_LIMIT, $limit)),
        ];
    }

    /**
     * Fills in the fields that an update did not send from the record as it stands: not sent means unchanged. A field
     * that was sent wins, also an empty one. A new record is left alone, its defaults are right.
     *
     * A field reads its default when it finds nothing. A form sends all fields; a client that sends `{"title": ...}`
     * would empty the others.
     *
     * @param Model $model
     */
    public function fillUnsent(object $model): void
    {
        $id = (int) KRequest::getInt($model->getTableKey(), 0);
        $record = $id !== 0 ? $model->getRecord($id) : null;

        if (!$record) {
            return;
        }

        $properties = $model->getProperties();

        // The record has a translatable field's text of each language besides the plain columns
        foreach (\get_object_vars($record) as $name => $value) {
            $property = $properties[$name] ?? null;

            // Checkboxes without a tick send only their marker: filled in, unticking all would never be stored
            if (KRequest::getVar($name, null) !== null || $property?->isInRequest()) {
                continue;
            }

            if (\is_scalar($value) || \is_array($value) || $value === null) {
                // As the request is read: a stored 5.000 is 5,000 for a German admin
                KRequest::setVar($name, $property !== null ? $property->getStoredValueAsRequestValue($value) : $value);
            }
        }
    }

    /**
     * @param array<mixed> $values A list inside the list is no id
     * @return list<int>
     */
    protected function toIds(array $values): array
    {
        return \array_values(\array_filter(\array_map(static fn (mixed $value): int => \is_scalar($value) ? (int) $value : 0, $values)));
    }
}
