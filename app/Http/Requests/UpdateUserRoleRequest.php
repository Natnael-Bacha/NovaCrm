<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateUserRoleRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'role' => [
                'required',
                'in:admin,supervisor,agent,collector',
            ],
            'supervisor_id' => [
                Rule::requiredIf(fn () => $this->input('role') === 'agent'),
                'nullable',
                Rule::notIn([$this->route('user')->id]),
                Rule::exists('users', 'id')->where('role', 'supervisor'),
            ],
            'current_password' => [
                'required',
                'current_password',
            ],
        ];
    }
}
