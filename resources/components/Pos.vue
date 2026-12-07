<template>
    <div>
        <!-- Modal xác nhận thanh toán -->
        <div class="modal" v-if="isShowCheckout && shopItems.length > 0">
            <div class="modal-content p-0 border-0 d-flex flex-column" :style="{ width: isSmallDevice ? '100%' : '45%' }">
                <div class="modal-header text-center align-items-center" style="background-color: #0e873f; min-height: 52px;">
                    <h5 class="modal-title text-white mb-0">Xác nhận thanh toán</h5>
                </div>

                <div class="modal-body flex-grow-1" style="overflow-y: auto;">
                    <div v-if="checkoutError" class="alert alert-danger mb-3" role="alert">
                        <i class="bi bi-exclamation-triangle-fill mr-1"></i>
                        {{ checkoutError }}
                    </div>

                    <!-- Danh sách dòng hàng trên thiết bị nhỏ -->
                    <div v-if="isSmallDevice" class="mb-3" style="max-height: 38vh; overflow-y: auto; border-bottom: 2px solid #ebedef;">
                        <table class="table mb-0" style="width: 100%!important;">
                            <tbody>
                                <tr v-for="item in shopItems" :key="item.id">
                                    <td class="align-middle">
                                        <div style="font-weight: 600;">{{ item.product_name }}</div>
                                        <div class="mt-2 mb-2" v-if="item.isShowNote">
                                            <input
                                                placeholder="Nhập ghi chú"
                                                class="form-control form-control-sm"
                                                type="text"
                                                v-model="item.note"
                                            >
                                        </div>
                                        <div class="d-flex justify-content-between align-items-center mt-2">
                                            <div class="d-flex align-items-center">
                                                <a v-on:click="removeItem(item)" style="cursor: pointer;">
                                                    <i class="bi bi-trash font-xl text-dark mr-2"></i>
                                                </a>
                                                <a v-on:click="showNote(item)" class="ml-1" style="cursor: pointer;">
                                                    <i class="bi bi-pencil-square font-xl"></i>
                                                </a>
                                            </div>
                                            <div class="input-group d-flex justify-content-between align-items-center" style="width: auto;">
                                                <div class="input-group-prepend">
                                                    <a class="btn shadow-none" v-on:click="decreaseItem(item)">
                                                        <i class="bi bi-dash-lg"></i>
                                                    </a>
                                                </div>
                                                <input
                                                    readonly
                                                    style="min-width: 30px; max-width: 55px; color: #2f5cdb;"
                                                    type="text"
                                                    class="text-center"
                                                    :value="item.quantity"
                                                >
                                                <div class="input-group-append">
                                                    <a class="btn shadow-none" v-on:click="increaseItem(item)">
                                                        <i class="bi bi-plus-lg" style="color: green;"></i>
                                                    </a>
                                                </div>
                                            </div>
                                            <span style="color: #2f5cdb; font-weight: 500;">
                                                {{ formatPrice(item.product_price * item.quantity) }}
                                            </span>
                                        </div>
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>

                    <!-- Thông tin tiền thanh toán -->
                    <div class="table-responsive">
                        <table class="table mb-2" style="width: 100%!important;">
                            <tbody>
                                <tr>
                                    <th style="border: 0; font-weight: 400;">Tổng số lượng</th>
                                    <td class="text-right" style="border: 0;">{{ quantityItem }} sản phẩm</td>
                                </tr>
                                <tr>
                                    <th style="font-weight: 600;">Tổng cộng</th>
                                    <td class="text-right" style="font-weight: 700; color: #0e873f; font-size: 1.15rem;">
                                        {{ formatPrice(totalPrice) }}
                                    </td>
                                </tr>
                                <tr>
                                    <th class="align-middle" style="font-weight: 500; border: 0;">Khách trả (₫)</th>
                                    <td class="text-right" style="border: 0;">
                                        <input
                                            style="min-width: 120px; max-width: 180px; color: #2f5cdb; font-weight: 600;"
                                            type="text"
                                            inputmode="numeric"
                                            class="form-control d-inline-block text-right"
                                            v-model="formattedPaid"
                                        >
                                    </td>
                                </tr>
                                <tr v-if="paid >= totalPrice">
                                    <th style="font-weight: 500; border: 0;">Tiền thừa</th>
                                    <td class="text-right" style="border: 0; font-weight: 600; color: #2f5cdb;">
                                        {{ formatPrice(paid - totalPrice) }}
                                    </td>
                                </tr>
                                <tr v-else>
                                    <th style="font-weight: 500; border: 0;" class="text-danger">Còn thiếu</th>
                                    <td class="text-right text-danger" style="border: 0; font-weight: 600;">
                                        {{ formatPrice(totalPrice - paid) }}
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>

                    <!-- Phương thức thanh toán -->
                    <div class="d-flex align-items-center py-2 px-2">
                        <div class="mr-5" style="cursor: pointer;" v-on:click="selectedPaymentMethod(1)">
                            <input style="width: 16px; height: 16px;" class="mr-2" type="radio" id="pos_payment_cash" value="Cash" v-model="paymentMethod">
                            <label class="mb-0" for="pos_payment_cash" style="cursor: pointer;">Tiền mặt</label>
                        </div>
                        <div style="cursor: pointer;" v-on:click="selectedPaymentMethod(2)">
                            <input style="width: 16px; height: 16px;" class="mr-2" type="radio" id="pos_payment_bank" value="Bank Transfer" v-model="paymentMethod">
                            <label class="mb-0" for="pos_payment_bank" style="cursor: pointer;">Chuyển khoản</label>
                        </div>
                    </div>

                    <!-- Nút tiền nhanh thông minh (tối đa 6 nút, luôn có Đủ tiền) -->
                    <div class="d-flex flex-wrap mt-2" style="gap: 8px;">
                        <button
                            v-for="suggestion in quickCashSuggestions"
                            :key="suggestion.label"
                            type="button"
                            class="btn"
                            :style="{
                                backgroundColor: paid === suggestion.amount ? '#e7f6ec' : '#fff',
                                color: '#111',
                                minHeight: '42px',
                                minWidth: '105px',
                                border: '1px solid #0e873f',
                                fontWeight: suggestion.isExact ? '600' : '500'
                            }"
                            v-on:click="addPaid(suggestion.amount)"
                        >
                            {{ suggestion.label }}
                        </button>
                    </div>
                </div>

                <div class="modal-footer justify-content-end" style="min-height: 76px;">
                    <button
                        type="button"
                        class="btn btn-secondary"
                        :disabled="isSubmitting"
                        style="background-color: #fff; color: black; min-height: 48px; min-width: 110px; border: 1px solid #0e873f;"
                        v-on:click="closeCheckout"
                    >
                        Quay lại
                    </button>
                    <button
                        type="button"
                        class="btn"
                        :disabled="paid < totalPrice || isSubmitting"
                        style="background-color: #0e873f; color: #fff; min-height: 48px; min-width: 135px;"
                        v-on:click="saleStore"
                    >
                        <span v-if="isSubmitting" class="spinner-border spinner-border-sm mr-1" role="status" aria-hidden="true"></span>
                        {{ isSubmitting ? 'Đang xử lý...' : 'Xác nhận' }}
                    </button>
                </div>
            </div>
        </div>

        <!-- Màn hình Thanh toán thành công -->
        <div class="modal" v-if="completedSale">
            <div
                class="modal-content p-0 border-0 d-flex flex-column justify-content-between"
                :style="{ width: isSmallDevice ? '100%' : '45%' }"
            >
                <div class="modal-header text-center align-items-center" style="background-color: #0e873f; min-height: 56px;">
                    <h5 class="modal-title text-white mb-0">
                        <i class="bi bi-check-circle-fill mr-2"></i>Thanh toán thành công
                    </h5>
                </div>

                <div class="modal-body d-flex flex-column justify-content-center p-4">
                    <div class="text-center mb-4">
                        <div class="mb-2" style="font-size: 3rem; color: #0e873f;">
                            <i class="bi bi-check2-circle"></i>
                        </div>
                        <h4 class="font-weight-bold mb-1">Đã lưu đơn hàng</h4>
                        <p class="text-muted mb-0">Nhấn phím <strong>Enter</strong> để bắt đầu đơn mới</p>
                    </div>

                    <div class="card border shadow-none mb-3">
                        <div class="card-body">
                            <div class="d-flex justify-content-between py-2 border-bottom">
                                <span class="text-muted">Mã đơn</span>
                                <strong>{{ completedSale.reference }}</strong>
                            </div>
                            <div class="d-flex justify-content-between py-2 border-bottom">
                                <span class="text-muted">Tổng tiền</span>
                                <strong style="color: #0e873f; font-size: 1.15rem;">{{ formatPrice(completedSale.total) }}</strong>
                            </div>
                            <div class="d-flex justify-content-between py-2">
                                <span class="text-muted">Tiền thừa</span>
                                <strong style="color: #2f5cdb; font-size: 1.1rem;">{{ formatPrice(completedSale.change) }}</strong>
                            </div>
                        </div>
                    </div>

                    <div v-if="copyFeedback" class="alert alert-info py-2 text-center mb-2">
                        {{ copyFeedback }}
                    </div>
                </div>

                <div class="modal-footer d-flex flex-wrap justify-content-between" style="gap: 8px;">
                    <button
                        type="button"
                        class="btn"
                        style="background-color: #fff; color: #0e873f; border: 1px solid #0e873f; min-height: 46px;"
                        v-on:click="printReceipt"
                    >
                        <i class="bi bi-printer mr-1"></i>In hóa đơn
                    </button>
                    <button
                        type="button"
                        class="btn"
                        style="background-color: #fff; color: #2f5cdb; border: 1px solid #2f5cdb; min-height: 46px;"
                        v-on:click="captureAndSave"
                    >
                        <i class="bi bi-clipboard-check mr-1"></i>Sao chép ảnh hóa đơn
                    </button>
                    <button
                        type="button"
                        class="btn"
                        style="background-color: #0e873f; color: #fff; min-height: 46px; min-width: 130px; font-weight: 600;"
                        v-on:click="startNewOrder"
                    >
                        <i class="bi bi-plus-circle mr-1"></i>Đơn mới (Enter)
                    </button>
                </div>
            </div>
        </div>

        <!-- Giao diện màn hình lớn (Desktop / Tablet) -->
        <div v-if="!isSmallDevice">
            <div class="card border-0" style="background-color: transparent; height: 100%;">
                <div class="card-body p-0">
                    <div class="row position-relative" style="margin-left: 0; height: 100%;">
                        <div
                            class="col-xl-1 col-lg-2 col-sm-2 col-md-2 col-2 card p-0"
                            style="height: 100%!important; background-color: #fff; overflow: auto; -ms-overflow-style: none; scrollbar-width: none; border: none; margin: 0;"
                        >
                            <div class="form-row">
                                <div class="form-group w-100">
                                    <nav>
                                        <div class="nav nav-tabs" id="nav-tab" role="tablist" style="border: 0; font-size: 1rem; line-height: 1.5rem;">
                                            <a
                                                style="width: 100%; padding-left: 20px; border: 0; cursor: pointer;"
                                                class="nav-item nav-link text-dark"
                                                :class="[categoryId === 0 ? 'active' : '']"
                                                v-on:click="selectedCategory(null)"
                                            >Tất cả</a>
                                            <template v-if="isLoadingCatalog">
                                                <div v-for="n in 4" :key="'cat-skel-' + n" class="w-100 px-3 py-2">
                                                    <div class="pos-skeleton" style="height: 22px; width: 80%; border-radius: 4px;"></div>
                                                </div>
                                            </template>
                                            <a
                                                v-else
                                                v-for="category in categoriesList"
                                                :key="category.id"
                                                style="width: 100%; padding-left: 20px; border: 0; cursor: pointer;"
                                                class="nav-item nav-link text-dark"
                                                :class="[categoryId === category.id ? 'active' : '']"
                                                v-on:click="selectedCategory(category)"
                                            >{{ category.category_name }}</a>
                                        </div>
                                    </nav>
                                </div>
                            </div>
                        </div>

                        <div
                            class="col-xl-7 col-lg-6 col-md-6 col-sm-6 col-6"
                            style="height: 100%; overflow: auto; -ms-overflow-style: none; scrollbar-width: none; padding: 0!important;"
                        >
                            <div v-if="catalogError" class="alert alert-danger m-3 d-flex justify-content-between align-items-center">
                                <span>{{ catalogError }}</span>
                                <button type="button" class="btn btn-sm btn-outline-danger" v-on:click="loadCatalog">Tải lại</button>
                            </div>

                            <div v-if="isLoadingCatalog" class="row" style="padding-top: 20px; margin: 0;">
                                <div
                                    v-for="n in 12"
                                    :key="'prod-skel-desktop-' + n"
                                    class="col-lg-3 col-md-4 col-xl-2 col-sm-6 col-6 mb-3"
                                >
                                    <div class="card border-0 shadow-sm" style="height: 140px; max-width: 155px;">
                                        <div class="pos-skeleton" style="height: 80px; width: 100%;"></div>
                                        <div class="card-body p-2">
                                            <div class="pos-skeleton mx-auto mb-1" style="height: 14px; width: 85%; border-radius: 4px;"></div>
                                            <div class="pos-skeleton mx-auto" style="height: 12px; width: 55%; border-radius: 4px;"></div>
                                        </div>
                                    </div>
                                </div>
                            </div>

                            <div v-else class="row" style="padding-top: 20px; margin: 0;">
                                <div
                                    v-for="product in products_list"
                                    :key="product.id"
                                    class="col-lg-3 col-md-4 col-xl-2 col-sm-6 col-6 mb-3"
                                    style="cursor: pointer; border-radius: 5px;"
                                >
                                    <div class="card border-0 shadow" style="max-height: 145px; max-width: 155px;" v-on:click="addProductToShop(product)">
                                        <div
                                            class="position-absolute text-white"
                                            style="padding: 4px 6px; right: 0; z-index: 10; background-color: #6C7D8C; opacity: 0.9; border-radius: 5px;"
                                        >
                                            <span style="font-size: 0.8rem; font-weight: 600;">{{ formatPrice(product.product_price) }}</span>
                                        </div>
                                        <div class="position-relative">
                                            <img
                                                style="height: 80px; width: 100%; object-fit: cover;"
                                                :src="product.image"
                                                class="card-img-top"
                                                alt="Ảnh sản phẩm"
                                            >
                                        </div>
                                        <div class="card-body" style="width: 100%; padding: 0 4px; text-align: center; height: 60px;">
                                            <h6 style="font-size: 14px;" class="card-title mb-0 mt-2">{{ product.product_name }}</h6>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <div
                            class="col-xl-4 col-lg-4 col-md-4 col-sm-4 col-4 card p-0"
                            style="height: 100%!important; background-color: #fff; overflow: auto; -ms-overflow-style: none; scrollbar-width: none; border: none; margin: 0;"
                        >
                            <div class="card border-0 shadow-sm" style="height: 100%!important; margin-bottom: 0;">
                                <div class="card-body" style="padding: 0;">
                                    <div class="d-flex justify-content-around order-list" style="height: 70%; overflow: auto; border-bottom: 5px solid #ebedef;">
                                        <div class="table-responsive">
                                            <table class="table" style="width: 100%!important;">
                                                <tbody>
                                                    <tr v-for="item in shopItems" :key="item.id">
                                                        <td class="align-middle d-flex flex-column">
                                                            <div style="font-weight: 600;">
                                                                {{ item.product_name }}
                                                                <span
                                                                    class="text-dark"
                                                                    style="font-style: italic; font-weight: 400;"
                                                                    v-if="item.product_is_discount && (item.product_discount_percentage > 0 || item.product_discount_amount > 0)"
                                                                >
                                                                    (Đã giảm giá {{ item.product_discount_percentage > 0 ? item.product_discount_percentage + '%' : formatPrice(item.product_discount_amount) }})
                                                                </span>
                                                            </div>
                                                            <div class="mt-2 mb-2" style="width: 100%;" v-if="item.isShowNote">
                                                                <input
                                                                    placeholder="Nhập ghi chú"
                                                                    style="min-height: 32px; color: #2f5cdb; min-width: 85%; outline: 2px solid #14b955!important; border-radius: 5px!important;"
                                                                    type="text"
                                                                    v-model="item.note"
                                                                >
                                                            </div>
                                                            <div class="d-flex justify-content-around align-items-center mt-2">
                                                                <div class="d-flex">
                                                                    <a v-on:click="removeItem(item)" style="cursor: pointer;">
                                                                        <i class="bi bi-trash font-xl text-dark mr-2"></i>
                                                                    </a>
                                                                    <a v-on:click="showNote(item)" class="ml-1" style="cursor: pointer;">
                                                                        <i class="bi bi-pencil-square font-xl"></i>
                                                                    </a>
                                                                </div>
                                                                <form v-on:submit.prevent>
                                                                    <div class="input-group d-flex justify-content-between align-items-center">
                                                                        <div class="input-group-prepend">
                                                                            <a class="btn shadow-none" v-on:click="decreaseItem(item)">
                                                                                <i class="bi bi-dash-lg"></i>
                                                                            </a>
                                                                        </div>
                                                                        <input
                                                                            readonly
                                                                            style="min-width: 30px; max-width: 60px; color: #2f5cdb;"
                                                                            type="text"
                                                                            class="text-center"
                                                                            :value="item.quantity"
                                                                        >
                                                                        <div class="input-group-append">
                                                                            <a class="btn shadow-none" v-on:click="increaseItem(item)">
                                                                                <i class="bi bi-plus-lg" style="color: green;"></i>
                                                                            </a>
                                                                        </div>
                                                                    </div>
                                                                </form>
                                                                <span style="color: #2f5cdb; font-weight: 500; margin-right: 12px;">
                                                                    {{ formatPrice(item.product_price * item.quantity) }}
                                                                </span>
                                                            </div>
                                                        </td>
                                                    </tr>
                                                    <tr v-if="shopItems.length <= 0" style="border: 0;">
                                                        <td colspan="8" class="text-center py-5 text-muted">
                                                            Chưa có sản phẩm trong giỏ hàng
                                                        </td>
                                                    </tr>
                                                </tbody>
                                            </table>
                                        </div>
                                    </div>

                                    <div
                                        v-if="shopItems.length > 0"
                                        class="d-flex flex-column order-checkout"
                                        style="position: absolute; bottom: 10px; margin: 0; width: 100%; text-align: center; height: 28%;"
                                    >
                                        <div class="d-flex justify-content-between" style="padding: 16px 24px;">
                                            <span>Tổng {{ quantityItem }} sản phẩm</span>
                                            <strong style="color: #0e873f; font-size: 1.1rem;">{{ formatPrice(totalPrice) }}</strong>
                                        </div>
                                        <div class="form-row px-3">
                                            <div class="form-group d-flex justify-content-end flex-wrap mb-0 w-100" style="align-items: center;">
                                                <button
                                                    type="button"
                                                    class="btn btn-secondary"
                                                    style="background-color: #fff; color: black; height: 56px; min-width: 135px; border: 1px solid #0e873f; margin: 2px 5px!important;"
                                                    v-on:click="captureAndSave"
                                                >
                                                    Sao chép ảnh HĐ
                                                </button>
                                                <button
                                                    style="background-color: #0e873f; color: #fff; height: 56px; font-size: 1.05rem; margin: 2px 5px!important; min-width: 145px;"
                                                    type="button"
                                                    class="btn btn-pill ml-2"
                                                    v-on:click="openCheckout"
                                                >
                                                    Thanh toán<br>{{ formatPrice(totalPrice) }}
                                                </button>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Giao diện thiết bị nhỏ (Mobile) -->
        <div v-else>
            <div class="card border-0" style="background-color: transparent; height: 100%; margin-top: 10px;">
                <div class="card-body p-0">
                    <div class="row position-relative" style="margin-left: 0; height: 100%; width: 100%;">
                        <div
                            class="col-12"
                            style="overflow: auto; -ms-overflow-style: none; scrollbar-width: none; border: none; margin: 0;"
                            :style="{ height: isMini ? '7%' : '5%' }"
                        >
                            <div class="form-row" style="height: 100%; text-align: center; align-items: center;">
                                <div class="form-group mb-0" style="height: 100%;">
                                    <nav style="height: 100%;">
                                        <div
                                            class="nav nav-tabs"
                                            role="tablist"
                                            style="border: 0; font-size: 1rem; line-height: 1.5rem; display: flex; flex-direction: row; flex-wrap: nowrap; height: 100%;"
                                        >
                                            <a
                                                style="align-self: center; min-width: 100px; border-radius: 5px; background-color: #ffffff; height: 100%; margin: 0; cursor: pointer;"
                                                class="nav-item nav-link text-dark"
                                                :class="[categoryId === 0 ? 'active' : '']"
                                                v-on:click="selectedCategory(null)"
                                            >Tất cả</a>
                                            <a
                                                v-for="category in categoriesList"
                                                :key="category.id"
                                                style="align-self: center; min-width: 100px; border-radius: 5px; margin: 0 0 0 10px; background-color: #ffffff; height: 100%; cursor: pointer;"
                                                class="nav-item nav-link text-dark"
                                                :class="[categoryId === category.id ? 'active' : '']"
                                                v-on:click="selectedCategory(category)"
                                            >{{ category.category_name }}</a>
                                        </div>
                                    </nav>
                                </div>
                            </div>
                        </div>

                        <div
                            class="col-12"
                            style="overflow: auto; -ms-overflow-style: none; scrollbar-width: none; padding: 0!important;"
                            :style="{ height: shopItems.length > 0 ? (isMini ? '75%' : '80%') : (isMini ? '90%' : '92%') }"
                        >
                            <div v-if="catalogError" class="alert alert-danger m-2 d-flex justify-content-between align-items-center">
                                <span>{{ catalogError }}</span>
                                <button type="button" class="btn btn-sm btn-outline-danger" v-on:click="loadCatalog">Tải lại</button>
                            </div>

                            <div v-if="isLoadingCatalog" class="row" style="padding-top: 5px; margin: 0;">
                                <div v-for="n in 9" :key="'prod-skel-mobile-' + n" class="col-4 mb-2" style="padding: 0 5px;">
                                    <div class="card border-0 shadow-sm" style="height: 140px; max-width: 155px;">
                                        <div class="pos-skeleton" style="height: 80px; width: 100%;"></div>
                                        <div class="card-body p-2">
                                            <div class="pos-skeleton mx-auto mb-1" style="height: 14px; width: 85%; border-radius: 4px;"></div>
                                            <div class="pos-skeleton mx-auto" style="height: 12px; width: 55%; border-radius: 4px;"></div>
                                        </div>
                                    </div>
                                </div>
                            </div>

                            <div v-else class="row" style="padding-top: 5px; margin: 0;">
                                <div
                                    v-for="product in products_list"
                                    :key="product.id"
                                    class="col-4 mb-2"
                                    style="cursor: pointer; border-radius: 5px; padding: 0 5px;"
                                >
                                    <div class="card border-0 shadow" style="max-height: 145px; max-width: 155px;" v-on:click="addProductToShop(product)">
                                        <div
                                            class="position-absolute text-white"
                                            style="padding: 4px 6px; right: 0; z-index: 10; background-color: #6C7D8C; opacity: 0.9; border-radius: 5px;"
                                        >
                                            <span style="font-size: 0.8rem; font-weight: 600;">{{ formatPrice(product.product_price) }}</span>
                                        </div>
                                        <div class="position-relative">
                                            <img
                                                style="height: 80px; width: 100%; object-fit: cover;"
                                                :src="product.image"
                                                class="card-img-top"
                                                alt="Ảnh sản phẩm"
                                            >
                                        </div>
                                        <div class="card-body" style="width: 100%; padding: 0; text-align: center; height: 60px;">
                                            <h6 style="font-size: 14px;" class="card-title mb-0 mt-2">{{ product.product_name }}</h6>
                                        </div>
                                        <div
                                            v-if="getItemQtyInShopByProductId(product.id) > 0"
                                            class="mb-2"
                                            style="max-width: 150px; border-radius: 5px; width: 100%; height: 22px; background-color: #ffffff; bottom: 30px; z-index: 10; text-align: center;"
                                            v-on:click.stop
                                        >
                                            <div class="input-group d-flex justify-content-around align-items-center" style="height: 100%;">
                                                <a class="btn shadow-none p-0 px-2" v-on:click="decreaseItem(getItemInShopByProductId(product.id))">
                                                    <i class="bi bi-dash-lg"></i>
                                                </a>
                                                <h6 class="mb-0">{{ getItemQtyInShopByProductId(product.id) }}</h6>
                                                <a class="btn shadow-none p-0 px-2" v-on:click="increaseItem(getItemInShopByProductId(product.id))">
                                                    <i class="bi bi-plus-lg" style="color: green;"></i>
                                                </a>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <div
                            v-if="shopItems.length > 0"
                            class="col-12 p-0 d-flex justify-content-center"
                            style="height: 10%!important; background-color: #fff; border: none; margin: 0;"
                        >
                            <button
                                style="background-color: #0e873f; color: #fff; height: 75%; width: 92%; margin-top: 5px!important; font-size: 17px;"
                                type="button"
                                class="btn btn-pill d-flex justify-content-around align-items-center text-center"
                                v-on:click="openCheckout"
                            >
                                <div>
                                    <i class="bi bi-bag mr-1" style="font-size: 19px;"></i>
                                    <span class="badge bg-danger mr-2">{{ quantityItem }}</span>
                                    {{ formatPrice(totalPrice) }}
                                </div>
                                <span>Thanh toán</span>
                            </button>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Khung chụp ảnh hóa đơn ẩn (dùng chung cho cả giỏ hàng và màn hình Thanh toán thành công) -->
        <div
            ref="screenshot"
            style="position: fixed; left: -9999px; top: 0; width: 360px; background-color: #fff; padding: 12px;"
        >
            <div ref="screenshotElement" style="background-color: #fff; padding: 12px; border: 1px solid #ebedef;">
                <div class="text-center mb-2" v-if="completedSale">
                    <strong>HÓA ĐƠN BÁN HÀNG</strong>
                    <div class="small text-muted">Mã đơn: {{ completedSale.reference }}</div>
                </div>
                <table class="table table-sm mb-0" style="width: 100%!important;">
                    <tbody>
                        <tr v-for="item in receiptPreviewItems" :key="'receipt-' + item.id">
                            <td class="align-middle">
                                <div class="d-flex justify-content-between">
                                    <span style="font-weight: 600;">{{ item.product_name }}</span>
                                    <span>
                                        <strong style="color: #2f5cdb;">{{ item.quantity }}</strong>
                                        x {{ formatPrice(item.product_price) }}
                                    </span>
                                </div>
                                <div v-if="item.note" class="small text-muted" style="font-style: italic;">
                                    Ghi chú: {{ item.note }}
                                </div>
                            </td>
                        </tr>
                        <tr>
                            <td class="pt-2">
                                <div class="d-flex justify-content-between">
                                    <strong>Tổng ({{ receiptPreviewQuantity }} SP)</strong>
                                    <strong>{{ formatPrice(receiptPreviewTotal) }}</strong>
                                </div>
                                <div v-if="completedSale" class="d-flex justify-content-between small mt-1">
                                    <span>Tiền thừa</span>
                                    <span>{{ formatPrice(completedSale.change) }}</span>
                                </div>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</template>

<script>
import html2canvas from 'html2canvas';
import { ref, watchEffect } from 'vue';

const CART_STORAGE_KEY = 'nhadom.pos.cart.v1';
const LEGACY_CART_STORAGE_KEY = 'shopItems';
const vndFormatter = new Intl.NumberFormat('vi-VN');

export const useMedia = (query) => {
    const matches = ref(true);

    watchEffect((onInvalidate) => {
        const media = window.matchMedia(query);

        if (media.matches !== matches.value) {
            matches.value = media.matches;
        }

        const onChange = () => {
            matches.value = media.matches;
        };

        media.addEventListener('change', onChange);

        onInvalidate(() => {
            media.removeEventListener('change', onChange);
        });
    });

    return matches;
};

export default {
    props: ['products_url', 'categories_url', 'sale_store'],
    data() {
        return {
            shopItems: [],
            allProducts: [],
            products_list: [],
            categoriesList: [],
            isLoadingCatalog: true,
            catalogError: '',
            isShowCheckout: false,
            paid: 0,
            paymentMethod: 'Cash',
            categoryId: 0,
            isSmallDevice: useMedia('only screen and (max-width : 767px)'),
            isMediumDevice: useMedia('only screen and (min-width : 768px) and (max-width : 992px)'),
            isLargeDevice: useMedia('only screen and (min-width : 993px) and (max-width : 1200px)'),
            isMini: useMedia('(max-height: 700px)'),
            isSubmitting: false,
            checkoutError: '',
            pendingClientUuid: null,
            completedSale: null,
            copyFeedback: '',
        };
    },
    mounted() {
        this.restoreCartFromStorage();
        this.loadCatalog();
        window.addEventListener('keydown', this.handleGlobalKeydown);
    },
    beforeUnmount() {
        window.removeEventListener('keydown', this.handleGlobalKeydown);
    },
    watch: {
        shopItems: {
            handler(items) {
                this.pendingClientUuid = null;
                if (!Array.isArray(items) || items.length === 0) {
                    localStorage.removeItem(CART_STORAGE_KEY);
                } else {
                    localStorage.setItem(CART_STORAGE_KEY, JSON.stringify(items));
                }
            },
            deep: true,
        },
    },
    computed: {
        totalPrice() {
            return this.shopItems.reduce((total, item) => {
                return total + (Number(item.product_price) || 0) * (Number(item.quantity) || 0);
            }, 0);
        },
        quantityItem() {
            return this.shopItems.reduce((sum, item) => {
                return sum + (Number(item.quantity) || 0);
            }, 0);
        },
        formattedPaid: {
            get() {
                return vndFormatter.format(Math.round(Number(this.paid) || 0));
            },
            set(value) {
                const digits = String(value ?? '').replace(/\D/g, '');
                this.paid = digits === '' ? 0 : parseInt(digits, 10);
            },
        },
        quickCashSuggestions() {
            const total = Math.round(Number(this.totalPrice) || 0);
            const suggestions = [
                {
                    label: 'Đủ tiền',
                    amount: total,
                    isExact: true,
                },
            ];

            if (total <= 0) {
                return suggestions;
            }

            const candidates = [
                Math.ceil(total / 1000) * 1000,
                Math.ceil(total / 10000) * 10000,
                Math.ceil(total / 50000) * 50000,
                Math.ceil(total / 100000) * 100000,
                Math.max(200000, Math.ceil(total / 200000) * 200000),
                Math.max(500000, Math.ceil(total / 500000) * 500000),
            ];

            const seen = new Set([total]);
            const uniqueAmounts = [];

            for (const candidate of candidates) {
                if (candidate > total && !seen.has(candidate)) {
                    seen.add(candidate);
                    uniqueAmounts.push(candidate);
                }
            }

            uniqueAmounts.sort((a, b) => a - b);

            for (const amount of uniqueAmounts.slice(0, 5)) {
                suggestions.push({
                    label: this.formatPrice(amount),
                    amount,
                    isExact: false,
                });
            }

            return suggestions;
        },
        receiptPreviewItems() {
            return this.completedSale ? this.completedSale.items : this.shopItems;
        },
        receiptPreviewQuantity() {
            return this.completedSale ? this.completedSale.quantity : this.quantityItem;
        },
        receiptPreviewTotal() {
            return this.completedSale ? this.completedSale.total : this.totalPrice;
        },
    },
    methods: {
        restoreCartFromStorage() {
            let raw = localStorage.getItem(CART_STORAGE_KEY);
            if (!raw) {
                const legacyRaw = localStorage.getItem(LEGACY_CART_STORAGE_KEY);
                if (legacyRaw) {
                    raw = legacyRaw;
                    localStorage.removeItem(LEGACY_CART_STORAGE_KEY);
                }
            }

            if (!raw) {
                return;
            }

            try {
                const parsed = JSON.parse(raw);
                if (Array.isArray(parsed)) {
                    this.shopItems = parsed.map((item) => ({
                        id: item.id,
                        quantity: Math.max(1, parseInt(item.quantity, 10) || 1),
                        product_price: Number(item.product_price) || 0,
                        product_name: item.product_name || '',
                        isShowNote: Boolean(item.isShowNote),
                        note: typeof item.note === 'string' ? item.note : '',
                        product_is_discount: item.product_is_discount || 0,
                        product_discount_percentage: item.product_discount_percentage || 0,
                        product_discount_amount: item.product_discount_amount || 0,
                    }));
                }
            } catch (e) {
                localStorage.removeItem(CART_STORAGE_KEY);
            }
        },
        handleGlobalKeydown(event) {
            if (this.completedSale && event.key === 'Enter') {
                event.preventDefault();
                this.startNewOrder();
            }
        },
        formatPrice(value) {
            return `${vndFormatter.format(Math.round(Number(value) || 0))} ₫`;
        },
        async loadCatalog() {
            this.isLoadingCatalog = true;
            this.catalogError = '';

            try {
                const [productsRes, categoriesRes] = await Promise.all([
                    fetch(this.products_url || '/app/pos/products', {
                        credentials: 'same-origin',
                        headers: { Accept: 'application/json' },
                    }),
                    fetch(this.categories_url || '/app/pos/categories', {
                        credentials: 'same-origin',
                        headers: { Accept: 'application/json' },
                    }),
                ]);

                if (!productsRes.ok || !categoriesRes.ok) {
                    throw new Error('HTTP error loading catalog');
                }

                const productsPayload = await productsRes.json();
                const categoriesPayload = await categoriesRes.json();

                const rawProducts = Array.isArray(productsPayload)
                    ? productsPayload
                    : (productsPayload.data || []);
                const rawCategories = Array.isArray(categoriesPayload)
                    ? categoriesPayload
                    : (categoriesPayload.data || []);

                this.allProducts = rawProducts.map((item) => ({
                    id: item.id,
                    product_name: item.product_name,
                    product_code: item.product_code,
                    barcode: item.barcode,
                    category_id: item.category_id,
                    product_price_old: item.price,
                    product_price: item.effective_price,
                    quantity: item.quantity,
                    unit: item.unit,
                    image: item.image_url,
                    product_is_discount: item.product_is_discount || 0,
                    product_discount_percentage: item.product_discount_percentage || 0,
                    product_discount_amount: item.product_discount_amount || 0,
                }));

                this.categoriesList = rawCategories;
                this.applyCategoryFilter();
            } catch (error) {
                this.catalogError = 'Không thể tải danh sách sản phẩm. Vui lòng kiểm tra kết nối mạng và thử lại.';
            } finally {
                this.isLoadingCatalog = false;
            }
        },
        applyCategoryFilter() {
            if (this.categoryId && this.categoryId !== 0) {
                this.products_list = this.allProducts.filter((product) => product.category_id === this.categoryId);
            } else {
                this.products_list = [...this.allProducts];
            }
        },
        selectedCategory(category) {
            this.categoryId = category != null ? category.id : 0;
            this.applyCategoryFilter();
        },
        removeItem(item) {
            const index = this.shopItems.indexOf(item);
            if (index > -1) {
                this.shopItems.splice(index, 1);
            }
        },
        addProductToShop(product) {
            const existProduct = this.shopItems.find((item) => item.id === product.id);
            if (existProduct === undefined) {
                this.shopItems.push({
                    id: product.id,
                    quantity: 1,
                    product_price: product.product_price,
                    product_name: product.product_name,
                    isShowNote: false,
                    note: '',
                    product_is_discount: product.product_is_discount || 0,
                    product_discount_percentage: product.product_discount_percentage || 0,
                    product_discount_amount: product.product_discount_amount || 0,
                });
            } else {
                existProduct.quantity += 1;
            }
        },
        increaseItem(item) {
            if (!item) return;
            item.quantity += 1;
        },
        decreaseItem(item) {
            if (!item) return;
            item.quantity -= 1;
            if (item.quantity <= 0) {
                this.removeItem(item);
            }
        },
        generateClientUuid() {
            if (typeof crypto !== 'undefined' && typeof crypto.randomUUID === 'function') {
                return crypto.randomUUID();
            }
            return 'xxxxxxxx-xxxx-4xxx-yxxx-xxxxxxxxxxxx'.replace(/[xy]/g, (c) => {
                const r = (Math.random() * 16) | 0;
                const v = c === 'x' ? r : (r & 0x3) | 0x8;
                return v.toString(16);
            });
        },
        extractVietnameseError(jqXHR) {
            if (!jqXHR || jqXHR.status === 0) {
                return 'Không thể kết nối máy chủ. Vui lòng kiểm tra kết nối mạng và thử lại.';
            }

            if (jqXHR.status === 403) {
                return 'Bạn không có quyền thực hiện thanh toán đơn hàng này.';
            }

            if (jqXHR.status === 419) {
                return 'Phiên làm việc đã hết hạn. Vui lòng tải lại trang và đăng nhập lại.';
            }

            const responseJson = jqXHR.responseJSON;
            if (responseJson && responseJson.errors) {
                const messages = Object.values(responseJson.errors).flat().filter(Boolean);
                if (messages.length > 0) {
                    return messages.join(' ');
                }
            }

            if (responseJson && typeof responseJson.message === 'string' && responseJson.message.trim() !== '') {
                return responseJson.message;
            }

            return 'Không thể hoàn tất thanh toán. Vui lòng kiểm tra lại thông tin và thử lại.';
        },
        saleStore() {
            if (this.isSubmitting || this.shopItems.length === 0 || this.paid < this.totalPrice) {
                return;
            }

            this.isSubmitting = true;
            this.checkoutError = '';

            if (!this.pendingClientUuid) {
                this.pendingClientUuid = this.generateClientUuid();
            }

            const itemsSnapshot = this.shopItems.map((item) => ({ ...item }));
            const quantitySnapshot = this.quantityItem;

            const payload = {
                items: this.shopItems.map((item) => ({
                    product_id: item.id,
                    quantity: item.quantity,
                    note: item.note && item.note.trim() !== '' ? item.note.trim() : null,
                })),
                customer_id: null,
                payment_method: this.paymentMethod === 'Bank Transfer' ? 'bank_transfer' : 'cash',
                paid_amount: Math.round(this.paid),
                client_uuid: this.pendingClientUuid,
            };

            $.ajaxSetup({
                headers: {
                    'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content'),
                    Accept: 'application/json',
                },
            });

            $.ajax({
                url: this.sale_store || '/app/pos/checkout',
                type: 'POST',
                contentType: 'application/json; charset=utf-8',
                dataType: 'json',
                data: JSON.stringify(payload),
                success: (response) => {
                    this.isSubmitting = false;
                    this.pendingClientUuid = null;
                    this.isShowCheckout = false;
                    this.checkoutError = '';
                    this.copyFeedback = '';

                    this.completedSale = {
                        sale_id: response.sale_id,
                        reference: response.reference,
                        total: response.total,
                        change: response.change,
                        print_url: response.print_url,
                        items: itemsSnapshot,
                        quantity: quantitySnapshot,
                    };

                    for (const sold of itemsSnapshot) {
                        const found = this.allProducts.find((p) => p.id === sold.id);
                        if (found && typeof found.quantity === 'number') {
                            found.quantity -= sold.quantity;
                        }
                    }
                    this.applyCategoryFilter();

                    this.shopItems = [];
                    localStorage.removeItem(CART_STORAGE_KEY);
                },
                error: (jqXHR) => {
                    this.isSubmitting = false;
                    this.checkoutError = this.extractVietnameseError(jqXHR);
                },
            });
        },
        openCheckout() {
            if (this.shopItems.length === 0) return;
            this.checkoutError = '';
            this.paid = this.totalPrice;
            this.isShowCheckout = true;
        },
        closeCheckout() {
            if (this.isSubmitting) return;
            this.checkoutError = '';
            this.isShowCheckout = false;
        },
        showCheckout() {
            if (this.isShowCheckout) {
                this.closeCheckout();
            } else {
                this.openCheckout();
            }
        },
        printReceipt() {
            if (this.completedSale && this.completedSale.print_url) {
                window.open(this.completedSale.print_url, '_blank', 'noopener');
            }
        },
        startNewOrder() {
            this.completedSale = null;
            this.copyFeedback = '';
            this.checkoutError = '';
            this.paid = 0;
            this.paymentMethod = 'Cash';
        },
        selectedPaymentMethod(idx) {
            this.paymentMethod = idx === 2 ? 'Bank Transfer' : 'Cash';
        },
        showNote(item) {
            item.isShowNote = !item.isShowNote;
        },
        getItemInShopByProductId(id) {
            return this.shopItems.find((item) => item.id === id);
        },
        getItemQtyInShopByProductId(id) {
            const item = this.shopItems.find((entry) => entry.id === id);
            return (item && item.quantity) || 0;
        },
        async captureAndSave() {
            const element = this.$refs.screenshotElement;
            if (!element) {
                return;
            }

            try {
                const canvas = await html2canvas(element, { backgroundColor: '#ffffff' });
                const dataURL = canvas.toDataURL('image/png');

                try {
                    const response = await fetch(dataURL);
                    const blob = await response.blob();

                    await navigator.clipboard.write([
                        new ClipboardItem({ 'image/png': blob }),
                    ]);

                    this.copyFeedback = 'Đã sao chép ảnh hóa đơn vào bộ nhớ tạm.';
                } catch (clipboardErr) {
                    const downloadLink = document.createElement('a');
                    downloadLink.href = dataURL;
                    downloadLink.download = this.completedSale
                        ? `hoa-don-${this.completedSale.reference}.png`
                        : 'hoa-don.png';
                    downloadLink.click();
                    this.copyFeedback = 'Đã tải ảnh hóa đơn xuống thiết bị.';
                }
            } catch (error) {
                this.copyFeedback = 'Không thể tạo ảnh hóa đơn. Vui lòng thử in hóa đơn.';
            }
        },
        addPaid(number) {
            this.paid = number;
        },
    },
};
</script>

<style scoped>
@keyframes rightToLeft {
    0% {
        opacity: 0;
        transform: translate3d(100%, 0, 0);
    }
    100% {
        opacity: 1;
        transform: none;
    }
}

.modal-content {
    position: fixed;
    right: 0;
    top: 56px;
    bottom: 0;
    margin-top: 0 !important;
    animation-name: rightToLeft;
    animation-duration: 0.25s;
    background-color: #fefefe;
    padding: 20px;
    border: 1px solid #888;
}

.modal {
    display: block !important;
    position: fixed;
    z-index: 1050;
    left: 0;
    top: 0;
    width: 100%;
    height: 100%;
    overflow: auto;
    background-color: rgba(0, 0, 0, 0.4);
}

.nav-item.nav-link.text-dark.active {
    border: 1px solid #5959ff !important;
    font-weight: 600;
}

@keyframes posSkeletonPulse {
    0% {
        background-position: 200% 0;
    }
    100% {
        background-position: -200% 0;
    }
}

.pos-skeleton {
    background: linear-gradient(90deg, #eceff1 25%, #f8f9fa 50%, #eceff1 75%);
    background-size: 200% 100%;
    animation: posSkeletonPulse 1.4s ease-in-out infinite;
}
</style>
