<?php

namespace Wexample\SymfonyAiConversation\Api\Dto\Entity\AgentConversation;

use Symfony\Component\Validator\Constraints\Length;
use Symfony\Component\Validator\Constraints\Type;
use Wexample\SymfonyApi\Api\Attribute\RequiredDtoProperty;
use Wexample\SymfonyApi\Api\Dto\AbstractDto;
use Wexample\SymfonyHelpers\Helper\VariableHelper;

/** The conversation and the names of the tools of the page the person writes to its agent from; the tab, once said here, is their message's now (AgentMessageTabListener). */
class PilotDto extends AbstractDto
{
    #[Type(VariableHelper::VARIABLE_TYPE_STRING)]
    #[RequiredDtoProperty]
    public string $conversation;

    /** The browser tab written from: said by the message now, read here from a page of before. */
    #[Type(VariableHelper::VARIABLE_TYPE_STRING)]
    #[Length(min: 1, max: 64)]
    public ?string $tab = null;

    /** @var list<string>|null The tools of the page written from, by name: what each is, the server declares. */
    #[Type(VariableHelper::VARIABLE_TYPE_ARRAY)]
    public ?array $tools = null;

    /** @var array<string, mixed>|null The frame of that page, as it stands (AgentConversation::$pageOutline). */
    #[Type(VariableHelper::VARIABLE_TYPE_ARRAY)]
    public ?array $outline = null;
}
