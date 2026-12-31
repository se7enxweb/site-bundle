<?php

declare(strict_types=1);

namespace Netgen\Bundle\SiteBundle\Migration;

use DateTimeImmutable;
use Doctrine\DBAL\Schema\Schema;
use Ibexa\Contracts\DoctrineMigrations\Migrations\AbstractSqlMigration;
use Ibexa\Contracts\DoctrineMigrations\Migrations\IbexaMigrationInterface;
use Ibexa\DoctrineSchema\Importer\SchemaImporter;
use Netgen\Bundle\SiteBundle\Installer\TableStatements;

/**
 * The installer of the Platform runs the migrations of all packages. Unlike the one of version 5, it does not create the
 * tables a package only adds to the schema.
 */
final class CreateTablesMigration extends AbstractSqlMigration implements IbexaMigrationInterface
{
    private const SCHEMA = __DIR__ . '/../Resources/schema/schema.yaml';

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
        $tables = (new TableStatements(new SchemaImporter(), self::SCHEMA))->get($this->platform, $schema->hasTable(...));
        foreach ($tables as $statements) {
            foreach ($statements as $statement) {
                $this->addSql($statement);
            }
        }
    }
}
