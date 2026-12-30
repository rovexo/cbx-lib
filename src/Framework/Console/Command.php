<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Framework\Console;

/**
 * One command of the console, written once for every host. Joomla's console, bin/magento and WP-CLI each run it
 * through an adapter (Symfony\..., WpCli\...); the class knows none of them.
 *
 *     class ImportStockCommand extends Command
 *     {
 *         public static function describe(): Description { return Description::of('cbx:stock:import', '...'); }
 *
 *         public function __construct(protected StockRecords $stock) {}
 *
 *         public function run(Input $input, Output $output): int { ...; return self::DONE; }
 *     }
 *
 * TWO MOMENTS. describe() is asked before CBX has started, on every call of the console, to list the commands and to
 * show their help. The object is made once CBX has started and the command may run; its constructor is filled in by
 * the container.
 *
 * A STORE replaces a command with a class of the same path in its customization folder
 * (`CbxCustom\Catalog\Commands\ProductExportCommand`) and adds one with a class in `src/Commands/`
 * (`CbxCustom\Commands\ImportStockCommand`).
 */
abstract class Command
{
    public const DONE = 0;
    public const FAILED = 1;
    /** The licence does not include what the command needs. Some commands use it for something of their own. */
    public const ADDON_MISSING = 2;
    /** The key does not hold what the command needs */
    public const KEY_REFUSED = 3;

    /**
     * What the command is called and what it takes. Nothing but this class can be counted on: CBX has not started.
     */
    abstract public static function describe(): Description;

    /**
     * @return int The exit code, which scripts and scheduled jobs read
     */
    abstract public function run(Input $input, Output $output): int;
}
