<?php

namespace Wexample\SymfonyAiConversation\Event;

use Symfony\Contracts\EventDispatcher\Event;
use Wexample\SymfonyConversation\Entity\Conversation;
use Wexample\SymfonyConversation\Entity\ConversationMessage;

/**
 * Said once every call an agent made together is answered, for whatever
 * drives it: what came of them, a line each, in the order the calls were
 * written — sent to the agent as one turn, so that it goes on once. A call
 * made alone is a turn of one.
 */
class AgentToolTurnAnsweredEvent extends Event
{
    /**
     * @param list<ConversationMessage> $results
     */
    public function __construct(
        public readonly Conversation $conversation,
        public readonly array $results,
    ) {
    }
}
