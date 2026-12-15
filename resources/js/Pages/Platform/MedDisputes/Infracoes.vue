<script setup>
import { computed, onMounted, ref, watch } from 'vue';
import { Link, router } from '@inertiajs/vue3';
import VueApexCharts from 'vue3-apexcharts';
import { AlertTriangle, Scale, ShieldAlert, ShieldCheck, ShieldX } from 'lucide-vue-next';
import LayoutPlatform from '@/Layouts/LayoutPlatform.vue';
import SectionTabs from './SectionTabs.vue';

defineOptions({ layout: LayoutPlatform });

const props = defineProps({
    year: { type: Number, required: true },
    years: { type: Array, default: () => [] },
    filters: { type: Object, default: () => ({}) },
    alert_percent: { type: Number, default: 2 },
    platform: { type: Object, required: true },
    summary: { type: Object, required: true },
    months: { type: Array, default: () => [] },
    alerts: { type: Array, default: () => [] },
    sellers: { type: Array, default: () => [] },
    sellers_truncated: { type: Boolean, default: false },
});

const selectedYear = ref(props.year);
const name = ref(props.filters?.name ?? '');
const email = ref(props.filters?.email ?? '');
const isDarkMode = ref(false);

onMounted(() => {
    isDarkMode.value = document.documentElement.classList.contains('dark');
});

watch(
    () => [props.year, props.filters],
    () => {
        selectedYear.value = props.year;
        name.value = props.filters?.name ?? '';
        email.value = props.filters?.email ?? '';
    },
    { deep: true },
);

const filtered = computed(() => Boolean((props.filters?.name || '').trim() || (props.filters?.email || '').trim()));

function applyFilters() {
    router.get(
        '/plataforma/disputas/infracoes',
        {
            year: selectedYear.value,
            name: name.value.trim() || undefined,
            email: email.value.trim() || undefined,
        },
        { preserveState: true, preserveScroll: true, replace: true },
    );
}

function clearFilters() {
    name.value = '';
    email.value = '';
    applyFilters();
}

function formatPercent(value) {
    return `${Number(value || 0).toLocaleString('pt-BR', {
        minimumFractionDigits: 2,
        maximumFractionDigits: 2,
    })}%`;
}

function formatBRLFromCents(cents) {
    return (Number(cents || 0) / 100).toLocaleString('pt-BR', { style: 'currency', currency: 'BRL' });
}

function disputesHref(sellerId) {
    const params = new URLSearchParams({
        status: 'all',
        party: 'all',
        tenant_id: String(sellerId),
    });
    return `/plataforma/disputas?${params.toString()}`;
}

const chartSeries = computed(() => [
    { name: 'Ganhos', data: props.months.map((month) => month.ganhos) },
    { name: 'Perdidos', data: props.months.map((month) => month.perdidos) },
    { name: 'Pendentes', data: props.months.map((month) => month.pendentes) },
]);

const chartOptions = computed(() => ({
    chart: { type: 'bar', stacked: true, fontFamily: 'inherit', toolbar: { show: false } },
    colors: ['#10b981', '#ef4444', '#f59e0b'],
    plotOptions: { bar: { columnWidth: '55%', borderRadius: 2 } },
    dataLabels: { enabled: false },
    xaxis: {
        categories: props.months.map((month) => month.short),
        labels: { style: { colors: '#71717a' } },
    },
    yaxis: {
        labels: { style: { colors: '#71717a' } },
        forceNiceScale: true,
        decimalsInFloat: 0,
    },
    legend: { position: 'top' },
    grid: { borderColor: isDarkMode.value ? '#3f3f46' : '#e4e4e7' },
    tooltip: { theme: isDarkMode.value ? 'dark' : 'light' },
}));

const hasChart = computed(() => props.months.some((month) => month.recebidos > 0));
</script>

<template>
    <div class="space-y-6">
        <p class="text-sm text-zinc-600 dark:text-zinc-400">
            MEDs de todos os infoprodutores, de todas as adquirentes. O percentual é a quantidade de MEDs abertos no ano dividida pelas vendas pagas ou canceladas criadas nesse mesmo ano.
        </p>

        <SectionTabs active="infracoes" />

        <div class="rounded-2xl border border-zinc-200 bg-white p-4 dark:border-zinc-800 dark:bg-zinc-900/60">
            <div class="flex flex-wrap items-end gap-3">
                <div>
                    <label class="mb-1 block text-xs font-medium uppercase tracking-wide text-zinc-500" for="infracoes-ano">Ano</label>
                    <select
                        id="infracoes-ano"
                        v-model="selectedYear"
                        class="rounded-lg border border-zinc-200 bg-white px-3 py-2 text-sm text-zinc-900 dark:border-zinc-600 dark:bg-zinc-900 dark:text-white"
                        @change="applyFilters"
                    >
                        <option v-for="option in years" :key="option" :value="option">{{ option }}</option>
                    </select>
                </div>
                <div class="min-w-[12rem] flex-1">
                    <label class="mb-1 block text-xs font-medium uppercase tracking-wide text-zinc-500" for="infracoes-nome">Nome</label>
                    <input
                        id="infracoes-nome"
                        v-model="name"
                        type="search"
                        maxlength="80"
                        placeholder="Nome do infoprodutor"
                        class="w-full rounded-lg border border-zinc-200 bg-white px-3 py-2 text-sm text-zinc-900 dark:border-zinc-600 dark:bg-zinc-900 dark:text-white"
                        @keyup.enter="applyFilters"
                    />
                </div>
                <div class="min-w-[12rem] flex-1">
                    <label class="mb-1 block text-xs font-medium uppercase tracking-wide text-zinc-500" for="infracoes-email">E-mail</label>
                    <input
                        id="infracoes-email"
                        v-model="email"
                        type="search"
                        maxlength="80"
                        placeholder="email@conta.com"
                        class="w-full rounded-lg border border-zinc-200 bg-white px-3 py-2 text-sm text-zinc-900 dark:border-zinc-600 dark:bg-zinc-900 dark:text-white"
                        @keyup.enter="applyFilters"
                    />
                </div>
                <button
                    type="button"
                    class="rounded-lg bg-[var(--color-primary)] px-4 py-2 text-sm font-medium text-white"
                    @click="applyFilters"
                >
                    Filtrar
                </button>
                <button
                    v-if="filtered"
                    type="button"
                    class="rounded-lg bg-zinc-100 px-4 py-2 text-sm font-medium text-zinc-800 dark:bg-zinc-800 dark:text-zinc-100"
                    @click="clearFilters"
                >
                    Limpar
                </button>
            </div>
        </div>

        <div class="rounded-2xl border border-zinc-200 bg-white p-5 dark:border-zinc-800 dark:bg-zinc-900/60">
            <div class="flex items-center gap-2 text-sm font-medium text-zinc-500 dark:text-zinc-400">
                <Scale class="h-5 w-5 text-[var(--color-primary)]" aria-hidden="true" />
                Percentual geral da plataforma
            </div>
            <p class="mt-2 text-3xl font-semibold tabular-nums text-zinc-900 dark:text-white">
                {{ formatPercent(platform.percentual) }}
            </p>
            <p class="mt-1 text-sm text-zinc-500 dark:text-zinc-400">
                {{ platform.recebidos }} MEDs em {{ platform.processadas }} transações processadas em {{ year }}.
                <span v-if="filtered">O filtro abaixo não altera este número.</span>
            </p>
        </div>

        <div
            v-if="alerts.length"
            class="rounded-2xl border border-amber-300 bg-amber-50 p-4 text-amber-950 dark:border-amber-700/60 dark:bg-amber-950/40 dark:text-amber-100"
        >
            <div class="flex items-start gap-3">
                <AlertTriangle class="mt-0.5 h-5 w-5 shrink-0" aria-hidden="true" />
                <div class="min-w-0">
                    <p class="font-semibold">
                        {{ alerts.length }} {{ alerts.length === 1 ? 'conta' : 'contas' }} com mais de {{ alert_percent }}% de MED
                    </p>
                    <p class="mt-1 text-sm">
                        Infoprodutores com nível elevado de contestações neste recorte.
                    </p>
                    <ul class="mt-3 space-y-1 text-sm">
                        <li v-for="seller in alerts" :key="`alert-${seller.id}`">
                            <Link :href="disputesHref(seller.id)" class="font-medium underline decoration-amber-400 underline-offset-2">
                                {{ seller.name }}
                            </Link>
                            <span v-if="seller.email"> · {{ seller.email }}</span>
                            · {{ formatPercent(seller.percentual) }}
                            · {{ seller.recebidos }} MEDs em {{ seller.processadas }} transações
                        </li>
                    </ul>
                </div>
            </div>
        </div>
        <div
            v-else
            class="rounded-2xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-900 dark:border-emerald-800 dark:bg-emerald-950/40 dark:text-emerald-100"
        >
            Nenhuma conta acima de {{ alert_percent }}% de MED neste recorte.
        </div>

        <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
            <div class="rounded-2xl border border-zinc-200 bg-white p-4 dark:border-zinc-800 dark:bg-zinc-900/60">
                <div class="flex items-center gap-2 text-sm font-medium text-zinc-500 dark:text-zinc-400">
                    <ShieldAlert class="h-5 w-5 text-[var(--color-primary)]" aria-hidden="true" />
                    MEDs recebidos
                </div>
                <p class="mt-2 text-2xl font-semibold tabular-nums text-zinc-900 dark:text-white">{{ summary.recebidos }}</p>
                <p class="mt-1 text-xs text-zinc-500 dark:text-zinc-400">
                    {{ summary.pendentes }} aguardando decisão
                    <span v-if="summary.retido_cents > 0"> · {{ formatBRLFromCents(summary.retido_cents) }} retidos</span>
                </p>
            </div>
            <div class="rounded-2xl border border-zinc-200 bg-white p-4 dark:border-zinc-800 dark:bg-zinc-900/60">
                <div class="flex items-center gap-2 text-sm font-medium text-zinc-500 dark:text-zinc-400">
                    <ShieldCheck class="h-5 w-5 text-emerald-600" aria-hidden="true" />
                    MEDs ganhos
                </div>
                <p class="mt-2 text-2xl font-semibold tabular-nums text-zinc-900 dark:text-white">{{ summary.ganhos }}</p>
            </div>
            <div class="rounded-2xl border border-zinc-200 bg-white p-4 dark:border-zinc-800 dark:bg-zinc-900/60">
                <div class="flex items-center gap-2 text-sm font-medium text-zinc-500 dark:text-zinc-400">
                    <ShieldX class="h-5 w-5 text-red-600" aria-hidden="true" />
                    MEDs perdidos
                </div>
                <p class="mt-2 text-2xl font-semibold tabular-nums text-zinc-900 dark:text-white">{{ summary.perdidos }}</p>
            </div>
            <div class="rounded-2xl border border-zinc-200 bg-white p-4 dark:border-zinc-800 dark:bg-zinc-900/60">
                <div class="flex items-center gap-2 text-sm font-medium text-zinc-500 dark:text-zinc-400">
                    <Scale class="h-5 w-5 text-[var(--color-primary)]" aria-hidden="true" />
                    {{ filtered ? 'Percentual do filtro' : 'Percentual MED' }}
                </div>
                <p class="mt-2 text-2xl font-semibold tabular-nums text-zinc-900 dark:text-white">{{ formatPercent(summary.percentual) }}</p>
                <p class="mt-1 text-xs text-zinc-500 dark:text-zinc-400">
                    {{ summary.processadas }} transações processadas
                </p>
            </div>
        </div>

        <div class="rounded-2xl border border-zinc-200 bg-white p-4 dark:border-zinc-800 dark:bg-zinc-900/60">
            <h2 class="text-sm font-semibold text-zinc-900 dark:text-white">Infrações por mês</h2>
            <p v-if="filtered" class="mt-1 text-xs text-zinc-500 dark:text-zinc-400">Somente as contas do filtro.</p>
            <div class="mt-4 min-h-[280px]">
                <VueApexCharts
                    v-if="hasChart"
                    type="bar"
                    height="280"
                    :options="chartOptions"
                    :series="chartSeries"
                />
                <p v-else class="flex h-[280px] items-center justify-center text-sm text-zinc-500">
                    Nenhuma infração neste recorte
                </p>
            </div>
        </div>

        <div class="hidden overflow-hidden rounded-2xl border border-zinc-200 bg-white dark:border-zinc-800 dark:bg-zinc-900/60 lg:block">
            <table class="min-w-full divide-y divide-zinc-200 dark:divide-zinc-800">
                <thead class="bg-zinc-50 dark:bg-zinc-800/80">
                    <tr>
                        <th class="px-4 py-3 text-left text-xs font-semibold uppercase">Mês</th>
                        <th class="px-4 py-3 text-right text-xs font-semibold uppercase">Pago</th>
                        <th class="px-4 py-3 text-right text-xs font-semibold uppercase">Cancelado</th>
                        <th class="px-4 py-3 text-right text-xs font-semibold uppercase">Recebidos</th>
                        <th class="px-4 py-3 text-right text-xs font-semibold uppercase">Ganhos</th>
                        <th class="px-4 py-3 text-right text-xs font-semibold uppercase">Perdidos</th>
                        <th class="px-4 py-3 text-right text-xs font-semibold uppercase">Pendentes</th>
                        <th class="px-4 py-3 text-right text-xs font-semibold uppercase">Processadas</th>
                        <th class="px-4 py-3 text-right text-xs font-semibold uppercase">% MED</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-zinc-200 dark:divide-zinc-800">
                    <tr v-for="month in months" :key="month.month">
                        <td class="px-4 py-3 text-sm font-medium text-zinc-900 dark:text-white">{{ month.label }}</td>
                        <td class="px-4 py-3 text-right text-sm">{{ month.pago }}</td>
                        <td class="px-4 py-3 text-right text-sm">{{ month.cancelado }}</td>
                        <td class="px-4 py-3 text-right text-sm">{{ month.recebidos }}</td>
                        <td class="px-4 py-3 text-right text-sm text-emerald-700 dark:text-emerald-300">{{ month.ganhos }}</td>
                        <td class="px-4 py-3 text-right text-sm text-red-700 dark:text-red-300">{{ month.perdidos }}</td>
                        <td class="px-4 py-3 text-right text-sm text-amber-700 dark:text-amber-300">{{ month.pendentes }}</td>
                        <td class="px-4 py-3 text-right text-sm">{{ month.processadas }}</td>
                        <td class="px-4 py-3 text-right text-sm">{{ formatPercent(month.percentual) }}</td>
                    </tr>
                </tbody>
            </table>
        </div>

        <div>
            <h2 class="mb-3 text-sm font-semibold text-zinc-900 dark:text-white">Infoprodutores</h2>
            <div v-if="sellers.length" class="space-y-3 lg:hidden">
                <article
                    v-for="seller in sellers"
                    :key="`mobile-${seller.id}`"
                    class="rounded-2xl border bg-white p-4 dark:bg-zinc-900/60"
                    :class="seller.alerta ? 'border-amber-300 dark:border-amber-700' : 'border-zinc-200 dark:border-zinc-800'"
                >
                    <div class="flex items-start justify-between gap-3">
                        <div class="min-w-0">
                            <p class="truncate font-medium text-zinc-900 dark:text-white">{{ seller.name }}</p>
                            <p class="truncate text-xs text-zinc-500">{{ seller.email || '—' }}</p>
                        </div>
                        <p class="shrink-0 text-sm font-semibold tabular-nums" :class="seller.alerta ? 'text-amber-800 dark:text-amber-200' : 'text-zinc-900 dark:text-white'">
                            {{ formatPercent(seller.percentual) }}
                        </p>
                    </div>
                    <p v-if="seller.alerta" class="mt-2 text-xs font-medium text-amber-800 dark:text-amber-200">Acima de {{ alert_percent }}%</p>
                    <p class="mt-2 text-sm text-zinc-600 dark:text-zinc-300">
                        {{ seller.recebidos }} MEDs · {{ seller.processadas }} transações
                    </p>
                    <Link :href="disputesHref(seller.id)" class="mt-3 inline-block text-sm text-[var(--color-primary)] hover:underline">
                        Ver disputas
                    </Link>
                </article>
            </div>
            <div v-else class="rounded-2xl border border-dashed border-zinc-200 px-4 py-10 text-center text-sm text-zinc-500 lg:hidden">
                Nenhum infoprodutor com MED ou venda neste recorte.
            </div>

            <div class="hidden overflow-hidden rounded-2xl border border-zinc-200 bg-white dark:border-zinc-800 dark:bg-zinc-900/60 lg:block">
                <table class="min-w-full divide-y divide-zinc-200 dark:divide-zinc-800">
                    <thead class="bg-zinc-50 dark:bg-zinc-800/80">
                        <tr>
                            <th class="px-4 py-3 text-left text-xs font-semibold uppercase">Infoprodutor</th>
                            <th class="px-4 py-3 text-left text-xs font-semibold uppercase">E-mail</th>
                            <th class="px-4 py-3 text-right text-xs font-semibold uppercase">Recebidos</th>
                            <th class="px-4 py-3 text-right text-xs font-semibold uppercase">Ganhos</th>
                            <th class="px-4 py-3 text-right text-xs font-semibold uppercase">Perdidos</th>
                            <th class="px-4 py-3 text-right text-xs font-semibold uppercase">Pendentes</th>
                            <th class="px-4 py-3 text-right text-xs font-semibold uppercase">Processadas</th>
                            <th class="px-4 py-3 text-right text-xs font-semibold uppercase">% MED</th>
                            <th class="px-4 py-3 text-right text-xs font-semibold uppercase">Ação</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-zinc-200 dark:divide-zinc-800">
                        <tr
                            v-for="seller in sellers"
                            :key="seller.id"
                            :class="seller.alerta ? 'bg-amber-50 dark:bg-amber-950/20' : ''"
                        >
                            <td class="px-4 py-3 text-sm font-medium text-zinc-900 dark:text-white">
                                {{ seller.name }}
                                <span v-if="seller.alerta" class="ml-2 inline-flex rounded-full bg-amber-100 px-2 py-0.5 text-[11px] font-medium text-amber-900 dark:bg-amber-900/40 dark:text-amber-100">
                                    Acima de {{ alert_percent }}%
                                </span>
                            </td>
                            <td class="px-4 py-3 text-sm text-zinc-600 dark:text-zinc-300">{{ seller.email || '—' }}</td>
                            <td class="px-4 py-3 text-right text-sm">{{ seller.recebidos }}</td>
                            <td class="px-4 py-3 text-right text-sm text-emerald-700 dark:text-emerald-300">{{ seller.ganhos }}</td>
                            <td class="px-4 py-3 text-right text-sm text-red-700 dark:text-red-300">{{ seller.perdidos }}</td>
                            <td class="px-4 py-3 text-right text-sm text-amber-700 dark:text-amber-300">{{ seller.pendentes }}</td>
                            <td class="px-4 py-3 text-right text-sm">{{ seller.processadas }}</td>
                            <td class="px-4 py-3 text-right text-sm font-semibold tabular-nums">{{ formatPercent(seller.percentual) }}</td>
                            <td class="px-4 py-3 text-right">
                                <Link :href="disputesHref(seller.id)" class="text-sm text-[var(--color-primary)] hover:underline">Ver disputas</Link>
                            </td>
                        </tr>
                        <tr v-if="sellers.length === 0">
                            <td colspan="9" class="px-4 py-8 text-center text-sm text-zinc-500">Nenhum infoprodutor com MED ou venda neste recorte.</td>
                        </tr>
                    </tbody>
                </table>
            </div>
            <p v-if="sellers_truncated" class="mt-2 text-xs text-zinc-500">
                A lista mostra as 200 contas com maior percentual.
            </p>
        </div>
    </div>
</template>
