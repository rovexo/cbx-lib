<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Framework\Mvc\Tasks;

use ConfigboxApiRecord;
use ConfigboxApiResponse;
use KRequest;
use KText;
use Rovexo\CbxCore\Framework\Mvc\Model;

/**
 * What the record tasks answer: always data, and the HTTP status says how it went. No task renders a list or names the
 * page to go to; whoever asked knows that.
 */
class RecordAnswers
{
    public function __construct(protected RequestedRecords $requested)
    {
    }

    /**
     * The record as the model has it, without the fields that are not for the API.
     *
     * @param Model $model
     */
    public function one(object $model, int $id): ConfigboxApiResponse
    {
        $languageTag = $this->requested->getLanguageTag();

        if ($languageTag === null) {
            return $this->unknownLanguage();
        }

        $record = $model->getRecord($id, $languageTag);

        return $record
            ? ConfigboxApiResponse::ok(['record' => ConfigboxApiRecord::project($model, $record)])
            : ConfigboxApiResponse::notFound('RECORD_NOT_FOUND', KText::sprintf('No record found with id %s.', $id));
    }

    /**
     * A page of records, always as `{items, total, offset, limit}`; `total` counts those on other pages, too. The
     * filters have the names of the back office's lists.
     *
     * @param Model $model
     */
    public function many(object $model): ConfigboxApiResponse
    {
        $languageTag = $this->requested->getLanguageTag();

        if ($languageTag === null) {
            return $this->unknownLanguage();
        }

        $page = $this->requested->getPage();
        $filters = KRequest::getArray('filters', []);
        $records = $model->getRecords($filters, $page, [], $languageTag);

        return ConfigboxApiResponse::ok([
            'items' => \is_array($records) ? ConfigboxApiRecord::projectMany($model, $records) : [],
            'total' => (int) $model->getRecords($filters, [], [], $languageTag, true),
            'offset' => $page['start'],
            'limit' => $page['limit'],
        ]);
    }

    /**
     * 201 for a new record, 200 for a changed one.
     *
     * @param Model $model
     * @param array{id: int|string|null, wasInsert: bool, notices: array<mixed>, ...} $result Of the store pipeline; the
     *        id is 0 for a model that stores a set of rows
     */
    public function stored(object $model, array $result): ConfigboxApiResponse
    {
        $id = (int) $result['id'];
        $isNew = (bool) $result['wasInsert'];

        if ($id !== 0) {
            $model->forgetRecord($id);
        }

        $data = ['id' => $id, 'wasInsert' => $isNew, 'record' => $id !== 0 ? $model->getRecord($id) : null];
        $answer = $isNew ? ConfigboxApiResponse::created($data) : ConfigboxApiResponse::ok($data);

        if ($result['notices']) {
            $answer->addMeta('notices', $result['notices']);
        }

        return $answer->addMeta('feedback', KText::_('Record saved.'));
    }

    /**
     * @param string $text What to select, translated
     */
    public function nothingSelected(string $text, string $code = 'NO_RECORDS_SELECTED'): ConfigboxApiResponse
    {
        return ConfigboxApiResponse::badRequest($code, $text);
    }

    protected function unknownLanguage(): ConfigboxApiResponse
    {
        return ConfigboxApiResponse::badRequest('UNKNOWN_LANGUAGE', KText::sprintf('Language "%s" is not active on this store.', KRequest::getString('language', '')));
    }
}
