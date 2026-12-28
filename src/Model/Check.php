<?php

declare(strict_types=1);

/**
 * @author      Andreas Knollmann
 * @copyright   Copyright (c) 2014-2026 Softwareentwicklung Andreas Knollmann
 * @license     http://www.opensource.org/licenses/mit-license.php MIT
 */

namespace Infrangible\SecurityPatches\Model;

use Exception;
use Infrangible\SecurityPatches\Model\Source\SourceInterface;
use Magento\Framework\Stdlib\DateTime\DateTime;
use Psr\Log\LoggerInterface;

/**
 * Checks the shop with all sources, saves the result and notifies the admin.
 */
class Check
{
    /**
     * @param Status $status
     * @param Notifier $notifier
     * @param DateTime $dateTime
     * @param LoggerInterface $logging
     * @param array $sources
     *
     * @phpstan-param array<string, SourceInterface> $sources
     */
    public function __construct(
        protected Status $status,
        protected Notifier $notifier,
        protected DateTime $dateTime,
        protected LoggerInterface $logging,
        protected array $sources = []
    ) {
    }

    /**
     * Runs the check. A source that is not available keeps the problems of the last check.
     *
     * @return void
     */
    public function run(): void
    {
        $findings = [];
        $errors = [];

        foreach ($this->sources as $name => $source) {
            try {
                $findings[ $name ] = $source->getFindings();
            } catch (Exception $exception) {
                $this->logging->warning(sprintf('Security check: %s', $exception->getMessage()));

                $findings[ $name ] = $this->status->getSourceFindings($name);
                $errors[ $name ] = $exception->getMessage();
            }
        }

        $time = $this->dateTime->gmtTimestamp();

        $this->status->save($findings, $errors, $time);
        $this->notifier->notify($time);
    }
}
