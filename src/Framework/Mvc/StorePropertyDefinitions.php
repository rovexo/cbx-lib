<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Framework\Mvc;

use KLog;
use Rovexo\CbxCore\Framework\Compat\OldStyleUse;
use Rovexo\CbxCore\Framework\Platform\Paths;
use Throwable;

/**
 * The fields a store adds to a model or changes in it: `<customization>/model_property_customization/<model>.php` with
 * a function `customPropertyDefinitions<Model>()`.
 */
class StorePropertyDefinitions
{
    public const FOLDER = 'model_property_customization';

    public function __construct(protected Paths $paths, protected OldStyleUse $oldStyleUse)
    {
    }

    /**
     * Never stops a model: a function that fails is logged, and its fields are missing.
     *
     * @param string             $base    The name of the model's own file
     * @param array<int, string> $aliases Names from before the model was renamed or merged. A field that several files
     *                                    define is the one of the first
     * @return array<string, array<string, mixed>> Property name => definition
     */
    public function get(Model $model, string $base, array $aliases): array
    {
        $definitions = [];

        foreach ([$base, ...\array_values($aliases)] as $name) {
            $found = $this->read($model, $name);

            if ($found === null) {
                continue;
            }

            // The file that only kept the old prefix was written for this very model. One of another model that was
            // merged into this one has to be adapted
            $isAnotherModels = $name !== $base && $name !== 'admin' . $base;

            if ($name !== $base) {
                $this->note($name, $base, $isAnotherModels);
            }

            $definitions += $isAnotherModels ? $model->normaliseLegacyCustomPropertyDefinitions($found, $name) : $found;
        }

        return $definitions;
    }

    /**
     * @return array<string, array<string, mixed>>|null Null without a file, a function or an answer
     */
    protected function read(Model $model, string $name): ?array
    {
        $path = $this->getPath($name);

        if (!\is_file($path)) {
            return null;
        }

        include_once $path;

        $function = $this->getFunction($name);

        if (!\function_exists($function)) {
            return null;
        }

        try {
            $definitions = $function();
        } catch (Throwable $error) {
            KLog::log('Skipping customization function "' . $function . '" for model "' . $model::class . '" - it errored (likely references something removed by a core refactor): ' . $error->getMessage(), 'error');

            return null;
        }

        /** @var array<string, array<string, mixed>>|null */
        return \is_array($definitions) ? $definitions : null;
    }

    protected function note(string $name, string $base, bool $isAdapted): void
    {
        try {
            $this->oldStyleUse->notePropertyFile($this->getPath($name), $this->getFunction($name), $base, $isAdapted);
        } catch (Throwable) {
            // The log of old-style use never stops a model
        }
    }

    protected function getPath(string $name): string
    {
        return $this->paths->getDirCustomization() . '/' . self::FOLDER . '/' . $name . '.php';
    }

    protected function getFunction(string $name): string
    {
        return 'customPropertyDefinitions' . \ucfirst($name);
    }
}
