<?php

declare(strict_types=1);

/**
 * @author      Andreas Knollmann
 * @copyright   Copyright (c) 2014-2026 Softwareentwicklung Andreas Knollmann
 * @license     http://www.opensource.org/licenses/mit-license.php MIT
 */

namespace Infrangible\SecurityPatches\Model\Diff;

/**
 * Applies the changes of a patch to the lines of a file in memory, like the program patch: a place may have moved, and
 * up to two of the unchanged lines around it may differ.
 */
class Applier
{
    /** The number of unchanged lines at the start and at the end of a place that may differ. */
    public const FUZZ = 2;

    /**
     * Returns the lines of the file after the changes.
     *
     * @param FileDiff $file
     * @param array|null $lines null if the file does not exist
     *
     * @phpstan-param list<string>|null $lines
     *
     * @return array|null|false null if the changes delete the file, false if they do not fit
     * @phpstan-return list<string>|null|false
     */
    public function apply(FileDiff $file, ?array $lines): array|null|false
    {
        if ($file->created) {
            return $lines === null ? $file->hunks[ 0 ]->newLines ?? [] : false;
        }

        if ($lines === null) {
            return false;
        }

        if ($file->deleted) {
            return $lines === ($file->hunks[ 0 ]->oldLines ?? []) ? null : false;
        }

        $offset = 0;
        $minimum = 0;

        foreach ($file->hunks as $hunk) {
            $place = $this->findPlace($hunk, $lines, $hunk->oldStart - 1 + $offset, $minimum);

            if ($place === null) {
                return false;
            }

            [$position, $oldLines, $newLines, $skipped] = $place;

            array_splice($lines, $position, count($oldLines), $newLines);

            $offset = $position - $skipped - ($hunk->oldStart - 1) + count($hunk->newLines) - count($hunk->oldLines);
            $minimum = $position + count($newLines);
        }

        return array_values($lines);
    }

    /**
     * Finds the place of a change, first with all unchanged lines around it.
     *
     * @param Hunk $hunk
     * @param array $lines
     * @param int $expected
     * @param int $minimum
     *
     * @phpstan-param list<string> $lines
     *
     * @return array|null the position, the lines to replace, the new lines and the number of skipped lines at the start
     * @phpstan-return array{int, list<string>, list<string>, int}|null
     */
    private function findPlace(Hunk $hunk, array $lines, int $expected, int $minimum): ?array
    {
        $leading = $hunk->getLeadingContext();
        $trailing = $hunk->getTrailingContext();
        $tried = null;

        for ($fuzz = 0; $fuzz <= self::FUZZ; $fuzz++) {
            // at least one unchanged line stays on each side
            $start = min($fuzz, max(0, $leading - 1));
            $end = min($fuzz, max(0, $trailing - 1));

            if ($tried === [$start, $end]) {
                break;
            }

            $tried = [$start, $end];
            $oldLines = array_slice($hunk->oldLines, $start, count($hunk->oldLines) - $start - $end);
            $position = $this->findLines($oldLines, $lines, $expected + $start, $minimum);

            if ($position !== null) {
                $newLines = array_slice($hunk->newLines, $start, count($hunk->newLines) - $start - $end);

                return [$position, $oldLines, $newLines, $start];
            }
        }

        return null;
    }

    /**
     * Finds the position of successive lines that is next to the expected one.
     *
     * @param array $search
     * @param array $lines
     * @param int $expected
     * @param int $minimum
     *
     * @phpstan-param list<string> $search
     * @phpstan-param list<string> $lines
     *
     * @return int|null
     */
    private function findLines(array $search, array $lines, int $expected, int $minimum): ?int
    {
        $count = count($search);

        if ($count === 0) {
            return null;
        }

        $found = null;

        foreach ($lines as $position => $line) {
            if ($line !== $search[ 0 ] || $position < $minimum ||
                array_slice($lines, $position, $count) !== $search) {
                continue;
            }

            if ($found === null || abs($position - $expected) < abs($found - $expected)) {
                $found = $position;
            }
        }

        return $found;
    }
}
