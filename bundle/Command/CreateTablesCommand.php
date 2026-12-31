<?php

declare(strict_types=1);

namespace Netgen\Bundle\SiteBundle\Command;

use Doctrine\ORM\EntityManagerInterface;
use Netgen\Bundle\SiteBundle\Installer\TableStatements;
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
    private EntityManagerInterface $entityManager;

    private TableStatements $tableStatements;

    public function __construct(EntityManagerInterface $entityManager, TableStatements $tableStatements)
    {
        $this->entityManager = $entityManager;
        $this->tableStatements = $tableStatements;

        // Parent constructor call is mandatory for commands registered as services
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->setDescription('Creates the tables of the site bundle the database does not have yet')
            ->addOption('dump-sql', null, InputOption::VALUE_NONE, 'Shows the statements and changes nothing');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        // The connection the entities of the bundle use
        $connection = $this->entityManager->getConnection();
        $schemaManager = $connection->createSchemaManager();
        $dumpSql = $input->getOption('dump-sql') === true;

        $tables = $this->tableStatements->get(
            $connection->getDatabasePlatform(),
            static fn (string $name): bool => $schemaManager->tablesExist([$name]),
        );
        foreach ($tables as $name => $statements) {
            if ($statements === []) {
                $output->writeln(sprintf('<comment>%s exists, nothing changed</comment>', $name));

                continue;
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
