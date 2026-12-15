<script setup>
import { pnChartPalette } from '@/lib/paynextBrand';
import { computed } from 'vue';
import { router } from '@inertiajs/vue3';
import VueApexCharts from 'vue3-apexcharts';
import LayoutInfoprodutor from '@/Layouts/LayoutInfoprodutor.vue';
import MetricsNav from '@/components/metrics/MetricsNav.vue';
import { usePanelThemeClasses } from '@/composables/usePanelThemeClasses';
import { useThemeMode } from '@/composables/useThemeMode';
import {
    Users, MousePointerClick, ShoppingCart, QrCode, BadgeCheck,
    Percent, CircleDollarSign, Wallet,
} from 'lucide-vue-next';

defineOptions({ layout: LayoutInfoprodutor });

const { pageClass } = usePanelThemeClasses();

const props = defineProps({
    period: { type: String, default: 'hoje' },
    date_from: { type: String, default: null },
    date_to: { type: String, default: null },
    filters: { type: Object, default: () => ({}) },
    summary: { type: Object, default: () => ({}) },
    timeseries: { type: Array, default: () => [] },
    funnel: { type: Object, default: () => ({ steps: [] }) },
    by_source: { type: Array, default: () => [] },
    by_campaign: { type: Array, default: () => [] },
    by_device: { type: Array, default: () => [] },
    by_country: { type: Array, default: () => [] },
    products: { type: Array, default: () => [] },
    tab: { type: String, default: 'dashboard' },
});

const { isDark } = useThemeMode();

function money(v) {
    return Number(v || 0).toLocaleString('pt-BR', { style: 'currency', currency: 'BRL' });
}

function formatSeconds(s) {
    const n = Number(s || 0);
    if (n < 60) return `${n}s`;
    if (n < 3600) return `${Math.round(n / 60)} min`;
    return `${(n / 3600).toFixed(1)} h`;
}

const isHourly = computed(() => props.period === 'hoje' || props.period === 'ontem');
const categories = computed(() => props.timeseries.map((r) => {
    const bucket = String(r.bucket || '');
    if (isHourly.value || /^\d{1,2}h$/i.test(bucket)) {
        return bucket.toLowerCase().endsWith('h') ? bucket : `${Number(bucket)}h`;
    }
    const parts = bucket.split('-');
    return parts.length === 3 ? `${parts[2]}/${parts[1]}` : bucket;
}));
const seriesVisitors = computed(() => [
    { name: 'Visitantes', data: props.timeseries.map((r) => r.visitors) },
    { name: 'Cliques', data: props.timeseries.map((r) => r.clicks) },
    { name: 'Conversões', data: props.timeseries.map((r) => r.conversions) },
]);
const seriesRevenue = computed(() => [
    { name: 'Receita', data: props.timeseries.map((r) => r.revenue) },
    { name: 'PIX gerados', data: props.timeseries.map((r) => r.pix_created) },
]);

const chartOpts = computed(() => ({
    chart: { type: 'area', toolbar: { show: false }, background: 'transparent' },
    dataLabels: { enabled: false },
    stroke: { curve: 'smooth', width: 2 },
    xaxis: {
        categories: categories.value,
        labels: {
            style: { colors: isDark.value ? '#a1a1aa' : '#71717a', fontSize: isHourly.value ? '11px' : '12px' },
            rotate: isHourly.value ? -45 : 0,
            hideOverlappingLabels: true,
        },
    },
    yaxis: { labels: { style: { colors: isDark.value ? '#a1a1aa' : '#71717a' } } },
    legend: { labels: { colors: isDark.value ? '#e4e4e7' : '#27272a' } },
    grid: { borderColor: isDark.value ? '#3f3f46' : '#e4e4e7' },
    colors: pnChartPalette(isDark.value).slice(0, 3),
    fill: { type: 'gradient', gradient: { opacityFrom: 0.35, opacityTo: 0.05 } },
    tooltip: { theme: isDark.value ? 'dark' : 'light' },
}));

const revenueOpts = computed(() => ({
    ...chartOpts.value,
    colors: pnChartPalette(isDark.value).slice(0, 2),
}));

const deviceOpts = computed(() => ({
    chart: { type: 'donut', background: 'transparent' },
    labels: props.by_device.map((r) => r.label),
    legend: { position: 'bottom', labels: { colors: isDark.value ? '#e4e4e7' : '#27272a' } },
    colors: pnChartPalette(isDark.value),
    tooltip: { theme: isDark.value ? 'dark' : 'light' },
}));

const num = (v) => Number(v || 0).toLocaleString('pt-BR');
const pct = (v) => `${String(v || 0).replace('.', ',')}%`;

/* Os 4 números que mais importam ficam em destaque; o resto vai em 3 blocos. */
const highlights = computed(() => [
    { key: 'visitors', label: 'Visitantes únicos', value: num(props.summary.unique_visitors), icon: Users, tone: 'text-sky-600 dark:text-sky-400' },
    { key: 'conversions', label: 'Vendas aprovadas', value: num(props.summary.conversions_approved), icon: BadgeCheck, tone: 'text-emerald-600 dark:text-emerald-400' },
    { key: 'rate', label: 'Taxa de conversão', value: pct(props.summary.conversion_rate), icon: Percent, tone: 'text-violet-500' },
    { key: 'net', label: 'Receita líquida', value: money(props.summary.net_revenue), icon: Wallet, tone: 'text-[var(--color-primary)]' },
]);

const groups = computed(() => [
    {
        key: 'trafego', title: 'Tráfego', icon: MousePointerClick,
        rows: [
            ['Sessões', num(props.summary.sessions)],
            ['Cliques', num(props.summary.clicks)],
            ['Receita por visitante', money(props.summary.revenue_per_visitor)],
            ['Receita por clique', money(props.summary.revenue_per_click)],
        ],
    },
    {
        key: 'checkout', title: 'Checkout e pagamento', icon: ShoppingCart,
        rows: [
            ['Checkouts iniciados', num(props.summary.checkouts_form_started)],
            ['Pedidos enviados', num(props.summary.checkouts_started)],
            ['PIX gerados', num(props.summary.pix_created)],
            ['PIX pagos (conversão)', pct(props.summary.pix_conversion_rate)],
            ['Cartão aprovado', pct(props.summary.card_approval_rate)],
            ['Pagamentos recusados', num(props.summary.payments_refused)],
        ],
    },
    {
        key: 'dinheiro', title: 'Dinheiro', icon: CircleDollarSign,
        rows: [
            ['Receita bruta', money(props.summary.gross_revenue)],
            ['Receita líquida', money(props.summary.net_revenue)],
            ['Ticket médio', money(props.summary.avg_ticket)],
            ['Tempo até a compra', formatSeconds(props.summary.avg_seconds_to_convert)],
        ],
    },
]);

const funnelSteps = computed(() => {
    const steps = props.funnel?.steps || [];
    return steps.map((st) => ({ ...st, width: Math.max(2, Math.min(100, Number(st.percent_of_first) || 0)) }));
});

function onProductChange(e) {
    const path = '/metricas';
    const q = { period: props.period, ...props.filters };
    const val = e.target.value;
    if (val) q.product_id = val;
    else delete q.product_id;
    if (props.period === 'personalizado') {
        q.date_from = props.date_from;
        q.date_to = props.date_to;
    }
    router.get(path, q, { preserveState: false });
}
</script>

<template>
    <div :class="pageClass">
        <div class="rounded-2xl border border-zinc-200 bg-white p-4 shadow-sm sm:p-6 dark:border-zinc-700 dark:bg-zinc-900/60">
            <h1 class="text-lg font-semibold text-zinc-900 sm:text-xl dark:text-white">Métricas e Tracking</h1>
            <p class="mt-1 hidden text-sm text-zinc-600 sm:block dark:text-zinc-400">De onde vêm seus visitantes, quantos compram e quanto isso rende.</p>
        </div>

        <div class="mt-4 space-y-4 sm:space-y-6">
            <MetricsNav
                :tab="tab"
                :period="period"
                :date_from="date_from"
                :date_to="date_to"
                :filters="filters"
            >
                <template #filters>
                    <select
                        class="rounded-lg border border-zinc-200 bg-white px-3 py-1.5 text-xs dark:border-zinc-700 dark:bg-zinc-900"
                        :value="filters.product_id || ''"
                        @change="onProductChange"
                    >
                        <option value="">Todos os produtos</option>
                        <option v-for="p in products" :key="p.id" :value="p.id">{{ p.name }}</option>
                    </select>
                </template>
            </MetricsNav>

            <div class="grid grid-cols-2 gap-2 sm:gap-3 lg:grid-cols-4" data-testid="metrics-highlights">
                <div v-for="k in highlights" :key="k.key" class="flex flex-col gap-1 rounded-2xl border border-zinc-200 bg-white p-3 shadow-sm sm:p-4 dark:border-zinc-700 dark:bg-zinc-900/70">
                    <span class="flex items-center gap-1.5 text-xs font-medium text-zinc-500 dark:text-zinc-400">
                        <component :is="k.icon" class="h-4 w-4 shrink-0" :class="k.tone" aria-hidden="true" />
                        {{ k.label }}
                    </span>
                    <span class="text-xl font-semibold tabular-nums text-zinc-900 sm:text-2xl dark:text-white">{{ k.value }}</span>
                </div>
            </div>

            <div class="grid gap-3 sm:gap-4 lg:grid-cols-3" data-testid="metrics-groups">
                <section v-for="g in groups" :key="g.key" class="rounded-2xl border border-zinc-200 bg-white p-4 shadow-sm dark:border-zinc-700 dark:bg-zinc-900/70">
                    <h3 class="mb-2 flex items-center gap-2 text-sm font-semibold text-zinc-900 dark:text-white">
                        <component :is="g.icon" class="h-4 w-4 text-zinc-400" aria-hidden="true" /> {{ g.title }}
                    </h3>
                    <dl class="divide-y divide-zinc-100 dark:divide-zinc-800">
                        <div v-for="r in g.rows" :key="r[0]" class="flex items-center justify-between gap-3 py-2 text-sm">
                            <dt class="text-zinc-600 dark:text-zinc-400">{{ r[0] }}</dt>
                            <dd class="font-semibold tabular-nums text-zinc-900 dark:text-white">{{ r[1] }}</dd>
                        </div>
                    </dl>
                </section>
            </div>

            <div class="grid gap-4 lg:grid-cols-2">
                <div class="rounded-2xl border border-zinc-200 bg-white p-4 shadow-sm dark:border-zinc-700 dark:bg-zinc-900/70">
                    <h3 class="mb-3 text-sm font-semibold text-zinc-900 dark:text-white">Visitantes, cliques e conversões</h3>
                    <VueApexCharts :key="`visitors-${period}`" type="area" height="280" :options="chartOpts" :series="seriesVisitors" />
                </div>
                <div class="rounded-2xl border border-zinc-200 bg-white p-4 shadow-sm dark:border-zinc-700 dark:bg-zinc-900/70">
                    <h3 class="mb-3 text-sm font-semibold text-zinc-900 dark:text-white">Receita e PIX gerados</h3>
                    <VueApexCharts :key="`revenue-${period}`" type="area" height="280" :options="revenueOpts" :series="seriesRevenue" />
                </div>
            </div>

            <div class="grid gap-4 lg:grid-cols-3">
                <div class="rounded-2xl border border-zinc-200 bg-white p-4 shadow-sm dark:border-zinc-700 dark:bg-zinc-900/70">
                    <h3 class="mb-3 text-sm font-semibold text-zinc-900 dark:text-white">Funil</h3>
                    <ul class="space-y-3">
                        <li v-for="step in funnelSteps" :key="step.key" class="text-sm">
                            <div class="mb-1 flex items-center justify-between gap-2">
                                <span class="text-zinc-700 dark:text-zinc-200">{{ step.label }}</span>
                                <span class="font-semibold tabular-nums text-zinc-900 dark:text-white">
                                    {{ num(step.value) }}
                                    <span class="ml-1 text-xs font-normal text-zinc-500">{{ step.percent_of_first }}%</span>
                                </span>
                            </div>
                            <div class="h-2 overflow-hidden rounded-full bg-zinc-100 dark:bg-zinc-800">
                                <div class="h-full rounded-full bg-[var(--color-primary)]" :style="{ width: step.width + '%' }" />
                            </div>
                        </li>
                        <li v-if="!funnelSteps.length" class="text-zinc-500">Sem dados no período.</li>
                    </ul>
                </div>
                <div class="rounded-2xl border border-zinc-200 bg-white p-4 shadow-sm dark:border-zinc-700 dark:bg-zinc-900/70">
                    <h3 class="mb-3 text-sm font-semibold text-zinc-900 dark:text-white">Por dispositivo</h3>
                    <VueApexCharts
                        v-if="by_device.length"
                        type="donut"
                        height="260"
                        :options="deviceOpts"
                        :series="by_device.map((r) => r.total)"
                    />
                    <p v-else class="text-sm text-zinc-500">Sem vendas no período.</p>
                </div>
                <div class="rounded-2xl border border-zinc-200 bg-white p-4 shadow-sm dark:border-zinc-700 dark:bg-zinc-900/70">
                    <h3 class="mb-3 text-sm font-semibold text-zinc-900 dark:text-white">Top países</h3>
                    <ul class="space-y-2">
                        <li v-for="row in by_country.slice(0, 8)" :key="row.label" class="flex justify-between text-sm">
                            <span>{{ row.label }}</span>
                            <span class="font-medium">{{ row.total }} · {{ money(row.revenue) }}</span>
                        </li>
                        <li v-if="!by_country.length" class="text-zinc-500">Sem dados.</li>
                    </ul>
                </div>
            </div>

            <div class="grid gap-4 lg:grid-cols-2">
                <div class="overflow-hidden rounded-2xl border border-zinc-200 bg-white shadow-sm dark:border-zinc-700 dark:bg-zinc-900/70">
                    <div class="border-b border-zinc-200 px-4 py-3 text-sm font-semibold dark:border-zinc-700">Top fontes</div>
                    <div class="overflow-x-auto">
                        <table class="min-w-full text-left text-sm">
                            <thead class="bg-zinc-50 text-xs uppercase text-zinc-500 dark:bg-zinc-800/80">
                                <tr>
                                    <th class="px-3 py-2">Fonte</th>
                                    <th class="px-3 py-2">Visit.</th>
                                    <th class="px-3 py-2">Conv.</th>
                                    <th class="px-3 py-2">Receita</th>
                                </tr>
                            </thead>
                            <tbody>
                                <tr v-for="r in by_source" :key="r.key" class="border-t border-zinc-100 dark:border-zinc-800">
                                    <td class="px-3 py-2">{{ r.label }}</td>
                                    <td class="px-3 py-2">{{ r.visitors }}</td>
                                    <td class="px-3 py-2">{{ r.approved }} ({{ r.conversion_rate }}%)</td>
                                    <td class="px-3 py-2">{{ money(r.revenue) }}</td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </div>
                <div class="overflow-hidden rounded-2xl border border-zinc-200 bg-white shadow-sm dark:border-zinc-700 dark:bg-zinc-900/70">
                    <div class="border-b border-zinc-200 px-4 py-3 text-sm font-semibold dark:border-zinc-700">Top campanhas</div>
                    <div class="overflow-x-auto">
                        <table class="min-w-full text-left text-sm">
                            <thead class="bg-zinc-50 text-xs uppercase text-zinc-500 dark:bg-zinc-800/80">
                                <tr>
                                    <th class="px-3 py-2">Campanha</th>
                                    <th class="px-3 py-2">Visit.</th>
                                    <th class="px-3 py-2">Conv.</th>
                                    <th class="px-3 py-2">Receita</th>
                                </tr>
                            </thead>
                            <tbody>
                                <tr v-for="r in by_campaign" :key="r.key" class="border-t border-zinc-100 dark:border-zinc-800">
                                    <td class="px-3 py-2">{{ r.label }}</td>
                                    <td class="px-3 py-2">{{ r.visitors }}</td>
                                    <td class="px-3 py-2">{{ r.approved }} ({{ r.conversion_rate }}%)</td>
                                    <td class="px-3 py-2">{{ money(r.revenue) }}</td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>
    </div>
</template>
