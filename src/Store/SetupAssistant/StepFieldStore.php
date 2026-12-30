<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Store\SetupAssistant;

use CbSettings;
use ConfigboxEntityApiHelper;
use KenedoModel;
use KenedoProperty;
use KenedoSystemException;
use KenedoValidationException;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Http\CurrentRequest;
use Rovexo\CbxCore\Framework\Http\Request;

/**
 * Stores a step's fields - the Settings screen's pipeline.
 *
 * A store replaces this class with `CbxCustom\Store\SetupAssistant\StepFieldStore`.
 */
class StepFieldStore
{
    public function __construct(protected CurrentRequest $currentRequest, protected ChatAssistantSettings $chatAssistant)
    {
    }

    /**
     * Stores the named fields of one record from the request, the way the Settings screen stores them: every other
     * field of the record is put into the request from the stored record first (so it is stored unchanged, whatever
     * the request carries for it), then the model reads the request and the shared store pipeline prepares,
     * validates and stores. Afterwards the request is as it was: whatever is stored next in the same request
     * does not find this record's values in it.
     *
     * @param array<array-key, mixed> $fields
     * @param array<array-key, mixed> $drawnHere fields among $fields that the step draws itself and the Settings
     *                                           form leaves out ('invisible' - like the country step's
     *                                           buyer_types): stored although invisible
     * @throws KenedoValidationException|KenedoSystemException
     */
    #[LegacyName('ConfigboxSetupAssistant::storeFields')]
    public function store(string $modelName, int $recordId, array $fields, array $drawnHere = []): void
    {
        $model = $this->getModel($modelName);
        $existing = $model->getRecord($recordId);

        if (!$existing) {
            throw new KenedoSystemException('Setup assistant: record ' . $recordId . ' of ' . $modelName . ' not found.');
        }

        // A field the step does not show (invisible on this store, like oss_mode once the Yes/No oss_registered took
        // over) keeps its stored value, as on the Settings screen.
        $properties = $model->getProperties();

        $fields = \array_filter($fields, static function ($field) use ($properties, $drawnHere): bool {
            return !(\is_string($field) || \is_int($field)) || !isset($properties[$field]) || $properties[$field]->isVisible() || \in_array($field, $drawnHere, true);
        });

        $own = \array_flip(StepValues::texts($fields));
        $request = $this->currentRequest->get();
        $before = $request->getSnapshot();

        try {
            $this->putStoredValuesInRequest($request, $existing, $properties, $own);
            $request->set($model->getTableKey(), $recordId);
            $this->runStorePipeline($model, $model->getDataFromRequest());
        } finally {
            $request->restoreSnapshot($before);
        }

        // The answer tells the step's state right away, and checks read settings through CbSettings - which
        // this request loaded before the save, so a step just completed still read "This is still missing".
        $this->reloadSettings();
        $this->chatAssistant->forget();
    }

    /**
     * @param array<array-key, KenedoProperty> $properties
     * @param array<array-key, mixed> $own The step's own fields, by name: what was posted for them stays
     */
    protected function putStoredValuesInRequest(Request $request, object $existing, array $properties, array $own): void
    {
        foreach (\get_object_vars($existing) as $key => $value) {
            // A field of the step, or one of its per-language keys (title-de-DE): what was posted counts.
            $base = (string) \preg_replace('/[-_][a-z]{2}[-_][A-Z]{2}$/', '', $key);
            if (isset($own[$key]) || isset($own[$base])) {
                continue;
            }
            if (\is_scalar($value) || \is_array($value) || $value === null) {
                // In the notation the request is read in (a stored 5.000 is 5,000 for a German admin)
                $request->set($key, isset($properties[$key]) ? $properties[$key]->getStoredValueAsRequestValue($value) : $value);
            }
        }
    }

    /**
     * Puts a value into the request, for a field store() takes from there.
     */
    public function setPosted(string $field, mixed $value): void
    {
        $this->currentRequest->get()->set($field, $value);
    }

    /**
     * @return KenedoModel The model that stores the record
     */
    protected function getModel(string $modelName): KenedoModel
    {
        return KenedoModel::getModel($modelName);
    }

    /**
     * Prepares, validates and stores, the way every screen and the API do.
     *
     * @throws KenedoValidationException|KenedoSystemException
     */
    protected function runStorePipeline(KenedoModel $model, object $data): void
    {
        ConfigboxEntityApiHelper::runStorePipeline($model, $data);
    }

    protected function reloadSettings(): void
    {
        CbSettings::reload();
    }
}
