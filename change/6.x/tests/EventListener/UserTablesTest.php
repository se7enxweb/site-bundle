<?php

declare(strict_types=1);

namespace Netgen\Bundle\SiteBundle\Tests\EventListener;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use Doctrine\ORM\EntityManager;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Events;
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
use Netgen\Bundle\SiteBundle\EventListener\UserAccountKeyTableListener;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Log\AbstractLogger;
use Stringable;

use function sprintf;

final class UserTablesTest extends TestCase
{
    private Connection $connection;

    protected function setUp(): void
    {
        $this->connection = DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]);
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

    public function testDisabledUserIsNotRemembered(): void
    {
        self::assertSame([], $this->createUser(false));
    }

    #[DataProvider('provideTableNames')]
    public function testKeysAreInTheTableOfTheKernel(string $table): void
    {
        $this->createKeyTable($table);
        $repository = $this->getEntityManager()->getRepository(UserAccountKey::class);
        self::assertInstanceOf(UserAccountKeyRepository::class, $repository);

        $repository->create(42);
        $key = $repository->create(42);

        self::assertNull($repository->getByHash('wrong'));
        self::assertSame(42, $repository->getByHash($key->getHash())?->getUserId());
        self::assertSame(1, (int) $this->connection->fetchOne(sprintf('SELECT COUNT(*) FROM %s', $table)));

        $repository->removeByHash($key->getHash());
        self::assertNull($repository->getByHash($key->getHash()));
    }

    public static function provideTableNames(): iterable
    {
        yield 'current name' => ['ibexa_user_accountkey'];

        yield 'earlier name' => ['ezuser_accountkey'];
    }

    public function testCurrentNameWinsWhenBothTablesExist(): void
    {
        $this->createKeyTable('ezuser_accountkey');
        $this->createKeyTable('ibexa_user_accountkey');

        self::assertSame(
            'ibexa_user_accountkey',
            $this->getEntityManager()->getClassMetadata(UserAccountKey::class)->getTableName(),
        );
    }

    private function createKeyTable(string $table): void
    {
        $this->connection->executeStatement(sprintf(
            "CREATE TABLE %s (id INTEGER PRIMARY KEY AUTOINCREMENT, hash_key VARCHAR(32) DEFAULT '' NOT NULL, "
            . "'time' INTEGER DEFAULT 0 NOT NULL, user_id INTEGER DEFAULT 0 NOT NULL)",
            $table,
        ));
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

        $repository = $this->getEntityManager()->getRepository(NgUserSetting::class);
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
        $entityManager->getEventManager()->addEventListener(Events::loadClassMetadata, new UserAccountKeyTableListener());

        return $entityManager;
    }
}
