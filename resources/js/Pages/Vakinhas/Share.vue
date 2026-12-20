<script setup>
import { computed, ref } from 'vue';
import { Link } from '@inertiajs/vue3';
import LayoutInfoprodutor from '@/Layouts/LayoutInfoprodutor.vue';
import Button from '@/components/ui/Button.vue';
import AuroraPageHeader from '@/components/aurora/AuroraPageHeader.vue';
import { copyTextToClipboard } from '@/lib/copyText';

defineOptions({ layout: LayoutInfoprodutor });

const props = defineProps({
    campaign: { type: Object, required: true },
});

const audience = ref('familia');
const copiedLink = ref(false);
const copiedMessage = ref(false);

const audiences = [
    { id: 'familia', label: 'Família' },
    { id: 'amigos', label: 'Amigos' },
    { id: 'outros', label: 'Outros' },
];

function formatBRL(value) {
    return new Intl.NumberFormat('pt-BR', { style: 'currency', currency: 'BRL' }).format(Number(value) || 0);
}

const message = computed(() => {
    const title = props.campaign.title;
    const url = props.campaign.public_url;
    if (audience.value === 'amigos') {
        return `Oi! Criei a Vakinha "${title}" e queria muito contar com o apoio de vocês. Se puder contribuir ou compartilhar, significa muito pra mim!\n\n${url}`;
    }
    if (audience.value === 'outros') {
        return `Olá! Estou arrecadando com a Vakinha "${title}". Qualquer ajuda ou compartilhamento faz diferença.\n\n${url}`;
    }
    return `Oi! Criei a Vakinha "${title}" e queria muito contar com o apoio de alguém da família. Se puder contribuir ou compartilhar com outras pessoas, significaria muito pra mim!\n\n${url}`;
});

async function copyLink() {
    copiedLink.value = await copyTextToClipboard(props.campaign.public_url);
    if (copiedLink.value) setTimeout(() => { copiedLink.value = false; }, 2000);
}

async function copyMessage() {
    copiedMessage.value = await copyTextToClipboard(message.value);
    if (copiedMessage.value) setTimeout(() => { copiedMessage.value = false; }, 2000);
}

function shareWhatsApp() {
    window.open(`https://wa.me/?text=${encodeURIComponent(message.value)}`, '_blank', 'noopener');
}

function shareFacebook() {
    window.open(`https://www.facebook.com/sharer/sharer.php?u=${encodeURIComponent(props.campaign.public_url)}`, '_blank', 'noopener');
}

function shareX() {
    window.open(`https://twitter.com/intent/tweet?text=${encodeURIComponent(message.value)}`, '_blank', 'noopener');
}
</script>

<template>
    <div class="mx-auto max-w-2xl space-y-6">
        <AuroraPageHeader title="Sua Vakinha está no ar!" subtitle="Os primeiros apoios quase sempre vêm de quem está perto. Compartilhe agora." />

        <section class="overflow-hidden rounded-2xl border border-zinc-200 bg-white shadow-sm dark:border-zinc-700 dark:bg-zinc-900">
            <div class="flex flex-col gap-4 p-5 sm:flex-row sm:items-center">
                <img
                    v-if="campaign.image_url"
                    :src="campaign.image_url"
                    :alt="campaign.title"
                    class="h-20 w-28 rounded-xl object-cover"
                />
                <div class="min-w-0 flex-1">
                    <h2 class="truncate font-semibold text-zinc-900 dark:text-white">{{ campaign.title }}</h2>
                    <p v-if="campaign.goal_amount" class="text-sm text-zinc-500">Meta: {{ formatBRL(campaign.goal_amount) }}</p>
                    <p v-else class="text-sm text-zinc-500">Sem meta definida</p>
                </div>
                <a :href="campaign.public_url" target="_blank" rel="noopener noreferrer">
                    <Button type="button" variant="secondary">Ver Vakinha</Button>
                </a>
            </div>
        </section>

        <section class="space-y-4 rounded-2xl border border-zinc-200 bg-white p-5 shadow-sm dark:border-zinc-700 dark:bg-zinc-900">
            <h2 class="font-semibold text-zinc-900 dark:text-white">Escolha quem vai te ajudar primeiro</h2>
            <div class="grid grid-cols-3 gap-2">
                <button
                    v-for="item in audiences"
                    :key="item.id"
                    type="button"
                    class="rounded-full px-3 py-2 text-sm font-medium"
                    :class="audience === item.id
                        ? 'bg-zinc-900 text-white dark:bg-white dark:text-zinc-900'
                        : 'bg-zinc-100 text-zinc-700 dark:bg-zinc-800 dark:text-zinc-200'"
                    @click="audience = item.id"
                >
                    {{ item.label }}
                </button>
            </div>
            <textarea :value="message" readonly rows="6" class="w-full rounded-xl border border-zinc-200 bg-zinc-50 px-3 py-2 text-sm dark:border-zinc-700 dark:bg-zinc-800" />
            <Button type="button" class="w-full" @click="shareWhatsApp">Enviar para eles</Button>
            <p class="text-center text-xs text-zinc-400">ou</p>
            <div class="grid grid-cols-3 gap-2">
                <Button type="button" variant="secondary" @click="shareFacebook">Facebook</Button>
                <Button type="button" variant="secondary" @click="shareX">X</Button>
                <Button type="button" variant="secondary" @click="copyMessage">{{ copiedMessage ? 'Copiado' : 'Copiar texto' }}</Button>
            </div>
        </section>

        <section class="space-y-3 rounded-2xl border border-zinc-200 bg-white p-5 shadow-sm dark:border-zinc-700 dark:bg-zinc-900">
            <h2 class="font-semibold text-zinc-900 dark:text-white">Compartilhe o link da sua Vakinha</h2>
            <p class="text-sm text-zinc-500">Cada doação feita por esse link entra automaticamente na ação e na sua carteira.</p>
            <div class="flex gap-2">
                <input :value="campaign.public_url" readonly class="w-full rounded-lg border border-zinc-300 px-3 py-2 text-sm dark:border-zinc-600 dark:bg-zinc-800" />
                <Button type="button" variant="secondary" @click="copyLink">{{ copiedLink ? 'Copiado' : 'Copiar' }}</Button>
            </div>
        </section>

        <div class="flex flex-wrap gap-3">
            <Link :href="`/vakinhas/${campaign.id}`">
                <Button type="button">Ir para o painel da Vakinha</Button>
            </Link>
            <Link href="/vakinhas" class="inline-flex items-center text-sm text-zinc-600 hover:underline">Voltar para a lista</Link>
        </div>
    </div>
</template>
