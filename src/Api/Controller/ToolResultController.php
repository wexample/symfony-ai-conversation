<?php

namespace Wexample\SymfonyAiConversation\Api\Controller;

use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Uid\Uuid;
use Wexample\SymfonyAi\Service\AgentBackToolsService;
use Wexample\SymfonyAiConversation\Api\Dto\Entity\AgentConversation\ToolResultDto;
use Wexample\SymfonyAiConversation\EventListener\AgentBackToolListener;
use Wexample\SymfonyAiConversation\Service\AgentToolTurnService;
use Wexample\SymfonyApi\Api\Attribute\ApiAccess;
use Wexample\SymfonyApi\Api\Attribute\ValidateRequestContent;
use Wexample\SymfonyApi\Api\Class\ApiResponse;
use Wexample\SymfonyApi\Api\Controller\AbstractApiController;
use Wexample\SymfonyConversation\Api\Normalizer\Entity\ConversationMessage\DefaultMessageNormalizer;
use Wexample\SymfonyConversation\Repository\ConversationRepository;
use Wexample\SymfonyConversation\Repository\MessageRepository;
use Wexample\SymfonyConversation\Repository\UserParticipantRepository;
use Wexample\SymfonyHelpers\Controller\AbstractController;
use Wexample\SymfonyHelpers\Voter\AbstractEntityVoter;

/**
 * What the page answers to a tool an agent called, written as a tool line by
 * the person answering it — once per call, however many pages ran it —, the
 * agent told a turn at a time (AgentToolTurnService).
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
        MessageRepository $messageRepository,
        DefaultMessageNormalizer $normalizer,
        AgentBackToolsService $agentBackTools,
        AgentToolTurnService $toolTurns,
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

        // The page lists its own tools; the server's join them here, on their
        // way to the agent, the page knowing nothing of them.
        $called = Uuid::isValid($result['callId']) ? $messageRepository->find($result['callId']) : null;
        $call = $called ? AgentBackToolListener::readCall($called) : null;

        if ($call && is_array($result['results'] ?? null) && $agentBackTools->isToolList($call)) {
            $result['results'] = $agentBackTools->completeToolList($call, $result['results']);
            $result['count'] = count($result['results']);
        }

        // A call is answered once — the second answer is the first one —, and
        // the agent told once the calls made with it all are.
        $message = $toolTurns->answer(
            $conversation,
            $result['callId'],
            $result,
            $userParticipantRepository->findOneByConversationAndUser($conversation, $this->getUser()),
        );

        return self::apiResponseSuccess(data: $normalizer->normalize($message));
    }
}
