<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Framework\Platform\Standalone;

/**
 * The page around the answer to this request: what CBX put into its head. StandaloneDocument fills it in,
 * StandaloneDelivery writes it.
 */
class StandalonePage
{
    public string $title = '';

    public string $baseUrl = '';

    public string $canonicalUrl = '';

    /** @var list<array{relation: string, url: string, type: string}> Other links of the head */
    public array $headLinks = [];

    /** @var array<string, string> Name => content */
    public array $metaTags = [];

    /** @var list<string> */
    public array $generators = [];

    /** @var array<string, string> Address => media */
    public array $stylesheets = [];

    /** @var list<string> */
    public array $styles = [];

    /** @var array<string, array{type: string, defer: bool, async: bool}> By their address */
    public array $scripts = [];

    /** @var list<string> */
    public array $headCode = [];

    /** @var list<string> */
    public array $bodyCode = [];
}
