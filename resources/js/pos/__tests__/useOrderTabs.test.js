import { mount } from '@vue/test-utils';
import { beforeEach, describe, expect, it } from 'vitest';
import { nextTick } from 'vue';
import ConfirmCloseTabModal from '../components/ConfirmCloseTabModal.vue';
import OrderTabsBar from '../components/OrderTabsBar.vue';
import { CART_STORAGE_KEY } from '../composables/useCart';
import {
    MAX_POS_TABS,
    TABS_STORAGE_KEY,
    useOrderTabs,
} from '../composables/useOrderTabs';

describe('useOrderTabs (multi-invoice tabs)', () => {
    beforeEach(() => {
        window.localStorage.clear();
    });

    it('starts with Hóa đơn 1, isolates items/customer/note/client_uuid per tab, and caps at 10 tabs', () => {
        const tabsState = useOrderTabs();

        expect(tabsState.tabs.value).toHaveLength(1);
        expect(tabsState.activeTab.value.label).toBe('Hóa đơn 1');
        expect(tabsState.customer.value.id).toBe(1);
        expect(tabsState.customer.value.customer_name).toBe('Khách lẻ');

        const tab1Uuid = tabsState.ensureClientUuid();
        tabsState.addProduct({ id: 101, product_name: 'Cà phê sữa', product_price: 25000 }, 2);
        tabsState.orderNote.value = 'Giao bàn số 3';
        tabsState.setCustomer({ id: 7, customer_name: 'Nguyễn Văn An', customer_phone: '0912345678' });

        // Add tab 2
        const added = tabsState.addTab();
        expect(added.added).toBe(true);
        expect(tabsState.tabs.value).toHaveLength(2);
        expect(tabsState.activeTab.value.label).toBe('Hóa đơn 2');
        expect(tabsState.items.value).toHaveLength(0);
        expect(tabsState.orderNote.value).toBe('');
        expect(tabsState.customer.value.id).toBe(1);
        expect(tabsState.ensureClientUuid()).not.toBe(tab1Uuid);

        tabsState.addProduct({ id: 202, product_name: 'Trà đào', product_price: 35000 }, 1);

        // Fill up to 10 tabs
        for (let count = 3; count <= MAX_POS_TABS; count += 1) {
            expect(tabsState.addTab().added).toBe(true);
        }
        expect(tabsState.tabs.value).toHaveLength(MAX_POS_TABS);
        expect(tabsState.canAddTab.value).toBe(false);

        // 11th tab is rejected
        const overflow = tabsState.addTab();
        expect(overflow.added).toBe(false);
        expect(overflow.reason).toBe('max_tabs');
        expect(tabsState.tabs.value).toHaveLength(MAX_POS_TABS);

        // Switch back to tab 1 -> state intact
        tabsState.switchTabByIndex(0);
        expect(tabsState.totalQuantity.value).toBe(2);
        expect(tabsState.totalPrice.value).toBe(50000);
        expect(tabsState.orderNote.value).toBe('Giao bàn số 3');
        expect(tabsState.customer.value.customer_name).toBe('Nguyễn Văn An');
    });

    it('migrates legacy nhadom.pos.cart.v1 into Hóa đơn 1 and removes old key', () => {
        window.localStorage.setItem('other.key', 'keep-me');
        window.localStorage.setItem(
            CART_STORAGE_KEY,
            JSON.stringify([
                { id: 55, product_name: 'Bánh sừng bò', product_price: 30000, quantity: 3, note: 'Nướng nóng' },
            ])
        );

        const tabsState = useOrderTabs();

        expect(tabsState.tabs.value).toHaveLength(1);
        expect(tabsState.activeTab.value.label).toBe('Hóa đơn 1');
        expect(tabsState.totalQuantity.value).toBe(3);
        expect(tabsState.totalPrice.value).toBe(90000);
        expect(tabsState.items.value[0].note).toBe('Nướng nóng');

        expect(window.localStorage.getItem(CART_STORAGE_KEY)).toBeNull();
        expect(window.localStorage.getItem(TABS_STORAGE_KEY)).not.toBeNull();
        expect(window.localStorage.getItem('other.key')).toBe('keep-me');
    });

    it('requires confirmation before closing a non-empty tab and resets last remaining tab instead of deleting all tabs', async () => {
        const tabsState = useOrderTabs();
        tabsState.addProduct({ id: 1, product_name: 'Nước ép táo', product_price: 40000 }, 1);

        const tab1Id = tabsState.activeTabId.value;
        const tab2 = tabsState.addTab().tab;

        // Tab 2 is empty -> closes immediately without confirmation
        const closeEmpty = tabsState.requestCloseTab(tab2.id);
        expect(closeEmpty.requiresConfirm).toBe(false);
        expect(closeEmpty.closed).toBe(true);
        expect(tabsState.tabs.value).toHaveLength(1);

        // Tab 1 has items -> requires confirmation
        const closeNonEmpty = tabsState.requestCloseTab(tab1Id);
        expect(closeNonEmpty.requiresConfirm).toBe(true);
        expect(tabsState.pendingCloseTab.value?.id).toBe(tab1Id);

        // Cancel keeps items
        tabsState.cancelCloseTab();
        expect(tabsState.pendingCloseTab.value).toBeNull();
        expect(tabsState.items.value).toHaveLength(1);

        // Request again and confirm on last remaining tab -> resets tab 1 to empty with fresh UUID
        const prevUuid = tabsState.ensureClientUuid();
        tabsState.requestCloseTab(tab1Id);
        tabsState.confirmCloseTab();
        await nextTick();

        expect(tabsState.tabs.value).toHaveLength(1);
        expect(tabsState.items.value).toHaveLength(0);
        expect(tabsState.activeTab.value.label).toBe('Hóa đơn 1');
        expect(tabsState.ensureClientUuid()).not.toBe(prevUuid);
    });

    it('clears only the checked-out tab after payment while preserving sibling tabs', () => {
        const tabsState = useOrderTabs();
        tabsState.addProduct({ id: 11, product_name: 'Món tab 1', product_price: 20000 }, 2);
        const tab1Id = tabsState.activeTabId.value;
        const tab1UuidBefore = tabsState.ensureClientUuid();

        const tab2 = tabsState.addTab().tab;
        tabsState.addProduct({ id: 22, product_name: 'Món tab 2', product_price: 45000 }, 1);
        tabsState.orderNote.value = 'Khách đợi tại quầy';
        const tab2UuidBefore = tabsState.ensureClientUuid();

        // Checkout tab 1 while tab 2 also exists
        tabsState.switchTab(tab1Id);
        tabsState.clearTabAfterCheckout(tab1Id);

        expect(tabsState.items.value).toHaveLength(0);
        expect(tabsState.ensureClientUuid()).not.toBe(tab1UuidBefore);

        // Switch to tab 2 -> untouched!
        tabsState.switchTab(tab2.id);
        expect(tabsState.items.value).toHaveLength(1);
        expect(tabsState.totalPrice.value).toBe(45000);
        expect(tabsState.orderNote.value).toBe('Khách đợi tại quầy');
        expect(tabsState.ensureClientUuid()).toBe(tab2UuidBefore);
    });

    it('renders OrderTabsBar and ConfirmCloseTabModal accurately', async () => {
        const tabsState = useOrderTabs();
        tabsState.addProduct({ id: 1, product_name: 'Trà chanh', product_price: 15000 }, 2);
        tabsState.addTab();

        const bar = mount(OrderTabsBar, {
            props: {
                tabs: tabsState.tabs.value,
                activeTabId: tabsState.activeTabId.value,
                canAddTab: tabsState.canAddTab.value,
            },
        });

        expect(bar.text()).toContain('Hóa đơn 1');
        expect(bar.text()).toContain('Hóa đơn 2');
        expect(bar.text()).toContain('2');

        const modal = mount(ConfirmCloseTabModal, {
            props: {
                tab: tabsState.tabs.value[0],
            },
        });

        expect(modal.text()).toContain('Đóng Hóa đơn 1?');
        expect(modal.text()).toContain('2 sản phẩm');
        await modal.find('.pos-confirm-modal__confirm').trigger('click');
        expect(modal.emitted('confirm')).toBeTruthy();
    });
});
