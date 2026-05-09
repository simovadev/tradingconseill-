<?php

use App\Models\Trade;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

new class extends Component
{
    use WithPagination;

    #[Url(as: 'q')]
    public string $search = '';

    #[Url(as: 'v')]
    public string $verdict = '';

    #[Url(as: 'r')]
    public string $result = '';

    #[Url(as: 'e')]
    public string $execution = '';

    public function updating(): void
    {
        $this->resetPage();
    }

    public function resetFilters(): void
    {
        $this->reset(['search', 'verdict', 'result', 'execution']);
        $this->resetPage();
    }

    public function getTradesProperty()
    {
        return Trade::query()
            ->when($this->search !== '', fn ($q) => $q->where(function ($q) {
                $q->where('instrument', 'like', "%{$this->search}%")
                    ->orWhere('user_analysis', 'like', "%{$this->search}%")
                    ->orWhere('id', $this->search);
            }))
            ->when($this->verdict !== '', fn ($q) => $q->where('verdict', $this->verdict))
            ->when($this->result !== '', fn ($q) => $q->where('result', $this->result))
            ->when($this->execution !== '', fn ($q) => $q->where('execution_status', $this->execution))
            ->latest()
            ->paginate(20);
    }
};
?>

<div class="mx-auto max-w-7xl px-4 py-8 sm:px-6">
    {{-- Editorial header --}}
    <div class="mb-8 flex flex-wrap items-end justify-between gap-4 hairline-b pb-6 animate-fade-in">
        <div>
            <div class="text-eyebrow-accent mb-3">{{ now()->format('Y · m · d') }} — JOURNAL</div>
            <h1 class="font-display text-5xl sm:text-6xl font-light leading-[0.95] tracking-tight text-[var(--color-paper)]">
                Historique<br/>
                <span class="italic text-[var(--color-paper-2)]">des trades.</span>
            </h1>
        </div>
        <a href="{{ route('home') }}" wire:navigate class="btn btn-primary">
            + Nouvelle analyse
        </a>
    </div>

    {{-- Filtres --}}
    <div class="card mb-6 p-4">
        <div class="flex flex-wrap items-end gap-3">
            <div class="flex-1 min-w-[240px]">
                <label class="text-eyebrow mb-1.5 block">Recherche</label>
                <input type="text" wire:model.live.debounce.300ms="search"
                    placeholder="Instrument · analyse · #ID…"
                    class="field field-mono text-sm py-1.5" />
            </div>
            <div>
                <label class="text-eyebrow mb-1.5 block">Verdict</label>
                <select wire:model.live="verdict" class="field field-mono text-sm py-1.5">
                    <option value="">Tous</option>
                    <option value="go">GO</option>
                    <option value="caution">CAUTION</option>
                    <option value="no_go">NO-GO</option>
                </select>
            </div>
            <div>
                <label class="text-eyebrow mb-1.5 block">Résultat</label>
                <select wire:model.live="result" class="field field-mono text-sm py-1.5">
                    <option value="">Tous</option>
                    <option value="win">Win</option>
                    <option value="loss">Loss</option>
                    <option value="breakeven">BE</option>
                </select>
            </div>
            <div>
                <label class="text-eyebrow mb-1.5 block">Exécution</label>
                <select wire:model.live="execution" class="field field-mono text-sm py-1.5">
                    <option value="">Tous</option>
                    <option value="executed">Pris</option>
                    <option value="cancelled">Skippé</option>
                    <option value="not_executed">Non statué</option>
                </select>
            </div>
            @if ($search !== '' || $verdict !== '' || $result !== '' || $execution !== '')
                <button wire:click="resetFilters" class="text-[10px] uppercase tracking-[0.18em] text-[var(--color-paper-4)] hover:text-[var(--color-accent)] font-mono py-2">
                    ↻ Reset
                </button>
            @endif
        </div>
    </div>

    {{-- Tableau (desktop) --}}
    <div class="hidden md:block card overflow-hidden">
        <table class="data-table">
            <thead>
                <tr>
                    <th class="w-12">#</th>
                    <th>Date</th>
                    <th>Instrument</th>
                    <th>Sens</th>
                    <th>RR</th>
                    <th>Verdict</th>
                    <th>Score</th>
                    <th>Exéc.</th>
                    <th>Résultat</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($this->trades as $t)
                    <tr class="cursor-pointer" onclick="window.location='{{ route('trade.show', $t) }}'">
                        <td class="font-mono text-xs text-[var(--color-paper-4)]">#{{ $t->id }}</td>
                        <td class="text-[var(--color-paper-2)]">{{ $t->created_at->format('d/m H:i') }}</td>
                        <td class="font-mono font-semibold text-[var(--color-paper)] uppercase tracking-wider">{{ $t->instrument }}</td>
                        <td>
                            @if ($t->direction === 'long')
                                <span class="font-mono text-[var(--color-bull)]"><span class="marker marker-bull"></span>LONG</span>
                            @else
                                <span class="font-mono text-[var(--color-bear)]"><span class="marker marker-bear"></span>SHORT</span>
                            @endif
                        </td>
                        <td class="font-mono text-[var(--color-paper-2)]">{{ $t->risk_reward ?? '—' }}</td>
                        <td>
                            <span class="font-mono text-xs uppercase tracking-wider
                                @class([
                                    'text-[var(--color-bull)]' => $t->verdict === 'go',
                                    'text-[var(--color-warn)]' => $t->verdict === 'caution',
                                    'text-[var(--color-bear)]' => $t->verdict === 'no_go',
                                    'text-[var(--color-paper-4)]' => ! $t->verdict,
                                ])">
                                {{ strtoupper($t->verdict ?? '…') }}
                            </span>
                        </td>
                        <td class="font-mono text-[var(--color-paper-2)] tabular-nums">{{ $t->consensus_score ?? '—' }}</td>
                        <td class="font-mono">
                            @if ($t->execution_status === 'executed')<span class="text-[var(--color-bull)]">●</span>
                            @elseif ($t->execution_status === 'cancelled')<span class="text-[var(--color-paper-4)]">○</span>
                            @else<span class="text-[var(--color-paper-4)]">—</span>
                            @endif
                        </td>
                        <td>
                            @if ($t->result === 'win')<span class="pill pill-bull">WIN</span>
                            @elseif ($t->result === 'loss')<span class="pill pill-bear">LOSS</span>
                            @elseif ($t->result === 'breakeven')<span class="pill pill-info">BE</span>
                            @else<span class="text-[var(--color-paper-4)] font-mono">—</span>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="9" class="text-center py-12">
                        <div class="text-eyebrow mb-2">VOID</div>
                        <p class="font-display text-lg italic text-[var(--color-paper-3)]">Aucun trade ne correspond.</p>
                    </td></tr>
                @endforelse
            </tbody>
        </table>
    </div>

    {{-- Cards (mobile) --}}
    <div class="md:hidden space-y-2">
        @forelse ($this->trades as $t)
            <a href="{{ route('trade.show', $t) }}" wire:navigate class="card block p-4 hover:border-[var(--color-paper-3)] transition-colors">
                <div class="flex items-center justify-between mb-2">
                    <div class="flex items-center gap-2">
                        @if ($t->direction === 'long')
                            <span class="marker marker-bull"></span>
                            <span class="font-mono text-xs text-[var(--color-bull)]">LONG</span>
                        @else
                            <span class="marker marker-bear"></span>
                            <span class="font-mono text-xs text-[var(--color-bear)]">SHORT</span>
                        @endif
                        <span class="font-mono font-semibold text-sm text-[var(--color-paper)] uppercase tracking-wider">{{ $t->instrument }}</span>
                    </div>
                    <span class="font-mono text-xs uppercase tracking-wider
                        @class([
                            'text-[var(--color-bull)]' => $t->verdict === 'go',
                            'text-[var(--color-warn)]' => $t->verdict === 'caution',
                            'text-[var(--color-bear)]' => $t->verdict === 'no_go',
                            'text-[var(--color-paper-4)]' => ! $t->verdict,
                        ])">
                        {{ strtoupper($t->verdict ?? '…') }} · {{ $t->consensus_score ?? '—' }}
                    </span>
                </div>
                <div class="flex items-center justify-between text-[11px] text-[var(--color-paper-4)] font-mono">
                    <span>#{{ $t->id }} · {{ $t->created_at->diffForHumans() }} · RR {{ $t->risk_reward ?? '—' }}</span>
                    @if ($t->result === 'win')<span class="text-[var(--color-bull)]">WIN</span>
                    @elseif ($t->result === 'loss')<span class="text-[var(--color-bear)]">LOSS</span>
                    @elseif ($t->result === 'breakeven')<span class="text-[var(--color-info)]">BE</span>
                    @endif
                </div>
            </a>
        @empty
            <div class="text-center py-12 card">
                <div class="text-eyebrow mb-2">VOID</div>
                <p class="font-display text-lg italic text-[var(--color-paper-3)]">Aucun trade ne correspond.</p>
            </div>
        @endforelse
    </div>

    <div class="mt-6">{{ $this->trades->links() }}</div>
</div>
