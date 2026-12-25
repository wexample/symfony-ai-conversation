<?php

declare(strict_types=1);

namespace Wexample\SymfonyAiConversation\Tests\Unit\Repository;

use PHPUnit\Framework\TestCase;
use Symfony\Component\Uid\Uuid;
use Wexample\SymfonyAiConversation\Entity\ClaudeConversation;
use Wexample\SymfonyAiConversation\Repository\ClaudeConversationRepository;

class ClaudeConversationRepositoryTest extends TestCase
{
    public function testOneConversationUnderADirectoryIsAskedForByItsIdNotReadAmongThemAll(): void
    {
        $held = new ClaudeConversation('/apps/one/sessions/'.Uuid::v7().'.yml');

        $repository = $this->createPartialMock(ClaudeConversationRepository::class, ['find', 'findByPathPrefix']);
        $repository->expects($this->never())->method('findByPathPrefix');
        $repository->method('find')->willReturnCallback(
            static fn (Uuid $id): ?ClaudeConversation => $held->getId()->equals($id) ? $held : null
        );

        $this->assertSame($held, $repository->findByPathPrefixAndId('/apps/one', $held->getId()));
        // Held inside another app, or one whose name only starts the same: not found from here.
        $this->assertNull($repository->findByPathPrefixAndId('/apps/two', $held->getId()));
        $this->assertNull($repository->findByPathPrefixAndId('/apps/on', $held->getId()));
        $this->assertNull($repository->findByPathPrefixAndId('/apps/one', Uuid::v7()));
    }
}
