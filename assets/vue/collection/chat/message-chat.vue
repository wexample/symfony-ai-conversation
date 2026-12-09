<script>
import AbstractAgentChat from '@wexample/symfony-design-system/components/collection/chat/abstract-agent-chat/abstract-agent-chat.vue';
import AbstractEntityChat from '@wexample/symfony-design-system/components/collection/chat/abstract-entity-chat/abstract-entity-chat.vue';
import BrowserTab from '@wexample/symfony-loader/js/Class/BrowserTab';
import FaviconBadge from '@wexample/symfony-design-system/js/Class/FaviconBadge';
import ApiService from '@wexample/symfony-loader/js/Services/ApiService';
import ConversationChatMixin from '@wexample/symfony-conversation/js/Vue/ConversationChatMixin';

const ICON_BY_TYPE = {
  error: 'ph:bold/warning-circle',
  system: 'ph:bold/gear',
  tool: 'ph:bold/wrench'
};

// A tool turn is one of two things, both json in its body: what the agent
// called — `name`, `arguments` —, or what the page answered — `tool`,
// `callId`, `results`. Only the first is the page's to run.
const TYPE_TOOL = 'tool';

// A conversation with an agent: the same conversation as any other — its
// lines by their authors, faces and names, read marks, the people named, its
// sound (ConversationChatMixin) —, and besides, the calls the agent makes to
// the page's tools, run here and answered (abstract-agent-chat). Its lines
// are the tab's the person last wrote from (`tab`, BrowserTab): the agent's
// answer sounds there alone — a red dot on the tab's icon while it is not
// looked at (FaviconBadge) —, the other tabs open on the conversation show it
// silently.
export default {
  extends: AbstractAgentChat,

  mixins: [ConversationChatMixin],

  template: '#vue-template-wexample-symfony-ai-conversation-bundle-vue-collection-chat-message-chat',

  methods: {
    // The user stopped the agent (abstract-agent-chat ended the wait): what
    // drives it cuts its turn short — the page already runs none of its calls.
    async onAgentStopped() {
      if (!this.conversationId) {
        return;
      }

      await this.app.getServiceOrFail(ApiService).getClient().post({
        path: 'agent-conversation/stop',
        options: { json: { conversation: this.conversationId } }
      });
    },

    // The reader's words, and only them: the wait for an answer ends on what
    // the agent says, not on a call's answer sent from here.
    isOwnMessage(entity) {
      return ConversationChatMixin.methods.isOwnMessage.call(this, entity) && entity.type === 'text';
    },

    // What the reader did in the page goes to the agent with the call answers
    // (postToolResult), not with what they write: taken here, it is not sent
    // twice.
    async postMessage(content, files = [], options = {}) {
      this.takeUserEvents();
      await this.takePilot();

      await ConversationChatMixin.methods.postMessage.call(this, content, files, options);
    },

    // The tools of this page and its frame as it stands, said before what the
    // reader writes: the agent is given them. The tab it acts in is their
    // message's (`tab`).
    async takePilot() {
      const agentTools = this.app.services.agentTools;

      if (!this.conversationId || !agentTools) {
        return;
      }

      await this.app.getServiceOrFail(ApiService).getClient().post({
        path: 'agent-conversation/pilot',
        options: { json: { conversation: this.conversationId, tools: agentTools.list(), outline: agentTools.pageOutline() } }
      });
    },

    // The agent's answer sounds in the tab it answers alone, a dot on its
    // icon if it is not looked at: a line naming another tab is shown here
    // silently.
    playMessageSound(entity) {
      if (!entity?.tab || entity.tab === BrowserTab.current().id) {
        FaviconBadge.show();
        AbstractEntityChat.methods.playMessageSound.call(this, entity);
      }
    },

    // A line nobody wrote — an error, a call — by what it is.
    getMessageIcon(entity) {
      return ICON_BY_TYPE[entity.type] ?? 'ph:bold/user';
    },

    readToolBody(entity) {
      if (entity.type !== TYPE_TOOL) {
        return null;
      }

      try {
        return JSON.parse(entity.body ?? '');
      } catch (error) {
        return null;
      }
    },

    // The call the agent made, null for any other line.
    readToolCall(entity) {
      const body = this.readToolBody(entity);

      return typeof body?.name === 'string' && !body.callId ? body : null;
    },

    isToolResult(entity) {
      return Boolean(this.readToolBody(entity)?.callId);
    },

    // The call's own turn names it: the engine answers a call by the id of
    // the turn that carried it.
    getToolCallId(entity) {
      return entity.id ?? null;
    },

    // The page goes: the answers it holds, kept by the server for the page
    // reached to send — and given by it, marked unanswered, if none does in
    // time (AgentPageDepartureService).
    async postPageLeft(held) {
      await this.app.getServiceOrFail(ApiService).getClient().post({
        path: 'agent-conversation/page-left',
        options: {
          json: {
            conversation: this.conversationId,
            toolResults: held.map(({ call, callId, results, contract }) => ({
              tool: this.app.services.agentTools?.toolName(call.name) ?? call.name,
              callId,
              results,
              ...(contract ? { contract } : {})
            }))
          }
        }
      });
    },

    async postToolResult(call, callId, results, userEvents, contract) {
      await this.app.getServiceOrFail(ApiService).getClient().post({
        path: 'agent-conversation/tool-result',
        options: {
          json: {
            conversation: this.conversationId,
            toolResult: {
              // The tool run by its own name: what reads the conversation
              // back — a scenario folding old results — knows it.
              tool: this.app.services.agentTools?.toolName(call.name) ?? call.name,
              callId,
              results,
              // The contract of the component acted on: the server reads
              // there how to use what the action answered.
              ...(contract ? { contract } : {})
            },
            // The tools of the page answering — the one reached, after a
            // navigation —: the agent is given them next.
            tools: this.app.services.agentTools?.list() ?? null,
            // And its frame as it stands once the call ran: what the agent
            // is shown next, never a page it read before.
            outline: this.app.services.agentTools?.pageOutline() ?? null
          }
        }
      });
    }
  }
};
</script>
