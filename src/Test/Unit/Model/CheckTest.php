<?php

declare(strict_types=1);

/**
 * @author      Andreas Knollmann
 * @copyright   Copyright (c) 2014-2026 Softwareentwicklung Andreas Knollmann
 * @license     http://www.opensource.org/licenses/mit-license.php MIT
 */

namespace Infrangible\SecurityPatches\Test\Unit\Model;

use Infrangible\SecurityPatches\Model\Check;
use Infrangible\SecurityPatches\Model\Finding;
use Infrangible\SecurityPatches\Model\Notifier;
use Infrangible\SecurityPatches\Model\Source\SourceInterface;
use Infrangible\SecurityPatches\Model\Status;
use Magento\Framework\Stdlib\DateTime\DateTime;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * Tests the check with several sources.
 */
class CheckTest extends TestCase
{
    /**
     * A source that is not available keeps its last problems, the others are checked nevertheless.
     */
    public function testKeepsTheProblemsOfAnUnavailableSource(): void
    {
        $old = new Finding(Finding::PATCH_MISSING, 'old', 'critical', 'old');
        $new = new Finding(Finding::PATCH_MISSING, 'new', 'critical', 'new');

        $broken = $this->createStub(SourceInterface::class);
        $broken->method('getFindings')->willThrowException(new RuntimeException('no connection'));

        $working = $this->createStub(SourceInterface::class);
        $working->method('getFindings')->willReturn([$new]);

        $dateTime = $this->createStub(DateTime::class);
        $dateTime->method('gmtTimestamp')->willReturn(5);

        $status = $this->createMock(Status::class);
        $status->method('getSourceFindings')->willReturn([$old]);
        $status->expects($this->once())
            ->method('save')
            ->with(['broken' => [$old], 'working' => [$new]], ['broken' => 'no connection'], 5);

        $notifier = $this->createMock(Notifier::class);
        $notifier->expects($this->once())->method('notify')->with(5);

        $check = new Check(
            $status,
            $notifier,
            $dateTime,
            $this->createStub(LoggerInterface::class),
            ['broken' => $broken, 'working' => $working]
        );

        $check->run();
    }
}
