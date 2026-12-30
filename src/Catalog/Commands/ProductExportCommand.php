<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Catalog\Commands;

use ConfigboxCliHelper;
use ConfigboxProductTransferHelper;
use Rovexo\CbxCore\Framework\Console\Command;
use Rovexo\CbxCore\Framework\Console\CommandLine;
use Rovexo\CbxCore\Framework\Console\Description;
use Rovexo\CbxCore\Framework\Console\Input;
use Rovexo\CbxCore\Framework\Console\Output;
use Rovexo\CbxCore\Framework\Console\WrongInput;
use Rovexo\CbxCore\Framework\Errors\FrameworkException;
use Rovexo\CbxCore\Framework\Errors\ValidationException;
use Throwable;

/**
 * Writes products into a package for another installation.
 */
class ProductExportCommand extends Command
{
    public static function describe(): Description
    {
        return Description::of('configbox:product:export', 'Export products into a transfer package for another install')
            ->listOption('sku', 'Product to export, by SKU. Repeatable. Refuses an ambiguous SKU rather than guessing.')
            ->listOption('id', 'Product to export, by ID. Repeatable, and combines with --sku.')
            ->option('out', 'Where to write the package. Default: ./cbx-products-<UTC timestamp>.zip', null, 'o', placeholder: 'path')
            ->flag('list', 'List the products that could be exported, with their IDs and SKUs, and exit.')
            ->option('format', 'With --list: how to print it: ' . \implode(', ', Description::FORMATS) . '.', 'table')
            ->needs('catalog:view')
            ->withoutUpdates()
            ->help(<<<'HELP'
The <info>%command.name%</info> command writes a product and everything belonging to it into a zip you can import into another CBX install.

See what there is to export:

  <info>%command.full_name% --list</info>

Export one product by SKU, into a named file:

  <info>%command.full_name% --sku=LAB-CARPORT -o /tmp/carport.zip</info>

Export several at once — repeat the option, and mix SKUs with IDs:

  <info>%command.full_name% --sku=LAB-CARPORT --sku=LAB-EBIKE --id=20931</info>

<comment>SKUs are not unique in this schema.</comment> If one matches more than one product the command stops and lists the candidates, rather than picking whichever came first and writing a package that is right today and wrong tomorrow. Use --id for those.

WHAT TRAVELS: the product record, its pages, questions and answers, its detail panes, every calculation any of them uses (including ones nested inside a formula), the rules wired through all of it, and the images hanging off any of those records.

WHAT DOES NOT, deliberately: tax classes, customer groups, product lists, shipping and payment methods. Those belong to the install, not to the product — an import matches them BY NAME against whatever the target already has, and tells the operator about any it cannot find. A package that invented a tax class would be inventing a tax rate.

Also not carried: customer carts, orders and reviews, and the source site's old URL segments.

Related: <info>configbox:product:import</info> puts a package back.

Exit codes:
  <info>0</info>  the package is written, or the list is printed (--list)
  <info>1</info>  no product named, an unknown or ambiguous SKU, an unknown id, or the package could not be written; or a mistyped option or a missing argument
HELP);
    }

    public function __construct(protected CommandLine $commandLine)
    {
    }

    public function run(Input $input, Output $output): int
    {
        if ($input->isOn('list')) {
            return $this->list($input->getFormat(), $output);
        }

        $output->title('CBX — Export Products');

        $skus = $input->getList('sku');
        $ids = \array_map('intval', $input->getWords('id'));

        if ($skus === [] && $ids === []) {
            throw new WrongInput('Nothing to export. Name at least one product with --sku or --id, or use --list to see what there is.');
        }

        $targets = ConfigboxCliHelper::resolveExportTargets($skus, $ids);

        if ($targets['error'] !== '') {
            $output->error($targets['error']);
            $output->items(\array_map(static fn (array $one): string => 'ID ' . $one['id'] . ' — ' . $one['title'], $targets['candidates']));

            return self::FAILED;
        }

        $file = $this->getFullPath($input->getText('out') ?: 'cbx-products-' . \gmdate('Ymd-His') . '.zip');

        try {
            $result = ConfigboxCliHelper::exportProductPackage($targets['ids'], $file);
        } catch (ValidationException $e) {
            $output->error($e->getContextualMessage());

            return self::FAILED;
        } catch (Throwable $e) {
            $this->explain($e, $file, $output);

            return self::FAILED;
        }

        $output->section('Wrote ' . $result['path']);
        $output->text(\number_format($result['bytes']) . ' bytes · ' . $result['fileCount'] . ' file(s) carried');
        $output->items(\array_map(
            static fn (array $product): string => ($product['sku'] !== '' ? $product['sku'] . ' — ' : '') . $product['title'] . ' (product ' . $product['id'] . ')',
            $result['products']
        ));
        $output->success(\count($result['products']) . ' product(s) exported.');
        $output->note('Import it with: ' . $this->commandLine->write('configbox:product:import') . ' ' . $result['path']);

        return self::DONE;
    }

    protected function list(string $format, Output $output): int
    {
        $products = ConfigboxCliHelper::listExportableProducts();

        if ($format === 'table') {
            $output->title('CBX — Export Products');
        }

        if ($format === 'table' && $products === []) {
            $output->warning('This install has no products.');

            return self::DONE;
        }

        $output->rows($format, ['id' => 'ID', 'sku' => 'SKU', 'title' => 'Title', 'status' => 'Status'], $products);

        if ($format === 'table') {
            $output->note(\count($products) . ' product(s). Export one with --sku=… or --id=…');
        }

        return self::DONE;
    }

    /**
     * A failed export leaves a zip that is not finished: what happened to it, and where more is written.
     */
    protected function explain(Throwable $failure, string $file, Output $output): void
    {
        $output->error('The export failed: ' . ($failure instanceof FrameworkException ? $failure->getContextualMessage() : $failure->getMessage()));

        if (\is_file($file)) {
            $output->warning('A partial file was left at ' . $file . ' (' . \number_format((int) \filesize($file))
                . ' bytes). It has no manifest, so an import will refuse it rather than half-restore anything — delete it and export again.');
        }

        $output->note((string) ConfigboxProductTransferHelper::getLogHint());
    }

    protected function getFullPath(string $file): string
    {
        return \str_starts_with($file, '/') ? $file : \getcwd() . '/' . $file;
    }
}
