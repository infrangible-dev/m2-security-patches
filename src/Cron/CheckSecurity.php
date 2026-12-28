<?php

declare(strict_types=1);

/**
 * @author      Andreas Knollmann
 * @copyright   Copyright (c) 2014-2026 Softwareentwicklung Andreas Knollmann
 * @license     http://www.opensource.org/licenses/mit-license.php MIT
 */

namespace Infrangible\SecurityPatches\Cron;

use Infrangible\SecurityPatches\Model\Check;
use Infrangible\SecurityPatches\Model\Config;

/**
 * Checks the security of the shop regularly.
 */
class CheckSecurity
{
    /**
     * @param Config $config
     * @param Check $check
     */
    public function __construct(protected Config $config, protected Check $check)
    {
    }

    /**
     * Runs the check if it is enabled.
     *
     * @return void
     */
    public function execute(): void
    {
        if ($this->config->isEnabled()) {
            $this->check->run();
        }
    }
}
