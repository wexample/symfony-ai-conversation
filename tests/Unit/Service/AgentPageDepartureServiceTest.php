<?php

declare(strict_types=1);

namespace Wexample\SymfonyAiConversation\Tests\Unit\Service;

use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\TestCase;
use Psr\EventDispatcher\EventDispatcherInterface;
use RuntimeException;
use Symfony\Component\Uid\Uuid;
use Twig\Environment;
use Wexample\SymfonyAiConversation\Entity\AgentConversation;
use Wexample\SymfonyAiConversation\Entity\ClaudeConversation;
use Wexample\SymfonyAiConversation\Repository\AgentConversationRepository;
use Wexample\SymfonyAiConversation\Service\AgentPageAnswerService;
use Wexample\SymfonyAiConversation\Service\AgentPageDepartureService;
use Wexample\SymfonyAiConversation\Service\AgentToolTurnService;
use Wexample\SymfonyConversation\Entity\Conversation;
use Wexample\SymfonyConversation\Entity\ConversationMessage;
use Wexample\SymfonyConversation\Repository\MessageRepository;
use Wexample\SymfonyLoader\Service\AgentContractService;
use Wexample\SymfonyLoader\Service\AgentPageReadingService;
use Wexample\SymfonyLoader\Service\AgentPageToolsService;
use Wexample\SymfonyLoader\Service\AgentToolNoticeService;

/**
 * The answers a page held on being left, given by the server once no page
 * sent them: each call its own — one that cannot be answered as it was held
 * does not take the others with it, the departure being gone by then.
 */
class AgentPageDepartureServiceTest extends TestCase
{
    public function testAReadingThatCannotBeCompletedIsAnsweredAsAnErrorAndTheOtherCallsAreAnswered(): void
    {
        $conversation = $this->leftHolding([
            // A reading naming a contract the server knows nothing of.
            ['tool' => 'find_components', 'callId' => 'a', 'results' => [['contracts' => ['board' => '@unknown/board'], 'components' => []]]],
            ['tool' => 'act', 'callId' => 'b', 'results' => [['opened' => true]]],
        ]);
        $written = [];

        $this->service($conversation, $written)->answerUnanswered();

        $this->assertNull($conversation->getPageDeparture());
        $this->assertSame(['a', 'b'], array_column($written, 'callId'));
        $this->assertSame([['error' => 'No agent contract at "@unknown/board".']], $written[0]['results']);
        $this->assertSame([['opened' => true, 'page_left_unanswered' => true]], $written[1]['results']);
    }

    public function testACallWhoseAnswerCannotBeWrittenLeavesTheOthersTheirsAndIsStillTold(): void
    {
        $conversation = $this->leftHolding([
            ['tool' => 'act', 'callId' => 'a', 'results' => [['opened' => true]]],
            ['tool' => 'act', 'callId' => 'b', 'results' => [['opened' => true]]],
        ]);
        $written = [];

        try {
            $this->service($conversation, $written, failing: 'a')->answerUnanswered();
            $this->fail('The failure was not told.');
        } catch (RuntimeException $exception) {
            $this->assertSame('The database is gone.', $exception->getMessage());
        }

        $this->assertSame(['b'], array_column($written, 'callId'));
    }

    /**
     * A conversation whose page was left a while ago, holding these answers.
     *
     * @param list<array<string, mixed>> $answers
     */
    private function leftHolding(array $answers): AgentConversation
    {
        return (new ClaudeConversation('/sessions/'.Uuid::v7().'.yml'))->setPageDeparture([
            'at' => time() - AgentPageDepartureService::ANSWER_DELAY - 1,
            'author' => null,
            'answers' => $answers,
        ]);
    }

    /**
     * The service over its own collaborators, the database and the contract
     * files stood for: no view holds a contract, and the answer to the call
     * `$failing` cannot be written.
     *
     * @param list<array<string, mixed>> $written the bodies of the lines written, in order
     */
    private function service(AgentConversation $conversation, array &$written, ?string $failing = null): AgentPageDepartureService
    {
        $entityManager = $this->createStub(EntityManagerInterface::class);
        $entityManager->method('wrapInTransaction')->willReturnCallback(static fn (callable $work): mixed => $work());

        $conversations = $this->createStub(AgentConversationRepository::class);
        $conversations->method('findWithPageDeparture')->willReturn([$conversation]);

        $messages = $this->createStub(MessageRepository::class);
        $messages->method('findOneByProviderMessageIdentifier')->willReturnCallback(
            static fn (string $identifier): ?ConversationMessage => AgentToolTurnService::RESULT_PREFIX.$failing === $identifier
                ? throw new RuntimeException('The database is gone.')
                : null
        );
        $messages->method('createNewMessage')->willReturnCallback(static function (Conversation $conversation, string $type, string $body): ConversationMessage {
            $line = new ConversationMessage($conversation);
            $line->setType($type);
            $line->setBody($body);
            $line->setDateCreatedNow();

            return $line;
        });
        $messages->method('save')->willReturnCallback(static function (ConversationMessage $line) use (&$written): void {
            $written[] = json_decode((string) $line->getBody(), true);
        });

        $toolTurns = new AgentToolTurnService($entityManager, $messages, $this->createStub(EventDispatcherInterface::class));
        $twig = $this->createStub(Environment::class);
        $contracts = $this->createStub(AgentContractService::class);
        $tools = $this->createStub(AgentPageToolsService::class);
        $tools->method('notices')->willReturn(['answer' => [], 'errors' => []]);

        return new AgentPageDepartureService(
            $entityManager,
            $conversations,
            $toolTurns,
            new AgentPageAnswerService(
                new AgentPageReadingService($contracts, $twig),
                new AgentToolNoticeService($tools, $contracts, $twig),
                $toolTurns,
            ),
        );
    }
}
