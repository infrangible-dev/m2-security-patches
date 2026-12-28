<?php

declare(strict_types=1);

/**
 * @author      Andreas Knollmann
 * @copyright   Copyright (c) 2014-2026 Softwareentwicklung Andreas Knollmann
 * @license     http://www.opensource.org/licenses/mit-license.php MIT
 */

namespace Infrangible\SecurityPatches\Model;

use FeWeDev\Base\Variables;
use Infrangible\Core\Helper\Stores;

/**
 * The settings of the module.
 */
class Config
{
    /** The section of the settings. */
    public const SECTION = 'infrangible_securitypatches';

    /** The domain of the sample addresses that Magento is installed with. */
    public const SAMPLE_DOMAIN = '@example.com';

    /**
     * @param Stores $storeHelper
     * @param Variables $variables
     */
    public function __construct(protected Stores $storeHelper, protected Variables $variables)
    {
    }

    /**
     * Checks whether the shop is checked regularly.
     *
     * @return bool
     */
    public function isEnabled(): bool
    {
        return $this->storeHelper->getDefaultConfigFlag(self::SECTION . '/general/enable');
    }

    /**
     * Checks whether the packages from packagist.org are checked.
     *
     * @return bool
     */
    public function isPackageCheckEnabled(): bool
    {
        return $this->storeHelper->getDefaultConfigFlag(self::SECTION . '/general/packages');
    }

    /**
     * Returns the IDs of the problems that the admin does not want to see.
     *
     * @return array
     * @phpstan-return list<string>
     */
    public function getIgnoredIds(): array
    {
        return $this->getList('/general/ignore');
    }

    /**
     * Returns the receivers of the emails: the entered ones, or the general contact of the shop.
     *
     * @return array
     * @phpstan-return list<string> empty if no emails are sent
     */
    public function getReceivers(): array
    {
        if (! $this->storeHelper->getDefaultConfigFlag(self::SECTION . '/email/enable')) {
            return [];
        }

        $receivers = $this->getList('/email/receivers');

        if (count($receivers) === 0) {
            $receivers = [$this->getSenderEmail()];
        }

        return array_values(
            array_filter(
                $receivers,
                static fn(string $receiver): bool => str_contains($receiver, '@') &&
                    ! str_ends_with($receiver, self::SAMPLE_DOMAIN)
            )
        );
    }

    /**
     * Returns the days until the email about the same problems is sent again.
     *
     * @return int 0 for never
     */
    public function getReminderDays(): int
    {
        return $this->variables->intValue(
            $this->storeHelper->getDefaultConfigValue(self::SECTION . '/email/reminder', 0)
        );
    }

    /**
     * Returns the email address of the general contact of the shop.
     *
     * @return string
     */
    public function getSenderEmail(): string
    {
        return $this->getValue('trans_email/ident_general/email');
    }

    /**
     * Returns the name of the general contact of the shop.
     *
     * @return string
     */
    public function getSenderName(): string
    {
        return $this->getValue('trans_email/ident_general/name');
    }

    /**
     * Returns the address of the shop.
     *
     * @return string
     */
    public function getShopUrl(): string
    {
        return $this->getValue('web/secure/base_url');
    }

    /**
     * Returns the entries of a setting that are separated by lines, commas or spaces.
     *
     * @param string $path
     *
     * @return array
     * @phpstan-return list<string>
     */
    private function getList(string $path): array
    {
        $entries = preg_split('/[\s,;]+/', $this->getValue(self::SECTION . $path), -1, PREG_SPLIT_NO_EMPTY);

        return $entries === false ? [] : array_values(array_unique($entries));
    }

    /**
     * Returns a setting as text.
     *
     * @param string $path
     *
     * @return string
     */
    private function getValue(string $path): string
    {
        return trim($this->variables->stringValueOrDefault($this->storeHelper->getDefaultConfigValue($path)));
    }
}
