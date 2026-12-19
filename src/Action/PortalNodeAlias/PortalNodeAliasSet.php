<?php

declare(strict_types=1);

namespace Heptacom\HeptaConnect\Storage\ShopwareDal\Action\PortalNodeAlias;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Types\Types;
use Heptacom\HeptaConnect\Storage\Base\Action\PortalNodeAlias\Set\PortalNodeAliasSetPayload;
use Heptacom\HeptaConnect\Storage\Base\Action\PortalNodeAlias\Set\PortalNodeAliasSetPayloads;
use Heptacom\HeptaConnect\Storage\Base\Contract\Action\PortalNodeAlias\PortalNodeAliasSetActionInterface;
use Heptacom\HeptaConnect\Storage\Base\Exception\InvalidCreatePayloadException;
use Heptacom\HeptaConnect\Storage\Base\Exception\UnsupportedStorageKeyException;
use Heptacom\HeptaConnect\Storage\Base\Exception\UpdateException;
use Heptacom\HeptaConnect\Storage\ShopwareDal\PortalNodeAliasAccessor;
use Heptacom\HeptaConnect\Storage\ShopwareDal\StorageKey\PortalNodeStorageKey;
use Heptacom\HeptaConnect\Storage\ShopwareDal\Support\DateTime;
use Heptacom\HeptaConnect\Storage\ShopwareDal\Support\Id;

class PortalNodeAliasSet implements PortalNodeAliasSetActionInterface
{
    private Connection $connection;

    private PortalNodeAliasAccessor $portalNodeAliasAccessor;

    public function __construct(Connection $connection, PortalNodeAliasAccessor $portalNodeAliasAccessor)
    {
        $this->connection = $connection;
        $this->portalNodeAliasAccessor = $portalNodeAliasAccessor;
    }

    public function set(PortalNodeAliasSetPayloads $payloads): void
    {
        $updates = [];
        /** @var PortalNodeAliasSetPayload $payload */
        foreach ($payloads as $payload) {
            $portalNodeKey = $payload->getPortalNodeKey()->withoutAlias();
            $alias = $payload->getAlias();

            if (!$portalNodeKey instanceof PortalNodeStorageKey) {
                throw new InvalidCreatePayloadException($payload, 1645446078, new UnsupportedStorageKeyException(\get_class($portalNodeKey)));
            }

            if ($alias === '') {
                throw new InvalidCreatePayloadException($payload, 1645446809);
            }

            $updates[$portalNodeKey->getUuid()] = $alias;
        }

        if ($updates === []) {
            return;
        }

        $aliases = [];

        foreach ($updates as $updateAlias) {
            if ($updateAlias !== null) {
                $aliases[] = $updateAlias;
            }
        }

        $matches = $this->portalNodeAliasAccessor->getIdsByAliases($aliases);

        if ($matches !== []) {
            foreach ($matches as $match) {
                foreach ($payloads as $conflictingPayload) {
                    if ($conflictingPayload->getAlias() === $match) {
                        throw new InvalidCreatePayloadException($conflictingPayload, 1645446810);
                    }
                }
            }
        }

        try {
            $this->connection->transactional(function () use ($updates): void {
                $now = DateTime::nowToStorage();

                // TODO batch
                foreach ($updates as $portalNodeId => $alias) {
                    $this->connection->update('heptaconnect_portal_node', [
                        'alias' => $alias,
                        'updated_at' => $now,
                    ], [
                        'id' => Id::toBinary($portalNodeId),
                    ], [
                        'id' => Types::BINARY,
                    ]);
                }
            });
        } catch (\Throwable $throwable) {
            throw new UpdateException(1645448849, $throwable);
        }
    }
}
