<?php

namespace Wexample\SymfonyAiConversation\Service;

use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;
use Psr\EventDispatcher\EventDispatcherInterface;
use Symfony\Component\Uid\Uuid;
use Wexample\SymfonyAiConversation\Event\AgentToolTurnAnsweredEvent;
use Wexample\SymfonyAiConversation\EventListener\AgentBackToolListener;
use Wexample\SymfonyAiConversation\Helper\AgentToolTurnHelper;
use Wexample\SymfonyConversation\Entity\Conversation;
use Wexample\SymfonyConversation\Entity\ConversationMessage;
use Wexample\SymfonyConversation\Entity\ConversationParticipant;
use Wexample\SymfonyConversation\Repository\MessageRepository;

/**
 * What came of the calls an agent made, written as tool lines — by the page
 * for its tools, by the server for its own — and handed to whatever drives
 * the agent a turn at a time (AgentToolTurnAnsweredEvent): the calls made
 * together answered together, once the last of them is.
 *
 * An agent told of each answer apart goes on once for each: as many agents
 * as calls, acting over one another. The lines of a conversation are written
 * one at a time here (a lock on the conversation), so that the line
 * answering the last call of a turn is one alone, whoever wrote the others
 * and when.
 */
final readonly class AgentToolTurnService
{
    /** What names the answer to a call, by the call: one per call. */
    public const string RESULT_PREFIX = 'tool_result:';

    public function __construct(
        private EntityManagerInterface $entityManager,
        private MessageRepository $messages,
        private EventDispatcherInterface $dispatcher,
    ) {
    }

    /**
     * The answer to a call written, once: a call already answered keeps its
     * first answer, given back. `$result` is the line's body — `tool`,
     * `callId`, `results` —, given the arguments of the call it answers
     * (`arguments`): an answer read alone says what was asked; and the id
     * the model's provider gave that call (`toolCallId`), for whatever drives
     * the agent to hand the answer back as the call's own.
     *
     * @param array<string, mixed> $result
     */
    public function answer(Conversation $conversation, string $callId, array $result, ?ConversationParticipant $author): ConversationMessage
    {
        [$line, $turn] = $this->entityManager->wrapInTransaction(function () use ($conversation, $callId, $result, $author): array {
            $this->entityManager->lock($conversation, LockMode::PESSIMISTIC_WRITE);

            if ($existing = $this->messages->findOneByProviderMessageIdentifier(self::RESULT_PREFIX.$callId)) {
                return [$existing, null];
            }

            $result = $this->withCallOf($callId, $result);

            $line = $this->messages->createNewMessage(
                $conversation,
                ConversationMessage::TYPE_TOOL,
                json_encode($result, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR),
                $author,
            );
            $line->setProviderMessageIdentifier(self::RESULT_PREFIX.$callId);
            $conversation->setDateLastMessage($line->getDateCreated());
            $this->messages->save($line);

            return [$line, $this->answeredTurnOf($callId, $line)];
        });

        if (null !== $turn) {
            $this->dispatcher->dispatch(new AgentToolTurnAnsweredEvent($conversation, $turn));
        }

        return $line;
    }

    /**
     * A call as its line holds it — `name`, `arguments` —, null when there
     * is no such call.
     *
     * @return array<string, mixed>|null
     */
    public function callOf(string $callId): ?array
    {
        $called = Uuid::isValid($callId) ? $this->messages->find($callId) : null;

        return $called ? AgentBackToolListener::readCall($called) : null;
    }

    /**
     * The answer given what its call's line says of it: the call's arguments,
     * and the id the provider gave it (its line's `providerMessageIdentifier`)
     * — each when there is one, and the answer says none of its own.
     *
     * @param array<string, mixed> $result
     *
     * @return array<string, mixed>
     */
    private function withCallOf(string $callId, array $result): array
    {
        $called = Uuid::isValid($callId) ? $this->messages->find($callId) : null;
        $call = $called ? AgentBackToolListener::readCall($called) : null;

        if (null === $call) {
            return $result;
        }

        return $result
            + (isset($call['arguments']) ? ['arguments' => $call['arguments']] : [])
            + (null !== $called->getProviderMessageIdentifier() ? ['toolCallId' => $called->getProviderMessageIdentifier()] : []);
    }

    /**
     * The answers to the calls made with this one, in the order the calls
     * were written; null while one of them is not written, or not answered.
     *
     * @return list<ConversationMessage>|null
     */
    private function answeredTurnOf(string $callId, ConversationMessage $line): ?array
    {
        $called = Uuid::isValid($callId) ? $this->messages->find($callId) : null;
        $call = $called ? AgentBackToolListener::readCall($called) : null;
        $names = $call ? AgentToolTurnHelper::callsOf($call) : null;

        // Made alone: a turn of one.
        if (null === $names) {
            return [$line];
        }

        $calls = [];
        foreach ($this->messages->findBy(['providerMessageIdentifier' => $names]) as $one) {
            $calls[$one->getProviderMessageIdentifier()] = $one;
        }

        if (count($calls) < count($names)) {
            return null;
        }

        $answers = [];
        foreach ($this->messages->findBy(['providerMessageIdentifier' => array_map(
            static fn (ConversationMessage $one): string => self::RESULT_PREFIX.$one->getId(),
            $calls,
        )]) as $answer) {
            $answers[$answer->getProviderMessageIdentifier()] = $answer;
        }

        if (count($answers) < count($names)) {
            return null;
        }

        return array_map(
            static fn (string $name): ConversationMessage => $answers[self::RESULT_PREFIX.$calls[$name]->getId()],
            $names,
        );
    }
}
