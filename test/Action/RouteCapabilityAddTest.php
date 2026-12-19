<?php

declare(strict_types=1);

namespace Heptacom\HeptaConnect\Storage\ShopwareDal\Test\Action;

use Doctrine\DBAL\Connection;
use Heptacom\HeptaConnect\Storage\Base\Action\RouteCapability\Add\RouteCapabilityAddPayload;
use Heptacom\HeptaConnect\Storage\Base\Action\RouteCapability\Add\RouteCapabilityAddPayloads;
use Heptacom\HeptaConnect\Storage\Base\Contract\RouteKeyInterface;
use Heptacom\HeptaConnect\Storage\Base\Enum\RouteCapability;
use Heptacom\HeptaConnect\Storage\Base\Exception\CreateException;
use Heptacom\HeptaConnect\Storage\Base\Exception\InvalidCreatePayloadException;
use Heptacom\HeptaConnect\Storage\Base\Exception\UnsupportedStorageKeyException;
use Heptacom\HeptaConnect\Storage\ShopwareDal\Action\RouteCapability\RouteCapabilityAdd;
use Heptacom\HeptaConnect\Storage\ShopwareDal\Bridge\StorageFacade;
use Heptacom\HeptaConnect\Storage\ShopwareDal\RouteCapabilityAccessor;
use Heptacom\HeptaConnect\Storage\ShopwareDal\StorageKey\RouteStorageKey;
use Heptacom\HeptaConnect\Storage\ShopwareDal\Support\Id;
use Heptacom\HeptaConnect\Storage\ShopwareDal\Support\Query\QueryFactory;
use Heptacom\HeptaConnect\Storage\ShopwareDal\Support\Query\QueryIterator;
use Heptacom\HeptaConnect\Storage\ShopwareDal\Test\TestCase;

/**
 * @covers \Heptacom\HeptaConnect\Storage\ShopwareDal\Action\RouteCapability\RouteCapabilityAdd
 * @covers \Heptacom\HeptaConnect\Storage\ShopwareDal\Bridge\StorageFacade
 * @covers \Heptacom\HeptaConnect\Storage\ShopwareDal\RouteCapabilityAccessor
 * @covers \Heptacom\HeptaConnect\Storage\ShopwareDal\StorageKey\AbstractStorageKey
 * @covers \Heptacom\HeptaConnect\Storage\ShopwareDal\Support\DateTime
 * @covers \Heptacom\HeptaConnect\Storage\ShopwareDal\Support\Id
 * @covers \Heptacom\HeptaConnect\Storage\ShopwareDal\Support\Query\QueryBuilder
 * @covers \Heptacom\HeptaConnect\Storage\ShopwareDal\Support\Query\QueryFactory
 * @covers \Heptacom\HeptaConnect\Storage\ShopwareDal\Support\Query\QueryIterator
 */
class RouteCapabilityAddTest extends TestCase
{
    use RouteWithCapabilitiesTrait;

    public function testCapabilitiesAreAddedOnceNextToTheExistingOnes(): void
    {
        $routeId = $this->createRouteWithReception();
        $routeKey = new RouteStorageKey(Id::toHex($routeId));

        (new StorageFacade($this->getConnection()))->getRouteCapabilityAddAction()->add(new RouteCapabilityAddPayloads([
            new RouteCapabilityAddPayload($routeKey, [RouteCapability::RECEPTION, self::$otherCapability]),
            new RouteCapabilityAddPayload($routeKey, [self::$otherCapability]),
        ]));

        static::assertSame([RouteCapability::RECEPTION, self::$otherCapability], $this->getCapabilityNames($routeId));
    }

    public function testNothingIsAddedForNoPayloads(): void
    {
        $this->expectNotToPerformDatabaseQueries();
        $connection = $this->createMock(Connection::class);
        $connection->expects(static::never())->method(static::anything());

        (new StorageFacade($connection))->getRouteCapabilityAddAction()->add(new RouteCapabilityAddPayloads());
    }

    public function testAnUnknownCapabilityIsRefused(): void
    {
        $routeId = $this->createRouteWithReception();

        try {
            (new StorageFacade($this->getConnection()))->getRouteCapabilityAddAction()->add(new RouteCapabilityAddPayloads([
                new RouteCapabilityAddPayload(new RouteStorageKey(Id::toHex($routeId)), [self::$otherCapability . '-unknown']),
            ]));
            static::fail('An unknown capability must be refused');
        } catch (InvalidCreatePayloadException $exception) {
            static::assertSame(1797702002, $exception->getCode());
        }

        static::assertSame([RouteCapability::RECEPTION], $this->getCapabilityNames($routeId));
    }

    public function testARouteKeyOfAnotherStorageIsRefused(): void
    {
        $this->expectNotToPerformDatabaseQueries();

        try {
            (new StorageFacade($this->getConnection()))->getRouteCapabilityAddAction()->add(new RouteCapabilityAddPayloads([
                new RouteCapabilityAddPayload($this->createMock(RouteKeyInterface::class), [RouteCapability::RECEPTION]),
            ]));
            static::fail('A route key of another storage must be refused');
        } catch (InvalidCreatePayloadException $exception) {
            static::assertSame(1797702001, $exception->getCode());
            static::assertInstanceOf(UnsupportedStorageKeyException::class, $exception->getPrevious());
        }
    }

    public function testAFailingInsertIsThrownAsCreateException(): void
    {
        $routeId = $this->createRouteWithReception();
        $failure = new \RuntimeException('The insert fails');
        $connection = $this->createMock(Connection::class);
        $connection->method('transactional')->willThrowException($failure);
        $queryFactory = new QueryFactory($this->getConnection(), new QueryIterator(), [], 500);
        $action = new RouteCapabilityAdd($connection, $queryFactory, new RouteCapabilityAccessor($queryFactory));

        try {
            $action->add(new RouteCapabilityAddPayloads([
                new RouteCapabilityAddPayload(new RouteStorageKey(Id::toHex($routeId)), [self::$otherCapability]),
            ]));
            static::fail('A failing insert must be thrown');
        } catch (CreateException $exception) {
            static::assertSame(1797702003, $exception->getCode());
            static::assertSame($failure, $exception->getPrevious());
        }
    }
}
