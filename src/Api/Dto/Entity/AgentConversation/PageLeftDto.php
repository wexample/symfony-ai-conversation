<?php

namespace Wexample\SymfonyAiConversation\Api\Dto\Entity\AgentConversation;

use Symfony\Component\Validator\Constraints\Type;
use Wexample\SymfonyApi\Api\Attribute\RequiredDtoProperty;
use Wexample\SymfonyApi\Api\Dto\AbstractDto;
use Wexample\SymfonyHelpers\Helper\VariableHelper;

/**
 * What a page says on being left by a call of the agent: the answers it
 * holds for the page reached to send — the server's to give, if none does
 * (AgentPageDepartureService).
 */
class PageLeftDto extends AbstractDto
{
    #[Type(VariableHelper::VARIABLE_TYPE_STRING)]
    #[RequiredDtoProperty]
    public string $conversation;

    /** @var list<array{tool: string, callId: string, results: array}> */
    #[Type(VariableHelper::VARIABLE_TYPE_ARRAY)]
    #[RequiredDtoProperty]
    public array $toolResults;
}
