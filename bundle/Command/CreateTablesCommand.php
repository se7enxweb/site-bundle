<?php

declare(strict_types=1);

namespace Netgen\Bundle\SiteBundle\Command;

use Doctrine\ORM\EntityManagerInterface;
use EzSystems\DoctrineSchema\API\SchemaImporter;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

use function sprintf;

/**
 * For projects installed before the bundle added its tables to the schema. A table that exists is never changed. A table
 * that is created gets the rows of the enabled users the project already has.
 */
final class CreateTablesCommand extends Command
{
    /** Where the kernel keeps whether a user is enabled, the current name first */
    private const USER_TABLES = ['ibexa_user_setting', 'ezuser_setting'];

    private EntityManagerInterface $entityManager;

    private SchemaImporter $schemaImporter;

    private string $schemaPath;

    public function __construct(EntityManagerInterface $entityManager, SchemaImporter $schemaImporter, string $schemaPath)
    {
        $this->entityManager = $entityManager;
        $this->schemaImporter = $schemaImporter;
        $this->schemaPath = $schemaPath;

        // Parent constructor call is mandatory for commands registered as services
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->setName('ngsite:database:create-tables')
            ->setDescription('Creates the tables of the site bundle the database does not have yet')
            ->addOption('dump-sql', null, InputOption::VALUE_NONE, 'Shows the statements and changes nothing');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        // The connection the entities of the bundle use
        $connection = $this->entityManager->getConnection();
        $schemaManager = $connection->getSchemaManager();
        $dumpSql = $input->getOption('dump-sql') === true;

        foreach ($this->schemaImporter->importFromFile($this->schemaPath)->getTables() as $table) {
            $name = $table->getName();
            if ($schemaManager->tablesExist([$name])) {
                $output->writeln(sprintf('<comment>%s exists, nothing changed</comment>', $name));

                continue;
            }

            $statements = $connection->getDatabasePlatform()->getCreateTableSQL($table);
            foreach (self::USER_TABLES as $userTable) {
                if ($name === 'nguser_setting' && $schemaManager->tablesExist([$userTable])) {
                    // What the bundle writes when an enabled user is created, for those created without the table
                    $statements[] = sprintf(
                        'INSERT INTO nguser_setting (user_id, is_activated) SELECT user_id, 1 FROM %s WHERE is_enabled = 1',
                        $userTable,
                    );

                    break;
                }
            }

            foreach ($statements as $statement) {
                if ($dumpSql) {
                    $output->writeln($statement . ';');

                    continue;
                }

                $connection->executeStatement($statement);
            }

            if (!$dumpSql) {
                $output->writeln(sprintf('<info>%s created</info>', $name));
            }
        }

        return 0;
    }
}
