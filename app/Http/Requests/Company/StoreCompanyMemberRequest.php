<?php

namespace App\Http\Requests\Company;

use App\Modules\Tenancy\Enums\CompanyRole;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

/**
 * A senha só é exigida para quem ainda não tem conta; a regra de papel por responsável fica no serviço de cadastro.
 */
class StoreCompanyMemberRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'name' => trim((string) $this->input('name')),
            'email' => mb_strtolower(trim((string) $this->input('email'))),
        ]);
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'email', 'max:255'],
            'role' => ['required', Rule::in([CompanyRole::Administrator->value, CompanyRole::Operator->value])],
            'password' => ['nullable', 'string', Password::default(), 'max:255', 'confirmed'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'name.required' => 'Informe o nome.',
            'email.required' => 'Informe o e-mail.',
            'email.email' => 'Informe um e-mail válido.',
            'role.required' => 'Escolha o papel.',
            'role.in' => 'Escolha administrador ou operador.',
            'password.confirmed' => 'A confirmação da senha não confere.',
        ];
    }
}
