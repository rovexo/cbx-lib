<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Sales\Shipping\Carriers;

/**
 * A store's account with a carrier: which module talks to it, and with what settings.
 */
class CarrierAccount
{
    /**
     * @param string                $moduleKey CarrierModule::getKey()
     * @param array<string, string> $settings  By the names of the module's fields, secrets readable
     * @param bool                  $test      Whether the carrier's test system is asked
     */
    public function __construct(
        public readonly int $id,
        public readonly string $moduleKey,
        public readonly string $title,
        protected array $settings,
        public readonly bool $test = false,
        public readonly SellingTerms $terms = new SellingTerms(),
        public readonly bool $active = true
    ) {
    }

    public function get(string $name): string
    {
        return \trim($this->settings[$name] ?? '');
    }

    /**
     * @throws CarrierProblem Where the store has not entered it
     */
    public function need(string $name): string
    {
        $value = $this->get($name);

        return ($value !== '') ? $value : throw new CarrierProblem(CarrierProblem::SETTINGS, 'The setting "' . $name . '" is empty.');
    }

    /** @return string Changes with the module, the settings and the test mode; says nothing about them */
    public function getFingerprint(): string
    {
        return \hash('sha256', \json_encode([$this->id, $this->moduleKey, $this->settings, $this->test], \JSON_THROW_ON_ERROR));
    }

    /**
     * @return array<string, mixed> Without the settings: they hold passwords and must not reach a log
     */
    public function __debugInfo(): array
    {
        return ['id' => $this->id, 'moduleKey' => $this->moduleKey, 'title' => $this->title, 'test' => $this->test];
    }
}
