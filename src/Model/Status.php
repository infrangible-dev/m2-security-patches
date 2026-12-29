<?php

declare(strict_types=1);

/**
 * @author      Andreas Knollmann
 * @copyright   Copyright (c) 2014-2026 Softwareentwicklung Andreas Knollmann
 * @license     http://www.opensource.org/licenses/mit-license.php MIT
 */

namespace Infrangible\SecurityPatches\Model;

use FeWeDev\Base\Variables;
use Magento\Framework\FlagManager;

/**
 * The result of the last check.
 */
class Status
{
    /** The flag with the result. */
    public const FLAG = 'infrangible_securitypatches_status';

    /** The seconds until the admin is warned that the check does not work: a bit more than a day. */
    public const MAXIMUM_AGE = 93600;

    /** @var array<int|string, mixed>|null */
    private ?array $values = null;

    /**
     * @param FlagManager $flagManager
     * @param Config $config
     * @param Data $data
     * @param Variables $variables
     */
    public function __construct(
        protected FlagManager $flagManager,
        protected Config $config,
        protected Data $data,
        protected Variables $variables
    ) {
    }

    /**
     * Saves the result of a check.
     *
     * @param array $findings the problems per source
     * @param array $errors the messages of the sources that were not available
     * @param int $time
     *
     * @phpstan-param array<string, list<Finding>> $findings
     * @phpstan-param array<string, string> $errors
     *
     * @return void
     */
    public function save(array $findings, array $errors, int $time): void
    {
        $this->values = [
            'time'          => $time,
            'complete_time' => count($errors) === 0 ? $time : $this->getCompleteTime(),
            'errors'        => $errors,
            'findings'      => array_map(
                static fn(array $list): array => array_map(
                    static fn(Finding $finding): array => $finding->toArray(),
                    $list
                ),
                $findings
            )
        ];

        $this->flagManager->saveFlag(self::FLAG, $this->values);
    }

    /**
     * Returns the time of the last check.
     *
     * @return int 0 if the shop was never checked
     */
    public function getTime(): int
    {
        return $this->getInteger('time');
    }

    /**
     * Returns the time of the last check with all sources.
     *
     * @return int 0 if there was none
     */
    public function getCompleteTime(): int
    {
        return $this->getInteger('complete_time');
    }

    /**
     * Checks whether the last check with all sources is too long ago, for example because cron does not run.
     *
     * @param int $time the current time
     *
     * @return bool
     */
    public function isOutdated(int $time): bool
    {
        return $time - $this->getCompleteTime() > self::MAXIMUM_AGE;
    }

    /**
     * Returns the messages of the sources that were not available in the last check.
     *
     * @return array
     * @phpstan-return list<string>
     */
    public function getErrors(): array
    {
        return $this->data->getStrings($this->getValues(), 'errors');
    }

    /**
     * Returns the problems of a source.
     *
     * @param string $source
     *
     * @return array
     * @phpstan-return list<Finding>
     */
    public function getSourceFindings(string $source): array
    {
        return array_map(
            fn(mixed $values): Finding => new Finding(
                $this->data->getString($values, 'code'),
                $this->data->getString($values, 'id'),
                $this->data->getString($values, 'severity'),
                $this->data->getString($values, 'subject'),
                $this->data->getString($values, 'detail'),
                $this->data->getString($values, 'title'),
                $this->data->getString($values, 'link'),
                $this->data->getString($values, 'released'),
                $this->data->getStrings($values, 'cves'),
                $this->getSolution($values)
            ),
            array_values($this->data->getArray($this->data->getArray($this->getValues(), 'findings'), $source))
        );
    }

    /**
     * Returns the problems that are not ignored.
     *
     * The critical ones come first, then the order of the sources counts, then the newest ones.
     *
     * @return array
     * @phpstan-return list<Finding>
     */
    public function getFindings(): array
    {
        return $this->filterFindings(false);
    }

    /**
     * Returns the problems that the admin does not want to see.
     *
     * @return array
     * @phpstan-return list<Finding>
     */
    public function getIgnoredFindings(): array
    {
        return $this->filterFindings(true);
    }

    /**
     * Returns the problems that are ignored, or those that are not.
     *
     * @param bool $ignored
     *
     * @return array
     * @phpstan-return list<Finding>
     */
    private function filterFindings(bool $ignored): array
    {
        $ignoredIds = $this->config->getIgnoredIds();
        $findings = [];

        foreach (array_keys($this->data->getArray($this->getValues(), 'findings')) as $source) {
            $sourceFindings = $this->getSourceFindings((string)$source);

            usort(
                $sourceFindings,
                static fn(Finding $first, Finding $second): int => [$second->released, $first->id]
                    <=> [$first->released, $second->id]
            );

            foreach ($sourceFindings as $finding) {
                if (in_array($finding->id, $ignoredIds, true) === $ignored) {
                    $findings[] = $finding;
                }
            }
        }

        // keeps the order of problems with the same severity
        usort(
            $findings,
            static fn(Finding $first, Finding $second): int => $second->isCritical() <=> $first->isCritical()
        );

        return $findings;
    }

    /**
     * Returns the saved solution of a problem.
     *
     * @param mixed $values
     *
     * @return Solution|null
     */
    private function getSolution(mixed $values): ?Solution
    {
        $state = $this->data->getString($values, 'solution');

        return $state === '' ? null :
            new Solution($state, $this->data->getString($values, 'fix'), $this->data->getStrings($values, 'blockers'));
    }

    /**
     * Returns a saved number.
     *
     * @param string $key
     *
     * @return int
     */
    private function getInteger(string $key): int
    {
        return $this->variables->intValue($this->getValues()[ $key ] ?? 0);
    }

    /**
     * Returns the saved values.
     *
     * @return array
     * @phpstan-return array<int|string, mixed>
     */
    private function getValues(): array
    {
        if ($this->values === null) {
            $values = $this->flagManager->getFlagData(self::FLAG);

            $this->values = is_array($values) ? $values : [];
        }

        return $this->values;
    }
}
