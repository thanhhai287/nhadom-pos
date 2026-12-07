<?php

namespace Modules\Sale\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Modules\Sale\Entities\Promotion;

class SavePromotionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return Gate::allows('manage_promotions');
    }

    protected function prepareForValidation(): void
    {
        $rawCode = $this->input('code');
        if ($rawCode !== null) {
            $cleanCode = Str::upper(trim((string) $rawCode));
            $this->merge([
                'code' => $cleanCode !== '' ? $cleanCode : null,
            ]);
        }

        if ($this->input('time_from') === '') {
            $this->merge(['time_from' => null]);
        }
        if ($this->input('time_to') === '') {
            $this->merge(['time_to' => null]);
        }
        if ($this->input('usage_limit') === '') {
            $this->merge(['usage_limit' => null]);
        }

        // If HTML form submitted type-specific fields instead of a pre-built rules array, assemble rules
        $existingRules = $this->input('rules');
        if (!is_array($existingRules) || empty($existingRules)) {
            $type = (string) $this->input('type', '');
            $assembled = $this->assembleRulesFromForm($type);
            if (!empty($assembled)) {
                $this->merge(['rules' => $assembled]);
            }
        }
    }

    public function rules(): array
    {
        $promoId = $this->route('promotion')?->id ?? $this->route('promotion');

        return [
            'code' => [
                'nullable',
                'string',
                'max:80',
                Rule::unique('promotions', 'code')->ignore($promoId),
            ],
            'name' => ['required', 'string', 'max:200'],
            'type' => [
                'required',
                'string',
                Rule::in([
                    Promotion::TYPE_ORDER_DISCOUNT,
                    Promotion::TYPE_PRODUCT_DISCOUNT,
                    Promotion::TYPE_BUY_X_GET_Y,
                ]),
            ],
            'rules' => ['required', 'array'],
            'starts_at' => ['nullable', 'date'],
            'ends_at' => ['nullable', 'date', 'after_or_equal:starts_at'],
            'time_from' => ['nullable', 'regex:/^\d{2}:\d{2}$/'],
            'time_to' => ['nullable', 'regex:/^\d{2}:\d{2}$/'],
            'days_of_week' => ['nullable', 'array'],
            'days_of_week.*' => ['integer', 'min:0', 'max:6'],
            'customer_group_ids' => ['nullable', 'array'],
            'customer_group_ids.*' => ['integer', 'exists:customer_groups,id'],
            'usage_limit' => ['nullable', 'integer', 'min:1'],
            'is_stackable' => ['nullable', 'boolean'],
            'auto_apply' => ['nullable', 'boolean'],
            'priority' => ['nullable', 'integer', 'min:-1000', 'max:10000'],
            'is_active' => ['nullable', 'boolean'],
        ];
    }

    public function withValidator($validator): void
    {
        $validator->after(function ($validator) {
            $data = $validator->getData();
            $type = (string) ($data['type'] ?? '');
            $rules = is_array($data['rules'] ?? null) ? $data['rules'] : [];

            if ($type === Promotion::TYPE_ORDER_DISCOUNT) {
                $tiers = $rules['tiers'] ?? null;
                $hasValidTier = false;
                if (is_array($tiers)) {
                    foreach ($tiers as $t) {
                        if (is_array($t) && (float) ($t['discount_value'] ?? 0) > 0) {
                            $hasValidTier = true;
                            break;
                        }
                    }
                } elseif ((float) ($rules['discount_value'] ?? 0) > 0) {
                    $hasValidTier = true;
                }

                if (!$hasValidTier) {
                    $validator->errors()->add('rules', 'Vui lòng nhập ít nhất 1 mức giảm giá hợp lệ lớn hơn 0.');
                }
            } elseif ($type === Promotion::TYPE_PRODUCT_DISCOUNT) {
                if ((float) ($rules['discount_value'] ?? 0) <= 0) {
                    $validator->errors()->add('rules', 'Giá trị giảm giá sản phẩm phải lớn hơn 0.');
                }
            } elseif ($type === Promotion::TYPE_BUY_X_GET_Y) {
                $giftPid = (int) ($rules['gift_product_id'] ?? $rules['get_product_id'] ?? 0);
                if ($giftPid <= 0) {
                    $validator->errors()->add('rules', 'Vui lòng chọn sản phẩm quà tặng cho chương trình Mua X tặng Y.');
                }
            }
        });
    }

    public function messages(): array
    {
        return [
            'name.required' => 'Vui lòng nhập tên chương trình khuyến mãi.',
            'code.unique' => 'Mã chương trình khuyến mãi này đã tồn tại.',
            'type.required' => 'Vui lòng chọn loại khuyến mãi.',
            'type.in' => 'Loại khuyến mãi không hợp lệ.',
            'rules.required' => 'Vui lòng cấu hình quy tắc khuyến mãi.',
            'ends_at.after_or_equal' => 'Thời điểm kết thúc phải sau hoặc bằng thời điểm bắt đầu.',
            'time_from.regex' => 'Giờ bắt đầu phải theo định dạng HH:MM (ví dụ 08:00).',
            'time_to.regex' => 'Giờ kết thúc phải theo định dạng HH:MM (ví dụ 21:30).',
            'usage_limit.min' => 'Giới hạn lượt áp dụng phải từ 1 trở lên.',
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function assembleRulesFromForm(string $type): array
    {
        if ($type === Promotion::TYPE_ORDER_DISCOUNT) {
            $rawTiers = $this->input('tiers');
            $tiers = [];
            if (is_array($rawTiers)) {
                foreach ($rawTiers as $row) {
                    if (!is_array($row)) {
                        continue;
                    }
                    $val = (float) ($row['discount_value'] ?? 0);
                    if ($val <= 0) {
                        continue;
                    }
                    $tiers[] = [
                        'min_order_amount' => max(0, (int) round((float) ($row['min_order_amount'] ?? 0))),
                        'discount_type' => ($row['discount_type'] ?? 'percent') === 'amount' ? 'amount' : 'percent',
                        'discount_value' => $val,
                        'max_discount_amount' => isset($row['max_discount_amount']) && $row['max_discount_amount'] !== ''
                            ? max(0, (int) round((float) $row['max_discount_amount']))
                            : null,
                    ];
                }
            }
            return !empty($tiers) ? ['tiers' => $tiers] : [];
        }

        if ($type === Promotion::TYPE_PRODUCT_DISCOUNT) {
            $val = (float) $this->input('pd_discount_value', 0);
            if ($val <= 0) {
                return [];
            }

            return [
                'product_ids' => array_values(array_filter(array_map('intval', (array) $this->input('pd_product_ids', [])))),
                'category_ids' => array_values(array_filter(array_map('intval', (array) $this->input('pd_category_ids', [])))),
                'min_quantity' => max(1, (int) $this->input('pd_min_quantity', 1)),
                'discount_type' => $this->input('pd_discount_type') === 'amount' ? 'amount' : 'percent',
                'discount_value' => $val,
                'apply_per_unit' => $this->boolean('pd_apply_per_unit', true),
                'max_discount_amount' => $this->filled('pd_max_discount_amount')
                    ? max(0, (int) round((float) $this->input('pd_max_discount_amount')))
                    : null,
            ];
        }

        if ($type === Promotion::TYPE_BUY_X_GET_Y) {
            $giftPid = (int) $this->input('bx_gift_product_id', 0);
            if ($giftPid <= 0) {
                return [];
            }

            return [
                'buy_product_ids' => array_values(array_filter(array_map('intval', (array) $this->input('bx_buy_product_ids', [])))),
                'buy_category_ids' => array_values(array_filter(array_map('intval', (array) $this->input('bx_buy_category_ids', [])))),
                'buy_quantity' => max(1, (int) $this->input('bx_buy_quantity', 1)),
                'gift_product_id' => $giftPid,
                'gift_quantity' => max(1, (int) $this->input('bx_gift_quantity', 1)),
                'max_cycles' => $this->filled('bx_max_cycles') ? max(1, (int) $this->input('bx_max_cycles')) : null,
            ];
        }

        return [];
    }
}
