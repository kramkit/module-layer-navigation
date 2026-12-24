<?php

declare(strict_types=1);

namespace KramKit\LayerNavigation\Test\Unit;

use KramKit\LayerNavigation\Model\Cache\ListingPurge;
use Magento\Framework\Event\ManagerInterface;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use stdClass;

final class ListingPurgeTest extends TestCase
{
    public function testVarnishFailureSurfacesAfterDispatchAndCanBeRetried(): void
    {
        $events = $this->createMock(ManagerInterface::class);
        $purge = new ListingPurge($events);
        $client = new stdClass();
        $results = [false, true];
        $completed = 0;
        $events->expects(self::exactly(2))->method('dispatch')->willReturnCallback(
            static function (string $name, array $data) use ($purge, $client, &$results, &$completed): void {
                self::assertSame('clean_cache_by_tags', $name);
                self::assertSame(['kk_navigation_list_s_2'], $data['object']->getIdentities());
                $result = array_shift($results);
                self::assertSame(
                    $result,
                    $purge->afterSendPurgeRequest($client, $result, ['((^|,)kk_navigation_list_s_2(,|$))'])
                );
                $completed++;
            }
        );

        try {
            $purge->forStore(2);
            self::fail('A failed Varnish purge should keep the invalidation pending.');
        } catch (RuntimeException $exception) {
            self::assertSame('Unable to purge the store listing cache.', $exception->getMessage());
        }
        self::assertSame(1, $completed);
        $purge->forStore(2);
        self::assertSame(2, $completed);
    }

    public function testUnrelatedPurgeResultsAreLeftAlone(): void
    {
        $events = $this->createMock(ManagerInterface::class);
        $purge = new ListingPurge($events);
        $client = new stdClass();
        $events->expects(self::once())->method('dispatch')->willReturnCallback(
            static function () use ($purge, $client): void {
                self::assertFalse($purge->afterSendPurgeRequest($client, false, '((^|,)kk_navigation_list_s_20(,|$))'));
                self::assertFalse($purge->afterSendPurgeRequest($client, false, ['((^|,)cat_p_3(,|$))']));
            }
        );

        self::assertFalse($purge->afterSendPurgeRequest($client, false, ['((^|,)kk_navigation_list_s_2(,|$))']));
        $purge->forStore(2);
    }

    public function testNestedDispatchRestoresOuterFailure(): void
    {
        $events = $this->createMock(ManagerInterface::class);
        $purge = new ListingPurge($events);
        $client = new stdClass();
        $events->expects(self::exactly(2))->method('dispatch')->willReturnCallback(
            static function (string $name, array $data) use ($purge, $client): void {
                if ($data['object']->getIdentities() === ['kk_navigation_list_s_2']) {
                    $purge->afterSendPurgeRequest($client, false, '((^|,)kk_navigation_list_s_2(,|$))');
                    $purge->forStore(3);
                } else {
                    self::assertSame(['kk_navigation_list_s_3'], $data['object']->getIdentities());
                    $purge->afterSendPurgeRequest($client, true, '((^|,)kk_navigation_list_s_3(,|$))');
                }
            }
        );

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Unable to purge the store listing cache.');
        $purge->forStore(2);
    }
}
