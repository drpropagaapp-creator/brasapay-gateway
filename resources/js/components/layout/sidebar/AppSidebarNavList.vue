<script>
import { ref as vueRef } from 'vue';
import { router } from '@inertiajs/vue3';

/** Lista aberta à mão (setinha). Ao trocar de página volta a abrir só a do item da página atual. */
const sharedOpenKey = vueRef(null);
if (typeof window !== 'undefined') {
    router.on('navigate', () => {
        sharedOpenKey.value = null;
    });
}
</script>

<script setup>
import { ref } from 'vue';
import { Link } from '@inertiajs/vue3';
import { ChevronDown } from 'lucide-vue-next';
import { navPrefetch } from '@/composables/useAppSidebarNav';
import { useSidebar } from '@/composables/useSidebar';
import PwaInstallButton from '@/components/layout/PwaInstallButton.vue';

/** Navegação no padrão Paynext: pílulas, ativo em lime com ícone fill, rail em quadrados 52px. */
const props = defineProps({
    items: { type: Array, default: () => [] },
    showText: { type: Boolean, default: true },
    isActive: { type: Function, required: true },
    isMobile: { type: Boolean, default: false },
});

const emit = defineEmits(['item-mouseenter', 'item-mousemove', 'item-mouseleave']);
const { closeMobileSidebarIfOpen } = useSidebar();

/** Só uma lista aberta por vez. null = abre sozinha a do item da página atual. */
const openKey = sharedOpenKey;

function hasActiveChild(item) {
    return !!item.children?.some((c) => props.isActive(c.href));
}

function isOpen(item) {
    if (!item.children?.length) return false;
    if (openKey.value === null) return props.isActive(item.href) || hasActiveChild(item);
    return openKey.value === item.key;
}

function toggle(item) {
    openKey.value = isOpen(item) ? '' : item.key;
}

function onTopClick() {
    closeMobileSidebarIfOpen();
}

function linkClasses(href, isChild = false) {
    return [
        'pn-nav no-underline hover:no-underline',
        props.isActive(href) ? 'pn-nav--active' : '',
        isChild ? 'pn-nav--child' : '',
    ];
}
</script>

<template>
    <ul class="flex flex-col gap-1 overflow-visible">
        <template v-for="(item, index) in items" :key="item.separator ? `sep-${index}` : item.pwaInstall ? `pwa-${index}` : (item.href ?? index)">
            <li v-if="item.separator" class="px-4 py-2" aria-hidden="true">
                <hr class="border-0 border-t" style="border-color: var(--border-default)" />
            </li>
            <li v-else-if="item.pwaInstall && isMobile && showText" class="pt-1.5 lg:hidden">
                <PwaInstallButton variant="banner" />
            </li>
            <li v-else-if="!item.pwaInstall" class="relative overflow-visible">
                <Link
                    v-else
                    :href="item.href"
                    :prefetch="navPrefetch(isMobile)"
                    :title="showText ? '' : item.name"
                    :class="[linkClasses(item.href), showText ? '' : 'pn-nav--rail-lg', item.children?.length ? 'pr-11' : '']"
                    @click="onTopClick"
                    @mouseenter="(e) => emit('item-mouseenter', e, item.name)"
                    @mousemove="(e) => emit('item-mousemove', e)"
                    @mouseleave="emit('item-mouseleave')"
                >
                    <component
                        :is="item.icon"
                        class="h-5 w-5 shrink-0"
                        :weight="isActive(item.href) ? 'fill' : 'duotone'"
                        aria-hidden="true"
                    />
                    <span v-if="showText" class="pn-nav__label flex min-w-0 items-center gap-2 truncate">
                        <span class="truncate">{{ item.name }}</span>
                        <span v-if="item.badge === 'pix-in-out'" class="inline-flex shrink-0 items-center gap-0.5">
                            <span class="pn-badge pn-badge--success pn-badge--nodot" style="height: 18px; padding: 0 6px; font-size: 9.5px">in</span>
                            <span class="pn-badge pn-badge--info pn-badge--nodot" style="height: 18px; padding: 0 6px; font-size: 9.5px">out</span>
                        </span>
                    </span>
                </Link>
                <button
                    v-if="showText && item.children?.length"
                    type="button"
                    :class="['pn-nav-chevron', isActive(item.href) ? 'pn-nav-chevron--on-active' : '']"
                    :aria-expanded="isOpen(item)"
                    :aria-controls="`nav-sub-${item.key}`"
                    :aria-label="isOpen(item) ? `Fechar ${item.name}` : `Abrir ${item.name}`"
                    @click.stop="toggle(item)"
                >
                    <ChevronDown class="h-4 w-4 transition-transform duration-200" :class="isOpen(item) ? 'rotate-180' : ''" aria-hidden="true" />
                </button>
                <ul v-if="showText && item.children?.length" v-show="isOpen(item)" :id="`nav-sub-${item.key}`" class="mt-1 flex flex-col gap-0.5 pl-4">
                    <li v-for="child in item.children" :key="child.href">
                        <Link
                            :href="child.href"
                            :prefetch="navPrefetch(isMobile)"
                            :class="linkClasses(child.href, true)"
                            @click="closeMobileSidebarIfOpen"
                            @mouseenter="(e) => emit('item-mouseenter', e, child.name)"
                            @mousemove="(e) => emit('item-mousemove', e)"
                            @mouseleave="emit('item-mouseleave')"
                        >
                            <component
                                :is="child.icon"
                                class="h-4 w-4 shrink-0"
                                :weight="isActive(child.href) ? 'fill' : 'duotone'"
                                aria-hidden="true"
                            />
                            <span class="pn-nav__label truncate text-[13px]">{{ child.name }}</span>
                        </Link>
                    </li>
                </ul>
            </li>
        </template>
    </ul>
</template>

<style scoped>
.pn-nav--child {
    height: 40px;
}
.pn-nav-chevron {
    position: absolute;
    top: 6px;
    right: 6px;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    width: 34px;
    height: 34px;
    border-radius: 12px;
    color: var(--text-tertiary);
    transition: background var(--dur-fast) ease;
}
.pn-nav-chevron:hover {
    background: var(--bg-hover);
    color: var(--text-primary);
}
.pn-nav-chevron--on-active,
.pn-nav-chevron--on-active:hover {
    color: var(--ink-900);
    background: rgba(0, 0, 0, 0.06);
}
@media (min-width: 1024px) {
    .pn-nav--rail-lg {
        width: 52px;
        height: 52px;
        padding: 0;
        justify-content: center;
        border-radius: 18px;
    }
}
</style>
