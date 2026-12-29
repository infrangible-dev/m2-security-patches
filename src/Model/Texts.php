<?php

declare(strict_types=1);

/**
 * @author      Andreas Knollmann
 * @copyright   Copyright (c) 2014-2026 Softwareentwicklung Andreas Knollmann
 * @license     http://www.opensource.org/licenses/mit-license.php MIT
 */

namespace Infrangible\SecurityPatches\Model;

use Magento\Framework\Phrase;

/**
 * The descriptions of the problems.
 */
class Texts
{
    /**
     * Returns what the problem is.
     *
     * @param Finding $finding
     *
     * @return Phrase
     */
    public function getMessage(Finding $finding): Phrase
    {
        return match ($finding->code) {
            Finding::PATCH_MISSING       => __('The security patch %1 is missing.', $finding->subject),
            Finding::PATCH_INCOMPLETE    => __('The security patch %1 is only partly installed.', $finding->subject),
            Finding::PATCH_UNKNOWN       => __(
                'Nobody can tell whether the security patch %1 is installed, because files were changed.',
                $finding->subject
            ),
            Finding::PATCH_LOCKED        => __(
                'The security patch %1 cannot be checked, because Adobe requires a login for it.',
                $finding->subject
            ),
            Finding::PATCH_COMMERCE_ONLY => __(
                'Adobe offers the security patch %1 only for Adobe Commerce, not for Magento Open Source.',
                $finding->subject
            ),
            Finding::MAGENTO_OUTDATED    => __(
                'Magento %1 is installed, but %2 is the newest security release.',
                $finding->subject,
                $finding->detail
            ),
            default                      => __(
                'The package %1 %2 has a security hole: %3',
                $finding->subject,
                $finding->detail,
                $finding->title
            )
        };
    }

    /**
     * Returns how to solve the problem.
     *
     * @param Finding $finding
     *
     * @return Phrase
     */
    public function getAdvice(Finding $finding): Phrase
    {
        return match ($finding->code) {
            Finding::PATCH_MISSING       => __('Install the patch, after the older ones.'),
            Finding::PATCH_INCOMPLETE    => __('Install the patch again. Files without it: %1', $finding->detail),
            Finding::PATCH_UNKNOWN       => __('Compare these files with the patch: %1', $finding->detail),
            Finding::PATCH_LOCKED        => __('Check the patch with vendor/bin/patch-status of Adobe.'),
            Finding::PATCH_COMMERCE_ONLY => __('Update to a Magento version that still gets all security patches.'),
            Finding::MAGENTO_OUTDATED    => __('Update Magento, the monthly security patches need this release.'),
            default                      => $this->getPackageAdvice($finding->solution)
        };
    }

    /**
     * Returns how to close the security hole of a package.
     *
     * @param Solution|null $solution
     *
     * @return Phrase
     */
    private function getPackageAdvice(?Solution $solution): Phrase
    {
        return match ($solution?->state) {
            Solution::AVAILABLE => __('Update the package to version %1 or newer.', $solution->version),
            Solution::BLOCKED   => __(
                'Version %1 does not have the hole, but it cannot be installed yet because of: %2',
                $solution->version,
                implode(', ', $solution->blockers)
            ),
            Solution::NONE      => __('There is no version without this security hole yet.'),
            default             => __('Update the package.')
        };
    }

    /**
     * Returns the label of the severity.
     *
     * @param Finding $finding
     *
     * @return Phrase
     */
    public function getSeverity(Finding $finding): Phrase
    {
        return $finding->isCritical() ? __('Critical') : __('Warning');
    }
}
