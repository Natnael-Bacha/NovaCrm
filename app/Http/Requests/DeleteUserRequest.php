<?php

namespace App\Http\Requests;

use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class DeleteUserRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $user = $this->route('user');

        if (! $user instanceof User) {
            abort(404);
        }

        return [
            'current_password' => [
                'required',
                'current_password',
            ],
            'new_agent' => [
                Rule::requiredIf(fn () => $user->leads()->exists()),
                'nullable',
                'exists:users,id',
            ],
        ];
    }
}
