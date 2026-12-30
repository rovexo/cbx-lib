<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Framework\Console\Symfony;

use Rovexo\CbxCore\Framework\Console\Output;
use Symfony\Component\Console\Formatter\OutputFormatter;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * Prints with Symfony's own style. What a command says is plain text: a `<` in a product's title is no mark.
 */
class SymfonyOutput extends Output
{
    protected SymfonyStyle $style;

    public function __construct(InputInterface $input, protected OutputInterface $output)
    {
        $this->style = new SymfonyStyle($input, $output);
    }

    public function title(string $text): void
    {
        $this->style->title($this->plain($text));
    }

    public function section(string $text): void
    {
        $this->style->section($this->plain($text));
    }

    public function text(string $text): void
    {
        $this->style->text($this->plain($text));
    }

    public function success(string $text): void
    {
        // The style's blocks escape what they are given
        $this->style->success($text);
    }

    public function note(string $text): void
    {
        $this->style->note($text);
    }

    public function warning(string $text): void
    {
        $this->style->warning($text);
    }

    public function error(string $text): void
    {
        $this->style->error($text);
    }

    public function newLine(): void
    {
        $this->style->newLine();
    }

    public function data(string $text): void
    {
        $this->output->writeln($text, OutputInterface::OUTPUT_RAW);
    }

    public function errorLine(string $text): void
    {
        \fwrite(STDERR, $text . PHP_EOL);
    }

    /**
     * The same table for a screen and for a program. A list for a program: --format.
     */
    public function table(array $headings, array $rows, array $wrapAt = []): void
    {
        foreach ($rows as $number => $row) {
            foreach ($row as $position => $text) {
                $rows[$number][$position] = $this->plain(isset($wrapAt[$position]) ? \wordwrap($text, $wrapAt[$position]) : $text);
            }
        }

        $this->style->table(\array_values($headings), $rows);
    }

    public function startProgress(int $steps): void
    {
        $this->style->progressStart($steps);
    }

    public function advanceProgress(): void
    {
        $this->style->progressAdvance();
    }

    public function endProgress(): void
    {
        $this->style->progressFinish();
    }

    public function confirm(string $question, bool $default): bool
    {
        return $this->style->confirm($question, $default);
    }

    public function askHidden(string $question): string
    {
        $answer = $this->style->askHidden($question);

        return \is_scalar($answer) ? (string) $answer : '';
    }

    public function isVerbose(): bool
    {
        return $this->output->isVerbose();
    }

    protected function plain(string $text): string
    {
        return OutputFormatter::escape($text);
    }
}
