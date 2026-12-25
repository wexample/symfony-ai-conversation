<?php

declare(strict_types=1);

namespace Wexample\SymfonyAiConversation\Tests\Unit\Repository;

use PHPUnit\Framework\TestCase;
use Symfony\Component\Uid\Uuid;
use Wexample\SymfonyAiConversation\Entity\ConversationAgent;
use Wexample\SymfonyAiConversation\Repository\AgentRepository;

class AgentRepositoryTest extends TestCase
{
    public function testOneAgentUnderADirectoryIsAskedForByItsIdNotReadAmongThemAll(): void
    {
        $declared = new ConversationAgent('/apps/one/agents/'.Uuid::v7().'.yml');
        $shipped = new ConversationAgent(id: Uuid::v7());

        $repository = $this->createPartialMock(AgentRepository::class, ['find', 'findByPathPrefix']);
        $repository->expects($this->never())->method('findByPathPrefix');
        $repository->method('find')->willReturnCallback(
            static fn (Uuid $id): ?ConversationAgent => match (true) {
                $declared->getId()->equals($id) => $declared,
                $shipped->getId()->equals($id) => $shipped,
                default => null,
            }
        );

        $this->assertSame($declared, $repository->findByPathPrefixAndId('/apps/one', $declared->getId()));
        // Declared under another directory, or one whose name only starts the same: not found from here.
        $this->assertNull($repository->findByPathPrefixAndId('/apps/two', $declared->getId()));
        $this->assertNull($repository->findByPathPrefixAndId('/apps/on', $declared->getId()));
        // An agent a package ships is declared under no directory, and reached from each.
        $this->assertNull($repository->findByPathPrefixAndId('/apps/one', $shipped->getId()));
        $this->assertSame($shipped, $repository->findReachableFrom('/apps/one', $shipped->getId()));
    }
}
