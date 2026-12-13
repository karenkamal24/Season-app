<?php

namespace App\Http\Requests;

use App\Helpers\LangHelper;
use Illuminate\Foundation\Http\FormRequest;

class UpdateGroupStatusRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'is_active' => 'required_without:activates_at|nullable|boolean',
            'activates_at' => 'nullable|date|after:now',
        ];
    }

    public function messages(): array
    {
        return [
            'is_active.required_without' => LangHelper::msg('group_is_active_required'),
            'is_active.boolean' => LangHelper::msg('group_is_active_boolean'),
            'activates_at.date' => LangHelper::msg('group_activates_at_date'),
            'activates_at.after' => LangHelper::msg('group_activates_at_after'),
        ];
    }
}
