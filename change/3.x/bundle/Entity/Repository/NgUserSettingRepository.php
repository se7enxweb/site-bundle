<?php

declare(strict_types=1);

namespace Netgen\Bundle\SiteBundle\Entity\Repository;

use Doctrine\DBAL\Exception\TableNotFoundException;
use Doctrine\DBAL\Platforms\PostgreSQLPlatform;
use Doctrine\ORM\EntityRepository;
use Netgen\Bundle\SiteBundle\Entity\NgUserSetting;

/**
 * @extends \Doctrine\ORM\EntityRepository<\Netgen\Bundle\SiteBundle\Entity\NgUserSetting>
 */
final class NgUserSettingRepository extends EntityRepository
{
    /**
     * Returns if the table exists. A project installed by an earlier version of the bundle may not have it.
     */
    public function hasTable(): bool
    {
        $connection = $this->getEntityManager()->getConnection();
        // After a failed statement PostgreSQL gives up the open transaction, which may be one of the caller
        if ($connection->getDatabasePlatform() instanceof PostgreSQLPlatform) {
            return $connection->fetchOne("SELECT to_regclass('nguser_setting')") !== null;
        }

        try {
            // The schema manager would not see a table that the schema filter of the project hides
            $connection->fetchOne('SELECT COUNT(*) FROM nguser_setting WHERE user_id = 0');
        } catch (TableNotFoundException $exception) {
            return false;
        }

        return true;
    }

    /**
     * Returns if user specified by $userId is activated.
     */
    public function isUserActivated(int $userId): bool
    {
        $ngUserSetting = $this->findOneBy(['userId' => $userId]);

        if ($ngUserSetting instanceof NgUserSetting) {
            return $ngUserSetting->getIsActivated();
        }

        return false;
    }

    /**
     * Activates the user specified by $userId.
     */
    public function activateUser(int $userId): NgUserSetting
    {
        $ngUserSetting = $this->findOneBy(['userId' => $userId]);

        if ($ngUserSetting instanceof NgUserSetting) {
            $ngUserSetting->setIsActivated(true);
        } else {
            $ngUserSetting = new NgUserSetting($userId, true);
        }

        $this->getEntityManager()->persist($ngUserSetting);
        $this->getEntityManager()->flush();

        return $ngUserSetting;
    }
}
