<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Catalog\Commands;

use Rovexo\CbxCore\Catalog\Translation\BackgroundTranslation;
use Rovexo\CbxCore\Framework\Console\Command;
use Rovexo\CbxCore\Framework\Console\Description;
use Rovexo\CbxCore\Framework\Console\Input;
use Rovexo\CbxCore\Framework\Console\Output;
use Throwable;

/**
 * Translates texts of the catalogue that wait for it.
 */
class TranslationRunCommand extends Command
{
    public static function describe(): Description
    {
        return Description::of('configbox:translation:run', 'Go on translating the catalogue with the AI of the store')
            ->option('seconds', 'Stop after this many seconds. What is left comes with the next run.', '240')
            ->needs('catalog:manage')
            ->withAddon('ai')
            ->help(<<<'HELP'
The <info>%command.name%</info> command goes on with the translations somebody started under Languages. It uses the AI model of the store, which its provider bills by tokens. What your own AI agent translates is left to the agent. Run it from cron, every five minutes:

  <info>%command.full_name%</info>

Exit codes:
  <info>0</info>  done, also when nothing was due or a translation was paused (the Languages screen says why)
  <info>1</info>  the run failed
  <info>2</info>  AI agents, procurement and API is not part of the CBX licence (one stderr line addon_required: ai)
HELP);
    }

    public function __construct(protected BackgroundTranslation $translation)
    {
    }

    public function run(Input $input, Output $output): int
    {
        $output->title('CBX — Translation of the catalogue');

        $seconds = $input->getCount('seconds', 1);

        try {
            $report = $this->translation->run(null, $seconds);
        } catch (Throwable $e) {
            $output->error('Translating failed: ' . $e->getMessage());

            return self::FAILED;
        }

        if ($report['languages'] === []) {
            $output->success('Nothing is to be translated now.');

            return self::DONE;
        }

        foreach ($report['messages'] as $language => $message) {
            $output->warning($language . ': ' . $message);
        }

        $output->success(\sprintf('%s: %d text(s) translated, %d left out.', \implode(', ', $report['languages']), $report['stored'], $report['failed']));

        return self::DONE;
    }
}
