<script setup>
import { computed, ref } from 'vue';
import { Link, router, usePage } from '@inertiajs/vue3';
import LayoutInfoprodutor from '@/Layouts/LayoutInfoprodutor.vue';
import Button from '@/components/ui/Button.vue';
import AuroraPageHeader from '@/components/aurora/AuroraPageHeader.vue';
import { copyTextToClipboard } from '@/lib/copyText';

defineOptions({ layout: LayoutInfoprodutor });

const props = defineProps({
    campaign: { type: Object, required: true },
    donations: { type: Array, default: () => [] },
});

const page = usePage();
const copied = ref(false);

function formatBRL(value) {
    return new Intl.NumberFormat('pt-BR', { style: 'currency', currency: 'BRL' }).format(Number(value) || 0);
}

function formatDate(value) {
    if (!value) return '—';
    return new Date(value).toLocaleString('pt-BR');
}

async function copyLink() {
    copied.value = await copyTextToClipboard(props.campaign.public_url);
    if (copied.value) setTimeout(() => { copied.value = false; }, 2000);
}

function setStatus(status) {
    router.post(`/vakinhas/${props.campaign.id}/status`, { status }, { preserveScroll: true });
}

const descriptionIsHtml = computed(() => /<\/?[a-z][\s\S]*>/i.test(props.campaign.description || ''));
</script>

<template>
    <div class="space-y-6">
        <AuroraPageHeader :title="campaign.title" :subtitle="campaign.status_label" />

        <p
            v-if="page.props.flash?.success"
            class="rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-800 dark:border-emerald-800 dark:bg-emerald-950/40 dark:text-emerald-200"
        >
            {{ page.props.flash.success }}
        </p>

        <section class="grid gap-4 lg:grid-cols-3">
            <div class="overflow-hidden rounded-2xl border border-zinc-200 bg-white dark:border-zinc-700 dark:bg-zinc-900 lg:col-span-2">
                <img v-if="campaign.image_url" :src="campaign.image_url" :alt="campaign.title" class="max-h-72 w-full object-cover" />
                <div class="space-y-3 p-5">
                    <div v-if="descriptionIsHtml" class="prose prose-zinc max-w-none text-sm leading-relaxed dark:prose-invert" v-html="campaign.description" />
                    <p v-else class="whitespace-pre-wrap text-sm leading-relaxed text-zinc-700 dark:text-zinc-300">{{ campaign.description }}</p>
                    <p class="text-xs text-zinc-500">{{ campaign.public_url }}</p>
                </div>
            </div>
            <div class="space-y-4">
                <div class="rounded-2xl border border-zinc-200 bg-white p-5 dark:border-zinc-700 dark:bg-zinc-900">
                    <p class="text-xs uppercase tracking-wide text-zinc-500">Arrecadado</p>
                    <p class="mt-1 text-2xl font-semibold">{{ formatBRL(campaign.raised_amount) }}</p>
                    <p v-if="campaign.goal_amount" class="text-sm text-zinc-500">Meta {{ formatBRL(campaign.goal_amount) }}</p>
                    <p class="mt-2 text-sm text-zinc-500">{{ campaign.donations_count }} {{ campaign.donations_count === 1 ? 'doação' : 'doações' }}</p>
                </div>
                <div class="flex flex-col gap-2">
                    <Link :href="`/vakinhas/${campaign.id}/compartilhar`">
                        <Button type="button" class="w-full">Compartilhar</Button>
                    </Link>
                    <Button type="button" variant="secondary" @click="copyLink">{{ copied ? 'Link copiado' : 'Copiar link público' }}</Button>
                    <a :href="campaign.public_url" target="_blank" rel="noopener noreferrer">
                        <Button type="button" variant="secondary" class="w-full">Abrir página</Button>
                    </a>
                    <Link :href="`/vakinhas/${campaign.id}/editar`">
                        <Button type="button" variant="secondary" class="w-full">Editar</Button>
                    </Link>
                    <Button v-if="campaign.status === 'active'" type="button" variant="secondary" @click="setStatus('paused')">Pausar</Button>
                    <Button v-if="campaign.status === 'paused'" type="button" variant="secondary" @click="setStatus('active')">Reativar</Button>
                    <Button v-if="campaign.status !== 'closed'" type="button" variant="secondary" @click="setStatus('closed')">Encerrar</Button>
                    <Link href="/vakinhas" class="text-center text-sm text-zinc-500 hover:underline">Voltar</Link>
                </div>
            </div>
        </section>

        <section class="rounded-2xl border border-zinc-200 bg-white p-5 dark:border-zinc-700 dark:bg-zinc-900">
            <h2 class="font-semibold">Doações</h2>
            <p v-if="!donations.length" class="mt-3 text-sm text-zinc-500">Nenhuma doação ainda.</p>
            <div v-else class="mt-3 overflow-x-auto">
                <table class="min-w-full text-sm">
                    <thead class="text-left text-xs uppercase text-zinc-500">
                        <tr>
                            <th class="py-2 pr-4">Apoiador</th>
                            <th class="py-2 pr-4">Valor</th>
                            <th class="py-2 pr-4">Status</th>
                            <th class="py-2">Data</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="item in donations" :key="item.id" class="border-t border-zinc-100 dark:border-zinc-800">
                            <td class="py-2 pr-4">{{ item.name }}</td>
                            <td class="py-2 pr-4">{{ formatBRL(item.amount) }}</td>
                            <td class="py-2 pr-4">{{ item.status }}</td>
                            <td class="py-2">{{ formatDate(item.created_at) }}</td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </section>
    </div>
</template>
