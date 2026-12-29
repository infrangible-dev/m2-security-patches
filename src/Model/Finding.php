<?php

declare(strict_types=1);

/**
 * @author      Andreas Knollmann
 * @copyright   Copyright (c) 2014-2026 Softwareentwicklung Andreas Knollmann
 * @license     http://www.opensource.org/licenses/mit-license.php MIT
 */

namespace Infrangible\SecurityPatches\Model;

/**
 * A security problem of the shop.
 */
class Finding
{
    /** A patch is not installed. */
    public const PATCH_MISSING = 'patch_missing';

    /** A patch is only installed in some of its files. */
    public const PATCH_INCOMPLETE = 'patch_incomplete';

    /** Files differ, so nobody can tell whether a patch is installed. */
    public const PATCH_UNKNOWN = 'patch_unknown';

    /** A patch needs a login, so it cannot be compared with the files. */
    public const PATCH_LOCKED = 'patch_locked';

    /** A patch is not available for Magento Open Source. */
    public const PATCH_COMMERCE_ONLY = 'patch_commerce_only';

    /** There is a newer security release of the installed Magento version. */
    public const MAGENTO_OUTDATED = 'magento_outdated';

    /** A package has a known security hole. */
    public const PACKAGE_VULNERABLE = 'package_vulnerable';

    /** Attackers can use the problem. */
    public const SEVERITY_CRITICAL = 'critical';

    /** The problem is limited, or it is not certain. */
    public const SEVERITY_WARNING = 'warning';

    /**
     * @param string $code one of the constants of this class
     * @param string $id identifies the problem, also in the setting of the ignored problems
     * @param string $severity
     * @param string $subject the patch, the package or the version of Magento
     * @param string $detail the files, the installed version of a package or the newest version of Magento
     * @param string $title the title of a security hole
     * @param string $link
     * @param string $released
     * @param array $cves
     * @param Solution|null $solution null if it is not known, or if the problem always has one
     *
     * @phpstan-param list<string> $cves
     */
    public function __construct(
        public readonly string $code,
        public readonly string $id,
        public readonly string $severity,
        public readonly string $subject,
        public readonly string $detail = '',
        public readonly string $title = '',
        public readonly string $link = '',
        public readonly string $released = '',
        public readonly array $cves = [],
        public readonly ?Solution $solution = null
    ) {
    }

    /**
     * Checks whether attackers can use the problem.
     *
     * @return bool
     */
    public function isCritical(): bool
    {
        return $this->severity === self::SEVERITY_CRITICAL;
    }

    /**
     * Returns the values for saving.
     *
     * @return array
     * @phpstan-return array<string, string|list<string>>
     */
    public function toArray(): array
    {
        return [
            'code'     => $this->code,
            'id'       => $this->id,
            'severity' => $this->severity,
            'subject'  => $this->subject,
            'detail'   => $this->detail,
            'title'    => $this->title,
            'link'     => $this->link,
            'released' => $this->released,
            'cves'     => $this->cves,
            'solution' => $this->solution->state ?? '',
            'fix'      => $this->solution->version ?? '',
            'blockers' => $this->solution->blockers ?? []
        ];
    }
}
