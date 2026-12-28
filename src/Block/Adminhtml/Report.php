<?php

declare(strict_types=1);

/**
 * @author      Andreas Knollmann
 * @copyright   Copyright (c) 2014-2026 Softwareentwicklung Andreas Knollmann
 * @license     http://www.opensource.org/licenses/mit-license.php MIT
 */

namespace Infrangible\SecurityPatches\Block\Adminhtml;

use Infrangible\SecurityPatches\Model\Config;
use Infrangible\SecurityPatches\Model\Finding;
use Infrangible\SecurityPatches\Model\Installation;
use Infrangible\SecurityPatches\Model\Status;
use Infrangible\SecurityPatches\Model\Texts;
use Magento\Backend\Block\Template;
use Magento\Backend\Block\Template\Context;
use Magento\Framework\Phrase;

/**
 * The report of the security problems of the shop.
 */
class Report extends Template
{
    /**
     * @param Context $context
     * @param Status $status
     * @param Texts $texts
     * @param Installation $installation
     * @param Config $config
     * @param array $data
     * @phpstan-param array<string, mixed> $data
     */
    public function __construct(
        Context $context,
        protected Status $status,
        protected Texts $texts,
        protected Installation $installation,
        protected Config $config,
        array $data = []
    ) {
        parent::__construct($context, $data);
    }

    /**
     * Returns the problems, the critical ones first.
     *
     * @return array
     * @phpstan-return list<Finding>
     */
    public function getFindings(): array
    {
        return $this->status->getFindings();
    }

    /**
     * Returns the problems that are ignored by the settings.
     *
     * @return array
     * @phpstan-return list<Finding>
     */
    public function getIgnoredFindings(): array
    {
        return $this->status->getIgnoredFindings();
    }

    /**
     * Returns the messages of the sources that were not available.
     *
     * @return array
     * @phpstan-return list<string>
     */
    public function getErrors(): array
    {
        return $this->status->getErrors();
    }

    /**
     * Returns the version of Magento.
     *
     * @return string
     */
    public function getMagentoVersion(): string
    {
        return $this->installation->getMagentoVersion();
    }

    /**
     * Returns the time of the last check in the time zone of the admin.
     *
     * @return string|null null if the shop was never checked
     */
    public function getCheckedAt(): ?string
    {
        $time = $this->status->getTime();

        return $time === 0 ? null : $this->formatDate(gmdate('Y-m-d H:i:s', $time), \IntlDateFormatter::MEDIUM, true);
    }

    /**
     * Checks whether somebody receives the emails.
     *
     * @return bool
     */
    public function hasReceivers(): bool
    {
        return count($this->config->getReceivers()) > 0;
    }

    /**
     * Returns what a problem is.
     *
     * @param Finding $finding
     *
     * @return Phrase
     */
    public function getMessage(Finding $finding): Phrase
    {
        return $this->texts->getMessage($finding);
    }

    /**
     * Returns how to solve a problem.
     *
     * @param Finding $finding
     *
     * @return Phrase
     */
    public function getAdvice(Finding $finding): Phrase
    {
        return $this->texts->getAdvice($finding);
    }

    /**
     * Returns the label of the severity of a problem.
     *
     * @param Finding $finding
     *
     * @return Phrase
     */
    public function getSeverityLabel(Finding $finding): Phrase
    {
        return $this->texts->getSeverity($finding);
    }

    /**
     * Returns the address of the check.
     *
     * @return string
     */
    public function getCheckUrl(): string
    {
        return $this->getUrl('*/*/check');
    }

    /**
     * Returns the address of the settings of the module.
     *
     * @return string
     */
    public function getConfigUrl(): string
    {
        return $this->getUrl('adminhtml/system_config/edit', ['section' => Config::SECTION]);
    }
}
