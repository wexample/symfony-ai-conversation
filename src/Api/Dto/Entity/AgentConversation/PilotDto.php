<?php

namespace Wexample\SymfonyAiConversation\Api\Dto\Entity\AgentConversation;

use Symfony\Component\Validator\Constraints\Length;
use Symfony\Component\Validator\Constraints\Type;
use Wexample\SymfonyApi\Api\Attribute\RequiredDtoProperty;
use Wexample\SymfonyApi\Api\Dto\AbstractDto;
use Wexample\SymfonyHelpers\Helper\VariableHelper;

/** The conversation, the browser tab the person writes to its agent from, and the names of the tools of its page. */
class PilotDto extends AbstractDto
{
    #[Type(VariableHelper::VARIABLE_TYPE_STRING)]
    #[RequiredDtoProperty]
    public string $conversation;

    #[Type(VariableHelper::VARIABLE_TYPE_STRING)]
    #[Length(min: 1, max: 64)]
    #[RequiredDtoProperty]
    public string $tab;

    /** @var list<string>|null The tools of the page written from, by name: what each is, the server declares. */
    #[Type(VariableHelper::VARIABLE_TYPE_ARRAY)]
    public ?array $tools = null;
}
