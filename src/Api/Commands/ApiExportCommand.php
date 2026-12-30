<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Api\Commands;

use ConfigboxApiHtmlHelper;
use ConfigboxOpenApiHelper;
use ConfigboxPostmanHelper;
use Rovexo\CbxCore\Framework\Console\Command;
use Rovexo\CbxCore\Framework\Console\Description;
use Rovexo\CbxCore\Framework\Console\Input;
use Rovexo\CbxCore\Framework\Console\Output;
use Rovexo\CbxCore\Framework\Console\WrongInput;
use RuntimeException;
use Throwable;

/**
 * Writes the API's description as files: OpenAPI, a Postman collection and a page to read.
 */
class ApiExportCommand extends Command
{
    /** @var list<string> */
    protected const FORMATS = ['openapi', 'postman', 'html'];

    public static function describe(): Description
    {
        return Description::of('configbox:api:export', 'Write the API description as OpenAPI, a Postman collection and an HTML reference')
            ->option('dir', 'Where to write. Defaults to the current directory. A trailing slash is fine.', null, 'd')
            ->flag('fragment', 'Write the HTML without its document wrapper, for embedding in a page that has its own <head>.')
            ->listOption('format', 'openapi, postman or html. Repeat for several; omit for all three.', 'f', placeholder: 'formats')
            ->needs('system:view')
            ->withAddon('ai')
            ->help(<<<'HELP'
The <info>%command.name%</info> command writes this store's API description in the three forms people actually consume.

  <info>%command.full_name% --dir=./api-docs</info>
  <info>%command.full_name% -f postman -d /tmp</info>

<comment>openapi.json</comment> — OpenAPI 3.1, every schema inlined so it resolves offline. Import it into Postman, Insomnia, Bruno, Swagger UI, Redoc or a client generator.

<comment>configbox.postman_collection.json</comment> — a Postman Collection v2.1, ready to run: bearer auth wired to a `cbxToken` variable (paste the API key there), `{{baseUrl}}` already pointing at this store, path parameters as real Postman variables, and folders carrying each group's description. Import, paste an API key, send.

<comment>api-reference.html</comment> — one self-contained page: every endpoint, every request and response field, with descriptions. No CDN, no network — it renders from a memory stick. Add <info>--fragment</info> to write it without the document wrapper (as <comment>api-reference.fragment.html</comment>), for embedding in a docs site or any page that supplies its own <head>.

<comment>THE DOCUMENT DESCRIBES THIS STORE.</comment> The entity list, the active languages and the base URL come from the live install, so an export from a store with custom entities documents those too. What it does NOT carry is your data — only shapes.

The base URL is the shop's address as the settings have it. On Joomla, for another one, pass the console's global option <info>--live-site=https://www.example.com</info> or set <comment>$live_site</comment> in configuration.php. When the console knows no address, every URL in the export carries a placeholder and the command says so.

Issue an API key for whoever receives this with <info>cbx:key:create</info>, and give them the narrowest scope that works.

Exit codes:
  <info>0</info>  the files were written
  <info>1</info>  an unknown --format, the directory could not be created, the description could not be built or a file could not be written, or a mistyped option or a missing argument
  <info>2</info>  AI agents, procurement and API is not part of the CBX licence (one stderr line addon_required: ai)
HELP);
    }

    public function run(Input $input, Output $output): int
    {
        $formats = $input->getWords('format') ?: self::FORMATS;
        $unknown = \array_diff($formats, self::FORMATS);

        if ($unknown !== []) {
            throw new WrongInput('Unknown format(s): ' . \implode(', ', $unknown) . '. Known: ' . \implode(', ', self::FORMATS) . '.');
        }

        $dir = $this->tidyFolder($input->getText('dir') ?: (string) \getcwd());

        if (!\is_dir($dir) && !@\mkdir($dir, 0755, true) && !\is_dir($dir)) {
            $output->error('Could not create the output directory: ' . $dir);

            return self::FAILED;
        }

        try {
            // Built once and shared, so the three files cannot disagree with each other
            $document = ConfigboxOpenApiHelper::buildDocument();
        } catch (Throwable $e) {
            $output->error('Could not build the OpenAPI document: ' . $e->getMessage());

            return self::FAILED;
        }

        $this->warnWithoutAddress($document, $output);

        $files = [];

        foreach ($this->write($document, $formats, $input->isOn('fragment')) as $name => $content) {
            $file = \rtrim($dir, '/') . '/' . $name;

            if (@\file_put_contents($file, $content) === false) {
                throw new RuntimeException('Could not write ' . $file);
            }

            $files[] = [$name, $this->writeSize(\strlen($content)), $file];
        }

        $operations = \array_sum(\array_map('\\count', $document['paths']));
        $output->success('Exported ' . $operations . ' operations across ' . \count($document['tags']) . ' groups.');
        $output->table(['file' => 'File', 'size' => 'Size', 'path' => 'Path'], $files);

        return self::DONE;
    }

    /**
     * @param array<string, mixed> $document
     * @param array<string> $formats
     * @return array<string, string> The name of a file => what is in it
     */
    protected function write(array $document, array $formats, bool $isFragment): array
    {
        $files = [];

        if (\in_array('openapi', $formats, true)) {
            $files['openapi.json'] = $this->toJson($document);
        }

        if (\in_array('postman', $formats, true)) {
            $files['configbox.postman_collection.json'] = $this->toJson(ConfigboxPostmanHelper::buildCollection($document));
        }

        if (\in_array('html', $formats, true)) {
            $files['api-reference' . ($isFragment ? '.fragment' : '') . '.html'] = (string) ConfigboxApiHtmlHelper::render($document, $isFragment);
        }

        return $files;
    }

    /**
     * On a site nobody has opened yet the console knows no address, and every URL in the files is a placeholder.
     *
     * @param array{servers: array<int, array{variables?: array{baseUrl?: array{default?: string}}}>} $document
     */
    protected function warnWithoutAddress(array $document, Output $output): void
    {
        $address = $document['servers'][0]['variables']['baseUrl']['default'] ?? '';

        if ($address === '' || \str_contains($address, 'joomla.invalid')) {
            $output->warning('The base URL of this store could not be determined, so the export carries the placeholder "'
                . ($address ?: '(empty)') . '". Give the site its address (see --help) and export again.');
        }
    }

    protected function toJson(mixed $data): string
    {
        return \json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
    }

    /**
     * `./api-docs/` and `a//b` come from tab completion and scripts. A leading `./` stays: it says "from here".
     */
    protected function tidyFolder(string $dir): string
    {
        $dir = \str_replace('\\', '/', \trim($dir));
        $dir = (string) \preg_replace(['#(?<!^)/{2,}#', '#(?<=/)\./#', '#(?<=.)/\.$#'], ['/', '', ''], $dir);
        $trimmed = \rtrim($dir, '/');

        // The root of a disk keeps its slash
        return ($trimmed !== '' && \preg_match('#^[A-Za-z]:$#', $trimmed) !== 1) ? $trimmed : $dir;
    }

    protected function writeSize(int $bytes): string
    {
        return ($bytes >= 1048576) ? \round($bytes / 1048576, 1) . ' MB' : \round($bytes / 1024) . ' KB';
    }
}
