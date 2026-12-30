<script setup>
import { Link } from '@inertiajs/vue3';
import LayoutGuest from '@/Layouts/LayoutGuest.vue';
import MemberShowcase from '@/components/member-area/MemberShowcase.vue';

defineOptions({ layout: LayoutGuest });

defineProps({
    produtos: { type: Array, default: () => [] },
    vitrine: { type: Array, default: () => [] },
});
</script>

<template>
    <div class="space-y-6">
        <div class="flex items-center justify-between">
            <h1 class="text-2xl font-bold text-zinc-900 dark:text-white">Área de Membros</h1>
            <Link href="/logout" method="post" as="button" class="text-sm text-zinc-600 hover:underline dark:text-zinc-400">Sair</Link>
        </div>
        <p class="text-zinc-600 dark:text-zinc-400">Seus produtos e cursos.</p>
        <div class="grid grid-cols-2 gap-3 sm:gap-4 md:grid-cols-3 lg:grid-cols-4">
            <div
                v-for="p in produtos"
                :key="p.id"
                class="rounded-xl border border-zinc-200 dark:border-zinc-800 bg-white dark:bg-zinc-800/50 overflow-hidden transition hover:shadow-lg"
            >
                <div v-if="p.image_url" class="relative aspect-square w-full overflow-hidden bg-zinc-100 dark:bg-zinc-700">
                    <img :src="p.image_url" alt="" aria-hidden="true" class="absolute inset-0 h-full w-full scale-110 object-cover opacity-60 blur-xl" />
                    <img :src="p.image_url" :alt="p.name" class="relative h-full w-full object-contain" />
                </div>
                <div class="p-4">
                    <h2 class="font-semibold text-zinc-900 dark:text-white">{{ p.name }}</h2>
                    <p class="mt-1 text-sm text-zinc-600 dark:text-zinc-400">{{ p.type === 'area_membros' ? 'Área de membros' : p.type }}</p>
                    <a
                        v-if="p.member_area_url"
                        :href="p.member_area_url"
                        class="mt-3 inline-block rounded-lg bg-[var(--color-primary)] px-4 py-2 text-sm font-medium text-white transition hover:opacity-90"
                    >
                        Acessar →
                    </a>
                </div>
            </div>
        </div>
        <p v-if="!produtos.length" class="text-zinc-500">Você ainda não tem acesso a nenhum produto.</p>
        <MemberShowcase
            v-if="vitrine.length"
            title="Ainda não liberados para você"
            :items="vitrine"
            class="pt-4"
            style="--ma-primary: var(--color-primary)"
        />
    </div>
</template>
