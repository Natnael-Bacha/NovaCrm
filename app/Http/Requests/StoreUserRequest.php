<?php

namespace App\Http\Requests;

use App\Concerns\PasswordValidationRules;
use App\Rules\Recaptcha;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;

class StoreUserRequest extends FormRequest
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
                ->map(fn ($value) => is_string($value) ? strip_tags(trim($value)) : $value)
                ->toArray()
        );
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $rules = [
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
                'unique:users,email',
            ],

            'password' => $this->passwordRules(),

            'role' => [
                'required',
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
        ];

        if (
            filled(config('services.recaptcha.site_key')) &&
            filled(config('services.recaptcha.secret_key'))
        ) {
            $rules['g-recaptcha-response'] = [
                'required',
                new Recaptcha,
            ];
        }

        return $rules;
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
