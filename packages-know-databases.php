<?php

/**
 * @copyright Copyright (C) 1998 - 2026 Exponential Foundation and 7x; All rights reserved.
 * @license GNU General Public License v2.0 (or any later version)
 *
 * Runs every migration of every installed package for every database of the platform, without a server. It fails if one
 * stops because it does not know a database, or creates fewer tables there than on MySQL.
 *
 * It also fails if a package only declares a table for the schema event of version 5. The installer runs nothing but the
 * migrations with the tag of the platform, so a new project would not get that table.
 *
 *     php packages-know-databases.php <directory of a project>
 */
declare(strict_types=1);

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\Platforms\AbstractPlatform;
use Doctrine\DBAL\Platforms\MariaDBPlatform;
use Doctrine\DBAL\Platforms\MySQLPlatform;
use Doctrine\DBAL\Platforms\OraclePlatform;
use Doctrine\DBAL\Platforms\PostgreSQLPlatform;
use Doctrine\DBAL\Platforms\SQLitePlatform;
use Doctrine\DBAL\Platforms\SQLServerPlatform;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;
use Doctrine\Migrations\Exception\AbortMigration;
use Doctrine\Migrations\Exception\SkipMigration;
use Ibexa\Contracts\DoctrineMigrations\Migrations\IbexaMigrationInterface;
use Ibexa\Contracts\DoctrineMigrations\Migrations\IbexaMigrationTag;
use Ibexa\Contracts\DoctrineMigrations\Migrations\SqlPlatform;
use Ibexa\Contracts\DoctrineSchema\Builder\SchemaBuilderInterface;
use Ibexa\Contracts\DoctrineSchema\Event\SchemaBuilderEvent;
use Ibexa\Contracts\DoctrineSchema\SchemaBuilderEvents;
use Ibexa\DoctrineSchema\Builder\SchemaBuilder;
use Ibexa\DoctrineSchema\Importer\SchemaImporter;
use Psr\Log\NullLogger;
use Symfony\Component\EventDispatcher\EventDispatcher;
use Symfony\Component\Yaml\Exception\ParseException;
use Symfony\Component\Yaml\Yaml;

error_reporting(E_ALL & ~E_DEPRECATED & ~E_USER_DEPRECATED);
$vendor = rtrim((string)realpath($argv[1] ?? '.'), '/') . '/vendor';
require $vendor . '/autoload.php';

/** An empty database in the memory, which says it is another one */
final class PretendedConnection extends Connection
{
    public static AbstractPlatform $pretended;

    public function getDatabasePlatform(): AbstractPlatform
    {
        return self::$pretended;
    }
}

function platform(SqlPlatform $database): AbstractPlatform
{
    return match ($database) {
        SqlPlatform::MYSQL => new MySQLPlatform(),
        SqlPlatform::MARIADB => new MariaDBPlatform(),
        SqlPlatform::POSTGRESQL => new PostgreSQLPlatform(),
        SqlPlatform::SQLITE => new SQLitePlatform(),
        SqlPlatform::ORACLE => new OraclePlatform(),
        SqlPlatform::SQLSERVER => new SQLServerPlatform(),
    };
}

/**
 * @param list<string> $yamlFiles of the package, for a migration that asks for the schema builder
 *
 * @return array{?string, int, ?string, list<string>} why it stopped, the tables it creates, an error that is not about the database, the SQL
 */
function run(string $class, SqlPlatform $database, array $yamlFiles): array
{
    PretendedConnection::$pretended = platform($database);
    $connection = DriverManager::getConnection(
        ['driver' => 'pdo_sqlite', 'memory' => true, 'wrapperClass' => PretendedConnection::class]
    );
    // For the question whether a table exists: the database is empty
    $native = $connection->getNativeConnection();
    if ($native instanceof PDO) {
        $native->sqliteCreateFunction('to_regclass', static fn (): mixed => null);
    }
    $stopped = $error = null;
    $arguments = [$connection, new NullLogger()];
    foreach (array_slice((new ReflectionMethod($class, '__construct'))->getParameters(), 2) as $parameter) {
        if ((string)$parameter->getType() === SchemaBuilderInterface::class) {
            $dispatcher = new EventDispatcher();
            $dispatcher->addListener(
                SchemaBuilderEvents::BUILD_SCHEMA,
                static function (SchemaBuilderEvent $event) use ($yamlFiles): void {
                    foreach (schemaFiles($yamlFiles) as $file) {
                        $event->getSchemaBuilder()->importSchemaFromFile($file);
                    }
                }
            );
            $arguments[$parameter->getName()] = new SchemaBuilder($dispatcher, new SchemaImporter());
        }
    }
    $migration = new $class(...$arguments);
    try {
        $migration->up(new Schema());
    } catch (SkipMigration) {
    } catch (AbortMigration $exception) {
        $stopped = $exception->getMessage();
    } catch (Throwable $exception) {
        // It wanted to ask the server, so it knows the database
        $error = $exception->getMessage();
    }
    $tables = 0;
    $sql = [];
    foreach ($migration->getSql() as $query) {
        $sql[] = $query->getStatement();
        $tables += preg_match_all('/^\s*CREATE TABLE\b/im', $query->getStatement());
    }

    return [$stopped, $tables, $error, $sql];
}

/**
 * The service files of a package, as text. Without a container this is where the tag of a migration can be seen.
 *
 * @param list<string> $files
 */
function isTagged(string $class, array $files): bool
{
    $short = substr((string)strrchr($class, '\\'), 1);
    foreach ($files as $file) {
        $code = (string)file_get_contents($file);
        if (str_ends_with($file, '.php')) {
            // $services->set(Some::class)->...->tag(...);
            foreach (explode(';', $code) as $statement) {
                if (preg_match('/->set\([^)]*\b' . $short . '::class/', $statement) === 1
                    && (str_contains($statement, 'IbexaMigrationTag::TAG') || str_contains($statement, IbexaMigrationTag::TAG))) {
                    return true;
                }
            }

            continue;
        }
        if (!str_contains($code, IbexaMigrationTag::TAG)) {
            continue;
        }
        try {
            $services = Yaml::parse($code, Yaml::PARSE_CUSTOM_TAGS | Yaml::PARSE_CONSTANT)['services'] ?? [];
        } catch (ParseException) {
            continue;
        }
        foreach ($services as $id => $service) {
            if (!is_array($service) || ltrim($service['class'] ?? $id, '\\') !== $class) {
                continue;
            }
            foreach ($service['tags'] ?? [] as $tag) {
                if (($tag['name'] ?? $tag) === IbexaMigrationTag::TAG) {
                    return true;
                }
            }
        }
    }

    return false;
}

/**
 * @param list<string> $files
 *
 * @return list<string>
 */
function schemaFiles(array $files): array
{
    return array_values(array_filter(
        $files,
        static fn (string $file): bool => preg_match('/^tables:/m', (string)file_get_contents($file)) === 1
    ));
}

/**
 * @param list<string> $files
 *
 * @return list<string> the tables in the schema files of a package
 */
function declaredTables(array $files): array
{
    $tables = [];
    foreach (schemaFiles($files) as $file) {
        foreach ((new SchemaImporter())->importFromFile($file)->getTables() as $table) {
            $tables[] = $table->getObjectName()->toString();
        }
    }

    return array_values(array_unique($tables));
}

/**
 * @param list<string> $statements
 *
 * @return list<string> the tables that are there afterwards
 */
function createdTables(array $statements): array
{
    $tables = [];
    foreach ($statements as $statement) {
        if (preg_match_all('/^\s*CREATE TABLE (?:IF NOT EXISTS )?[`"]?(\w+)/im', $statement, $created) > 0) {
            array_push($tables, ...$created[1]);
        }
        if (preg_match('/^\s*(?:ALTER TABLE [`"]?(\w+)[`"]? RENAME (?:TO )?|RENAME TABLE [`"]?(\w+)[`"]? TO )[`"]?(\w+)[`"]?\s*$/i', $statement, $renamed) === 1) {
            $tables = array_diff($tables, [$renamed[1] ?: $renamed[2]]);
            $tables[] = $renamed[3];
        }
    }

    return array_values($tables);
}

$installed = json_decode((string)file_get_contents($vendor . '/composer/installed.json'), true)['packages'];
$checked = $failed = 0;
$declared = $created = [];
foreach ($installed as $package) {
    $directory = realpath($vendor . '/composer/' . $package['install-path']);
    $classes = $phpFiles = $yamlFiles = [];
    $listens = false;
    // vendor/doctrine has base classes and examples only
    if ($directory === false || str_starts_with($package['name'], 'doctrine/')) {
        continue;
    }
    $files = new RecursiveIteratorIterator(new RecursiveCallbackFilterIterator(
        new RecursiveDirectoryIterator($directory, FilesystemIterator::SKIP_DOTS),
        static fn (SplFileInfo $file): bool => !$file->isDir()
            || !in_array(strtolower($file->getFilename()), ['tests', 'test', 'vendor', 'node_modules', '.git'], true)
    ));
    foreach ($files as $file) {
        if (in_array($file->getExtension(), ['yaml', 'yml'], true)) {
            $yamlFiles[] = $file->getPathname();
        }
        if ($file->getExtension() !== 'php') {
            continue;
        }
        $code = (string)file_get_contents($file->getPathname());
        // The package that defines the event has the name of the constant only
        $listens = $listens || str_contains($code, 'SchemaBuilderEvents::BUILD_SCHEMA =>');
        if (str_contains($code, 'ContainerConfigurator')) {
            $phpFiles[] = $file->getPathname();
        }
        if (preg_match('/^(?:final |readonly )*class (\w+) extends \w*Migration\b/m', $code, $name) !== 1
            || preg_match('/^namespace ([\w\\\\]+);/m', $code, $namespace) !== 1) {
            continue;
        }
        $class = $namespace[1] . '\\' . $name[1];
        if (!class_exists($class)) {
            require_once $file->getPathname();
        }
        if (is_subclass_of($class, AbstractMigration::class)) {
            $classes[] = $class;
        }
    }
    sort($classes);
    foreach ($classes as $class) {
        ++$checked;
        [$stoppedOnMySql, $tablesOnMySql, , $sql] = run($class, SqlPlatform::MYSQL, $yamlFiles);
        if (isTagged($class, [...$phpFiles, ...$yamlFiles])) {
            array_push($created, ...$sql);
        } elseif (is_subclass_of($class, IbexaMigrationInterface::class)) {
            ++$failed;
            echo "FAIL {$package['name']} {$package['version']}, $class: has no tag, so the installer does not run it\n";
        }
        foreach (SqlPlatform::all() as $database) {
            [$stopped, $tables] = run($class, $database, $yamlFiles);
            $problem = match (true) {
                $stopped !== null && ($stoppedOnMySql === null || str_contains($stopped, 'none of these')) => $stopped,
                $tables < $tablesOnMySql => "creates $tables of $tablesOnMySql tables",
                default => null,
            };
            if ($problem !== null) {
                ++$failed;
                echo "FAIL {$package['name']} {$package['version']}, ", substr((string)strrchr($class, '\\'), 1),
                    ", $database->value: $problem\n";
            }
        }
    }
    if ($listens) {
        $declared["{$package['name']} {$package['version']}"] = declaredTables($yamlFiles);
    }
    if ($classes !== []) {
        echo "     {$package['name']} {$package['version']}: ", count($classes), " migrations\n";
    }
}
// Renames need the tables of the migrations before them, whatever package those are from
$there = createdTables($created);
foreach ($declared as $package => $tables) {
    $missing = array_diff($tables, $there);
    echo $missing === [] ? '     ' : 'FAIL ', "$package: declares ", count($tables), ' tables for the schema event',
        $missing === [] ? '' : ', but no migration creates ' . implode(', ', $missing), "\n";
    $failed += count($missing);
}
echo "$checked migrations for ", count(SqlPlatform::all()), " databases, $failed problems\n";
exit($checked > 0 && $failed === 0 ? 0 : 1);
