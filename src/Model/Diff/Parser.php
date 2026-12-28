<?php

declare(strict_types=1);

/**
 * @author      Andreas Knollmann
 * @copyright   Copyright (c) 2014-2026 Softwareentwicklung Andreas Knollmann
 * @license     http://www.opensource.org/licenses/mit-license.php MIT
 */

namespace Infrangible\SecurityPatches\Model\Diff;

use UnexpectedValueException;

/**
 * Reads patch files in the unified format of Git.
 */
class Parser
{
    /**
     * Returns the changes per file.
     *
     * @param string $content
     *
     * @return array
     * @phpstan-return list<FileDiff>
     * @throws UnexpectedValueException if the content is no complete patch
     */
    public function parse(string $content): array
    {
        $lines = $this->splitLines($content);
        $count = count($lines);
        $files = [];
        $index = 0;

        while ($index < $count - 1) {
            if (! str_starts_with($lines[ $index ], '--- ') || ! str_starts_with($lines[ $index + 1 ], '+++ ')) {
                $index++;

                continue;
            }

            $oldPath = $this->getPath($lines[ $index ]);
            $newPath = $this->getPath($lines[ $index + 1 ]);
            $path = $newPath ?? $oldPath;

            if ($path === null) {
                throw new UnexpectedValueException('The patch changes a file without a name');
            }

            $index += 2;
            $hunks = [];

            while ($index < $count && str_starts_with($lines[ $index ], '@@ ')) {
                $hunks[] = $this->readHunk($lines, $index);
            }

            $files[] = new FileDiff($path, $oldPath === null, $newPath === null, $hunks);
        }

        if (count($files) === 0) {
            throw new UnexpectedValueException('The patch changes no files');
        }

        return $files;
    }

    /**
     * Splits a text into lines, with the line ends of all systems.
     *
     * @param string $content
     *
     * @return array
     * @phpstan-return list<string>
     */
    public function splitLines(string $content): array
    {
        $lines = explode("\n", str_replace("\r\n", "\n", $content));

        if (end($lines) === '') {
            array_pop($lines);
        }

        return array_values($lines);
    }

    /**
     * Returns the path of a line with the name of a file, null if the file does not exist on this side.
     *
     * @param string $line
     *
     * @return string|null
     * @throws UnexpectedValueException if the path leaves the directory of Magento
     */
    private function getPath(string $line): ?string
    {
        $path = explode("\t", substr($line, 4))[ 0 ];

        if ($path === '/dev/null') {
            return null;
        }

        // the names start with "a/" and "b/"
        $path = substr($path, 2);

        if ($path === '' || str_starts_with($path, '/') || in_array('..', explode('/', $path), true)) {
            throw new UnexpectedValueException('The patch changes a file outside of Magento');
        }

        return $path;
    }

    /**
     * Reads a changed place and moves the index behind it.
     *
     * @param array $lines
     * @param int $index
     *
     * @phpstan-param list<string> $lines
     *
     * @return Hunk
     * @throws UnexpectedValueException
     */
    private function readHunk(array $lines, int &$index): Hunk
    {
        if (preg_match('/^@@ -(\d+)(?:,(\d+))? \+(\d+)(?:,(\d+))? @@/', $lines[ $index ], $matches) !== 1) {
            throw new UnexpectedValueException('The patch has an invalid position');
        }

        $oldCount = $matches[ 2 ] === '' ? 1 : (int)$matches[ 2 ];
        $newCount = ($matches[ 4 ] ?? '') === '' ? 1 : (int)$matches[ 4 ];
        $oldLines = [];
        $newLines = [];
        $index++;

        while (count($oldLines) < $oldCount || count($newLines) < $newCount) {
            $line = $lines[ $index ] ?? null;

            if ($line === null) {
                throw new UnexpectedValueException('The patch is incomplete');
            }

            $type = substr($line, 0, 1);
            $text = substr($line, 1);

            if ($type === '-' || $type === ' ' || $type === '') {
                $oldLines[] = $text;
            }

            if ($type === '+' || $type === ' ' || $type === '') {
                $newLines[] = $text;
            }

            $index++;
        }

        // "\ No newline at end of file"
        while (str_starts_with($lines[ $index ] ?? '', '\\')) {
            $index++;
        }

        return new Hunk((int)$matches[ 1 ], (int)$matches[ 3 ], $oldLines, $newLines);
    }
}
