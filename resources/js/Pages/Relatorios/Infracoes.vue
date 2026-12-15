<script setup>
import { computed, onMounted, ref, watch } from 'vue';
import { Link, router } from '@inertiajs/vue3';
import VueApexCharts from 'vue3-apexcharts';
import LayoutInfoprodutor from '@/Layouts/LayoutInfoprodutor.vue';
import AuroraPageHeader from '@/components/aurora/AuroraPageHeader.vue';
import AuroraPageSection from '@/components/aurora/AuroraPageSection.vue';
import { useI18n } from '@/composables/useI18n';
import { usePanelThemeClasses } from '@/composables/usePanelThemeClasses';
import { Download, ShieldAlert, ShieldCheck, ShieldX, Scale } from 'lucide-vue-next';

defineOptions({ layout: LayoutInfoprodutor });

const { t } = useI18n();
const { pageClass, btnSecondary, statCard, statCardLabel, statCardValue, tablePanel, filterPanelClass, innerPanelClass } =
    usePanelThemeClasses();

const props = defineProps({
    year: { type: Number, required: true },
    gateway: { type: String, default: null },
    years: { type: Array, default: () => [] },
    acquirers: { type: Array, default: () => [] },
    summary: { type: Object, required: true },
    months: { type: Array, default: () => [] },
});

const selectedYear = ref(props.year);
const selectedGateway = ref(props.gateway || '');
const isDarkMode = ref(false);

onMounted(() => {
    isDarkMode.value = document.documentElement.classList.contains('dark');
});

watch(
    () => [props.year, props.gateway],
    () => {
        selectedYear.value = props.year;
        selectedGateway.value = props.gateway || '';
    },
);

function applyFilters() {
    router.get(
        '/relatorios/infracoes',
        {
            year: selectedYear.value,
            gateway: selectedGateway.value || undefined,
        },
        { preserveState: true, preserveScroll: true, replace: true },
    );
}

const exportHref = computed(() => {
    const params = new URLSearchParams({ year: String(selectedYear.value) });
    if (selectedGateway.value) {
        params.set('gateway', selectedGateway.value);
    }
    return `/relatorios/infracoes/export?${params.toString()}`;
});

function formatPercent(value) {
    return `${Number(value || 0).toLocaleString('pt-BR', {
        minimumFractionDigits: 2,
        maximumFractionDigits: 2,
    })}%`;
}

function formatBRLFromCents(cents) {
    return (Number(cents || 0) / 100).toLocaleString('pt-BR', { style: 'currency', currency: 'BRL' });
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
    <div :class="pageClass">
        <AuroraPageHeader
            :title="t('reports.infractions', 'Infrações')"
            :subtitle="t('reports.infractions_subtitle', 'MEDs da sua conta, de todas as adquirentes.')"
        />

        <AuroraPageSection>
            <div class="flex flex-wrap items-end justify-between gap-3" :class="filterPanelClass">
                <div class="flex flex-wrap items-end gap-3">
                    <div>
                        <label class="mb-1 block text-xs font-medium uppercase tracking-wide text-zinc-500 dark:text-zinc-400" for="infracoes-ano">
                            Ano
                        </label>
                        <select
                            id="infracoes-ano"
                            v-model="selectedYear"
                            class="rounded-lg border border-zinc-200 bg-white px-3 py-2 text-sm text-zinc-900 dark:border-zinc-600 dark:bg-zinc-900 dark:text-white"
                            @change="applyFilters"
                        >
                            <option v-for="option in years" :key="option" :value="option">{{ option }}</option>
                        </select>
                    </div>
                    <div>
                        <label class="mb-1 block text-xs font-medium uppercase tracking-wide text-zinc-500 dark:text-zinc-400" for="infracoes-fonte">
                            Adquirente
                        </label>
                        <select
                            id="infracoes-fonte"
                            v-model="selectedGateway"
                            class="rounded-lg border border-zinc-200 bg-white px-3 py-2 text-sm text-zinc-900 dark:border-zinc-600 dark:bg-zinc-900 dark:text-white"
                            @change="applyFilters"
                        >
                            <option value="">Todas</option>
                            <option v-for="acquirer in acquirers" :key="acquirer.slug" :value="acquirer.slug">
                                {{ acquirer.name }}
                            </option>
                        </select>
                    </div>
                </div>
                <div class="flex flex-wrap items-center gap-2">
                    <Link href="/vendas/disputas" :class="[btnSecondary, 'shrink-0']">
                        Ver disputas
                    </Link>
                    <a :href="exportHref" :class="[btnSecondary, 'shrink-0']">
                        <Download class="h-4 w-4 shrink-0" aria-hidden="true" />
                        Exportar CSV
                    </a>
                </div>
            </div>
        </AuroraPageSection>

        <AuroraPageSection>
            <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
                <div :class="statCard">
                    <div :class="statCardLabel">
                        <ShieldAlert class="h-5 w-5 text-[var(--color-primary)]" aria-hidden="true" />
                        <span>MEDs recebidos</span>
                    </div>
                    <p :class="statCardValue">{{ summary.recebidos }}</p>
                    <p class="mt-1 text-xs aurora-fg-muted">
                        {{ summary.pendentes }} aguardando decisão
                        <span v-if="summary.retido_cents > 0"> · {{ formatBRLFromCents(summary.retido_cents) }} retidos</span>
                    </p>
                </div>
                <div :class="statCard">
                    <div :class="statCardLabel">
                        <ShieldCheck class="h-5 w-5 text-emerald-600" aria-hidden="true" />
                        <span>MEDs ganhos</span>
                    </div>
                    <p :class="statCardValue">{{ summary.ganhos }}</p>
                </div>
                <div :class="statCard">
                    <div :class="statCardLabel">
                        <ShieldX class="h-5 w-5 text-red-600" aria-hidden="true" />
                        <span>MEDs perdidos</span>
                    </div>
                    <p :class="statCardValue">{{ summary.perdidos }}</p>
                </div>
                <div :class="statCard">
                    <div :class="statCardLabel">
                        <Scale class="h-5 w-5 text-[var(--color-primary)]" aria-hidden="true" />
                        <span>Percentual MED</span>
                    </div>
                    <p :class="statCardValue">{{ formatPercent(summary.percentual) }}</p>
                    <p class="mt-1 text-xs aurora-fg-muted">
                        {{ summary.processadas }} transações processadas
                    </p>
                </div>
            </div>
        </AuroraPageSection>

        <AuroraPageSection>
            <div :class="innerPanelClass">
                <h2 class="text-sm font-semibold text-zinc-900 dark:text-white">Infrações por mês</h2>
                <div class="mt-4 min-h-[280px]">
                    <VueApexCharts
                        v-if="hasChart"
                        type="bar"
                        height="280"
                        :options="chartOptions"
                        :series="chartSeries"
                    />
                    <p v-else class="flex h-[280px] items-center justify-center text-sm text-zinc-500 dark:text-zinc-400">
                        Nenhuma infração neste ano
                    </p>
                </div>
            </div>
        </AuroraPageSection>

        <AuroraPageSection>
            <div class="overflow-x-auto" :class="tablePanel">
                <table class="min-w-full divide-y divide-zinc-200 dark:divide-zinc-700">
                    <thead class="bg-zinc-100/80 dark:bg-zinc-800/80">
                        <tr>
                            <th class="px-4 py-2 text-left text-xs font-medium uppercase text-zinc-500 dark:text-zinc-400">Mês</th>
                            <th class="px-4 py-2 text-right text-xs font-medium uppercase text-zinc-500 dark:text-zinc-400">Pago</th>
                            <th class="px-4 py-2 text-right text-xs font-medium uppercase text-zinc-500 dark:text-zinc-400">Cancelado</th>
                            <th class="px-4 py-2 text-right text-xs font-medium uppercase text-zinc-500 dark:text-zinc-400">Recebidos</th>
                            <th class="px-4 py-2 text-right text-xs font-medium uppercase text-zinc-500 dark:text-zinc-400">Ganhos</th>
                            <th class="px-4 py-2 text-right text-xs font-medium uppercase text-zinc-500 dark:text-zinc-400">Perdidos</th>
                            <th class="px-4 py-2 text-right text-xs font-medium uppercase text-zinc-500 dark:text-zinc-400">Pendentes</th>
                            <th class="px-4 py-2 text-right text-xs font-medium uppercase text-zinc-500 dark:text-zinc-400">Canceladas</th>
                            <th class="px-4 py-2 text-right text-xs font-medium uppercase text-zinc-500 dark:text-zinc-400">Processadas</th>
                            <th class="px-4 py-2 text-right text-xs font-medium uppercase text-zinc-500 dark:text-zinc-400">% MED</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-zinc-200 dark:divide-zinc-700">
                        <tr v-for="month in months" :key="month.month" class="bg-white dark:bg-zinc-800/60">
                            <td class="px-4 py-3 text-sm font-medium text-zinc-900 dark:text-zinc-100">{{ month.label }}</td>
                            <td class="px-4 py-3 text-right text-sm text-zinc-700 dark:text-zinc-300">{{ month.pago }}</td>
                            <td class="px-4 py-3 text-right text-sm text-zinc-700 dark:text-zinc-300">{{ month.cancelado }}</td>
                            <td class="px-4 py-3 text-right text-sm text-zinc-700 dark:text-zinc-300">{{ month.recebidos }}</td>
                            <td class="px-4 py-3 text-right text-sm text-emerald-700 dark:text-emerald-300">{{ month.ganhos }}</td>
                            <td class="px-4 py-3 text-right text-sm text-red-700 dark:text-red-300">{{ month.perdidos }}</td>
                            <td class="px-4 py-3 text-right text-sm text-amber-700 dark:text-amber-300">{{ month.pendentes }}</td>
                            <td class="px-4 py-3 text-right text-sm text-zinc-700 dark:text-zinc-300">{{ month.canceladas }}</td>
                            <td class="px-4 py-3 text-right text-sm text-zinc-700 dark:text-zinc-300">{{ month.processadas }}</td>
                            <td class="px-4 py-3 text-right text-sm text-zinc-700 dark:text-zinc-300">{{ formatPercent(month.percentual) }}</td>
                        </tr>
                    </tbody>
                </table>
            </div>
            <p class="aurora-fg-muted mt-3 text-xs">
                O percentual é a quantidade de MEDs abertos no mês dividida pelas vendas pagas ou canceladas criadas nesse mesmo mês.
                Uma infração pode cair num mês diferente da venda. MED cancelado não entra como perdido.
                A defesa continua em Vendas → Disputas MED.
            </p>
        </AuroraPageSection>
    </div>
</template>
