<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Customization\Check;

/**
 * What a check of a customization folder found, in order and ready to print: for the console command
 * `configbox:customization:check` and for `build/customization-check.php`.
 *
 * @phpstan-import-type Finding from CompatibilityCheck
 */
class CheckReport
{
    protected const SEVERITIES = ['error', 'warning', 'note'];

    /** @var list<Finding> */
    protected array $findings = [];

    /** @var list<string> The rules the report is narrowed to; none when it has every finding */
    protected array $rules = [];

    /**
     * @param list<Finding> $findings As CompatibilityCheck::check() gives them
     * @param string $dir The customization folder: the report names files relative to it
     * @param int $classesRead How many classes of the component the check knew
     */
    public function __construct(array $findings, string $dir, protected int $classesRead = 0)
    {
        $dir = rtrim($dir, '/');

        foreach ($findings as $finding) {
            if (strncmp($finding['file'], $dir . '/', strlen($dir) + 1) === 0) {
                $finding['file'] = substr($finding['file'], strlen($dir) + 1);
            }
            $this->findings[] = $finding;
        }

        usort($this->findings, static fn (array $a, array $b): int => [array_search($a['severity'], self::SEVERITIES, true), $a['file'], $a['line'], $a['message']]
            <=> [array_search($b['severity'], self::SEVERITIES, true), $b['file'], $b['line'], $b['message']]);
    }

    /**
     * Checks a customization folder against a component. Both are read as source: nothing of either is
     * loaded or run.
     */
    public static function of(string $customizationDir, string $componentDir): self
    {
        $component = CompatibilityCheck::readComponent($componentDir);
        $findings = (new CompatibilityCheck($component['index'], $component['map']))->check($customizationDir);

        return new self($findings, $customizationDir, count($component['index']->getClasses()));
    }

    /**
     * The same report with the findings of some rules only, to work through one kind at a time. Counts, lines and
     * the summary are of what is left.
     *
     * @param list<string> $rules Rule ids, as CompatibilityCheck::RULES has them; none leaves the report as it is
     * @throws \InvalidArgumentException for an id that is no rule
     */
    public function withRules(array $rules): static
    {
        $unknown = array_diff($rules, array_keys(CompatibilityCheck::RULES));

        if ($unknown !== []) {
            throw new \InvalidArgumentException('There is no rule ' . implode(', ', $unknown) . '. The rules: ' . implode(', ', array_keys(CompatibilityCheck::RULES)));
        }

        $report = clone $this;

        if ($rules !== []) {
            $report->rules = array_values(array_unique($rules));
            $report->findings = array_values(array_filter($this->findings, static fn (array $finding): bool => in_array($finding['code'], $rules, true)));
        }

        return $report;
    }

    /**
     * @return list<string> One line per rule: its id, the severities it comes in and what it means
     */
    public static function getRuleLines(): array
    {
        $lines = [];

        foreach (CompatibilityCheck::RULES as $id => $rule) {
            $lines[] = sprintf('%-24s %-16s %s', $id, $rule['severity'], $rule['means']);
        }

        return $lines;
    }

    /**
     * @return list<Finding> Errors first, then warnings, then notes; by file and line within each
     */
    public function getFindings(): array
    {
        return $this->findings;
    }

    /**
     * @return array{error: int, warning: int, note: int}
     */
    public function getCounts(): array
    {
        $counts = ['error' => 0, 'warning' => 0, 'note' => 0];

        foreach ($this->findings as $finding) {
            if (isset($counts[$finding['severity']])) {
                $counts[$finding['severity']]++;
            }
        }

        return $counts;
    }

    /**
     * An error is something that stops working with this version of the component.
     */
    public function hasErrors(): bool
    {
        return $this->getCounts()['error'] > 0;
    }

    /**
     * @param bool $withNotes Also what still works under an old name. A report narrowed to rules lists its notes anyway
     * @return list<string> Two lines a finding: the rule id in brackets, the severity and where; then what
     */
    public function getLines(bool $withNotes): array
    {
        $lines = [];

        foreach ($this->findings as $finding) {
            if ($finding['severity'] === 'note' && !$withNotes && $this->rules === []) {
                continue;
            }

            $lines[] = sprintf('[%s] %-7s %s:%d', $finding['code'], $finding['severity'], $finding['file'], $finding['line']);
            $lines[] = '        ' . $finding['message'];
        }

        return $lines;
    }

    /**
     * @param bool $withNotes Whether the notes were listed: says how to list them otherwise
     */
    public function getSummary(bool $withNotes): string
    {
        $counts = $this->getCounts();
        $count = static fn (int $number, string $word): string => $number . ' ' . $word . ($number === 1 ? '' : 's');

        return sprintf(
            '%s, %s, %s%s%s - %d component classes read',
            $count($counts['error'], 'error'),
            $count($counts['warning'], 'warning'),
            $count($counts['note'], 'note'),
            ($counts['note'] > 0 && !$withNotes && $this->rules === []) ? ' (--notes lists them)' : '',
            ($this->rules !== []) ? ' of ' . implode(', ', $this->rules) : '',
            $this->classesRead
        );
    }
}
