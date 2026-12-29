<?php

declare(strict_types=1);

namespace Netgen\Bundle\SiteBundle\Installer;

use EzSystems\DoctrineSchema\API\Event\SchemaBuilderEvent;
use EzSystems\DoctrineSchema\API\Event\SchemaBuilderEvents;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;

/**
 * Adds the table of the bundle to the schema every install type creates.
 */
final class BuildSchemaListener implements EventSubscriberInterface
{
    private const TABLE = 'nguser_setting';

    private string $schemaPath;

    public function __construct(string $schemaPath)
    {
        $this->schemaPath = $schemaPath;
    }

    public static function getSubscribedEvents(): array
    {
        return [SchemaBuilderEvents::BUILD_SCHEMA => 'onBuildSchema'];
    }

    public function onBuildSchema(SchemaBuilderEvent $event): void
    {
        // A project may have added the table to its schema on its own
        if ($event->getSchema()->hasTable(self::TABLE)) {
            return;
        }

        $event->getSchemaBuilder()->importSchemaFromFile($this->schemaPath);
    }
}
