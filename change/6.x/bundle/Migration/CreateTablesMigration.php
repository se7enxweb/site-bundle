<?php

declare(strict_types=1);

namespace Netgen\Bundle\SiteBundle\Migration;

use DateTimeImmutable;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Schema\Schema;
use Ibexa\Contracts\DoctrineMigrations\Migrations\AbstractSqlMigration;
use Ibexa\Contracts\DoctrineMigrations\Migrations\IbexaMigrationInterface;
use Ibexa\Contracts\DoctrineMigrations\Migrations\MigrationRunContext;
use Netgen\Bundle\SiteBundle\Installer\TableStatements;
use Psr\Log\LoggerInterface;

/**
 * The installer of the Platform runs the migrations of all packages. Unlike the one of version 5, it does not create the
 * tables a package only adds to the schema.
 */
final class CreateTablesMigration extends AbstractSqlMigration implements IbexaMigrationInterface
{
    public function __construct(
        Connection $connection,
        LoggerInterface $logger,
        MigrationRunContext $migrationRunContext,
        private readonly TableStatements $tableStatements,
    ) {
        parent::__construct($connection, $logger, $migrationRunContext);
    }

    public function getDescription(): string
    {
        return 'Creates the tables of the site bundle';
    }

    public static function getTargetVersion(): string
    {
        return '6.0.0';
    }

    public static function getCreationDate(): DateTimeImmutable
    {
        return new DateTimeImmutable('2026-12-31 00:00:00');
    }

    public function up(Schema $schema): void
    {
        // A project may have the table already, from the command of the bundle or from version 5
        foreach ($this->tableStatements->get($this->platform, $schema->hasTable(...)) as $statements) {
            foreach ($statements as $statement) {
                $this->addSql($statement);
            }
        }
    }
}
