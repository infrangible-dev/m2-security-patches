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
use Infrangible\SecurityPatches\Model\Solution;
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
     * @param list<string|Finding> $problems the current problems
     * @param array<string, mixed>|null $last the last email
     * @param list<string> $errors
     * @param int $reminderDays
     * @param list<string> $receivers
     * @param list<Finding> $ignored
     *
     * @return bool
     */
    private function isSent(
        array $problems,
        ?array $last,
        array $errors = [],
        int $reminderDays = 1,
        array $receivers = ['admin@shop.test'],
        array $ignored = []
    ): bool {
        $config = $this->createStub(Config::class);
        $config->method('getReceivers')->willReturn($receivers);
        $config->method('getReminderDays')->willReturn($reminderDays);

        $status = $this->createStub(Status::class);
        $status->method('getErrors')->willReturn($errors);
        $status->method('getFindings')->willReturn(
            array_map(
                static fn(string|Finding $problem): Finding => is_string($problem) ?
                    new Finding(Finding::PATCH_MISSING, $problem, 'critical', $problem) : $problem,
                $problems
            )
        );
        $status->method('getIgnoredFindings')->willReturn($ignored);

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
     * A new solution is sent once, also for an ignored problem. There are no reminders while there is none.
     */
    public function testSendsNewSolutions(): void
    {
        $blocked = ['ids' => ['a'], 'time' => self::TIME - Notifier::DAY, 'solutions' => ['a' => 'blocked']];
        $recent = ['ids' => ['a'], 'time' => self::TIME - 3600, 'solutions' => ['a' => 'none']];
        $solved = ['ids' => ['a'], 'time' => self::TIME - 3600, 'solutions' => ['a' => 'available']];
        $ignored = ['ids' => [], 'time' => 0, 'solutions' => ['a' => 'blocked']];

        $this->assertFalse($this->isSent([$this->createHole('blocked')], $blocked));
        $this->assertTrue($this->isSent([$this->createHole('blocked', 'critical')], $blocked));
        $this->assertTrue($this->isSent([$this->createHole('available')], $recent));
        $this->assertFalse($this->isSent([$this->createHole('available')], $solved));
        $this->assertFalse($this->isSent([$this->createHole('')], $recent));
        $this->assertFalse($this->isSent([$this->createHole('')], $blocked));

        $receivers = ['admin@shop.test'];
        $this->assertTrue($this->isSent([], $ignored, [], 1, $receivers, [$this->createHole('available')]));
        $this->assertFalse($this->isSent([], $ignored, [], 1, $receivers, [$this->createHole('none')]));
        $this->assertFalse($this->isSent([], null, [], 1, $receivers, [$this->createHole('available')]));
    }

    /**
     * Creates the security hole of a package.
     *
     * @param string $solution empty if it is not known
     * @param string $severity
     *
     * @return Finding
     */
    private function createHole(string $solution, string $severity = 'warning'): Finding
    {
        return new Finding(
            Finding::PACKAGE_VULNERABLE,
            'a',
            $severity,
            'a/b',
            '1.0.0',
            solution: $solution === '' ? null : new Solution($solution, '1.0.1')
        );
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
