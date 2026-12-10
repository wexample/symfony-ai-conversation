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
