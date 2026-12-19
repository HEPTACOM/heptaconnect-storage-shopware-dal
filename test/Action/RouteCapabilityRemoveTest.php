<?php

declare(strict_types=1);

namespace Heptacom\HeptaConnect\Storage\ShopwareDal\Test\Action;

use Doctrine\DBAL\Connection;
use Heptacom\HeptaConnect\Storage\Base\Action\RouteCapability\Add\RouteCapabilityAddPayload;
use Heptacom\HeptaConnect\Storage\Base\Action\RouteCapability\Add\RouteCapabilityAddPayloads;
use Heptacom\HeptaConnect\Storage\Base\Action\RouteCapability\Remove\RouteCapabilityRemovePayload;
use Heptacom\HeptaConnect\Storage\Base\Action\RouteCapability\Remove\RouteCapabilityRemovePayloads;
use Heptacom\HeptaConnect\Storage\Base\Contract\RouteKeyInterface;
use Heptacom\HeptaConnect\Storage\Base\Enum\RouteCapability;
use Heptacom\HeptaConnect\Storage\Base\Exception\DeleteException;
use Heptacom\HeptaConnect\Storage\Base\Exception\UnsupportedStorageKeyException;
use Heptacom\HeptaConnect\Storage\ShopwareDal\Bridge\StorageFacade;
use Heptacom\HeptaConnect\Storage\ShopwareDal\StorageKey\RouteStorageKey;
use Heptacom\HeptaConnect\Storage\ShopwareDal\Support\Id;
use Heptacom\HeptaConnect\Storage\ShopwareDal\Test\TestCase;

/**
 * @covers \Heptacom\HeptaConnect\Storage\ShopwareDal\Action\RouteCapability\RouteCapabilityAdd
 * @covers \Heptacom\HeptaConnect\Storage\ShopwareDal\Action\RouteCapability\RouteCapabilityRemove
 * @covers \Heptacom\HeptaConnect\Storage\ShopwareDal\Bridge\StorageFacade
 * @covers \Heptacom\HeptaConnect\Storage\ShopwareDal\RouteCapabilityAccessor
 * @covers \Heptacom\HeptaConnect\Storage\ShopwareDal\StorageKey\AbstractStorageKey
 * @covers \Heptacom\HeptaConnect\Storage\ShopwareDal\Support\DateTime
 * @covers \Heptacom\HeptaConnect\Storage\ShopwareDal\Support\Id
 * @covers \Heptacom\HeptaConnect\Storage\ShopwareDal\Support\Query\QueryBuilder
 * @covers \Heptacom\HeptaConnect\Storage\ShopwareDal\Support\Query\QueryFactory
 * @covers \Heptacom\HeptaConnect\Storage\ShopwareDal\Support\Query\QueryIterator
 */
class RouteCapabilityRemoveTest extends TestCase
{
    use RouteWithCapabilitiesTrait;

    public function testOnlyTheGivenCapabilitiesAreRemoved(): void
    {
        $routeId = $this->createRouteWithReception();
        $routeKey = new RouteStorageKey(Id::toHex($routeId));
        $facade = new StorageFacade($this->getConnection());

        $facade->getRouteCapabilityAddAction()->add(new RouteCapabilityAddPayloads([
            new RouteCapabilityAddPayload($routeKey, [self::$otherCapability]),
        ]));
        $facade->getRouteCapabilityRemoveAction()->remove(new RouteCapabilityRemovePayloads([
            new RouteCapabilityRemovePayload($routeKey, [RouteCapability::RECEPTION, RouteCapability::RECEPTION, self::$otherCapability . '-unknown']),
        ]));

        static::assertSame([self::$otherCapability], $this->getCapabilityNames($routeId));
    }

    public function testNothingIsRemovedForOnlyUnknownCapabilities(): void
    {
        $routeId = $this->createRouteWithReception();

        (new StorageFacade($this->getConnection()))->getRouteCapabilityRemoveAction()->remove(new RouteCapabilityRemovePayloads([
            new RouteCapabilityRemovePayload(new RouteStorageKey(Id::toHex($routeId)), [self::$otherCapability . '-unknown']),
        ]));

        static::assertSame([RouteCapability::RECEPTION], $this->getCapabilityNames($routeId));
    }

    public function testNothingIsRemovedForNoPayloads(): void
    {
        $this->expectNotToPerformDatabaseQueries();
        $connection = $this->createMock(Connection::class);
        $connection->expects(static::never())->method(static::anything());

        (new StorageFacade($connection))->getRouteCapabilityRemoveAction()->remove(new RouteCapabilityRemovePayloads());
    }

    public function testARouteKeyOfAnotherStorageIsRefused(): void
    {
        $this->expectNotToPerformDatabaseQueries();

        try {
            (new StorageFacade($this->getConnection()))->getRouteCapabilityRemoveAction()->remove(new RouteCapabilityRemovePayloads([
                new RouteCapabilityRemovePayload($this->createMock(RouteKeyInterface::class), [RouteCapability::RECEPTION]),
            ]));
            static::fail('A route key of another storage must be refused');
        } catch (DeleteException $exception) {
            static::assertSame(1797702004, $exception->getCode());
            static::assertInstanceOf(UnsupportedStorageKeyException::class, $exception->getPrevious());
        }
    }
}
