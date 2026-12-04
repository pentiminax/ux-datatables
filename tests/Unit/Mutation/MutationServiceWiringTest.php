<?php

declare(strict_types=1);

namespace Pentiminax\UX\DataTables\Tests\Unit\Mutation;

use Pentiminax\UX\DataTables\Controller\AjaxEditController;
use Pentiminax\UX\DataTables\EventListener\MutationExceptionListener;
use Pentiminax\UX\DataTables\Mercure\MercureUpdatePublisher;
use Pentiminax\UX\DataTables\Mercure\NullMercurePublisher;
use Pentiminax\UX\DataTables\Mutation\MutationNotifier;
use Pentiminax\UX\DataTables\PentiminaxDataTablesBundle;
use Pentiminax\UX\DataTables\Security\MutationTokenValidator;
use Pentiminax\UX\DataTables\Tests\Support\BootsTwigKernel;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Symfony\Component\EventDispatcher\EventDispatcherInterface;

/**
 * @internal
 */
#[CoversClass(PentiminaxDataTablesBundle::class)]
final class MutationServiceWiringTest extends TestCase
{
    use BootsTwigKernel;

    #[Test]
    public function it_wires_the_notifier_with_the_mercure_publisher_interface(): void
    {
        $this->assertInstanceOf(MercureUpdatePublisher::class, $this->readPrivateProperty($this->notifier(), 'publisher'));
    }

    #[Test]
    public function it_wires_the_notifier_with_the_mercure_topic_resolver(): void
    {
        // Registered in config/services.php, not config/mercure.php: mutations
        // must resolve topics even when Mercure is not installed. Asserting the identity,
        // not the type, is what rules out a second resolver built inline for the notifier.
        $this->assertSame(
            $this->container->get('datatables.mercure.topic_resolver'),
            $this->readPrivateProperty($this->notifier(), 'topicResolver'),
        );
    }

    #[Test]
    public function it_wires_the_notifier_with_the_event_dispatcher(): void
    {
        $this->assertSame($this->service('event_dispatcher'), $this->readPrivateProperty($this->notifier(), 'eventDispatcher'));
    }

    #[Test]
    public function it_shares_one_notifier_between_every_mutation_service(): void
    {
        $notifier = $this->notifier();

        $this->assertSame($notifier, $this->readPrivateProperty($this->service('test.datatables.mutation.mutator'), 'notifier'));
        $this->assertSame($notifier, $this->readPrivateProperty($this->service('test.datatables.mutation.bulk_action_runner'), 'notifier'));
        $this->assertSame($notifier, $this->readPrivateProperty($this->service('test.datatables.form.edit_form_service'), 'notifier'));
    }

    #[Test]
    public function it_registers_the_mutation_exception_listener_with_priority(): void
    {
        /** @var EventDispatcherInterface $dispatcher */
        $dispatcher = $this->service('event_dispatcher');

        foreach ($dispatcher->getListeners('kernel.exception') as $listener) {
            if ($listener instanceof MutationExceptionListener || (\is_array($listener) && $listener[0] instanceof MutationExceptionListener)) {
                $this->assertSame(10, $dispatcher->getListenerPriority('kernel.exception', $listener));

                return;
            }
        }

        $this->fail('MutationExceptionListener must be registered on kernel.exception.');
    }

    #[Test]
    public function it_always_wires_the_mutation_token_validator_with_a_csrf_token_manager(): void
    {
        $validator = $this->service('test.datatables.security.mutation_token_validator');

        $this->assertInstanceOf(MutationTokenValidator::class, $validator);

        // The guard must never be left without a manager, even when the application
        // has no CSRF component configured: otherwise every mutation would be rejected.
        // CsrfTokenManagerPass swaps this id for the application's own manager when one
        // exists, so the identity is the wiring under test -- the type is only its shape.
        $this->assertSame(
            $this->service('test.datatables.security.csrf_token_manager'),
            $this->readPrivateProperty($validator, 'csrfTokenManager'),
        );
    }

    #[Test]
    public function it_registers_the_null_mercure_publisher_fallback_service(): void
    {
        $this->assertInstanceOf(NullMercurePublisher::class, $this->service('test.datatables.mercure.null_publisher'));
    }

    #[Test]
    public function it_wires_the_ajax_edit_controller_with_the_boolean_mutation_context_resolver(): void
    {
        $this->assertInstanceOf(AjaxEditController::class, $this->service('datatables.controller.ajax_edit'));
        $this->assertSame(
            $this->container->get('datatables.mutation.boolean_context_resolver'),
            $this->readPrivateProperty($this->container->get('datatables.ajax.row_action_gate'), 'toggleResolver'),
        );
    }

    #[Test]
    public function it_wires_the_row_scope_guard_into_every_single_row_consumer(): void
    {
        $guard = $this->container->get('datatables.mutation.row_scope_guard');

        $this->assertSame($guard, $this->readPrivateProperty($this->container->get('datatables.ajax.row_action_gate'), 'scopeGuard'));
    }

    private function notifier(): MutationNotifier
    {
        $notifier = $this->service('test.datatables.mutation.notifier');
        $this->assertInstanceOf(MutationNotifier::class, $notifier);

        return $notifier;
    }

    private function readPrivateProperty(object $object, string $property): mixed
    {
        $reflection = new \ReflectionProperty($object, $property);
        $reflection->setAccessible(true);

        return $reflection->getValue($object);
    }
}
