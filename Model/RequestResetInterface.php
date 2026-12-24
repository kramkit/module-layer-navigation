<?php

declare(strict_types=1);

namespace KramKit\LayerNavigation\Model;

use Magento\Framework\ObjectManager\ResetAfterRequestInterface;

if (interface_exists(ResetAfterRequestInterface::class)) {
    interface RequestResetInterface extends ResetAfterRequestInterface
    {
        // phpcs:ignore PSR2.Methods.MethodDeclaration.Underscore -- Magento defines the request reset method.
        public function _resetState(): void;
    }
} else {
    // phpcs:ignore PSR1.Classes.ClassDeclaration.MultipleClasses -- Only one branch runs on each Magento version.
    interface RequestResetInterface
    {
        // phpcs:ignore PSR2.Methods.MethodDeclaration.Underscore -- Magento defines the request reset method.
        public function _resetState(): void;
    }
}
