<?php

declare(strict_types=1);

/**
 * @author      Andreas Knollmann
 * @copyright   Copyright (c) 2014-2026 Softwareentwicklung Andreas Knollmann
 * @license     http://www.opensource.org/licenses/mit-license.php MIT
 */

namespace Infrangible\SecurityPatches\Model\Config\Source;

use Magento\Framework\Data\OptionSourceInterface;
use Magento\Framework\Phrase;

/**
 * How often the shop is checked, as schedules of cron.
 */
class Frequency implements OptionSourceInterface
{
    /**
     * Returns the options.
     *
     * @return array
     * @phpstan-return list<array{value: string, label: Phrase}>
     */
    public function toOptionArray(): array
    {
        return [
            ['value' => '23 * * * *', 'label' => __('Every Hour')],
            ['value' => '23 */6 * * *', 'label' => __('Every 6 Hours')],
            ['value' => '23 5 * * *', 'label' => __('Every Day')]
        ];
    }
}
