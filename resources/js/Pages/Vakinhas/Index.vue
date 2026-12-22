<script setup>
import { computed, ref } from 'vue';
import { Link, router, usePage } from '@inertiajs/vue3';
import LayoutInfoprodutor from '@/Layouts/LayoutInfoprodutor.vue';
import Button from '@/components/ui/Button.vue';
import AuroraPageHeader from '@/components/aurora/AuroraPageHeader.vue';
import AuroraPageSection from '@/components/aurora/AuroraPageSection.vue';
import { copyTextToClipboard } from '@/lib/copyText';
import { HeartHandshake, Plus } from 'lucide-vue-next';

defineOptions({ layout: LayoutInfoprodutor });

const props = defineProps({
    campaigns: { type: Array, default: () => [] },
});

const page = usePage();
const copiedId = ref(null);

function formatBRL(value) {
    return new Intl.NumberFormat('pt-BR', { style: 'currency', currency: 'BRL' }).format(Number(value) || 0);
}

function openDetails(campaign) {
    router.visit(`/vakinhas/${campaign.id}`);
}

function downloadFile(url) {
    window.location.href = url;
}

async function copyLink(campaign) {
    const ok = await copyTextToClipboard(campaign.public_url);
    if (ok) {
        copiedId.value = campaign.id;
        setTimeout(() => {
            if (copiedId.value === campaign.id) copiedId.value = null;
        }, 2000);
    }
}

const empty = computed(() => !props.campaigns.length);
</script>

<template>
    <div class="space-y-6">
        <AuroraPageHeader title="Vakinhas" subtitle="Crie ações de doação e compartilhe o link para receber via PIX." />

        <p
            v-if="page.props.flash?.success"
            class="rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-800 dark:border-emerald-800 dark:bg-emerald-950/40 dark:text-emerald-200"
        >
            {{ page.props.flash.success }}
        </p>

        <AuroraPageSection>
            <div class="mb-4 flex flex-wrap items-center justify-between gap-3">
                <p class="text-sm text-zinc-500">{{ campaigns.length }} ação{{ campaigns.length === 1 ? '' : 'ões' }}</p>
                <Link href="/vakinhas/criar">
                    <Button type="button">
                        <Plus class="h-4 w-4" />
                        Nova Vakinha
                    </Button>
                </Link>
            </div>

            <div v-if="empty" class="rounded-2xl border border-dashed border-zinc-300 bg-white px-6 py-16 text-center dark:border-zinc-700 dark:bg-zinc-900">
                <HeartHandshake class="mx-auto h-10 w-10 text-zinc-400" />
                <p class="mt-3 font-medium text-zinc-800 dark:text-zinc-100">Nenhuma Vakinha ainda</p>
                <p class="mt-1 text-sm text-zinc-500">Crie a primeira ação em três passos: nome, história e imagem.</p>
                <Link href="/vakinhas/criar" class="mt-4 inline-flex">
                    <Button type="button">Criar Vakinha</Button>
                </Link>
            </div>

            <div v-else class="grid gap-4 sm:grid-cols-2 xl:grid-cols-3">
                <article
                    v-for="campaign in campaigns"
                    :key="campaign.id"
                    class="overflow-hidden rounded-2xl border border-zinc-200 bg-white shadow-sm dark:border-zinc-700 dark:bg-zinc-900"
                >
                    <Link :href="`/vakinhas/${campaign.id}`" class="block">
                        <div class="aspect-[16/9] bg-zinc-100 dark:bg-zinc-800">
                            <img
                                v-if="campaign.image_url"
                                :src="campaign.image_url"
                                :alt="campaign.title"
                                class="h-full w-full object-cover"
                            />
                        </div>
                        <div class="space-y-2 p-4">
                            <div class="flex items-start justify-between gap-2">
                                <h2 class="line-clamp-2 font-semibold text-zinc-900 dark:text-white">{{ campaign.title }}</h2>
                                <span class="shrink-0 rounded-full bg-zinc-100 px-2 py-0.5 text-[11px] font-medium text-zinc-600 dark:bg-zinc-800 dark:text-zinc-300">
                                    {{ campaign.status_label }}
                                </span>
                            </div>
                            <p class="text-sm text-zinc-600 dark:text-zinc-300">
                                Arrecadado {{ formatBRL(campaign.raised_amount) }}
                                <span v-if="campaign.goal_amount"> de {{ formatBRL(campaign.goal_amount) }}</span>
                            </p>
                            <p class="text-xs text-zinc-500">{{ campaign.donations_count }} {{ campaign.donations_count === 1 ? 'doação' : 'doações' }}</p>
                        </div>
                    </Link>
                    <div class="flex flex-wrap gap-2 border-t border-zinc-100 px-4 py-3 dark:border-zinc-800">
                        <Button type="button" class="min-w-[7rem] flex-1" @click="openDetails(campaign)">Detalhes</Button>
                        <Button type="button" variant="secondary" class="min-w-[7rem] flex-1" @click="copyLink(campaign)">
                            {{ copiedId === campaign.id ? 'Link copiado' : 'Copiar link' }}
                        </Button>
                        <Button type="button" variant="secondary" class="min-w-[7rem] flex-1" @click="router.visit(`/vakinhas/${campaign.id}/editar`)">Editar</Button>
                        <Button type="button" variant="secondary" class="min-w-[7rem] flex-1" @click="downloadFile(`/vakinhas/${campaign.id}/doadores.csv`)">Exportar doadores</Button>
                        <Button type="button" variant="secondary" class="min-w-[7rem] flex-1" @click="downloadFile(`/vakinhas/${campaign.id}/relatorio.csv`)">Exportar relatório</Button>
                    </div>
                </article>
            </div>
        </AuroraPageSection>
    </div>
</template>
