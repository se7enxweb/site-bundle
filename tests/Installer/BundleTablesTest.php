<?php

declare(strict_types=1);

namespace Netgen\Bundle\SiteBundle\Tests\Installer;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use Doctrine\ORM\EntityManagerInterface;
use Ibexa\DoctrineSchema\Builder\SchemaBuilder;
use Ibexa\DoctrineSchema\Importer\SchemaImporter;
use Netgen\Bundle\SiteBundle\Command\CreateTablesCommand;
use Netgen\Bundle\SiteBundle\Installer\BuildSchemaListener;
use Netgen\Bundle\SiteBundle\Installer\TableStatements;
use Netgen\Bundle\SiteBundle\Migration\CreateTablesMigration;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\EventDispatcher\EventDispatcher;

use function count;
use function sprintf;

final class BundleTablesTest extends TestCase
{
    private const SCHEMA = __DIR__ . '/../../bundle/Resources/schema/schema.yaml';

    private Connection $connection;

    protected function setUp(): void
    {
        $this->connection = DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]);
    }

    public function testEveryInstallCreatesTheTable(): void
    {
        $dispatcher = new EventDispatcher();
        $dispatcher->addSubscriber(new BuildSchemaListener(self::SCHEMA));
        // A second listener with the same table, as in a project that added it on its own
        $dispatcher->addSubscriber(new BuildSchemaListener(self::SCHEMA));

        $schema = (new SchemaBuilder($dispatcher, new SchemaImporter()))->buildSchema();

        self::assertCount(1, $schema->getTables());
        foreach ($schema->toSql($this->connection->getDatabasePlatform()) as $statement) {
            $this->connection->executeStatement($statement);
        }
        $this->assertTableWorks();
    }

    public function testCommandCreatesTheMissingTable(): void
    {
        self::assertStringContainsString('CREATE TABLE nguser_setting', $this->runCommand(['--dump-sql' => true]));
        self::assertFalse($this->connection->createSchemaManager()->tablesExist(['nguser_setting']));

        self::assertStringContainsString('nguser_setting created', $this->runCommand());
        $this->assertTableWorks();
    }

    public function testUsersOfTheCurrentTableGetTheirRow(): void
    {
        $this->assertUsersGetTheirRow('ibexa_user_setting');
    }

    public function testUsersOfTheEarlierTableGetTheirRow(): void
    {
        $this->assertUsersGetTheirRow('ezuser_setting');
    }

    public function testMigrationOfTheInstallerCreatesTheTable(): void
    {
        $this->connection->executeStatement('CREATE TABLE ibexa_user_setting (user_id INTEGER, is_enabled INTEGER)');
        $this->connection->executeStatement('INSERT INTO ibexa_user_setting VALUES (10, 0), (15, 1)');

        self::assertSame(2, $this->runMigration());
        self::assertSame(15, (int) $this->connection->fetchOne('SELECT user_id FROM nguser_setting WHERE is_activated = 1'));
        $this->assertTableWorks();

        self::assertSame(0, $this->runMigration());
    }

    public function testCommandLeavesAnExistingTableAlone(): void
    {
        $this->connection->executeStatement('CREATE TABLE nguser_setting (user_id INTEGER, is_activated INTEGER, note TEXT)');
        $this->connection->executeStatement("INSERT INTO nguser_setting VALUES (14, 1, 'kept')");

        self::assertStringContainsString('nguser_setting exists, nothing changed', $this->runCommand());
        self::assertSame('kept', $this->connection->fetchOne('SELECT note FROM nguser_setting WHERE user_id = 14'));
    }

    public function testSchemaFilterOfTheProjectHidesNoTable(): void
    {
        $this->connection->getConfiguration()->setSchemaAssetsFilter(static fn (): bool => false);
        $this->assertUsersGetTheirRow('ibexa_user_setting');

        self::assertStringContainsString('nguser_setting exists, nothing changed', $this->runCommand());
        self::assertSame(0, $this->runMigration());
    }

    private function assertUsersGetTheirRow(string $userTable): void
    {
        $this->connection->executeStatement(sprintf('CREATE TABLE %s (user_id INTEGER, is_enabled INTEGER)', $userTable));
        $this->connection->executeStatement(sprintf('INSERT INTO %s VALUES (14, 1), (20, 0), (21, 1)', $userTable));

        self::assertStringContainsString('INSERT INTO nguser_setting', $this->runCommand(['--dump-sql' => true]));
        $this->runCommand();
        $this->runCommand();

        self::assertSame(
            '14:1,21:1',
            $this->connection->fetchOne("SELECT group_concat(user_id || ':' || is_activated) FROM nguser_setting")
        );
    }

    private function assertTableWorks(): void
    {
        $this->connection->executeStatement('INSERT INTO nguser_setting (user_id) VALUES (14)');
        self::assertSame(0, (int) $this->connection->fetchOne('SELECT is_activated FROM nguser_setting WHERE user_id = 14'));
    }

    private function runMigration(): int
    {
        $migration = new CreateTablesMigration($this->connection, new NullLogger());
        $migration->up($this->connection->createSchemaManager()->introspectSchema());
        foreach ($migration->getSql() as $query) {
            $this->connection->executeStatement($query->getStatement());
        }

        return count($migration->getSql());
    }

    /**
     * @param array<string, bool> $input
     */
    private function runCommand(array $input = []): string
    {
        $entityManager = $this->createStub(EntityManagerInterface::class);
        $entityManager->method('getConnection')->willReturn($this->connection);

        $tester = new CommandTester(new CreateTablesCommand($entityManager, new TableStatements(new SchemaImporter(), self::SCHEMA)));
        self::assertSame(0, $tester->execute($input));

        return $tester->getDisplay();
    }
}
