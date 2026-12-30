<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Framework\Platform;

/**
 * What the Urls of a host may implement as well: a path at which programs outside reach a controller's task, for as long
 * as they like (a payment provider with its messages). Urls::getEndpointUrl() is for the scripts of the page that asks.
 *
 * A host whose Urls do not implement it takes such a request at its index.php
 * (index.php?option=com_configbox&controller=...): programs have stored that address.
 */
interface LastingEndpoints
{
    /**
     * The path below the site's own address, the same from the storefront, the back office and the console and in
     * every language.
     *
     * @return string With a slash at its start, without a query; '' for the address with index.php
     */
    public function getLastingEndpointPath(string $controllerName, string $taskName): string;
}
