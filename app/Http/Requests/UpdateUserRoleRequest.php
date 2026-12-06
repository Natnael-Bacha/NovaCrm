<?php

namespace App\Http\Requests;

use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateUserRoleRequest extends FormRequest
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
            'role' => [
                'required',
                'in:admin,supervisor,agent,collector',
            ],
            'supervisor_id' => [
                Rule::requiredIf(fn () => $this->input('role') === 'agent'),
                'nullable',
                Rule::notIn([$user->id]),
                Rule::exists('users', 'id')->where('role', 'supervisor'),
            ],
            'current_password' => [
                'required',
                'current_password',
            ],
        ];
    }
}
