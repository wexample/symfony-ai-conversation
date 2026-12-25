<?php

namespace Wexample\SymfonyAiConversation\Service;

use Wexample\SymfonyHelpers\Attribute\WorkerSafe;
use Wexample\SymfonyLoader\Service\AgentPageReadingService;
use Wexample\SymfonyLoader\Service\AgentToolNoticeService;

/**
 * What a page answered to a call, made whole before an agent reads it: a
 * page sends what it alone knows — data, and the names of what the server
 * describes. The server joins the rest from its own files: what the kinds a
 * reading names are (AgentPageReadingService), what the arguments an action
 * lacked are (`expects`), and how to use what the tool answered (`usage`: the
 * notices the tool declares that this answer calls for,
 * AgentToolNoticeService).
 */
#[WorkerSafe('Holds services only.')]
final readonly class AgentPageAnswerService
{
    /** The view of the contract of the component a call acted on, as the page names it: read, then dropped. */
    public const string KEY_CONTRACT = 'contract';

    /** How to use what was answered: said to the agent beside it. */
    public const string KEY_USAGE = 'usage';

    /** What a page's answer is made of: the tool, the call it answers, what came of it, the contract it names. */
    private const array PAGE_KEYS = ['tool', 'callId', 'results', self::KEY_CONTRACT];

    public function __construct(
        private AgentPageReadingService $pageReading,
        private AgentToolNoticeService $notices,
        private AgentToolTurnService $toolTurns,
    ) {
    }

    /**
     * @param array<string, mixed> $answer A tool line's body as a page sent it: `tool`, `callId`, `results`, `contract`.
     *
     * @return array<string, mixed>
     */
    public function complete(array $answer): array
    {
        // A page says these and nothing more: whatever else it sends — how
        // to use the answer, the arguments of the call, what names it at its
        // provider — would stand in place of what the server says of them.
        $answer = array_intersect_key($answer, array_flip(self::PAGE_KEYS));
        $answer['results'] = array_map($this->pageReading->complete(...), is_array($answer['results'] ?? null) ? $answer['results'] : []);

        // The action a call ran is the one its own line names: never taken
        // from the page answering it.
        $call = $this->toolTurns->callOf((string) $answer['callId']);
        $answer['results'] = $this->notices->withExpectedArguments(
            $answer['results'],
            $answer[self::KEY_CONTRACT] ?? null,
            $call['arguments']['action'] ?? null,
        );
        $usage = $this->notices->forAnswer(
            (string) $answer['tool'],
            $answer['results'],
            $answer[self::KEY_CONTRACT] ?? null,
            $call['arguments']['action'] ?? null,
        );

        unset($answer[self::KEY_CONTRACT]);

        return $answer + ($usage ? [self::KEY_USAGE => $usage] : []);
    }
}
