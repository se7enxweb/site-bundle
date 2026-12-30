<?php

declare(strict_types=1);

namespace Netgen\Bundle\SiteBundle\MongoDb;

use Ibexa\DoctrineSchema\MongoDb\CollectionProvider;

/**
 * The collection of the table this bundle creates. The one with the account keys belongs to core.
 */
final class SiteCollections implements CollectionProvider
{
    public const string USER_SETTINGS = 'nguser_setting';

    /**
     * @return array<string, array{counter: string|null, fields: array<string, array{string, mixed}>, indexes: array<string, array{string[], bool}>}>
     */
    public function getCollections(): array
    {
        return [
            self::USER_SETTINGS => [
                'counter' => null,
                'fields' => [
                    'user_id' => ['integer', 0],
                    'is_activated' => ['integer', 0],
                ],
                'indexes' => [
                    'PRIMARY' => [['user_id'], true],
                ],
            ],
        ];
    }
}
