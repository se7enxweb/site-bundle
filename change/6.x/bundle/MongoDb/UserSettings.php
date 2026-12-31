<?php

declare(strict_types=1);

namespace Netgen\Bundle\SiteBundle\MongoDb;

use Ibexa\Core\Persistence\Legacy\MongoDb\Storage;
use Netgen\Bundle\SiteBundle\Entity\NgUserSetting;
use Netgen\Bundle\SiteBundle\Entity\Repository\NgUserSettingRepository;

/**
 * Doctrine's ORM has no part in it: what the repository inherits from there does not work on MongoDB.
 */
final class UserSettings extends NgUserSettingRepository
{
    /**
     * @phpstan-ignore constructor.missingParentCall
     */
    public function __construct(
        private Storage $storage,
    ) {}

    public function hasTable(): bool
    {
        // The first document creates the collection
        return true;
    }

    public function isUserActivated(int $userId): bool
    {
        $row = $this->storage->findOne(SiteCollections::USER_SETTINGS, ['user_id' => $userId]);

        return $row !== null && (bool) $row['is_activated'];
    }

    public function activateUser(int $userId): NgUserSetting
    {
        // The unique index refuses a second row when another request adds one in between, as the key of the table does
        if ($this->storage->update(SiteCollections::USER_SETTINGS, ['user_id' => $userId], ['is_activated' => 1]) === 0) {
            $this->storage->insert(SiteCollections::USER_SETTINGS, ['user_id' => $userId, 'is_activated' => 1]);
        }

        return new NgUserSetting($userId, true);
    }
}
