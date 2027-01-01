<?php

namespace App\Http\Requests\HR;

use Illuminate\Foundation\Http\FormRequest;

class StoreLeaveRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'leave_type_id' => ['required', 'exists:leave_types,id'],
            'start_date' => ['required', 'date', 'after_or_equal:today'],
            'end_date' => ['required', 'date', 'after_or_equal:start_date'],
            'reason' => ['nullable', 'string'],
            'handover_user_id' => ['nullable', 'exists:users,id'],
            'attachment' => ['nullable', \App\Support\ManyFiles::rule(['mimes:pdf,jpg,jpeg,png,doc,docx', 'max:10240'])],
            'remove_attachment' => ['nullable', 'boolean'],
        ];
    }

    public function attributes(): array
    {
        return ['leave_type_id' => 'leave type', 'attachment' => 'supporting document'];
    }
}
