<?php

declare(strict_types=1);

namespace Netgen\Bundle\SiteBundle\Tests\EventListener;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use Doctrine\ORM\EntityManager;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Mapping\Driver\SimplifiedXmlDriver;
use Doctrine\ORM\ORMSetup;
use Ibexa\Contracts\Core\Repository\Events\User\CreateUserEvent;
use Ibexa\Contracts\Core\Repository\Values\User\User;
use Ibexa\Contracts\Core\Repository\Values\User\UserCreateStruct;
use Netgen\Bundle\SiteBundle\Core\EventListener\CreateUserListener;
use Netgen\Bundle\SiteBundle\Entity\NgUserSetting;
use Netgen\Bundle\SiteBundle\Entity\Repository\NgUserSettingRepository;
use Netgen\Bundle\SiteBundle\Entity\Repository\UserAccountKeyRepository;
use Netgen\Bundle\SiteBundle\Entity\UserAccountKey;
use PHPUnit\Framework\TestCase;
use Psr\Log\AbstractLogger;
use Stringable;

use function getenv;
use function sprintf;

final class UserTablesTest extends TestCase
{
    private Connection $connection;

    private EntityManagerInterface $entityManager;

    protected function setUp(): void
    {
        // The host of a PostgreSQL server, where a failed statement spoils a transaction. Otherwise a database in the memory
        $host = getenv('USER_TABLES_POSTGRESQL');
        $this->connection = DriverManager::getConnection(
            $host === false
                ? ['driver' => 'pdo_sqlite', 'memory' => true]
                : ['driver' => 'pdo_pgsql', 'host' => $host, 'user' => 'postgres', 'password' => 'postgres', 'dbname' => 'postgres'],
        );
        foreach (['nguser_setting', 'ibexa_user_accountkey', 'other_table'] as $table) {
            $this->connection->executeStatement('DROP TABLE IF EXISTS ' . $table);
        }
    }

    public function testNewUserIsRemembered(): void
    {
        $this->connection->executeStatement('CREATE TABLE nguser_setting (user_id INTEGER PRIMARY KEY, is_activated INTEGER)');

        self::assertSame([], $this->createUser(true));
        self::assertSame(1, (int) $this->connection->fetchOne('SELECT is_activated FROM nguser_setting WHERE user_id = 42'));
    }

    public function testMissingTableIsLoggedAndDoesNotStopTheCaller(): void
    {
        $messages = $this->createUser(true);

        self::assertCount(1, $messages);
        self::assertStringContainsString('ngsite:database:create-tables', $messages[0]);
    }

    public function testMissingTableLeavesTheTransactionOfTheCallerAlone(): void
    {
        $this->connection->executeStatement('CREATE TABLE other_table (id INTEGER PRIMARY KEY)');
        $this->connection->beginTransaction();
        $this->connection->executeStatement('INSERT INTO other_table (id) VALUES (1)');

        self::assertCount(1, $this->createUser(true));

        $this->connection->executeStatement('INSERT INTO other_table (id) VALUES (2)');
        $this->connection->commit();
        self::assertSame(2, (int) $this->connection->fetchOne('SELECT COUNT(*) FROM other_table'));
        self::assertTrue($this->entityManager->isOpen());
    }

    public function testDisabledUserIsNotRemembered(): void
    {
        self::assertSame([], $this->createUser(false));
    }

    public function testKeysAreInTheTableOfTheKernel(): void
    {
        $this->connection->executeStatement(sprintf(
            "CREATE TABLE ibexa_user_accountkey (id %s, hash_key VARCHAR(32) DEFAULT '' NOT NULL, "
            . '"time" INTEGER DEFAULT 0 NOT NULL, user_id INTEGER DEFAULT 0 NOT NULL)',
            getenv('USER_TABLES_POSTGRESQL') === false ? 'INTEGER PRIMARY KEY AUTOINCREMENT' : 'SERIAL PRIMARY KEY',
        ));
        $repository = $this->getEntityManager()->getRepository(UserAccountKey::class);
        self::assertInstanceOf(UserAccountKeyRepository::class, $repository);

        $repository->create(42);
        $key = $repository->create(42);

        self::assertNull($repository->getByHash('wrong'));
        self::assertSame(42, $repository->getByHash($key->getHash())?->getUserId());
        self::assertSame(1, (int) $this->connection->fetchOne('SELECT COUNT(*) FROM ibexa_user_accountkey'));

        $repository->removeByHash($key->getHash());
        self::assertNull($repository->getByHash($key->getHash()));
    }

    /**
     * @return string[] the messages in the log
     */
    private function createUser(bool $enabled): array
    {
        $logger = new class extends AbstractLogger {
            /** @var string[] */
            public array $messages = [];

            public function log(mixed $level, string|Stringable $message, array $context = []): void
            {
                $this->messages[] = (string) $message;
            }
        };

        $user = $this->createStub(User::class);
        $user->method('__get')->willReturnMap([['enabled', $enabled], ['id', 42]]);

        $this->entityManager = $this->getEntityManager();
        $repository = $this->entityManager->getRepository(NgUserSetting::class);
        self::assertInstanceOf(NgUserSettingRepository::class, $repository);

        (new CreateUserListener($repository, $logger))->onCreateUser(
            new CreateUserEvent($user, $this->createStub(UserCreateStruct::class), []),
        );

        return $logger->messages;
    }

    private function getEntityManager(): EntityManagerInterface
    {
        $configuration = ORMSetup::createConfiguration(true);
        $configuration->setMetadataDriverImpl(
            new SimplifiedXmlDriver([__DIR__ . '/../../bundle/Resources/config/doctrine' => 'Netgen\Bundle\SiteBundle\Entity']),
        );
        $configuration->enableNativeLazyObjects(true);
        $entityManager = new EntityManager($this->connection, $configuration);

        return $entityManager;
    }
}
