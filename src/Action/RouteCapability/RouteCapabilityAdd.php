<?php

declare(strict_types=1);

namespace Heptacom\HeptaConnect\Storage\ShopwareDal\Action\RouteCapability;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Types\Types;
use Heptacom\HeptaConnect\Storage\Base\Action\RouteCapability\Add\RouteCapabilityAddPayloads;
use Heptacom\HeptaConnect\Storage\Base\Contract\Action\RouteCapability\RouteCapabilityAddActionInterface;
use Heptacom\HeptaConnect\Storage\Base\Exception\CreateException;
use Heptacom\HeptaConnect\Storage\Base\Exception\InvalidCreatePayloadException;
use Heptacom\HeptaConnect\Storage\Base\Exception\NotFoundException;
use Heptacom\HeptaConnect\Storage\Base\Exception\UnsupportedStorageKeyException;
use Heptacom\HeptaConnect\Storage\ShopwareDal\RouteCapabilityAccessor;
use Heptacom\HeptaConnect\Storage\ShopwareDal\StorageKey\RouteStorageKey;
use Heptacom\HeptaConnect\Storage\ShopwareDal\Support\DateTime;
use Heptacom\HeptaConnect\Storage\ShopwareDal\Support\Id;
use Heptacom\HeptaConnect\Storage\ShopwareDal\Support\Query\QueryBuilder;
use Heptacom\HeptaConnect\Storage\ShopwareDal\Support\Query\QueryFactory;

final class RouteCapabilityAdd implements RouteCapabilityAddActionInterface
{
    public const ROUTE_LOOKUP_QUERY = 'd38f49b9-4748-4b77-9ca9-b15913c0cd78';

    public const ASSIGNMENT_LOOKUP_QUERY = '1eda9a55-b429-470c-bac8-daadbdd0d46c';

    private ?QueryBuilder $routeLookupBuilder = null;

    private ?QueryBuilder $assignmentLookupBuilder = null;

    private Connection $connection;

    private QueryFactory $queryFactory;

    private RouteCapabilityAccessor $routeCapabilities;

    public function __construct(
        Connection $connection,
        QueryFactory $queryFactory,
        RouteCapabilityAccessor $routeCapabilities
    ) {
        $this->connection = $connection;
        $this->queryFactory = $queryFactory;
        $this->routeCapabilities = $routeCapabilities;
    }

    public function add(RouteCapabilityAddPayloads $payloads): void
    {
        $routeIds = [];
        $capabilities = [];

        foreach ($payloads as $payload) {
            $routeKey = $payload->getRouteKey();

            if (!$routeKey instanceof RouteStorageKey) {
                throw new InvalidCreatePayloadException($payload, 1797702001, new UnsupportedStorageKeyException(\get_class($routeKey)));
            }

            $routeId = Id::toBinary($routeKey->getUuid());
            $routeIds[$routeId] = $routeId;
            $capabilities[] = $payload->getCapabilities();
        }

        if ($routeIds === []) {
            return;
        }

        $capabilityIds = $this->routeCapabilities->getIdsForNames(\array_merge([], ...$capabilities));

        foreach ($payloads as $payload) {
            foreach ($payload->getCapabilities() as $capability) {
                if (!\array_key_exists($capability, $capabilityIds)) {
                    throw new InvalidCreatePayloadException($payload, 1797702002);
                }
            }
        }

        $routeLookupBuilder = $this->getRouteLookupQuery();
        $routeLookupBuilder->setParameter('ids', \array_values($routeIds), Connection::PARAM_STR_ARRAY);
        $foundRouteIds = \iterable_to_array($routeLookupBuilder->iterateColumn());

        foreach ($routeIds as $routeId) {
            if (!\in_array($routeId, $foundRouteIds, true)) {
                throw new NotFoundException();
            }
        }

        $assignmentLookupBuilder = $this->getAssignmentLookupQuery();
        $assignmentLookupBuilder->setParameter('ids', \array_values($routeIds), Connection::PARAM_STR_ARRAY);
        $assignments = [];

        /** @var array{route_id: string, route_capability_id: string} $row */
        foreach ($assignmentLookupBuilder->iterateRows() as $row) {
            $assignments[$row['route_id'] . $row['route_capability_id']] = true;
        }

        $now = DateTime::nowToStorage();
        $inserts = [];

        foreach ($payloads as $payload) {
            /** @var RouteStorageKey $routeKey */
            $routeKey = $payload->getRouteKey();
            $routeId = Id::toBinary($routeKey->getUuid());

            foreach ($payload->getCapabilities() as $capability) {
                $capabilityId = Id::toBinary($capabilityIds[$capability]);
                $assignment = $routeId . $capabilityId;

                if (isset($assignments[$assignment])) {
                    continue;
                }

                $assignments[$assignment] = true;
                $inserts[] = [
                    'route_id' => $routeId,
                    'route_capability_id' => $capabilityId,
                    'created_at' => $now,
                ];
            }
        }

        if ($inserts === []) {
            return;
        }

        try {
            $this->connection->transactional(function () use ($inserts): void {
                foreach ($inserts as $insert) {
                    $this->connection->insert('heptaconnect_route_has_capability', $insert, [
                        'route_id' => Types::BINARY,
                        'route_capability_id' => Types::BINARY,
                    ]);
                }
            });
        } catch (\Throwable $throwable) {
            throw new CreateException(1797702003, $throwable);
        }
    }

    protected function getRouteLookupQuery(): QueryBuilder
    {
        $builder = $this->routeLookupBuilder;

        if ($builder instanceof QueryBuilder) {
            return clone $builder;
        }

        $this->routeLookupBuilder = $builder = $this->queryFactory->createBuilder(self::ROUTE_LOOKUP_QUERY);

        $builder->from('heptaconnect_route');
        $builder->select('id');
        $builder->addOrderBy('id');
        $builder->andWhere($builder->expr()->in('id', ':ids'));
        $builder->andWhere($builder->expr()->isNull('deleted_at'));

        return $builder;
    }

    protected function getAssignmentLookupQuery(): QueryBuilder
    {
        $builder = $this->assignmentLookupBuilder;

        if ($builder instanceof QueryBuilder) {
            return clone $builder;
        }

        $this->assignmentLookupBuilder = $builder = $this->queryFactory->createBuilder(self::ASSIGNMENT_LOOKUP_QUERY);

        $builder->from('heptaconnect_route_has_capability');
        $builder->select([
            'route_id',
            'route_capability_id',
        ]);
        $builder->addOrderBy('route_id');
        $builder->addOrderBy('route_capability_id');
        $builder->andWhere($builder->expr()->in('route_id', ':ids'));

        return $builder;
    }
}
