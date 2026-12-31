<?php
// tables the packages declare through the schema event, but the database does not have
declare(strict_types=1);
use Ibexa\Contracts\DoctrineSchema\SchemaBuilderEvents;
$p = getcwd(); require $p . '/vendor/autoload.php'; (new Symfony\Component\Dotenv\Dotenv())->bootEnv($p . '/.env');
$k = new App\Kernel($_SERVER['APP_ENV'], false); $k->boot(); $c = $k->getContainer();
set_exception_handler(static function (Throwable $e): never { echo $e::class, ': ', $e->getMessage(), "\n"; exit(1); });
$d = $c->get('event_dispatcher'); $all = $d->getListeners(SchemaBuilderEvents::BUILD_SCHEMA); echo count($all), " listeners\n"; $owner = []; $only = new Symfony\Component\EventDispatcher\EventDispatcher();
foreach ($all as $l) {
    $only->addListener(SchemaBuilderEvents::BUILD_SCHEMA, $l);
    $name = is_array($l) ? (is_object($l[0]) ? $l[0]::class : (string) $l[0]) : (is_object($l) ? $l::class : 'function');
    foreach ((new Ibexa\DoctrineSchema\Builder\SchemaBuilder($only, new Ibexa\DoctrineSchema\Importer\SchemaImporter()))->buildSchema()->getTables() as $t) { $owner[$t->getObjectName()->toString()] ??= $name; }
}
$m = $c->get('doctrine')->getConnection()->createSchemaManager(); $missing = 0; $by = [];
foreach ($owner as $t => $o) { $there = $m->tablesExist([trim($t, '"`')]); $by[$o][$there ? 'there' : 'missing'][] = $t; }
foreach ($by as $o => $x) { echo $o, ': ', count($x['there'] ?? []), ' there', isset($x['missing']) ? ', MISSING ' . implode(' ', $x['missing']) : '', "\n"; }
