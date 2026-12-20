<script setup>
import { ref, watch } from 'vue';
import { Link, router, usePage } from '@inertiajs/vue3';
import LayoutPlatform from '@/Layouts/LayoutPlatform.vue';
import Button from '@/components/ui/Button.vue';

defineOptions({ layout: LayoutPlatform });

const props = defineProps({
    campaigns: { type: Object, required: true },
    filters: { type: Object, default: () => ({ q: '', status: 'all' }) },
});

const page = usePage();
const q = ref(props.filters?.q ?? '');
const status = ref(props.filters?.status ?? 'all');

watch(
    () => props.filters,
    (f) => {
        q.value = f?.q ?? '';
        status.value = f?.status ?? 'all';
    },
    { deep: true }
);

function formatBRL(value) {
    return new Intl.NumberFormat('pt-BR', { style: 'currency', currency: 'BRL' }).format(Number(value) || 0);
}

function applyFilters() {
    router.get('/plataforma/vakinhas', { q: q.value || undefined, status: status.value }, { preserveState: true, replace: true });
}

function setStatus(campaign, next) {
    router.post(`/plataforma/vakinhas/${campaign.id}/status`, { status: next }, { preserveScroll: true });
}
</script>

<template>
    <div class="space-y-6">
        <div>
            <h1 class="text-2xl font-semibold text-zinc-900 dark:text-white">Vakinha</h1>
            <p class="mt-1 text-sm text-zinc-500">Ações ativas, arrecadação e infoprodutores.</p>
        </div>

        <p
            v-if="page.props.flash?.success"
            class="rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-800"
        >
            {{ page.props.flash.success }}
        </p>

        <form class="flex flex-wrap gap-3" @submit.prevent="applyFilters">
            <input v-model="q" placeholder="Buscar ação ou infoprodutor" class="w-full max-w-sm rounded-lg border border-zinc-300 px-3 py-2 text-sm dark:border-zinc-600 dark:bg-zinc-800" />
            <select v-model="status" class="rounded-lg border border-zinc-300 px-3 py-2 text-sm dark:border-zinc-600 dark:bg-zinc-800" @change="applyFilters">
                <option value="all">Todas</option>
                <option value="active">Ativas</option>
                <option value="paused">Pausadas</option>
                <option value="closed">Encerradas</option>
            </select>
            <Button type="submit">Buscar</Button>
        </form>

        <div class="overflow-x-auto rounded-2xl border border-zinc-200 bg-white dark:border-zinc-700 dark:bg-zinc-900">
            <table class="min-w-full text-sm">
                <thead class="bg-zinc-50 text-left text-xs uppercase text-zinc-500 dark:bg-zinc-800">
                    <tr>
                        <th class="px-4 py-3">Ação</th>
                        <th class="px-4 py-3">Infoprodutor</th>
                        <th class="px-4 py-3">Arrecadado</th>
                        <th class="px-4 py-3">Status</th>
                        <th class="px-4 py-3">Ações</th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="campaign in campaigns.data" :key="campaign.id" class="border-t border-zinc-100 dark:border-zinc-800">
                        <td class="px-4 py-3">
                            <div class="font-medium">{{ campaign.title }}</div>
                            <a :href="campaign.public_url" target="_blank" class="text-xs text-[var(--color-primary)] hover:underline">{{ campaign.public_url }}</a>
                        </td>
                        <td class="px-4 py-3">
                            <Link v-if="campaign.seller_id" :href="`/plataforma/usuarios/${campaign.seller_id}`" class="font-medium hover:underline">
                                {{ campaign.seller_name }}
                            </Link>
                            <div class="text-xs text-zinc-500">{{ campaign.seller_email }}</div>
                        </td>
                        <td class="px-4 py-3">
                            <div>{{ formatBRL(campaign.raised_amount) }}</div>
                            <div class="text-xs text-zinc-500">
                                {{ campaign.donations_count }} doações
                                <span v-if="campaign.goal_amount"> · meta {{ formatBRL(campaign.goal_amount) }}</span>
                            </div>
                        </td>
                        <td class="px-4 py-3">{{ campaign.status_label }}</td>
                        <td class="px-4 py-3">
                            <div class="flex flex-wrap gap-2">
                                <Link :href="`/plataforma/vakinhas/${campaign.id}`" class="text-xs font-medium text-[var(--color-primary)] underline">Ver detalhes</Link>
                                <button v-if="campaign.status !== 'paused'" type="button" class="text-xs text-zinc-600 underline" @click="setStatus(campaign, 'paused')">Pausar</button>
                                <button v-if="campaign.status !== 'active'" type="button" class="text-xs text-zinc-600 underline" @click="setStatus(campaign, 'active')">Reativar</button>
                                <button v-if="campaign.status !== 'closed'" type="button" class="text-xs text-zinc-600 underline" @click="setStatus(campaign, 'closed')">Encerrar</button>
                            </div>
                        </td>
                    </tr>
                    <tr v-if="!campaigns.data?.length">
                        <td colspan="5" class="px-4 py-8 text-center text-zinc-500">Nenhuma Vakinha encontrada.</td>
                    </tr>
                </tbody>
            </table>
        </div>
    </div>
</template>
