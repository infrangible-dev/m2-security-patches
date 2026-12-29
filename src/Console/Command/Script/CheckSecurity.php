<?php

declare(strict_types=1);

/**
 * @author      Andreas Knollmann
 * @copyright   Copyright (c) 2014-2026 Softwareentwicklung Andreas Knollmann
 * @license     http://www.opensource.org/licenses/mit-license.php MIT
 */

namespace Infrangible\SecurityPatches\Console\Command\Script;

use Infrangible\Core\Console\Command\Script;
use Infrangible\SecurityPatches\Model\Check;
use Infrangible\SecurityPatches\Model\Status;
use Infrangible\SecurityPatches\Model\Texts;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * Checks the security of the shop and lists the problems. Ends with 1 if there are problems and with 2 if a source was
 * not available, so that a deployment or a monitoring can react.
 */
class CheckSecurity extends Script
{
    /**
     * @param Check $check
     * @param Status $status
     * @param Texts $texts
     */
    public function __construct(protected Check $check, protected Status $status, protected Texts $texts)
    {
    }

    /**
     * Runs the check and lists the problems.
     *
     * @param InputInterface $input
     * @param OutputInterface $output
     *
     * @return int
     */
    public function execute(InputInterface $input, OutputInterface $output): int
    {
        $this->check->run();

        $findings = $this->status->getFindings();
        $errors = $this->status->getErrors();

        foreach ($findings as $finding) {
            $output->writeln(
                [
                    rtrim(
                        sprintf(
                            '%s: %s %s',
                            $this->texts->getSeverity($finding)->render(),
                            $this->texts->getMessage($finding)->render(),
                            implode(', ', $finding->cves)
                        )
                    ),
                    sprintf('  %s', $this->texts->getAdvice($finding)->render())
                ],
                OutputInterface::OUTPUT_RAW
            );
        }

        foreach ($errors as $error) {
            $output->writeln(sprintf('Not available: %s', $error), OutputInterface::OUTPUT_RAW);
        }

        $output->writeln(
            sprintf('Problems: %d, ignored: %d', count($findings), count($this->status->getIgnoredFindings()))
        );

        if (count($findings) > 0) {
            return 1;
        }

        return count($errors) > 0 ? 2 : 0;
    }
}
