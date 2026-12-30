<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Framework\Commands;

use ConfigboxCliHelper;
use Rovexo\CbxCore\Framework\Console\Command;
use Rovexo\CbxCore\Framework\Console\Description;
use Rovexo\CbxCore\Framework\Console\Input;
use Rovexo\CbxCore\Framework\Console\Output;

/**
 * Clears every cache of CBX.
 */
class CacheClearCommand extends Command
{
    public static function describe(): Description
    {
        return Description::of('configbox:cache:clear', 'Clear every CBX cache (calculations, translations, product and pricing data)')
            ->needs('system:manage')
            ->help(<<<'HELP'
The <info>%command.name%</info> command clears every CBX cache (calculations, translations, answer/pricing/product data and the assignment maps). Caches rebuild lazily on next access, so there is nothing to warm afterwards.

  <info>%command.full_name%</info>

Note on APCu: if the web server uses APCu but <comment>apc.enable_cli</comment> is off, a CLI run clears only the file cache — the web server's APCu entries live in a separate memory space this process cannot reach. The command warns when it detects this; reload PHP-FPM/the web server (or set apc.enable_cli=1) to drop the web APCu cache.

Exit codes:
  <info>0</info>  the caches are cleared
  <info>1</info>  the cache could not be cleared, or a mistyped option or a missing argument
HELP);
    }

    public function run(Input $input, Output $output): int
    {
        $output->title('CBX — Clear Cache');

        $result = ConfigboxCliHelper::clearCache();
        $output->lines(ConfigboxCliHelper::describeCacheResult($result));

        return $result['cleared'] ? self::DONE : self::FAILED;
    }
}
