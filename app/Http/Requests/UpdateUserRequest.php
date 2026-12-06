<?php

namespace App\Http\Requests;

use App\Concerns\PasswordValidationRules;
use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class UpdateUserRequest extends FormRequest
{
    use PasswordValidationRules;

    public function authorize(): bool
    {
        return true;
    }

    public function prepareForValidation(): void
    {
        $this->merge(
            collect($this->all())
                ->map(fn ($value, $key) => is_string($value) && $key !== 'current_password'
                    ? strip_tags(trim($value))
                    : $value
                )
                ->toArray()
        );
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $user = $this->route('user');

        if (! $user instanceof User) {
            abort(404);
        }

        return [

            'full_name' => [
                'required',
                'string',
                'max:255',
            ],

            'email' => [
                'required',
                'email',
                'lowercase',
                'max:255',
                Rule::unique('users', 'email')->ignore($user->id),
            ],

            'role' => [
                'nullable',
                'in:admin,supervisor,agent,collector',
            ],

            'supervisor_id' => [
                'nullable',
                'exists:users,id',
            ],

            'monthly_target' => [
                'required',
                'integer',
                'min:0',
            ],

            'password' => $this->nullablePasswordRules(),

            'current_password' => [
                'required',
                'current_password',
            ],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function ($validator) {

            if (
                $this->role === 'agent' &&
                empty($this->supervisor_id)
            ) {
                $validator->errors()->add(
                    'supervisor_id',
                    'Please assign a supervisor.'
                );
            }
        });
    }
}
