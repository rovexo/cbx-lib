<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Framework\Properties\Files;

/**
 * What the file of a record is called: like the record's id, like the definition says, or like the file that was
 * uploaded - with a random number where the definition wants a new address for each file.
 */
class FileNames
{
    public function forUpload(FileRules $rules, string $uploadedName, int|string $recordId): string
    {
        [$name, $extension] = $this->split($rules, $uploadedName, $recordId);

        return ($rules->numbered ? $this->withNumber($rules, $name, $extension) : $name) . $extension;
    }

    /**
     * @param string $currentName The file of the record that is copied
     * @param int|string $recordId The copy's id
     * @return string A name no file in the folder has: a copy gets a file of its own
     */
    public function forCopy(FileRules $rules, string $currentName, int|string $recordId): string
    {
        [$name, $extension] = $this->split($rules, $currentName, $recordId);

        if ($rules->numbered) {
            // In place of the number the name has: the copy of a copy would get a longer name each time
            return $this->withNumber($rules, (string) \preg_replace('/-\d{4}$/', '', $name), $extension) . $extension;
        }

        $free = $name;

        for ($i = 1; \file_exists($rules->getPath($free . $extension)); $i++) {
            $free = $name . '-' . $i;
        }

        return $free . $extension;
    }

    /**
     * @return array{string, string} The name without a number, and the ending with its dot
     */
    protected function split(FileRules $rules, string $fileName, int|string $recordId): array
    {
        $fileName = \mb_strtolower($fileName);

        $name = match (true) {
            $rules->namedByRecord => (string) $recordId,
            $rules->fixedName !== '' => $rules->fixedName,
            default => (string) \preg_replace('#\.[^.]*$#', '', $fileName),
        };

        return [$name, '.' . \pathinfo($fileName, PATHINFO_EXTENSION)];
    }

    /**
     * The number is random and no counter: it is there so that a browser does not show the file it has kept. Among 9000
     * it can be taken, so the folder is asked.
     */
    protected function withNumber(FileRules $rules, string $name, string $extension): string
    {
        do {
            $number = \random_int(1000, 9999);
            $attempts = ($attempts ?? 0) + 1;
        } while ($attempts < 100 && \file_exists($rules->getPath($name . '-' . $number . $extension)));

        return $name . '-' . $number;
    }
}
