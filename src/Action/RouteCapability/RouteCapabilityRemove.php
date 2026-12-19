<?php

declare(strict_types=1);

namespace Heptacom\HeptaConnect\Storage\ShopwareDal\Action\RouteCapability;

use Doctrine\DBAL\Connection;
use Heptacom\HeptaConnect\Storage\Base\Action\RouteCapability\Remove\RouteCapabilityRemovePayloads;
use Heptacom\HeptaConnect\Storage\Base\Contract\Action\RouteCapability\RouteCapabilityRemoveActionInterface;
use Heptacom\HeptaConnect\Storage\Base\Exception\DeleteException;
use Heptacom\HeptaConnect\Storage\Base\Exception\NotFoundException;
use Heptacom\HeptaConnect\Storage\Base\Exception\UnsupportedStorageKeyException;
use Heptacom\HeptaConnect\Storage\ShopwareDal\RouteCapabilityAccessor;
use Heptacom\HeptaConnect\Storage\ShopwareDal\StorageKey\RouteStorageKey;
use Heptacom\HeptaConnect\Storage\ShopwareDal\Support\Id;
use Heptacom\HeptaConnect\Storage\ShopwareDal\Support\Query\QueryBuilder;
use Heptacom\HeptaConnect\Storage\ShopwareDal\Support\Query\QueryFactory;

final class RouteCapabilityRemove implements RouteCapabilityRemoveActionInterface
{
    public const ROUTE_LOOKUP_QUERY = 'e4c90659-a76b-47fe-9954-44f7e89aadb1';

    public const DELETE_QUERY = 'a4d3ae4d-75d3-4ad8-9266-09a116f9b8d4';

    private ?QueryBuilder $routeLookupBuilder = null;

    private ?QueryBuilder $deleteBuilder = null;

    private QueryFactory $queryFactory;

    private RouteCapabilityAccessor $routeCapabilities;

    public function __construct(QueryFactory $queryFactory, RouteCapabilityAccessor $routeCapabilities)
    {
        $this->queryFactory = $queryFactory;
        $this->routeCapabilities = $routeCapabilities;
    }

    public function remove(RouteCapabilityRemovePayloads $payloads): void
    {
        $routeIds = [];
        $capabilities = [];

        foreach ($payloads as $payload) {
            $routeKey = $payload->getRouteKey();

            if (!$routeKey instanceof RouteStorageKey) {
                throw new DeleteException(1797702004, new UnsupportedStorageKeyException(\get_class($routeKey)));
            }

            $routeId = Id::toBinary($routeKey->getUuid());
            $routeIds[$routeId] = $routeId;
            $capabilities[] = $payload->getCapabilities();
        }

        if ($routeIds === []) {
            return;
        }

        $routeLookupBuilder = $this->getRouteLookupQuery();
        $routeLookupBuilder->setParameter('ids', \array_values($routeIds), Connection::PARAM_STR_ARRAY);
        $foundRouteIds = \iterable_to_array($routeLookupBuilder->iterateColumn());

        foreach ($routeIds as $routeId) {
            if (!\in_array($routeId, $foundRouteIds, true)) {
                throw new NotFoundException();
            }
        }

        // Removing a capability is idempotent: a capability the route does not have is ignored, as the interface
        // documents, just like deleting portal node storage keys that are not stored. That includes a capability name
        // the storage does not know: RouteCapabilityAdd refuses such a name, so no route can have it, and asking to
        // remove it is no error. An unknown route is an error though, as in RouteDelete, since the caller then refers
        // to something that does not exist rather than to a state that is already reached.
        $capabilityIds = $this->routeCapabilities->getIdsForNames(\array_merge([], ...$capabilities));

        try {
            foreach ($payloads as $payload) {
                $payloadCapabilityIds = [];

                foreach ($payload->getCapabilities() as $capability) {
                    if (\array_key_exists($capability, $capabilityIds)) {
                        $capabilityId = Id::toBinary($capabilityIds[$capability]);
                        $payloadCapabilityIds[$capabilityId] = $capabilityId;
                    }
                }

                if ($payloadCapabilityIds === []) {
                    continue;
                }

                /** @var RouteStorageKey $routeKey */
                $routeKey = $payload->getRouteKey();
                $deleteBuilder = $this->getDeleteQuery();
                $deleteBuilder->setParameter('routeId', Id::toBinary($routeKey->getUuid()));
                $deleteBuilder->setParameter('capabilityIds', \array_values($payloadCapabilityIds), Connection::PARAM_STR_ARRAY);
                $deleteBuilder->execute();
            }
        } catch (\Throwable $throwable) {
            throw new DeleteException(1797702005, $throwable);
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

    protected function getDeleteQuery(): QueryBuilder
    {
        $builder = $this->deleteBuilder;

        if ($builder instanceof QueryBuilder) {
            return clone $builder;
        }

        $this->deleteBuilder = $builder = $this->queryFactory->createBuilder(self::DELETE_QUERY);

        $builder->delete('heptaconnect_route_has_capability');
        $builder->andWhere($builder->expr()->eq('route_id', ':routeId'));
        $builder->andWhere($builder->expr()->in('route_capability_id', ':capabilityIds'));

        return $builder;
    }
}
