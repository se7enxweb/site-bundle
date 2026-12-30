<?php

declare(strict_types=1);

namespace Netgen\Bundle\SiteBundle\Tests\MongoDb;

use Doctrine\DBAL\DriverManager;
use Doctrine\ORM\EntityManager;
use Doctrine\ORM\Mapping\Driver\SimplifiedXmlDriver;
use Doctrine\ORM\ORMSetup;
use Doctrine\ORM\Tools\SchemaTool;
use Ibexa\Core\Persistence\Legacy\MongoDb\Storage;
use Ibexa\Core\Persistence\Legacy\SharedDatabase\ExponentialNames;
use Ibexa\DoctrineSchema\MongoDb\CollectionDefinitions;
use Ibexa\DoctrineSchema\MongoDb\Connection;
use Ibexa\DoctrineSchema\MongoDb\ConnectionSettings;
use Ibexa\DoctrineSchema\MongoDb\IdGenerator;
use Ibexa\DoctrineSchema\MongoDb\SchemaInstaller;
use Netgen\Bundle\SiteBundle\Entity\NgUserSetting;
use Netgen\Bundle\SiteBundle\Entity\Repository\NgUserSettingRepository;
use Netgen\Bundle\SiteBundle\Entity\Repository\UserAccountKeyRepository;
use Netgen\Bundle\SiteBundle\Entity\UserAccountKey;
use Netgen\Bundle\SiteBundle\MongoDb\SiteCollections;
use Netgen\Bundle\SiteBundle\MongoDb\UserAccountKeys;
use Netgen\Bundle\SiteBundle\MongoDb\UserSettings;
use PHPUnit\Framework\TestCase;

use function getenv;
use function time;

/**
 * Asks the repositories on SQL and on MongoDB the same. Needs a replica set at MONGODB_URL.
 */
final class UserTablesTest extends TestCase
{
    private EntityManager $entityManager;

    private Storage $storage;

    protected function setUp(): void
    {
        $configuration = ORMSetup::createConfiguration(true);
        $configuration->enableNativeLazyObjects(true);
        $configuration->setMetadataDriverImpl(new SimplifiedXmlDriver(
            [__DIR__ . '/../../bundle/Resources/config/doctrine' => 'Netgen\Bundle\SiteBundle\Entity'],
        ));
        $this->entityManager = new EntityManager(
            DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]),
            $configuration,
        );
        (new SchemaTool($this->entityManager))->createSchema($this->entityManager->getMetadataFactory()->getAllMetadata());

        $connection = new Connection(ConnectionSettings::fromUrl((string) getenv('MONGODB_URL')));
        $connection->runOutsideTransaction(['dropDatabase' => 1]);
        $definitions = new CollectionDefinitions((new SiteCollections())->getCollections());
        self::assertSame([], (new SchemaInstaller($connection, $definitions))->install());
        $this->storage = new Storage($connection, $definitions, new IdGenerator($connection), new ExponentialNames());
    }

    public function testUserSettings(): void
    {
        $sql = $this->entityManager->getRepository(NgUserSetting::class);
        self::assertInstanceOf(NgUserSettingRepository::class, $sql);

        foreach ([$sql, new UserSettings($this->storage)] as $settings) {
            self::assertFalse($settings->isUserActivated(14));
            self::assertTrue($settings->activateUser(14)->getIsActivated());
            self::assertSame(14, $settings->activateUser(14)->getUserId());
            self::assertTrue($settings->isUserActivated(14));
            self::assertFalse($settings->isUserActivated(15));
        }

        self::assertSame(
            $this->entityManager->getConnection()->fetchAllAssociative('SELECT user_id, is_activated FROM nguser_setting'),
            $this->storage->findColumns(SiteCollections::USER_SETTINGS, ['user_id', 'is_activated'], []),
        );
    }

    public function testUserThatWasNotActivated(): void
    {
        $this->entityManager->getConnection()->insert('nguser_setting', ['user_id' => 14, 'is_activated' => 0]);
        $this->storage->insert(SiteCollections::USER_SETTINGS, ['user_id' => 14]);
        $sql = $this->entityManager->getRepository(NgUserSetting::class);
        self::assertInstanceOf(NgUserSettingRepository::class, $sql);

        foreach ([$sql, new UserSettings($this->storage)] as $settings) {
            self::assertFalse($settings->isUserActivated(14));
            $settings->activateUser(14);
            self::assertTrue($settings->isUserActivated(14));
        }
    }

    public function testAccountKeys(): void
    {
        $sql = $this->entityManager->getRepository(UserAccountKey::class);
        self::assertInstanceOf(UserAccountKeyRepository::class, $sql);

        foreach ([$sql, new UserAccountKeys($this->storage)] as $keys) {
            $first = $keys->create(14);
            $other = $keys->create(15);
            $second = $keys->create(14);

            self::assertMatchesRegularExpression('/^[0-9a-f]{32}$/', $second->getHash());
            self::assertEqualsWithDelta(time(), $second->getTime(), 5);
            self::assertNull($keys->getByHash($first->getHash()), 'A new key replaces the one before');
            self::assertSame(14, $keys->getByHash($second->getHash())?->getUserId());
            self::assertSame($second->getId(), $keys->getByHash($second->getHash())->getId());
            self::assertGreaterThan($other->getId(), $second->getId());

            $keys->removeByHash($second->getHash());
            self::assertNull($keys->getByHash($second->getHash()));
            self::assertSame(15, $keys->getByHash($other->getHash())?->getUserId());
            $keys->removeByUserId(15);
            self::assertNull($keys->getByHash($other->getHash()));
        }

        self::assertSame(0, $this->storage->count('ibexa_user_accountkey', []));
    }
}
