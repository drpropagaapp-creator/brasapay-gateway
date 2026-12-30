<script setup>
import { Lock, LockOpen, Package } from 'lucide-vue-next';

defineProps({
    title: { type: String, default: 'Todos os produtos' },
    items: { type: Array, default: () => [] },
});

function price(item) {
    if (!(item.price > 0)) return '';
    try {
        return new Intl.NumberFormat('pt-BR', { style: 'currency', currency: item.currency || 'BRL' }).format(item.price);
    } catch {
        return '';
    }
}

/** Produto comprado sem página de acesso própria (ex.: entrega por e-mail) não vira link. */
const itemHref = (item) => (item.has_access ? item.access_url : item.checkout_url) || undefined;

const opensInNewTab = (item) => item.has_access && item.type !== 'area_membros';
</script>

<template>
    <section v-if="items.length" class="space-y-4" data-member-area="showcase">
        <h2 class="text-xl font-semibold">{{ title }}</h2>
        <div class="grid grid-cols-2 gap-3 sm:gap-4 md:grid-cols-3 lg:grid-cols-4">
            <component
                :is="itemHref(item) ? 'a' : 'div'"
                v-for="item in items"
                :key="item.id"
                :href="itemHref(item)"
                :target="opensInNewTab(item) && itemHref(item) ? '_blank' : undefined"
                :rel="opensInNewTab(item) && itemHref(item) ? 'noopener' : undefined"
                :aria-label="item.has_access ? `${item.name}: liberado` : `${item.name}: bloqueado, abrir o pagamento`"
                class="group flex touch-manipulation flex-col overflow-hidden rounded-2xl border border-zinc-200 bg-white text-left dark:border-zinc-700 dark:bg-zinc-800/50 transition duration-300 hover:-translate-y-1 hover:border-[var(--ma-primary)] focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[var(--ma-primary)] motion-reduce:transform-none"
                :data-locked="item.has_access ? undefined : 'true'"
            >
                <div class="relative aspect-square w-full overflow-hidden bg-zinc-100 dark:bg-zinc-700">
                    <!-- Capa que não é quadrada aparece inteira, sobre ela mesma desfocada -->
                    <img v-if="item.image_url" :src="item.image_url" alt="" aria-hidden="true" loading="lazy" class="absolute inset-0 h-full w-full scale-110 object-cover opacity-60 blur-xl" />
                    <img
                        v-if="item.image_url"
                        :src="item.image_url"
                        :alt="item.name"
                        loading="lazy"
                        decoding="async"
                        class="relative h-full w-full object-contain transition duration-500 group-hover:scale-[1.03] motion-reduce:transform-none"
                        :class="item.has_access ? '' : 'brightness-[.62] saturate-[.8]'"
                    />
                    <div v-else class="flex h-full w-full items-center justify-center text-zinc-500">
                        <Package class="h-12 w-12" />
                    </div>
                    <span
                        v-if="!item.has_access"
                        class="absolute inset-0 flex items-center justify-center"
                        aria-hidden="true"
                    >
                        <span class="flex h-14 w-14 items-center justify-center rounded-full border border-white/30 bg-black/55 text-white shadow-xl backdrop-blur-sm transition duration-300 group-hover:scale-110 sm:h-16 sm:w-16">
                            <Lock class="h-6 w-6 group-hover:hidden sm:h-7 sm:w-7" />
                            <LockOpen class="hidden h-6 w-6 group-hover:block sm:h-7 sm:w-7" />
                        </span>
                    </span>
                    <span
                        v-else
                        class="absolute bottom-2 left-2 rounded-full bg-black/60 px-2.5 py-1 text-xs font-medium text-white backdrop-blur-sm"
                    >Liberado</span>
                </div>
                <div class="flex flex-1 flex-col gap-1 p-3 sm:p-4">
                    <p class="text-sm font-medium leading-snug sm:text-base">{{ item.name }}</p>
                    <p v-if="price(item)" class="text-sm text-zinc-600 dark:text-zinc-400">{{ price(item) }}</p>
                    <p v-if="itemHref(item)" class="mt-auto pt-2 text-sm font-semibold text-[var(--ma-primary)]">
                        {{ item.has_access ? 'Acessar' : 'Desbloquear' }}
                    </p>
                </div>
            </component>
        </div>
    </section>
</template>
