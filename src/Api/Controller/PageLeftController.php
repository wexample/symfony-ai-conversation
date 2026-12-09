<?php

namespace Wexample\SymfonyAiConversation\Api\Controller;

use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;
use Wexample\SymfonyAiConversation\Api\Dto\Entity\AgentConversation\PageLeftDto;
use Wexample\SymfonyAiConversation\Entity\AgentConversation;
use Wexample\SymfonyAiConversation\Service\AgentPageDepartureService;
use Wexample\SymfonyApi\Api\Attribute\ApiAccess;
use Wexample\SymfonyApi\Api\Attribute\ValidateRequestContent;
use Wexample\SymfonyApi\Api\Class\ApiResponse;
use Wexample\SymfonyApi\Api\Controller\AbstractApiController;
use Wexample\SymfonyConversation\Repository\ConversationRepository;
use Wexample\SymfonyConversation\Repository\UserParticipantRepository;
use Wexample\SymfonyHelpers\Controller\AbstractController;
use Wexample\SymfonyHelpers\Voter\AbstractEntityVoter;
use Wexample\SymfonyLoader\Exception\AgentPageToolUnknownException;
use Wexample\SymfonyLoader\Service\AgentPageToolsService;

/**
 * The page an agent acts in, said to be left by one of its calls, as it
 * goes: the answers it holds are kept for the page reached to send, and
 * given by the server if none does (AgentPageDepartureService).
 */
#[Route(path: '_api/agent-conversation/', name: 'api_agent_conversation_')]
#[ApiAccess(ApiAccess::CONTROLLER, "the conversation's voter")]
class PageLeftController extends AbstractApiController
{
    #[Route(path: 'page-left', name: 'page_left', methods: [Request::METHOD_POST], options: AbstractController::ROUTE_OPTIONS_ONLY_EXPOSE)]
    #[ValidateRequestContent(dto: PageLeftDto::class, attributeName: 'pageLeftDto')]
    public function create(
        PageLeftDto $pageLeftDto,
        ConversationRepository $conversationRepository,
        UserParticipantRepository $userParticipantRepository,
        AgentPageDepartureService $departures,
        AgentPageToolsService $pageTools,
    ): ApiResponse {
        $conversation = $conversationRepository->find($pageLeftDto->conversation);

        if (! $conversation instanceof AgentConversation) {
            return self::apiResponseError('Unknown agent conversation.');
        }

        $this->denyAccessUnlessGranted(AbstractEntityVoter::EDIT, $conversation);

        $answers = [];

        foreach ($pageLeftDto->toolResults as $answer) {
            if (! is_array($answer) || ! is_string($answer['tool'] ?? null) || ! is_string($answer['callId'] ?? null)) {
                return self::apiResponseError('A tool result names its tool and the call it answers.');
            }

            try {
                $pageTools->get($answer['tool']);
            } catch (AgentPageToolUnknownException $exception) {
                return self::apiResponseError($exception->getMessage());
            }

            $answers[] = [
                'tool' => $answer['tool'],
                'callId' => $answer['callId'],
                'results' => is_array($answer['results'] ?? null) ? array_values($answer['results']) : [],
                // The contract of the component acted on, as the page names
                // it: read when the answer is given (AgentPageAnswerService).
                ...(is_string($answer['contract'] ?? null) ? ['contract' => $answer['contract']] : []),
            ];
        }

        $departures->leave(
            $conversation,
            $answers,
            $userParticipantRepository->findOneByConversationAndUser($conversation, $this->getUser()),
        );

        return self::apiResponseSuccess();
    }
}
