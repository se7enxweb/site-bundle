<?php

declare(strict_types=1);

namespace Netgen\Bundle\SiteBundle\EventListener;

use Doctrine\DBAL\Exception;
use Doctrine\ORM\Event\LoadClassMetadataEventArgs;
use Doctrine\ORM\Id\IdentityGenerator;
use Netgen\Bundle\SiteBundle\Entity\UserAccountKey;

/**
 * The kernel and Exponential share the table for the keys of a user. Its name is ibexa_user_accountkey. A database that
 * Exponential has created on its own can still have the earlier name, and then that table is used.
 *
 * Doctrine caches the answer with the mapping: after renaming the table the cache of the project has to be cleared.
 */
final class UserAccountKeyTableListener
{
    private const EARLIER_NAME = 'ezuser_accountkey';

    public function loadClassMetadata(LoadClassMetadataEventArgs $event): void
    {
        $metadata = $event->getClassMetadata();
        if ($metadata->getName() !== UserAccountKey::class) {
            return;
        }

        try {
            $schemaManager = $event->getObjectManager()->getConnection()->createSchemaManager();
            if (
                $schemaManager->tablesExist([$metadata->getTableName()])
                || !$schemaManager->tablesExist([self::EARLIER_NAME])
            ) {
                return;
            }
        } catch (Exception) {
            // No database yet, as in a build or before the installation
            return;
        }

        $metadata->setPrimaryTable(['name' => self::EARLIER_NAME]);
        // On PostgreSQL the generator would ask for the sequence of the other table
        $metadata->setIdGenerator(new IdentityGenerator());
    }
}
