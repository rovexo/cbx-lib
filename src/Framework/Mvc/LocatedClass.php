<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Framework\Mvc;

/**
 * What the class locator found for a name: which controller, model or view class it means.
 *
 * @see ClassLocator
 */
class LocatedClass
{
    /**
     * @param string $kind One of ClassLocator::CONTROLLER, MODEL, VIEW
     * @param string $slug The short name (`adminproducts`), in lower case
     * @param string $component The component, e.g. `com_configbox`
     * @param string $name The name the class is known by to callers: the name from before the namespaces where it
     *                     has one (the factories keep their objects under it and hand it to a view), else the class
     * @param string $class The component's class, or the store's own class
     * @param string $home For a view: the path of `views/<slug>/view.html.php`, whose folder holds the templates
     *                     (the file itself need not be there). For a controller or model: '' or the old-style file
     * @param bool $moved Whether the class is one of the component's that moved under the namespace
     */
    public function __construct(
        public string $kind,
        public string $slug,
        public string $component,
        public string $name,
        public string $class,
        public string $home,
        public bool $moved
    ) {
    }
}
