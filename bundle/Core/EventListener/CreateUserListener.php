<?php

declare(strict_types=1);

namespace Netgen\Bundle\SiteBundle\Core\EventListener;

use Doctrine\DBAL\Exception\TableNotFoundException;
use Ibexa\Contracts\Core\Repository\Events\User\CreateUserEvent;
use Netgen\Bundle\SiteBundle\Entity\Repository\NgUserSettingRepository;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;

final class CreateUserListener implements EventSubscriberInterface
{
    public function __construct(
        private NgUserSettingRepository $ngUserSettingRepository,
        private LoggerInterface $logger = new NullLogger(),
    ) {}

    public static function getSubscribedEvents(): array
    {
        return [CreateUserEvent::class => 'onCreateUser'];
    }

    public function onCreateUser(CreateUserEvent $event): void
    {
        $user = $event->getUser();

        if (!$user->enabled) {
            return;
        }

        try {
            $this->ngUserSettingRepository->activateUser($user->id);
        } catch (TableNotFoundException $exception) {
            // The user is stored already, so a project installed without the table must not end with an error page here
            $this->logger->error(
                'The table nguser_setting is missing, so the site does not remember that user {userId} is activated. '
                . 'Create it with: php bin/console ngsite:database:create-tables',
                ['userId' => $user->id, 'exception' => $exception],
            );
        }
    }
}
