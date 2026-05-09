<?php

use App\Models\Trade;
use App\Services\Trading\CostCalculator;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\Computed;
use Livewire\Component;

new class extends Component
{
    public string $period = '30d';

    public function setPeriod(string $period): void
    {
        if (! \in_array($period, ['7d', '30d', '90d', 'all'], true)) {
            return;
        }
        $this->period = $period;
        unset($this->stats, $this->breakdownByVerdict, $this->breakdownByProbability, $this->byInstrument, $this->totalCost);
    }

    private function startDate(): ?\Carbon\Carbon
    {
        return match ($this->period) {
            '7d' => now()->subDays(7),
            '30d' => now()->subDays(30),
            '90d' => now()->subDays(90),
            default => null,
        };
    }

    private function baseQuery()
    {
        $q = Trade::query()->where('status', 'completed');
        if ($start = $this->startDate()) {
            $q->where('created_at', '>=', $start);
        }

        return $q;
    }

    #[Computed]
    public function stats(): array
    {
        $total = (clone $this->baseQuery())->count();
        $executed = (clone $this->baseQuery())->where('execution_status', 'executed')->count();
        $skipped = (clone $this->baseQuery())->where('execution_status', 'cancelled')->count();
        $wins = (clone $this->baseQuery())->where('result', 'win')->count();
        $losses = (clone $this->baseQuery())->where('result', 'loss')->count();
        $be = (clone $this->baseQuery())->where('result', 'breakeven')->count();
        $resolved = $wins + $losses + $be;

        return [
            'total' => $total,
            'executed' => $executed,
            'skipped' => $skipped,
            'pending_results' => $executed - $resolved,
            'wins' => $wins,
            'losses' => $losses,
            'be' => $be,
            'win_rate' => $resolved > 0 ? round(($wins / $resolved) * 100, 1) : null,
        ];
    }

    #[Computed]
    public function breakdownByVerdict(): array
    {
        $rows = (clone $this->baseQuery())
            ->select('verdict', DB::raw('count(*) as total'),
                DB::raw("sum(case when result='win' then 1 else 0 end) as wins"),
                DB::raw("sum(case when result='loss' then 1 else 0 end) as losses"),
                DB::raw('sum(case when result is not null then 1 else 0 end) as resolved'))
            ->groupBy('verdict')
            ->get();

        $out = [];
        foreach (['go', 'caution', 'no_go'] as $v) {
            $row = $rows->firstWhere('verdict', $v);
            $resolved = (int) ($row->resolved ?? 0);
            $wins = (int) ($row->wins ?? 0);
            $out[$v] = [
                'total' => (int) ($row->total ?? 0),
                'wins' => $wins,
                'losses' => (int) ($row->losses ?? 0),
                'resolved' => $resolved,
                'win_rate' => $resolved > 0 ? round(($wins / $resolved) * 100, 1) : null,
            ];
        }

        return $out;
    }

    #[Computed]
    public function breakdownByProbability(): array
    {
        $rows = (clone $this->baseQuery())
            ->select('probability_label', DB::raw('count(*) as total'),
                DB::raw("sum(case when result='win' then 1 else 0 end) as wins"),
                DB::raw('sum(case when result is not null then 1 else 0 end) as resolved'))
            ->groupBy('probability_label')
            ->get();

        $out = [];
        foreach (['excellent', 'good', 'mediocre', 'bad', 'avoid'] as $p) {
            $row = $rows->firstWhere('probability_label', $p);
            $resolved = (int) ($row->resolved ?? 0);
            $wins = (int) ($row->wins ?? 0);
            $out[$p] = [
                'total' => (int) ($row->total ?? 0),
                'wins' => $wins,
                'resolved' => $resolved,
                'win_rate' => $resolved > 0 ? round(($wins / $resolved) * 100, 1) : null,
            ];
        }

        return $out;
    }

    #[Computed]
    public function byInstrument(): array
    {
        return (clone $this->baseQuery())
            ->select('instrument', DB::raw('count(*) as total'),
                DB::raw("sum(case when result='win' then 1 else 0 end) as wins"),
                DB::raw('sum(case when result is not null then 1 else 0 end) as resolved'))
            ->groupBy('instrument')
            ->orderByDesc('total')
            ->get()
            ->map(fn ($r) => [
                'instrument' => $r->instrument,
                'total' => (int) $r->total,
                'wins' => (int) $r->wins,
                'resolved' => (int) $r->resolved,
                'win_rate' => $r->resolved > 0 ? round(($r->wins / $r->resolved) * 100, 1) : null,
            ])
            ->all();
    }

    #[Computed]
    public function totalCost(): array
    {
        $calc = app(CostCalculator::class);
        $trades = (clone $this->baseQuery())->with(['agentResponses', 'followups'])->get();

        $sum = 0.0;
        $tradeCount = 0;
        foreach ($trades as $t) {
            $sum += $calc->costForTrade($t)['total'];
            $tradeCount++;
        }

        return [
            'total' => round($sum, 4),
            'avg_per_trade' => $tradeCount > 0 ? round($sum / $tradeCount, 4) : 0,
        ];
    }

    public function getProbabilityColorsProperty(): array
    {
        return [
            'excellent' => 'emerald', 'good' => 'emerald',
            'mediocre' => 'amber',
            'bad' => 'red', 'avoid' => 'red',
        ];
    }

    public function getVerdictColorsProperty(): array
    {
        return [
            'go' => 'emerald', 'caution' => 'amber', 'no_go' => 'red',
        ];
    }
};
?>

<div class="mx-auto max-w-7xl px-4 py-8 sm:px-6">
    @php($s = $this->stats)
    @php($pColors = $this->probabilityColors)
    @php($vColors = $this->verdictColors)

    {{-- Editorial header --}}
    <div class="mb-8 flex flex-wrap items-end justify-between gap-4 hairline-b pb-6 animate-fade-in">
        <div>
            <div class="text-eyebrow-accent mb-3">{{ now()->format('Y · m · d') }} — REPORT</div>
            <h1 class="font-display text-5xl sm:text-6xl font-light leading-[0.95] tracking-tight text-[var(--color-paper)]">
                Performance<br/>
                <span class="italic text-[var(--color-paper-2)]">& calibrage.</span>
            </h1>
        </div>
        {{-- Period selector --}}
        <div class="hairline flex font-mono">
            @foreach (['7d' => '7J', '30d' => '30J', '90d' => '90J', 'all' => 'TOUT'] as $key => $label)
                <button wire:click="setPeriod('{{ $key }}')"
                    @class([
                        'px-4 py-2 text-[11px] font-semibold uppercase tracking-[0.14em] transition-colors',
                        'bg-[var(--color-accent)] text-[var(--color-ink-0)]' => $period === $key,
                        'text-[var(--color-paper-3)] hover:text-[var(--color-paper)]' => $period !== $key,
                    ])>{{ $label }}</button>
            @endforeach
        </div>
    </div>

    {{-- KEY STATS — editorial big numbers --}}
    <div class="mb-10 grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-5 gap-px bg-[var(--color-line)] hairline">
        <div class="bg-[var(--color-ink-0)] p-5">
            <div class="text-eyebrow">Trades analysés</div>
            <div class="mt-3 stat-display text-[var(--color-paper)]">{{ $s['total'] }}</div>
        </div>
        <div class="bg-[var(--color-ink-0)] p-5">
            <div class="text-eyebrow">Exéc. / Skip</div>
            <div class="mt-3 flex items-baseline gap-1">
                <span class="stat-display text-[var(--color-paper)]">{{ $s['executed'] }}</span>
                <span class="font-mono text-xl text-[var(--color-paper-4)]">/{{ $s['skipped'] }}</span>
            </div>
        </div>
        <div class="bg-[var(--color-ink-0)] p-5">
            <div class="text-eyebrow text-[var(--color-bull)]">Win Rate</div>
            <div class="mt-3 stat-display text-[var(--color-bull)]">
                @if ($s['win_rate'] !== null){{ $s['win_rate'] }}<span class="text-2xl text-[var(--color-paper-4)]">%</span>@else—@endif
            </div>
            <div class="mt-1 text-[10px] font-mono text-[var(--color-paper-4)] tracking-wider">
                {{ $s['wins'] }}W · {{ $s['losses'] }}L · {{ $s['be'] }}BE
            </div>
        </div>
        <div class="bg-[var(--color-ink-0)] p-5">
            <div class="text-eyebrow text-[var(--color-warn)]">À renseigner</div>
            <div class="mt-3 stat-display text-[var(--color-warn)]">{{ $s['pending_results'] }}</div>
            <div class="mt-1 text-[10px] font-mono text-[var(--color-paper-4)] tracking-wider">SANS RÉSULTAT</div>
        </div>
        <div class="bg-[var(--color-ink-0)] p-5 col-span-2 sm:col-span-1">
            <div class="text-eyebrow">Coût IA total</div>
            <div class="mt-3 stat-mono text-3xl text-[var(--color-accent)]">${{ number_format($this->totalCost['total'], 2) }}</div>
            <div class="mt-1 text-[10px] font-mono text-[var(--color-paper-4)] tracking-wider">~${{ number_format($this->totalCost['avg_per_trade'], 4) }} / trade</div>
        </div>
    </div>

    {{-- CALIBRATION par verdict --}}
    <div class="card mb-6 p-6">
        <div class="mb-1 flex items-baseline justify-between">
            <h2 class="text-eyebrow-accent">Calibrage IA — par verdict</h2>
            <span class="text-[10px] font-mono text-[var(--color-paper-4)] uppercase">FIDÉLITÉ DU MODÈLE</span>
        </div>
        <p class="mb-6 text-sm text-[var(--color-paper-3)] italic font-display">
            "Bien calibré si les GO gagnent et les NO-GO auraient perdu."
        </p>

        <div class="space-y-5">
            @foreach ($this->breakdownByVerdict as $verdict => $data)
                @php($color = $vColors[$verdict])
                <div>
                    <div class="mb-2 flex items-baseline justify-between">
                        <span class="font-mono text-sm uppercase tracking-[0.18em] font-semibold
                            @class([
                                'text-[var(--color-bull)]' => $color === 'emerald',
                                'text-[var(--color-warn)]' => $color === 'amber',
                                'text-[var(--color-bear)]' => $color === 'red',
                            ])">{{ $verdict === 'no_go' ? 'NO-GO' : strtoupper($verdict) }}</span>
                        <span class="text-[11px] font-mono text-[var(--color-paper-3)]">
                            {{ $data['total'] }} TRD · {{ $data['resolved'] }} RES
                            @if ($data['win_rate'] !== null) · <span class="text-[var(--color-paper)] font-bold">{{ $data['win_rate'] }}% W</span>@endif
                        </span>
                    </div>
                    <div class="h-1.5 bg-[var(--color-ink-3)] relative overflow-hidden">
                        @if ($data['win_rate'] !== null)
                            <div class="absolute inset-y-0 left-0 transition-all
                                @class([
                                    'bg-[var(--color-bull)]' => $color === 'emerald',
                                    'bg-[var(--color-warn)]' => $color === 'amber',
                                    'bg-[var(--color-bear)]' => $color === 'red',
                                ])"
                                style="width: {{ $data['win_rate'] }}%"></div>
                        @endif
                    </div>
                </div>
            @endforeach
        </div>
    </div>

    {{-- Performance par probabilité --}}
    <div class="card mb-6 overflow-hidden">
        <div class="p-6 hairline-b">
            <h2 class="text-eyebrow-accent mb-1">Performance par probabilité</h2>
            <p class="text-xs text-[var(--color-paper-3)] italic font-display">
                "Excellent / Good doivent gagner significativement plus que Bad / Avoid."
            </p>
        </div>
        <table class="data-table">
            <thead>
                <tr>
                    <th>Probabilité</th>
                    <th class="text-right">Total</th>
                    <th class="text-right">Résolus</th>
                    <th class="text-right">Wins</th>
                    <th class="text-right">Win Rate</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($this->breakdownByProbability as $prob => $data)
                    @php($color = $pColors[$prob])
                    <tr>
                        <td>
                            <span class="font-mono uppercase tracking-wider font-semibold
                                @class([
                                    'text-[var(--color-bull)]' => $color === 'emerald',
                                    'text-[var(--color-warn)]' => $color === 'amber',
                                    'text-[var(--color-bear)]' => $color === 'red',
                                ])">{{ $prob }}</span>
                        </td>
                        <td class="text-right font-mono text-[var(--color-paper-2)]">{{ $data['total'] }}</td>
                        <td class="text-right font-mono text-[var(--color-paper-2)]">{{ $data['resolved'] }}</td>
                        <td class="text-right font-mono text-[var(--color-bull)]">{{ $data['wins'] }}</td>
                        <td class="text-right font-mono font-bold text-[var(--color-paper)] text-base">
                            @if ($data['win_rate'] !== null){{ $data['win_rate'] }}%@else<span class="text-[var(--color-paper-4)]">—</span>@endif
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>

    {{-- Performance par instrument --}}
    <div class="card overflow-hidden">
        <div class="p-6 hairline-b">
            <h2 class="text-eyebrow-accent">Performance par instrument</h2>
        </div>
        @if (empty($this->byInstrument))
            <div class="p-12 text-center">
                <div class="text-eyebrow mb-2">VOID</div>
                <p class="font-display text-lg italic text-[var(--color-paper-3)]">Aucun trade sur cette période.</p>
            </div>
        @else
            <table class="data-table">
                <thead>
                    <tr>
                        <th>Instrument</th>
                        <th class="text-right">Total</th>
                        <th class="text-right">Résolus</th>
                        <th class="text-right">Wins</th>
                        <th class="text-right">Win Rate</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($this->byInstrument as $row)
                        <tr>
                            <td class="font-mono font-bold text-[var(--color-paper)] uppercase tracking-wider">{{ $row['instrument'] }}</td>
                            <td class="text-right font-mono text-[var(--color-paper-2)]">{{ $row['total'] }}</td>
                            <td class="text-right font-mono text-[var(--color-paper-2)]">{{ $row['resolved'] }}</td>
                            <td class="text-right font-mono text-[var(--color-bull)]">{{ $row['wins'] }}</td>
                            <td class="text-right font-mono font-bold text-[var(--color-paper)] text-base">
                                @if ($row['win_rate'] !== null){{ $row['win_rate'] }}%@else<span class="text-[var(--color-paper-4)]">—</span>@endif
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @endif
    </div>
</div>
