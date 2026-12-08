<template>
    <div class="pos-app">
        <div v-if="toasts.length > 0" class="pos-toast-stack" aria-live="assertive">
            <div
                v-for="toast in toasts"
                :key="toast.id"
                class="pos-toast"
                :class="`pos-toast--${toast.type}`"
                role="status"
            >
                <span>{{ toast.message }}</span>
                <button
                    type="button"
                    class="pos-btn pos-btn--icon pos-toast__close"
                    aria-label="Đóng thông báo"
                    @click="dismissToast(toast.id)"
                >
                    <i class="bi bi-x" aria-hidden="true"></i>
                </button>
            </div>
        </div>

        <OrderTabsBar
            :tabs="tabs"
            :active-tab-id="activeTabId"
            :can-add-tab="canAddTab"
            @switch-tab="handleSwitchTab"
            @add-tab="handleAddTab"
            @close-tab="handleRequestCloseTab"
        >
            <template #actions>
                <span
                    v-if="isOffline"
                    class="pos-offline-pill"
                    data-testid="pos-offline-indicator"
                    title="Thiết bị đang mất kết nối mạng — chế độ bán ngoại tuyến"
                >
                    <i class="bi bi-wifi-off" aria-hidden="true"></i>
                    <span>Đang ngoại tuyến</span>
                </span>
                <button
                    v-if="pendingOfflineCount > 0 || priceDiscrepancyAlerts.length > 0 || offlineSessionExpired"
                    type="button"
                    class="pos-btn pos-shift-pill pos-offline-queue-pill"
                    :class="{
                        'is-syncing': isSyncingOffline,
                        'is-attention': offlineNeedsAttentionCount > 0 || offlineSessionExpired,
                    }"
                    data-testid="pos-offline-queue-badge"
                    @click="isShowOfflineQueueModal = true"
                >
                    <i
                        class="bi"
                        :class="isSyncingOffline ? 'bi-arrow-repeat' : 'bi-cloud-arrow-up-fill'"
                        aria-hidden="true"
                    ></i>
                    <span v-if="pendingOfflineCount > 0">{{ pendingOfflineCount }} đơn chờ đồng bộ</span>
                    <span v-else-if="offlineSessionExpired">Cần đăng nhập đồng bộ</span>
                    <span v-else>Lệch giá ({{ priceDiscrepancyAlerts.length }})</span>
                </button>
                <button
                    type="button"
                    class="pos-btn pos-shift-pill pos-focus-pill"
                    :class="{ 'is-active': isFocusMode }"
                    data-testid="pos-toggle-focus-mode"
                    :aria-pressed="isFocusMode ? 'true' : 'false'"
                    :title="isFocusMode ? 'Thu về khung chuẩn — hiện lại thanh điều hướng' : 'Mở rộng toàn màn hình quầy thu ngân'"
                    @click="toggleFocusMode"
                >
                    <i
                        class="bi"
                        :class="isFocusMode ? 'bi-fullscreen-exit' : 'bi-arrows-fullscreen'"
                        aria-hidden="true"
                    ></i>
                    <span>{{ isFocusMode ? 'Thu chuẩn' : 'Mở rộng quầy' }}</span>
                </button>
                <button
                    type="button"
                    class="pos-btn pos-btn--outline-accent pos-shift-pill"
                    data-testid="pos-open-customer-display"
                    title="Mở màn hình phụ hướng về khách hàng"
                    @click="openCustomerDisplayWindow"
                >
                    <i class="bi bi-display" aria-hidden="true"></i>
                    <span>Màn hình khách</span>
                </button>
                <a
                    v-if="canCreateSaleReturns"
                    href="/sale-returns/create"
                    class="pos-btn pos-btn--outline-accent pos-shift-pill"
                    title="Trả hàng theo hóa đơn gốc"
                >
                    <i class="bi bi-arrow-return-left" aria-hidden="true"></i>
                    <span>Trả hàng</span>
                </a>
                <button
                    type="button"
                    class="pos-btn pos-shift-pill"
                    :class="currentShift ? 'pos-shift-pill--open' : 'pos-shift-pill--closed'"
                    @click="openShiftModal"
                >
                    <i class="bi bi-cash-coin" aria-hidden="true"></i>
                    <span v-if="currentShift">Ca #{{ currentShift.id }} (Đang mở)</span>
                    <span v-else>Mở ca bán hàng</span>
                </button>
            </template>
        </OrderTabsBar>

        <div v-if="isShiftRequired && !currentShift" class="pos-shift-required-banner" role="alert">
            <div class="pos-shift-required-banner__text">
                <i class="bi bi-exclamation-triangle-fill" aria-hidden="true"></i>
                <span>Cửa hàng yêu cầu mở ca bán hàng trước khi thanh toán đơn hàng.</span>
            </div>
            <button type="button" class="pos-btn pos-btn--primary pos-shift-required-banner__btn" @click="openShiftModal">
                Mở ca ngay
            </button>
        </div>

        <div
            v-if="offlineSessionExpired && offlineSessionExpiredMessage"
            class="pos-offline-banner pos-offline-banner--danger"
            role="alert"
            data-testid="pos-offline-session-banner"
        >
            <div class="pos-offline-banner__text">
                <i class="bi bi-shield-lock-fill" aria-hidden="true"></i>
                <span>{{ offlineSessionExpiredMessage }}</span>
            </div>
            <div class="pos-offline-banner__actions">
                <a href="/login" target="_blank" rel="noopener" class="pos-btn pos-btn--primary">
                    Đăng nhập lại
                </a>
                <button
                    type="button"
                    class="pos-btn pos-btn--secondary"
                    @click="isShowOfflineQueueModal = true"
                >
                    Xem hàng đợi ({{ pendingOfflineCount }})
                </button>
            </div>
        </div>

        <div
            v-if="priceDiscrepancyAlerts.length > 0"
            class="pos-offline-banner pos-offline-banner--warning"
            role="status"
            data-testid="pos-offline-price-banner"
        >
            <div class="pos-offline-banner__text">
                <i class="bi bi-exclamation-triangle-fill" aria-hidden="true"></i>
                <span>
                    Đơn <strong>{{ priceDiscrepancyAlerts[0].reference }}</strong> có thay đổi giá khi đồng bộ:
                    tạm tính {{ formatPrice(priceDiscrepancyAlerts[0].client_expected_total) }}
                    &rarr; thực tế {{ formatPrice(priceDiscrepancyAlerts[0].actual_total) }}
                    ({{ priceDiscrepancyAlerts[0].price_delta > 0 ? '+' : '' }}{{ formatPrice(priceDiscrepancyAlerts[0].price_delta) }}).
                </span>
            </div>
            <div class="pos-offline-banner__actions">
                <button
                    type="button"
                    class="pos-btn pos-btn--secondary"
                    @click="isShowOfflineQueueModal = true"
                >
                    Chi tiết
                </button>
                <button
                    type="button"
                    class="pos-btn pos-btn--outline-accent"
                    @click="dismissPriceAlert(priceDiscrepancyAlerts[0].id)"
                >
                    Đã biết
                </button>
            </div>
        </div>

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
                    :products="allProducts"
                    @select-product="handleSelectFromSearch"
                    @no-match="handleSearchNoMatch"
                    @open-camera="isShowCameraScanner = true"
                    @open-shortcuts="isShowShortcutHelp = true"
                />

                <ProductGrid
                    :products="filteredProducts"
                    :loading="isLoadingCatalog"
                    :error="catalogError"
                    :cart-quantities="quantityByProductId"
                    @select-product="handleAddProduct"
                    @increase-product="handleIncreaseProduct"
                    @decrease-product="handleDecreaseProduct"
                    @retry="loadCatalog()"
                />
            </div>

            <div
                v-if="isMobileCartOpen"
                class="pos-mobile-backdrop"
                aria-hidden="true"
                @click="isMobileCartOpen = false"
            ></div>

            <CartPanel
                :tab-label="activeTab ? activeTab.label : 'Giỏ hàng'"
                :items="items"
                :selected-item-id="selectedItemId"
                :order-note="orderNote"
                :order-discount="orderDiscount"
                :items-subtotal="itemsSubtotal"
                :order-discount-amount="orderDiscountAmount"
                :group-discount-percent="groupDiscountPercent"
                :is-group-discount-applied="isGroupDiscountApplied"
                :eligible-promotions="eligiblePromotions"
                :applied-promotions="appliedPromotions"
                :promotion-discount-amount="promotionDiscountAmount"
                :gift-items="promotionGiftItems"
                :applied-voucher="appliedVoucher"
                :voucher-discount-amount="voucherDiscountAmount"
                :is-voucher-below-min-order="isVoucherBelowMinOrder"
                :is-applying-voucher="isApplyingVoucher"
                :voucher-error="voucherError"
                :total-quantity="totalQuantity"
                :total-price="totalPrice"
                :can-discount="canDiscount"
                :mobile-open="isMobileCartOpen"
                @select-item="selectItem"
                @increase-item="increaseItem"
                @decrease-item="decreaseItem"
                @update-quantity="handleUpdateQuantity"
                @change-unit="handleChangeItemUnit"
                @remove-item="removeItem"
                @toggle-note="toggleNote"
                @update-note="handleUpdateNote"
                @toggle-discount="toggleItemDiscount"
                @update-discount="handleUpdateItemDiscount"
                @update:order-note="orderNote = $event"
                @update:order-discount="setOrderDiscount"
                @toggle-promotion="togglePromotionSelection"
                @apply-voucher="handleApplyVoucher"
                @remove-voucher="handleRemoveVoucher"
                @open-checkout="openCheckout"
                @copy-receipt="captureAndSave"
                @close-mobile="isMobileCartOpen = false"
            >
                <template #customer>
                    <CustomerPicker
                        ref="customerInputRef"
                        :customer="customer"
                        :customers-url="resolvedCustomersUrl"
                        @select="handleSelectCustomer"
                        @reset="resetCustomerToWalkIn"
                        @open-create="handleOpenQuickCreateCustomer"
                    />
                </template>
            </CartPanel>
        </div>

        <div v-if="items.length > 0 && isSmallDevice" class="pos-mobile-cart-bar">
            <button
                type="button"
                class="pos-btn pos-btn--secondary"
                @click="isMobileCartOpen = true"
            >
                <i class="bi bi-bag" aria-hidden="true"></i>
                <span class="pos-badge">{{ totalQuantity }}</span>
                <span>{{ activeTab ? activeTab.label : 'Giỏ hàng' }}</span>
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
            :customer="customer"
            :items="items"
            :total-quantity="totalQuantity"
            :items-subtotal="itemsSubtotal"
            :order-discount-amount="orderDiscountAmount"
            :promotion-discount-amount="promotionDiscountAmount"
            :applied-promotions="appliedPromotions"
            :gift-items="promotionGiftItems"
            :applied-voucher="appliedVoucher"
            :voucher-discount-amount="voucherDiscountAmount"
            :total-price="totalPrice"
            :payments="paymentRows"
            :quick-cash-suggestions="quickCashSuggestions"
            :can-sell-on-credit="canSellOnCredit"
            :sell-on-credit="sellOnCredit"
            :vietqr-config="resolvedVietqrConfig"
            :loyalty-config="resolvedLoyaltyConfig"
            :payment-ref="currentPaymentRef"
            :is-polling-webhook="isPollingWebhook"
            :webhook-confirmed="webhookConfirmed"
            :is-submitting="isSubmitting"
            :is-offline="isOffline"
            :error="checkoutError"
            :einvoice-buyer="einvoiceBuyer"
            @close="closeCheckout"
            @confirm="submitSale"
            @add-payment="handleAddPaymentRow"
            @update-payment="handleUpdatePaymentRow"
            @remove-payment="handleRemovePaymentRow"
            @select-cash="handleSelectQuickCash"
            @update:sell-on-credit="sellOnCredit = $event"
            @update:einvoice-buyer="einvoiceBuyer = $event"
        />

        <PaymentSuccess
            :sale="completedSale"
            :default-paper-size="resolvedPaperSize"
            :copy-feedback="copyFeedback"
            @print="printReceipt"
            @copy-receipt="captureAndSave"
            @new-order="startNewOrder"
        />

        <QuickCreateCustomerModal
            :open="isShowQuickCustomerModal"
            :initial-query="quickCustomerSeedQuery"
            :customers-url="resolvedCustomersUrl"
            :provinces-url="resolvedProvincesUrl"
            @close="isShowQuickCustomerModal = false"
            @created="handleCustomerCreated"
        />

        <CameraScannerModal
            :open="isShowCameraScanner"
            :scan-status="cameraScanStatus"
            @close="closeCameraScanner"
            @scanned="handleCameraScanned"
        />

        <ShortcutHelpModal
            :open="isShowShortcutHelp"
            @close="isShowShortcutHelp = false"
        />

        <ConfirmCloseTabModal
            :tab="pendingCloseTab"
            @confirm="confirmCloseTab()"
            @cancel="cancelCloseTab()"
        />

        <CashShiftModal
            :open="isShowShiftModal"
            :require-shift="isShiftRequired"
            :shift="currentShift"
            :summary="currentShiftSummary"
            :closed-report="lastClosedShiftReport"
            :is-submitting="isShiftSubmitting"
            :error="shiftModalError"
            @close="closeShiftModal"
            @open-shift="handleOpenShift"
            @close-shift="handleCloseShift"
            @print-handover="handlePrintShiftHandover"
            @start-open-form="lastClosedShiftReport = null"
        />

        <VariantPickerModal
            :product="variantPickerProduct"
            @close="variantPickerProduct = null"
            @select="handleVariantPicked"
        />

        <OfflineQueueModal
            :open="isShowOfflineQueueModal"
            :is-offline="isOffline"
            :is-syncing="isSyncingOffline"
            :orders="queuedOfflineOrders"
            :price-alerts="priceDiscrepancyAlerts"
            :session-expired="offlineSessionExpired"
            :session-expired-message="offlineSessionExpiredMessage"
            :current-user-id="resolvedCurrentUserId"
            @close="isShowOfflineQueueModal = false"
            @sync-now="handleSyncOfflineNow"
            @confirm-adjusted="handleConfirmAdjustedOfflineOrder"
            @retry-order="handleRetryOfflineOrder"
            @discard-order="handleDiscardOfflineOrder"
            @dismiss-price-alert="dismissPriceAlert"
        />

        <iframe
            ref="printIframeRef"
            class="pos-print-iframe"
            title="Khung in hóa đơn trực tiếp"
            aria-hidden="true"
        ></iframe>

        <div ref="screenshotWrapperRef" class="pos-receipt-capture" aria-hidden="true">
            <div ref="screenshotElementRef" class="pos-receipt-capture__sheet">
                <div v-if="completedSale" class="pos-receipt-capture__header">
                    <strong>HÓA ĐƠN BÁN HÀNG</strong>
                    <div class="pos-receipt-capture__sub">Mã đơn: {{ completedSale.reference }}</div>
                    <div v-if="completedSale.customer_name" class="pos-receipt-capture__sub">
                        Khách hàng: {{ completedSale.customer_name }}
                    </div>
                </div>
                <div
                    v-for="item in receiptPreviewItems"
                    :key="'receipt-' + (item.line_key || item.id)"
                    class="pos-receipt-capture__line"
                >
                    <div class="pos-receipt-capture__line-main">
                        <span class="pos-receipt-capture__line-name">
                            {{ item.product_name }}
                            <template v-if="item.variant_label"> ({{ item.variant_label }})</template>
                        </span>
                        <span>
                            <strong class="pos-receipt-capture__line-qty">
                                {{ item.quantity }}{{ item.unit_name ? ' ' + item.unit_name : '' }}
                            </strong>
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
                    <div v-if="completedSale && completedSale.due > 0" class="pos-receipt-capture__total-row">
                        <span>Ghi nợ còn lại</span>
                        <span>{{ formatPrice(completedSale.due) }}</span>
                    </div>
                    <div v-else-if="completedSale" class="pos-receipt-capture__total-row">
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
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import {
    closePosCashShift,
    extractApiError,
    fetchCurrentCashShift,
    fetchPosCategories,
    fetchPosPaymentStatus,
    fetchPosPriceLists,
    fetchPosProducts,
    fetchPosPromotions,
    isNetworkError,
    openPosCashShift,
    submitPosCheckout,
    validatePosVoucher,
} from './api';
import CameraScannerModal from './components/CameraScannerModal.vue';
import CartPanel from './components/CartPanel.vue';
import CashShiftModal from './components/CashShiftModal.vue';
import CategoryBar from './components/CategoryBar.vue';
import CheckoutModal from './components/CheckoutModal.vue';
import ConfirmCloseTabModal from './components/ConfirmCloseTabModal.vue';
import CustomerPicker from './components/CustomerPicker.vue';
import OrderTabsBar from './components/OrderTabsBar.vue';
import PaymentSuccess from './components/PaymentSuccess.vue';
import ProductGrid from './components/ProductGrid.vue';
import ProductSearch from './components/ProductSearch.vue';
import QuickCreateCustomerModal from './components/QuickCreateCustomerModal.vue';
import ShortcutHelpModal from './components/ShortcutHelpModal.vue';
import VariantPickerModal from './components/VariantPickerModal.vue';
import OfflineQueueModal from './components/OfflineQueueModal.vue';
import { useUsbScanner } from './composables/useBarcodeScanner';
import { useMedia } from './composables/useMedia';
import { buildQuickCashSuggestions, formatPrice } from './composables/useMoney';
import { MAX_POS_TABS, useOrderTabs } from './composables/useOrderTabs';
import { usePosFocusMode } from './composables/usePosFocusMode';
import { isActivationTarget, isEditableTarget } from './composables/useShortcutGuard';
import {
    findCatalogMatchByExactCode,
    matchesProductQuery,
} from './composables/useProductSearch';
import { playBeep, vibrateSuccess } from './composables/useSound';
import { makePaymentRefFromUuid } from './composables/useVietQr';
import { formatStockQuantity } from './stockFormat';
import {
    buildCustomerDisplaySnapshot,
    createPosCustomerDisplayBroadcaster,
} from './composables/useCustomerDisplayChannel';
import {
    loadCatalogFromIndexedDb,
    saveCatalogToIndexedDb,
    updateCachedProductsStock,
} from './offline/posDb';
import {
    OFFLINE_CASH_ONLY_MESSAGE,
    useOfflineQueue,
    validateOfflineCheckout,
} from './offline/useOfflineQueue';

const props = defineProps({
    products_url: {
        type: String,
        default: '',
    },
    categories_url: {
        type: String,
        default: '',
    },
    price_lists_url: {
        type: String,
        default: '',
    },
    promotions_url: {
        type: String,
        default: '',
    },
    voucher_validate_url: {
        type: String,
        default: '',
    },
    customers_url: {
        type: String,
        default: '',
    },
    provinces_url: {
        type: String,
        default: '',
    },
    sale_store: {
        type: String,
        default: '',
    },
    csrf_token_url: {
        type: String,
        default: '',
    },
    customer_display_url: {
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
    priceListsUrl: {
        type: String,
        default: '',
    },
    promotionsUrl: {
        type: String,
        default: '',
    },
    voucherValidateUrl: {
        type: String,
        default: '',
    },
    customersUrl: {
        type: String,
        default: '',
    },
    provincesUrl: {
        type: String,
        default: '',
    },
    saleStore: {
        type: String,
        default: '',
    },
    csrfTokenUrl: {
        type: String,
        default: '',
    },
    customerDisplayUrl: {
        type: String,
        default: '',
    },
    permissions: {
        type: Array,
        default: () => [],
    },
    vietqr_config: {
        type: Object,
        default: null,
    },
    vietqrConfig: {
        type: Object,
        default: null,
    },
    payment_status_base_url: {
        type: String,
        default: '',
    },
    paymentStatusBaseUrl: {
        type: String,
        default: '',
    },
    receipt_config: {
        type: Object,
        default: null,
    },
    receiptConfig: {
        type: Object,
        default: null,
    },
    shift_config: {
        type: Object,
        default: null,
    },
    shiftConfig: {
        type: Object,
        default: null,
    },
    loyalty_config: {
        type: Object,
        default: null,
    },
    loyaltyConfig: {
        type: Object,
        default: null,
    },
    current_user_id: {
        type: [Number, String],
        default: null,
    },
    currentUserId: {
        type: [Number, String],
        default: null,
    },
});

const resolvedCurrentUserId = computed(() => {
    const raw = props.currentUserId ?? props.current_user_id;
    return raw === null || raw === undefined || raw === '' ? null : raw;
});

const resolvedProductsUrl = computed(() => props.productsUrl || props.products_url || '/app/pos/products');
const resolvedCategoriesUrl = computed(() => props.categoriesUrl || props.categories_url || '/app/pos/categories');
const resolvedPriceListsUrl = computed(() => props.priceListsUrl || props.price_lists_url || '/app/pos/price-lists');
const resolvedPromotionsUrl = computed(() => props.promotionsUrl || props.promotions_url || '/app/pos/promotions');
const resolvedVoucherValidateUrl = computed(
    () => props.voucherValidateUrl || props.voucher_validate_url || '/app/pos/vouchers/validate'
);
const resolvedCustomersUrl = computed(() => props.customersUrl || props.customers_url || '/app/pos/customers');
const resolvedProvincesUrl = computed(
    () => props.provincesUrl || props.provinces_url || '/app/pos/locations/provinces'
);
const resolvedCheckoutUrl = computed(() => props.saleStore || props.sale_store || '/app/pos/checkout');
const resolvedCsrfTokenUrl = computed(
    () => props.csrfTokenUrl || props.csrf_token_url || '/app/pos/csrf-token'
);
const resolvedCustomerDisplayUrl = computed(
    () => props.customerDisplayUrl || props.customer_display_url || '/app/pos/customer-display'
);
const resolvedPaymentStatusBaseUrl = computed(
    () => props.paymentStatusBaseUrl || props.payment_status_base_url || '/app/pos/payment-status'
);
const resolvedVietqrConfig = computed(() => props.vietqrConfig || props.vietqr_config || null);
const resolvedReceiptConfig = computed(() => props.receiptConfig || props.receipt_config || {});
const resolvedPaperSize = computed(() => {
    const raw = String(resolvedReceiptConfig.value?.paper_size || 'k80').toLowerCase();
    return ['k57', 'k80', 'a4'].includes(raw) ? raw : 'k80';
});
const isAutoPrintEnabled = computed(() => Boolean(resolvedReceiptConfig.value?.auto_print));
const resolvedShiftConfig = computed(() => props.shiftConfig || props.shift_config || {});
const resolvedLoyaltyConfig = computed(() => props.loyaltyConfig || props.loyalty_config || null);
const isShiftRequired = ref(Boolean(resolvedShiftConfig.value?.require_shift));
const currentShift = ref(resolvedShiftConfig.value?.shift || null);
const currentShiftSummary = ref(resolvedShiftConfig.value?.summary || null);
const isShowShiftModal = ref(false);
const isShiftSubmitting = ref(false);
const shiftModalError = ref('');
const lastClosedShiftReport = ref(null);

const canDiscount = computed(
    () => Array.isArray(props.permissions) && props.permissions.includes('pos_discount')
);
const canSellOnCredit = computed(
    () => Array.isArray(props.permissions) && props.permissions.includes('pos_sell_on_credit')
);
const canCreateSaleReturns = computed(
    () => Array.isArray(props.permissions) && props.permissions.includes('create_sale_returns')
);

const {
    tabs,
    activeTabId,
    activeTab,
    pendingCloseTab,
    canAddTab,
    items,
    selectedItemId,
    customer,
    orderNote,
    orderDiscount,
    itemsSubtotal,
    groupDiscountPercent,
    isGroupDiscountApplied,
    orderDiscountAmount,
    eligiblePromotions,
    appliedPromotions,
    promotionDiscountAmount,
    promotionGiftItems,
    appliedVoucher,
    voucherDiscountAmount,
    isVoucherBelowMinOrder,
    hasInvalidDiscount,
    totalPrice,
    totalQuantity,
    quantityByProductId,
    addTab,
    switchTab,
    requestCloseTab,
    confirmCloseTab,
    cancelCloseTab,
    clearTabAfterCheckout,
    addProduct,
    changeItemUnit,
    selectItem,
    increaseItem,
    decreaseItem,
    setItemQuantity,
    removeItem,
    toggleNote,
    updateNote,
    toggleItemDiscount,
    updateItemDiscount,
    setOrderDiscount,
    setPriceLists,
    setPromotions,
    setCatalogProductsForPromotions,
    togglePromotionSelection,
    buildPromotionIdsPayload,
    setAppliedVoucher,
    clearAppliedVoucher,
    buildVoucherCodePayload,
    reconcileCartWithCatalog,
    setCustomer,
    resetCustomerToWalkIn,
    ensureClientUuid,
    buildCheckoutItemsPayload,
    buildOrderDiscountPayload,
} = useOrderTabs({ userId: resolvedCurrentUserId.value });

const isSmallDevice = useMedia('only screen and (max-width: 767.98px)');
const { isFocusMode, toggleFocusMode } = usePosFocusMode();

const allProducts = ref([]);
const categoriesList = ref([]);
const categoryId = ref(0);
const searchQuery = ref('');
const isLoadingCatalog = ref(true);
const catalogError = ref('');

const isMobileCartOpen = ref(false);
const isShowCheckout = ref(false);
const isShowCameraScanner = ref(false);
const isShowShortcutHelp = ref(false);
const isShowQuickCustomerModal = ref(false);
const isShowOfflineQueueModal = ref(false);
const quickCustomerSeedQuery = ref('');
const variantPickerProduct = ref(null);
const cameraScanStatus = ref(null);
const paymentRows = ref([{ id: 1, method: 'cash', amount: 0 }]);
let nextPaymentRowId = 2;
const sellOnCredit = ref(false);
const einvoiceBuyer = ref({
    tax_code: '',
    company_name: '',
    company_address: '',
    email: '',
});
function resetEinvoiceBuyer() {
    einvoiceBuyer.value = {
        tax_code: '',
        company_name: '',
        company_address: '',
        email: '',
    };
}
const isSubmitting = ref(false);
const checkoutError = ref('');
const isApplyingVoucher = ref(false);
const voucherError = ref('');
const completedSale = ref(null);
const copyFeedback = ref('');
const isPollingWebhook = ref(false);
const webhookConfirmed = ref(false);
let webhookPollTimer = null;
let webhookPollStartedAt = 0;
const WEBHOOK_POLL_INTERVAL_MS = 3000;
const WEBHOOK_POLL_MAX_MS = 5 * 60 * 1000;

const currentPaymentRef = computed(() => makePaymentRefFromUuid(activeTab.value?.client_uuid || ''));
const bankTransferPaymentTotal = computed(() =>
    paymentRows.value
        .filter((row) => row.method === 'bank_transfer')
        .reduce((sum, row) => sum + Math.max(0, Math.round(Number(row.amount) || 0)), 0)
);

const toasts = ref([]);
let nextToastId = 1;

const {
    isOffline,
    queuedOrders: queuedOfflineOrders,
    pendingCount: pendingOfflineCount,
    needsAttentionCount: offlineNeedsAttentionCount,
    isSyncing: isSyncingOffline,
    sessionExpired: offlineSessionExpired,
    sessionExpiredMessage: offlineSessionExpiredMessage,
    priceDiscrepancyAlerts,
    refreshQueue: refreshOfflineQueue,
    queueOfflineSale,
    syncOfflineOrders,
    confirmAdjustedTotalAndSync,
    retryQueuedOrder,
    discardQueuedOrder,
    dismissPriceAlert,
    setOnlineState,
    attachNetworkListeners,
} = useOfflineQueue({
    checkoutUrl: () => resolvedCheckoutUrl.value,
    csrfTokenUrl: () => resolvedCsrfTokenUrl.value,
    currentUserId: () => resolvedCurrentUserId.value,
    onReconnected: () => {
        pushToast('Đã kết nối lại máy chủ. Đang đồng bộ đơn ngoại tuyến...', 'info', 3500);
        if (catalogLoadedFromCache) {
            loadCatalog({ silent: true });
        }
    },
    onOrderSynced: (order, response) => {
        pushToast(
            `Đã đồng bộ đơn ngoại tuyến ${order.temp_reference} → ${response?.reference || 'thành công'}.`,
            'info',
            4500
        );
    },
    onPriceChanged: (alertEntry) => {
        const sign = alertEntry.price_delta > 0 ? '+' : '';
        pushToast(
            `Đơn ${alertEntry.reference} thay đổi giá khi đồng bộ: ${sign}${formatPrice(alertEntry.price_delta)}.`,
            'error',
            6500
        );
    },
    onOrderNeedsAttention: (order, errorMsg) => {
        pushToast(
            `Đơn ngoại tuyến ${order.temp_reference} cần xác nhận: ${errorMsg}`,
            'error',
            6500
        );
    },
    onSessionExpired: (msg) => {
        pushToast(msg, 'error', 7000);
    },
});
let detachNetworkListeners = null;
let customerDisplayBroadcaster = null;

const customerDisplaySnapshot = computed(() =>
    buildCustomerDisplaySnapshot({
        items: items.value,
        giftItems: promotionGiftItems.value,
        itemsSubtotal: itemsSubtotal.value,
        orderDiscountAmount: orderDiscountAmount.value,
        promotionDiscountAmount: promotionDiscountAmount.value,
        voucherDiscountAmount: voucherDiscountAmount.value,
        appliedPromotions: appliedPromotions.value,
        appliedVoucher: appliedVoucher.value,
        totalQuantity: totalQuantity.value,
        totalPrice: totalPrice.value,
        customer: customer.value,
        isCheckoutOpen: isShowCheckout.value,
        bankTransferAmount: bankTransferPaymentTotal.value,
        paymentRef: currentPaymentRef.value,
        vietqrConfig: resolvedVietqrConfig.value,
        webhookConfirmed: webhookConfirmed.value,
        completedSale: completedSale.value,
    })
);

watch(
    customerDisplaySnapshot,
    (snapshot) => {
        customerDisplayBroadcaster?.broadcastSnapshot(snapshot);
    },
    { deep: true }
);

function openCustomerDisplayWindow() {
    if (typeof window === 'undefined') {
        return;
    }
    window.open(
        resolvedCustomerDisplayUrl.value,
        'nhadom_pos_customer_display',
        'noopener,width=1080,height=768'
    );
}

const searchRef = ref(null);
const customerInputRef = ref(null);
const screenshotWrapperRef = ref(null);
const screenshotElementRef = ref(null);
const printIframeRef = ref(null);

const nonCashPaymentTotal = computed(() =>
    paymentRows.value
        .filter((row) => row.method !== 'cash')
        .reduce((sum, row) => sum + Math.max(0, Math.round(Number(row.amount) || 0)), 0)
);

const remainingForCashSuggestion = computed(() =>
    Math.max(0, totalPrice.value - nonCashPaymentTotal.value)
);

const quickCashSuggestions = computed(() =>
    buildQuickCashSuggestions(remainingForCashSuggestion.value)
);

const filteredProducts = computed(() => {
    return allProducts.value.filter((product) => {
        if (categoryId.value !== 0 && product.category_id !== categoryId.value) {
            return false;
        }
        return matchesProductQuery(product, searchQuery.value);
    });
});

const receiptPreviewItems = computed(() => (completedSale.value ? completedSale.value.items : items.value));
const receiptPreviewQuantity = computed(() => (completedSale.value ? completedSale.value.quantity : totalQuantity.value));
const receiptPreviewTotal = computed(() => (completedSale.value ? completedSale.value.total : totalPrice.value));

function sanitizeDiscountsForUnauthorizedUser() {
    if (canDiscount.value) {
        return;
    }

    for (const tab of tabs.value) {
        tab.orderDiscount = { type: 'amount', value: 0 };
        for (const item of tab.items) {
            item.discount = { type: 'amount', value: 0 };
            item.isShowDiscount = false;
        }
    }
}

function pushToast(message, type = 'error', durationMs = 3500) {
    const id = nextToastId++;
    toasts.value.push({ id, message, type });

    if (durationMs > 0) {
        setTimeout(() => {
            dismissToast(id);
        }, durationMs);
    }
}

function dismissToast(id) {
    const index = toasts.value.findIndex((entry) => entry.id === id);
    if (index !== -1) {
        toasts.value.splice(index, 1);
    }
}

function handleAddTab() {
    const result = addTab();
    if (!result.added) {
        pushToast(`Chỉ được mở tối đa ${MAX_POS_TABS} hóa đơn cùng lúc.`, 'info');
        return;
    }
    searchRef.value?.focusInput?.();
}

function handleSwitchTab(tabId) {
    if (isSubmitting.value) {
        return;
    }
    switchTab(tabId);
    isShowCheckout.value = false;
    checkoutError.value = '';
    voucherError.value = '';
}

function handleRequestCloseTab(tabId) {
    if (isSubmitting.value) {
        return;
    }
    requestCloseTab(tabId);
}

function handleSelectCustomer(selected) {
    setCustomer(selected);
    if (!selected || Number(selected.id) <= 1) {
        sellOnCredit.value = false;
    }
}

function handleOpenQuickCreateCustomer(seedQuery = '') {
    quickCustomerSeedQuery.value = typeof seedQuery === 'string' ? seedQuery : '';
    isShowQuickCustomerModal.value = true;
}

function handleCustomerCreated(created) {
    setCustomer(created);
    isShowQuickCustomerModal.value = false;
    quickCustomerSeedQuery.value = '';
    pushToast(`Đã thêm và chọn khách hàng "${created.customer_name}".`, 'info');
}

let catalogLoadedFromCache = false;
let catalogLoadSeq = 0;

function notifyCartPriceChanges(changes) {
    if (!Array.isArray(changes) || changes.length === 0) {
        return;
    }
    const preview = changes
        .slice(0, 3)
        .map((entry) => {
            const variantPart = entry.variant_label ? ` (${entry.variant_label})` : '';
            return `${entry.product_name}${variantPart}: ${formatPrice(entry.old_price)} → ${formatPrice(entry.new_price)}`;
        })
        .join('; ');
    const more = changes.length > 3 ? ` và ${changes.length - 3} dòng khác` : '';
    pushToast(`Giá bán đã thay đổi, giỏ hàng được cập nhật theo giá mới: ${preview}${more}.`, 'info', 8000);
}

async function applyCachedCatalogFallback(announce = false) {
    try {
        const cached = await loadCatalogFromIndexedDb({ ownerUserId: resolvedCurrentUserId.value });
        if (cached.hasCachedCatalog) {
            allProducts.value = cached.products;
            categoriesList.value = cached.categories;
            setCatalogProductsForPromotions(cached.products);
            setPriceLists(cached.priceLists);
            setPromotions(cached.promotions);
            catalogError.value = '';
            catalogLoadedFromCache = true;
            if (announce) {
                pushToast('Đang ngoại tuyến: đã nạp danh mục sản phẩm lưu trên thiết bị.', 'info', 4500);
            }
            return true;
        }
    } catch (err) {
        // Ignore IndexedDB read failures and fall through to standard catalogError
    }
    return false;
}

/**
 * Load the catalog. On a successful online load every cart line is re-priced from the fresh
 * catalog (the persisted carts may hold stale prices) and the cashier is notified.
 * Returns the list of re-priced cart lines, or null when the catalog could not be refreshed.
 */
async function loadCatalog({ silent = false } = {}) {
    const seq = ++catalogLoadSeq;
    if (!silent) {
        isLoadingCatalog.value = true;
        catalogError.value = '';
    }

    if (isOffline.value) {
        if (!silent || allProducts.value.length === 0) {
            const loadedOffline = await applyCachedCatalogFallback(true);
            if (!loadedOffline && seq === catalogLoadSeq) {
                catalogError.value =
                    'Thiết bị đang ngoại tuyến và chưa có danh mục lưu trữ trên máy. Vui lòng kết nối mạng để tải lần đầu.';
            }
        }
        if (seq === catalogLoadSeq) {
            isLoadingCatalog.value = false;
        }
        return null;
    }

    try {
        const [products, categories, activePriceLists, activePromotions] = await Promise.all([
            fetchPosProducts(resolvedProductsUrl.value),
            fetchPosCategories(resolvedCategoriesUrl.value),
            fetchPosPriceLists(resolvedPriceListsUrl.value).catch(() => []),
            fetchPosPromotions(resolvedPromotionsUrl.value).catch(() => []),
        ]);
        if (seq !== catalogLoadSeq) {
            return null;
        }
        allProducts.value = products;
        categoriesList.value = categories;
        catalogError.value = '';
        catalogLoadedFromCache = false;
        setCatalogProductsForPromotions(products);
        const changes = reconcileCartWithCatalog(products, { priceLists: activePriceLists });
        setPromotions(activePromotions);
        notifyCartPriceChanges(changes);

        saveCatalogToIndexedDb({
            products,
            categories,
            priceLists: activePriceLists,
            promotions: activePromotions,
            ownerUserId: resolvedCurrentUserId.value,
        }).catch(() => {});
        return changes;
    } catch (error) {
        if (seq !== catalogLoadSeq) {
            return null;
        }
        if (isNetworkError(error)) {
            setOnlineState(false);
        }
        if (silent && allProducts.value.length > 0) {
            return null;
        }
        const usedFallback = await applyCachedCatalogFallback(true);
        if (!usedFallback) {
            catalogError.value = 'Không thể tải danh sách sản phẩm. Vui lòng kiểm tra kết nối mạng và thử lại.';
        }
        return null;
    } finally {
        if (seq === catalogLoadSeq) {
            isLoadingCatalog.value = false;
        }
    }
}

function selectCategory(category) {
    categoryId.value = category ? Number(category.id) : 0;
}

function productHasVariants(product) {
    return Boolean(product && Array.isArray(product.variants) && product.variants.length > 0);
}

function handleAddProduct(product) {
    if (productHasVariants(product)) {
        variantPickerProduct.value = product;
        return;
    }
    addProduct(product, 1);
}

function handleVariantPicked({ product, variant }) {
    addProduct(product, 1, { variant });
    variantPickerProduct.value = null;
    playBeep();
}

function handleSelectFromSearch(product) {
    const typedQuery = String(searchQuery.value || '').trim();
    const exactMatch = typedQuery ? findCatalogMatchByExactCode([product], typedQuery) : null;
    if (exactMatch && exactMatch.variant) {
        addProduct(product, 1, { variant: exactMatch.variant });
        playBeep();
        return;
    }
    if (productHasVariants(product)) {
        variantPickerProduct.value = product;
        return;
    }
    if (exactMatch && exactMatch.unit) {
        addProduct(product, 1, { unit: exactMatch.unit });
    } else {
        addProduct(product, 1);
    }
    playBeep();
}

function handleSearchNoMatch(query) {
    pushToast(`Không tìm thấy sản phẩm khớp với "${query}".`, 'error');
}

function handleIncreaseProduct(product) {
    if (productHasVariants(product)) {
        const matchingLines = items.value.filter((entry) => entry.id === product.id);
        if (matchingLines.length === 1) {
            increaseItem(matchingLines[0]);
            return;
        }
        variantPickerProduct.value = product;
        return;
    }
    increaseItem(product.id);
}

function handleDecreaseProduct(product) {
    const matchingLines = items.value.filter((entry) => entry.id === product.id);
    if (matchingLines.length > 0) {
        decreaseItem(matchingLines[matchingLines.length - 1]);
        return;
    }
    decreaseItem(product.id);
}

function handleUpdateQuantity({ item, quantity }) {
    setItemQuantity(item, quantity);
}

function handleChangeItemUnit({ item, unitId }) {
    changeItemUnit(item, unitId);
}

function handleUpdateNote({ item, note }) {
    updateNote(item, note);
}

async function handleApplyVoucher(rawCode) {
    const clean = String(rawCode || '').trim();
    if (!clean || isApplyingVoucher.value) {
        return;
    }
    if (isOffline.value) {
        voucherError.value = 'Đang ngoại tuyến: không thể kiểm tra mã giảm giá mới.';
        return;
    }

    isApplyingVoucher.value = true;
    voucherError.value = '';
    const voucherTabId = activeTabId.value;

    try {
        const payableBeforeVoucher = Math.max(
            0,
            itemsSubtotal.value - orderDiscountAmount.value - promotionDiscountAmount.value
        );
        const result = await validatePosVoucher(
            {
                code: clean,
                order_subtotal: itemsSubtotal.value,
                payable_after_promotions: payableBeforeVoucher,
                customer_id: customer.value?.id ? Number(customer.value.id) : 1,
            },
            resolvedVoucherValidateUrl.value
        );

        // Apply to the tab the code was entered on, even if the cashier switched tabs meanwhile
        if (setAppliedVoucher(result, voucherTabId)) {
            pushToast(`Đã áp dụng mã giảm giá "${result.code}"!`, 'info');
        }
    } catch (err) {
        if (activeTabId.value === voucherTabId) {
            voucherError.value = extractApiError(err, 'Mã giảm giá không hợp lệ hoặc không đủ điều kiện.');
        }
    } finally {
        isApplyingVoucher.value = false;
    }
}

function handleRemoveVoucher() {
    clearAppliedVoucher();
    voucherError.value = '';
}

function handleUpdateItemDiscount({ item, discount }) {
    if (!canDiscount.value) {
        return;
    }
    updateItemDiscount(item, discount);
}

function processScannedBarcode(code, fromCamera = false) {
    const match = findCatalogMatchByExactCode(allProducts.value, code);
    if (match && match.product) {
        if (!match.variant && productHasVariants(match.product)) {
            variantPickerProduct.value = match.product;
            pushToast(`Vui lòng chọn biến thể cho "${match.product.product_name}".`, 'info');
            return true;
        }

        const addedItem = addProduct(match.product, 1, {
            unit: match.unit,
            variant: match.variant,
        });
        playBeep();
        if (fromCamera) {
            vibrateSuccess(100);
            const variantPart = addedItem?.variant_label ? ` - ${addedItem.variant_label}` : '';
            const unitSuffix = addedItem?.unit_name ? ` (${addedItem.unit_name})` : '';
            cameraScanStatus.value = {
                type: 'success',
                message: `Đã thêm: ${match.product.product_name}${variantPart}${unitSuffix} (+1)`,
            };
        }
        return true;
    }

    const notFoundMessage = `Không tìm thấy sản phẩm với mã vạch "${code}".`;
    pushToast(notFoundMessage, 'error');
    if (fromCamera) {
        cameraScanStatus.value = {
            type: 'error',
            message: notFoundMessage,
        };
    }
    return false;
}

function handleUsbScanned(code) {
    if (searchQuery.value && searchQuery.value.endsWith(code)) {
        searchQuery.value = searchQuery.value.slice(0, searchQuery.value.length - code.length).trim();
    } else if (searchQuery.value === code) {
        searchQuery.value = '';
    }
    searchRef.value?.closeDropdown?.();
    processScannedBarcode(code, false);
}

function handleCameraScanned(code) {
    processScannedBarcode(code, true);
}

function closeCameraScanner() {
    isShowCameraScanner.value = false;
    cameraScanStatus.value = null;
}

useUsbScanner(handleUsbScanned, {
    maxIntervalMs: 50,
    minLength: 3,
    isEnabled: () =>
        !isShowCheckout.value &&
        !completedSale.value &&
        !isSubmitting.value &&
        !pendingCloseTab.value &&
        !isShowQuickCustomerModal.value &&
        !isShowShiftModal.value &&
        !isShowOfflineQueueModal.value &&
        !variantPickerProduct.value,
});

async function refreshShiftState() {
    const currentUrl = resolvedShiftConfig.value?.current_url || '/app/pos/shift/current';
    try {
        const data = await fetchCurrentCashShift(currentUrl);
        if (data && typeof data === 'object') {
            isShiftRequired.value = Boolean(data.require_shift);
            currentShift.value = data.shift || null;
            currentShiftSummary.value = data.summary || null;
        }
    } catch (err) {
        // Keep last known shift state on transient failure
    }
}

function openShiftModal() {
    shiftModalError.value = '';
    if (currentShift.value) {
        lastClosedShiftReport.value = null;
        refreshShiftState();
    }
    isShowShiftModal.value = true;
}

function closeShiftModal() {
    if (isShiftSubmitting.value) {
        return;
    }
    shiftModalError.value = '';
    isShowShiftModal.value = false;
}

async function handleOpenShift(payload) {
    if (isShiftSubmitting.value) {
        return;
    }
    isShiftSubmitting.value = true;
    shiftModalError.value = '';

    try {
        const openUrl = resolvedShiftConfig.value?.open_url || '/app/pos/shift/open';
        const data = await openPosCashShift(payload, openUrl);
        currentShift.value = data.shift || null;
        currentShiftSummary.value = data.summary || null;
        lastClosedShiftReport.value = null;
        isShowShiftModal.value = false;
        pushToast(`Đã mở Ca #${data.shift?.id || ''} thành công.`, 'info');
    } catch (err) {
        shiftModalError.value = extractApiError(err, 'Không thể mở ca bán hàng.');
    } finally {
        isShiftSubmitting.value = false;
    }
}

async function handleCloseShift(payload) {
    if (isShiftSubmitting.value || !currentShift.value) {
        return;
    }
    isShiftSubmitting.value = true;
    shiftModalError.value = '';

    try {
        const data = await closePosCashShift(
            currentShift.value.id,
            payload,
            currentShift.value.close_url || null
        );
        lastClosedShiftReport.value = {
            shift: data.shift,
            summary: data.summary,
        };
        currentShift.value = null;
        currentShiftSummary.value = null;
        pushToast('Đã kết ca bán hàng thành công.', 'info');
    } catch (err) {
        shiftModalError.value = extractApiError(err, 'Không thể kết ca bán hàng.');
    } finally {
        isShiftSubmitting.value = false;
    }
}

function handlePrintShiftHandover({ url }) {
    if (!url) {
        return;
    }
    const separator = url.includes('?') ? '&' : '?';
    const targetUrl = `${url}${separator}autoprint=1&_t=${Date.now()}`;
    if (printIframeRef.value) {
        printIframeRef.value.src = targetUrl;
        return;
    }
    window.open(targetUrl, '_blank', 'noopener');
}

function resetPaymentRowsToTotal() {
    paymentRows.value = [
        {
            id: nextPaymentRowId++,
            method: 'cash',
            amount: totalPrice.value,
        },
    ];
    sellOnCredit.value = false;
}

function handleAddPaymentRow() {
    if (isOffline.value || paymentRows.value.length >= 5) {
        return;
    }

    const usedMethods = new Set(paymentRows.value.map((r) => r.method));
    const canUsePoints =
        customer.value &&
        Number(customer.value.id) > 1 &&
        resolvedLoyaltyConfig.value?.enabled !== false &&
        Number(customer.value.points) > 0;
    const candidates = canUsePoints
        ? ['points', 'bank_transfer', 'card', 'ewallet', 'cash']
        : ['bank_transfer', 'card', 'ewallet', 'cash'];
    const chosenMethod = candidates.find((m) => !usedMethods.has(m)) || 'bank_transfer';

    const currentTotal = paymentRows.value.reduce(
        (sum, row) => sum + Math.max(0, Math.round(Number(row.amount) || 0)),
        0
    );
    const remaining = Math.max(0, totalPrice.value - currentTotal);
    let nextAmount = remaining;

    if (chosenMethod === 'points') {
        const ptVal = Math.max(1, Math.round(Number(resolvedLoyaltyConfig.value?.point_value) || 1000));
        const maxPts = Math.min(
            Math.max(0, Math.floor(Number(customer.value?.points) || 0)),
            Math.floor(remaining / ptVal)
        );
        nextAmount = maxPts * ptVal;
    }

    paymentRows.value.push({
        id: nextPaymentRowId++,
        method: chosenMethod,
        amount: nextAmount,
    });
}

function handleUpdatePaymentRow({ id, method, amount }) {
    const target = paymentRows.value.find((row) => row.id === id);
    if (!target) {
        return;
    }
    if (isOffline.value && method && method !== 'cash') {
        checkoutError.value = OFFLINE_CASH_ONLY_MESSAGE;
        target.method = 'cash';
        return;
    }
    target.method = method || 'cash';
    target.amount = Math.max(0, Math.round(Number(amount) || 0));
}

function handleRemovePaymentRow(id) {
    if (paymentRows.value.length <= 1) {
        return;
    }
    paymentRows.value = paymentRows.value.filter((row) => row.id !== id);
}

function handleSelectQuickCash(amount) {
    const cashRow = paymentRows.value.find((row) => row.method === 'cash');
    if (cashRow) {
        cashRow.amount = Math.max(0, Math.round(Number(amount) || 0));
    }
}

function stopWebhookPolling() {
    if (webhookPollTimer !== null) {
        clearInterval(webhookPollTimer);
        webhookPollTimer = null;
    }
    isPollingWebhook.value = false;
}

function startWebhookPollingIfApplicable() {
    stopWebhookPolling();

    if (
        !isShowCheckout.value ||
        !resolvedVietqrConfig.value?.webhook_polling_enabled ||
        bankTransferPaymentTotal.value <= 0 ||
        !currentPaymentRef.value
    ) {
        return;
    }

    isPollingWebhook.value = true;
    webhookPollStartedAt = Date.now();

    webhookPollTimer = setInterval(async () => {
        if (Date.now() - webhookPollStartedAt > WEBHOOK_POLL_MAX_MS || !isShowCheckout.value) {
            stopWebhookPolling();
            return;
        }

        try {
            const status = await fetchPosPaymentStatus(
                currentPaymentRef.value,
                bankTransferPaymentTotal.value,
                resolvedPaymentStatusBaseUrl.value
            );
            if (status && status.received) {
                webhookConfirmed.value = true;
                stopWebhookPolling();
                pushToast('Đã nhận được chuyển khoản ngân hàng tự động!', 'info');
            }
        } catch (err) {
            // Keep polling quietly on transient error until timeout
        }
    }, WEBHOOK_POLL_INTERVAL_MS);
}

watch(
    isOffline,
    (offlineNow) => {
        if (offlineNow) {
            stopWebhookPolling();
            sellOnCredit.value = false;
            const hasNonCash = paymentRows.value.some((row) => row.method !== 'cash');
            if (hasNonCash || paymentRows.value.length > 1) {
                const currentCash = paymentRows.value
                    .filter((row) => row.method === 'cash')
                    .reduce((sum, row) => sum + Math.max(0, Math.round(Number(row.amount) || 0)), 0);
                paymentRows.value = [
                    {
                        id: nextPaymentRowId++,
                        method: 'cash',
                        amount: Math.max(currentCash, totalPrice.value),
                    },
                ];
            }
        }
    }
);

// E-invoice buyer info belongs to ONE order: never carry it over to another tab/order.
watch(activeTabId, () => {
    resetEinvoiceBuyer();
});

watch(
    [isShowCheckout, bankTransferPaymentTotal, currentPaymentRef],
    () => {
        if (!isShowCheckout.value) {
            stopWebhookPolling();
            return;
        }
        startWebhookPollingIfApplicable();
    }
);

function openCheckout() {
    if (items.value.length === 0) {
        return;
    }
    if (isShiftRequired.value && !currentShift.value) {
        pushToast('Cửa hàng yêu cầu mở ca bán hàng trước khi thanh toán.', 'error');
        openShiftModal();
        return;
    }
    if (canDiscount.value && hasInvalidDiscount.value) {
        pushToast('Chiết khấu vượt quá giá trị hợp lệ. Vui lòng kiểm tra lại.', 'error');
        return;
    }
    checkoutError.value = '';
    webhookConfirmed.value = false;
    resetPaymentRowsToTotal();
    isMobileCartOpen.value = false;
    searchRef.value?.closeDropdown?.();
    isShowCheckout.value = true;
}

function closeCheckout() {
    if (isSubmitting.value) {
        return;
    }
    stopWebhookPolling();
    checkoutError.value = '';
    isShowCheckout.value = false;
}

async function submitSale() {
    if (isSubmitting.value || items.value.length === 0) {
        return;
    }

    const cashTotal = paymentRows.value
        .filter((r) => r.method === 'cash')
        .reduce((sum, r) => sum + Math.max(0, Math.round(Number(r.amount) || 0)), 0);
    const nonCashTotal = paymentRows.value
        .filter((r) => r.method !== 'cash')
        .reduce((sum, r) => sum + Math.max(0, Math.round(Number(r.amount) || 0)), 0);

    if (nonCashTotal > totalPrice.value) {
        checkoutError.value = 'Tổng tiền chuyển khoản/thẻ/ví không được vượt quá tổng tiền phải trả.';
        return;
    }

    const remainingForCash = Math.max(0, totalPrice.value - nonCashTotal);
    const change = Math.max(0, cashTotal - remainingForCash);
    const netPaid = cashTotal + nonCashTotal - change;
    const shortfall = Math.max(0, totalPrice.value - netPaid);

    const customerIdPayload = customer.value && customer.value.id ? Number(customer.value.id) : 1;
    const isRealCustomer = customerIdPayload > 1;

    if (isOffline.value) {
        const offlineValidation = validateOfflineCheckout({
            payments: paymentRows.value,
            shortfall,
        });
        if (!offlineValidation.valid) {
            checkoutError.value = offlineValidation.message;
            return;
        }
    }

    if (shortfall > 0 && !(canSellOnCredit.value && isRealCustomer && sellOnCredit.value)) {
        return;
    }

    isSubmitting.value = true;
    checkoutError.value = '';

    const checkoutTabId = activeTabId.value;
    const submittedTotal = totalPrice.value;
    const clientUuid = ensureClientUuid();
    const itemsSnapshot = items.value.map((entry) => ({ ...entry }));
    const giftItemsSnapshot = promotionGiftItems.value.map((entry) => ({ ...entry }));
    const quantitySnapshot = totalQuantity.value;
    const customerNameSnapshot = customer.value?.customer_name || 'Khách lẻ';
    const notePayload = orderNote.value && orderNote.value.trim() !== '' ? orderNote.value.trim() : null;
    const orderDiscountPayload = buildOrderDiscountPayload(canDiscount.value);
    const promotionIdsPayload = buildPromotionIdsPayload();
    const voucherCodePayload = buildVoucherCodePayload();

    const payload = {
        items: buildCheckoutItemsPayload(canDiscount.value),
        customer_id: customerIdPayload,
        note: notePayload,
        payments: paymentRows.value.map((row) => ({
            method: row.method,
            amount: Math.max(0, Math.round(Number(row.amount) || 0)),
        })),
        client_expected_total: totalPrice.value,
        client_uuid: clientUuid,
    };

    if (orderDiscountPayload) {
        payload.order_discount = orderDiscountPayload;
    }
    if (promotionIdsPayload !== null) {
        payload.promotion_ids = promotionIdsPayload;
    }
    if (voucherCodePayload) {
        payload.voucher_code = voucherCodePayload;
    }
    if (einvoiceBuyer.value.tax_code && einvoiceBuyer.value.tax_code.trim() !== '') {
        payload.buyer_tax_code = einvoiceBuyer.value.tax_code.trim();
    }
    if (einvoiceBuyer.value.company_name && einvoiceBuyer.value.company_name.trim() !== '') {
        payload.buyer_company_name = einvoiceBuyer.value.company_name.trim();
    }
    if (einvoiceBuyer.value.company_address && einvoiceBuyer.value.company_address.trim() !== '') {
        payload.buyer_company_address = einvoiceBuyer.value.company_address.trim();
    }
    if (einvoiceBuyer.value.email && einvoiceBuyer.value.email.trim() !== '') {
        payload.buyer_email = einvoiceBuyer.value.email.trim();
    }

    const deductLocalCatalogStock = () => {
        for (const sold of itemsSnapshot) {
            const found = allProducts.value.find((product) => product.id === sold.id);
            if (found && typeof found.quantity === 'number') {
                const ratio = Math.max(1, Number.parseInt(sold.unit_ratio, 10) || 1);
                const baseSold = sold.quantity * ratio;
                found.quantity -= baseSold;
                found.formatted_stock = formatStockQuantity(found.quantity, found.units, found.unit);

                if (sold.variant_id && Array.isArray(found.variants)) {
                    const foundVariant = found.variants.find((v) => Number(v.id) === Number(sold.variant_id));
                    if (foundVariant && typeof foundVariant.quantity === 'number') {
                        foundVariant.quantity -= baseSold;
                    }
                }
            }
        }

        for (const gift of giftItemsSnapshot) {
            const foundGift = allProducts.value.find((product) => product.id === Number(gift.product_id));
            if (foundGift && typeof foundGift.quantity === 'number') {
                const giftQty = Math.max(1, Number.parseInt(gift.quantity, 10) || 1);
                foundGift.quantity -= giftQty;
                foundGift.formatted_stock = formatStockQuantity(foundGift.quantity, foundGift.units, foundGift.unit);
                if (gift.variant_id && Array.isArray(foundGift.variants)) {
                    const foundGiftVariant = foundGift.variants.find((v) => Number(v.id) === Number(gift.variant_id));
                    if (foundGiftVariant && typeof foundGiftVariant.quantity === 'number') {
                        foundGiftVariant.quantity -= giftQty;
                    }
                }
            }
        }

        updateCachedProductsStock(allProducts.value).catch(() => {});
    };

    const finalizeLocalCheckoutUi = () => {
        clearTabAfterCheckout(checkoutTabId);
        voucherError.value = '';
        resetEinvoiceBuyer();
    };

    const completeAsOfflineQueuedSale = async () => {
        const queuedRecord = await queueOfflineSale({
            payload,
            summary: {
                total: totalPrice.value,
                customer_name: customerNameSnapshot,
                quantity: quantitySnapshot,
                items: itemsSnapshot,
            },
        });

        isShowCheckout.value = false;
        checkoutError.value = '';
        copyFeedback.value = '';

        completedSale.value = {
            is_offline: true,
            sale_id: null,
            reference: queuedRecord.temp_reference,
            total: queuedRecord.client_expected_total,
            paid: cashTotal,
            change,
            due: 0,
            points_earned: 0,
            points_redeemed: 0,
            points_redeemed_amount: 0,
            customer_points: 0,
            payment_status: 'Paid',
            receipt_url: '',
            print_url: '',
            customer_name: customerNameSnapshot,
            items: itemsSnapshot,
            quantity: quantitySnapshot,
        };

        deductLocalCatalogStock();
        finalizeLocalCheckoutUi();

        if (isAutoPrintEnabled.value) {
            printReceipt(resolvedPaperSize.value);
        }
    };

    if (isOffline.value) {
        try {
            await completeAsOfflineQueuedSale();
        } catch (offlineErr) {
            checkoutError.value =
                offlineErr?.message || 'Không thể lưu đơn ngoại tuyến vào thiết bị. Vui lòng thử lại.';
        } finally {
            isSubmitting.value = false;
        }
        return;
    }

    try {
        const response = await submitPosCheckout(payload, resolvedCheckoutUrl.value);

        isShowCheckout.value = false;
        checkoutError.value = '';
        copyFeedback.value = '';

        if (response && response.credit_warning) {
            pushToast(response.credit_warning, 'info', 5500);
        }

        const successPriceDelta = Number(response?.price_delta) || 0;
        if (response && response.price_changed && successPriceDelta !== 0) {
            const sign = successPriceDelta > 0 ? '+' : '';
            pushToast(
                `Giá trên máy chủ khác tạm tính: tổng thực tế ${formatPrice(response.total)} (${sign}${formatPrice(successPriceDelta)}). Đang cập nhật lại danh mục giá.`,
                'error',
                7000
            );
            loadCatalog({ silent: true });
        }

        completedSale.value = {
            is_offline: false,
            sale_id: response.sale_id,
            reference: response.reference,
            total: response.total,
            paid: response.paid ?? cashTotal + nonCashTotal,
            change: response.change ?? change,
            due: response.due ?? shortfall,
            points_earned: response.points_earned ?? 0,
            points_redeemed: response.points_redeemed ?? 0,
            points_redeemed_amount: response.points_redeemed_amount ?? 0,
            customer_points: response.customer_points ?? 0,
            payment_status: response.payment_status || 'Paid',
            receipt_url: response.receipt_url || `/sales/${response.sale_id}/receipt`,
            print_url: response.print_url,
            customer_name: customerNameSnapshot,
            items: itemsSnapshot,
            quantity: quantitySnapshot,
        };

        deductLocalCatalogStock();

        fetchPosPromotions(resolvedPromotionsUrl.value)
            .then((latestPromos) => setPromotions(latestPromos))
            .catch(() => {});

        finalizeLocalCheckoutUi();

        if (currentShift.value) {
            refreshShiftState();
        }

        if (isAutoPrintEnabled.value) {
            printReceipt(resolvedPaperSize.value);
        }
    } catch (error) {
        const isNetworkDrop = !error || !error.response || error.response.status === 0;
        if (isNetworkDrop) {
            setOnlineState(false);
            if (nonCashTotal === 0 && shortfall === 0) {
                try {
                    await completeAsOfflineQueuedSale();
                    pushToast('Mất kết nối máy chủ: đã lưu đơn ngoại tuyến vào hàng đợi đồng bộ.', 'info', 5000);
                    return;
                } catch (queueErr) {
                    checkoutError.value = queueErr?.message || extractApiError(error);
                    return;
                }
            }
            checkoutError.value = OFFLINE_CASH_ONLY_MESSAGE;
            return;
        }
        const errData = error?.response?.data || {};
        if (error?.response?.status === 422 && errData.price_changed) {
            await handleServerPriceChanged(errData, submittedTotal);
            return;
        }
        checkoutError.value = extractApiError(error);
    } finally {
        isSubmitting.value = false;
    }
}

/**
 * The server rejected the checkout because its total differs from the cart (stale prices).
 * Refresh the catalog (re-pricing the cart), adjust an exact single cash row to the new total
 * and ask the cashier to review and confirm again.
 */
async function handleServerPriceChanged(errData, submittedTotal) {
    const serverTotal = Number(errData.server_total);
    const previousTotal = Number(errData.client_expected_total ?? submittedTotal) || 0;
    const rows = paymentRows.value;
    const wasExactSingleCash =
        rows.length === 1 &&
        rows[0].method === 'cash' &&
        Math.round(Number(rows[0].amount) || 0) === Math.round(Number(submittedTotal) || 0);

    const changes = await loadCatalog({ silent: true });
    const newTotal = totalPrice.value;

    if (wasExactSingleCash && paymentRows.value.length === 1) {
        paymentRows.value[0].amount = newTotal;
    }

    const parts = [
        `Giá đã thay đổi trên máy chủ: tổng cần thu ${formatPrice(Number.isFinite(serverTotal) ? serverTotal : newTotal)} (tạm tính trước đó ${formatPrice(previousTotal)}).`,
    ];
    if (Array.isArray(changes) && changes.length > 0) {
        parts.push(`Đã cập nhật giá mới cho ${changes.length} dòng hàng trong giỏ.`);
    }
    if (Number.isFinite(serverTotal) && serverTotal !== newTotal) {
        parts.push(
            `Tổng tạm tính hiện tại là ${formatPrice(newTotal)}, vẫn khác tổng trên máy chủ — vui lòng kiểm tra khuyến mãi, mã giảm giá hoặc tải lại trang.`
        );
    }
    parts.push('Vui lòng kiểm tra lại giỏ hàng, thu đủ tiền và bấm Xác nhận lần nữa.');
    checkoutError.value = parts.join(' ');
}

function buildReceiptPrintUrl(sale, paperSize) {
    if (!sale) {
        return '';
    }

    const validSize = ['k57', 'k80', 'a4'].includes(String(paperSize || '').toLowerCase())
        ? String(paperSize).toLowerCase()
        : resolvedPaperSize.value;

    const baseUrl = sale.receipt_url || (sale.sale_id ? `/sales/${sale.sale_id}/receipt` : sale.print_url || '');
    if (!baseUrl) {
        return '';
    }

    const separator = baseUrl.includes('?') ? '&' : '?';
    return `${baseUrl}${separator}size=${encodeURIComponent(validSize)}&autoprint=1&_t=${Date.now()}`;
}

function escapeHtml(value) {
    return String(value ?? '')
        .replace(/&/g, '&amp;')
        .replace(/</g, '&lt;')
        .replace(/>/g, '&gt;')
        .replace(/"/g, '&quot;')
        .replace(/'/g, '&#39;');
}

function buildOfflineTempReceiptHtml(sale, paperSize) {
    const validSize = ['k57', 'k80', 'a4'].includes(String(paperSize || '').toLowerCase())
        ? String(paperSize).toLowerCase()
        : 'k80';
    const widthCss = validSize === 'k57' ? '57mm' : validSize === 'a4' ? '190mm' : '80mm';
    const printedAt = new Intl.DateTimeFormat('vi-VN', {
        day: '2-digit',
        month: '2-digit',
        year: 'numeric',
        hour: '2-digit',
        minute: '2-digit',
    }).format(new Date());

    const rowsHtml = (Array.isArray(sale.items) ? sale.items : [])
        .map((item) => {
            const name = escapeHtml(item.product_name || '');
            const variant = item.variant_label ? ` (${escapeHtml(item.variant_label)})` : '';
            const qty = Number(item.quantity) || 1;
            const unit = item.unit_name ? ` ${escapeHtml(item.unit_name)}` : '';
            const unitPrice = formatPrice(Number(item.product_price) || 0);
            const lineTotal = formatPrice((Number(item.product_price) || 0) * qty);
            return `<tr>
                <td style="padding:4px 0;">
                    <div><strong>${name}${variant}</strong></div>
                    <div style="font-size:12px;color:#475569;">${qty}${unit} x ${escapeHtml(unitPrice)}</div>
                </td>
                <td style="padding:4px 0;text-align:right;vertical-align:top;font-weight:600;">${escapeHtml(lineTotal)}</td>
            </tr>`;
        })
        .join('');

    return `<!DOCTYPE html>
<html lang="vi">
<head>
<meta charset="UTF-8">
<title>Phiếu tạm ngoại tuyến ${escapeHtml(sale.reference)}</title>
<style>
@page { margin: 4mm; }
body { font-family: sans-serif; width: ${widthCss}; margin: 0 auto; color: #0f172a; font-size: 13px; }
table { width: 100%; border-collapse: collapse; }
.divider { border-top: 1px dashed #64748b; margin: 8px 0; }
</style>
</head>
<body onload="window.print()">
<div style="text-align:center;">
    <strong style="font-size:15px;">PHIẾU TẠM TÍNH (NGOẠI TUYẾN)</strong>
    <div>Mã tạm: ${escapeHtml(sale.reference)}</div>
    <div>Ngày giờ: ${escapeHtml(printedAt)}</div>
    <div>Khách hàng: ${escapeHtml(sale.customer_name || 'Khách lẻ')}</div>
</div>
<div class="divider"></div>
<table>${rowsHtml}</table>
<div class="divider"></div>
<table>
    <tr><td><strong>Tổng cộng</strong></td><td style="text-align:right;"><strong>${escapeHtml(formatPrice(sale.total))}</strong></td></tr>
    <tr><td>Tiền mặt khách đưa</td><td style="text-align:right;">${escapeHtml(formatPrice(sale.paid))}</td></tr>
    <tr><td>Tiền thừa trả khách</td><td style="text-align:right;"><strong>${escapeHtml(formatPrice(sale.change))}</strong></td></tr>
</table>
<div class="divider"></div>
<div style="text-align:center;font-size:12px;">Đơn hàng đang chờ đồng bộ lên máy chủ khi có mạng.<br>Xin cảm ơn Quý khách!</div>
</body>
</html>`;
}

function printReceipt(paperSize = resolvedPaperSize.value) {
    if (!completedSale.value) {
        return;
    }

    if (completedSale.value.is_offline) {
        const html = buildOfflineTempReceiptHtml(completedSale.value, paperSize);
        if (printIframeRef.value) {
            printIframeRef.value.srcdoc = html;
            return;
        }
    }

    const targetUrl = buildReceiptPrintUrl(completedSale.value, paperSize);
    if (!targetUrl) {
        return;
    }

    if (printIframeRef.value) {
        printIframeRef.value.removeAttribute('srcdoc');
        printIframeRef.value.src = targetUrl;
        return;
    }

    window.open(targetUrl, '_blank', 'noopener');
}

async function handleSyncOfflineNow() {
    try {
        await syncOfflineOrders();
    } catch (err) {
        pushToast('Không thể đồng bộ đơn ngoại tuyến. Vui lòng thử lại.', 'error', 5000);
    }
}

async function handleConfirmAdjustedOfflineOrder(clientUuid) {
    try {
        await confirmAdjustedTotalAndSync(clientUuid);
    } catch (err) {
        pushToast(err?.message || 'Không thể đồng bộ đơn ngoại tuyến.', 'error', 5000);
    }
}

async function handleRetryOfflineOrder(clientUuid) {
    try {
        await retryQueuedOrder(clientUuid);
    } catch (err) {
        pushToast(err?.message || 'Không thể đồng bộ lại đơn ngoại tuyến.', 'error', 5000);
    }
}

async function handleDiscardOfflineOrder(clientUuid) {
    try {
        await discardQueuedOrder(clientUuid);
        pushToast('Đã xóa đơn khỏi hàng đợi đồng bộ.', 'info');
    } catch (err) {
        pushToast(err?.message || 'Không thể xóa đơn khỏi hàng đợi.', 'error', 5000);
    }
}

function startNewOrder() {
    completedSale.value = null;
    copyFeedback.value = '';
    checkoutError.value = '';
    resetPaymentRowsToTotal();
    searchRef.value?.focusInput?.();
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

function isEditableElement(target) {
    return isEditableTarget(target);
}

/**
 * Dialogs with their own inputs/buttons: global navigation shortcuts (F2/F4/F9/Alt+…)
 * must not act behind them.
 */
function isBlockingDialogOpen() {
    return Boolean(
        isShowShiftModal.value ||
            isShowQuickCustomerModal.value ||
            isShowOfflineQueueModal.value ||
            variantPickerProduct.value ||
            isShowCameraScanner.value ||
            pendingCloseTab.value
    );
}

function focusCustomerField() {
    if (isSmallDevice.value && !isMobileCartOpen.value) {
        isMobileCartOpen.value = true;
    }
    if (customerInputRef.value && typeof customerInputRef.value.focusInput === 'function') {
        customerInputRef.value.focusInput();
        return;
    }
    const domInput = typeof document !== 'undefined' ? document.getElementById('pos-customer-search-input') : null;
    if (domInput) {
        domInput.focus();
    }
}

function handleGlobalKeydown(event) {
    if (event.defaultPrevented || event.isComposing) {
        return;
    }

    const typingInField = isEditableElement(event.target);
    const blockingDialog = isBlockingDialogOpen();

    // Enter on a focused button/link/field keeps its native meaning (e.g. "In hóa đơn").
    if (completedSale.value && event.key === 'Enter' && !isActivationTarget(event.target)) {
        event.preventDefault();
        startNewOrder();
        return;
    }

    if (event.key !== 'Escape' && blockingDialog) {
        return;
    }

    // Alt+digit is used for Alt-codes while typing; Alt+T/N must not fire inside a text field.
    if (event.altKey && !event.ctrlKey && !event.metaKey && !typingInField) {
        const lowerKey = String(event.key || '').toLowerCase();
        if (lowerKey === 't' || lowerKey === 'n') {
            event.preventDefault();
            handleAddTab();
            return;
        }

        if (/^[0-9]$/.test(lowerKey)) {
            const digit = Number.parseInt(lowerKey, 10);
            const targetIndex = digit === 0 ? 9 : digit - 1;
            if (targetIndex < tabs.value.length) {
                event.preventDefault();
                handleSwitchTab(tabs.value[targetIndex].id);
            }
            return;
        }
    }

    if (event.key === 'F2') {
        event.preventDefault();
        searchRef.value?.focusInput?.();
        return;
    }

    if (event.key === 'F4') {
        event.preventDefault();
        focusCustomerField();
        return;
    }

    if (event.key === 'F9' || (event.ctrlKey && event.key === 'Enter')) {
        event.preventDefault();
        if (completedSale.value) {
            startNewOrder();
        } else if (isShowCheckout.value) {
            submitSale();
        } else if (items.value.length > 0 && !isShowQuickCustomerModal.value) {
            openCheckout();
        }
        return;
    }

    if (event.key === 'Escape') {
        if (variantPickerProduct.value) {
            event.preventDefault();
            variantPickerProduct.value = null;
            return;
        }
        if (pendingCloseTab.value) {
            event.preventDefault();
            cancelCloseTab();
            return;
        }
        if (isShowOfflineQueueModal.value) {
            event.preventDefault();
            isShowOfflineQueueModal.value = false;
            return;
        }
        if (isShowQuickCustomerModal.value) {
            event.preventDefault();
            isShowQuickCustomerModal.value = false;
            return;
        }
        if (isShowShortcutHelp.value) {
            event.preventDefault();
            isShowShortcutHelp.value = false;
            return;
        }
        if (isShowCameraScanner.value) {
            event.preventDefault();
            closeCameraScanner();
            return;
        }
        if (completedSale.value) {
            event.preventDefault();
            startNewOrder();
            return;
        }
        if (isShowCheckout.value) {
            event.preventDefault();
            closeCheckout();
            return;
        }
        if (isMobileCartOpen.value) {
            event.preventDefault();
            isMobileCartOpen.value = false;
            return;
        }
    }

    if (isEditableElement(event.target)) {
        return;
    }

    if (event.key === '?') {
        event.preventDefault();
        isShowShortcutHelp.value = !isShowShortcutHelp.value;
        return;
    }

    if (
        isShowCheckout.value ||
        completedSale.value ||
        isShowCameraScanner.value ||
        isShowShortcutHelp.value ||
        pendingCloseTab.value ||
        isShowQuickCustomerModal.value ||
        isShowOfflineQueueModal.value
    ) {
        return;
    }

    if ((event.key === '+' || event.key === '=') && selectedItemId.value !== null) {
        event.preventDefault();
        increaseItem(selectedItemId.value);
        return;
    }

    if (event.key === '-' && selectedItemId.value !== null) {
        event.preventDefault();
        decreaseItem(selectedItemId.value);
        return;
    }

    if (event.key === 'Delete' && selectedItemId.value !== null) {
        event.preventDefault();
        removeItem(selectedItemId.value);
    }
}

onMounted(async () => {
    sanitizeDiscountsForUnauthorizedUser();
    customerDisplayBroadcaster = createPosCustomerDisplayBroadcaster({
        getSnapshot: () => customerDisplaySnapshot.value,
    });
    customerDisplayBroadcaster.broadcastSnapshot(customerDisplaySnapshot.value);
    detachNetworkListeners = attachNetworkListeners();
    await refreshOfflineQueue();
    loadCatalog();
    if (!isOffline.value && pendingOfflineCount.value > 0) {
        syncOfflineOrders().catch(() => {});
    }
    window.addEventListener('keydown', handleGlobalKeydown);
});

onBeforeUnmount(() => {
    stopWebhookPolling();
    customerDisplayBroadcaster?.close();
    customerDisplayBroadcaster = null;
    if (typeof detachNetworkListeners === 'function') {
        detachNetworkListeners();
        detachNetworkListeners = null;
    }
    window.removeEventListener('keydown', handleGlobalKeydown);
});
</script>
