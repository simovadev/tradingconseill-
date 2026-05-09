<?php

use App\Models\Trade;
use Livewire\Attributes\Computed;
use Livewire\Attributes\On;
use Livewire\Component;

new class extends Component
{
    public int $tradeId;

    public function mount(int $tradeId): void
    {
        $this->tradeId = $tradeId;
    }

    #[Computed]
    public function followups()
    {
        return Trade::query()->findOrFail($this->tradeId)
            ->followups()
            ->orderByDesc('created_at')
            ->get();
    }

    #[On('followup-created')]
    public function refresh(): void
    {
        unset($this->followups);
    }

    public function getRecommendationMetaProperty(): array
    {
        return [
            // Mode in_position (trade pris)
            'hold' => ['label' => 'Tenir', 'icon' => '⏸', 'color' => 'sky'],
            'partial_close' => ['label' => 'Sortie partielle', 'icon' => '✂️', 'color' => 'amber'],
            'close' => ['label' => 'Sortir', 'icon' => '🚪', 'color' => 'red'],
            'move_sl_be' => ['label' => 'SL au break-even', 'icon' => '🛡️', 'color' => 'sky'],
            'move_sl_profit' => ['label' => 'SL en profit', 'icon' => '🛡️', 'color' => 'emerald'],
            'add_to_position' => ['label' => 'Augmenter', 'icon' => '➕', 'color' => 'emerald'],
            // Mode pre_entry (trade pas encore pris)
            'enter_now' => ['label' => 'Entrer maintenant', 'icon' => '🎯', 'color' => 'emerald'],
            'wait' => ['label' => 'Attendre', 'icon' => '⏳', 'color' => 'amber'],
            'abort' => ['label' => 'Abandonner le setup', 'icon' => '❌', 'color' => 'red'],
            'adjust_plan' => ['label' => 'Ajuster le plan', 'icon' => '🔧', 'color' => 'sky'],
        ];
    }

    public function getStateMetaProperty(): array
    {
        return [
            // Mode in_position
            'in_profit' => ['label' => 'En profit', 'color' => 'emerald'],
            'near_breakeven' => ['label' => 'Proche du break-even', 'color' => 'amber'],
            'in_loss' => ['label' => 'En perte', 'color' => 'red'],
            'tp_hit' => ['label' => 'TP atteint', 'color' => 'emerald'],
            'sl_hit' => ['label' => 'SL touché', 'color' => 'red'],
            'invalidated' => ['label' => 'Invalidé', 'color' => 'red'],
            // Mode pre_entry
            'waiting_entry' => ['label' => 'En attente de zone', 'color' => 'sky'],
            'entry_zone_reached' => ['label' => 'Zone atteinte', 'color' => 'emerald'],
            'entry_zone_passed' => ['label' => 'Zone dépassée', 'color' => 'amber'],
            'setup_invalidated' => ['label' => 'Setup invalidé', 'color' => 'red'],
            'setup_evolving' => ['label' => 'Setup évolue', 'color' => 'sky'],
        ];
    }

    public function getHasPendingProperty(): bool
    {
        return $this->followups->whereIn('status', ['pending', 'analyzing'])->isNotEmpty();
    }
};
?>

<div @if ($this->hasPending) wire:poll.2s @endif>
    @if ($this->followups->isEmpty())
        <p class="text-center text-sm text-zinc-500">
            Aucun suivi pour le moment. Upload des screenshots ci-dessus pour analyser l'évolution.
        </p>
    @else
        @php($recoMeta = $this->recommendationMeta)
        @php($stateMeta = $this->stateMeta)

        <div class="space-y-3">
            @foreach ($this->followups as $f)
                @php($reco = $recoMeta[$f->recommendation] ?? null)
                @php($state = $stateMeta[$f->ai_analysis['current_state'] ?? null] ?? null)
                @php($color = $reco['color'] ?? 'zinc')

                <div class="overflow-hidden rounded-lg border
                    @class([
                        'border-emerald-500/40 bg-emerald-950/10' => $color === 'emerald',
                        'border-amber-500/40 bg-amber-950/10' => $color === 'amber',
                        'border-red-500/40 bg-red-950/10' => $color === 'red',
                        'border-sky-500/40 bg-sky-950/10' => $color === 'sky',
                        'border-zinc-700 bg-zinc-900/40' => $color === 'zinc',
                    ])">
                    <div class="flex items-start justify-between border-b border-zinc-800/50 px-5 py-3">
                        <div>
                            <div class="flex items-center gap-2 text-xs uppercase tracking-wider text-zinc-500">
                                <span>Suivi du {{ $f->created_at->format('d/m H:i') }}</span>
                                <span class="text-zinc-600">·</span>
                                <span>{{ $f->created_at->diffForHumans() }}</span>
                                @if ($f->mode === 'pre_entry')
                                    <span class="rounded bg-sky-500/20 px-1.5 py-0.5 text-[10px] font-bold text-sky-300">PRÉ-ENTRÉE</span>
                                @elseif ($f->mode === 'in_position')
                                    <span class="rounded bg-emerald-500/20 px-1.5 py-0.5 text-[10px] font-bold text-emerald-300">EN POSITION</span>
                                @endif
                                @if ($f->market_data_counts && is_array($f->market_data_counts))
                                    @php($total = array_sum($f->market_data_counts))
                                    @php($tfs = implode('+', array_keys($f->market_data_counts)))
                                    @if ($total > 0)
                                        <span class="rounded bg-violet-500/20 px-1.5 py-0.5 text-[10px] font-bold text-violet-300" title="{{ $total }} bougies au total entre {{ $f->market_data_from?->format('d/m H:i') }} et {{ $f->market_data_to?->format('d/m H:i') }}">
                                            📊 {{ $tfs }} ({{ $total }} bougies)
                                        </span>
                                    @endif
                                @endif
                            </div>
                            @if ($state)
                                <div class="mt-1 inline-flex items-center gap-1 rounded-full px-2 py-0.5 text-xs font-medium
                                    @class([
                                        'bg-emerald-500/20 text-emerald-300' => $state['color'] === 'emerald',
                                        'bg-amber-500/20 text-amber-300' => $state['color'] === 'amber',
                                        'bg-red-500/20 text-red-300' => $state['color'] === 'red',
                                    ])">
                                    {{ $state['label'] }}
                                </div>
                            @endif
                        </div>

                        @if ($f->isRunning())
                            <div class="flex items-center gap-2 text-xs text-amber-400">
                                <svg class="h-4 w-4 animate-spin" viewBox="0 0 24 24" fill="none">
                                    <circle cx="12" cy="12" r="10" stroke="currentColor" stroke-width="3" stroke-dasharray="60" stroke-dashoffset="40"></circle>
                                </svg>
                                <span>analyse...</span>
                            </div>
                        @elseif ($f->status === 'failed')
                            <span class="text-xs text-red-400">erreur</span>
                        @elseif ($reco)
                            <div class="text-right">
                                <div class="text-2xl">{{ $reco['icon'] }}</div>
                                <div class="text-xs font-bold uppercase tracking-wider
                                    @class([
                                        'text-emerald-400' => $reco['color'] === 'emerald',
                                        'text-amber-400' => $reco['color'] === 'amber',
                                        'text-red-400' => $reco['color'] === 'red',
                                        'text-sky-400' => $reco['color'] === 'sky',
                                    ])">
                                    {{ $reco['label'] }}
                                </div>
                            </div>
                        @endif
                    </div>

                    <div class="space-y-3 px-5 py-4">
                        @if ($f->user_note)
                            <div class="rounded bg-zinc-900/50 p-2 text-xs text-zinc-400">
                                <span class="font-semibold text-zinc-300">Ta note :</span>
                                {{ $f->user_note }}
                            </div>
                        @endif

                        @if ($f->screenshot_paths)
                            <div class="grid grid-cols-2 gap-2 md:grid-cols-{{ min(count($f->screenshot_paths), 5) }}">
                                @foreach ($f->screenshot_paths as $path)
                                    <img src="{{ route('trade.followup.screenshot', ['path' => base64_encode($path)]) }}"
                                        class="rounded border border-zinc-800 object-cover" />
                                @endforeach
                            </div>
                        @endif

                        @if ($f->isCompleted())
                            @if ($f->summary)
                                <p class="text-sm text-zinc-200">{{ $f->summary }}</p>
                            @endif

                            @if ($reco && $f->recommendation_reason)
                                <div class="rounded-md border border-zinc-700/50 bg-zinc-900/40 p-3">
                                    <div class="text-xs font-semibold uppercase tracking-wider
                                        @class([
                                            'text-emerald-400' => $reco['color'] === 'emerald',
                                            'text-amber-400' => $reco['color'] === 'amber',
                                            'text-red-400' => $reco['color'] === 'red',
                                            'text-sky-400' => $reco['color'] === 'sky',
                                        ])">
                                        💡 {{ $reco['label'] }}
                                    </div>
                                    <p class="mt-1 text-sm text-zinc-200">{{ $f->recommendation_reason }}</p>

                                    @if (! empty($f->ai_analysis['suggested_sl']) || ! empty($f->ai_analysis['suggested_tp']))
                                        <div class="mt-2 flex gap-3 text-xs">
                                            @if (! empty($f->ai_analysis['suggested_sl']))
                                                <span class="text-red-300">SL → {{ $f->ai_analysis['suggested_sl'] }}</span>
                                            @endif
                                            @if (! empty($f->ai_analysis['suggested_tp']))
                                                <span class="text-emerald-300">TP → {{ $f->ai_analysis['suggested_tp'] }}</span>
                                            @endif
                                        </div>
                                    @endif
                                </div>
                            @endif

                            @if (! empty($f->ai_analysis['risks_now']) || ! empty($f->ai_analysis['opportunities']))
                                <div class="grid grid-cols-1 gap-2 md:grid-cols-2">
                                    @if (! empty($f->ai_analysis['risks_now']))
                                        <div>
                                            <div class="text-xs font-semibold text-red-400">⚠️ Risques actuels</div>
                                            <ul class="mt-1 space-y-0.5 text-xs text-zinc-300">
                                                @foreach ($f->ai_analysis['risks_now'] as $r)
                                                    <li>• {{ $r }}</li>
                                                @endforeach
                                            </ul>
                                        </div>
                                    @endif
                                    @if (! empty($f->ai_analysis['opportunities']))
                                        <div>
                                            <div class="text-xs font-semibold text-emerald-400">💎 Opportunités</div>
                                            <ul class="mt-1 space-y-0.5 text-xs text-zinc-300">
                                                @foreach ($f->ai_analysis['opportunities'] as $o)
                                                    <li>• {{ $o }}</li>
                                                @endforeach
                                            </ul>
                                        </div>
                                    @endif
                                </div>
                            @endif
                        @elseif ($f->status === 'failed')
                            <p class="text-xs text-red-300">{{ $f->error_message }}</p>
                        @endif
                    </div>
                </div>
            @endforeach
        </div>
    @endif
</div>
