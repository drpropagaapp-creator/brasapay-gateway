<script setup>
import { computed, ref, watch } from 'vue';
import { Link, router, usePage } from '@inertiajs/vue3';
import LayoutInfoprodutor from '@/Layouts/LayoutInfoprodutor.vue';
import Button from '@/components/ui/Button.vue';
import { useI18n } from '@/composables/useI18n';
import { Search, Package, Ban, CheckCircle2, XCircle, Clock, Users, UserCheck } from 'lucide-vue-next';
import { htmlToText } from '@/lib/sanitizeHtml';

defineOptions({ layout: LayoutInfoprodutor });
const { t } = useI18n();
const page = usePage();

const props = defineProps({
    enrollments: { type: Object, required: true },
    filters: { type: Object, default: () => ({}) },
    products_filter: { type: Array, default: () => [] },
    status_counts: { type: Object, default: null },
});

/* Cartões de situação no topo; clicar filtra a lista. */
const statusCards = computed(() => {
    const c = props.status_counts;
    if (!c) return [];
    return [
        { key: 'pending', label: t('affiliates.filter_pending', 'Pendentes'), hint: 'esperando sua resposta', count: c.pending, icon: Clock, tone: 'text-amber-500' },
        { key: 'approved', label: t('affiliates.filter_active', 'Ativos'), hint: 'podem vender seus produtos', count: c.approved, icon: UserCheck, tone: 'text-emerald-600 dark:text-emerald-400' },
        { key: 'blocked', label: 'Bloqueados', hint: 'recusados ou revogados', count: c.blocked, icon: Ban, tone: 'text-red-500' },
        { key: 'all', label: t('affiliates.filter_all', 'Todos'), hint: 'todas as afiliações', count: c.all, icon: Users, tone: 'text-[var(--color-primary)]' },
    ];
});

function pickStatusCard(key) {
    filterStatus.value = filterStatus.value === key ? 'all' : key;
    applyFilters();
}

const list = computed(() => props.enrollments?.data ?? []);
const links = computed(() => props.enrollments?.links ?? []);

const filterStatus = ref(props.filters?.status ?? 'all');
const filterProductId = ref(props.filters?.product_id ?? '');
const filterQ = ref(props.filters?.q ?? '');

watch(
    () => props.filters,
    (f) => {
        filterStatus.value = f?.status ?? 'all';
        filterProductId.value = f?.product_id ?? '';
        filterQ.value = f?.q ?? '';
    },
    { deep: true }
);

let searchDebounce;
watch(filterQ, () => {
    clearTimeout(searchDebounce);
    searchDebounce = setTimeout(applyFilters, 400);
});

function applyFilters() {
    router.get(
        '/afiliados',
        {
            status: filterStatus.value,
            product_id: filterProductId.value || undefined,
            q: (filterQ.value || '').trim() || undefined,
        },
        { preserveState: true, preserveScroll: true, replace: true }
    );
}

function onStatusChange() {
    applyFilters();
}

function onProductChange() {
    applyFilters();
}

const processingId = ref(null);

function postAction(url) {
    processingId.value = url;
    router.post(url, {}, {
        preserveScroll: true,
        onFinish: () => {
            processingId.value = null;
        },
    });
}

function statusClass(status) {
    if (status === 'approved') return 'bg-emerald-100 text-emerald-800 dark:bg-emerald-900/40 dark:text-emerald-300';
    if (status === 'pending') return 'bg-amber-100 text-amber-900 dark:bg-amber-900/40 dark:text-amber-200';
    if (status === 'rejected') return 'bg-red-100 text-red-800 dark:bg-red-900/40 dark:text-red-300';
    if (status === 'revoked') return 'bg-zinc-200 text-zinc-800 dark:bg-zinc-700 dark:text-zinc-200';
    return 'bg-zinc-100 text-zinc-700';
}

function statusLabel(status) {
    const map = {
        approved: t('affiliates.status_approved', 'Ativo'),
        pending: t('affiliates.status_pending', 'Pendente'),
        rejected: t('affiliates.status_rejected', 'Recusado'),
        revoked: t('affiliates.status_revoked', 'Revogado'),
    };
    return map[status] ?? status;
}
</script>

<template>
    <div class="space-y-6">
        <div class="rounded-2xl border border-zinc-200 bg-white p-4 shadow-sm sm:p-6 dark:border-zinc-700 dark:bg-zinc-900/60">
            <h1 class="text-lg font-semibold text-zinc-900 sm:text-xl dark:text-white">
                {{ t('affiliates.my_affiliates_title', 'Meus Afiliados') }}
            </h1>
            <p class="mt-1 hidden text-sm text-zinc-600 sm:block dark:text-zinc-400">
                {{ t('affiliates.my_affiliates_subtitle', 'Gerencie solicitações e afiliações de todos os seus produtos.') }}
            </p>
        </div>

        <!-- Situação -->
        <div v-if="statusCards.length" class="grid grid-cols-2 gap-2 sm:gap-3 lg:grid-cols-4">
            <button
                v-for="card in statusCards"
                :key="card.key"
                type="button"
                class="pn-keep-shape flex flex-col gap-1 rounded-2xl border bg-white p-3 text-left shadow-sm transition-colors hover:bg-zinc-50 sm:p-4 dark:bg-zinc-900/70 dark:hover:bg-zinc-800/50"
                :class="filterStatus === card.key ? 'border-[var(--color-primary)] ring-1 ring-[var(--color-primary)]/30' : 'border-zinc-200 dark:border-zinc-700'"
                :data-testid="`aff-status-${card.key}`"
                @click="pickStatusCard(card.key)"
            >
                <span class="flex items-center gap-1.5 text-xs font-medium text-zinc-500 dark:text-zinc-400">
                    <component :is="card.icon" class="h-4 w-4" :class="card.tone" aria-hidden="true" />
                    {{ card.label }}
                </span>
                <span class="text-xl font-semibold tabular-nums text-zinc-900 sm:text-2xl dark:text-white">{{ card.count }}</span>
                <span class="hidden text-[11px] text-zinc-500 sm:block dark:text-zinc-400">{{ card.hint }}</span>
            </button>
        </div>

        <div
            v-if="page.props.flash?.success"
            class="rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-900 dark:border-emerald-800 dark:bg-emerald-950/40 dark:text-emerald-200"
        >
            {{ page.props.flash.success }}
        </div>
        <div
            v-if="page.props.flash?.error"
            class="rounded-xl border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-900 dark:border-red-800 dark:bg-red-950/40 dark:text-red-200"
        >
            {{ page.props.flash.error }}
        </div>

        <!-- Filtros -->
        <div class="grid grid-cols-2 gap-2 rounded-2xl border border-zinc-200 bg-white p-3 shadow-sm sm:flex sm:flex-row sm:flex-wrap sm:items-end sm:gap-3 sm:p-4 dark:border-zinc-700 dark:bg-zinc-900/60">
            <div class="min-w-0 sm:min-w-[160px] sm:flex-1">
                <label class="mb-1 block text-xs font-medium text-zinc-500 dark:text-zinc-400">
                    {{ t('affiliates.filter_status', 'Situação') }}
                </label>
                <select
                    v-model="filterStatus"
                    class="w-full rounded-lg border border-zinc-300 bg-white px-3 py-2 text-sm dark:border-zinc-600 dark:bg-zinc-900 dark:text-white"
                    @change="onStatusChange"
                >
                    <option value="all">{{ t('affiliates.filter_all', 'Todos') }}</option>
                    <option value="pending">{{ t('affiliates.filter_pending', 'Pendentes') }}</option>
                    <option value="approved">{{ t('affiliates.filter_active', 'Ativos') }}</option>
                    <option value="blocked">{{ t('affiliates.filter_blocked', 'Bloqueados (recusados/revogados)') }}</option>
                    <option value="rejected">{{ t('affiliates.filter_rejected', 'Recusados') }}</option>
                    <option value="revoked">{{ t('affiliates.filter_revoked', 'Revogados') }}</option>
                </select>
            </div>
            <div class="min-w-0 sm:min-w-[180px] sm:flex-1">
                <label class="mb-1 block text-xs font-medium text-zinc-500 dark:text-zinc-400">
                    {{ t('affiliates.filter_product', 'Produto') }}
                </label>
                <select
                    v-model="filterProductId"
                    class="w-full rounded-lg border border-zinc-300 bg-white px-3 py-2 text-sm dark:border-zinc-600 dark:bg-zinc-900 dark:text-white"
                    @change="onProductChange"
                >
                    <option value="">{{ t('affiliates.all_products', 'Todos os produtos') }}</option>
                    <option v-for="p in products_filter" :key="p.id" :value="p.id">{{ p.name }}</option>
                </select>
            </div>
            <div class="col-span-2 min-w-0 sm:min-w-[200px] sm:flex-[2]">
                <label class="mb-1 block text-xs font-medium text-zinc-500 dark:text-zinc-400">
                    {{ t('affiliates.search_affiliate', 'Buscar afiliado') }}
                </label>
                <div class="relative">
                    <Search class="absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-zinc-400" aria-hidden="true" />
                    <input
                        v-model="filterQ"
                        type="search"
                        class="w-full rounded-lg border border-zinc-300 bg-white py-2 pl-9 pr-3 text-sm dark:border-zinc-600 dark:bg-zinc-900 dark:text-white"
                        :placeholder="t('affiliates.search_placeholder', 'Nome ou e-mail')"
                    />
                </div>
            </div>
        </div>

        <!-- Celular: um cartão por afiliação -->
        <div class="space-y-2 sm:hidden">
            <div v-for="row in list" :key="`m-${row.id}`" class="rounded-xl border border-zinc-200 bg-white p-3.5 shadow-sm dark:border-zinc-700 dark:bg-zinc-900/70">
                <div class="flex items-start justify-between gap-3">
                    <div class="min-w-0">
                        <p class="truncate text-sm font-semibold text-zinc-900 dark:text-white">{{ row.affiliate?.name ?? '—' }}</p>
                        <p class="truncate text-xs text-zinc-500 dark:text-zinc-400">{{ row.affiliate?.email ?? '' }}</p>
                    </div>
                    <span :class="['inline-flex shrink-0 rounded-full px-2.5 py-0.5 text-[11px] font-medium', statusClass(row.status)]">{{ statusLabel(row.status) }}</span>
                </div>
                <p class="mt-2 flex items-center gap-2 text-xs text-zinc-600 dark:text-zinc-300">
                    <Package class="h-3.5 w-3.5 shrink-0 text-zinc-400" aria-hidden="true" />
                    <span class="truncate">{{ row.product?.name ?? '—' }}</span>
                </p>
                <div v-if="row.status === 'pending' || row.status === 'approved'" class="mt-3 flex gap-2 border-t border-zinc-100 pt-3 dark:border-zinc-700/60">
                    <template v-if="row.status === 'pending'">
                        <Button type="button" size="sm" class="flex-1 gap-1" :disabled="processingId !== null" @click="postAction(`/afiliados/enrollments/${row.id}/approve`)">
                            <CheckCircle2 class="h-3.5 w-3.5" /> {{ t('affiliates.action_approve', 'Aprovar') }}
                        </Button>
                        <Button type="button" size="sm" variant="outline" class="flex-1 gap-1" :disabled="processingId !== null" @click="postAction(`/afiliados/enrollments/${row.id}/reject`)">
                            <XCircle class="h-3.5 w-3.5" /> {{ t('affiliates.action_reject', 'Recusar') }}
                        </Button>
                    </template>
                    <Button v-if="row.status === 'approved'" type="button" size="sm" variant="outline" class="flex-1 gap-1 text-red-700 hover:bg-red-50 dark:text-red-400 dark:hover:bg-red-950/40" :disabled="processingId !== null" @click="postAction(`/afiliados/enrollments/${row.id}/revoke`)">
                        <Ban class="h-3.5 w-3.5" /> {{ t('affiliates.action_revoke', 'Bloquear / revogar') }}
                    </Button>
                </div>
            </div>
            <p v-if="!list.length" class="rounded-xl border border-zinc-200 bg-white px-4 py-10 text-center text-sm text-zinc-500 dark:border-zinc-700 dark:bg-zinc-900/70 dark:text-zinc-400">
                {{ t('affiliates.empty', 'Nenhuma afiliação encontrada com os filtros atuais.') }}
            </p>
        </div>

        <div class="hidden overflow-hidden rounded-2xl border border-zinc-200 bg-white shadow-sm sm:block dark:border-zinc-700 dark:bg-zinc-900/60">
            <div class="overflow-x-auto">
                <table class="min-w-full divide-y divide-zinc-200 dark:divide-zinc-700">
                    <thead class="bg-zinc-50 dark:bg-zinc-800/80">
                        <tr>
                            <th class="px-4 py-3 text-left text-xs font-medium uppercase tracking-wider text-zinc-600 dark:text-zinc-400">
                                {{ t('affiliates.col_affiliate', 'Afiliado') }}
                            </th>
                            <th class="px-4 py-3 text-left text-xs font-medium uppercase tracking-wider text-zinc-600 dark:text-zinc-400">
                                {{ t('affiliates.col_product', 'Produto') }}
                            </th>
                            <th class="px-4 py-3 text-left text-xs font-medium uppercase tracking-wider text-zinc-600 dark:text-zinc-400">
                                {{ t('affiliates.col_status', 'Situação') }}
                            </th>
                            <th class="px-4 py-3 text-right text-xs font-medium uppercase tracking-wider text-zinc-600 dark:text-zinc-400">
                                {{ t('affiliates.col_actions', 'Ações') }}
                            </th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-zinc-200 dark:divide-zinc-700">
                        <tr v-for="row in list" :key="row.id" class="hover:bg-zinc-50/80 dark:hover:bg-zinc-800/50">
                            <td class="px-4 py-3">
                                <div class="font-medium text-zinc-900 dark:text-white">{{ row.affiliate?.name ?? '—' }}</div>
                                <div class="text-xs text-zinc-500 dark:text-zinc-400">{{ row.affiliate?.email ?? '' }}</div>
                            </td>
                            <td class="px-4 py-3">
                                <div class="flex items-center gap-2">
                                    <div
                                        class="flex h-9 w-9 shrink-0 items-center justify-center overflow-hidden rounded-lg border border-zinc-200 bg-zinc-100 dark:border-zinc-600 dark:bg-zinc-700"
                                    >
                                        <img
                                            v-if="row.product?.image_url"
                                            :src="row.product.image_url"
                                            alt=""
                                            class="h-full w-full object-cover"
                                        />
                                        <Package v-else class="h-4 w-4 text-zinc-400" aria-hidden="true" />
                                    </div>
                                    <span class="text-sm text-zinc-800 dark:text-zinc-200">{{ row.product?.name ?? '—' }}</span>
                                </div>
                            </td>
                            <td class="px-4 py-3">
                                <span :class="['inline-flex rounded-full px-2.5 py-0.5 text-xs font-medium', statusClass(row.status)]">
                                    {{ statusLabel(row.status) }}
                                </span>
                            </td>
                            <td class="px-4 py-3 text-right">
                                <div class="flex flex-wrap justify-end gap-2">
                                    <template v-if="row.status === 'pending'">
                                        <Button
                                            type="button"
                                            size="sm"
                                            class="gap-1"
                                            :disabled="processingId !== null"
                                            @click="postAction(`/afiliados/enrollments/${row.id}/approve`)"
                                        >
                                            <CheckCircle2 class="h-3.5 w-3.5" />
                                            {{ t('affiliates.action_approve', 'Aprovar') }}
                                        </Button>
                                        <Button
                                            type="button"
                                            size="sm"
                                            variant="outline"
                                            class="gap-1"
                                            :disabled="processingId !== null"
                                            @click="postAction(`/afiliados/enrollments/${row.id}/reject`)"
                                        >
                                            <XCircle class="h-3.5 w-3.5" />
                                            {{ t('affiliates.action_reject', 'Recusar') }}
                                        </Button>
                                    </template>
                                    <Button
                                        v-if="row.status === 'approved'"
                                        type="button"
                                        size="sm"
                                        variant="outline"
                                        class="gap-1 text-red-700 hover:bg-red-50 dark:text-red-400 dark:hover:bg-red-950/40"
                                        :disabled="processingId !== null"
                                        @click="postAction(`/afiliados/enrollments/${row.id}/revoke`)"
                                    >
                                        <Ban class="h-3.5 w-3.5" />
                                        {{ t('affiliates.action_revoke', 'Bloquear / revogar') }}
                                    </Button>
                                </div>
                            </td>
                        </tr>
                        <tr v-if="!list.length">
                            <td colspan="4" class="px-4 py-12 text-center text-sm text-zinc-500 dark:text-zinc-400">
                                {{ t('affiliates.empty', 'Nenhuma afiliação encontrada com os filtros atuais.') }}
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>

        <nav v-if="links.length > 3" class="flex flex-wrap justify-center gap-1" aria-label="Paginação">
            <template v-for="(link, i) in links" :key="i">
                <Link
                    v-if="link.url"
                    :href="link.url"
                    preserve-scroll
                    :class="[
                        'inline-flex min-w-[2.25rem] items-center justify-center rounded-lg px-3 py-1.5 text-sm',
                        link.active
                            ? 'bg-[var(--color-primary)] font-medium text-white'
                            : 'border border-zinc-200 bg-white text-zinc-700 hover:bg-zinc-50 dark:border-zinc-600 dark:bg-zinc-800 dark:text-zinc-200',
                    ]"
                >
                    <span v-text="htmlToText(link.label)" />
                </Link>
                <span
                    v-else
                    class="inline-flex min-w-[2.25rem] cursor-default items-center justify-center rounded-lg px-3 py-1.5 text-sm text-zinc-400"
                    v-text="htmlToText(link.label)"
                />
            </template>
        </nav>
    </div>
</template>
