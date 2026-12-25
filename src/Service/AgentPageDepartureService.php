<?php

namespace Wexample\SymfonyAiConversation\Service;

use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Scheduler\Attribute\AsPeriodicTask;
use Throwable;
use Wexample\SymfonyAiConversation\Entity\AgentConversation;
use Wexample\SymfonyAiConversation\Helper\AgentPageDepartureHelper;
use Wexample\SymfonyAiConversation\Repository\AgentConversationRepository;
use Wexample\SymfonyConversation\Entity\ConversationParticipant;
use Wexample\SymfonyConversation\Entity\UserConversationParticipant;
use Wexample\SymfonyHelpers\Attribute\WorkerSafe;
use Wexample\SymfonyHelpers\Entity\Interfaces\UserEntityInterface;
use Wexample\SymfonyLoader\Exception\AgentContractUnknownException;
use Wexample\SymfonyLoader\Exception\AgentPageToolUnknownException;

/**
 * A call that leaves the page — a link followed, a form sent — is answered
 * from the page reached, once the conversation is open there again. A page
 * reached holding no agent — a bare layout, a sign-in — answers nothing, and
 * the agent's turn would wait for good.
 *
 * So the page says it goes, with the answers it holds (`leave`); the page
 * reached has a while to send them (`ANSWER_DELAY`), counted from the last
 * page served to that person (`stillUnderWay`); past it, the server
 * answers in its place (`answerUnanswered`), each marked as unanswered — and
 * the agent is left no page to act in: nobody there would run its calls.
 */
#[WorkerSafe('Holds services only.')]
final readonly class AgentPageDepartureService
{
    /**
     * How long the page reached is given to answer, in seconds, from when it
     * is served: long enough for a page of hundreds of components to mount
     * its chat — one did in 27 s. A page holding none is answered for that
     * much later.
     */
    public const int ANSWER_DELAY = 45;

    public function __construct(
        private EntityManagerInterface $entityManager,
        private AgentConversationRepository $conversations,
        private AgentToolTurnService $toolTurns,
        private AgentPageAnswerService $pageAnswers,
    ) {
    }

    /**
     * The page goes, holding these answers for the page reached.
     *
     * @param list<array<string, mixed>> $answers A tool line's body each: `tool`, `callId`, `results`.
     */
    public function leave(AgentConversation $conversation, array $answers, ?ConversationParticipant $author): void
    {
        $conversation->setPageDeparture([
            'at' => time(),
            'author' => $author?->getId()->toRfc4122(),
            'answers' => $answers,
        ]);
        $this->entityManager->flush();
    }

    /**
     * A page served to this person while a call's answers wait: the
     * navigation the call started is still under way — a form whose request
     * takes its time, the redirect after it, the page reached —, so the page
     * reached is given its delay from now.
     */
    public function stillUnderWay(UserEntityInterface $user): void
    {
        $renewed = false;

        foreach ($this->conversations->findWithPageDeparture() as $conversation) {
            $departure = $conversation->getPageDeparture();
            $author = $departure['author']
                ? $this->entityManager->find(ConversationParticipant::class, $departure['author'])
                : null;

            if ($author instanceof UserConversationParticipant && $author->getUser()->getId()->equals($user->getId())) {
                $conversation->setPageDeparture(['at' => time()] + $departure);
                $renewed = true;
            }
        }

        if ($renewed) {
            $this->entityManager->flush();
        }
    }

    /** A call was answered by a page: no longer the server's to answer. */
    public function answered(AgentConversation $conversation, string $callId): void
    {
        $departure = $conversation->getPageDeparture();

        if (null === $departure) {
            return;
        }

        $answers = AgentPageDepartureHelper::without($departure['answers'], $callId);
        $conversation->setPageDeparture($answers ? ['answers' => $answers] + $departure : null);
        $this->entityManager->flush();
    }

    /**
     * The departures no page answered in time, answered here. The worker
     * running this lives on: what it read at its last pass is forgotten
     * first, a conversation is read as it now stands.
     */
    #[AsPeriodicTask(frequency: 5)]
    public function answerUnanswered(): void
    {
        $this->entityManager->clear();

        foreach ($this->conversations->findWithPageDeparture() as $conversation) {
            $departure = $conversation->getPageDeparture();

            if (null === $departure || time() - $departure['at'] < self::ANSWER_DELAY) {
                continue;
            }

            $author = $departure['author']
                ? $this->entityManager->find(ConversationParticipant::class, $departure['author'])
                : null;

            // Nobody is in the page reached to run a call: the agent is left
            // none of its tools, and no frame — before its turn goes on.
            $conversation
                ->setPageDeparture(null)
                ->setPageTools([])
                ->setPageOutline(null);
            $this->entityManager->flush();

            $failure = null;

            foreach ($departure['answers'] as $answer) {
                // The departure is gone: nothing answers these calls again.
                // One that cannot be answered is told once the others are.
                try {
                    $this->toolTurns->answer($conversation, (string) $answer['callId'], $this->unanswered($answer), $author);
                } catch (Throwable $exception) {
                    $failure ??= $exception;
                }
            }

            if (null !== $failure) {
                throw $failure;
            }
        }
    }

    /**
     * What the server answers in the page's place for a call it held: its
     * results completed and marked as unanswered. What the page held is its
     * word alone — a reading naming a contract the server does not know
     * cannot be completed: the call is answered with why, as its error.
     *
     * @param array<string, mixed> $answer
     *
     * @return array<string, mixed>
     */
    private function unanswered(array $answer): array
    {
        try {
            $answer = $this->pageAnswers->complete(AgentPageDepartureHelper::unanswered($answer));
        } catch (AgentContractUnknownException|AgentPageToolUnknownException $exception) {
            return ['tool' => $answer['tool'], 'callId' => $answer['callId'], 'results' => [['error' => $exception->getMessage()]]];
        }

        if (array_any($answer['results'], static fn (mixed $result): bool => is_array($result) && isset($result[AgentPageDepartureHelper::KEY_UNANSWERED]))) {
            $answer[AgentPageAnswerService::KEY_USAGE][] = AgentPageDepartureHelper::UNANSWERED_NOTICE;
        }

        return $answer;
    }
}
