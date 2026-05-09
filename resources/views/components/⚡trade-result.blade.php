<?php

use App\Models\Trade;
use App\Services\Trading\CostCalculator;
use Livewire\Attributes\Computed;
use Livewire\Component;

new class extends Component
{
    public int $tradeId;

    public function mount(int $tradeId): void
    {
        $this->tradeId = $tradeId;
    }

    #[Computed]
    public function trade(): Trade
    {
        return Trade::query()
            ->with(['screenshots', 'agentResponses'])
            ->findOrFail($this->tradeId);
    }

    public function markExecuted(): void
    {
        $this->trade->update(['execution_status' => 'executed']);
        unset($this->trade);
    }

    public function markCancelled(): void
    {
        $this->trade->update(['execution_status' => 'cancelled']);
        unset($this->trade);
    }

    public function recordResult(string $result): void
    {
        if (! \in_array($result, ['win', 'loss', 'breakeven'], true)) {
            return;
        }
        $trade = $this->trade;
        $trade->update(['result' => $result]);
        $trade->load('screenshots');

        app(\App\Services\Trading\ExamplePromoter::class)->maybePromote($trade);

        unset($this->trade);
    }

    public function reanalyze(): void
    {
        $trade = $this->trade;
        $trade->update([
            'status' => 'pending',
            'verdict' => null,
            'consensus_score' => null,
            'probability_label' => null,
            'final_recommendation' => null,
            'attention_points' => null,
            'verdict_summary' => null,
            'analyzed_at' => null,
            'suggested_entry' => null,
            'suggested_stop_loss' => null,
            'suggested_take_profit' => null,
        ]);

        $trade->agentResponses()->update([
            'status' => 'pending',
            'raw_response' => null,
            'parsed_response' => null,
            'score' => null,
            'verdict' => null,
            'summary' => null,
            'rules_check' => null,
            'error_message' => null,
            'started_at' => null,
            'completed_at' => null,
            'latency_ms' => null,
            'input_tokens' => null,
            'output_tokens' => null,
        ]);

        \App\Jobs\AnalyzeTradeJob::dispatch($this->tradeId);

        unset($this->trade);
    }

    public function getProbabilityMetaProperty(): array
    {
        return [
            'excellent' => ['label' => 'EXCELLENTE', 'tone' => 'Setup textbook. Vas-y avec confiance.'],
            'good' => ['label' => 'BONNE', 'tone' => 'Setup valide avec quelques nuances.'],
            'mediocre' => ['label' => 'MOYENNE', 'tone' => 'Acceptable mais discutable. Réduis la taille.'],
            'bad' => ['label' => 'FAIBLE', 'tone' => 'Plusieurs règles fragiles. Pas recommandé.'],
            'avoid' => ['label' => 'À ÉVITER', 'tone' => 'Règles critiques violées. Skip.'],
        ];
    }

    public function getRolesProperty(): array
    {
        return [
            'vision' => ['label' => 'Vision', 'symbol' => '01', 'desc' => 'Lecture objective des charts'],
            'strategist' => ['label' => 'Stratège', 'symbol' => '02', 'desc' => 'Application des règles ICT/SMC'],
            'critic' => ['label' => 'Critique', 'symbol' => '03', 'desc' => 'Avocat du diable'],
        ];
    }

    public function getPolling(): bool
    {
        return $this->trade->status === 'pending' || $this->trade->status === 'analyzing';
    }

    public function getVerdictMetaProperty(): array
    {
        $v = $this->trade->verdict;

        return match ($v) {
            'go' => ['class' => 'verdict-bull', 'pill' => 'pill-bull', 'label' => 'GO', 'sublabel' => 'Validé', 'arrow' => '↗'],
            'caution' => ['class' => 'verdict-warn', 'pill' => 'pill-warn', 'label' => 'PRUDENT', 'sublabel' => 'Avec nuances', 'arrow' => '→'],
            'no_go' => ['class' => 'verdict-bear', 'pill' => 'pill-bear', 'label' => 'NO-GO', 'sublabel' => 'Skip', 'arrow' => '✕'],
            default => ['class' => '', 'pill' => '', 'label' => '—', 'sublabel' => '', 'arrow' => ''],
        };
    }

    #[Computed]
    public function cost(): array
    {
        return app(CostCalculator::class)->costForTrade($this->trade->load('followups'));
    }
};
?>

<div class="mx-auto max-w-5xl px-4 py-8 sm:px-6"
    @if ($this->getPolling()) wire:poll.2s @endif>

    @php($trade = $this->trade)
    @php($probMeta = $this->getProbabilityMetaProperty())
    @php($roles = $this->getRolesProperty())
    @php($prob = $probMeta[$trade->probability_label] ?? null)
    @php($verdict = $this->verdictMeta)

    {{-- =============================== HEADER TICKER ================================ --}}
    <div class="mb-6 flex flex-wrap items-center gap-3 text-[11px] font-mono uppercase tracking-[0.18em] text-[var(--color-paper-4)]">
        <a href="{{ route('trades.index') }}" wire:navigate class="hover:text-[var(--color-paper-2)]">← Retour</a>
        <span>·</span>
        <span>Trade #{{ $trade->id }}</span>
        <span>·</span>
        <span>{{ $trade->created_at->format('Y · m · d') }}</span>
        <span>·</span>
        <span class="font-semibold text-[var(--color-paper-2)]">{{ strtoupper($trade->instrument) }}</span>
        <span class="ml-auto flex items-center gap-1">
            <span class="h-1.5 w-1.5 rounded-full bg-[var(--color-bull)] animate-pulse-soft"></span>
            LIVE
        </span>
    </div>

    {{-- =============================== VERDICT CARD ================================ --}}
    @if ($trade->status === 'completed')
        <div class="verdict-card {{ $verdict['class'] }} mb-8 p-6 sm:p-10 animate-fade-in">

            <div class="grid grid-cols-1 lg:grid-cols-12 gap-6 lg:gap-10 items-start">

                {{-- Verdict main --}}
                <div class="lg:col-span-7">
                    <div class="flex items-center gap-3 mb-4">
                        <span class="pill {{ $verdict['pill'] }}">VERDICT IA</span>
                        @if ($prob)
                            <span class="text-eyebrow text-[var(--color-paper-3)]">PROB. {{ $prob['label'] }}</span>
                        @endif
                    </div>

                    <h1 class="font-display text-7xl sm:text-8xl lg:text-9xl font-light leading-[0.85] tracking-[-0.04em] text-current">
                        {{ $verdict['label'] }}
                    </h1>

                    <div class="mt-3 flex items-baseline gap-3 text-[var(--color-paper-2)]">
                        <span class="font-display text-2xl italic font-light">{{ $verdict['sublabel'] }}</span>
                        <span class="text-2xl font-mono">{{ $verdict['arrow'] }}</span>
                        <span class="font-mono text-xl tabular-nums text-[var(--color-paper)]">{{ strtoupper($trade->direction) }}</span>
                    </div>

                    @if ($prob)
                        <p class="mt-6 max-w-xl pull-quote">{{ $prob['tone'] }}</p>
                    @endif
                </div>

                {{-- Score circle --}}
                <div class="lg:col-span-5 flex flex-col items-start lg:items-end">
                    <div class="text-eyebrow mb-3">CONSENSUS SCORE</div>
                    <div class="flex items-baseline gap-2">
                        <span class="font-display font-light text-8xl leading-none tabular-nums text-current">{{ $trade->consensus_score ?? '—' }}</span>
                        <span class="font-mono text-xl text-[var(--color-paper-4)]">/100</span>
                    </div>
                    <div class="mt-2 text-[10px] font-mono uppercase tracking-wider text-[var(--color-paper-4)]">
                        Pondéré · 3 agents
                    </div>
                </div>
            </div>

            {{-- Bougies status --}}
            @php($mdIntervals = $trade->market_data_intervals ?? [])
            @php($mdCounts = $trade->market_data_counts ?? [])
            @php($mdRequested = ! empty($mdIntervals))
            @php($mdSucceeded = ! empty($mdCounts) && array_sum($mdCounts) > 0)

            @if ($mdRequested && $mdSucceeded)
                <div class="mt-8 hairline-t pt-4 flex items-center gap-3 text-[11px] font-mono uppercase tracking-wider text-[var(--color-paper-3)]">
                    <span class="text-[var(--color-accent)]">◇</span>
                    Bougies brutes injectées
                    <span class="ml-auto text-[var(--color-paper)]">
                        @foreach ($mdCounts as $tf => $count){{ $tf }}<span class="text-[var(--color-paper-4)]">·{{ $count }}</span>{{ ! $loop->last ? '  ' : '' }}@endforeach
                    </span>
                </div>
            @elseif ($mdRequested && ! $mdSucceeded)
                <div class="mt-8 hairline-t pt-4 flex items-start gap-2 text-[11px] text-[var(--color-warn)]">
                    <span>⚠</span>
                    <span>Bougies non récupérées — analyse uniquement sur les screenshots ({{ $trade->instrument }})</span>
                </div>
            @endif
        </div>

        {{-- =============================== KEY METRICS ================================ --}}
        <div class="card mb-8 grid grid-cols-2 sm:grid-cols-4 divide-y sm:divide-y-0 sm:divide-x divide-[var(--color-line)]">
            <div class="p-5">
                <div class="text-eyebrow">Entrée</div>
                <div class="mt-2 stat-mono text-2xl text-[var(--color-paper)]">{{ $trade->suggested_entry ?? $trade->entry_price ?? '—' }}</div>
            </div>
            <div class="p-5">
                <div class="text-eyebrow text-[var(--color-bear)]">Stop Loss</div>
                <div class="mt-2 stat-mono text-2xl text-[var(--color-bear)]">{{ $trade->suggested_stop_loss ?? $trade->stop_loss }}</div>
            </div>
            <div class="p-5">
                <div class="text-eyebrow text-[var(--color-bull)]">Take Profit</div>
                <div class="mt-2 stat-mono text-2xl text-[var(--color-bull)]">{{ $trade->suggested_take_profit ?? $trade->take_profit }}</div>
            </div>
            <div class="p-5">
                <div class="text-eyebrow">Risk · Reward</div>
                <div class="mt-2 stat-mono text-2xl text-[var(--color-paper)]">{{ $trade->risk_reward ?? '—' }}</div>
            </div>
        </div>

        {{-- =============================== RECOMMANDATION ================================ --}}
        @if ($trade->final_recommendation)
            <div class="card mb-6 p-6 sm:p-8 relative overflow-hidden">
                <div class="absolute left-0 top-0 bottom-0 w-1 bg-[var(--color-accent)]"></div>
                <div class="text-eyebrow-accent mb-4">QUOI FAIRE — CONCRÈTEMENT</div>
                <p class="pull-quote">{{ $trade->final_recommendation }}</p>
            </div>
        @endif

        {{-- =============================== POINTS D'ATTENTION ================================ --}}
        @if (! empty($trade->attention_points))
            <div class="card mb-6 p-6 sm:p-8">
                <div class="flex items-center justify-between mb-4">
                    <div class="text-eyebrow text-[var(--color-warn)]">Points d'attention</div>
                    <span class="text-[10px] font-mono text-[var(--color-paper-4)]">{{ count($trade->attention_points) }} ITEMS</span>
                </div>
                <ul class="space-y-3">
                    @foreach ($trade->attention_points as $i => $pt)
                        <li class="flex gap-4 text-sm">
                            <span class="text-eyebrow text-[var(--color-paper-4)] w-6 shrink-0 mt-1">{{ str_pad($i + 1, 2, '0', STR_PAD_LEFT) }}</span>
                            <span class="text-[var(--color-paper-2)] leading-relaxed">{{ is_string($pt) ? $pt : json_encode($pt) }}</span>
                        </li>
                    @endforeach
                </ul>
            </div>
        @endif

        {{-- =============================== ACTIONS ================================ --}}
        <div class="card mb-6 p-5 sm:p-6">
            <div class="text-eyebrow mb-4">Suivi & exécution</div>

            @if ($trade->execution_status === 'not_executed')
                <div class="grid grid-cols-2 gap-3">
                    <button wire:click="markExecuted" class="btn btn-bull">↗ J'ai pris le trade</button>
                    <button wire:click="markCancelled" class="btn btn-ghost">✕ J'ai skippé</button>
                </div>
                <button wire:click="reanalyze"
                    wire:confirm="Re-analyser ce trade ? Les réponses des 3 agents seront effacées et regénérées."
                    class="mt-3 w-full text-[10px] uppercase tracking-[0.18em] text-[var(--color-paper-4)] hover:text-[var(--color-accent)] font-mono py-2">
                    ↻ Re-analyser ce trade
                </button>
            @elseif ($trade->execution_status === 'executed' && ! $trade->result)
                <div>
                    <div class="text-eyebrow mb-3 text-[var(--color-paper-2)]">Résultat du trade ?</div>
                    <div class="grid grid-cols-3 gap-2">
                        <button wire:click="recordResult('win')" class="btn btn-bull">↗ Gain</button>
                        <button wire:click="recordResult('loss')" class="btn btn-bear">↘ Perte</button>
                        <button wire:click="recordResult('breakeven')" class="btn btn-ghost">— BE</button>
                    </div>
                </div>
            @else
                <div class="flex items-center justify-between text-sm">
                    <span class="text-[var(--color-paper-3)]">
                        Statut: <span class="text-[var(--color-paper)] font-semibold">{{ strtoupper($trade->execution_status) }}</span>
                    </span>
                    @if ($trade->result)
                        <span class="pill
                            @if ($trade->result === 'win') pill-bull
                            @elseif ($trade->result === 'loss') pill-bear
                            @else pill-info
                            @endif">
                            {{ strtoupper($trade->result) }}
                        </span>
                    @endif
                </div>
            @endif

            {{-- Coût --}}
            @if ($this->cost['total'] > 0)
                <div class="mt-4 hairline-t pt-3 flex items-center justify-between text-[10px] font-mono uppercase tracking-wider text-[var(--color-paper-4)]">
                    <span>Coût IA total</span>
                    <span>
                        <span class="text-[var(--color-paper-2)]">${{ number_format($this->cost['total'], 4) }}</span>
                        @if ($this->cost['followups'] > 0)
                            <span class="ml-2">(suivis: ${{ number_format($this->cost['followups'], 4) }})</span>
                        @endif
                    </span>
                </div>
            @endif
        </div>
    @else
        {{-- =============================== ANALYSE EN COURS ================================ --}}
        @php($completedCount = $trade->agentResponses->where('status', 'completed')->count())
        @php($failedCount = $trade->agentResponses->where('status', 'failed')->count())
        @php($totalAgents = 3)
        @php($progress = (($completedCount + $failedCount) / $totalAgents) * 100)

        <div class="card scan-line p-8 sm:p-12 mb-8">
            <div class="flex items-center gap-4 mb-6">
                <div class="h-2 w-2 bg-[var(--color-accent)] animate-pulse-soft"></div>
                <span class="text-eyebrow-accent">ANALYSE EN COURS</span>
                <span class="ml-auto font-mono text-xs text-[var(--color-paper-3)]">{{ $completedCount }}/{{ $totalAgents }}</span>
            </div>

            <h2 class="font-display text-4xl sm:text-5xl font-light leading-tight">
                Trois agents examinent<br/>
                <span class="italic text-[var(--color-paper-3)]">ton setup.</span>
            </h2>

            <div class="mt-8 h-px bg-[var(--color-ink-3)] relative overflow-hidden">
                <div class="absolute inset-y-0 left-0 bg-[var(--color-accent)] transition-all duration-500" style="width: {{ $progress }}%"></div>
            </div>

            <div class="mt-8 space-y-3">
                @foreach ($roles as $role => $meta)
                    @php($resp = $trade->agentResponse($role))
                    @php($isCompleted = $resp && $resp->status === 'completed')
                    @php($isFailed = $resp && $resp->status === 'failed')
                    @php($isRunning = ! $resp || $resp->isRunning())

                    <div @class([
                            'hairline p-4 transition-all',
                            'border-[var(--color-bull)]' => $isCompleted,
                            'border-[var(--color-bear)]' => $isFailed,
                            'opacity-60' => $isRunning,
                        ])>
                        <div class="flex items-center justify-between">
                            <div class="flex items-center gap-4">
                                <span class="font-mono text-xs text-[var(--color-paper-4)]">{{ $meta['symbol'] }}</span>
                                <div>
                                    <div class="text-sm font-semibold text-[var(--color-paper)]">Agent {{ $meta['label'] }}</div>
                                    <div class="text-[11px] text-[var(--color-paper-4)]">{{ $meta['desc'] }}</div>
                                </div>
                            </div>
                            <div>
                                @if ($isRunning)
                                    <span class="text-[10px] font-mono uppercase tracking-wider text-[var(--color-warn)]">analyzing…</span>
                                @elseif ($isFailed)
                                    <span class="pill pill-bear">erreur</span>
                                @else
                                    <div class="text-right">
                                        <div class="font-mono text-xs uppercase tracking-wider
                                            @class([
                                                'text-[var(--color-bull)]' => $resp->verdict === 'go',
                                                'text-[var(--color-warn)]' => $resp->verdict === 'caution',
                                                'text-[var(--color-bear)]' => $resp->verdict === 'no_go',
                                            ])">
                                            {{ strtoupper($resp->verdict ?? '?') }} · {{ $resp->score ?? '?' }}/100
                                        </div>
                                        <div class="text-[10px] font-mono text-[var(--color-paper-4)] mt-0.5">{{ number_format($resp->latency_ms / 1000, 1) }}s</div>
                                    </div>
                                @endif
                            </div>
                        </div>
                        @if ($isCompleted && $resp->summary)
                            <p class="mt-3 text-sm text-[var(--color-paper-2)] leading-relaxed">{{ $resp->summary }}</p>
                        @elseif ($isFailed)
                            <p class="mt-3 text-xs text-[var(--color-bear)]">{{ \Illuminate\Support\Str::limit($resp->error_message, 200) }}</p>
                        @endif
                    </div>
                @endforeach
            </div>

            <p class="mt-6 text-[11px] font-mono uppercase tracking-wider text-[var(--color-paper-4)] text-center">
                ~30-60s par agent — verdict consolidé à la fin
            </p>
        </div>
    @endif

    {{-- =============================== DÉTAIL DES 3 AGENTS ================================ --}}
    @if ($trade->status === 'completed')
        <details class="card mb-6 group">
            <summary class="cursor-pointer p-5 flex items-center justify-between text-eyebrow hover:text-[var(--color-paper)]">
                <span>Détail des 3 agents · Analyse complète</span>
                <span class="font-mono text-[var(--color-paper-4)] group-open:rotate-180 transition-transform">▼</span>
            </summary>
            <div class="hairline-t px-5 pb-5 pt-4 space-y-4">
                @foreach ($roles as $role => $meta)
                    @php($resp = $trade->agentResponse($role))
                    <div class="hairline p-4">
                        <div class="flex items-center justify-between mb-2">
                            <div class="flex items-center gap-3">
                                <span class="font-mono text-[10px] text-[var(--color-paper-4)]">{{ $meta['symbol'] }}</span>
                                <span class="font-semibold text-sm text-[var(--color-paper)]">{{ $meta['label'] }}</span>
                                <span class="text-[10px] uppercase tracking-wider text-[var(--color-paper-4)]">{{ $meta['desc'] }}</span>
                            </div>
                            @if ($resp && $resp->status === 'completed')
                                <span class="font-mono text-xs
                                    @class([
                                        'text-[var(--color-bull)]' => $resp->verdict === 'go',
                                        'text-[var(--color-warn)]' => $resp->verdict === 'caution',
                                        'text-[var(--color-bear)]' => $resp->verdict === 'no_go',
                                    ])">
                                    {{ strtoupper($resp->verdict ?? '?') }} · {{ $resp->score }}/100
                                </span>
                            @elseif ($resp && $resp->status === 'failed')
                                <span class="pill pill-bear">erreur</span>
                            @endif
                        </div>
                        @if ($resp && $resp->summary)
                            <p class="text-sm text-[var(--color-paper-2)] leading-relaxed">{{ $resp->summary }}</p>
                        @elseif ($resp && $resp->status === 'failed')
                            <p class="text-xs text-[var(--color-bear)]">{{ \Illuminate\Support\Str::limit($resp->error_message, 200) }}</p>
                        @endif
                    </div>
                @endforeach

                {{-- Mon analyse + screenshots --}}
                <details class="hairline p-4">
                    <summary class="cursor-pointer text-eyebrow text-[var(--color-paper-3)] hover:text-[var(--color-paper)]">Mon analyse + screenshots</summary>
                    <div class="mt-4 space-y-4">
                        <p class="whitespace-pre-line text-sm text-[var(--color-paper-2)] leading-relaxed">{{ $trade->user_analysis }}</p>
                        <div class="grid grid-cols-1 sm:grid-cols-3 gap-2">
                            @foreach ($trade->screenshots->sortBy(fn($s) => array_search($s->timeframe_role, ['high','mid','low'])) as $sc)
                                <div class="hairline overflow-hidden">
                                    <div class="hairline-b px-2 py-1 text-[10px] font-mono uppercase tracking-wider text-[var(--color-paper-4)] flex justify-between">
                                        <span>{{ $sc->timeframe_label }}</span>
                                        <span>{{ $sc->width }}×{{ $sc->height }}</span>
                                    </div>
                                    <img src="{{ $sc->servedUrl() }}" class="w-full" />
                                </div>
                            @endforeach
                        </div>
                    </div>
                </details>
            </div>
        </details>

        {{-- =============================== CHAT ================================ --}}
        <div class="mt-12">
            <div class="mb-5 flex items-baseline justify-between">
                <h2 class="text-eyebrow-accent">Conversation avec ton copilote</h2>
                <span class="text-[10px] font-mono text-[var(--color-paper-4)]">SUIVI EN TEMPS RÉEL</span>
            </div>
            <livewire:trade-chat :trade-id="$trade->id" :key="'chat-'.$trade->id" />
        </div>
    @endif
</div>
