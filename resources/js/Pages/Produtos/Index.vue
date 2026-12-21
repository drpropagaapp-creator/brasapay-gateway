<script setup>
import { ref, computed, onMounted, onUnmounted } from 'vue';
import { Link, router, useForm } from '@inertiajs/vue3';
import LayoutInfoprodutor from '@/Layouts/LayoutInfoprodutor.vue';
import Button from '@/components/ui/Button.vue';
import ProdutosTabs from '@/components/produtos/ProdutosTabs.vue';
import ProdutoCreateSidebar from '@/components/produtos/ProdutoCreateSidebar.vue';
import AuroraPageSection from '@/components/aurora/AuroraPageSection.vue';
import { useI18n } from '@/composables/useI18n';
import { usePanelThemeClasses } from '@/composables/usePanelThemeClasses';
import {
    MoreVertical,
    Pencil,
    Copy,
    Trash2,
    Package,
    ExternalLink,
    Download,
    Upload,
    Link2,
    Check,
    FolderPlus,
    Plus,
} from 'lucide-vue-next';
import ProductExportModal from '@/components/produtos/ProductExportModal.vue';
import { htmlToText } from '@/lib/sanitizeHtml';

defineOptions({ layout: LayoutInfoprodutor });
const { t } = useI18n();
const { pageClass, mobileCardClass } = usePanelThemeClasses();

const props = defineProps({
    produtos: { type: [Array, Object], default: () => [] },
    productTypes: { type: Array, default: () => [] },
    billingTypes: { type: Array, default: () => [] },
    productCategories: { type: Array, default: () => [] },
    productFolders: { type: Array, default: () => [] },
    folderProducts: { type: Array, default: () => [] },
    exchange_rates: { type: Object, default: () => ({ brl_eur: 0.16, brl_usd: 0.18 }) },
    plugin_card_actions: { type: Object, default: () => ({}) },
    plugin_form_sections: { type: Array, default: () => [] },
    checkout_gateway_ui: {
        type: Object,
        default: () => ({
            card_show_installments: false,
            platform_card_installments_max: 12,
        }),
    },
    bundle_candidates: { type: Array, default: () => [] },
    telegram_delivery: { type: Object, default: () => ({}) },
    products_tab: { type: String, default: 'meus' },
    products_tab_counts: { type: Object, default: () => ({ meus: 0, colaboracao: 0 }) },
    filters: { type: Object, default: () => ({}) },
});

const produtosList = computed(() => props.produtos?.data ?? (Array.isArray(props.produtos) ? props.produtos : []));
const selectedCategory = computed(() => props.filters?.category || '');
const selectedFolder = computed(() => (props.filters?.folder ? String(props.filters.folder) : ''));
const selectedFolderRecord = computed(() => (
    props.productFolders.find((folder) => String(folder.id) === selectedFolder.value) || null
));

function listingParams({ category, folder } = {}) {
    const params = {};
    const nextCategory = category !== undefined ? category : selectedCategory.value;
    const nextFolder = folder !== undefined ? folder : selectedFolder.value;
    if (nextCategory) params.category = nextCategory;
    if (nextFolder) params.folder = nextFolder;
    return params;
}

const categorySelectClass = computed(() => {
    const base = 'h-9 max-w-full rounded-xl border px-3 text-sm font-medium shadow-sm';
    // Os temas antigos (Aurora/Kawaii/Noir) não existem mais: usar sempre o estilo padrão.
    return `${base} border-zinc-200 bg-white text-zinc-700 dark:border-zinc-700 dark:bg-zinc-800 dark:text-zinc-200`;
});

function setCategory(event) {
    const value = String(event.target.value || '');
    router.get('/produtos', listingParams({ category: value }), {
        preserveState: true,
        preserveScroll: true,
        replace: true,
    });
}

function setFolder(event) {
    const value = String(event.target.value || '');
    router.get('/produtos', listingParams({ folder: value }), {
        preserveState: true,
        preserveScroll: true,
        replace: true,
    });
}

/** Abas "Meus produtos" e "Em colaboração" (só aparecem quando o seller tem co-produção). */
const isCoproductionTab = computed(() => props.products_tab === 'colaboracao');
const showProductsTabs = computed(() => Number(props.products_tab_counts?.colaboracao ?? 0) > 0);
function goToProductsTab(tab) {
    if (tab === props.products_tab) return;
    router.get('/produtos', { aba: tab }, { preserveScroll: true });
}

const copiedProductId = ref(null);
let copiedTimer = null;
function checkoutUrl(p) {
    if (typeof window === 'undefined' || !p?.checkout_slug) return '';
    return `${window.location.origin}/c/${p.checkout_slug}`;
}
function fallbackCopy(text) {
    try {
        const el = document.createElement('textarea');
        el.value = text;
        el.setAttribute('readonly', '');
        el.style.position = 'fixed';
        el.style.top = '0';
        el.style.opacity = '0';
        document.body.appendChild(el);
        el.select();
        const ok = document.execCommand('copy');
        document.body.removeChild(el);
        return ok;
    } catch (_) {
        return false;
    }
}
async function copyCheckoutLink(p) {
    const url = checkoutUrl(p);
    if (!url) return;
    let ok = false;
    try {
        if (navigator.clipboard?.writeText) {
            await navigator.clipboard.writeText(url);
            ok = true;
        }
    } catch (_) {
        ok = false;
    }
    if (!ok) ok = fallbackCopy(url);
    if (!ok) {
        window.prompt('Copie o link do checkout:', url);
    }
    copiedProductId.value = p.id;
    if (copiedTimer) clearTimeout(copiedTimer);
    copiedTimer = setTimeout(() => {
        copiedProductId.value = null;
        closeMenu();
    }, 1200);
}

const sidebarOpen = ref(false);
const openMenuId = ref(null);
const productToDelete = ref(null);
const folderModalOpen = ref(false);
const editingFolder = ref(null);
const folderToDelete = ref(null);
const folderProductQuery = ref('');
const folderForm = useForm({
    name: '',
    product_ids: [],
    return_category: '',
});

const filteredFolderProducts = computed(() => {
    const query = folderProductQuery.value.trim().toLowerCase();
    if (!query) return props.folderProducts;
    return props.folderProducts.filter((product) => String(product.name || '').toLowerCase().includes(query));
});

function openCreateFolder() {
    editingFolder.value = null;
    folderProductQuery.value = '';
    folderForm.clearErrors();
    folderForm.name = '';
    folderForm.product_ids = [];
    folderModalOpen.value = true;
}

function openEditFolder() {
    const folder = selectedFolderRecord.value;
    if (!folder) return;
    const visible = new Set(props.folderProducts.map((product) => String(product.id)));
    editingFolder.value = folder;
    folderProductQuery.value = '';
    folderForm.clearErrors();
    folderForm.name = folder.name;
    folderForm.product_ids = (folder.product_ids || []).map(String).filter((id) => visible.has(id));
    folderModalOpen.value = true;
}

function closeFolderModal() {
    if (folderForm.processing) return;
    folderModalOpen.value = false;
    editingFolder.value = null;
}

function isFolderProductSelected(id) {
    return folderForm.product_ids.map(String).includes(String(id));
}

function toggleFolderProduct(id) {
    const key = String(id);
    const current = folderForm.product_ids.map(String);
    folderForm.product_ids = current.includes(key)
        ? current.filter((item) => item !== key)
        : [...current, key];
}

function selectFilteredFolderProducts() {
    const current = new Set(folderForm.product_ids.map(String));
    for (const product of filteredFolderProducts.value) {
        current.add(String(product.id));
    }
    folderForm.product_ids = [...current];
}

function clearFolderProducts() {
    folderForm.product_ids = [];
}

function submitFolder() {
    folderForm.return_category = selectedCategory.value || '';
    const options = {
        preserveScroll: true,
        onSuccess: () => {
            folderModalOpen.value = false;
            editingFolder.value = null;
        },
    };
    if (editingFolder.value) {
        folderForm.put(`/produtos/pastas/${editingFolder.value.id}`, options);
        return;
    }
    folderForm.post('/produtos/pastas', options);
}

function confirmDestroyFolder() {
    const folder = folderToDelete.value;
    if (!folder) return;
    const category = selectedCategory.value;
    const url = category
        ? `/produtos/pastas/${folder.id}?category=${encodeURIComponent(category)}`
        : `/produtos/pastas/${folder.id}`;
    router.delete(url, {
        preserveScroll: true,
        onSuccess: () => {
            folderToDelete.value = null;
        },
    });
}

function openSidebar() {
    sidebarOpen.value = true;
}

function closeSidebar() {
    sidebarOpen.value = false;
}

function toggleMenu(id) {
    openMenuId.value = openMenuId.value === id ? null : id;
}

function closeMenu() {
    openMenuId.value = null;
}

function handleClickOutside(event) {
    if (openMenuId.value == null) return;
    const menuEl = document.querySelector(`[data-product-menu="${openMenuId.value}"]`);
    if (menuEl && !menuEl.contains(event.target)) {
        closeMenu();
    }
}

function onEscape(event) {
    if (event.key !== 'Escape') return;
    if (folderModalOpen.value) {
        closeFolderModal();
        return;
    }
    if (folderToDelete.value) {
        folderToDelete.value = null;
        return;
    }
    if (productToDelete.value) {
        closeDeleteModal();
    }
}

onMounted(() => {
    document.addEventListener('click', handleClickOutside);
    document.addEventListener('keydown', onEscape);
});

onUnmounted(() => {
    document.removeEventListener('click', handleClickOutside);
    document.removeEventListener('keydown', onEscape);
});

function formatBRL(value) {
    return new Intl.NumberFormat('pt-BR', { style: 'currency', currency: 'BRL' }).format(value ?? 0);
}

function duplicate(p) {
    router.post(`/produtos/${p.id}/duplicate`, {}, { preserveScroll: true });
    closeMenu();
}

const exportingProduct = ref(null);
function openExport(p) {
    exportingProduct.value = p;
    closeMenu();
}

function resubmit(p) {
    if (!confirm(`Reenviar "${p.name}" para análise?`)) return;
    router.post(`/produtos/${p.id}/reenviar-analise`, {}, { preserveScroll: true });
    closeMenu();
}

function openDeleteModal(p) {
    closeMenu();
    productToDelete.value = p;
}

function closeDeleteModal() {
    productToDelete.value = null;
}

function confirmDestroy() {
    const p = productToDelete.value;
    if (!p) return;
    router.delete(`/produtos/${p.id}`, { preserveScroll: true });
    closeDeleteModal();
}

function pluginActions(productId) {
    return props.plugin_card_actions?.[productId] ?? [];
}
</script>

<template>
    <div :class="pageClass">
        <div class="flex items-center justify-between gap-3 rounded-2xl border border-zinc-200 bg-white p-4 shadow-sm sm:p-6 dark:border-zinc-700 dark:bg-zinc-900/60">
            <div class="min-w-0">
                <h1 class="text-lg font-semibold text-zinc-900 sm:text-xl dark:text-white">{{ t('sidebar.products', 'Produtos') }}</h1>
                <p class="mt-1 hidden text-sm text-zinc-600 sm:block dark:text-zinc-400">{{ t('products.subtitle', 'Gerencie seus produtos, ofertas e acessos de checkout.') }}</p>
            </div>
            <div class="flex shrink-0 items-center gap-2">
                <Link href="/produtos/importar" class="hidden items-center gap-2 rounded-lg border border-zinc-300 px-3 py-2 text-sm font-medium text-zinc-700 hover:bg-zinc-50 sm:inline-flex dark:border-zinc-600 dark:text-zinc-200 dark:hover:bg-zinc-800">
                    <Upload class="h-4 w-4" /> Importar
                </Link>
                <Button @click="openSidebar">
                    <Plus class="h-4 w-4" aria-hidden="true" />
                    Novo produto
                </Button>
            </div>
        </div>

        <ProdutosTabs />

        <AuroraPageSection>
            <div class="flex flex-wrap items-center gap-2">
                <div
                    v-if="showProductsTabs"
                    class="inline-flex rounded-xl border border-zinc-200 bg-zinc-50 p-1 dark:border-zinc-700 dark:bg-zinc-800/60"
                    role="tablist"
                    aria-label="Tipo de produto"
                    data-products="tabs"
                >
                    <button
                        type="button"
                        role="tab"
                        :aria-selected="!isCoproductionTab"
                        :class="[
                            'rounded-lg px-3 py-1.5 text-sm font-medium transition',
                            !isCoproductionTab
                                ? 'bg-white text-zinc-900 shadow-sm dark:bg-zinc-900 dark:text-white'
                                : 'text-zinc-600 hover:text-zinc-900 dark:text-zinc-400 dark:hover:text-white',
                        ]"
                        @click="goToProductsTab('meus')"
                    >
                        Meus produtos
                        <span class="ml-1 text-xs opacity-70">{{ products_tab_counts?.meus ?? 0 }}</span>
                    </button>
                    <button
                        type="button"
                        role="tab"
                        :aria-selected="isCoproductionTab"
                        :class="[
                            'rounded-lg px-3 py-1.5 text-sm font-medium transition',
                            isCoproductionTab
                                ? 'bg-white text-zinc-900 shadow-sm dark:bg-zinc-900 dark:text-white'
                                : 'text-zinc-600 hover:text-zinc-900 dark:text-zinc-400 dark:hover:text-white',
                        ]"
                        @click="goToProductsTab('colaboracao')"
                    >
                        Em colaboração
                        <span class="ml-1 text-xs opacity-70">{{ products_tab_counts?.colaboracao ?? 0 }}</span>
                    </button>
                </div>
                <div class="ml-auto flex flex-wrap items-center gap-2">
                    <label class="sr-only" for="produtos-category-filter">Categoria</label>
                    <select
                        id="produtos-category-filter"
                        :value="selectedCategory"
                        :class="categorySelectClass"
                        aria-label="Filtrar por categoria"
                        @change="setCategory"
                    >
                        <option value="">Todos</option>
                        <option
                            v-for="cat in productCategories"
                            :key="cat.value"
                            :value="cat.value"
                        >
                            {{ cat.label }}
                        </option>
                    </select>
                    <label class="sr-only" for="produtos-folder-filter">Pasta</label>
                    <select
                        id="produtos-folder-filter"
                        :value="selectedFolder"
                        :class="categorySelectClass"
                        aria-label="Filtrar por pasta"
                        @change="setFolder"
                    >
                        <option value="">Todas as pastas</option>
                        <option
                            v-for="folder in productFolders"
                            :key="folder.id"
                            :value="String(folder.id)"
                        >
                            {{ folder.name }} ({{ folder.products_count }})
                        </option>
                    </select>
                    <button
                        v-if="selectedFolderRecord"
                        type="button"
                        class="inline-flex h-9 items-center gap-1.5 rounded-xl border border-zinc-200 bg-white px-3 text-sm font-medium text-zinc-700 shadow-sm hover:bg-zinc-50 dark:border-zinc-700 dark:bg-zinc-800 dark:text-zinc-200 dark:hover:bg-zinc-700"
                        @click="openEditFolder"
                    >
                        <Pencil class="h-4 w-4" aria-hidden="true" />
                        Editar pasta
                    </button>
                    <button
                        v-if="selectedFolderRecord"
                        type="button"
                        class="inline-flex h-9 items-center gap-1.5 rounded-xl border border-zinc-200 bg-white px-3 text-sm font-medium text-red-600 shadow-sm hover:bg-red-50 dark:border-zinc-700 dark:bg-zinc-800 dark:text-red-400 dark:hover:bg-red-950/40"
                        @click="folderToDelete = selectedFolderRecord"
                    >
                        <Trash2 class="h-4 w-4" aria-hidden="true" />
                        Excluir
                    </button>
                    <Button variant="outline" @click="openCreateFolder">
                        <FolderPlus class="h-4 w-4" aria-hidden="true" />
                        Criar pasta
                    </Button>
                    <Link href="/produtos/importar" class="inline-flex items-center gap-2 rounded-lg border border-zinc-300 px-3 py-2 text-sm font-medium text-zinc-700 hover:bg-zinc-50 sm:hidden dark:border-zinc-600 dark:text-zinc-200 dark:hover:bg-zinc-800">
                        <Upload class="h-4 w-4" /> Importar
                    </Link>
                </div>
            </div>

            <!-- Computador: cabeçalho das colunas -->
            <div v-if="produtosList.length" class="hidden grid-cols-[1fr_8rem_9rem_2.5rem] gap-4 px-4 pl-[5.5rem] text-[11px] font-medium uppercase tracking-wide text-zinc-500 lg:grid dark:text-zinc-400">
                <span>Produto</span>
                <span class="text-right">Preço</span>
                <span>Checkout</span>
                <span />
            </div>
            <div class="grid gap-2 sm:grid-cols-2 sm:gap-3 lg:grid-cols-1 lg:gap-2" data-products="list">
            <div
                v-for="p in produtosList"
                :key="p.id"
                :class="[
                    'group relative flex flex-row gap-3 p-3 pr-2 transition lg:items-center lg:px-4 lg:py-2.5',
                    mobileCardClass,
                    // O hover do card aplica transform e prende o menu nele; sem isto os cards seguintes o cobrem.
                    openMenuId === p.id ? 'z-40' : '',
                ]"
            >
                <!-- Coluna da imagem: clicável → edição -->
                <Link
                    :href="`/produtos/${p.id}/edit`"
                    class="flex w-16 shrink-0 items-center justify-center self-stretch sm:w-20 lg:w-12"
                >
                    <div class="relative h-16 w-16 shrink-0 overflow-hidden rounded-lg border border-zinc-200 sm:h-20 sm:w-20 lg:h-12 lg:w-12 dark:border-zinc-600">
                        <img
                            v-if="p.image_url"
                            :src="p.image_url"
                            :alt="p.name"
                            class="absolute inset-0 h-full w-full object-cover object-center"
                        />
                        <div
                            v-else
                            class="flex h-full w-full items-center justify-center bg-zinc-100 text-zinc-400 dark:bg-zinc-700/50 dark:text-zinc-500"
                        >
                            <Package class="h-8 w-8" aria-hidden="true" />
                        </div>
                    </div>
                </Link>
                <!-- Conteúdo à direita (só padding horizontal para não somar com o do card no topo/baixo) -->
                <div class="flex min-w-0 flex-1 flex-col px-2 lg:grid lg:grid-cols-[1fr_8rem_9rem_2.5rem] lg:items-center lg:gap-4 lg:px-0">
                    <div class="flex items-start justify-between gap-1.5 lg:contents">
                        <div class="min-w-0 flex-1 lg:order-1">
                            <Link
                                :href="`/produtos/${p.id}/edit`"
                                class="font-medium text-zinc-900 dark:text-white line-clamp-2 block text-sm leading-tight hover:underline"
                            >
                                {{ p.name }}
                            </Link>
                            <div class="mt-0.5 flex flex-wrap items-center gap-1.5">
                                <span class="inline-block rounded bg-zinc-100 px-1.5 py-0.5 text-xs font-medium text-zinc-600 dark:bg-zinc-700 dark:text-zinc-400">
                                    {{ p.type_label }}
                                </span>
                                <span class="inline-block rounded bg-zinc-100 px-1.5 py-0.5 text-xs font-medium text-zinc-600 dark:bg-zinc-700 dark:text-zinc-400">
                                    {{ p.billing_type_label ?? 'Pagamento único' }}
                                </span>
                                <span
                                    v-if="p.is_coproduction"
                                    class="inline-block rounded bg-sky-100 px-1.5 py-0.5 text-xs font-medium text-sky-800 dark:bg-sky-900/40 dark:text-sky-200"
                                >
                                    Co-produção{{ p.coproduction_percent != null ? ' · ' + p.coproduction_percent + '%' : '' }}
                                </span>
                                <span
                                    :class="[
                                        'inline-block rounded px-2 py-0.5 text-xs font-medium',
                                        p.is_active
                                            ? 'bg-emerald-100 text-emerald-700 dark:bg-emerald-900/40 dark:text-emerald-300'
                                            : 'bg-zinc-100 text-zinc-500 dark:bg-zinc-700 dark:text-zinc-400',
                                    ]"
                                >
                                    {{ p.is_active ? 'Ativo' : 'Inativo' }}
                                </span>
                                <span
                                    v-if="p.approval && p.approval.status !== 'approved'"
                                    :class="[
                                        'inline-flex items-center gap-1 rounded-md px-2 py-0.5 text-xs font-medium',
                                        p.approval.status === 'pending'
                                            ? 'bg-amber-100 text-amber-800 dark:bg-amber-900/40 dark:text-amber-200'
                                            : 'bg-red-100 text-red-700 dark:bg-red-900/40 dark:text-red-300',
                                    ]"
                                    :title="p.approval.description"
                                >
                                    {{ p.approval.label }}
                                </span>
                                <span
                                    v-else-if="p.approval?.status === 'approved'"
                                    class="inline-flex items-center rounded-md bg-sky-100 px-2 py-0.5 text-xs font-medium text-sky-800 dark:bg-sky-900/40 dark:text-sky-200"
                                    :title="p.approval.description"
                                >
                                    {{ p.approval.label }}
                                </span>
                            </div>
                            <div
                                v-if="p.approval?.status === 'pending'"
                                class="mt-2 rounded-lg border border-amber-200/80 bg-amber-50/90 px-2.5 py-2 text-xs text-amber-900 dark:border-amber-900/40 dark:bg-amber-950/30 dark:text-amber-100"
                            >
                                <p class="font-medium">Checkout offline até a aprovação</p>
                                <p class="mt-0.5 opacity-90">Você pode editar o produto; o link `/c/…` só vende depois da análise da plataforma.</p>
                            </div>
                            <div
                                v-else-if="p.approval?.status === 'rejected'"
                                class="mt-2 rounded-lg border border-red-200/80 bg-red-50/90 px-2.5 py-2 text-xs text-red-900 dark:border-red-900/40 dark:bg-red-950/30 dark:text-red-100"
                            >
                                <p class="font-medium">Não aprovado — checkout offline</p>
                                <p class="mt-0.5 opacity-90">Motivo: {{ p.approval.reason || 'Consulte o painel de edição.' }}</p>
                            </div>
                        </div>
                        <div class="relative shrink-0 lg:order-4 lg:justify-self-end" :data-product-menu="p.id">
                            <button
                                type="button"
                                class="flex h-9 w-9 items-center sm:h-7 sm:w-7 justify-center rounded-lg text-zinc-500 transition hover:bg-zinc-100 hover:text-zinc-700 dark:hover:bg-zinc-700 dark:hover:text-zinc-200"
                                aria-label="Abrir menu"
                                :aria-expanded="openMenuId === p.id"
                                @click="toggleMenu(p.id)"
                            >
                                <MoreVertical class="h-3.5 w-3.5" />
                            </button>
                            <div
                                v-show="openMenuId === p.id"
                                class="absolute right-0 top-full z-50 mt-1 w-48 rounded-xl border border-zinc-200 bg-white py-1 shadow-lg dark:border-zinc-700 dark:bg-zinc-900"
                            >
                                <Link
                                    :href="`/produtos/${p.id}/edit`"
                                    class="flex w-full items-center gap-2 px-3 py-2 text-left text-sm text-zinc-700 hover:bg-zinc-100 dark:text-zinc-300 dark:hover:bg-zinc-800"
                                    @click="closeMenu"
                                >
                                    <Pencil class="h-4 w-4 shrink-0" />
                                    {{ p.is_coproduction ? 'Ver produto' : 'Editar' }}
                                </Link>
                                <button
                                    v-if="p.checkout_slug"
                                    type="button"
                                    class="flex w-full items-center gap-2 px-3 py-2 text-left text-sm text-zinc-700 hover:bg-zinc-100 dark:text-zinc-300 dark:hover:bg-zinc-800"
                                    data-products="copy-checkout-link"
                                    @click="copyCheckoutLink(p)"
                                >
                                    <Check v-if="copiedProductId === p.id" class="h-4 w-4 shrink-0 text-emerald-600" />
                                    <Link2 v-else class="h-4 w-4 shrink-0" />
                                    {{ copiedProductId === p.id ? 'Link copiado!' : 'Copiar link do checkout' }}
                                </button>
                                <button
                                    v-if="!p.is_coproduction"
                                    type="button"
                                    class="flex w-full items-center gap-2 px-3 py-2 text-left text-sm text-zinc-700 hover:bg-zinc-100 dark:text-zinc-300 dark:hover:bg-zinc-800"
                                    @click="duplicate(p)"
                                >
                                    <Copy class="h-4 w-4 shrink-0" />
                                    Duplicar
                                </button>
                                <button
                                    v-if="!p.is_coproduction"
                                    type="button"
                                    class="flex w-full items-center gap-2 px-3 py-2 text-left text-sm text-zinc-700 hover:bg-zinc-100 dark:text-zinc-300 dark:hover:bg-zinc-800"
                                    @click="openExport(p)"
                                >
                                    <Download class="h-4 w-4 shrink-0" />
                                    Exportar produto
                                </button>
                                <button
                                    v-if="p.approval?.can_resubmit && !p.is_coproduction"
                                    type="button"
                                    class="flex w-full items-center gap-2 px-3 py-2 text-left text-sm text-amber-800 hover:bg-amber-50 dark:text-amber-200 dark:hover:bg-amber-950/30"
                                    @click="resubmit(p)"
                                >
                                    Reenviar para análise
                                </button>
                                <button
                                    v-if="!p.is_coproduction"
                                    type="button"
                                    class="flex w-full items-center gap-2 px-3 py-2 text-left text-sm text-red-600 hover:bg-red-50 dark:text-red-400 dark:hover:bg-red-900/20"
                                    @click="openDeleteModal(p)"
                                >
                                    <Trash2 class="h-4 w-4 shrink-0" />
                                    Excluir
                                </button>
                                <template v-for="(action, actIdx) in pluginActions(p.id)" :key="`plugin-${p.id}-${actIdx}`">
                                    <a
                                        v-if="action.href"
                                        :href="action.href"
                                        class="flex w-full items-center gap-2 px-3 py-2 text-left text-sm text-zinc-700 hover:bg-zinc-100 dark:text-zinc-300 dark:hover:bg-zinc-800"
                                        @click="closeMenu"
                                    >
                                        <ExternalLink v-if="!action.icon" class="h-4 w-4 shrink-0" />
                                        <component v-else :is="action.icon" class="h-4 w-4 shrink-0" />
                                        {{ action.label }}
                                    </a>
                                    <span v-else class="block border-t border-zinc-100 px-3 py-1 text-xs text-zinc-500 dark:border-zinc-800 dark:text-zinc-400">
                                        {{ action.label }}
                                    </span>
                                </template>
                            </div>
                        </div>
                    </div>
                    <p class="mt-0.5 text-sm font-semibold text-[var(--color-primary)] lg:order-2 lg:mt-0 lg:text-right lg:tabular-nums">
                        {{ formatBRL(p.price_brl ?? p.price) }}
                    </p>
                    <a
                        v-if="p.checkout_slug && p.available_for_purchase"
                        :href="`/c/${p.checkout_slug}`"
                        target="_blank"
                        rel="noopener noreferrer"
                        class="mt-0.5 text-xs text-zinc-500 hover:text-[var(--color-primary)] lg:order-3 lg:mt-0 dark:text-zinc-400 dark:hover:text-[var(--color-primary)]"
                    >
                        Ver checkout →
                    </a>
                    <span
                        v-else-if="p.checkout_slug && !p.available_for_purchase"
                        class="mt-0.5 text-xs text-zinc-400 lg:order-3 lg:mt-0 dark:text-zinc-500"
                        :title="p.approval?.description || 'Checkout offline'"
                    >
                        Checkout offline
                    </span>
                    <span v-if="!p.checkout_slug" class="hidden text-xs text-zinc-400 lg:order-3 lg:block">—</span>
                </div>
            </div>
        </div>

            <div
                v-if="!produtosList.length"
                class="flex flex-col items-center justify-center rounded-xl border border-dashed border-zinc-300 py-16 dark:border-zinc-700"
            >
                <Package class="h-14 w-14 text-zinc-400 dark:text-zinc-500" />
                <p v-if="isCoproductionTab" class="mt-3 text-zinc-600 dark:text-zinc-400">Nenhum produto em colaboração.</p>
                <p v-else-if="selectedFolder && selectedCategory" class="mt-3 text-zinc-600 dark:text-zinc-400">Nenhum produto nesta pasta com a categoria selecionada.</p>
                <p v-else-if="selectedFolder" class="mt-3 text-zinc-600 dark:text-zinc-400">Nenhum produto nesta pasta.</p>
                <p v-else-if="selectedCategory" class="mt-3 text-zinc-600 dark:text-zinc-400">Nenhum produto nesta categoria.</p>
                <template v-else>
                    <p class="mt-3 text-zinc-600 dark:text-zinc-400">Nenhum produto ainda.</p>
                    <Button class="mt-4" @click="openSidebar">
                        Criar primeiro produto
                    </Button>
                </template>
            </div>
        </AuroraPageSection>

        <nav
            v-if="produtos?.links?.length > 3"
            class="flex items-center justify-center gap-2"
            aria-label="Paginação"
        >
            <a
                v-for="link in produtos.links"
                :key="link.label"
                :href="link.url"
                :aria-current="link.active ? 'page' : undefined"
                :aria-disabled="!link.url"
                :class="[
                    'relative inline-flex items-center rounded-lg px-3 py-2 text-sm font-medium transition',
                    link.active
                        ? 'z-10 bg-[var(--color-primary)] text-white'
                        : link.url
                          ? 'text-zinc-700 hover:bg-zinc-100 dark:text-zinc-300 dark:hover:bg-zinc-700'
                          : 'cursor-not-allowed text-zinc-400 dark:text-zinc-500',
                ]"
                v-text="htmlToText(link.label)"
                @click.prevent="link.url && router.visit(link.url, { preserveState: true })"
            />
        </nav>
    </div>

    <Teleport to="body">
        <div
            v-if="folderModalOpen"
            class="fixed inset-0 z-[100002] flex items-center justify-center p-4"
            role="dialog"
            aria-modal="true"
            aria-labelledby="folder-modal-title"
        >
            <div
                class="fixed inset-0 bg-zinc-900/60 dark:bg-zinc-950/70"
                aria-hidden="true"
                @click="closeFolderModal"
            />
            <form
                class="relative flex max-h-[min(40rem,calc(100vh-2rem))] w-full max-w-lg flex-col rounded-xl border border-zinc-200 bg-white shadow-xl dark:border-zinc-700 dark:bg-zinc-800"
                @submit.prevent="submitFolder"
            >
                <div class="border-b border-zinc-200 px-5 py-4 dark:border-zinc-700">
                    <h2 id="folder-modal-title" class="text-lg font-semibold text-zinc-900 dark:text-white">
                        {{ editingFolder ? 'Editar pasta' : 'Criar pasta' }}
                    </h2>
                    <p class="mt-1 text-sm text-zinc-600 dark:text-zinc-400">
                        Dê um nome e escolha os produtos. O filtro de pasta mostra só o que estiver dentro dela.
                    </p>
                </div>
                <div class="space-y-4 overflow-y-auto px-5 py-4">
                    <div>
                        <label for="folder-name" class="mb-1.5 block text-sm font-medium text-zinc-800 dark:text-zinc-200">
                            Nome da pasta
                        </label>
                        <input
                            id="folder-name"
                            v-model="folderForm.name"
                            type="text"
                            maxlength="80"
                            required
                            placeholder="Ex.: Lançamento de novembro"
                            class="h-10 w-full rounded-xl border border-zinc-200 bg-white px-3 text-sm text-zinc-900 shadow-sm outline-none ring-[var(--color-primary)] focus:ring-2 dark:border-zinc-600 dark:bg-zinc-900 dark:text-white"
                        />
                        <p v-if="folderForm.errors.name" class="mt-1.5 text-sm text-red-600 dark:text-red-400">
                            {{ folderForm.errors.name }}
                        </p>
                    </div>
                    <div>
                        <div class="mb-1.5 flex items-center justify-between gap-2">
                            <p class="text-sm font-medium text-zinc-800 dark:text-zinc-200">
                                Produtos na pasta
                                <span class="font-normal text-zinc-500">({{ folderForm.product_ids.length }})</span>
                            </p>
                            <div class="flex items-center gap-2 text-xs">
                                <button
                                    type="button"
                                    class="font-medium text-zinc-600 hover:text-zinc-900 dark:text-zinc-400 dark:hover:text-white"
                                    @click="selectFilteredFolderProducts"
                                >
                                    Marcar visíveis
                                </button>
                                <button
                                    type="button"
                                    class="font-medium text-zinc-600 hover:text-zinc-900 dark:text-zinc-400 dark:hover:text-white"
                                    @click="clearFolderProducts"
                                >
                                    Limpar
                                </button>
                            </div>
                        </div>
                        <input
                            v-model="folderProductQuery"
                            type="search"
                            placeholder="Buscar produto"
                            class="mb-2 h-9 w-full rounded-xl border border-zinc-200 bg-white px-3 text-sm text-zinc-900 shadow-sm outline-none ring-[var(--color-primary)] focus:ring-2 dark:border-zinc-600 dark:bg-zinc-900 dark:text-white"
                        />
                        <div class="max-h-64 overflow-y-auto rounded-xl border border-zinc-200 dark:border-zinc-700">
                            <p
                                v-if="!folderProducts.length"
                                class="px-3 py-6 text-center text-sm text-zinc-500"
                            >
                                Você ainda não tem produtos para colocar na pasta.
                            </p>
                            <p
                                v-else-if="!filteredFolderProducts.length"
                                class="px-3 py-6 text-center text-sm text-zinc-500"
                            >
                                Nenhum produto com esse nome.
                            </p>
                            <label
                                v-for="product in filteredFolderProducts"
                                :key="product.id"
                                class="flex cursor-pointer items-center gap-3 border-b border-zinc-100 px-3 py-2.5 last:border-b-0 hover:bg-zinc-50 dark:border-zinc-700/80 dark:hover:bg-zinc-700/40"
                            >
                                <input
                                    type="checkbox"
                                    class="h-4 w-4 rounded border-zinc-300 text-[var(--color-primary)] focus:ring-[var(--color-primary)]"
                                    :checked="isFolderProductSelected(product.id)"
                                    @change="toggleFolderProduct(product.id)"
                                />
                                <span class="min-w-0 flex-1 truncate text-sm text-zinc-800 dark:text-zinc-100">
                                    {{ product.name }}
                                </span>
                            </label>
                        </div>
                        <p v-if="folderForm.errors.product_ids" class="mt-1.5 text-sm text-red-600 dark:text-red-400">
                            {{ folderForm.errors.product_ids }}
                        </p>
                    </div>
                </div>
                <div class="flex justify-end gap-3 border-t border-zinc-200 px-5 py-4 dark:border-zinc-700">
                    <Button type="button" variant="outline" :disabled="folderForm.processing" @click="closeFolderModal">
                        Cancelar
                    </Button>
                    <Button type="submit" :disabled="folderForm.processing || !folderForm.name.trim()">
                        {{ editingFolder ? 'Salvar pasta' : 'Criar pasta' }}
                    </Button>
                </div>
            </form>
        </div>
    </Teleport>

    <Teleport to="body">
        <div
            v-if="folderToDelete"
            class="fixed inset-0 z-[100002] flex items-center justify-center p-4"
            role="dialog"
            aria-modal="true"
            aria-labelledby="delete-folder-modal-title"
        >
            <div
                class="fixed inset-0 bg-zinc-900/60 dark:bg-zinc-950/70"
                aria-hidden="true"
                @click="folderToDelete = null"
            />
            <div class="relative w-full max-w-sm rounded-xl border border-zinc-200 bg-white p-5 shadow-xl dark:border-zinc-700 dark:bg-zinc-800">
                <h2 id="delete-folder-modal-title" class="text-lg font-semibold text-zinc-900 dark:text-white">
                    Excluir pasta?
                </h2>
                <p class="mt-2 text-sm text-zinc-600 dark:text-zinc-400">
                    A pasta
                    <strong class="text-zinc-900 dark:text-white">"{{ folderToDelete?.name }}"</strong>
                    sai da sua organização. Os produtos continuam na conta.
                </p>
                <div class="mt-5 flex justify-end gap-3">
                    <Button variant="outline" @click="folderToDelete = null">
                        Cancelar
                    </Button>
                    <Button variant="destructive" @click="confirmDestroyFolder">
                        Excluir pasta
                    </Button>
                </div>
            </div>
        </div>
    </Teleport>

    <!-- Modal de confirmação de exclusão -->
    <Teleport to="body">
        <div
            v-if="productToDelete"
            class="fixed inset-0 z-[100002] flex items-center justify-center p-4"
            role="dialog"
            aria-modal="true"
            aria-labelledby="delete-modal-title"
        >
            <div
                class="fixed inset-0 bg-zinc-900/60 dark:bg-zinc-950/70"
                aria-hidden="true"
                @click="closeDeleteModal"
            />
            <div
                class="relative w-full max-w-sm rounded-xl border border-zinc-200 bg-white p-5 shadow-xl dark:border-zinc-700 dark:bg-zinc-800"
            >
                <h2 id="delete-modal-title" class="text-lg font-semibold text-zinc-900 dark:text-white">
                    Excluir produto?
                </h2>
                <p class="mt-2 text-sm text-zinc-600 dark:text-zinc-400">
                    Tem certeza que deseja excluir
                    <strong class="text-zinc-900 dark:text-white">"{{ productToDelete?.name }}"</strong>?
                    Esta ação não pode ser desfeita.
                </p>
                <div class="mt-5 flex gap-3 justify-end">
                    <Button variant="outline" @click="closeDeleteModal">
                        Cancelar
                    </Button>
                    <Button variant="destructive" @click="confirmDestroy">
                        Excluir
                    </Button>
                </div>
            </div>
        </div>
    </Teleport>

    <ProductExportModal :product="exportingProduct" @close="exportingProduct = null" />
    <ProdutoCreateSidebar
        :open="sidebarOpen"
        :product-types="productTypes"
        :billing-types="billingTypes"
        :product-categories="productCategories"
        :exchange-rates="exchange_rates"
        :plugin-form-sections="plugin_form_sections"
        :checkout-gateway-ui="checkout_gateway_ui"
        :bundle-candidates="bundle_candidates"
        :telegram-delivery="telegram_delivery"
        @close="closeSidebar"
        @success="closeSidebar"
    />
</template>
