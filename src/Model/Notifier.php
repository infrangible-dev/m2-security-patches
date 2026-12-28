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

        if (! $this->isDue($ids, $lastIds, $time - $lastTime)) {
            // solved problems are forgotten, so they are new if they come back
            if (count($ids) < count($lastIds) && count($ids) > 0) {
                $this->flagManager->saveFlag(self::FLAG, ['ids' => $ids, 'time' => $lastTime]);
            }

            return;
        }

        if ($this->send($receivers, $findings, $isOutdated)) {
            $this->flagManager->saveFlag(self::FLAG, ['ids' => $ids, 'time' => $time]);
        }
    }

    /**
     * Checks whether an email has to be sent.
     *
     * @param array $ids
     * @param array $lastIds
     * @param int $age the seconds since the last email
     *
     * @phpstan-param list<string> $ids
     * @phpstan-param list<string> $lastIds
     *
     * @return bool
     */
    private function isDue(array $ids, array $lastIds, int $age): bool
    {
        if (count($ids) === 0) {
            // the last email was about problems, and now all sources say that they are solved
            return count($lastIds) > 0 && count($this->status->getErrors()) === 0;
        }

        if (count(array_diff($ids, $lastIds)) > 0) {
            return true;
        }

        $days = $this->config->getReminderDays();

        return $days > 0 && $age >= $days * self::DAY - self::TOLERANCE;
    }

    /**
     * Sends the email in the language of the admin.
     *
     * @param array $receivers
     * @param array $findings
     * @param bool $isOutdated
     *
     * @phpstan-param list<string> $receivers
     * @phpstan-param list<Finding> $findings
     *
     * @return bool
     */
    private function send(array $receivers, array $findings, bool $isOutdated): bool
    {
        $this->emulation->startEnvironmentEmulation(Store::DEFAULT_STORE_ID, Area::AREA_ADMINHTML, true);

        try {
            $mail = $this->mailFactory->create();

            $mail->addSender($this->config->getSenderEmail(), $this->config->getSenderName());
            $mail->setSubject($this->getSubject($findings, $isOutdated));
            $mail->setBody($this->getBody($findings, $isOutdated));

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
     * @param bool $isOutdated
     *
     * @phpstan-param list<Finding> $findings
     *
     * @return string
     */
    private function getSubject(array $findings, bool $isOutdated): string
    {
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
     * @param bool $isOutdated
     *
     * @phpstan-param list<Finding> $findings
     *
     * @return string
     */
    private function getBody(array $findings, bool $isOutdated): string
    {
        $blocks = [];

        foreach ($findings as $finding) {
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

            $blocks[] = implode("\n", array_filter($lines, static fn(string $line): bool => $line !== ''));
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
}
