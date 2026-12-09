<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class UpdateBagItemRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'name' => ['sometimes', 'string', 'max:255'],
            'weight' => ['sometimes', 'numeric', 'min:0', 'max:999.99'],
            'item_category_id' => ['sometimes', 'integer', 'exists:item_categories,id'],
            'essential' => ['sometimes', 'boolean'],
            'packed' => ['sometimes', 'boolean'],
            'notes' => ['sometimes', 'nullable', 'string', 'max:1000'],
            'quantity' => ['sometimes', 'integer', 'min:1', 'max:999'],
        ];
    }

    public function messages(): array
    {
        return [
            'weight.min' => 'الوزن يجب أن يكون أكبر من صفر',
            'item_category_id.exists' => 'الفئة المحددة غير موجودة',
            'quantity.min' => 'الكمية يجب أن تكون 1 على الأقل',
        ];
    }
}
