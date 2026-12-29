<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Provenance;

use Nowo\TaskBoardBundle\Provenance\Attribute\AsWriteChannel;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpKernel\Event\ControllerArgumentsEvent;
use Symfony\Component\HttpKernel\Kernel;
use Symfony\Component\HttpKernel\KernelEvents;

use function array_merge;
use function array_values;
use function constant;

/**
 * Since 3.7.0 (Beacon spec 235, FR-004): runs a controller that declares {@see AsWriteChannel} inside
 * {@see WriteChannelScope::run()}, so the writes of that one call carry the controller's channel. The last listener of
 * `kernel.controller_arguments` (after the security, CSRF and argument listeners): it wraps the resolved controller
 * with its resolved arguments and changes nothing else. Nothing is kept on the service (FrankenPHP worker mode); the
 * scope is popped when the controller returns or throws.
 */
final readonly class WriteChannelControllerListener implements EventSubscriberInterface
{
    public function __construct(private WriteChannelScope $scope)
    {
    }

    public static function getSubscribedEvents(): array
    {
        return [KernelEvents::CONTROLLER_ARGUMENTS => ['onControllerArguments', -4096]];
    }

    public function onControllerArguments(ControllerArgumentsEvent $event): void
    {
        $channel = null;
        // Class attributes come first, the action's last: the action's wins.
        foreach ($event->getAttributes(AsWriteChannel::class) as $declared) {
            if ($declared instanceof AsWriteChannel) {
                $channel = $declared->channel;
            }
        }
        if (!$channel instanceof WriteChannel) {
            return;
        }
        $controller = $event->getController();
        $scope      = $this->scope;
        $event->setController(
            // @igor-ignore - The closure runs once, for this request's controller call; nothing keeps it after the response.
            static fn (mixed ...$arguments): mixed => $scope->run($channel, static fn (): mixed => $controller(...$arguments)),
            self::attributesOf($event),
        );
    }

    /**
     * The attributes of the replaced controller, kept for the wrapper (#[IsGranted] and the like run after this
     * listener), in the shape the running Symfony's setController() takes: a flat list since 8.1 (the grouped array is
     * deprecated there), the array grouped by class on 7.4 / 8.0. The flat list is the grouped array flattened, class by
     * class in declaration order (each class's attributes in their order).
     *
     * `mixed` on purpose: the 7.4 and 8.1+ stubs declare setController()'s argument as two incompatible array shapes, so
     * no array type passes PHPStan on both; the version is read at run time (`constant()`) for the same reason (a
     * constant comparison is always true or false to the analysers of one version).
     */
    private static function attributesOf(ControllerArgumentsEvent $event): mixed
    {
        $grouped = $event->getAttributes();

        return constant(Kernel::class . '::VERSION_ID') < 80100 ? $grouped : array_merge(...array_values($grouped));
    }
}
