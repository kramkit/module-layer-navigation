<?php

declare(strict_types=1);

namespace KramKit\LayerNavigation\Test\Unit;

use KramKit\LayerNavigation\Model\Brand\Context;
use KramKit\LayerNavigation\Model\RequestResetInterface;
use Magento\Framework\ObjectManager\ResetAfterRequestInterface;
use PHPUnit\Framework\TestCase;

final class RequestResetTest extends TestCase
{
    public function testBrandContextUsesMagentoRequestResetWhenAvailable(): void
    {
        $context = new Context();
        self::assertInstanceOf(RequestResetInterface::class, $context);
        self::assertSame(
            interface_exists(ResetAfterRequestInterface::class),
            $context instanceof ResetAfterRequestInterface
        );

        $context->set(['name' => 'Amber'], 'manufacturer');
        $context->_resetState();

        self::assertNull($context->brand());
        self::assertSame('', $context->attribute());
    }
}
