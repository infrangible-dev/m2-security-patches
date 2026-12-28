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
use Infrangible\SecurityPatches\Model\Status;
use Magento\Framework\FlagManager;
use PHPUnit\Framework\TestCase;

/**
 * Tests saving and reading the result of the check.
 */
class StatusTest extends TestCase
{
    /**
     * Returns the IDs of the problems.
     *
     * @param list<Finding> $findings
     *
     * @return list<string>
     */
    private function getIds(array $findings): array
    {
        return array_map(static fn(Finding $finding): string => $finding->id, $findings);
    }

    /**
     * Critical problems come first, then the order of the sources and the newest ones count. Ignored ones are separate,
     * and the time of a complete check is kept.
     */
    public function testSavesAndSortsTheProblems(): void
    {
        $saved = null;

        $flagManager = $this->createStub(FlagManager::class);
        $flagManager->method('getFlagData')->willReturnCallback(
            static function () use (&$saved): mixed {
                return $saved;
            }
        );
        $flagManager->method('saveFlag')->willReturnCallback(
            static function (string $code, mixed $value) use (&$saved): bool {
                $saved = json_decode((string)json_encode($value), true);

                return $code !== '';
            }
        );

        $config = $this->createStub(Config::class);
        $config->method('getIgnoredIds')->willReturn(['ignored']);

        $variables = new Variables();
        $create = static fn(): Status => new Status($flagManager, $config, new Data($variables), $variables);

        $this->assertTrue($create()->isOutdated(Status::MAXIMUM_AGE + 1));

        $findings = [
            'first'  => [
                new Finding(Finding::PATCH_MISSING, 'warning', 'warning', 'x', '', '', '', '2026-10-01'),
                new Finding(Finding::PATCH_MISSING, 'old', 'critical', 'x', '', '', '', '2026-07-01', ['CVE-2026-1']),
                new Finding(Finding::PATCH_MISSING, 'newer', 'critical', 'x', '', '', '', '2026-07-02')
            ],
            'second' => [
                new Finding(Finding::PATCH_MISSING, 'new', 'critical', 'x', '', '', '', '2026-08-01'),
                new Finding(Finding::PATCH_MISSING, 'ignored', 'critical', 'x')
            ]
        ];

        $create()->save($findings, [], 1000);
        $create()->save($findings, ['second' => 'no connection'], 2000);

        $status = $create();

        $this->assertSame(['newer', 'old', 'new', 'warning'], $this->getIds($status->getFindings()));
        $this->assertSame(['ignored'], $this->getIds($status->getIgnoredFindings()));
        $this->assertSame(['CVE-2026-1'], $status->getFindings()[ 1 ]->cves);
        $this->assertSame(['no connection'], $status->getErrors());
        $this->assertSame(2000, $status->getTime());
        $this->assertSame(1000, $status->getCompleteTime());
        $this->assertFalse($status->isOutdated(2000));
        $this->assertTrue($status->isOutdated(1001 + Status::MAXIMUM_AGE));
    }
}
