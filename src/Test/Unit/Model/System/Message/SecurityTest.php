<?php

declare(strict_types=1);

/**
 * @author      Andreas Knollmann
 * @copyright   Copyright (c) 2014-2026 Softwareentwicklung Andreas Knollmann
 * @license     http://www.opensource.org/licenses/mit-license.php MIT
 */

namespace Infrangible\SecurityPatches\Test\Unit\Model\System\Message;

use Infrangible\SecurityPatches\Model\Config;
use Infrangible\SecurityPatches\Model\Finding;
use Infrangible\SecurityPatches\Model\Status;
use Infrangible\SecurityPatches\Model\System\Message\Security;
use Magento\Framework\AuthorizationInterface;
use Magento\Framework\Escaper;
use Magento\Framework\Notification\MessageInterface;
use Magento\Framework\Stdlib\DateTime\DateTime;
use Magento\Framework\UrlInterface;
use PHPUnit\Framework\TestCase;

/**
 * Tests the message of the admin about the security problems.
 */
class SecurityTest extends TestCase
{
    /**
     * Creates the message.
     *
     * @param list<string> $severities the severities of the problems
     * @param bool $outdated whether the last check is too long ago
     * @param bool $allowed whether the admin user may see the report
     * @param bool $enabled whether the regular check is enabled
     *
     * @return Security
     */
    private function createMessage(
        array $severities,
        bool $outdated = false,
        bool $allowed = true,
        bool $enabled = true
    ): Security {
        $config = $this->createStub(Config::class);
        $config->method('isEnabled')->willReturn($enabled);

        $status = $this->createStub(Status::class);
        $status->method('isOutdated')->willReturn($outdated);
        $status->method('getFindings')->willReturn(
            array_map(
                static fn(string $severity): Finding => new Finding(Finding::PATCH_MISSING, 'a', $severity, 'a'),
                $severities
            )
        );

        $dateTime = $this->createStub(DateTime::class);
        $dateTime->method('gmtTimestamp')->willReturn(1);

        $authorization = $this->createStub(AuthorizationInterface::class);
        $authorization->method('isAllowed')->willReturn($allowed);

        $urlBuilder = $this->createStub(UrlInterface::class);
        $urlBuilder->method('getUrl')->willReturn('https://shop.test/admin/');

        $escaper = $this->createStub(Escaper::class);
        $escaper->method('escapeHtml')->willReturnCallback(fn(string $text): string => htmlspecialchars($text));
        $escaper->method('escapeUrl')->willReturnCallback(fn(string $url): string => htmlspecialchars($url));

        return new Security($config, $status, $dateTime, $authorization, $urlBuilder, $escaper);
    }

    /**
     * The message names the number of the problems and links to the report.
     */
    public function testShowsProblems(): void
    {
        $message = $this->createMessage(['warning', 'critical']);

        $this->assertTrue($message->isDisplayed());
        $this->assertSame(MessageInterface::SEVERITY_CRITICAL, $message->getSeverity());
        $this->assertSame(
            'Security problems of the shop: 2. <a href="https://shop.test/admin/">Show details</a>',
            $message->getText()
        );
        $this->assertSame(MessageInterface::SEVERITY_MAJOR, $this->createMessage(['warning'])->getSeverity());
        $this->assertNotSame($message->getIdentity(), $this->createMessage(['warning'])->getIdentity());
    }

    /**
     * A check that does not run is shown as well, unless it is disabled.
     */
    public function testShowsACheckThatDoesNotRun(): void
    {
        $this->assertTrue($this->createMessage([], true)->isDisplayed());
        $this->assertFalse($this->createMessage([], true, true, false)->isDisplayed());
        $this->assertFalse($this->createMessage([])->isDisplayed());
        $this->assertFalse($this->createMessage(['critical'], true, false)->isDisplayed());
    }
}
