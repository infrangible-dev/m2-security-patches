<?php

declare(strict_types=1);

/**
 * @author      Andreas Knollmann
 * @copyright   Copyright (c) 2014-2026 Softwareentwicklung Andreas Knollmann
 * @license     http://www.opensource.org/licenses/mit-license.php MIT
 */

namespace Infrangible\SecurityPatches\Test\Unit\Model;

use FeWeDev\Base\Variables;
use Infrangible\SecurityPatches\Model\Config;
use Infrangible\SecurityPatches\Model\Data;
use Infrangible\SecurityPatches\Model\Finding;
use Infrangible\SecurityPatches\Model\Notifier;
use Infrangible\SecurityPatches\Model\Status;
use Infrangible\SecurityPatches\Model\Texts;
use Infrangible\SimpleMail\Model\Mail;
use Infrangible\SimpleMail\Model\MailFactory;
use Magento\Framework\FlagManager;
use Magento\Store\Model\App\Emulation;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * Tests when emails are sent.
 */
class NotifierTest extends TestCase
{
    /** The time of the check. */
    private const TIME = 1000000;

    /**
     * Checks whether an email is sent.
     *
     * @param list<string> $ids the current problems
     * @param array<string, mixed>|null $last the last email
     * @param list<string> $errors
     * @param int $reminderDays
     * @param list<string> $receivers
     *
     * @return bool
     */
    private function isSent(
        array $ids,
        ?array $last,
        array $errors = [],
        int $reminderDays = 1,
        array $receivers = ['admin@shop.test']
    ): bool {
        $config = $this->createStub(Config::class);
        $config->method('getReceivers')->willReturn($receivers);
        $config->method('getReminderDays')->willReturn($reminderDays);

        $status = $this->createStub(Status::class);
        $status->method('getErrors')->willReturn($errors);
        $status->method('getFindings')->willReturn(
            array_map(
                static fn(string $id): Finding => new Finding(Finding::PATCH_MISSING, $id, 'critical', $id),
                $ids
            )
        );

        $flagManager = $this->createStub(FlagManager::class);
        $flagManager->method('getFlagData')->willReturn($last);

        $sent = false;

        $mail = $this->createStub(Mail::class);
        $mail->method('send')->willReturnCallback(
            static function () use (&$sent): void {
                $sent = true;
            }
        );

        $mailFactory = $this->createStub(MailFactory::class);
        $mailFactory->method('create')->willReturn($mail);

        $notifier = new Notifier(
            $config,
            $status,
            new Texts(),
            $mailFactory,
            $this->createStub(Emulation::class),
            $flagManager,
            new Data(new Variables()),
            new Variables(),
            $this->createStub(LoggerInterface::class)
        );

        $notifier->notify(self::TIME);

        return $sent;
    }

    /**
     * New problems are sent at once, known ones only after the reminder time.
     */
    public function testSendsNewProblemsAndReminders(): void
    {
        $recent = ['ids' => ['a', 'b'], 'time' => self::TIME - 3600];
        $yesterday = ['ids' => ['a', 'b'], 'time' => self::TIME - Notifier::DAY];

        $this->assertTrue($this->isSent(['a'], null));
        $this->assertTrue($this->isSent(['a', 'b', 'c'], $recent));
        $this->assertFalse($this->isSent(['a', 'b'], $recent));
        $this->assertFalse($this->isSent(['a'], $recent));
        $this->assertTrue($this->isSent(['a', 'b'], $yesterday));
        $this->assertFalse($this->isSent(['a', 'b'], $yesterday, [], 0));
        $this->assertFalse($this->isSent(['a', 'b'], $yesterday, [], 2));
        $this->assertFalse($this->isSent(['a'], null, [], 1, []));
    }

    /**
     * Solved problems are sent once, but only if all sources were available.
     */
    public function testSendsThatAllProblemsAreSolved(): void
    {
        $last = ['ids' => ['a'], 'time' => self::TIME - 3600];

        $this->assertTrue($this->isSent([], $last));
        $this->assertFalse($this->isSent([], $last, ['not available']));
        $this->assertFalse($this->isSent([], ['ids' => [], 'time' => self::TIME - 3600]));
        $this->assertFalse($this->isSent([], null));
    }
}
