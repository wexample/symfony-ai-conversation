<?php

namespace Wexample\SymfonyAiConversation\Helper;

/**
 * The answers a page held on being left by a call (a tool line's body each:
 * `tool`, `callId`, `results`), when the page reached sent none of them: what
 * the server answers in its place.
 */
class AgentPageDepartureHelper
{
    /**
     * What a result says when the page reached did not answer: the action
     * ran, the page was left, and nothing was heard since. A code, as a
     * tool's errors are: what it means to an agent, its scenario says.
     */
    final public const string KEY_UNANSWERED = 'page_left_unanswered';

    /**
     * An answer the page reached never sent, said so: each result that is
     * not an error — an action that ran — marked as unanswered.
     *
     * @param array<string, mixed> $answer
     *
     * @return array<string, mixed>
     */
    public static function unanswered(array $answer): array
    {
        $answer['results'] = array_map(
            static fn (mixed $result): mixed => is_array($result) && ! array_is_list($result) && ! isset($result['error'])
                ? $result + [self::KEY_UNANSWERED => true]
                : $result,
            is_array($answer['results'] ?? null) ? $answer['results'] : [],
        );

        return $answer;
    }

    /**
     * The answers still held once a call was answered.
     *
     * @param list<array<string, mixed>> $answers
     *
     * @return list<array<string, mixed>>
     */
    public static function without(array $answers, string $callId): array
    {
        return array_values(array_filter(
            $answers,
            static fn (array $answer): bool => ($answer['callId'] ?? null) !== $callId,
        ));
    }
}
