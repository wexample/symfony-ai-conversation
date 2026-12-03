<script>
import AbstractAgentChat from '@wexample/symfony-design-system/components/collection/chat/abstract-agent-chat/abstract-agent-chat.vue';
import AbstractEntityChat from '@wexample/symfony-design-system/components/collection/chat/abstract-entity-chat/abstract-entity-chat.vue';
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

// How many of the words written here are remembered, to know them as they
// come back on the live topic.
const SENT_KEPT = 20;

// A conversation with an agent: the same conversation as any other — its
// lines by their authors, faces and names, read marks, the people named, its
// sound (ConversationChatMixin) —, and besides, the calls the agent makes to
// the page's tools, run here and answered (abstract-agent-chat). Its sound
// is the tab's the reader wrote from last (`piloting`): the agent answers
// that tab, the other tabs open on the conversation show the answer
// silently. A tab knows it wrote last until the reader's words arrive that
// it did not send — written in another tab.
export default {
  extends: AbstractAgentChat,

  mixins: [ConversationChatMixin],

  template: '#vue-template-wexample-symfony-ai-conversation-bundle-vue-collection-chat-message-chat',

  data() {
    return {
      // The reader wrote last from this tab: the agent's answer sounds here.
      piloting: false,
      // The words sent from here, until they come back on the live topic;
      // then the messages they came back as — a message may be published
      // twice.
      sentBodies: [],
      sentIds: new Set()
    };
  },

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
      this.piloting = true;
      this.sentBodies = [...this.sentBodies, String(content ?? '').trim()].slice(-SENT_KEPT);
      this.takeUserEvents();
      await this.takePilot();

      await ConversationChatMixin.methods.postMessage.call(this, content, files, options);
    },

    // The tab the reader writes from becomes the one the agent acts in: its
    // calls are run here, only shown in the other tabs open on the
    // conversation. Said before what they write, so the answer is this tab's
    // — with the tools of this page, the agent given them.
    async takePilot() {
      const agentTools = this.app.services.agentTools;
      const tab = agentTools?.tab?.id;

      if (!this.conversationId || !tab) {
        return;
      }

      await this.app.getServiceOrFail(ApiService).getClient().post({
        path: 'agent-conversation/pilot',
        options: { json: { conversation: this.conversationId, tab, tools: agentTools.list() } }
      });
    },

    // The reader's words arriving: those sent from here known again; others
    // were written in another tab, which the agent answers from now on.
    onLiveEntity(entity, payload) {
      if (this.isOwnMessage(entity) && !this.sentIds.has(entity.id)) {
        const index = this.sentBodies.indexOf(String(entity.body ?? '').trim());

        if (index >= 0) {
          this.sentBodies.splice(index, 1);
          this.sentIds.add(entity.id);
        } else {
          this.piloting = false;
        }
      }

      AbstractAgentChat.methods.onLiveEntity.call(this, entity, payload);
    },

    // The agent's answer sounds in the tab it answers alone.
    playMessageSound(entity) {
      if (this.piloting) {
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

    async postToolResult(call, callId, results) {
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
              results
            },
            // The tools of the page answering — the one reached, after a
            // navigation —: the agent is given them next.
            tools: this.app.services.agentTools?.list() ?? null
          }
        }
      });
    }
  }
};
</script>
