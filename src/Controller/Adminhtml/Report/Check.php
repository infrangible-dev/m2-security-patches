<?php

declare(strict_types=1);

/**
 * @author      Andreas Knollmann
 * @copyright   Copyright (c) 2014-2026 Softwareentwicklung Andreas Knollmann
 * @license     http://www.opensource.org/licenses/mit-license.php MIT
 */

namespace Infrangible\SecurityPatches\Controller\Adminhtml\Report;

use Infrangible\SecurityPatches\Model\Check as SecurityCheck;
use Magento\Backend\App\Action;
use Magento\Backend\App\Action\Context;
use Magento\Backend\Model\View\Result\Redirect;
use Magento\Framework\App\Action\HttpPostActionInterface;
use Magento\Framework\Controller\ResultFactory;

/**
 * Checks the security of the shop now and returns to the report.
 */
class Check extends Action implements HttpPostActionInterface
{
    /** The permission for the report. */
    public const ADMIN_RESOURCE = 'Infrangible_SecurityPatches::security_patches';

    /**
     * @param Context $context
     * @param SecurityCheck $check
     */
    public function __construct(Context $context, protected SecurityCheck $check)
    {
        parent::__construct($context);
    }

    /**
     * Runs the check.
     *
     * @return Redirect
     */
    public function execute(): Redirect
    {
        $this->check->run();

        $this->messageManager->addSuccessMessage(__('The security of the shop was checked.')->render());

        /** @var Redirect $redirect */
        $redirect = $this->resultFactory->create(ResultFactory::TYPE_REDIRECT);

        return $redirect->setPath('*/*/index');
    }
}
