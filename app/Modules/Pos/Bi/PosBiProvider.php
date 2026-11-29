<?php

namespace App\Modules\Pos\Bi;

use App\Modules\Core\Bi\BiContext;
use App\Modules\Core\Bi\BiProvider;
use App\Modules\Core\Bi\BiSection;
use App\Modules\Core\Bi\BiSeries;
use App\Modules\Core\Commerce\CommercialMath;
use App\Modules\Core\Commerce\PaymentMethod;
use App\Modules\Pos\Enums\PosPermission;
use App\Modules\Pos\Enums\PosSaleStatus;
use App\Modules\Pos\Enums\PosSessionStatus;
use App\Modules\Pos\Services\PosReports;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * PDV sobre o resumo do próprio módulo (`PosReports`): vendas concluídas pela data de conclusão, no fuso da empresa.
 */
class PosBiProvider implements BiProvider
{
    public function __construct(private PosReports $reports) {}

    public function module(): string
    {
        return 'pos';
    }

    public function title(): string
    {
        return 'PDV';
    }

    public function permission(): string
    {
        return PosPermission::ViewReports->value;
    }

    public function href(): string
    {
        return '/pos';
    }

    public function section(BiContext $context): BiSection
    {
        $section = new BiSection($this);
        $company = $context->company;

        if (! DB::table('pos_sales')->where('company_id', $company->id)->exists()) {
            return $section->withoutData();
        }

        $period = $context->period;
        $filters = fn (bool $previous): array => ['from' => $previous ? $period->previousFrom() : $period->from(), 'until' => $previous ? $period->previousUntil() : $period->until(), 'terminal' => null, 'operator' => null];
        [$current, $previous] = [$this->reports->summary($company, $filters(false)), $this->reports->summary($company, $filters(true))];
        $completed = fn (): Builder => DB::table('pos_sales')->where('pos_sales.company_id', $company->id)->where('pos_sales.status', PosSaleStatus::Completed->value);
        $range = $period->utcRange();

        $section
            ->metric('total', 'Vendido no caixa', $current['total'], $previous['total'], 'money', href: '/pos/sales', highlight: true)
            ->metric('count', 'Vendas no caixa', $current['sales_count'], $previous['sales_count'], href: '/pos/sales', highlight: true)
            ->metric('ticket', 'Ticket médio', $current['sales_count'] === 0 ? null : $current['average_ticket'], $previous['sales_count'] === 0 ? null : $previous['average_ticket'], 'money')
            ->metric('cancelled', 'Cancelamentos', $current['cancelled_count'], $previous['cancelled_count'], direction: 'down', href: '/pos/reports')
            ->metric('refunded', 'Devolvido', $current['refunded'], $previous['refunded'], 'money', 'down', '/pos/reports')
            ->metric('divergence', 'Divergência de caixa', $current['divergence'], format: 'money', direction: 'neutral', href: '/pos/sessions', hint: 'Soma das diferenças entre o contado e o esperado nos fechamentos do período.')
            ->metric('open_sessions', 'Caixas abertos agora', DB::table('pos_sessions')->where('company_id', $company->id)->where('status', PosSessionStatus::Open->value)->count(), href: '/pos/sessions', direction: 'neutral')
            ->series('total', 'Vendido no caixa', $period, BiSeries::sum($completed(), 'pos_sales.completed_at', 'pos_sales.total', $period, timestamp: true), BiSeries::sum($completed(), 'pos_sales.completed_at', 'pos_sales.total', $period, true, true))
            ->ranking('by_operator', 'Vendas por operador', $completed()->whereBetween('completed_at', $range)->groupBy('user_id', 'user_name')
                ->selectRaw('user_name, count(*) as sales, sum(total) as value')->orderByDesc('value')->orderBy('user_name')->limit(8)->get()
                ->map(fn (object $row): array => ['label' => (string) $row->user_name, 'detail' => "{$row->sales} venda(s)", 'value' => CommercialMath::money((string) $row->value), 'href' => null])->values()->all())
            ->ranking('methods', 'Formas de pagamento', DB::table('pos_payments')->join('pos_sales', 'pos_sales.id', '=', 'pos_payments.pos_sale_id')
                ->where('pos_sales.company_id', $company->id)->where('pos_sales.status', PosSaleStatus::Completed->value)->whereBetween('pos_sales.completed_at', $range)
                ->groupBy('pos_payments.method')->selectRaw('pos_payments.method, sum(pos_payments.amount) as value')->orderByDesc('value')->get()
                ->map(fn (object $row): array => ['label' => PaymentMethod::tryFrom((string) $row->method)?->label() ?? (string) $row->method, 'detail' => null, 'value' => CommercialMath::money((string) $row->value), 'href' => null])->values()->all(), 'money', 'bars')
            ->ranking('peak_hours', 'Horários de maior movimento', $this->peakHours($completed(), $range, $company->timezone), 'number', 'bars', hint: 'Quantidade de vendas por hora do dia, no fuso da empresa.');

        return $section;
    }

    /**
     * @param  array{string, string}  $range
     * @return list<array{label: string, detail: string|null, value: int, href: null}>
     */
    private function peakHours(Builder $completed, array $range, string $timezone): array
    {
        $hours = [];

        foreach ($completed->whereBetween('completed_at', $range)->selectRaw('substr(completed_at, 1, 13) as hour, count(*) as sales')->groupByRaw('substr(completed_at, 1, 13)')->get() as $row) {
            $local = (int) CarbonImmutable::createFromFormat('Y-m-d H', (string) $row->hour, 'UTC')->setTimezone($timezone)->format('G');
            $hours[$local] = ($hours[$local] ?? 0) + (int) $row->sales;
        }

        arsort($hours);

        return array_map(fn (int $hour, int $sales): array => ['label' => sprintf('%02dh às %02dh', $hour, ($hour + 1) % 24), 'detail' => null, 'value' => $sales, 'href' => null], array_keys(array_slice($hours, 0, 6, true)), array_slice($hours, 0, 6, true));
    }
}
