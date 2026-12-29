<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Provenance;

use Nowo\TaskBoardBundle\Provenance\Attribute\AsWriteChannel;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpKernel\Event\ControllerArgumentsEvent;
use Symfony\Component\HttpKernel\Kernel;
use Symfony\Component\HttpKernel\KernelEvents;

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
     * The attributes of the replaced controller, kept for the wrapper (#[IsGranted], CSRF, rate limits and the like run
     * after this listener, in the order they are declared), in the shape the running Symfony's setController() takes:
     * since 8.1 the flat list in declaration order (`getAttributes('*')`; the grouped array is deprecated there), on 7.4 /
     * 8.0 the array grouped by class.
     *
     * `mixed` on purpose: the 7.4 and 8.1+ stubs declare setController()'s argument as two incompatible array shapes, so
     * no array type passes PHPStan on both; the version is read at run time (`constant()`) for the same reason (a
     * constant comparison is always true or false to the analysers of one version, and Rector removes the other branch).
     */
    private static function attributesOf(ControllerArgumentsEvent $event): mixed
    {
        // @phpstan-ignore argument.type (the 7.4 / 8.0 stubs know class names only; '*' is passed on 8.1+ alone, see above)
        return constant(Kernel::class . '::VERSION_ID') < 80100 ? $event->getAttributes() : $event->getAttributes('*');
    }
}
