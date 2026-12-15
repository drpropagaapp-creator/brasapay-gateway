<script setup>
import { computed, ref } from 'vue';
import { router } from '@inertiajs/vue3';
import LayoutInfoprodutor from '@/Layouts/LayoutInfoprodutor.vue';
import AppCard from '@/components/integrations/AppCard.vue';
import SpedySidebar from '@/components/integrations/SpedySidebar.vue';
import UtmifySidebar from '@/components/integrations/UtmifySidebar.vue';
import WebhookSidebar from '@/components/integrations/WebhookSidebar.vue';
import CademiSidebar from '@/components/integrations/CademiSidebar.vue';
import UazapiSidebar from '@/components/integrations/UazapiSidebar.vue';
import EvolutionSidebar from '@/components/integrations/EvolutionSidebar.vue';
import McpSidebar from '@/components/integrations/McpSidebar.vue';
import { Search } from 'lucide-vue-next';
import { useI18n } from '@/composables/useI18n';

defineOptions({ layout: LayoutInfoprodutor });
const { t } = useI18n();

const APPS_BASE = [
    {
        id: 'webhook',
        name: 'Webhook',
        description: t('integrations.webhook.description', 'Envie eventos da plataforma para sua URL. Configure quais eventos deseja receber e use Bearer token para autenticação.'),
        image: 'images/integrations/webhook.png',
    },
    {
        id: 'utmify',
        name: 'UTMIFY',
        description: t('integrations.utmify.description', 'Rastreie vendas e envie eventos para a UTMIFY. Requer apenas a chave de API.'),
        image: 'images/integrations/utmify.jpg',
    },
    {
        id: 'spedy',
        name: 'Spedy',
        description: t('integrations.spedy.description', 'Emissão automática de notas fiscais. Envie vendas para a Spedy e emita NF-e/NFS-e.'),
        image: 'images/integrations/spedy.png',
    },
    {
        id: 'cademi',
        name: 'Cademí',
        description: t('integrations.cademi.description', 'Área de membros externa. Após a compra, sincronize o aluno e conceda acesso na Cademí.'),
        image: 'images/integrations/cademi.png',
    },
    {
        id: 'uazapi',
        name: 'Uazapi',
        description: t('integrations.uazapi.description', 'Recupere carrinhos abandonados e PIX pendentes pelo seu WhatsApp via Uazapi.'),
        image: 'images/integrations/uazapi.avif',
    },
    {
        id: 'evolution',
        name: 'Evolution API',
        description: t('integrations.evolution.description', 'Recupere carrinhos abandonados e PIX pendentes pelo WhatsApp via Evolution API.'),
        image: 'images/integrations/Evolution.svg',
    },
    {
        id: 'mcp',
        name: 'MCP',
        description: t('integrations.mcp.description', 'Conecte Claude, ChatGPT ou outro cliente MCP para montar produtos, funis, área de membros e alunos desta conta.'),
        image: 'images/integrations/mcp.svg',
    },
    {
        id: 'telegram',
        name: 'Telegram',
        description: t('integrations.telegram.description', 'Conecte bots, vincule grupos e canais privados e prepare a entrega automática pelo Telegram.'),
        image: 'images/integrations/telegram.svg',
    },
];

const props = defineProps({
    webhooks: { type: Array, default: () => [] },
    webhook_events: { type: Object, default: () => ({}) },
    utmify_integrations: { type: Array, default: () => [] },
    spedy_integrations: { type: Array, default: () => [] },
    cademi_integrations: { type: Array, default: () => [] },
    uazapi: { type: Object, default: null },
    evolution: { type: Object, default: null },
    telegram: { type: Object, default: null },
    mcp: { type: Object, default: null },
    products: { type: Array, default: () => [] },
    visible_integrations: { type: Array, default: () => ['webhook', 'utmify', 'spedy', 'cademi', 'uazapi', 'evolution', 'telegram'] },
});

const APPS = computed(() => {
    const allowed = new Set(props.visible_integrations || []);
    return APPS_BASE.filter((app) => allowed.has(app.id)).map((app) => {
        if (app.id === 'utmify') {
            const hasActive = (props.utmify_integrations || []).some(
                (i) => i.configured && i.is_active
            );
            return {
                ...app,
                status: hasActive ? 'active' : undefined,
            };
        }
        if (app.id === 'spedy') {
            const hasActive = (props.spedy_integrations || []).some(
                (i) => i.configured && i.is_active
            );
            return {
                ...app,
                status: hasActive ? 'active' : undefined,
            };
        }
        if (app.id === 'cademi') {
            const hasActive = (props.cademi_integrations || []).some(
                (i) => i.configured && i.is_active
            );
            return {
                ...app,
                status: hasActive ? 'active' : undefined,
            };
        }
        if (app.id === 'uazapi') {
            return {
                ...app,
                status: props.uazapi?.configured && props.uazapi?.is_active ? 'active' : undefined,
            };
        }
        if (app.id === 'evolution') {
            return {
                ...app,
                status: props.evolution?.configured && props.evolution?.is_active ? 'active' : undefined,
            };
        }
        if (app.id === 'mcp') {
            return {
                ...app,
                status: props.mcp?.connected ? 'active' : undefined,
            };
        }
        if (app.id === 'telegram') {
            return {
                ...app,
                status: props.telegram?.configured && props.telegram?.is_active ? 'active' : undefined,
            };
        }
        return app;
    });
});

/* Grupos por tipo de uso, para o vendedor achar rápido. Apps sem grupo vão para "Outros". */
const GROUPS = [
    { key: 'vendas', title: 'Rastreamento e notas fiscais', ids: ['utmify', 'webhook', 'spedy'] },
    { key: 'mensagens', title: 'WhatsApp e Telegram', ids: ['uazapi', 'evolution', 'telegram'] },
    { key: 'entrega', title: 'Área de membros e IA', ids: ['cademi', 'mcp'] },
];

const search = ref('');
const onlyConnected = ref(false);

const connectedCount = computed(() => APPS.value.filter((a) => a.status === 'active').length);

const groupedApps = computed(() => {
    const q = search.value.trim().toLowerCase();
    const list = APPS.value.filter((a) => {
        if (onlyConnected.value && a.status !== 'active') return false;
        if (!q) return true;
        return a.name.toLowerCase().includes(q) || (a.description || '').toLowerCase().includes(q);
    });
    const used = new Set();
    const groups = GROUPS.map((g) => {
        const apps = list.filter((a) => g.ids.includes(a.id));
        apps.forEach((a) => used.add(a.id));
        return { ...g, apps };
    });
    const rest = list.filter((a) => !used.has(a.id));
    if (rest.length) groups.push({ key: 'outros', title: 'Outros', apps: rest });
    return groups.filter((g) => g.apps.length);
});

const webhookSidebarOpen = ref(false);
const utmifySidebarOpen = ref(false);
const spedySidebarOpen = ref(false);
const cademiSidebarOpen = ref(false);
const uazapiSidebarOpen = ref(false);
const evolutionSidebarOpen = ref(false);
const mcpSidebarOpen = ref(false);

function openWebhookSidebar() {
    webhookSidebarOpen.value = true;
}

function closeWebhookSidebar() {
    webhookSidebarOpen.value = false;
}

function openUtmifySidebar() {
    utmifySidebarOpen.value = true;
}

function closeUtmifySidebar() {
    utmifySidebarOpen.value = false;
}

function openSpedySidebar() {
    spedySidebarOpen.value = true;
}

function closeSpedySidebar() {
    spedySidebarOpen.value = false;
}

function openCademiSidebar() {
    cademiSidebarOpen.value = true;
}

function closeCademiSidebar() {
    cademiSidebarOpen.value = false;
}

function openUazapiSidebar() {
    uazapiSidebarOpen.value = true;
}

function closeUazapiSidebar() {
    uazapiSidebarOpen.value = false;
    router.reload({ only: ['uazapi'] });
}

function openEvolutionSidebar() {
    evolutionSidebarOpen.value = true;
}

function closeEvolutionSidebar() {
    evolutionSidebarOpen.value = false;
    router.reload({ only: ['evolution'] });
}

function openMcpSidebar() {
    mcpSidebarOpen.value = true;
}

function closeMcpSidebar() {
    mcpSidebarOpen.value = false;
}

function onMcpSaved() {
    router.reload({ only: ['mcp'] });
}

function onWebhookSaved() {
    router.reload();
}

function onUtmifySaved() {
    router.reload({ only: ['utmify_integrations', 'products'] });
}

function onSpedySaved() {
    router.reload({ only: ['spedy_integrations', 'products'] });
}

function onCademiSaved() {
    router.reload({ only: ['cademi_integrations', 'products'] });
}

function onAppClick(app) {
    if (app.id === 'webhook') {
        openWebhookSidebar();
    } else if (app.id === 'utmify') {
        openUtmifySidebar();
    } else if (app.id === 'spedy') {
        openSpedySidebar();
    } else if (app.id === 'cademi') {
        openCademiSidebar();
    } else if (app.id === 'uazapi') {
        openUazapiSidebar();
    } else if (app.id === 'evolution') {
        openEvolutionSidebar();
    } else if (app.id === 'mcp') {
        router.visit('/integracoes/mcp');
    } else if (app.id === 'telegram') {
        router.visit('/integracoes/telegram');
    }
}
</script>

<template>
    <div class="space-y-4 sm:space-y-6">
        <div class="flex items-center justify-between gap-3 rounded-2xl border border-zinc-200 bg-white p-4 shadow-sm sm:p-6 dark:border-zinc-700 dark:bg-zinc-900/60">
            <div class="min-w-0">
                <h1 class="text-lg font-semibold text-zinc-900 sm:text-xl dark:text-white">Integrações</h1>
                <p class="mt-1 hidden text-sm text-zinc-600 sm:block dark:text-zinc-400">
                    {{ t('integrations.subtitle', 'Conecte sua plataforma com sistemas externos via webhooks e outras integrações.') }}
                </p>
            </div>
            <span v-if="APPS.length" class="shrink-0 rounded-full bg-emerald-100 px-3 py-1 text-xs font-semibold text-emerald-800 dark:bg-emerald-900/40 dark:text-emerald-300" data-testid="integrations-connected">
                {{ connectedCount }} de {{ APPS.length }} conectados
            </span>
        </div>

        <div v-if="APPS.length" class="flex flex-col gap-2 sm:flex-row sm:items-center">
            <div class="relative flex-1">
                <Search class="pointer-events-none absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-zinc-400" aria-hidden="true" />
                <input
                    v-model="search"
                    type="search"
                    placeholder="Buscar integração"
                    class="w-full rounded-xl border border-zinc-200 bg-white py-2 pl-9 pr-3 text-sm text-zinc-900 placeholder:text-zinc-400 focus:border-[var(--color-primary)] focus:outline-none dark:border-zinc-700 dark:bg-zinc-900 dark:text-white"
                />
            </div>
            <div class="flex gap-1 rounded-xl border border-zinc-200 bg-white p-1 dark:border-zinc-700 dark:bg-zinc-900">
                <button
                    v-for="opt in [{ v: false, l: 'Todas' }, { v: true, l: 'Conectadas' }]"
                    :key="opt.l"
                    type="button"
                    class="pn-keep-shape flex-1 rounded-lg px-3 py-1.5 text-xs font-semibold transition-colors sm:flex-none"
                    :class="onlyConnected === opt.v ? 'bg-[var(--color-primary)] text-white' : 'text-zinc-600 hover:bg-zinc-100 dark:text-zinc-300 dark:hover:bg-zinc-800'"
                    @click="onlyConnected = opt.v"
                >
                    {{ opt.l }}
                </button>
            </div>
        </div>

        <section v-for="g in groupedApps" :key="g.key" class="space-y-2 sm:space-y-3">
            <h2 class="px-1 text-xs font-semibold uppercase tracking-wide text-zinc-500 dark:text-zinc-400">{{ g.title }}</h2>
            <div class="grid gap-2 sm:grid-cols-2 sm:gap-3 xl:grid-cols-3">
                <AppCard
                    v-for="app in g.apps"
                    :key="app.id"
                    :app="app"
                    @click="onAppClick(app)"
                />
            </div>
        </section>

        <p v-if="APPS.length && !groupedApps.length" class="rounded-2xl border border-dashed border-zinc-300 px-4 py-8 text-center text-sm text-zinc-500 dark:border-zinc-600 dark:text-zinc-400">
            {{ onlyConnected && !search ? 'Nenhuma integração conectada ainda.' : 'Nenhuma integração encontrada com essa busca.' }}
        </p>
        <p v-if="!APPS.length" class="rounded-2xl border border-dashed border-zinc-300 bg-zinc-50 px-4 py-8 text-center text-sm text-zinc-500 dark:border-zinc-600 dark:bg-zinc-800/50 dark:text-zinc-400">
            Nenhuma integração está disponível para esta conta no momento.
        </p>

        <WebhookSidebar
            :open="webhookSidebarOpen"
            :webhooks="webhooks"
            :webhook-events="webhook_events"
            :products="products"
            @close="closeWebhookSidebar"
            @saved="onWebhookSaved"
        />
        <UtmifySidebar
            :open="utmifySidebarOpen"
            :utmify_integrations="utmify_integrations"
            :products="products"
            @close="closeUtmifySidebar"
            @saved="onUtmifySaved"
        />
        <SpedySidebar
            :open="spedySidebarOpen"
            :spedy_integrations="spedy_integrations"
            :products="products"
            @close="closeSpedySidebar"
            @saved="onSpedySaved"
        />
        <CademiSidebar
            :open="cademiSidebarOpen"
            :cademi_integrations="cademi_integrations"
            :products="products"
            @close="closeCademiSidebar"
            @saved="onCademiSaved"
        />
        <UazapiSidebar
            :open="uazapiSidebarOpen"
            :products="products"
            @close="closeUazapiSidebar"
        />
        <EvolutionSidebar
            :open="evolutionSidebarOpen"
            :products="products"
            @close="closeEvolutionSidebar"
        />
        <McpSidebar
            :open="mcpSidebarOpen"
            :mcp="mcp"
            @close="closeMcpSidebar"
            @saved="onMcpSaved"
        />
    </div>
</template>
