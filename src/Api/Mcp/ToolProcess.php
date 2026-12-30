<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Api\Mcp;

use Rovexo\CbxCore\Framework\Console\CommandLine;
use RuntimeException;

/**
 * Runs one tool call of the MCP server in a process of its own: `configbox:mcp --call` of the same console, the call
 * as JSON on its standard input and the answer as the last line of JSON on its output.
 *
 * How the console is started comes from the host (CommandLine::getProgram()).
 */
class ToolProcess
{
    /** Seconds after which a call is given up */
    protected const TIMEOUT = 120;

    public function __construct(protected CommandLine $commandLine)
    {
    }

    /**
     * @param array<mixed> $arguments The tool's
     * @param array<string> $scopes What the call may do. Handed over in any case: the other process is the one that
     *                              writes, and it must not work out a grant of its own.
     * @return array<mixed> The tool's result
     * @throws RuntimeException What the tool answered instead, or why there is no answer
     */
    public function call(string $name, array $arguments, array $scopes): array
    {
        if ($scopes === []) {
            throw new RuntimeException('This server may do nothing: the key does not hold any of the permissions it was started with.');
        }

        $folder = $this->commandLine->getFolder();
        $process = \proc_open(
            $this->commandLine->getProgram('configbox:mcp', ['--call', '--scope=' . \implode(',', $scopes)]),
            [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
            $pipes,
            ($folder !== '') ? $folder : null
        );

        if (!\is_resource($process)) {
            throw new RuntimeException('Could not start the CBX MCP worker process.');
        }

        \fwrite($pipes[0], \json_encode(['name' => $name, 'arguments' => $arguments], JSON_THROW_ON_ERROR));
        \fclose($pipes[0]);

        [$output, $errors, $isLate] = $this->read($process, $pipes[1], $pipes[2]);

        \fclose($pipes[1]);
        \fclose($pipes[2]);
        $code = \proc_close($process);

        if ($isLate) {
            throw new RuntimeException('The CBX MCP worker did not finish within ' . static::TIMEOUT . 's and was killed. Output so far: ' . \trim($output . ' ' . $errors));
        }

        $answer = $this->findAnswer($output);

        if ($answer === null) {
            throw new RuntimeException('The CBX MCP worker returned no usable result (exit code ' . $code . '). Output was: ' . \trim($output . ' ' . $errors));
        }

        if (empty($answer['ok'])) {
            throw new RuntimeException(\is_string($answer['error'] ?? null) ? $answer['error'] : 'Unknown worker error.');
        }

        return \is_array($answer['result'] ?? null) ? $answer['result'] : [];
    }

    /**
     * Both pipes as they fill, until the process ends or the time is up. stream_set_timeout() does nothing for the
     * pipes of a process, and reading one to its end first would block for ever once the other one is full.
     *
     * @param resource $process
     * @param resource $output
     * @param resource $errors
     * @return array{string, string, bool} The output, the errors, and whether the process was ended for being late
     */
    protected function read($process, $output, $errors): array
    {
        \stream_set_blocking($output, false);
        \stream_set_blocking($errors, false);

        $texts = [1 => '', 2 => ''];
        $open = [1 => $output, 2 => $errors];
        $deadline = \microtime(true) + static::TIMEOUT;

        while ($open !== []) {
            $left = $deadline - \microtime(true);

            if ($left <= 0) {
                \proc_terminate($process);

                return [$texts[1], $texts[2], true];
            }

            $ready = $open;
            $none = null;

            if (@\stream_select($ready, $none, $none, (int) $left, (int) (($left - (int) $left) * 1000000)) === false) {
                break;
            }

            foreach ($ready as $which => $stream) {
                $texts[$which] .= (string) \fread($stream, 8192);

                if (\feof($stream)) {
                    unset($open[$which]);
                }
            }
        }

        return [$texts[1], $texts[2], false];
    }

    /**
     * The last line that is an answer: a host may print a warning of its own before it.
     *
     * @return array<mixed>|null
     */
    protected function findAnswer(string $output): ?array
    {
        foreach (\array_reverse(\explode("\n", $output)) as $line) {
            $answer = \json_decode(\trim($line), true);

            if (\is_array($answer) && \array_key_exists('ok', $answer)) {
                return $answer;
            }
        }

        return null;
    }
}
