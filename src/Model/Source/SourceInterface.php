<?php

declare(strict_types=1);

/**
 * @author      Andreas Knollmann
 * @copyright   Copyright (c) 2014-2026 Softwareentwicklung Andreas Knollmann
 * @license     http://www.opensource.org/licenses/mit-license.php MIT
 */

namespace Infrangible\SecurityPatches\Model\Source;

use Infrangible\SecurityPatches\Model\Finding;
use Magento\Framework\Exception\LocalizedException;
use RuntimeException;

/**
 * Compares the shop with one source of security information.
 */
interface SourceInterface
{
    /**
     * Returns the security problems of the shop.
     *
     * @return array
     * @phpstan-return list<Finding>
     * @throws LocalizedException if files of the shop cannot be read
     * @throws RuntimeException if the source is not available
     */
    public function getFindings(): array;
}
