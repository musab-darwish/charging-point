<?php

namespace App\Http\Requests;

use App\Models\Expense;
use App\Support\Numbers;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ExpenseRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true; // The route already asks for manage-expenses.
    }

    /**
     * Accept numbers typed with Arabic digits, and tidy the note's spaces.
     */
    protected function prepareForValidation(): void
    {
        $this->merge([
            'amount' => Numbers::normalize($this->input('amount')),
            'note' => preg_replace('/\s+/u', ' ', trim((string) $this->input('note'))) ?: null,
        ]);
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'amount' => ['required', 'numeric', 'gt:0', 'max:99999.99', 'decimal:0,2'],
            'category' => ['required', Rule::in(array_keys(Expense::CATEGORIES))],
            'date' => ['required', 'date_format:Y-m-d', 'before_or_equal:today'],
            'note' => ['nullable', 'string', 'max:150'],
            'form_token' => ['required', 'uuid'],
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
            'amount.required' => 'اكتب مبلغ المصروف.',
            'amount.numeric' => 'اكتب المبلغ بالأرقام، مثل 3 أو 2.50.',
            'amount.gt' => 'المبلغ يجب أن يكون أكبر من صفر.',
            'amount.max' => 'المبلغ أكبر من المسموح (99999.99 ₪).',
            'amount.decimal' => 'يقبل المبلغ منزلتين عشريتين على الأكثر.',
            'category.*' => 'اختر نوع المصروف.',
            'date.required' => 'اختر تاريخ المصروف.',
            'date.date_format' => 'اختر تاريخ المصروف.',
            'date.before_or_equal' => 'لا يمكن تسجيل مصروف بتاريخ لم يأتِ بعد.',
            'note.max' => 'الملاحظة طويلة، اختصرها إلى 150 حرفاً.',
        ];
    }
}
