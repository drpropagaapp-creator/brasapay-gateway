<script setup>
import { computed } from 'vue';
import { Head } from '@inertiajs/vue3';
import { usePlatformBranding } from '@/composables/usePlatformBranding';

defineOptions({ layout: null });

const props = defineProps({
    campaign: { type: Object, required: true },
});

const { branding, appName } = usePlatformBranding();
const logoUrl = computed(() => branding.value?.app_logo || branding.value?.app_logo_icon || '');
</script>

<template>
    <Head title="Doação confirmada" />
    <div class="min-h-screen bg-zinc-50">
        <header class="border-b border-zinc-200 bg-white">
            <div class="mx-auto flex h-16 max-w-lg items-center px-4">
                <img v-if="logoUrl" :src="logoUrl" :alt="appName" class="h-9 max-w-[180px] object-contain" />
                <span v-else class="font-semibold">{{ appName }}</span>
            </div>
        </header>
        <main class="mx-auto max-w-lg px-4 py-16 text-center">
            <h1 class="text-2xl font-semibold">Obrigado pela sua doação</h1>
            <p class="mt-3 text-sm text-zinc-600">Sua contribuição para {{ campaign.title }} foi confirmada.</p>
            <a :href="campaign.public_url" class="mt-6 inline-flex rounded-xl bg-zinc-900 px-4 py-3 text-sm font-semibold text-white">
                Voltar para a Vakinha
            </a>
        </main>
    </div>
</template>
