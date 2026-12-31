<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Access;

use KLog;
use Rovexo\CbxCore\Framework\Mvc\Controller;
use Rovexo\CbxCore\Framework\Mvc\Controllers;
use Throwable;

/**
 * Takes the entries out of a menu of the back office that lead to a screen whoever is signed in may not open.
 *
 * An entry names its screen with `controller`. One that leads somewhere else says what it needs with `permission`
 * (`settings:manage`, or a list any one of which is enough). `capability` is the name from before 4.2 and still read.
 */
class MenuFilter
{
    /** @var array<string, list<string>> The words of before 4.2 */
    public const CAPABILITIES = [
        'settings' => ['settings:manage'],
        'approvals' => [Permissions::CUSTOMERS_APPROVE, Permissions::ORDERS_APPROVE],
        'recommendations' => ['conversations:view'],
        'price_quotes' => [Permissions::QUOTES_PRICE],
    ];

    public function __construct(
        protected AccessCheck $access,
        protected TaskPermissionGate $gate,
        protected ScreenPermissions $screens,
        protected Controllers $controllers,
    ) {
    }

    /**
     * @param array<array-key, mixed> $sections As Store\BackOffice\Menu\CoreMenu gives them
     * @return array<array-key, mixed>
     */
    public function filterSections(array $sections): array
    {
        foreach ($sections as $sectionId => $section) {
            if (\is_array($section) && isset($section['items']) && \is_array($section['items'])) {
                $section['items'] = $this->filterItems($section['items']);
                $sections[$sectionId] = $section;
            }
        }

        return $sections;
    }

    /**
     * Whether whoever is signed in may open a screen.
     */
    public function mayOpen(string $controllerName): bool
    {
        return $this->gate->mayOpen($controllerName);
    }

    /**
     * @param array<array-key, mixed> $items
     * @return array<array-key, mixed>
     */
    protected function filterItems(array $items): array
    {
        $kept = [];

        foreach ($items as $id => $item) {
            if (\is_array($item)) {
                if (!$this->mayUse($item)) {
                    continue;
                }

                if (isset($item['children']) && \is_array($item['children'])) {
                    $item['children'] = $this->filterItems($item['children']);
                }
            }

            $kept[$id] = $item;
        }

        return $kept;
    }

    /**
     * @param array<array-key, mixed> $item
     */
    protected function mayUse(array $item): bool
    {
        $needed = \array_values(\array_filter((array) ($item['permission'] ?? []), 'is_string'));
        $capability = $item['capability'] ?? '';

        if (\is_string($capability) && $capability !== '') {
            // A word nobody knows closes the entry
            $needed = self::CAPABILITIES[$capability] ?? [$capability];
        }

        if ($needed !== [] && !$this->access->mayAnyOf($needed)) {
            return false;
        }

        $controller = $item['controller'] ?? '';

        return !\is_string($controller) || $controller === '' || $this->mayOpen($controller) || $this->isOpenByItsController($controller);
    }

    /**
     * An entry of the store whose screen is in no list: its controller names the area (getPermissionArea()), so the
     * controller is asked whether it would show the screen. For the entry only, it opens nothing.
     */
    protected function isOpenByItsController(string $controllerName): bool
    {
        if ($this->screens->getForTask($controllerName, 'display', false, '', []) !== null) {
            return false;
        }

        try {
            $class = $this->controllers->getClassName('com_configbox', $controllerName);

            if (!$this->controllers->exists($class)) {
                return false;
            }

            $controller = $this->controllers->get($class);

            return $controller instanceof Controller && $controller->mayRunTask('display');
        } catch (Throwable $e) {
            KLog::log('Permissions: the controller "' . $controllerName . '" could not be asked for its area: ' . $e->getMessage(), 'error');

            return false;
        }
    }
}
