<?php

namespace Wexample\SymfonyAiConversation\Entity;

use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Wexample\Pseudocode\Attribute\PseudocodeExport;
use Wexample\SymfonyAiConversation\Repository\AgentConversationRepository;
use Wexample\SymfonyConversation\Entity\Conversation;

/**
 * A conversation an engine holds with an agent: which agent, the model it was
 * pinned to, how many turns it ran. What ties it to its engine — a transcript
 * on disk, a session on a remote server — is the engine's subclass's, each in
 * a table of its own. The agent takes part as a participant of its own
 * (AgentConversationParticipant), beside the people talking to it.
 */
#[PseudocodeExport(inherited: true)]
#[ORM\Entity(repositoryClass: AgentConversationRepository::class)]
#[ORM\Table(name: 'agent_conversation')]
abstract class AgentConversation extends Conversation
{
    /**
     * Null for an agent a package ships: that one is code, it has no record,
     * and `agentName` is all there is to remember it by.
     */
    #[ORM\ManyToOne(targetEntity: ConversationAgent::class)]
    protected ?ConversationAgent $agent = null;

    /** Qualified name the operator recognises: `app:main`, `syrtis:<scenario>`. */
    #[ORM\Column(type: Types::STRING, length: 255)]
    protected string $agentName = '';

    /** The model the conversation was pinned to, null while the agent's own decides. */
    #[ORM\ManyToOne(targetEntity: ConversationModel::class)]
    protected ?ConversationModel $model = null;

    #[ORM\Column(type: Types::INTEGER)]
    protected int $turnCount = 0;

    /**
     * The browser tab the agent acts in: the one the person last wrote from,
     * as their message says. Its lines are that tab's — its answer sounds
     * there, its calls are run there alone —, the other tabs open on the
     * conversation show them and run nothing (AgentMessageTabListener).
     */
    #[ORM\Column(type: Types::STRING, length: 64, nullable: true)]
    protected ?string $pilotTab = null;

    /**
     * The tools of the page the agent acts in, by name, as that page lists
     * them (AgentToolsService.list()): sent with each message and each
     * answer, the last kept, for the agent to be given them with the server's
     * (AgentToolCatalogService) — which says what each is: names only are
     * kept of what a page sends, each checked as it comes in.
     *
     * @var list<string>|null
     */
    #[ORM\Column(type: Types::JSON, nullable: true)]
    protected ?array $pageTools = null;

    /** @return list<string> */
    public function getPageTools(): array
    {
        return $this->pageTools ?? [];
    }

    /** @param list<string> $pageTools */
    public function setPageTools(array $pageTools): static
    {
        $this->pageTools = array_values($pageTools);

        return $this;
    }

    /**
     * The frame of the page the agent acts in, as that page last drew it
     * (AgentToolsService.pageOutline()): its title, its regions and
     * components, its links. Sent with each message and each answer, the last
     * kept: what drives the agent shows it the page as it stands, never one
     * it read before. Data of the page — ids, labels, names of actions —,
     * no text written for a model.
     *
     * @var array<string, mixed>|null
     */
    #[ORM\Column(type: Types::JSON, nullable: true)]
    protected ?array $pageOutline = null;

    /** The frames a page may send, by the length of their JSON: a longer one is not kept. */
    public const int PAGE_OUTLINE_MAX_LENGTH = 100000;

    /** @return array<string, mixed>|null */
    public function getPageOutline(): ?array
    {
        return $this->pageOutline;
    }

    /** @param array<string, mixed>|null $pageOutline None, or one too long to keep: no frame. */
    public function setPageOutline(?array $pageOutline): static
    {
        $this->pageOutline = null !== $pageOutline && strlen((string) json_encode($pageOutline)) <= self::PAGE_OUTLINE_MAX_LENGTH
            ? $pageOutline
            : null;

        return $this;
    }

    /**
     * The page the agent acted in was left by one of its calls — a link
     * followed, a form sent —, as that page said on going (`at`, a
     * timestamp): the answers it held for the page reached to send
     * (`answers`, each a tool line's body), and who answers them (`author`,
     * a participant's id). Null once the page reached answered them all —
     * or, none answering in time, once the server did
     * (AgentPageDepartureService).
     *
     * @var array{at: int, author: string|null, answers: list<array<string, mixed>>}|null
     */
    #[ORM\Column(type: Types::JSON, nullable: true)]
    protected ?array $pageDeparture = null;

    /** @return array{at: int, author: string|null, answers: list<array<string, mixed>>}|null */
    public function getPageDeparture(): ?array
    {
        return $this->pageDeparture;
    }

    /** @param array{at: int, author: string|null, answers: list<array<string, mixed>>}|null $pageDeparture */
    public function setPageDeparture(?array $pageDeparture): static
    {
        $this->pageDeparture = $pageDeparture;

        return $this;
    }

    public function getPilotTab(): ?string
    {
        return $this->pilotTab;
    }

    public function setPilotTab(?string $pilotTab): static
    {
        $this->pilotTab = $pilotTab;

        return $this;
    }

    public function getAgent(): ?ConversationAgent
    {
        return $this->agent;
    }

    public function setAgent(?ConversationAgent $agent): static
    {
        $this->agent = $agent;

        return $this;
    }

    public function getAgentName(): string
    {
        return $this->agentName;
    }

    public function setAgentName(string $agentName): static
    {
        $this->agentName = $agentName;

        return $this;
    }

    public function getModel(): ?ConversationModel
    {
        return $this->model;
    }

    public function setModel(?ConversationModel $model): static
    {
        $this->model = $model;

        return $this;
    }

    public function getTurnCount(): int
    {
        return $this->turnCount;
    }

    public function setTurnCount(int $turnCount): static
    {
        $this->turnCount = $turnCount;

        return $this;
    }

    /** The agent as it takes part, null before it was given a part. */
    public function getAgentParticipant(): ?AgentConversationParticipant
    {
        foreach ($this->getParticipants() as $participant) {
            if ($participant instanceof AgentConversationParticipant) {
                return $participant;
            }
        }

        return null;
    }
}
