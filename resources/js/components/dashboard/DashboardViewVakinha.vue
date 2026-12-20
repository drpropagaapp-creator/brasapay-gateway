<script setup>
import { computed } from 'vue';
import VueApexCharts from 'vue3-apexcharts';
import DashboardPeriodToolbar from '@/components/dashboard/DashboardPeriodToolbar.vue';
import DashboardCustomPeriodForm from '@/components/dashboard/DashboardCustomPeriodForm.vue';

const props = defineProps({
    period: { type: String, required: true },
    periodOptions: { type: Array, required: true },
    valuesVisible: { type: Boolean, required: true },
    chartGranularity: { type: String, default: 'day' },
    dashboard: { type: Object, required: true },
    displayCurrency: { type: Function, required: true },
    displayNumber: { type: Function, required: true },
    isDarkMode: { type: Boolean, default: false },
});

const emit = defineEmits(['update:period', 'toggle-values']);

function formatBRL(value) {
    return new Intl.NumberFormat('pt-BR', { style: 'currency', currency: 'BRL' }).format(Number(value) || 0);
}

function chartCategory(point) {
    if (props.chartGranularity === 'hour') {
        return `${Number(point.data)}h`;
    }
    const parts = String(point.data || '').split('-');
    if (props.chartGranularity === 'month' && parts.length >= 2) {
        return `${parts[1]}/${parts[0]}`;
    }
    const day = parts[2];
    const month = parts[1];
    return day && month ? `${day}/${month}` : point.data;
}

function formatDate(value) {
    if (!value) return '—';
    return new Date(value).toLocaleString('pt-BR');
}

const chart = computed(() => props.dashboard?.grafico ?? []);

const chartSeries = computed(() => [
    {
        name: 'Doações',
        data: props.valuesVisible ? chart.value.map((point) => point.total) : chart.value.map(() => 0),
    },
]);

const chartOptions = computed(() => ({
    chart: {
        type: 'area',
        toolbar: { show: false },
        zoom: { enabled: false },
        fontFamily: 'inherit',
    },
    colors: ['var(--color-primary)'],
    dataLabels: { enabled: false },
    stroke: { curve: 'smooth', width: 2.5 },
    fill: {
        type: 'gradient',
        gradient: { shadeIntensity: 0.3, opacityFrom: 0.45, opacityTo: 0.08 },
    },
    xaxis: {
        categories: chart.value.map((point) => chartCategory(point)),
        labels: { style: { colors: '#71717a', fontSize: '12px' } },
    },
    yaxis: {
        labels: {
            style: { colors: '#71717a', fontSize: '12px' },
            formatter: (value) => formatBRL(value),
        },
    },
    grid: { borderColor: '#e4e4e7', strokeDashArray: 4 },
    tooltip: {
        theme: props.isDarkMode ? 'dark' : 'light',
        y: { formatter: (value) => (props.valuesVisible ? formatBRL(value) : '••••••') },
    },
}));
</script>

<template>
    <div class="space-y-6">
        <div class="flex flex-col gap-4 sm:flex-row sm:items-start sm:justify-between">
            <div>
                <h1 class="text-2xl font-bold tracking-tight text-zinc-900 dark:text-white">Dashboard</h1>
                <p class="mt-1 text-sm text-zinc-500 dark:text-zinc-400">Resultado das doações das suas Vakinhas no período.</p>
            </div>
            <DashboardPeriodToolbar
                :period="period"
                :period-options="periodOptions"
                :values-visible="valuesVisible"
                @update:period="emit('update:period', $event)"
                @toggle-values="emit('toggle-values')"
            />
        </div>

        <DashboardCustomPeriodForm v-if="period === 'personalizado'" />

        <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
            <div class="rounded-2xl border border-zinc-200 bg-white p-5 dark:border-zinc-700 dark:bg-zinc-800">
                <p class="text-sm text-zinc-500 dark:text-zinc-400">Total arrecadado</p>
                <p class="mt-2 text-2xl font-bold text-zinc-900 dark:text-white">{{ displayCurrency(dashboard.total_arrecadado) }}</p>
                <p class="mt-1 text-xs text-zinc-500">{{ displayNumber(dashboard.quantidade_pagas) }} doação(ões) paga(s)</p>
            </div>
            <div class="rounded-2xl border border-zinc-200 bg-white p-5 dark:border-zinc-700 dark:bg-zinc-800">
                <p class="text-sm text-zinc-500 dark:text-zinc-400">Doações não pagas</p>
                <p class="mt-2 text-2xl font-bold text-zinc-900 dark:text-white">{{ displayCurrency(dashboard.doacoes_nao_pagas) }}</p>
                <p class="mt-1 text-xs text-zinc-500">{{ displayNumber(dashboard.quantidade_nao_pagas) }} gerada(s) e ainda não paga(s)</p>
            </div>
            <div class="rounded-2xl border border-zinc-200 bg-white p-5 dark:border-zinc-700 dark:bg-zinc-800">
                <p class="text-sm text-zinc-500 dark:text-zinc-400">Efetividade</p>
                <p class="mt-2 text-2xl font-bold text-zinc-900 dark:text-white">{{ displayNumber(dashboard.efetividade) }}%</p>
                <p class="mt-1 text-xs text-zinc-500">{{ displayNumber(dashboard.quantidade_pagas) }} pagas de {{ displayNumber(dashboard.quantidade_geradas) }} geradas</p>
            </div>
            <div class="rounded-2xl border border-zinc-200 bg-white p-5 dark:border-zinc-700 dark:bg-zinc-800">
                <p class="text-sm text-zinc-500 dark:text-zinc-400">Maior doador</p>
                <p class="mt-2 text-lg font-bold text-zinc-900 dark:text-white">{{ dashboard.maior_doador?.nome || '—' }}</p>
                <p class="mt-1 text-sm text-zinc-600 dark:text-zinc-300">
                    {{ dashboard.maior_doador ? displayCurrency(dashboard.maior_doador.valor) : '—' }}
                </p>
                <p v-if="dashboard.maior_doador" class="mt-1 text-xs text-zinc-500">
                    {{ displayNumber(dashboard.maior_doador.quantidade) }} doação(ões)
                </p>
            </div>
        </div>

        <div class="rounded-2xl border border-zinc-200 bg-white p-5 dark:border-zinc-700 dark:bg-zinc-800">
            <h2 class="text-sm font-semibold text-zinc-900 dark:text-white">Doações no período</h2>
            <div v-if="chart.length" class="mt-4">
                <VueApexCharts type="area" height="280" :options="chartOptions" :series="chartSeries" />
            </div>
            <p v-else class="mt-6 text-sm text-zinc-500">Nenhuma doação paga no período.</p>
        </div>

        <div class="rounded-2xl border border-zinc-200 bg-white p-5 dark:border-zinc-700 dark:bg-zinc-800">
            <h2 class="text-sm font-semibold text-zinc-900 dark:text-white">Maiores doações</h2>
            <p v-if="!(dashboard.maiores_doacoes || []).length" class="mt-4 text-sm text-zinc-500">Nenhuma doação paga no período.</p>
            <ul v-else class="mt-4 divide-y divide-zinc-100 dark:divide-zinc-700">
                <li
                    v-for="item in dashboard.maiores_doacoes"
                    :key="item.id"
                    class="flex items-center justify-between gap-3 py-3"
                >
                    <div class="min-w-0">
                        <p class="truncate text-sm font-medium text-zinc-900 dark:text-white">{{ item.nome }}</p>
                        <p class="truncate text-xs text-zinc-500">{{ item.vakinha }} · {{ formatDate(item.created_at) }}</p>
                    </div>
                    <p class="shrink-0 text-sm font-semibold text-zinc-900 dark:text-white">{{ displayCurrency(item.valor) }}</p>
                </li>
            </ul>
        </div>
    </div>
</template>
