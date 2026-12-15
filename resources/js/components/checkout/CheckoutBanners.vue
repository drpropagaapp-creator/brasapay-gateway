<script setup>
import { computed } from 'vue';

const props = defineProps({
    urls: { type: Array, default: () => [] },
    classImg: { type: String, default: 'w-full h-auto md:h-[320px] object-cover rounded-2xl shadow-xl' },
    /** Alvo para CSS: top (acima do conteúdo) ou side (sidebar desktop). */
    placement: { type: String, default: 'top' },
});

function hideImageOnError(e) {
    const el = e?.target;
    if (el && el.style) el.style.display = 'none';
}

function bannerImage(item) {
    if (typeof item === 'string') return item.trim();
    if (item && typeof item === 'object') return String(item.image || item.url || '').trim();
    return '';
}

function bannerLink(item) {
    if (!item || typeof item !== 'object') return '';
    const link = String(item.link || '').trim();
    if (!/^https?:\/\//i.test(link)) return '';
    return link;
}

const items = computed(() =>
    (props.urls || [])
        .map((item) => ({
            image: bannerImage(item),
            link: bannerLink(item),
            openInNewTab: Boolean(item && typeof item === 'object' && item.open_in_new_tab),
        }))
        .filter((item) => item.image !== ''),
);
</script>

<template>
    <div
        v-if="items.length"
        class="mb-3 space-y-3"
        :data-checkout="placement === 'side' ? 'banners-side' : 'banners-top'"
    >
        <component
            :is="item.link ? 'a' : 'div'"
            v-for="(item, i) in items"
            :key="i"
            :href="item.link || undefined"
            :target="item.link && item.openInNewTab ? '_blank' : undefined"
            :rel="item.link && item.openInNewTab ? 'noopener noreferrer' : undefined"
            class="block"
        >
            <img
                :src="item.image"
                :alt="`Banner ${i + 1}`"
                :class="classImg"
                class="w-full"
                @error="hideImageOnError"
            />
        </component>
    </div>
</template>
