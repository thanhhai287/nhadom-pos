<template>
    <div class="pos-app">
        <div class="pos-workspace">
            <CategoryBar
                :categories="categoriesList"
                :active-category-id="categoryId"
                :loading="isLoadingCatalog"
                @select="selectCategory"
            />

            <div class="pos-catalog-column">
                <ProductSearch
                    ref="searchRef"
                    v-model="searchQuery"
                />

                <ProductGrid
                    :products="filteredProducts"
                    :loading="isLoadingCatalog"
                    :error="catalogError"
                    :cart-quantities="quantityByProductId"
                    @select-product="handleAddProduct"
                    @increase-product="handleIncreaseProduct"
                    @decrease-product="handleDecreaseProduct"
                    @retry="loadCatalog"
                />
            </div>

            <div
                v-if="isMobileCartOpen"
                class="pos-mobile-backdrop"
                aria-hidden="true"
                @click="isMobileCartOpen = false"
            ></div>

            <CartPanel
                :items="items"
                :selected-item-id="selectedItemId"
                :total-quantity="totalQuantity"
                :total-price="totalPrice"
                :mobile-open="isMobileCartOpen"
                @select-item="selectItem"
                @increase-item="increaseItem"
                @decrease-item="decreaseItem"
                @remove-item="removeItem"
                @toggle-note="toggleNote"
                @update-note="handleUpdateNote"
                @open-checkout="openCheckout"
                @copy-receipt="captureAndSave"
                @close-mobile="isMobileCartOpen = false"
            />
        </div>

        <div v-if="items.length > 0 && isSmallDevice" class="pos-mobile-cart-bar">
            <button
                type="button"
                class="pos-btn pos-btn--secondary"
                @click="isMobileCartOpen = true"
            >
                <i class="bi bi-bag" aria-hidden="true"></i>
                <span class="pos-badge">{{ totalQuantity }}</span>
                <span>Giỏ hàng</span>
            </button>
            <button
                type="button"
                class="pos-btn pos-btn--primary"
                @click="openCheckout"
            >
                <span>Thanh toán</span>
                <strong>{{ formatPrice(totalPrice) }}</strong>
            </button>
        </div>

        <CheckoutModal
            :open="isShowCheckout"
            :items="items"
            :total-quantity="totalQuantity"
            :total-price="totalPrice"
            :paid="paid"
            :formatted-paid="formattedPaid"
            :payment-method="paymentMethod"
            :quick-cash-suggestions="quickCashSuggestions"
            :is-submitting="isSubmitting"
            :error="checkoutError"
            @close="closeCheckout"
            @confirm="submitSale"
            @update:formatted-paid="formattedPaid = $event"
            @update:payment-method="paymentMethod = $event"
            @select-cash="setPaid"
        />

        <PaymentSuccess
            :sale="completedSale"
            :copy-feedback="copyFeedback"
            @print="printReceipt"
            @copy-receipt="captureAndSave"
            @new-order="startNewOrder"
        />

        <div ref="screenshotWrapperRef" class="pos-receipt-capture" aria-hidden="true">
            <div ref="screenshotElementRef" class="pos-receipt-capture__sheet">
                <div v-if="completedSale" class="pos-receipt-capture__header">
                    <strong>HÓA ĐƠN BÁN HÀNG</strong>
                    <div class="pos-receipt-capture__sub">Mã đơn: {{ completedSale.reference }}</div>
                </div>
                <div
                    v-for="item in receiptPreviewItems"
                    :key="'receipt-' + item.id"
                    class="pos-receipt-capture__line"
                >
                    <div class="pos-receipt-capture__line-main">
                        <span class="pos-receipt-capture__line-name">{{ item.product_name }}</span>
                        <span>
                            <strong class="pos-receipt-capture__line-qty">{{ item.quantity }}</strong>
                            x {{ formatPrice(item.product_price) }}
                        </span>
                    </div>
                    <div v-if="item.note" class="pos-receipt-capture__line-note">
                        Ghi chú: {{ item.note }}
                    </div>
                </div>
                <div class="pos-receipt-capture__totals">
                    <div class="pos-receipt-capture__total-row">
                        <strong>Tổng ({{ receiptPreviewQuantity }} SP)</strong>
                        <strong>{{ formatPrice(receiptPreviewTotal) }}</strong>
                    </div>
                    <div v-if="completedSale" class="pos-receipt-capture__total-row">
                        <span>Tiền thừa</span>
                        <span>{{ formatPrice(completedSale.change) }}</span>
                    </div>
                </div>
            </div>
        </div>
    </div>
</template>

<script setup>
import html2canvas from 'html2canvas';
import { computed, onBeforeUnmount, onMounted, ref } from 'vue';
import {
    extractApiError,
    fetchPosCategories,
    fetchPosProducts,
    submitPosCheckout,
} from './api';
import CartPanel from './components/CartPanel.vue';
import CategoryBar from './components/CategoryBar.vue';
import CheckoutModal from './components/CheckoutModal.vue';
import PaymentSuccess from './components/PaymentSuccess.vue';
import ProductGrid from './components/ProductGrid.vue';
import ProductSearch from './components/ProductSearch.vue';
import { useCart } from './composables/useCart';
import { useMedia } from './composables/useMedia';
import { formatPrice, useMoney } from './composables/useMoney';

const props = defineProps({
    products_url: {
        type: String,
        default: '',
    },
    categories_url: {
        type: String,
        default: '',
    },
    sale_store: {
        type: String,
        default: '',
    },
    productsUrl: {
        type: String,
        default: '',
    },
    categoriesUrl: {
        type: String,
        default: '',
    },
    saleStore: {
        type: String,
        default: '',
    },
});

const resolvedProductsUrl = computed(() => props.productsUrl || props.products_url || '/app/pos/products');
const resolvedCategoriesUrl = computed(() => props.categoriesUrl || props.categories_url || '/app/pos/categories');
const resolvedCheckoutUrl = computed(() => props.saleStore || props.sale_store || '/app/pos/checkout');

const {
    items,
    selectedItemId,
    totalPrice,
    totalQuantity,
    quantityByProductId,
    addProduct,
    selectItem,
    increaseItem,
    decreaseItem,
    removeItem,
    toggleNote,
    updateNote,
    ensureClientUuid,
    buildCheckoutItemsPayload,
    clearCart,
} = useCart();

const {
    paid,
    formattedPaid,
    quickCashSuggestions,
    setPaid,
    syncPaidToTotal,
    resetPaid,
} = useMoney(totalPrice);

const isSmallDevice = useMedia('only screen and (max-width: 767.98px)');

const allProducts = ref([]);
const categoriesList = ref([]);
const categoryId = ref(0);
const searchQuery = ref('');
const isLoadingCatalog = ref(true);
const catalogError = ref('');

const isMobileCartOpen = ref(false);
const isShowCheckout = ref(false);
const paymentMethod = ref('Cash');
const isSubmitting = ref(false);
const checkoutError = ref('');
const completedSale = ref(null);
const copyFeedback = ref('');

const searchRef = ref(null);
const screenshotWrapperRef = ref(null);
const screenshotElementRef = ref(null);

const filteredProducts = computed(() => {
    const keyword = searchQuery.value.trim().toLowerCase();

    return allProducts.value.filter((product) => {
        if (categoryId.value !== 0 && product.category_id !== categoryId.value) {
            return false;
        }

        if (!keyword) {
            return true;
        }

        const nameMatch = String(product.product_name || '').toLowerCase().includes(keyword);
        const codeMatch = String(product.product_code || '').toLowerCase().includes(keyword);
        const barcodeMatch = String(product.barcode || '').toLowerCase().includes(keyword);

        return nameMatch || codeMatch || barcodeMatch;
    });
});

const receiptPreviewItems = computed(() => (completedSale.value ? completedSale.value.items : items.value));
const receiptPreviewQuantity = computed(() => (completedSale.value ? completedSale.value.quantity : totalQuantity.value));
const receiptPreviewTotal = computed(() => (completedSale.value ? completedSale.value.total : totalPrice.value));

async function loadCatalog() {
    isLoadingCatalog.value = true;
    catalogError.value = '';

    try {
        const [products, categories] = await Promise.all([
            fetchPosProducts(resolvedProductsUrl.value),
            fetchPosCategories(resolvedCategoriesUrl.value),
        ]);
        allProducts.value = products;
        categoriesList.value = categories;
    } catch (error) {
        catalogError.value = 'Không thể tải danh sách sản phẩm. Vui lòng kiểm tra kết nối mạng và thử lại.';
    } finally {
        isLoadingCatalog.value = false;
    }
}

function selectCategory(category) {
    categoryId.value = category ? Number(category.id) : 0;
}

function handleAddProduct(product) {
    addProduct(product, 1);
}

function handleIncreaseProduct(product) {
    increaseItem(product.id);
}

function handleDecreaseProduct(product) {
    decreaseItem(product.id);
}

function handleUpdateNote({ item, note }) {
    updateNote(item.id, note);
}

function openCheckout() {
    if (items.value.length === 0) {
        return;
    }
    checkoutError.value = '';
    syncPaidToTotal();
    isMobileCartOpen.value = false;
    isShowCheckout.value = true;
}

function closeCheckout() {
    if (isSubmitting.value) {
        return;
    }
    checkoutError.value = '';
    isShowCheckout.value = false;
}

async function submitSale() {
    if (isSubmitting.value || items.value.length === 0 || paid.value < totalPrice.value) {
        return;
    }

    isSubmitting.value = true;
    checkoutError.value = '';

    const clientUuid = ensureClientUuid();
    const itemsSnapshot = items.value.map((entry) => ({ ...entry }));
    const quantitySnapshot = totalQuantity.value;

    const payload = {
        items: buildCheckoutItemsPayload(),
        customer_id: null,
        payment_method: paymentMethod.value === 'Bank Transfer' ? 'bank_transfer' : 'cash',
        paid_amount: Math.round(paid.value),
        client_uuid: clientUuid,
    };

    try {
        const response = await submitPosCheckout(payload, resolvedCheckoutUrl.value);

        isShowCheckout.value = false;
        checkoutError.value = '';
        copyFeedback.value = '';

        completedSale.value = {
            sale_id: response.sale_id,
            reference: response.reference,
            total: response.total,
            change: response.change,
            print_url: response.print_url,
            items: itemsSnapshot,
            quantity: quantitySnapshot,
        };

        for (const sold of itemsSnapshot) {
            const found = allProducts.value.find((product) => product.id === sold.id);
            if (found && typeof found.quantity === 'number') {
                found.quantity -= sold.quantity;
            }
        }

        clearCart();
    } catch (error) {
        checkoutError.value = extractApiError(error);
    } finally {
        isSubmitting.value = false;
    }
}

function printReceipt() {
    if (completedSale.value && completedSale.value.print_url) {
        window.open(completedSale.value.print_url, '_blank', 'noopener');
    }
}

function startNewOrder() {
    completedSale.value = null;
    copyFeedback.value = '';
    checkoutError.value = '';
    resetPaid();
    paymentMethod.value = 'Cash';
}

async function captureAndSave() {
    const element = screenshotElementRef.value;
    if (!element) {
        return;
    }

    try {
        const canvas = await html2canvas(element, { backgroundColor: '#ffffff' });
        const dataUrl = canvas.toDataURL('image/png');

        try {
            const response = await fetch(dataUrl);
            const blob = await response.blob();

            await navigator.clipboard.write([
                new ClipboardItem({ 'image/png': blob }),
            ]);

            copyFeedback.value = 'Đã sao chép ảnh hóa đơn vào bộ nhớ tạm.';
        } catch (clipboardError) {
            const downloadLink = document.createElement('a');
            downloadLink.href = dataUrl;
            downloadLink.download = completedSale.value
                ? `hoa-don-${completedSale.value.reference}.png`
                : 'hoa-don.png';
            downloadLink.click();
            copyFeedback.value = 'Đã tải ảnh hóa đơn xuống thiết bị.';
        }
    } catch (error) {
        copyFeedback.value = 'Không thể tạo ảnh hóa đơn. Vui lòng thử in hóa đơn.';
    }
}

function handleGlobalKeydown(event) {
    if (completedSale.value && event.key === 'Enter') {
        event.preventDefault();
        startNewOrder();
    }
}

onMounted(() => {
    loadCatalog();
    window.addEventListener('keydown', handleGlobalKeydown);
});

onBeforeUnmount(() => {
    window.removeEventListener('keydown', handleGlobalKeydown);
});
</script>
