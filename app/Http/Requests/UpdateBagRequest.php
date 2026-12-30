<?php

namespace App\Http\Requests;

use App\Models\Bag;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateBagRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, \Illuminate\Contracts\Validation\ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'name' => ['sometimes', 'string', 'max:255'],
            'trip_type' => ['sometimes', Rule::in(['عمل', 'سياحة', 'عائلية', 'علاج', 'الجيم', 'أخرى'])],
            'duration' => ['sometimes', 'integer', 'min:1', 'max:365'],
            'destination' => ['sometimes', 'string', 'max:255'],
            'departure_date' => $this->departureDateRules(),
            'departure_time' => ['nullable', 'date_format:H:i'],
            'max_weight' => ['sometimes', 'numeric', 'min:0', 'max:999.99'],
            'status' => ['sometimes', Rule::in(['draft', 'in_progress', 'completed', 'cancelled'])],
            'preferences' => ['sometimes', 'array'],
            'preferences.style' => ['sometimes', 'string'],
            'preferences.priorities' => ['sometimes', 'array'],
        ];
    }

    /**
     * A new date must not be in the past, but a bag whose date has passed can still be edited.
     */
    private function departureDateRules(): array
    {
        $rules = ['sometimes', 'date'];
        $current = Bag::where('user_id', $this->user()?->id)
            ->find($this->route('bagId'))
            ?->departure_date
            ?->format('Y-m-d');

        if ($current === null || $this->input('departure_date') !== $current) {
            $rules[] = 'after_or_equal:today';
        }

        return $rules;
    }

    /**
     * Get custom messages for validator errors.
     *
     * @return array
     */
    public function messages(): array
    {
        return [
            'name.string' => 'اسم الحقيبة يجب أن يكون نص',
            'trip_type.in' => 'نوع الرحلة يجب أن يكون: عمل، سياحة، عائلية، علاج، الجيم، أو أخرى',
            'duration.min' => 'مدة الرحلة يجب أن تكون يوم واحد على الأقل',
            'departure_date.after_or_equal' => 'تاريخ المغادرة يجب أن يكون اليوم أو في المستقبل',
            'departure_time.date_format' => 'وقت المغادرة غير صحيح',
            'max_weight.min' => 'الحد الأقصى للوزن يجب أن يكون أكبر من صفر',
        ];
    }
}
