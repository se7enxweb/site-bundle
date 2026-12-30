<?php

declare(strict_types=1);

namespace Netgen\Bundle\SiteBundle\MongoDb;

use Ibexa\Core\Persistence\Legacy\MongoDb\Storage;
use Netgen\Bundle\SiteBundle\Entity\Repository\UserAccountKeyRepository;
use Netgen\Bundle\SiteBundle\Entity\UserAccountKey;
use ReflectionProperty;

use function hash;
use function random_bytes;
use function time;

/**
 * Doctrine's ORM has no part in it: what the repository inherits from there does not work on MongoDB.
 */
final class UserAccountKeys extends UserAccountKeyRepository
{
    /** Core's name of the table; the collection has the name of Exponential */
    private const string TABLE = 'ibexa_user_accountkey';

    /**
     * @phpstan-ignore constructor.missingParentCall
     */
    public function __construct(
        private Storage $storage,
    ) {}

    public function create(int $userId): UserAccountKey
    {
        $this->removeByUserId($userId);

        $row = ['hash_key' => hash('md5', random_bytes(256)), 'time' => time(), 'user_id' => $userId];
        $row['id'] = $this->storage->insert(self::TABLE, $row);

        return $this->createKey($row);
    }

    public function getByHash(string $hash): ?UserAccountKey
    {
        $row = $this->storage->findOne(self::TABLE, ['hash_key' => $hash], ['id' => 1]);

        return $row !== null ? $this->createKey($row) : null;
    }

    public function removeByUserId(int $userId): void
    {
        $this->storage->delete(self::TABLE, ['user_id' => $userId]);
    }

    public function removeByHash(string $hash): void
    {
        $this->storage->delete(self::TABLE, ['hash_key' => $hash]);
    }

    /**
     * @param array<string, mixed> $row
     */
    private function createKey(array $row): UserAccountKey
    {
        $key = (new UserAccountKey())
            ->setHash($row['hash_key'])
            ->setTime($row['time'])
            ->setUserId($row['user_id']);
        // Doctrine sets it in the same way, the entity has no method for it
        (new ReflectionProperty(UserAccountKey::class, 'id'))->setValue($key, $row['id']);

        return $key;
    }
}
