<?php

declare(strict_types=1);

namespace Heptacom\HeptaConnect\Storage\ShopwareDal\Test\Action;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Types\Types;
use Heptacom\HeptaConnect\Storage\Base\Enum\RouteCapability;
use Heptacom\HeptaConnect\Storage\ShopwareDal\Support\DateTime;
use Heptacom\HeptaConnect\Storage\ShopwareDal\Support\Id;
use Heptacom\HeptaConnect\Storage\ShopwareDal\Test\Fixture\Dataset\Simple;

trait RouteWithCapabilitiesTrait
{
    private static string $otherCapability = 'route-capability-test';

    abstract protected function getConnection(): Connection;

    protected function createRouteWithReception(): string
    {
        $connection = $this->getConnection();
        $now = DateTime::nowToStorage();
        $entityType = Id::randomBinary();
        $source = Id::randomBinary();
        $target = Id::randomBinary();
        $route = Id::randomBinary();

        $connection->insert('heptaconnect_entity_type', [
            'id' => $entityType,
            'type' => Simple::class,
            'created_at' => $now,
        ], ['id' => Types::BINARY]);

        foreach ([$source, $target] as $portalNode) {
            $connection->insert('heptaconnect_portal_node', [
                'id' => $portalNode,
                'class_name' => self::class,
                'configuration' => '{}',
                'created_at' => $now,
            ], ['id' => Types::BINARY]);
        }

        $connection->insert('heptaconnect_route', [
            'id' => $route,
            'source_id' => $source,
            'target_id' => $target,
            'type_id' => $entityType,
            'created_at' => $now,
        ], [
            'id' => Types::BINARY,
            'source_id' => Types::BINARY,
            'target_id' => Types::BINARY,
            'type_id' => Types::BINARY,
        ]);

        $connection->insert('heptaconnect_route_capability', [
            'id' => Id::randomBinary(),
            'name' => self::$otherCapability,
            'created_at' => $now,
        ], ['id' => Types::BINARY]);

        $connection->executeStatement(
            'INSERT INTO heptaconnect_route_has_capability (route_id, route_capability_id, created_at) SELECT :route, id, :now FROM heptaconnect_route_capability WHERE name = :name',
            ['route' => $route, 'now' => $now, 'name' => RouteCapability::RECEPTION],
            ['route' => Types::BINARY]
        );

        return $route;
    }

    /**
     * @return string[]
     */
    protected function getCapabilityNames(string $routeId): array
    {
        return $this->getConnection()->fetchFirstColumn(
            'SELECT capability.name FROM heptaconnect_route_has_capability route_has_capability INNER JOIN heptaconnect_route_capability capability ON capability.id = route_has_capability.route_capability_id WHERE route_has_capability.route_id = :route ORDER BY capability.name',
            ['route' => $routeId],
            ['route' => Types::BINARY]
        );
    }
}
