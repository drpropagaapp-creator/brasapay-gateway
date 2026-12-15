<script setup>
import { computed, ref } from 'vue';
import { Zap, ChevronRight } from 'lucide-vue-next';

const props = defineProps({
    app: {
        type: Object,
        required: true,
    },
});

const emit = defineEmits(['click']);
const imageFailed = ref(false);

const imageUrl = computed(() => {
    const img = props.app.image;
    if (!img) return null;
    if (img.startsWith('http') || img.startsWith('//')) return img;
    return `/${img.replace(/^\//, '')}`;
});

const isActive = computed(() => props.app.status === 'active');
</script>

<template>
    <button
        type="button"
        class="pn-keep-shape group flex w-full items-start gap-3 rounded-2xl border bg-white p-3.5 text-left shadow-sm transition-colors hover:bg-zinc-50 sm:p-4 dark:bg-zinc-900/70 dark:hover:bg-zinc-800/60"
        :class="isActive ? 'border-emerald-300 dark:border-emerald-800' : 'border-zinc-200 dark:border-zinc-700'"
        :data-testid="`integration-${app.id}`"
        @click="emit('click')"
    >
        <span class="flex h-12 w-12 shrink-0 items-center justify-center overflow-hidden rounded-xl border border-zinc-200 bg-white p-1.5 dark:border-zinc-700 dark:bg-zinc-800">
            <img
                v-if="imageUrl && !imageFailed"
                :src="imageUrl"
                :alt="app.name"
                class="max-h-full max-w-full rounded-lg object-contain"
                @error="imageFailed = true"
            />
            <Zap v-else class="h-6 w-6 text-zinc-400 dark:text-zinc-500" aria-hidden="true" />
        </span>
        <span class="flex min-w-0 flex-1 flex-col gap-1">
            <span class="flex items-center gap-2">
                <span class="truncate font-semibold text-zinc-900 dark:text-white">{{ app.name }}</span>
                <span
                    class="inline-flex shrink-0 items-center gap-1 rounded-full px-2 py-0.5 text-[11px] font-medium"
                    :class="isActive
                        ? 'bg-emerald-100 text-emerald-700 dark:bg-emerald-900/40 dark:text-emerald-300'
                        : 'bg-zinc-100 text-zinc-500 dark:bg-zinc-800 dark:text-zinc-400'"
                >
                    <span class="h-1.5 w-1.5 rounded-full" :class="isActive ? 'bg-emerald-500' : 'bg-zinc-400'" />
                    {{ isActive ? 'Conectado' : 'Não conectado' }}
                </span>
            </span>
            <span v-if="app.description" class="line-clamp-2 text-xs leading-relaxed text-zinc-600 dark:text-zinc-400">
                {{ app.description }}
            </span>
            <span class="mt-1 inline-flex items-center gap-0.5 text-xs font-semibold text-[var(--color-primary)]">
                {{ isActive ? 'Configurar' : 'Conectar' }}
                <ChevronRight class="h-3.5 w-3.5 transition-transform group-hover:translate-x-0.5" aria-hidden="true" />
            </span>
        </span>
    </button>
</template>
