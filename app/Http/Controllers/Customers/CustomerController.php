<?php

namespace App\Http\Controllers\Customers;

use App\Http\Controllers\Controller;
use App\Http\Requests\Customers\ImportCustomersRequest;
use App\Http\Requests\Customers\StoreCustomerRequest;
use App\Http\Requests\Customers\UpdateCustomerRequest;
use App\Modules\Core\Services\AuditService;
use App\Modules\Core\Support\CsvCell;
use App\Modules\Customers\Enums\CustomerPermission;
use App\Modules\Customers\Models\CustomerImport;
use App\Modules\Customers\Models\CustomerProfile;
use App\Modules\Parties\Enums\AddressType;
use App\Modules\Parties\Models\Party;
use App\Modules\Parties\Models\PartyAddress;
use App\Modules\Parties\Models\PartyContact;
use App\Modules\Parties\Models\PartyRole;
use App\Modules\Parties\Services\PartyService;
use App\Modules\Parties\Support\BrazilianDocument;
use App\Modules\Tenancy\Services\TenantContext;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Clientes da empresa ativa sobre o domínio compartilhado de pessoas (`Party`). Documento e data de nascimento só
 * aparecem com `customers.view_sensitive`; limite de crédito só com `customers.manage_credit` (no servidor, inclusive
 * na gravação e na exportação).
 */
class CustomerController extends Controller
{
    public function __construct(private PartyService $parties, private TenantContext $tenants, private AuditService $audit) {}

    public function index(Request $request): Response
    {
        $company = $request->attributes->get('company');
        $sensitive = $this->can($request, CustomerPermission::ViewSensitive);
        $search = $request->string('search')->trim()->value();
        $document = BrazilianDocument::normalize($search);

        $customers = Party::query()->customersOf($company)
            ->select(['parties.id', 'parties.name', 'parties.trade_name', 'parties.type', 'parties.document', 'parties.email', 'parties.phone', 'parties.mobile', 'parties.is_active'])
            ->when($search !== '', function (Builder $query) use ($search, $sensitive, $document): void {
                $query->where(function (Builder $query) use ($search, $sensitive, $document): void {
                    $query->where('parties.name', 'like', "%{$search}%")
                        ->orWhere('parties.trade_name', 'like', "%{$search}%")
                        ->orWhere('parties.email', 'like', "%{$search}%")
                        ->orWhereHas('customerProfile', fn (Builder $profile) => $profile->where('internal_code', $search));

                    // A busca por documento revelaria o dado a quem não pode vê-lo.
                    if ($sensitive && $document !== null && strlen($document) >= 3) {
                        $query->orWhere('parties.document', 'like', "%{$document}%");
                    }
                });
            })
            ->when(in_array($request->input('type'), ['individual', 'company'], true), fn (Builder $query) => $query->where('parties.type', $request->input('type')))
            ->when(in_array($request->input('active'), ['0', '1'], true), fn (Builder $query) => $query->where('parties.is_active', $request->boolean('active')))
            ->orderBy('parties.name')->paginate(15)->withQueryString()
            ->through(fn (Party $party): array => [
                'id' => $party->id,
                'name' => $party->name,
                'trade_name' => $party->trade_name,
                'type' => $party->type,
                'document' => $sensitive ? BrazilianDocument::format($party->document) : null,
                'email' => $party->email,
                'phone' => $party->mobile ?: $party->phone,
                'is_active' => (bool) $party->is_active,
            ]);

        return Inertia::render('customers/index', [
            'customers' => $customers,
            'filters' => $request->only(['search', 'type', 'active']),
            'counts' => [
                'total' => Party::query()->customersOf($company)->count(),
                'active' => Party::query()->customersOf($company)->where('parties.is_active', true)->count(),
            ],
            'can' => $this->abilities($request),
        ]);
    }

    public function create(Request $request): Response
    {
        return Inertia::render('customers/create', [
            'addressTypes' => AddressType::options(),
            'can' => $this->abilities($request),
        ]);
    }

    /**
     * Possíveis duplicados enquanto o cadastro é digitado: aviso que não bloqueia a gravação. A comparação por
     * documento só acontece para quem pode ver documentos; caso contrário, revelaria a quem pertence um CPF/CNPJ.
     */
    public function duplicates(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'document' => ['nullable', 'string', 'max:20'],
            'email' => ['nullable', 'string', 'max:255'],
            'phones' => ['nullable', 'array', 'max:3'],
            'phones.*' => ['nullable', 'string', 'max:30'],
            'exclude' => ['nullable', 'integer'],
        ]);
        $company = $request->attributes->get('company');
        $document = $this->can($request, CustomerPermission::ViewSensitive) ? BrazilianDocument::normalize($validated['document'] ?? null) : null;
        $email = Str::lower(trim((string) ($validated['email'] ?? '')));
        $phones = $request->collect('phones')->map(fn (mixed $phone): string => (string) preg_replace('/\D/', '', is_string($phone) ? $phone : ''))
            ->filter(fn (string $digits): bool => strlen($digits) >= 8)->unique()->values();

        if ($document === null && ! filter_var($email, FILTER_VALIDATE_EMAIL) && $phones->isEmpty()) {
            return response()->json(['matches' => []]);
        }

        // Telefones são gravados como digitados; a busca usa os 8 últimos dígitos e a comparação final é feita aqui.
        $candidates = Party::query()->customersOf($company)
            ->when($validated['exclude'] ?? null, fn (Builder $query, int $exclude) => $query->whereKeyNot($exclude))
            ->where(function (Builder $query) use ($document, $email, $phones): void {
                if ($document !== null && strlen($document) >= 11) {
                    $query->orWhere('parties.document', $document);
                }

                if (filter_var($email, FILTER_VALIDATE_EMAIL)) {
                    $query->orWhere('parties.email', $email);
                }

                foreach ($phones as $digits) {
                    $suffix = substr($digits, -4);

                    foreach (['phone', 'mobile', 'whatsapp'] as $column) {
                        $query->orWhere("parties.{$column}", 'like', "%{$suffix}");
                    }
                }
            })
            ->limit(50)->get(['parties.id', 'parties.name', 'parties.document', 'parties.email', 'parties.phone', 'parties.mobile', 'parties.whatsapp']);

        $matches = $candidates->filter(function (Party $party) use ($document, $email, $phones): bool {
            $partyPhones = collect([$party->phone, $party->mobile, $party->whatsapp])
                ->map(fn (?string $phone): string => substr((string) preg_replace('/\D/', '', (string) $phone), -8))
                ->filter(fn (string $digits): bool => strlen($digits) === 8);

            return ($document !== null && $party->document === $document)
                || ($email !== '' && Str::lower((string) $party->email) === $email)
                || $phones->contains(fn (string $digits): bool => $partyPhones->contains(substr($digits, -8)));
        })->take(5)->map(fn (Party $party): array => ['id' => $party->id, 'name' => $party->name])->values();

        return response()->json(['matches' => $matches]);
    }

    public function store(StoreCustomerRequest $request): RedirectResponse
    {
        $customer = $this->saveCustomer($request, $this->existingPartyFor($request) ?? new Party);
        $this->audit->record('customer.created', $request->attributes->get('company'), $request->user(), $customer);
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Cliente cadastrado com sucesso.']);

        return to_route('customers.show', $customer);
    }

    public function show(Request $request, Party $customer): Response
    {
        $customer = $this->customerForCompany($request, $customer)->load(['addresses', 'contacts', 'customerProfile']);
        $sensitive = $this->can($request, CustomerPermission::ViewSensitive);
        $credit = $this->can($request, CustomerPermission::ManageCredit);
        $profile = $customer->customerProfile;

        return Inertia::render('customers/show', [
            'customer' => [
                'id' => $customer->id,
                'type' => $customer->type,
                'name' => $customer->name,
                'trade_name' => $customer->trade_name,
                'document' => $sensitive ? BrazilianDocument::format($customer->document) : null,
                'has_document' => $customer->document !== null,
                'birth_date' => $sensitive ? $customer->birth_date?->format('Y-m-d') : null,
                'email' => $customer->email,
                'phone' => $customer->phone,
                'mobile' => $customer->mobile,
                'whatsapp' => $customer->whatsapp,
                'state_registration' => $customer->state_registration,
                'icms_taxpayer_indicator' => $customer->icms_taxpayer_indicator?->value,
                'final_consumer' => $customer->final_consumer,
                'municipal_registration' => $customer->municipal_registration,
                'notes' => $customer->notes,
                'is_active' => (bool) $customer->is_active,
                'created_at' => $customer->created_at?->toIso8601String(),
                'profile' => [
                    'internal_code' => $profile?->internal_code,
                    'credit_limit' => $credit ? $profile?->credit_limit : null,
                    'payment_terms' => $profile?->payment_terms,
                    'classification' => $profile?->classification,
                    'commercial_notes' => $profile?->commercial_notes,
                ],
                'addresses' => $customer->addresses->map(fn (PartyAddress $address): array => [
                    'id' => $address->id,
                    'type' => $address->type->value,
                    'postal_code' => $address->postal_code,
                    'street' => $address->street,
                    'number' => $address->number,
                    'complement' => $address->complement,
                    'district' => $address->district,
                    'city' => $address->city,
                    'state' => $address->state,
                ])->values(),
                'contacts' => $customer->contacts->map(fn (PartyContact $contact): array => [
                    'id' => $contact->id,
                    'name' => $contact->name,
                    'position' => $contact->position,
                    'email' => $contact->email,
                    'phone' => $contact->phone,
                    'whatsapp' => $contact->whatsapp,
                    'is_primary' => (bool) $contact->is_primary,
                ])->values(),
            ],
            'addressTypes' => AddressType::options(),
            'can' => $this->abilities($request),
        ]);
    }

    public function update(UpdateCustomerRequest $request, Party $customer): RedirectResponse
    {
        $customer = $this->customerForCompany($request, $customer);
        $this->saveCustomer($request, $customer);
        $this->audit->record('customer.updated', $request->attributes->get('company'), $request->user(), $customer);
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Cliente atualizado com sucesso.']);

        return to_route('customers.show', $customer);
    }

    public function deactivate(Request $request, Party $customer): RedirectResponse
    {
        $this->customerForCompany($request, $customer)->update(['is_active' => false]);
        $this->audit->record('customer.deactivated', $request->attributes->get('company'), $request->user(), $customer);
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Cliente inativado. O histórico foi preservado.']);

        return back();
    }

    public function reactivate(Request $request, Party $customer): RedirectResponse
    {
        $this->customerForCompany($request, $customer)->update(['is_active' => true]);
        $this->audit->record('customer.reactivated', $request->attributes->get('company'), $request->user(), $customer);
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Cliente reativado.']);

        return back();
    }

    public function export(Request $request): StreamedResponse
    {
        $company = $request->attributes->get('company');
        $sensitive = $this->can($request, CustomerPermission::ViewSensitive);
        $this->audit->record('customer.exported', $company, $request->user(), null, ['with_documents' => $sensitive]);

        return response()->streamDownload(function () use ($company, $sensitive): void {
            $output = fopen('php://output', 'w');

            if ($output === false) {
                return;
            }

            fputcsv($output, ['tipo', 'nome', 'nome_fantasia', 'documento', 'email', 'telefone', 'celular']);
            Party::query()->customersOf($company)->orderBy('name')->each(function (Party $customer) use ($output, $sensitive): void {
                fputcsv($output, CsvCell::escapeRow([$customer->type, $customer->name, $customer->trade_name, $sensitive ? $customer->document : null, $customer->email, $customer->phone, $customer->mobile]));
            });
            fclose($output);
        }, 'clientes-'.now()->format('Y-m-d').'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    public function import(ImportCustomersRequest $request): RedirectResponse
    {
        $company = $request->attributes->get('company');
        $file = $request->file('file');
        $rows = array_map('str_getcsv', file($file->getRealPath(), FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: []);
        $headers = array_map(
            fn (?string $header): string => Str::snake(Str::ascii(trim(str_replace("\xEF\xBB\xBF", '', (string) $header)))),
            array_shift($rows) ?? [],
        );
        $created = 0;
        $skipped = 0;

        DB::transaction(function () use ($rows, $headers, $company, $request, $file, &$created, &$skipped): void {
            foreach ($rows as $row) {
                if ($headers === []) {
                    break;
                }

                $data = array_map(CsvCell::unescape(...), array_combine($headers, array_pad(array_slice($row, 0, count($headers)), count($headers), null)));
                $document = BrazilianDocument::normalize($data['documento'] ?? $data['document'] ?? null);
                $name = trim((string) ($data['nome'] ?? $data['name'] ?? ''));
                $type = $data['tipo'] ?? $data['type'] ?? 'individual';

                if (! in_array($type, ['individual', 'company'], true)) {
                    $type = 'individual';
                }

                if ($name === '' || ($document !== null && ! $this->isValidDocument($type, $document)) || ($document !== null && Party::query()->where('company_id', $company->id)->where('document', $document)->exists())) {
                    $skipped++;

                    continue;
                }

                $party = $this->parties->save($company, new Party, PartyRole::CUSTOMER, ['type' => $type, 'name' => $name, 'trade_name' => $data['nome_fantasia'] ?? $data['trade_name'] ?? null, 'document' => $document, 'email' => $data['email'] ?? null, 'phone' => $data['telefone'] ?? $data['phone'] ?? null, 'mobile' => $data['celular'] ?? $data['mobile'] ?? null]);
                CustomerProfile::create(['company_id' => $company->id, 'party_id' => $party->id, 'registered_by' => $request->user()->id]);
                $created++;
            }
            CustomerImport::create(['company_id' => $company->id, 'user_id' => $request->user()->id, 'file_name' => $file->getClientOriginalName(), 'status' => CustomerImport::COMPLETED, 'report' => compact('created', 'skipped'), 'completed_at' => now()]);
        });
        Inertia::flash('toast', ['type' => $skipped > 0 ? 'warning' : 'success', 'message' => "Importação concluída: {$created} cliente(s) criado(s), {$skipped} linha(s) ignorada(s)."]);

        return to_route('customers.index');
    }

    private function customerForCompany(Request $request, Party $customer): Party
    {
        abort_unless(Party::query()->customersOf($request->attributes->get('company'))->whereKey($customer)->exists(), 404);

        return $customer;
    }

    /** Pessoa já cadastrada na empresa com o mesmo documento (por exemplo, um fornecedor) passa a ser também cliente. */
    private function existingPartyFor(StoreCustomerRequest $request): ?Party
    {
        return filled($request->validated('document')) ? $this->parties->findByDocument($request->attributes->get('company'), $request->validated('document')) : null;
    }

    private function saveCustomer(StoreCustomerRequest $request, Party $customer): Party
    {
        $company = $request->attributes->get('company');
        $validated = $request->validated();
        $isNew = ! $customer->exists || ! $customer->customerProfile()->exists();
        $partyFields = ['type', 'name', 'trade_name', 'document', 'email', 'phone', 'mobile', 'whatsapp', 'state_registration', 'icms_taxpayer_indicator', 'final_consumer', 'municipal_registration', 'birth_date', 'notes'];
        $profileFields = ['internal_code', 'credit_limit', 'payment_terms', 'classification', 'commercial_notes'];

        // Dados que o usuário não pode ver também não podem ser alterados por ele (no cadastro, pode informá-los).
        if ($customer->exists && ! $this->can($request, CustomerPermission::ViewSensitive)) {
            $partyFields = array_values(array_diff($partyFields, ['document', 'birth_date']));
        }

        if (! $this->can($request, CustomerPermission::ManageCredit)) {
            $profileFields = array_values(array_diff($profileFields, ['credit_limit']));
        }

        $partyAttributes = collect($validated)->only($partyFields)->all();
        $profileAttributes = collect($validated)->only($profileFields)->all();

        // A pessoa é gravada pelo domínio compartilhado (PartyService); Clientes grava apenas o próprio perfil.
        // Endereços e contatos mantêm o identificador: o que não foi enviado é removido, o resto é atualizado.
        return DB::transaction(function () use ($company, $request, $customer, $validated, $partyAttributes, $profileAttributes, $isNew): Party {
            $data = $partyAttributes;

            foreach (['addresses', 'contacts'] as $relation) {
                if (array_key_exists($relation, $validated)) {
                    $data[$relation] = array_values($validated[$relation] ?? []);
                }
            }

            $customer = $this->parties->save($company, $customer, PartyRole::CUSTOMER, $data);
            $customer->customerProfile()->updateOrCreate([], [...$profileAttributes, 'company_id' => $company->id, 'registered_by' => $isNew ? $request->user()->id : $customer->customerProfile?->registered_by]);

            return $customer;
        });
    }

    private function can(Request $request, CustomerPermission $permission): bool
    {
        return $this->tenants->allows($request, $permission->value);
    }

    /** @return array<string, bool> */
    private function abilities(Request $request): array
    {
        return collect(CustomerPermission::cases())->mapWithKeys(fn (CustomerPermission $permission): array => [Str::after($permission->value, 'customers.') => $this->can($request, $permission)])->all();
    }

    private function isValidDocument(string $type, string $document): bool
    {
        return $type === 'company'
            ? BrazilianDocument::isCnpj($document)
            : BrazilianDocument::isCpf($document);
    }
}
