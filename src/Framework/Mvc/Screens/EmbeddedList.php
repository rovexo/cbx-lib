<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Framework\Mvc\Screens;

use KRequest;
use Rovexo\CbxCore\Framework\Compat\NewNames;
use Rovexo\CbxCore\Framework\Mvc\ClassLocator;
use Rovexo\CbxCore\Framework\Mvc\Model;
use Throwable;

/**
 * A list inside a form: the field (type `childentries`) it belongs to.
 *
 * Only the two names travel with the page, from the template or, when the list is loaded again, in the request. What
 * the list shows is read from the model's definition each time.
 */
class EmbeddedList
{
    public function __construct(protected ClassLocator $locator)
    {
    }

    /**
     * The model of the form, by today's name. The name from before the namespaces is understood too: a page that was
     * open during an update sends it, and a store's copy of the template may set it.
     *
     * @param string $given What the template said, empty when the list is loaded again
     * @return string Empty: the list is not inside a form
     */
    public function getModelName(string $given): string
    {
        $name = $given !== '' ? $given : (string) \preg_replace('/[^A-Za-z0-9_\\\\]/', '', (string) KRequest::getString('ownerModel', ''));

        return $name === '' ? '' : NewNames::ofCore($name);
    }

    /**
     * @param string $given What the template said, empty when the list is loaded again
     */
    public function getPropertyName(string $given): string
    {
        return $given !== '' ? $given : (string) \preg_replace('/[^A-Za-z0-9_]/', '', (string) KRequest::getString('ownerProperty', ''));
    }

    /**
     * @return array<string, mixed>|null Null: there is no such field, or it is of another type
     */
    public function getDefinition(string $modelName, string $propertyName): ?array
    {
        // Only model classes: the name may come from a request
        if ($modelName === '' || $propertyName === '' || !$this->locator->isModelName($modelName)) {
            return null;
        }

        try {
            $model = Model::getModel($modelName);
        } catch (Throwable) {
            return null;
        }

        /** @var mixed $model A store's class need not extend KenedoModel */
        if (!$model instanceof Model) {
            return null;
        }

        $definition = $model->getEffectivePropertyDefinitions()[$propertyName] ?? null;

        return \is_array($definition) && ($definition['type'] ?? '') === 'childentries' ? $definition : null;
    }

    /**
     * @param array<string, mixed>|null $definition As getDefinition() gives it
     * @param string                    $switch     The setting that asks for the text to be in the list's toolbar
     * @param string                    $text       The setting that has the text
     */
    public function getText(?array $definition, string $switch, string $text): string
    {
        $value = empty($definition[$switch]) ? '' : ($definition[$text] ?? '');

        return \is_scalar($value) ? (string) $value : '';
    }
}
