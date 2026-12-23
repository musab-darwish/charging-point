<?php

namespace App\Http\Requests;

use App\Actions\AddOneTimeCustomer;
use App\Models\Customer;
use App\Models\Device;
use App\Models\PriceItem;
use App\Models\Socket;
use App\Support\Numbers;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * Leaving a device to charge: whose it is, which charging item, its price,
 * and the socket (none: it waits for one).
 */
class PlaceDeviceRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Tidy the text and accept prices typed with Arabic digits.
     */
    protected function prepareForValidation(): void
    {
        $tidy = fn ($value) => preg_replace('/\s+/u', ' ', trim((string) $value)) ?: null;

        $this->merge([
            'customer_id' => $this->input('customer_id') ?: null,
            'new_customer_name' => $tidy($this->input('new_customer_name')),
            'one_time' => $this->boolean('one_time'),
            'socket_id' => $this->input('socket_id') ?: null,
            'unit_price' => Numbers::normalize($this->input('unit_price')),
            'note' => $tidy($this->input('note')),
            'pay_now' => $this->boolean('pay_now'),
        ]);
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        // The same form again: the controller only has to say so.
        if ($this->alreadyPlaced()) {
            return ['form_token' => ['required', 'uuid']];
        }

        return [
            // A device needs an owner to call: the nameless walk-in customer won't do.
            'customer_id' => ['nullable', 'required_without:new_customer_name', 'integer', Rule::exists('customers', 'id')->where('is_walk_in', false)],
            // A one-time customer may share a regular's name; the day is added to it then.
            'new_customer_name' => ['nullable', 'string', 'min:2', 'max:100', 'regex:/\p{L}/u', Rule::when(! $this->boolean('one_time'), 'unique:customers,name')],
            'one_time' => ['boolean'],
            'socket_id' => ['nullable', 'integer', 'exists:sockets,id'],
            'price_item_id' => ['required', 'integer', Rule::exists('price_items', 'id')->where('category', 'charging')->where('is_active', true)],
            'unit_price' => ['required', 'numeric', 'gt:0', 'max:9999.99', 'decimal:0,2'],
            'note' => ['nullable', 'string', 'max:60'],
            'pay_now' => ['boolean'],
            'form_token' => ['required', 'uuid'],
        ];
    }

    /**
     * A socket feeding another strip takes no device.
     */
    public function after(): array
    {
        return [
            function (Validator $validator) {
                if ($validator->errors()->isEmpty() && ! $this->alreadyPlaced() && $this->input('socket_id') && Socket::find($this->input('socket_id'))->isLink()) {
                    $validator->errors()->add('socket_id', 'هذا الإبريز موصول به مشترك آخر. اختر إبريزاً فارغاً.');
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
            'customer_id.required_without' => 'اختر الزبون أولاً، أو اكتب اسمه لإضافته.',
            'customer_id.exists' => 'اختر زبوناً باسمه، فالجهاز يُستلم لاحقاً.',
            'new_customer_name.unique' => 'يوجد زبون بهذا الاسم. اختره من البحث بدلاً من إضافته من جديد.',
            'new_customer_name.min' => 'اكتب اسم الزبون بالحروف.',
            'new_customer_name.regex' => 'اكتب اسم الزبون بالحروف.',
            'socket_id.exists' => 'هذا الإبريز لم يعد موجوداً في رسم المحل.',
            'price_item_id.required' => 'اختر نوع الجهاز.',
            'price_item_id.exists' => 'هذا الصنف غير متاح للشحن.',
            'unit_price.required' => 'اكتب السعر.',
            'unit_price.numeric' => 'اكتب السعر بالأرقام، مثل 3 أو 2.50.',
            'unit_price.gt' => 'السعر يجب أن يكون أكبر من صفر.',
            'unit_price.max' => 'السعر أكبر من المسموح (9999.99 ₪).',
            'unit_price.decimal' => 'يقبل السعر منزلتين عشريتين على الأكثر.',
            'note.max' => 'الوصف طويل، اختصره إلى 60 حرفاً.',
        ];
    }

    public function alreadyPlaced(): bool
    {
        return Device::whereRelation('transaction', 'form_token', (string) $this->input('form_token'))->exists();
    }

    /**
     * The customer picked, or the new one added now.
     */
    public function findOrAddCustomer(AddOneTimeCustomer $addOneTime): Customer
    {
        if ($this->validated('customer_id')) {
            return Customer::findOrFail($this->validated('customer_id'));
        }

        $name = $this->validated('new_customer_name');

        return $this->validated('one_time') ? $addOneTime->handle($name, null, today()) : Customer::create(['name' => $name]);
    }

    public function socket(): ?Socket
    {
        return $this->validated('socket_id') ? Socket::with('strip')->findOrFail($this->validated('socket_id')) : null;
    }

    /**
     * @return array{price_item_id: int, category: string, description: string, quantity: int, unit_price: string}
     */
    public function item(): array
    {
        $item = PriceItem::findOrFail($this->validated('price_item_id'));

        return [
            'price_item_id' => $item->id,
            'category' => $item->category,
            'description' => $item->name,
            'quantity' => 1,
            'unit_price' => number_format((float) $this->validated('unit_price'), 2, '.', ''),
        ];
    }
}
