<?php

declare(strict_types=1);

/**
 * @author      Andreas Knollmann
 * @copyright   Copyright (c) 2014-2026 Softwareentwicklung Andreas Knollmann
 * @license     http://www.opensource.org/licenses/mit-license.php MIT
 */

namespace Infrangible\SecurityPatches\Model\System\Message;

use Infrangible\SecurityPatches\Model\Config;
use Infrangible\SecurityPatches\Model\Finding;
use Infrangible\SecurityPatches\Model\Status;
use Magento\Framework\AuthorizationInterface;
use Magento\Framework\Escaper;
use Magento\Framework\Notification\MessageInterface;
use Magento\Framework\Stdlib\DateTime\DateTime;
use Magento\Framework\UrlInterface;

/**
 * The message of the admin about security problems, or about a check that does not work, with a link to the report.
 */
class Security implements MessageInterface
{
    /** The permission for the report. */
    public const ADMIN_RESOURCE = 'Infrangible_SecurityPatches::security_patches';

    /**
     * @param Config $config
     * @param Status $status
     * @param DateTime $dateTime
     * @param AuthorizationInterface $authorization
     * @param UrlInterface $urlBuilder
     * @param Escaper $escaper
     */
    public function __construct(
        protected Config $config,
        protected Status $status,
        protected DateTime $dateTime,
        protected AuthorizationInterface $authorization,
        protected UrlInterface $urlBuilder,
        protected Escaper $escaper
    ) {
    }

    /**
     * Returns the identity of the message, which changes with the problems.
     *
     * @return string
     */
    public function getIdentity(): string
    {
        $ids = array_map(static fn(Finding $finding): string => $finding->id, $this->status->getFindings());

        return 'infrangible_securitypatches_' . hash('sha256', implode(' ', $ids) . ($this->isOutdated() ? '!' : ''));
    }

    /**
     * Shows the message to admin users with the permission for the report.
     *
     * @return bool
     */
    public function isDisplayed(): bool
    {
        return $this->authorization->isAllowed(self::ADMIN_RESOURCE) &&
            (count($this->status->getFindings()) > 0 || $this->isOutdated());
    }

    /**
     * Returns the text of the message.
     *
     * @return string
     */
    public function getText(): string
    {
        $count = count($this->status->getFindings());
        $texts = [];

        if ($count > 0) {
            $texts[] = __('Security problems of the shop: %1.', $count)->render();
        }

        if ($this->isOutdated()) {
            $texts[] = __('The security of the shop was not completely checked for more than a day.')->render();
        }

        return sprintf(
            '%s <a href="%s">%s</a>',
            $this->escaper->escapeHtml(implode(' ', $texts)),
            $this->escaper->escapeUrl($this->urlBuilder->getUrl('security_patches/report/index')),
            $this->escaper->escapeHtml(__('Show details')->render())
        );
    }

    /**
     * Returns the severity: critical if attackers can use a problem, else major.
     *
     * @return int
     */
    public function getSeverity(): int
    {
        foreach ($this->status->getFindings() as $finding) {
            if ($finding->isCritical()) {
                return self::SEVERITY_CRITICAL;
            }
        }

        return self::SEVERITY_MAJOR;
    }

    /**
     * Checks whether the regular check does not work.
     *
     * @return bool
     */
    private function isOutdated(): bool
    {
        return $this->config->isEnabled() && $this->status->isOutdated($this->dateTime->gmtTimestamp());
    }
}
