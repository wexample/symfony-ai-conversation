<?php

namespace Wexample\SymfonyAiConversation\EventListener;

use Doctrine\Bundle\DoctrineBundle\Attribute\AsDoctrineListener;
use Doctrine\ORM\Event\PrePersistEventArgs;
use Doctrine\ORM\Events;
use Wexample\SymfonyAiConversation\Entity\AgentConversation;
use Wexample\SymfonyConversation\Entity\ConversationMessage;

/**
 * The browser tab an agent conversation answers (AgentConversation::$pilotTab):
 * the one the person last wrote from, as their line says (`tab`); every line
 * written after without one — the agent's answer, its calls, an error — is
 * that tab's. Of the tabs open on the conversation, each hearing it live, that
 * one alone sounds the answer and runs the calls, the others only showing them.
 */
#[AsDoctrineListener(event: Events::prePersist)]
final class AgentMessageTabListener
{
    public function prePersist(PrePersistEventArgs $args): void
    {
        $message = $args->getObject();

        if (! $message instanceof ConversationMessage) {
            return;
        }

        $conversation = $message->getConversation();

        if (! $conversation instanceof AgentConversation) {
            return;
        }

        if (null !== $message->getTab()) {
            $conversation->setPilotTab($message->getTab());
        } else {
            $message->setTab($conversation->getPilotTab());
        }
    }
}
