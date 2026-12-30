<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Sales\Shipping\Carriers;

use Rovexo\CbxCore\Cbx;
use Rovexo\CbxCore\Framework\Autoloader;
use Rovexo\CbxCore\Framework\Data\Row;
use Rovexo\CbxCore\Sales\Shipping\Carriers\Modules\CanadaPostModule;
use Rovexo\CbxCore\Sales\Shipping\Carriers\Modules\EasyPostModule;
use Rovexo\CbxCore\Sales\Shipping\Carriers\Modules\SendcloudModule;
use Rovexo\CbxCore\Sales\Shipping\Carriers\Modules\UspsModule;

/**
 * The carriers the store can have an account with: the core's, and every class a store put into
 * `<customization>/src/Sales/Shipping/Carriers/Modules/` that implements CarrierModule.
 */
class CarrierModules
{
    /** @var list<class-string<CarrierModule>> */
    protected const CORE = [
        UspsModule::class,
        CanadaPostModule::class,
        EasyPostModule::class,
        SendcloudModule::class,
    ];

    /** @var array<string, CarrierModule>|null */
    protected ?array $modules = null;

    /**
     * @return array<string, CarrierModule> By key
     */
    public function getAll(): array
    {
        if ($this->modules === null) {
            $this->modules = [];
            foreach ([...self::CORE, ...$this->getStoreClasses()] as $class) {
                $module = \class_exists($class) ? Cbx::get($class) : null;
                if ($module instanceof CarrierModule) {
                    $this->modules[$module->getKey()] = $module;
                }
            }
        }

        return $this->modules;
    }

    public function find(string $key): ?CarrierModule
    {
        return $this->getAll()[$key] ?? null;
    }

    /**
     * @return array<string, string> Key => title, for the back office's list
     */
    public function getChoices(): array
    {
        return \array_map(static fn (CarrierModule $module): string => $module->getTitle(), $this->getAll());
    }

    /**
     * What a store still has to enter for an account.
     *
     * @param callable(string): string $getSetting The value of a setting
     * @return list<string> The labels of the empty required fields
     */
    public function getMissing(string $key, callable $getSetting): array
    {
        $missing = [];
        foreach ($this->find($key)?->getConfigFields() ?? [] as $field) {
            $row = new Row($field);
            if ($row->bool('required') && \trim($getSetting($row->string('name'))) === '') {
                $missing[] = $row->string('label');
            }
        }

        return $missing;
    }

    /**
     * @return list<string> The names of the settings two accounts of a module differ in
     */
    public function getChanged(string $key, CarrierAccount $one, CarrierAccount $other): array
    {
        $changed = [];
        foreach ($this->find($key)?->getConfigFields() ?? [] as $field) {
            $name = (new Row($field))->string('name');
            if ($one->get($name) !== $other->get($name)) {
                $changed[] = $name;
            }
        }

        return $changed;
    }

    /**
     * Adds a module for this request (a plugin, a test).
     */
    public function add(CarrierModule $module): void
    {
        $this->modules = [$module->getKey() => $module] + $this->getAll();
    }

    /**
     * @return list<string>
     */
    protected function getStoreClasses(): array
    {
        $dir = Autoloader::getCustomDir();
        $files = ($dir !== '') ? \glob($dir . '/Sales/Shipping/Carriers/Modules/*.php') : [];

        $classes = [];
        foreach (($files !== false) ? $files : [] as $file) {
            $classes[] = Autoloader::CUSTOM_PREFIX . 'Sales\\Shipping\\Carriers\\Modules\\' . \basename($file, '.php');
        }
        \sort($classes);

        return $classes;
    }
}
