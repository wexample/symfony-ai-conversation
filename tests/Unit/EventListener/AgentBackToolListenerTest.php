<?php

declare(strict_types=1);

namespace Wexample\SymfonyAiConversation\Tests\Unit\EventListener;

use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Event\PostFlushEventArgs;
use Doctrine\ORM\Event\PrePersistEventArgs;
use PHPUnit\Framework\TestCase;
use Psr\EventDispatcher\EventDispatcherInterface;
use RuntimeException;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorage;
use Symfony\Component\Uid\Uuid;
use Wexample\SymfonyAi\Interface\AgentBackToolInterface;
use Wexample\SymfonyAi\Service\AgentBackToolsService;
use Wexample\SymfonyAiConversation\Entity\ClaudeConversation;
use Wexample\SymfonyAiConversation\EventListener\AgentBackToolListener;
use Wexample\SymfonyAiConversation\Service\AgentConversationService;
use Wexample\SymfonyAiConversation\Service\AgentToolTurnService;
use Wexample\SymfonyConversation\Entity\Conversation;
use Wexample\SymfonyConversation\Entity\ConversationMessage;
use Wexample\SymfonyConversation\Repository\MessageRepository;

/**
 * The calls to the server's tools written in one flush, answered once it is
 * done: each call its own — one whose answer cannot be written does not take
 * the others with it.
 */
class AgentBackToolListenerTest extends TestCase
{
    public function testACallWhoseAnswerCannotBeWrittenLeavesTheOtherCallsOfTheFlushTheirsAndIsStillTold(): void
    {
        $conversation = new ClaudeConversation('/sessions/'.Uuid::v7().'.yml');
        $first = $this->call($conversation);
        $second = $this->call($conversation);
        $written = [];

        $entityManager = $this->createStub(EntityManagerInterface::class);
        $entityManager->method('wrapInTransaction')->willReturnCallback(static fn (callable $work): mixed => $work());

        $messages = $this->createStub(MessageRepository::class);
        $messages->method('findOneByProviderMessageIdentifier')->willReturnCallback(
            static fn (string $identifier): ?ConversationMessage => AgentToolTurnService::RESULT_PREFIX.$first->getId() === $identifier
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

        $listener = new AgentBackToolListener(
            new AgentBackToolsService([$this->echoTool()], new TokenStorage()),
            new AgentConversationService($entityManager),
            new AgentToolTurnService($entityManager, $messages, $this->createStub(EventDispatcherInterface::class)),
        );

        $listener->prePersist(new PrePersistEventArgs($first, $entityManager));
        $listener->prePersist(new PrePersistEventArgs($second, $entityManager));

        try {
            $listener->postFlush(new PostFlushEventArgs($entityManager));
            $this->fail('The failure was not told.');
        } catch (RuntimeException $exception) {
            $this->assertSame('The database is gone.', $exception->getMessage());
        }

        $this->assertSame([(string) $second->getId()], array_column($written, 'callId'));
        $this->assertSame([['said' => 'hi']], $written[0]['results']);
    }

    /**
     * A line an engine writes for an agent calling the server's `echo`.
     */
    private function call(Conversation $conversation): ConversationMessage
    {
        $line = new ConversationMessage($conversation);
        $line->setType(ConversationMessage::TYPE_TOOL);
        $line->setBody(json_encode(['name' => 'echo', 'arguments' => ['said' => 'hi']]));

        return $line;
    }

    private function echoTool(): AgentBackToolInterface
    {
        return new class () implements AgentBackToolInterface {
            public function getName(): string
            {
                return 'echo';
            }

            public function getDescription(): string
            {
                return 'Says back what it is told.';
            }

            public function getInputSchema(): array
            {
                return ['type' => 'object'];
            }

            public function getAnnotations(): array
            {
                return ['readOnlyHint' => true];
            }

            public function execute(array $arguments): mixed
            {
                return $arguments;
            }
        };
    }
}
