<?php

namespace App\Http\Requests\Customers;

use App\Modules\Parties\Enums\AddressType;
use App\Modules\Parties\Enums\IcmsTaxpayerIndicator;
use App\Modules\Parties\Models\Party;
use App\Modules\Parties\Rules\ValidBrazilianDocument;
use App\Modules\Parties\Support\BrazilianDocument;
use App\Modules\Parties\Support\StateRegistration;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Unique;
use Illuminate\Validation\Validator;

class StoreCustomerRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'name.required' => 'Informe o nome do cliente.',
            'addresses.*.type.enum' => 'Tipo de endereço inválido.',
            'addresses.*.state.size' => 'Use a sigla da UF com 2 letras.',
            'contacts.*.name.required_with' => 'Informe o nome do contato.',
            'icms_taxpayer_indicator.enum' => 'Escolha um indicador de contribuinte do ICMS válido.',
            'final_consumer.boolean' => 'Informe se o cliente é consumidor final.',
            'internal_code.unique' => 'Este código já pertence a outro cliente.',
        ];
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'type' => ['required', 'in:individual,company'],
            'name' => ['required', 'string', 'max:255'],
            'trade_name' => ['nullable', 'string', 'max:255'],
            'document' => ['nullable', 'string', 'max:20', new ValidBrazilianDocument($this->input('type'))],
            'email' => ['nullable', 'email', 'max:255'],
            'phone' => ['nullable', 'string', 'max:30'],
            'mobile' => ['nullable', 'string', 'max:30'],
            'whatsapp' => ['nullable', 'string', 'max:30'],
            'state_registration' => ['nullable', 'string', 'max:30', $this->stateRegistrationRule()],
            'icms_taxpayer_indicator' => ['nullable', Rule::enum(IcmsTaxpayerIndicator::class)],
            'final_consumer' => ['nullable', 'boolean'],
            'municipal_registration' => ['nullable', 'string', 'max:30'],
            'birth_date' => ['nullable', 'date'],
            'notes' => ['nullable', 'string'],
            'internal_code' => ['nullable', 'string', 'max:60', $this->uniqueInternalCode()],
            'credit_limit' => ['nullable', 'numeric', 'min:0'],
            'payment_terms' => ['nullable', 'string', 'max:100'],
            'classification' => ['nullable', 'string', 'max:50'],
            'commercial_notes' => ['nullable', 'string'],
            'addresses' => ['sometimes', 'array'],
            'addresses.*.id' => ['nullable', 'integer'],
            'addresses.*.type' => ['required_with:addresses', Rule::enum(AddressType::class)],
            'addresses.*.postal_code' => ['nullable', 'string', 'max:10'],
            'addresses.*.street' => ['nullable', 'string', 'max:255'],
            'addresses.*.number' => ['nullable', 'string', 'max:30'],
            'addresses.*.complement' => ['nullable', 'string', 'max:255'],
            'addresses.*.district' => ['nullable', 'string', 'max:255'],
            'addresses.*.city' => ['nullable', 'string', 'max:255'],
            'addresses.*.state' => ['nullable', 'string', 'size:2'],
            'contacts' => ['sometimes', 'array'],
            'contacts.*.id' => ['nullable', 'integer'],
            'contacts.*.name' => ['required_with:contacts', 'string', 'max:255'],
            'contacts.*.position' => ['nullable', 'string', 'max:255'],
            'contacts.*.email' => ['nullable', 'email', 'max:255'],
            'contacts.*.phone' => ['nullable', 'string', 'max:30'],
            'contacts.*.whatsapp' => ['nullable', 'string', 'max:30'],
            'contacts.*.is_primary' => ['nullable', 'boolean'],
        ];
    }

    /** A inscrição precisa combinar com o indicador. O número é conferido por UF na NF-e, onde a UF do destinatário é conhecida. */
    private function stateRegistrationRule(): ValidationRule
    {
        $indicator = IcmsTaxpayerIndicator::tryFrom((int) $this->input('icms_taxpayer_indicator'));

        return new class($indicator) implements ValidationRule
        {
            /** Também confere a inscrição em branco. */
            public bool $implicit = true;

            public function __construct(private ?IcmsTaxpayerIndicator $indicator) {}

            public function validate(string $attribute, mixed $value, Closure $fail): void
            {
                $digits = StateRegistration::digits(is_string($value) ? $value : null);

                if ($this->indicator === IcmsTaxpayerIndicator::Taxpayer && $digits === null) {
                    $fail('Informe a inscrição estadual do contribuinte do ICMS.');
                }

                if ($this->indicator === IcmsTaxpayerIndicator::Exempt && $digits !== null) {
                    $fail('Contribuinte isento não tem inscrição estadual. Apague o número ou revise o indicador.');
                }
            }
        };
    }

    /** O código do cliente é único por empresa; na edição, o próprio cliente não conta. */
    protected function uniqueInternalCode(): Unique
    {
        $company = $this->attributes->get('company');
        $customer = $this->route('customer');

        return Rule::unique('customer_profiles', 'internal_code')
            ->where('company_id', $company?->id)
            ->ignore($customer instanceof Party ? $customer->id : null, 'party_id');
    }

    /** @return list<callable(Validator): void> */
    public function after(): array
    {
        return [function (Validator $validator): void {
            if ($validator->errors()->has('document') || ! filled($this->input('document'))) {
                return;
            }

            $company = $this->attributes->get('company');
            $document = BrazilianDocument::normalize($this->input('document'));

            // Uma pessoa já cadastrada (por exemplo, como fornecedor) é reaproveitada; só um segundo cliente é recusado.
            if ($company !== null && Party::query()->customersOf($company)->where('parties.document', $document)->exists()) {
                $validator->errors()->add('document', 'Já existe um cliente com este documento nesta empresa.');
            }
        }];
    }
}
