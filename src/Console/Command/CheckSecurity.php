<?php

declare(strict_types=1);

/**
 * @author      Andreas Knollmann
 * @copyright   Copyright (c) 2014-2026 Softwareentwicklung Andreas Knollmann
 * @license     http://www.opensource.org/licenses/mit-license.php MIT
 */

namespace Infrangible\SecurityPatches\Console\Command;

use Infrangible\Core\Console\Command\Command;
use Magento\Framework\App\Area;
use Symfony\Component\Console\Input\InputOption;

/**
 * Console command security:patches:check: checks the security of the shop now and lists the problems.
 */
class CheckSecurity extends Command
{
    /**
     * Returns the name of the command.
     *
     * @return string
     */
    protected function getCommandName(): string
    {
        return 'security:patches:check';
    }

    /**
     * Returns the description of the command.
     *
     * @return string
     */
    protected function getCommandDescription(): string
    {
        return 'Lists missing security patches and packages with known security holes, ends with 1 if there are any';
    }

    /**
     * Returns the options of the command.
     *
     * @return array
     * @phpstan-return array<InputOption>
     */
    protected function getCommandDefinition(): array
    {
        return [];
    }

    /**
     * Returns the class name of the script that the command runs.
     *
     * @return string
     */
    protected function getClassName(): string
    {
        return Script\CheckSecurity::class;
    }

    /**
     * Returns the area that the script runs in.
     *
     * @return string
     */
    protected function getArea(): string
    {
        return Area::AREA_ADMINHTML;
    }
}
