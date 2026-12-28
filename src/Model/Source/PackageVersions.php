<?php

declare(strict_types=1);

/**
 * @author      Andreas Knollmann
 * @copyright   Copyright (c) 2014-2026 Softwareentwicklung Andreas Knollmann
 * @license     http://www.opensource.org/licenses/mit-license.php MIT
 */

namespace Infrangible\SecurityPatches\Model\Source;

use Composer\Semver\Semver;
use UnexpectedValueException;

/**
 * Compares versions of packages with the versions that have a security hole.
 */
class PackageVersions
{
    /**
     * Checks whether a version is one of the affected ones.
     *
     * @param string $version
     * @param string $affected for example "<2.13.4|>=3.0,<3.1.2"
     *
     * @return bool false for versions that cannot be compared, for example of development branches
     */
    public function isAffected(string $version, string $affected): bool
    {
        if ($version === '' || $affected === '' || str_contains($version, 'dev')) {
            return false;
        }

        try {
            return Semver::satisfies($version, $affected);
        } catch (UnexpectedValueException) {
            return false;
        }
    }
}
