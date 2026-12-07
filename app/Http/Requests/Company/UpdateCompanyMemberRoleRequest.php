<?php

namespace App\Http\Requests\Company;

use App\Modules\Tenancy\Enums\CompanyRole;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateCompanyMemberRoleRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'role' => ['required', Rule::in([CompanyRole::Administrator->value, CompanyRole::Operator->value])],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'role.required' => 'Escolha o perfil de acesso.',
            'role.in' => 'Escolha um perfil de acesso válido.',
        ];
    }
}
