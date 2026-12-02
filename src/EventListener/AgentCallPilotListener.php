<?php

namespace Wexample\SymfonyAiConversation\EventListener;

use Doctrine\Bundle\DoctrineBundle\Attribute\AsDoctrineListener;
use Doctrine\ORM\Event\PrePersistEventArgs;
use Doctrine\ORM\Events;
use Wexample\SymfonyAiConversation\Entity\AgentConversation;
use Wexample\SymfonyConversation\Entity\ConversationMessage;

/**
 * A call the agent makes is the tab's it acts in (AgentConversation::$pilotTab):
 * written into the call as it is saved (`tab`), so that of the tabs open on
 * the conversation — each hearing it live — that one alone runs it, the
 * others only showing it.
 */
#[AsDoctrineListener(event: Events::prePersist)]
final class AgentCallPilotListener
{
    public const string KEY_TAB = 'tab';

    public function prePersist(PrePersistEventArgs $args): void
    {
        $message = $args->getObject();

        if (! $message instanceof ConversationMessage) {
            return;
        }

        $conversation = $message->getConversation();
        $call = AgentBackToolListener::readCall($message);

        if (! $call || ! $conversation instanceof AgentConversation || null === $conversation->getPilotTab() || isset($call[self::KEY_TAB])) {
            return;
        }

        // Read again as objects, not arrays: an empty `arguments: {}` written
        // back as `[]` is a list to the page, not the arguments it was.
        $body = json_decode((string) $message->getBody(), false);
        $body->{self::KEY_TAB} = $conversation->getPilotTab();
        $message->setBody(json_encode($body, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
    }
}
