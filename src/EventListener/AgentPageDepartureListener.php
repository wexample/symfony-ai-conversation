<?php

namespace Wexample\SymfonyAiConversation\EventListener;

use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpKernel\Event\ResponseEvent;
use Symfony\Component\HttpKernel\KernelEvents;
use Wexample\SymfonyAiConversation\Service\AgentPageDepartureService;
use Wexample\SymfonyHelpers\Entity\Interfaces\UserEntityInterface;

/**
 * A page a browser opens — a document, not what a page fetches — served to a
 * person whose agent's call left a page: the page reached is given its delay
 * from this answer on (AgentPageDepartureService::stillUnderWay). A form whose
 * request takes its time no longer eats the delay of the page it leads to.
 */
#[AsEventListener(event: KernelEvents::RESPONSE)]
final readonly class AgentPageDepartureListener
{
    public function __construct(
        private Security $security,
        private AgentPageDepartureService $departures,
    ) {
    }

    public function __invoke(ResponseEvent $event): void
    {
        $request = $event->getRequest();

        if (! $event->isMainRequest() || ! in_array('text/html', $request->getAcceptableContentTypes(), true)) {
            return;
        }

        $user = $this->security->getUser();

        if ($user instanceof UserEntityInterface) {
            $this->departures->stillUnderWay($user);
        }
    }
}
