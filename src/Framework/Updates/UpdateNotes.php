<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Framework\Updates;

/**
 * What update scripts want the person who runs the updates to read: something a script did that is worth
 * knowing, or something it found and left for a person.
 *
 * A script (or the service that does its work) adds a line; `configbox:migrate` prints the lines of its run
 * after the scripts it applied. They are kept for the process, like the script in progress
 * (`UpdateProgress`). Updates that a page request applied have nobody to print to: whoever adds a line here
 * writes it to the upgrade log as well.
 *
 * A script of the store's own series can use it the same way:
 * `\Rovexo\CbxCore\Cbx::get(\Rovexo\CbxCore\Framework\Updates\UpdateNotes::class)->add('...')`.
 */
class UpdateNotes
{
    /** Something that was done */
    public const NOTE = 'note';

    /** Something a person has to look at */
    public const WARNING = 'warning';

    /** @var list<array{level: string, text: string}> */
    protected array $notes = [];

    /**
     * @param string $level NOTE or WARNING
     */
    public function add(string $text, string $level = self::NOTE): void
    {
        $this->notes[] = ['level' => ($level === self::WARNING) ? self::WARNING : self::NOTE, 'text' => $text];
    }

    /**
     * @return list<array{level: string, text: string}> The lines of this process so far, in the order they came
     */
    public function getAll(): array
    {
        return $this->notes;
    }
}
