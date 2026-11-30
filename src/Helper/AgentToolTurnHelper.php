<?php

namespace Wexample\SymfonyAiConversation\Helper;

/**
 * The calls an agent made together, in one answer of its model: a turn. Each
 * call says so in its body — `turn: { index, calls }`, its place among them
 * and what names each of them at its engine (the line's provider message
 * identifier), in the order the agent wrote them. The page runs them in that
 * order; what came of them goes back to the agent together, once all are
 * answered (AgentToolTurnService). A call saying nothing was made alone.
 */
class AgentToolTurnHelper
{
    final public const string KEY_TURN = 'turn';

    final public const string KEY_INDEX = 'index';

    final public const string KEY_CALLS = 'calls';

    /**
     * A call as its line holds it, placed among the calls made with it.
     *
     * @param array<string, mixed> $call
     * @param list<string> $calls What names each call of the turn, in order.
     *
     * @return array<string, mixed>
     */
    public static function place(array $call, int $index, array $calls): array
    {
        return [self::KEY_TURN => [self::KEY_INDEX => $index, self::KEY_CALLS => array_values($calls)]] + $call;
    }

    /**
     * What names the calls made with this one, in order; null for a call
     * made alone.
     *
     * @param array<string, mixed> $call
     *
     * @return list<string>|null
     */
    public static function callsOf(array $call): ?array
    {
        $calls = $call[self::KEY_TURN][self::KEY_CALLS] ?? null;

        return is_array($calls) && count($calls) > 1 && array_is_list($calls) && $calls === array_filter($calls, is_string(...))
            ? $calls
            : null;
    }
}
