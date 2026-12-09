<?php

namespace Wexample\SymfonyAiConversation\Tests\Unit\Helper;

use PHPUnit\Framework\TestCase;
use Wexample\SymfonyAiConversation\Helper\AgentPageDepartureHelper;

class AgentPageDepartureHelperTest extends TestCase
{
    public function testAnActionThatRanIsMarkedUnanswered(): void
    {
        $answer = AgentPageDepartureHelper::unanswered([
            'tool' => 'act',
            'callId' => 'a',
            'results' => [['opened' => true], ['error' => 'not_run_page_left'], 'said', ['one', 'two']],
        ]);

        $this->assertSame(['opened' => true, 'page_left_unanswered' => true], $answer['results'][0]);
        // An error, a plain value, a list: as the page held them.
        $this->assertSame(['error' => 'not_run_page_left'], $answer['results'][1]);
        $this->assertSame('said', $answer['results'][2]);
        $this->assertSame(['one', 'two'], $answer['results'][3]);
        $this->assertSame('act', $answer['tool']);
    }

    public function testACallAnsweredIsNoLongerHeld(): void
    {
        $answers = [['callId' => 'a', 'tool' => 'act'], ['callId' => 'b', 'tool' => 'act']];

        $this->assertSame([['callId' => 'b', 'tool' => 'act']], AgentPageDepartureHelper::without($answers, 'a'));
        $this->assertSame([], AgentPageDepartureHelper::without([['callId' => 'a']], 'a'));
    }
}
