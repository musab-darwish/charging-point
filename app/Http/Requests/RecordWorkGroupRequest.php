<?php

namespace App\Http\Requests;

use App\Http\Requests\Concerns\HasWorkItems;
use App\Models\Customer;
use App\Models\Transaction;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

/**
 * The work of several customers, said in one go and recorded together: for
 * each one a customer (picked, or a new name), the items, and whether they paid.
 */
class RecordWorkGroupRequest extends FormRequest
{
    use HasWorkItems;

    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $orders = $this->input('orders');

        $this->merge(['orders' => collect(is_array($orders) ? $orders : [])
            ->map(fn ($order) => [
                'customer_id' => ($order['customer_id'] ?? null) ?: null,
                'new_customer_name' => preg_replace('/\s+/u', ' ', trim((string) ($order['new_customer_name'] ?? ''))) ?: null,
                'pay_now' => filter_var($order['pay_now'] ?? false, FILTER_VALIDATE_BOOLEAN),
                'items' => $this->tidyItems($order['items'] ?? null),
            ])
            ->values()
            ->all()]);
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $rules = [
            'date' => ['required', 'date_format:Y-m-d', 'before_or_equal:today'],
            'form_token' => ['required', 'uuid'],
        ];

        // Sent again after it was recorded: the controller does nothing.
        return $this->alreadyRecorded() ? $rules : [
            ...$rules,
            'orders' => ['required', 'array', 'min:1', 'max:20'],
            'orders.*.customer_id' => ['nullable', 'required_without:orders.*.new_customer_name', 'integer', 'exists:customers,id'],
            'orders.*.new_customer_name' => ['nullable', 'string', 'max:100', 'unique:customers,name'],
            'orders.*.pay_now' => ['boolean'],
            ...$this->itemRules('orders.*.items'),
        ];
    }

    /**
     * The walk-in customer only pays on the spot.
     */
    public function after(): array
    {
        return [
            function (Validator $validator) {
                if (! $validator->errors()->isEmpty() || $this->alreadyRecorded()) {
                    return;
                }

                $walkIn = Customer::walkIn()->id;

                foreach ($this->input('orders') as $index => $order) {
                    if ((int) $order['customer_id'] === $walkIn && ! $order['pay_now']) {
                        $validator->errors()->add("orders.$index.customer_id", 'شغل الزبون العابر يُسجَّل مدفوعاً فوراً. اختر «واصل» أو اكتب اسمه.');
                    }
                }
            },
        ];
    }

    /**
     * Get custom messages for validator errors.
     *
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'orders.required' => 'أضف زبوناً واحداً على الأقل.',
            'orders.max' => 'يمكن تسجيل 20 زبوناً معاً على الأكثر.',
            'orders.*.customer_id.required_without' => 'اختر زبوناً أو اكتب اسم زبون جديد.',
            'orders.*.customer_id.exists' => 'هذا الزبون لم يعد موجوداً. اختره من جديد.',
            'orders.*.new_customer_name.unique' => 'يوجد زبون باسم «:input». اختره من البحث بدلاً من إضافته من جديد.',
            'orders.*.items.*.unit_price.required' => 'اكتب سعر كل بند.',
            'date.before_or_equal' => 'لا يمكن تسجيل شغل في يوم لم يأتِ بعد.',
            ...$this->itemMessages('orders.*.items'),
        ];
    }

    public function alreadyRecorded(): bool
    {
        return Transaction::where('form_token', (string) $this->input('form_token'))->exists();
    }

    public function day(): CarbonImmutable
    {
        return CarbonImmutable::parse($this->validated('date'));
    }

    /**
     * Each customer's work, ready to record.
     *
     * @return list<array{customer_id: int|null, new_customer_name: string|null, pay_now: bool, items: list<array{price_item_id: int|null, category: string, description: string, quantity: int, unit_price: string}>}>
     */
    public function orders(): array
    {
        return array_map(fn (array $order) => [
            'customer_id' => $order['customer_id'] ? (int) $order['customer_id'] : null,
            'new_customer_name' => $order['new_customer_name'],
            'pay_now' => (bool) $order['pay_now'],
            'items' => $this->readyItems($order['items']),
        ], $this->validated('orders'));
    }
}
