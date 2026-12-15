<script setup>
import { computed, ref } from 'vue';
import { router } from '@inertiajs/vue3';
import LayoutInfoprodutor from '@/Layouts/LayoutInfoprodutor.vue';
import VendasTabs from '@/components/vendas/VendasTabs.vue';
import { Repeat, Users, TrendingUp, CalendarClock, AlertTriangle, TrendingDown, ShieldAlert, BarChart3 } from 'lucide-vue-next';
import { useI18n } from '@/composables/useI18n';
import { htmlToText } from '@/lib/sanitizeHtml';

defineOptions({ layout: LayoutInfoprodutor });
const { t } = useI18n();

const props = defineProps({
    stats: { type: Object, default: () => ({ ativas: 0, clientes: 0, mrr: 0 }) },
    assinaturas: { type: [Array, Object], default: () => [] },
    status_filter: { type: String, default: 'active' },
    metrics: { type: Object, default: null },
    email_filter: { type: String, default: '' },
});

const emailDraft = ref(props.email_filter || '');

const assinaturasList = computed(() => props.assinaturas?.data ?? (Array.isArray(props.assinaturas) ? props.assinaturas : []));

const statusTabs = computed(() => [
    { value: 'active', label: t('subscriptions.status.active', 'Ativas') },
    { value: 'past_due', label: t('subscriptions.status.past_due', 'Em atraso') },
    { value: 'cancelled', label: t('subscriptions.status.cancelled', 'Canceladas') },
    { value: 'all', label: t('subscriptions.filter_all', 'Todas') },
]);

function listQuery(extra = {}) {
    const email = emailDraft.value.trim();
    return {
        status: props.status_filter,
        ...(email ? { email } : {}),
        ...extra,
    };
}

function filterStatus(status) {
    router.get('/vendas/assinaturas', listQuery({ status }), { preserveState: true, replace: true });
}

function searchByEmail() {
    router.get('/vendas/assinaturas', listQuery(), { preserveState: true, replace: true });
}

/* Números do topo num só bloco. "Ativas" e "Em atraso" filtram a lista. */
const kpis = computed(() => {
    const m = props.metrics;
    const list = [
        { key: 'active', label: t('subscriptions.active', 'Assinaturas ativas'), value: props.stats.ativas, icon: Repeat, tone: 'text-[var(--color-primary)]', filter: 'active' },
        { key: 'mrr', label: 'Receita por mês (MRR)', value: formatBRL(props.stats.mrr), icon: TrendingUp, tone: 'text-emerald-600 dark:text-emerald-400' },
        { key: 'clientes', label: t('sales.customer', 'Clientes'), value: props.stats.clientes, icon: Users, tone: 'text-sky-600 dark:text-sky-400' },
    ];
    if (m) {
        list.push(
            { key: 'past_due', label: 'Em atraso', value: m.past_due, icon: AlertTriangle, tone: 'text-amber-500', filter: 'past_due' },
            { key: 'arr', label: 'Receita por ano (ARR)', value: formatBRL(m.arr), icon: BarChart3, tone: 'text-emerald-600 dark:text-emerald-400' },
            { key: 'risk', label: 'MRR em risco', value: formatBRL(m.mrr_at_risk), hint: `${m.cancel_requested} pediram cancelamento`, icon: ShieldAlert, tone: 'text-red-500' },
            { key: 'churn', label: 'Cancelamentos 30 dias', value: m.churn_30d === null ? '—' : `${(m.churn_30d * 100).toFixed(1).replace('.', ',')}%`, icon: TrendingDown, tone: 'text-red-500' },
            { key: 'renew', label: 'Renovam em 7 dias', value: m.renewals_7d, icon: CalendarClock, tone: 'text-violet-500' },
        );
    }
    return list;
});

function openSubscription(id) {
    router.visit(`/vendas/assinaturas/${id}`);
}

function formatBRL(value) {
    return new Intl.NumberFormat('pt-BR', { style: 'currency', currency: 'BRL' }).format(value ?? 0);
}

function formatDate(value) {
    if (!value) return '—';
    const text = String(value);
    if (/^\d{4}-\d{2}-\d{2}$/.test(text)) {
        const [year, month, day] = text.split('-');
        return `${day}/${month}/${year}`;
    }
    const date = new Date(text);
    if (Number.isNaN(date.getTime())) return text;
    return date.toLocaleDateString('pt-BR');
}

function statusBadgeClass(status) {
    const map = {
        active: 'bg-emerald-100 text-emerald-800 dark:bg-emerald-900/30 dark:text-emerald-300',
        past_due: 'bg-amber-100 text-amber-800 dark:bg-amber-900/30 dark:text-amber-300',
        cancelled: 'bg-zinc-100 text-zinc-700 dark:bg-zinc-700/50 dark:text-zinc-300',
    };
    return map[status] ?? 'bg-zinc-100 text-zinc-700 dark:bg-zinc-700/50 dark:text-zinc-300';
}

function statusBadgeLabel(status) {
    const map = {
        active: t('subscriptions.status.active', 'Ativa'),
        past_due: t('subscriptions.status.past_due', 'Em atraso'),
        cancelled: t('subscriptions.status.cancelled', 'Cancelada'),
    };
    return map[status] ?? status ?? '–';
}
</script>

<template>
    <div class="space-y-6">
        <div class="rounded-2xl border border-zinc-200 bg-white p-4 shadow-sm sm:p-6 dark:border-zinc-700 dark:bg-zinc-900/60">
            <h1 class="text-lg font-semibold text-zinc-900 sm:text-xl dark:text-white">{{ t('sales.tab_subscriptions', 'Assinaturas') }}</h1>
            <p class="mt-1 hidden text-sm text-zinc-600 sm:block dark:text-zinc-400">Quem paga todo mês, quanto isso rende e quem está para cancelar ou atrasar.</p>
        </div>

        <VendasTabs />

        <!-- Números -->
        <div class="grid grid-cols-2 gap-2 sm:gap-3 lg:grid-cols-4">
            <component
                :is="k.filter ? 'button' : 'div'"
                v-for="k in kpis"
                :key="k.key"
                :type="k.filter ? 'button' : undefined"
                class="pn-keep-shape flex flex-col gap-1 rounded-2xl border bg-white p-3 text-left shadow-sm sm:p-4 dark:bg-zinc-900/70"
                :class="[
                    k.filter && status_filter === k.filter ? 'border-[var(--color-primary)] ring-1 ring-[var(--color-primary)]/30' : 'border-zinc-200 dark:border-zinc-700',
                    k.filter ? 'transition-colors hover:bg-zinc-50 dark:hover:bg-zinc-800/50' : '',
                ]"
                :data-testid="`sub-kpi-${k.key}`"
                @click="k.filter && filterStatus(status_filter === k.filter ? 'all' : k.filter)"
            >
                <span class="flex items-start gap-1.5 text-xs font-medium leading-tight text-zinc-500 dark:text-zinc-400">
                    <component :is="k.icon" class="h-4 w-4 shrink-0" :class="k.tone" aria-hidden="true" />
                    <span>{{ k.label }}</span>
                </span>
                <span class="text-lg font-semibold tabular-nums text-zinc-900 sm:text-xl dark:text-white">{{ k.value }}</span>
                <span v-if="k.hint" class="text-[11px] text-zinc-500 dark:text-zinc-400">{{ k.hint }}</span>
            </component>
        </div>
        <p v-if="metrics && Object.keys(metrics.cancel_reasons_90d || {}).length" class="flex flex-wrap gap-x-4 gap-y-1 px-1 text-xs text-zinc-500 dark:text-zinc-400">
            <span class="font-medium text-zinc-700 dark:text-zinc-200">Motivos de cancelamento (90 dias):</span>
            <span v-for="(n, key) in metrics.cancel_reasons_90d" :key="key">{{ metrics.reason_labels?.[key] || key }}: <b class="text-zinc-700 dark:text-zinc-200">{{ n }}</b></span>
        </p>

        <div class="overflow-hidden rounded-2xl border border-zinc-200 bg-white shadow-sm dark:border-zinc-700 dark:bg-zinc-900/60">
            <div class="border-b border-zinc-200 px-4 py-3 dark:border-zinc-700">
                <h2 class="text-sm font-semibold text-zinc-900 dark:text-white">Lista de assinantes</h2>
                <p class="mt-0.5 hidden text-xs text-zinc-500 sm:block dark:text-zinc-400">
                    {{
                        t(
                            'subscriptions.list_hint_extended',
                            'Filtre por status, abra o detalhe para ver períodos pagos e cancelar assinaturas. Lembretes de renovação são enviados por e-mail.',
                        )
                    }}
                </p>
            </div>

            <form class="flex flex-wrap items-center gap-2 border-b border-zinc-200 px-4 py-3 dark:border-zinc-700" @submit.prevent="searchByEmail">
                <label class="sr-only" for="assinaturas-email">E-mail do assinante</label>
                <input
                    id="assinaturas-email"
                    v-model="emailDraft"
                    type="search"
                    autocomplete="off"
                    placeholder="Pesquisar pelo e-mail do assinante"
                    class="min-w-0 flex-1 rounded-lg border border-zinc-300 bg-white px-3 py-2 text-sm text-zinc-900 placeholder:text-zinc-400 focus:border-[var(--color-primary)] focus:outline-none dark:border-zinc-600 dark:bg-zinc-900 dark:text-white"
                />
                <button
                    type="submit"
                    class="rounded-lg bg-[var(--color-primary)] px-3 py-2 text-sm font-medium text-white"
                >
                    Buscar
                </button>
                <button
                    v-if="email_filter"
                    type="button"
                    class="rounded-lg px-3 py-2 text-sm font-medium text-zinc-600 hover:bg-zinc-100 dark:text-zinc-300 dark:hover:bg-zinc-700"
                    @click="emailDraft = ''; searchByEmail()"
                >
                    Limpar
                </button>
            </form>

            <div class="flex flex-wrap gap-2 border-b border-zinc-200 px-4 py-3 dark:border-zinc-700">
                <button
                    v-for="tab in statusTabs"
                    :key="tab.value"
                    type="button"
                    class="rounded-full px-3 py-1.5 text-sm font-medium transition"
                    :class="
                        status_filter === tab.value
                            ? 'bg-[var(--color-primary)] text-white'
                            : 'bg-zinc-100 text-zinc-700 hover:bg-zinc-200 dark:bg-zinc-700 dark:text-zinc-200 dark:hover:bg-zinc-600'
                    "
                    @click="filterStatus(tab.value)"
                >
                    {{ tab.label }}
                </button>
            </div>

            <div v-if="assinaturasList.length > 0" class="p-3 sm:hidden">
                <div class="space-y-2">
                    <div
                        v-for="s in assinaturasList"
                        :key="s.id"
                        role="button"
                        tabindex="0"
                        class="cursor-pointer rounded-xl border border-zinc-200 bg-white p-3.5 shadow-sm transition hover:border-[var(--color-primary)]/40 hover:shadow-md dark:border-zinc-700 dark:bg-zinc-800/60 dark:hover:border-[var(--color-primary)]/40"
                        @click="openSubscription(s.id)"
                        @keydown.enter.prevent="openSubscription(s.id)"
                    >
                        <div class="flex items-start justify-between gap-3">
                            <div class="min-w-0">
                                <p class="break-words text-sm font-semibold leading-snug text-zinc-900 dark:text-white">
                                    {{ s.user?.name || '—' }}
                                </p>
                                <p class="mt-0.5 break-words text-xs leading-snug text-zinc-500 dark:text-zinc-400">
                                    {{ s.user?.email || '—' }}
                                </p>
                            </div>
                            <span
                                :class="[
                                    'inline-flex shrink-0 rounded-full px-2.5 py-0.5 text-xs font-medium',
                                    statusBadgeClass(s.status),
                                ]"
                            >
                                {{ statusBadgeLabel(s.status) }}
                            </span>
                        </div>

                        <p class="mt-2 truncate text-xs text-zinc-600 dark:text-zinc-300">{{ s.product?.name || '—' }} · {{ s.plan?.name || '—' }} ({{ s.plan?.interval_label || s.plan?.interval || '—' }})</p>
                        <div class="mt-2 flex items-end justify-between gap-3 border-t border-zinc-100 pt-2 dark:border-zinc-700/60">
                            <p class="text-[11px] text-zinc-500 dark:text-zinc-400">Próxima cobrança<br /><span class="text-xs font-medium text-zinc-800 dark:text-zinc-100">{{ s.next_charge_at ? formatDate(s.next_charge_at) : '—' }}</span></p>
                            <p class="text-right text-sm font-semibold tabular-nums text-zinc-900 dark:text-white">{{ s.next_charge_at ? formatBRL(s.next_charge_amount) : '' }}<span class="block text-[11px] font-normal text-zinc-500 dark:text-zinc-400">{{ s.payment_method_label }}</span></p>
                        </div>
                    </div>
                </div>
            </div>

            <div v-if="assinaturasList.length > 0" class="hidden overflow-x-auto sm:block">
                <table class="w-full text-left text-sm">
                    <thead class="border-b border-zinc-200 bg-zinc-50/80 text-zinc-600 dark:border-zinc-700 dark:bg-zinc-800/50 dark:text-zinc-400">
                        <tr>
                            <th class="px-4 py-3 font-medium">{{ t('sales.customer', 'Cliente') }}</th>
                            <th class="px-4 py-3 font-medium">{{ t('subscriptions.product_plan', 'Produto / Plano') }}</th>
                            <th class="px-4 py-3 font-medium">Compra</th>
                            <th class="px-4 py-3 font-medium">Próxima cobrança</th>
                            <th class="px-4 py-3 font-medium">{{ t('sales.status', 'Status') }}</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-zinc-200 dark:divide-zinc-700">
                        <tr
                            v-for="s in assinaturasList"
                            :key="s.id"
                            class="cursor-pointer text-zinc-700 transition hover:bg-zinc-50 dark:text-zinc-300 dark:hover:bg-zinc-800/80"
                            tabindex="0"
                            role="link"
                            @click="openSubscription(s.id)"
                            @keydown.enter.prevent="openSubscription(s.id)"
                        >
                            <td class="px-4 py-3">
                                <p class="font-medium">{{ s.user?.name || '—' }}</p>
                                <p class="text-xs text-zinc-500 dark:text-zinc-400">{{ s.user?.email }}</p>
                            </td>
                            <td class="px-4 py-3">
                                <p class="font-medium">{{ s.product?.name || '—' }}</p>
                                <p class="text-xs text-zinc-500 dark:text-zinc-400">{{ s.plan?.name }} · {{ s.plan?.interval_label || s.plan?.interval }}</p>
                            </td>
                            <td class="px-4 py-3">
                                {{ formatDate(s.purchased_at) }}
                                <p class="text-xs text-zinc-500 dark:text-zinc-400">{{ s.charges_count }} cobrança(s)</p>
                            </td>
                            <td class="px-4 py-3">
                                <template v-if="s.next_charge_at">
                                    {{ formatDate(s.next_charge_at) }}
                                    <p class="text-xs text-zinc-500 dark:text-zinc-400">{{ s.payment_method_label }} · {{ formatBRL(s.next_charge_amount) }}</p>
                                </template>
                                <template v-else>—</template>
                            </td>
                            <td class="px-4 py-3">
                                <span
                                    :class="[
                                        'inline-flex rounded-full px-2.5 py-0.5 text-xs font-medium',
                                        statusBadgeClass(s.status),
                                    ]"
                                >
                                    {{ statusBadgeLabel(s.status) }}
                                </span>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
            <nav
                v-if="assinaturas?.links?.length > 3"
                class="flex items-center justify-center gap-2 border-t border-zinc-200 px-4 py-3 dark:border-zinc-700"
                :aria-label="t('common.pagination', 'Paginação')"
            >
                <a
                    v-for="link in assinaturas.links"
                    :key="link.label"
                    :href="link.url"
                    :aria-current="link.active ? 'page' : undefined"
                    :aria-disabled="!link.url"
                    :class="[
                        'relative inline-flex items-center rounded-lg px-3 py-2 text-sm font-medium transition',
                        link.active
                            ? 'z-10 bg-[var(--color-primary)] text-white'
                            : link.url
                              ? 'text-zinc-700 hover:bg-zinc-100 dark:text-zinc-300 dark:hover:bg-zinc-700'
                              : 'cursor-not-allowed text-zinc-400 dark:text-zinc-500',
                    ]"
                    v-text="htmlToText(link.label)"
                    @click.prevent="link.url && router.visit(link.url, { preserveState: true })"
                />
            </nav>
            <div v-else-if="assinaturasList.length === 0" class="p-8 text-center">
                <Repeat class="mx-auto h-14 w-14 text-zinc-300 dark:text-zinc-600" />
                <p class="mt-3 font-medium text-zinc-600 dark:text-zinc-400">
                    {{ email_filter ? 'Nenhuma assinatura com esse e-mail' : t('subscriptions.empty', 'Nenhuma assinatura ainda') }}
                </p>
                <p class="mt-1 text-sm text-zinc-500 dark:text-zinc-500">
                    {{ t('subscriptions.empty_hint', 'Os produtos configurados como "Assinatura" com planos aparecerão aqui quando houver assinantes ativos.') }}
                </p>
            </div>
        </div>
    </div>
</template>
