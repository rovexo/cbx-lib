<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Sales\Delivery;

use Rovexo\CbxCore\Cbx;
use Rovexo\CbxCore\Framework\Autoloader;
use Rovexo\CbxCore\Sales\Shipping\Carriers\CarrierDeliveryOptions;

/**
 * The kinds of delivery options: the store's shipping methods, its carriers' live prices, and every class a store put into
 * `<customization>/src/Sales/Delivery/Sources/` (namespace `CbxCustom\Sales\Delivery\Sources`) that implements
 * DeliveryOptionSource.
 */
class DeliverySources
{
    /** @var list<DeliveryOptionSource>|null */
    protected ?array $sources = null;

    public function __construct(protected ShippingMethodOptions $shippingMethods, protected CarrierDeliveryOptions $carriers)
    {
    }

    /**
     * @return list<DeliveryOptionSource> The store's shipping methods first, the carriers' live prices, then the store's own kinds by file name
     */
    public function getSources(): array
    {
        if ($this->sources !== null) {
            return $this->sources;
        }

        $this->sources = [$this->shippingMethods, $this->carriers];

        foreach ($this->getStoreClasses() as $class) {
            $source = \class_exists($class) ? Cbx::get($class) : null;
            if ($source instanceof DeliveryOptionSource) {
                $this->sources[] = $source;
            }
        }

        return $this->sources;
    }

    /**
     * Adds a kind for this request (a plugin, a test).
     */
    public function add(DeliveryOptionSource $source): void
    {
        $this->sources = [...$this->getSources(), $source];
    }

    /**
     * @return list<class-string|string> The classes of the store's own kinds
     */
    protected function getStoreClasses(): array
    {
        $dir = Autoloader::getCustomDir();
        $files = ($dir !== '' && \is_dir($dir . '/Sales/Delivery/Sources')) ? \glob($dir . '/Sales/Delivery/Sources/*.php') : [];

        $classes = [];
        foreach (($files !== false) ? $files : [] as $file) {
            $classes[] = Autoloader::CUSTOM_PREFIX . 'Sales\\Delivery\\Sources\\' . \basename($file, '.php');
        }
        \sort($classes);

        return $classes;
    }
}
