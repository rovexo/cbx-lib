<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Framework\Properties\Files;

use KLog;
use KText;
use Rovexo\CbxCore\Framework\Files\Files;
use Throwable;

/**
 * Whether a file is one the definition takes: its size, its kind, its ending, for a picture its dimensions.
 */
class UploadCheck
{
    /**
     * @param array<array-key, mixed> $file As in $_FILES
     * @return list<string> Everything that is wrong with it, so that nobody has to upload it again to learn the next
     */
    public function getProblems(FileRules $rules, array $file): array
    {
        $path = \is_string($file['tmp_name'] ?? null) ? $file['tmp_name'] : '';
        $name = \is_string($file['name'] ?? null) ? $file['name'] : '';
        $problems = [];

        if ($rules->maxKb > 0 && \filesize($path) > $rules->maxKb * 1024) {
            $problems[] = KText::sprintf('The file must not be bigger than %s KB.', $rules->maxKb);
        }

        // Not every server can tell the kind of a file
        $kind = $rules->mimeTypes ? (string) Files::getMimeType($path) : '';

        if ($kind !== '' && !\in_array($kind, $rules->mimeTypes, true)) {
            $problems[] = KText::sprintf('The file has an invalid MIME-Type. MIME-Type is %s. Allowed are %s.', $kind, \implode(', ', $rules->mimeTypes));
        }

        $extension = \pathinfo($name, PATHINFO_EXTENSION);

        if ($rules->extensions && !\in_array($extension, $rules->extensions, true)) {
            $problems[] = KText::sprintf('The file has an invalid extension of %s. Allowed are %s.', $extension, \implode(', ', $rules->extensions));
        }

        $problems = \array_map(static fn (string $problem): string => KText::sprintf('The file for %s is not valid.', $rules->label) . ' ' . $problem, $problems);

        // Only what passed so far is measured: anything else may be no picture at all
        return $problems ?: $this->getProblemsOfSize($rules, $path);
    }

    /**
     * @return list<string>
     */
    protected function getProblemsOfSize(FileRules $rules, string $path): array
    {
        if ($rules->minWidth <= 0 && $rules->minHeight <= 0) {
            return [];
        }

        try {
            $size = \getimagesize($path) ?: null;
        } catch (Throwable $error) {
            KLog::log('The dimensions of the picture for ' . $rules->label . ' could not be read: ' . $error->getMessage(), 'error');
            $size = null;
        }

        if ($size === null) {
            return [KText::sprintf('The system could not determine image dimensions for %s. Please check the file, if the problem persists, try saving the file in an alternative photo editor.', $rules->label)];
        }

        $problems = [];

        if ($size[0] < $rules->minWidth) {
            $problems[] = KText::sprintf('The image in field %1$s needs to be at least %2$s wide.', $rules->label, $rules->minWidth . 'px');
        }

        if ($size[1] < $rules->minHeight) {
            $problems[] = KText::sprintf('The image in field %1$s needs to be at least %2$s high.', $rules->label, $rules->minHeight . 'px');
        }

        return $problems;
    }
}
