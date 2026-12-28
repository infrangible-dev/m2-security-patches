<?php

declare(strict_types=1);

/**
 * @author      Andreas Knollmann
 * @copyright   Copyright (c) 2014-2026 Softwareentwicklung Andreas Knollmann
 * @license     http://www.opensource.org/licenses/mit-license.php MIT
 */

namespace Infrangible\SecurityPatches\Model;

use Infrangible\SecurityPatches\Model\Diff\Applier;
use Infrangible\SecurityPatches\Model\Diff\FileDiff;
use Infrangible\SecurityPatches\Model\Diff\Parser;
use Magento\Framework\Exception\FileSystemException;
use UnexpectedValueException;

/**
 * Finds out which patches the files of the shop contain.
 *
 * Patches build on each other, so the installed ones are undone in memory, the newest first. The others are missing if
 * they fit then. The files of the shop are only read.
 */
class PatchDetector
{
    /** The shop contains the patch. */
    public const INSTALLED = 'installed';

    /** The shop does not contain the patch. */
    public const MISSING = 'missing';

    /** Some files are patched, others are not. */
    public const INCOMPLETE = 'incomplete';

    /** Files are neither like before nor like after the patch. */
    public const UNKNOWN = 'unknown';

    /** The shop has none of the changed packages. */
    public const NOT_APPLICABLE = 'not_applicable';

    /**
     * @param Installation $installation
     * @param Parser $parser
     * @param Applier $applier
     */
    public function __construct(
        protected Installation $installation,
        protected Parser $parser,
        protected Applier $applier
    ) {
    }

    /**
     * Returns the state of the patches, with the files that prevent another state.
     *
     * @param array $contents the contents of the patches, the oldest first
     * @phpstan-param array<string, string> $contents
     *
     * @return array
     * @phpstan-return array<string, array{state: string, files: list<string>}>
     * @throws FileSystemException
     * @throws UnexpectedValueException if a patch cannot be read
     */
    public function detect(array $contents): array
    {
        $patches = [];
        $states = [];
        $lines = [];

        foreach ($contents as $id => $content) {
            $patches[ $id ] = array_values(
                array_filter($this->parser->parse($content), fn(FileDiff $file): bool => $this->isRelevant($file->path))
            );

            foreach ($patches[ $id ] as $file) {
                $lines[ $file->path ] ??= $this->readLines($file->path);
            }

            if (count($patches[ $id ]) === 0) {
                $states[ $id ] = ['state' => self::NOT_APPLICABLE, 'files' => []];
            }
        }

        // a patch may only fit after another one was undone, so until nothing changes
        do {
            $changed = false;

            foreach (array_reverse($patches, true) as $id => $files) {
                if (isset($states[ $id ])) {
                    continue;
                }

                $undone = $this->applyAll(array_reverse($this->reverse($files)), $lines);

                if ($undone !== null) {
                    $lines = $undone;
                    $states[ $id ] = ['state' => self::INSTALLED, 'files' => []];
                    $changed = true;
                }
            }
        } while ($changed);

        foreach ($patches as $id => $files) {
            $applied = $this->applyAll($files, $lines);

            $states[ $id ] ??= $applied === null ?
                $this->compareFiles($files, $lines) : ['state' => self::MISSING, 'files' => []];

            $lines = $applied ?? $lines;
        }

        return $states;
    }

    /**
     * Checks whether a file counts for the state of a patch.
     *
     * @param string $path
     *
     * @return bool
     */
    private function isRelevant(string $path): bool
    {
        // Composer rewrites vendor/bin, samples are not used and tests are often not installed
        if (str_starts_with($path, 'vendor/bin/') || str_ends_with($path, '.sample') || str_contains($path, '/Test/')) {
            return false;
        }

        // packages can be removed with "replace" in composer.json
        return preg_match('~^vendor/[^/]+/[^/]+(?=/)~', $path, $matches) !== 1 ||
            $this->installation->hasDirectory($matches[ 0 ]);
    }

    /**
     * Returns the lines of a file, null if it does not exist.
     *
     * @param string $path
     *
     * @return array|null
     * @phpstan-return list<string>|null
     * @throws FileSystemException
     */
    private function readLines(string $path): ?array
    {
        $content = $this->installation->readFile($path);

        return $content === null ? null : $this->parser->splitLines($content);
    }

    /**
     * Returns the changes that undo the given ones.
     *
     * @param array $files
     * @phpstan-param list<FileDiff> $files
     *
     * @return array
     * @phpstan-return list<FileDiff>
     */
    private function reverse(array $files): array
    {
        return array_map(static fn(FileDiff $file): FileDiff => $file->reverse(), $files);
    }

    /**
     * Applies all changes of a patch, or none.
     *
     * @param array $files
     * @param array $lines
     *
     * @phpstan-param list<FileDiff> $files
     * @phpstan-param array<string, list<string>|null> $lines
     *
     * @return array|null the lines of all files after the changes, null if they do not fit
     * @phpstan-return array<string, list<string>|null>|null
     */
    private function applyAll(array $files, array $lines): ?array
    {
        foreach ($files as $file) {
            $result = $this->applier->apply($file, $lines[ $file->path ] ?? null);

            if ($result === false) {
                return null;
            }

            $lines[ $file->path ] = $result;
        }

        return $lines;
    }

    /**
     * Compares each file with the patch: the patch is incomplete if each file is like before or like after it.
     *
     * @param array $files
     * @param array $lines
     *
     * @phpstan-param list<FileDiff> $files
     * @phpstan-param array<string, list<string>|null> $lines
     *
     * @return array
     * @phpstan-return array{state: string, files: list<string>}
     */
    private function compareFiles(array $files, array $lines): array
    {
        $missing = [];
        $unknown = [];

        foreach ($files as $file) {
            $fileLines = $lines[ $file->path ] ?? null;

            if ($this->applier->apply($file->reverse(), $fileLines) !== false) {
                continue;
            }

            if ($this->applier->apply($file, $fileLines) !== false) {
                $missing[] = $file->path;
            } else {
                $unknown[] = $file->path;
            }
        }

        return count($unknown) > 0 ?
            ['state' => self::UNKNOWN, 'files' => $unknown] : ['state' => self::INCOMPLETE, 'files' => $missing];
    }
}
