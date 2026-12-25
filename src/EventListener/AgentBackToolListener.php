<?php

namespace Wexample\SymfonyAiConversation\EventListener;

use Doctrine\Bundle\DoctrineBundle\Attribute\AsDoctrineListener;
use Doctrine\ORM\Event\PostFlushEventArgs;
use Doctrine\ORM\Event\PrePersistEventArgs;
use Doctrine\ORM\Events;
use Symfony\Component\Security\Core\User\UserInterface;
use Symfony\Contracts\Service\ResetInterface;
use Throwable;
use Wexample\SymfonyAi\Service\AgentBackToolsService;
use Wexample\SymfonyAiConversation\Service\AgentConversationService;
use Wexample\SymfonyAiConversation\Service\AgentPageAnswerService;
use Wexample\SymfonyAiConversation\Service\AgentToolTurnService;
use Wexample\SymfonyConversation\Entity\ConversationMessage;

/**
 * The calls an agent makes to the tools of the server, answered here before
 * the page hears of them.
 *
 * Whatever writes an agent's call — an engine's callback, a transcript — writes
 * a tool message; when it calls a tool of the server (AgentBackToolsService),
 * the call is marked as answered here before it is saved, so the page shows it
 * and does not run it, and once saved it is run as the conversation's owner
 * and answered as the page answers — a tool message naming the call, written
 * by the person holding the conversation —, which goes to the engine with
 * the answers to the calls made with it (AgentToolTurnService).
 *
 * Run after the flush, as a request of its own would: a call announced and
 * then rolled back is not one to answer.
 */
#[AsDoctrineListener(event: Events::prePersist)]
#[AsDoctrineListener(event: Events::postFlush)]
class AgentBackToolListener implements ResetInterface
{
    /** @var ConversationMessage[] */
    private array $pending = [];

    public function __construct(
        private readonly AgentBackToolsService $agentBackTools,
        private readonly AgentConversationService $agentConversations,
        private readonly AgentToolTurnService $toolTurns,
    ) {
    }

    public function reset(): void
    {
        $this->pending = [];
    }

    public function prePersist(PrePersistEventArgs $args): void
    {
        $message = $args->getObject();
        $call = $message instanceof ConversationMessage ? self::readCall($message) : null;

        if (! $call || $this->agentBackTools->isAnsweredHere($call) || ! $this->agentBackTools->handles($call)) {
            return;
        }

        // Marked on the body read as objects: an empty `arguments: {}` stays one.
        $body = json_decode((string) $message->getBody(), false);
        $marked = (object) $this->agentBackTools->markAnsweredHere(get_object_vars($body));
        $message->setBody(json_encode($marked, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
        $this->pending[] = $message;
    }

    public function postFlush(PostFlushEventArgs $args): void
    {
        $pending = $this->pending;
        $this->pending = [];
        $failure = null;

        foreach ($pending as $message) {
            // The calls are forgotten by now: one that cannot be answered is
            // told once the others of the flush are.
            try {
                $call = self::readCall($message);
                $callId = (string) $message->getId();
                $conversation = $message->getConversation();
                $holder = $this->agentConversations->holderOf($conversation);
                $owner = $holder?->getUser();
                $results = $this->agentBackTools->answer($call, $owner instanceof UserInterface ? $owner : null);
                // How to use what the tool answered, as the tool itself says it:
                // beside the answer, as a page tool's (AgentPageAnswerService).
                $usage = $this->agentBackTools->usage($call, $results);

                $this->toolTurns->answer(
                    $conversation,
                    $callId,
                    ['tool' => $this->agentBackTools->toolNameOf($call), 'callId' => $callId, 'count' => count($results), 'results' => $results]
                        + ($usage ? [AgentPageAnswerService::KEY_USAGE => $usage] : []),
                    $holder,
                );
            } catch (Throwable $exception) {
                $failure ??= $exception;
            }
        }

        if (null !== $failure) {
            throw $failure;
        }
    }

    /**
     * The call a tool message carries — `{name, arguments}` —, null for a
     * page's answer (`callId`) or anything else.
     *
     * @return array<string, mixed>|null
     */
    public static function readCall(ConversationMessage $message): ?array
    {
        if (ConversationMessage::TYPE_TOOL !== $message->getType()) {
            return null;
        }

        $body = json_decode((string) $message->getBody(), true);

        return is_array($body) && is_string($body['name'] ?? null) && ! isset($body['callId']) ? $body : null;
    }
}
