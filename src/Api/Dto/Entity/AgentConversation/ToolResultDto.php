<?php

namespace Wexample\SymfonyAiConversation\Api\Dto\Entity\AgentConversation;

use Symfony\Component\Validator\Constraints\Type;
use Wexample\SymfonyApi\Api\Attribute\RequiredDtoProperty;
use Wexample\SymfonyApi\Api\Dto\AbstractDto;
use Wexample\SymfonyHelpers\Helper\VariableHelper;

/**
 * What the page answers to a tool the agent called in a conversation: the
 * tool, the call it answers, the results — and the tools of the page
 * answering.
 */
class ToolResultDto extends AbstractDto
{
    #[Type(VariableHelper::VARIABLE_TYPE_STRING)]
    #[RequiredDtoProperty]
    public string $conversation;

    /** @var array{tool: string, callId: string, results: array} */
    #[Type(VariableHelper::VARIABLE_TYPE_ARRAY)]
    #[RequiredDtoProperty]
    public array $toolResult;

    /** @var list<string>|null The tools of the page answering — the one reached, after a navigation —, by name. */
    #[Type(VariableHelper::VARIABLE_TYPE_ARRAY)]
    public ?array $tools = null;

    /** @var array<string, mixed>|null The frame of that page, as it stands (AgentConversation::$pageOutline). */
    #[Type(VariableHelper::VARIABLE_TYPE_ARRAY)]
    public ?array $outline = null;
}
