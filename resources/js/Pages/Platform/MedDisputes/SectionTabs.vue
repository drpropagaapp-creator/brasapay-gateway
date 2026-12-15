<script setup>
import { Link } from '@inertiajs/vue3';

const props = defineProps({
    active: { type: String, default: 'platform' },
    status: { type: String, default: 'open' },
});

function listHref(party) {
    const params = new URLSearchParams({
        party,
        status: props.status || 'open',
    });
    return `/plataforma/disputas?${params.toString()}`;
}

function tabClass(value) {
    return value === props.active
        ? 'bg-[var(--color-primary)] text-white'
        : 'bg-zinc-100 text-zinc-800 dark:bg-zinc-800 dark:text-zinc-100';
}
</script>

<template>
    <div class="flex flex-wrap gap-2">
        <Link
            :href="listHref('platform')"
            class="rounded-full px-3 py-1.5 text-sm font-medium"
            :class="tabClass('platform')"
        >
            Plataforma
        </Link>
        <Link
            :href="listHref('tenant')"
            class="rounded-full px-3 py-1.5 text-sm font-medium"
            :class="tabClass('tenant')"
        >
            API PIX
        </Link>
        <Link
            href="/plataforma/disputas/infracoes"
            class="rounded-full px-3 py-1.5 text-sm font-medium"
            :class="tabClass('infracoes')"
        >
            Infrações Gerais
        </Link>
    </div>
</template>
