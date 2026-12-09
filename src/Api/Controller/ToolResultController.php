<?php

namespace Wexample\SymfonyAiConversation\Api\Controller;

use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;
use Wexample\SymfonyAi\Service\AgentToolCatalogService;
use Wexample\SymfonyAiConversation\Api\Dto\Entity\AgentConversation\ToolResultDto;
use Wexample\SymfonyAiConversation\Entity\AgentConversation;
use Wexample\SymfonyAiConversation\Service\AgentPageDepartureService;
use Wexample\SymfonyAiConversation\Service\AgentToolTurnService;
use Wexample\SymfonyApi\Api\Attribute\ApiAccess;
use Wexample\SymfonyApi\Api\Attribute\ValidateRequestContent;
use Wexample\SymfonyApi\Api\Class\ApiResponse;
use Wexample\SymfonyApi\Api\Controller\AbstractApiController;
use Wexample\SymfonyConversation\Api\Normalizer\Entity\ConversationMessage\DefaultMessageNormalizer;
use Wexample\SymfonyConversation\Repository\ConversationRepository;
use Wexample\SymfonyConversation\Repository\UserParticipantRepository;
use Wexample\SymfonyHelpers\Controller\AbstractController;
use Wexample\SymfonyHelpers\Voter\AbstractEntityVoter;
use Wexample\SymfonyLoader\Exception\AgentContractUnknownException;
use Wexample\SymfonyLoader\Exception\AgentPageToolUnknownException;
use Wexample\SymfonyLoader\Service\AgentPageReadingService;

/**
 * What the page answers to a tool an agent called, written as a tool line by
 * the person answering it — once per call, however many pages ran it —, the
 * agent told a turn at a time (AgentToolTurnService).
 *
 * A page answers with what it alone knows: data. What an agent's model is
 * told beside it — what a tool is, what a kind of component is — is read on
 * the server (AgentToolCatalogService, AgentPageReadingService), and a name
 * the server knows nothing of is refused.
 */
#[Route(path: '_api/agent-conversation/', name: 'api_agent_conversation_')]
#[ApiAccess(ApiAccess::CONTROLLER, "the conversation's voter")]
class ToolResultController extends AbstractApiController
{
    #[Route(path: 'tool-result', name: 'tool_result', methods: [Request::METHOD_POST], options: AbstractController::ROUTE_OPTIONS_ONLY_EXPOSE)]
    #[ValidateRequestContent(dto: ToolResultDto::class, attributeName: 'toolResultDto')]
    public function create(
        ToolResultDto $toolResultDto,
        ConversationRepository $conversationRepository,
        UserParticipantRepository $userParticipantRepository,
        DefaultMessageNormalizer $normalizer,
        AgentToolTurnService $toolTurns,
        AgentToolCatalogService $toolCatalog,
        AgentPageReadingService $pageReading,
        AgentPageDepartureService $departures,
        EntityManagerInterface $entityManager,
    ): ApiResponse {
        $conversation = $conversationRepository->find($toolResultDto->conversation);

        if (! $conversation) {
            return self::apiResponseError('Unknown conversation.');
        }

        $this->denyAccessUnlessGranted(AbstractEntityVoter::EDIT, $conversation);

        $result = $toolResultDto->toolResult;

        if (! is_string($result['tool'] ?? null) || ! is_string($result['callId'] ?? null)) {
            return self::apiResponseError('A tool result names its tool and the call it answers.');
        }

        // The tools of the page answering — the one reached, after a
        // navigation —: those the agent is given next.
        // Names only, each a tool the server declares.
        if (null !== $toolResultDto->tools && $conversation instanceof AgentConversation) {
            try {
                $conversation->setPageTools($toolCatalog->pageToolNames($toolResultDto->tools));
            } catch (AgentPageToolUnknownException $exception) {
                return self::apiResponseError($exception->getMessage());
            }

            $entityManager->flush();
        }

        // The page as it stands once the call ran: what the agent is shown next.
        if ($conversation instanceof AgentConversation) {
            $conversation->setPageOutline($toolResultDto->outline);
            $entityManager->flush();
        }

        // What the page read of itself, completed with what the server says
        // of it — what each kind of component is, what its actions do —
        // before the agent reads it: the page names its contracts, their
        // text is the server's.
        try {
            $result['results'] = array_map($pageReading->complete(...), is_array($result['results'] ?? null) ? $result['results'] : []);
        } catch (AgentContractUnknownException $exception) {
            return self::apiResponseError($exception->getMessage());
        }

        // A call is answered once — the second answer is the first one —, and
        // the agent told once the calls made with it all are.
        $message = $toolTurns->answer(
            $conversation,
            $result['callId'],
            $result,
            $userParticipantRepository->findOneByConversationAndUser($conversation, $this->getUser()),
        );

        // Answered by a page: a call that left the one before is no longer
        // the server's to answer.
        if ($conversation instanceof AgentConversation) {
            $departures->answered($conversation, $result['callId']);
        }

        return self::apiResponseSuccess(data: $normalizer->normalize($message));
    }
}
