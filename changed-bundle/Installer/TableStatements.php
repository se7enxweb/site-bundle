<?php

declare(strict_types=1);

namespace Netgen\Bundle\SiteBundle\Installer;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Schema\Table;
use Ibexa\Contracts\DoctrineSchema\SchemaImporterInterface;

use function sprintf;

/**
 * The statements for the tables of the bundle a database does not have yet.
 */
final class TableStatements
{
    /** Where the kernel keeps whether a user is enabled, the current name first */
    private const USER_TABLES = ['ibexa_user_setting', 'ezuser_setting'];

    public function __construct(
        private readonly SchemaImporterInterface $schemaImporter,
        private readonly string $schemaPath,
    ) {}

    /**
     * @return array<string, list<string>> by the name of the table, empty for one that exists
     */
    public function get(Connection $connection): array
    {
        $statements = [];
        foreach ($this->schemaImporter->importFromFile($this->schemaPath)->getTables() as $table) {
            $name = $table->getObjectName()->toString();
            $statements[$name] = TableCheck::exists($connection, $name) ? [] : $this->create($table, $name, $connection);
        }

        return $statements;
    }

    /**
     * @return list<string>
     */
    private function create(Table $table, string $name, Connection $connection): array
    {
        $statements = $connection->getDatabasePlatform()->getCreateTableSQL($table);
        if ($name !== 'nguser_setting') {
            return $statements;
        }

        foreach (self::USER_TABLES as $userTable) {
            if (TableCheck::exists($connection, $userTable)) {
                // What the bundle writes when an enabled user is created, for those created without the table
                $statements[] = sprintf(
                    'INSERT INTO nguser_setting (user_id, is_activated) SELECT user_id, 1 FROM %s WHERE is_enabled = 1',
                    $userTable,
                );

                break;
            }
        }

        return $statements;
    }
}
