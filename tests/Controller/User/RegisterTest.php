<?php

declare(strict_types=1);

namespace Netgen\Bundle\SiteBundle\Tests\Controller\User;

use Ibexa\Contracts\Core\Repository\ContentTypeService;
use Ibexa\Contracts\Core\Repository\Repository;
use Ibexa\Contracts\Core\Repository\UserService;
use Ibexa\Contracts\Core\Repository\Values\Content\Field;
use Ibexa\Contracts\Core\Repository\Values\User\UserCreateStruct as APIUserCreateStruct;
use Ibexa\Contracts\Core\SiteAccess\ConfigResolverInterface;
use Ibexa\Core\Base\Exceptions\NotFoundException;
use Ibexa\Core\FieldType\User\Type as UserType;
use Ibexa\Core\FieldType\User\Value as UserValue;
use Ibexa\Core\Repository\Values\ContentType\ContentType;
use Ibexa\Core\Repository\Values\ContentType\FieldDefinitionCollection;
use Ibexa\Core\Repository\Values\User\User;
use Ibexa\Core\Repository\Values\User\UserCreateStruct;
use Ibexa\Core\Repository\Values\User\UserGroup;
use Netgen\Bundle\SiteBundle\Controller\User\Register;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use Symfony\Component\DependencyInjection\Container;
use Symfony\Component\Form\FormFactoryInterface;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;
use Symfony\Contracts\EventDispatcher\EventDispatcherInterface;
use Twig\Environment;

#[CoversClass(Register::class)]
final class RegisterTest extends TestCase
{
    public function testTheAccountFieldGetsTheDataOfTheForm(): void
    {
        $account = new UserValue();
        $contentType = new ContentType(['fieldDefinitions' => new FieldDefinitionCollection([]), 'defaultAlwaysAvailable' => true]);
        $struct = new UserCreateStruct(['contentType' => $contentType]);
        $struct->fields = [
            new Field(['fieldDefIdentifier' => 'first_name', 'fieldTypeIdentifier' => 'ibexa_string', 'value' => 'New']),
            new Field(['fieldDefIdentifier' => 'user_account', 'fieldTypeIdentifier' => $this->getAccountFieldType(), 'value' => $account]),
        ];

        $created = null;
        $userService = self::createStub(UserService::class);
        $userService->method('newUserCreateStruct')->willReturn($struct);
        $userService->method('loadUsersByEmail')->willReturn([]);
        $userService->method('loadUserByLogin')->willThrowException(new NotFoundException('User', 'visitor'));
        $userService->method('loadUserGroup')->willReturn(new UserGroup());
        $userService->method('createUser')->willReturnCallback(
            static function (APIUserCreateStruct $userCreateStruct) use (&$created): User {
                $created = $userCreateStruct;

                return new User(['enabled' => true]);
            },
        );

        $contentTypeService = self::createStub(ContentTypeService::class);
        $contentTypeService->method('loadContentTypeByIdentifier')->willReturn($contentType);

        $repository = self::createStub(Repository::class);
        $repository->method('getUserService')->willReturn($userService);
        $repository->method('sudo')->willReturnCallback(static fn (callable $callback): mixed => $callback($repository));

        $configResolver = self::createStub(ConfigResolverInterface::class);
        $configResolver->method('getParameter')->willReturnCallback(
            static fn (string $name): mixed => match ($name) {
                'languages' => ['eng-GB'],
                'user.auto_enable' => true,
                'user.user_group_content_id' => 11,
                default => $name,
            },
        );

        $eventDispatcher = self::createStub(EventDispatcherInterface::class);
        $eventDispatcher->method('dispatch')->willReturnArgument(0);

        $controller = new Register($userService, $contentTypeService, $eventDispatcher, $repository, $configResolver);
        $controller->setContainer($this->getContainer());

        $controller(new Request());

        self::assertSame($struct, $created);
        self::assertSame('visitor', $account->login);
        self::assertSame('visitor@example.com', $account->email);
        self::assertSame('Trial-Password-2027', $account->plainPassword);
        self::assertTrue($account->enabled);
    }

    /**
     * The name that the installed core gives to the field type of accounts.
     */
    private function getAccountFieldType(): string
    {
        return (new ReflectionClass(UserType::class))->newInstanceWithoutConstructor()->getFieldTypeIdentifier();
    }

    /**
     * The services that the controller takes from the container: a form that a visitor has filled in, and the templates.
     */
    private function getContainer(): Container
    {
        $formFactory = self::createStub(FormFactoryInterface::class);
        $formFactory->method('create')->willReturnCallback(
            static function (string $type, mixed $data): FormInterface {
                $data->payload->login = 'visitor';
                $data->payload->email = 'visitor@example.com';
                $data->payload->password = 'Trial-Password-2027';

                $form = self::createStub(FormInterface::class);
                $form->method('handleRequest')->willReturnSelf();
                $form->method('isSubmitted')->willReturn(true);
                $form->method('isValid')->willReturn(true);
                $form->method('getData')->willReturn($data);

                return $form;
            },
        );

        $authorizationChecker = self::createStub(AuthorizationCheckerInterface::class);
        $authorizationChecker->method('isGranted')->willReturn(true);

        $twig = self::createStub(Environment::class);
        $twig->method('render')->willReturn('');

        $container = new Container();
        $container->set('form.factory', $formFactory);
        $container->set('security.authorization_checker', $authorizationChecker);
        $container->set('twig', $twig);

        return $container;
    }
}
