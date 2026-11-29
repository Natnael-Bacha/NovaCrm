<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class StoreRoleChangeRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'user_id' => [
                'required',
                'integer',
                'exists:users,id',
            ],
            'role' => [
                'required',
                'in:supervisor,agent,collector',
            ],
            'current_password' => [
                'required',
                'current_password',
            ],
        ];
    }
}
