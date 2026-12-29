<?php

declare(strict_types=1);

/**
 * @author      Andreas Knollmann
 * @copyright   Copyright (c) 2014-2026 Softwareentwicklung Andreas Knollmann
 * @license     http://www.opensource.org/licenses/mit-license.php MIT
 */

namespace Infrangible\SecurityPatches\Model;

use FeWeDev\Base\Variables;
use Infrangible\SimpleMail\Model\MailFactory;
use Magento\Framework\App\Area;
use Magento\Framework\Exception\MailException;
use Magento\Framework\FlagManager;
use Magento\Store\Model\App\Emulation;
use Magento\Store\Model\Store;
use Psr\Log\LoggerInterface;

/**
 * Sends the emails: about new problems at once, about the same ones again after some days, and when all are solved.
 */
class Notifier
{
    /** The flag with the content and the time of the last email. */
    public const FLAG = 'infrangible_securitypatches_email';

    /** The entry of the last email for a check that does not work. */
    public const OUTDATED = 'check-outdated';

    /** The seconds of a day. */
    public const DAY = 86400;

    /** A reminder may be sent some minutes early, because the check does not start at the same second every day. */
    public const TOLERANCE = 1800;

    /** The states of problems that nobody can solve at the moment. */
    private const UNSOLVABLE = [Solution::BLOCKED, Solution::NONE];

    /**
     * @param Config $config
     * @param Status $status
     * @param Texts $texts
     * @param MailFactory $mailFactory
     * @param Emulation $emulation
     * @param FlagManager $flagManager
     * @param Data $data
     * @param Variables $variables
     * @param LoggerInterface $logging
     */
    public function __construct(
        protected Config $config,
        protected Status $status,
        protected Texts $texts,
        protected MailFactory $mailFactory,
        protected Emulation $emulation,
        protected FlagManager $flagManager,
        protected Data $data,
        protected Variables $variables,
        protected LoggerInterface $logging
    ) {
    }

    /**
     * Sends an email if there is something to say.
     *
     * @param int $time the current time
     *
     * @return void
     */
    public function notify(int $time): void
    {
        $receivers = $this->config->getReceivers();

        if (count($receivers) === 0) {
            return;
        }

        $findings = $this->status->getFindings();
        $isOutdated = $this->status->getCompleteTime() > 0 && $this->status->isOutdated($time);
        $ids = array_map(static fn(Finding $finding): string => $finding->id, $findings);

        if ($isOutdated) {
            $ids[] = self::OUTDATED;
        }

        $last = $this->flagManager->getFlagData(self::FLAG);
        $lastIds = $this->data->getStrings($last, 'ids');
        $lastTime = $this->variables->intValue(is_array($last) ? $last[ 'time' ] ?? 0 : 0);

        $lastSolutions = $this->data->getArray($last, 'solutions');
        $solutions = $this->getSolutions($lastSolutions);
        $solvable = $this->getNewlySolvable($lastSolutions);

        if (count($solvable) === 0 && ! $this->isDue($ids, $lastIds, $solutions, $time - $lastTime)) {
            // solved problems are forgotten, so they are new if they come back
            $knownIds = count($ids) < count($lastIds) && count($ids) > 0 ? $ids : $lastIds;

            if ($knownIds !== $lastIds || $solutions !== $lastSolutions) {
                $this->flagManager->saveFlag(
                    self::FLAG,
                    ['ids' => $knownIds, 'time' => $lastTime, 'solutions' => $solutions]
                );
            }

            return;
        }

        if ($this->send($receivers, $findings, $solvable, $isOutdated)) {
            $this->flagManager->saveFlag(self::FLAG, ['ids' => $ids, 'time' => $time, 'solutions' => $solutions]);
        }
    }

    /**
     * Returns whether the problems can be solved, also the ignored ones.
     *
     * @param array $lastSolutions
     * @phpstan-param array<int|string, mixed> $lastSolutions
     *
     * @return array
     * @phpstan-return array<string, string> ID => state
     */
    private function getSolutions(array $lastSolutions): array
    {
        $solutions = [];

        foreach ([...$this->status->getFindings(), ...$this->status->getIgnoredFindings()] as $finding) {
            // the last state counts while the solution cannot be looked up
            $state = $finding->solution->state ?? $this->data->getString($lastSolutions, $finding->id);

            if ($state !== '') {
                $solutions[ $finding->id ] = $state;
            }
        }

        ksort($solutions);

        return $solutions;
    }

    /**
     * Returns the problems that had no solution until now, also the ignored ones.
     *
     * @param array $lastSolutions
     * @phpstan-param array<int|string, mixed> $lastSolutions
     *
     * @return array
     * @phpstan-return list<Finding>
     */
    private function getNewlySolvable(array $lastSolutions): array
    {
        return array_values(
            array_filter(
                [...$this->status->getFindings(), ...$this->status->getIgnoredFindings()],
                fn(Finding $finding): bool => $finding->solution?->state === Solution::AVAILABLE &&
                    in_array($this->data->getString($lastSolutions, $finding->id), self::UNSOLVABLE, true)
            )
        );
    }

    /**
     * Checks whether there is a problem to remind of. Limited problems without a solution are only reported once.
     *
     * @param array $solutions
     * @phpstan-param array<string, string> $solutions ID => state
     *
     * @return bool
     */
    private function hasReminder(array $solutions): bool
    {
        foreach ($this->status->getFindings() as $finding) {
            if ($finding->isCritical() || ! in_array($solutions[ $finding->id ] ?? '', self::UNSOLVABLE, true)) {
                return true;
            }
        }

        return $this->status->isOutdated($this->status->getTime());
    }

    /**
     * Checks whether an email has to be sent.
     *
     * @param array $ids
     * @param array $lastIds
     * @param array $solutions
     * @param int $age the seconds since the last email
     *
     * @phpstan-param list<string> $ids
     * @phpstan-param list<string> $lastIds
     * @phpstan-param array<string, string> $solutions ID => state
     *
     * @return bool
     */
    private function isDue(array $ids, array $lastIds, array $solutions, int $age): bool
    {
        if (count($ids) === 0) {
            // the last email was about problems, and now all sources say that they are solved
            return count($lastIds) > 0 && count($this->status->getErrors()) === 0;
        }

        if (count(array_diff($ids, $lastIds)) > 0) {
            return true;
        }

        $days = $this->config->getReminderDays();

        return $days > 0 && $age >= $days * self::DAY - self::TOLERANCE &&
            $this->hasReminder($solutions);
    }

    /**
     * Sends the email in the language of the admin.
     *
     * @param array $receivers
     * @param array $findings
     * @param array $solvable the problems with a new solution
     * @param bool $isOutdated
     *
     * @phpstan-param list<string> $receivers
     * @phpstan-param list<Finding> $findings
     * @phpstan-param list<Finding> $solvable
     *
     * @return bool
     */
    private function send(array $receivers, array $findings, array $solvable, bool $isOutdated): bool
    {
        $this->emulation->startEnvironmentEmulation(Store::DEFAULT_STORE_ID, Area::AREA_ADMINHTML, true);

        try {
            $mail = $this->mailFactory->create();

            $mail->addSender($this->config->getSenderEmail(), $this->config->getSenderName());
            $mail->setSubject($this->getSubject($findings, $solvable, $isOutdated));
            $mail->setBody($this->getBody($findings, $solvable, $isOutdated));

            foreach ($receivers as $receiver) {
                $mail->addReceiver($receiver);
            }

            $mail->send();

            return true;
        } catch (MailException $exception) {
            $this->logging->error($exception);

            return false;
        } finally {
            $this->emulation->stopEnvironmentEmulation();
        }
    }

    /**
     * Returns the subject.
     *
     * @param array $findings
     * @param array $solvable the problems with a new solution
     * @param bool $isOutdated
     *
     * @phpstan-param list<Finding> $findings
     * @phpstan-param list<Finding> $solvable
     *
     * @return string
     */
    private function getSubject(array $findings, array $solvable, bool $isOutdated): string
    {
        if (count($solvable) > 0) {
            return __('New solutions for security problems of %1: %2', $this->config->getShopUrl(), count($solvable))
                ->render();
        }

        if (count($findings) > 0) {
            return __('Security problems of %1: %2', $this->config->getShopUrl(), count($findings))->render();
        }

        return $isOutdated ?
            __('The security check of %1 does not work', $this->config->getShopUrl())->render() :
            __('All security problems of %1 are solved', $this->config->getShopUrl())->render();
    }

    /**
     * Returns the text.
     *
     * @param array $findings
     * @param array $solvable the problems with a new solution
     * @param bool $isOutdated
     *
     * @phpstan-param list<Finding> $findings
     * @phpstan-param list<Finding> $solvable
     *
     * @return string
     */
    private function getBody(array $findings, array $solvable, bool $isOutdated): string
    {
        $blocks = [];

        if (count($solvable) > 0) {
            $blocks[] = __('These problems can be solved now:')->render();

            foreach ($solvable as $finding) {
                $blocks[] = $this->getBlock($finding);
            }

            $solvableIds = array_map(static fn(Finding $finding): string => $finding->id, $solvable);
            $findings = array_filter(
                $findings,
                static fn(Finding $finding): bool => ! in_array($finding->id, $solvableIds, true)
            );

            if (count($findings) > 0) {
                $blocks[] = __('Other problems:')->render();
            }
        }

        foreach ($findings as $finding) {
            $blocks[] = $this->getBlock($finding);
        }

        if ($isOutdated) {
            $blocks[] = implode(
                "\n",
                [
                    __('The security check could not reach all of its sources for more than a day.')->render(),
                    ...$this->status->getErrors()
                ]
            );
        }

        if (count($blocks) === 0) {
            $blocks[] = __('The last check found no security problems.')->render();
        }

        $blocks[] = __('Details are in the admin under System > Tools > Security Patches.')->render();

        return implode("\n\n", $blocks) . "\n";
    }

    /**
     * Returns the text about a problem.
     *
     * @param Finding $finding
     *
     * @return string
     */
    private function getBlock(Finding $finding): string
    {
        $lines = [
            sprintf(
                '%s: %s',
                $this->texts->getSeverity($finding)->render(),
                $this->texts->getMessage($finding)->render()
            ),
            $this->texts->getAdvice($finding)->render(),
            implode(', ', $finding->cves),
            $finding->link
        ];

        return implode("\n", array_filter($lines, static fn(string $line): bool => $line !== ''));
    }
}
