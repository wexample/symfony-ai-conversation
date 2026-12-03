<?php

namespace Wexample\SymfonyAiConversation\Api\Controller;

use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;
use Wexample\SymfonyAi\Service\AgentToolCatalogService;
use Wexample\SymfonyAiConversation\Api\Dto\Entity\AgentConversation\PilotDto;
use Wexample\SymfonyAiConversation\Entity\AgentConversation;
use Wexample\SymfonyApi\Api\Attribute\ApiAccess;
use Wexample\SymfonyApi\Api\Attribute\ValidateRequestContent;
use Wexample\SymfonyApi\Api\Class\ApiResponse;
use Wexample\SymfonyApi\Api\Controller\AbstractApiController;
use Wexample\SymfonyConversation\Repository\ConversationRepository;
use Wexample\SymfonyHelpers\Controller\AbstractController;
use Wexample\SymfonyHelpers\Voter\AbstractEntityVoter;
use Wexample\SymfonyLoader\Exception\AgentPageToolUnknownException;

/**
 * The tab the person writes from becomes the one the agent acts in: said
 * before what they write is sent, so the calls it answers with are that
 * tab's (AgentConversation::$pilotTab) — with the tools of its page, the
 * agent given them (AgentConversation::$pageTools).
 */
#[Route(path: '_api/agent-conversation/', name: 'api_agent_conversation_')]
#[ApiAccess(ApiAccess::CONTROLLER, "the conversation's voter")]
class PilotController extends AbstractApiController
{
    #[Route(path: 'pilot', name: 'pilot', methods: [Request::METHOD_POST], options: AbstractController::ROUTE_OPTIONS_ONLY_EXPOSE)]
    #[ValidateRequestContent(dto: PilotDto::class, attributeName: 'pilotDto')]
    public function pilot(
        PilotDto $pilotDto,
        ConversationRepository $conversationRepository,
        AgentToolCatalogService $toolCatalog,
        EntityManagerInterface $entityManager,
    ): ApiResponse {
        $conversation = $conversationRepository->find($pilotDto->conversation);

        if (! $conversation instanceof AgentConversation) {
            return self::apiResponseError('Unknown agent conversation.');
        }

        $this->denyAccessUnlessGranted(AbstractEntityVoter::EDIT, $conversation);

        $conversation->setPilotTab($pilotDto->tab);

        // Names only, each a tool the server declares: a name it does not is
        // refused, with the message it would have gone with.
        if (null !== $pilotDto->tools) {
            try {
                $conversation->setPageTools($toolCatalog->pageToolNames($pilotDto->tools));
            } catch (AgentPageToolUnknownException $exception) {
                return self::apiResponseError($exception->getMessage());
            }
        }

        $entityManager->flush();

        return self::apiResponseSuccess();
    }
}
