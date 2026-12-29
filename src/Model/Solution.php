<?php

declare(strict_types=1);

/**
 * @author      Andreas Knollmann
 * @copyright   Copyright (c) 2014-2026 Softwareentwicklung Andreas Knollmann
 * @license     http://www.opensource.org/licenses/mit-license.php MIT
 */

namespace Infrangible\SecurityPatches\Model;

/**
 * Whether the security hole of a package can be closed.
 */
class Solution
{
    /** A version without the security hole can be installed. */
    public const AVAILABLE = 'available';

    /** There is a version without the security hole, but the shop does not allow it. */
    public const BLOCKED = 'blocked';

    /** There is no version without the security hole. */
    public const NONE = 'none';

    /**
     * @param string $state one of the constants of this class
     * @param string $version the first version without the security hole
     * @param array $blockers the packages that do not allow this version
     *
     * @phpstan-param list<string> $blockers
     */
    public function __construct(
        public readonly string $state,
        public readonly string $version = '',
        public readonly array $blockers = []
    ) {
    }
}
