# Conversations with agents

`symfony-ai-conversation` is what a conversation of `wexample/symfony-conversation` has when an agent takes part in it: an `AgentConversation` — which agent, the model it was pinned to, how far it got —, the agent as a participant of its own (`AgentConversationParticipant`), the `ConversationAgent`s and `ConversationModel`s, Claude's transcripts, the tools an agent calls (`wexample/symfony-ai`). The conversation, its people, its lines and who may read them are symfony-conversation's.

An engine adds its own kind under `AgentConversation`: `ClaudeConversation` here, `SyrtisConversation` in `syrtis/symfony-client` — `claude`, `syrtis` in the conversation's `kind`.

| | |
|---|---|
| Tables | `agent_conversation`, `conversation_agent_participant`, `claude_conversation`; `ai_conversation_agent`, `ai_conversation_model` |
| Api | `/_api/agent-conversation/tool-result` (`api_agent_conversation_tool_result`): what the page answers to a tool call, once per call — completed by the server before the agent reads it (`AgentPageAnswerService`): the kinds a reading names, and how to use the answer (`usage`, the notices the tool declares that this answer calls for) |
| Api | `/_api/agent-conversation/page-left` (`api_agent_conversation_page_left`): what a page says as a call leaves it — the answers it holds for the page reached to send. None sent within `AgentPageDepartureService::ANSWER_DELAY` of the last page served to that person (a page holding no chat; a slow form's request and its redirect restart the count, `AgentPageDepartureListener`), the server answers them itself, each marked `page_left_unanswered`, and leaves the agent no page tool nor frame (a periodic task of the scheduler) |
| Browser entities | `AgentConversation`, `ClaudeConversation`, `ConversationAgent`, `ConversationModel` (`assets/Entity/`) |

## Who speaks

A line of an engine says who said it — `speaker`: `agent`, `user`, none — and is written by its author (`AgentConversationService::authorFor`): the agent's participant, the person holding the conversation (the first who joined), nobody for the conversation's own line. `MessageHydrator` and `ClaudeTranscriptReader` carry `speaker` both ways.

An agent may be a user too (`ConversationAgent::getUser()`), so that it stands wherever one does — an author, an addressee —: the application gives it an account nobody signs in to (*Automated accounts*, symfony-user), removed with it.

## What runs on it

- The chat, `vue/collection/chat/message-chat`, on the design system's `abstract-agent-chat`: the agent's tool calls run in the page and are answered through `ToolResultController`; the server's tools are answered by `AgentBackToolListener`, as the person holding the conversation.
- Whoever answers a line listens to symfony-conversation's `MessageCreatedEvent`: the Syrtis client sends the person's line on and writes the agent's answer back.
