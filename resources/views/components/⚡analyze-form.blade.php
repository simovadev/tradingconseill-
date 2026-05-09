<?php

use App\Jobs\AnalyzeTradeJob;
use App\Models\AgentResponse;
use App\Models\Trade;
use App\Services\Trading\ImageProcessor;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\Validate;
use Livewire\Component;
use Livewire\WithFileUploads;

new class extends Component
{
    use WithFileUploads;

    public string $instrument = 'XAUUSD';

    #[Validate('required|in:long,short')]
    public string $direction = 'long';

    public ?float $entry_price = null;

    #[Validate('required|numeric')]
    public ?float $stop_loss = null;

    #[Validate('required|numeric')]
    public ?float $take_profit = null;

    public string $tf_high = 'H1';
    public string $tf_mid = 'M15';
    public string $tf_low = 'M1';

    #[Validate('required|min:20')]
    public string $user_analysis = '';

    #[Validate('required|image|max:8192')]
    public $screenshot_high;

    #[Validate('required|image|max:8192')]
    public $screenshot_mid;

    #[Validate('required|image|max:8192')]
    public $screenshot_low;

    public ?int $createdTradeId = null;

    // Bougies brutes (multi-TF)
    public bool $includeMarketData = false;
    public ?string $marketFrom = null;
    public ?string $marketTo = null;
    /** @var array<int, string> */
    public array $marketIntervals = ['H1', 'M15', 'M1'];

    public function mount(): void
    {
        $this->marketFrom = now()->subHours(3)->format('Y-m-d\TH:i');
        $this->marketTo = now()->format('Y-m-d\TH:i');
    }

    public function submit(ImageProcessor $images): void
    {
        // Rate limit : 5 analyses max / minute par IP
        $key = 'analyze:'.request()->ip();
        if (\Illuminate\Support\Facades\RateLimiter::tooManyAttempts($key, 5)) {
            $seconds = \Illuminate\Support\Facades\RateLimiter::availableIn($key);
            $this->addError('user_analysis', "Trop de soumissions. Réessaie dans {$seconds}s.");

            return;
        }
        \Illuminate\Support\Facades\RateLimiter::hit($key, 60);

        $this->validate();

        $rr = null;
        if ($this->entry_price && $this->stop_loss && $this->take_profit) {
            $risk = abs((float) $this->entry_price - (float) $this->stop_loss);
            $reward = abs((float) $this->take_profit - (float) $this->entry_price);
            $rr = $risk > 0 ? round($reward / $risk, 2) : null;
        }

        $marketFrom = ($this->includeMarketData && $this->marketFrom) ? \Carbon\Carbon::parse($this->marketFrom) : null;
        $marketTo = ($this->includeMarketData && $this->marketTo) ? \Carbon\Carbon::parse($this->marketTo) : null;
        $marketIntervals = $this->includeMarketData ? array_values(array_filter($this->marketIntervals)) : null;

        $trade = DB::transaction(function () use ($images, $rr, $marketFrom, $marketTo, $marketIntervals) {
            $trade = Trade::query()->create([
                'instrument' => $this->instrument,
                'direction' => $this->direction,
                'entry_price' => $this->entry_price,
                'stop_loss' => $this->stop_loss,
                'take_profit' => $this->take_profit,
                'risk_reward' => $rr,
                'tf_high' => $this->tf_high,
                'tf_mid' => $this->tf_mid,
                'tf_low' => $this->tf_low,
                'user_analysis' => $this->user_analysis,
                'status' => 'pending',
                'market_data_from' => $marketFrom,
                'market_data_to' => $marketTo,
                'market_data_intervals' => $marketIntervals,
            ]);

            foreach (['high', 'mid', 'low'] as $role) {
                $upload = $this->{"screenshot_{$role}"};
                $label = $this->{"tf_{$role}"};
                $processed = $images->processForTrade($upload, $trade->id, $role);

                $trade->screenshots()->create([
                    'timeframe_role' => $role,
                    'timeframe_label' => $label,
                    'original_path' => $processed['original_path'],
                    'processed_path' => $processed['processed_path'],
                    'width' => $processed['width'],
                    'height' => $processed['height'],
                    'size_bytes' => $processed['size_bytes'],
                ]);
            }

            foreach (['vision', 'strategist', 'critic'] as $role) {
                AgentResponse::query()->create([
                    'trade_id' => $trade->id,
                    'agent_role' => $role,
                    'provider' => match ($role) {
                        'vision' => 'gemini',
                        'strategist' => 'openai',
                        'critic' => 'openai',
                    },
                    'model' => match ($role) {
                        'vision' => (string) config('services.gemini.model'),
                        'strategist' => (string) config('services.openai.model'),
                        'critic' => (string) config('services.openai.critic_model'),
                    },
                    'status' => 'pending',
                ]);
            }

            return $trade;
        });

        AnalyzeTradeJob::dispatch($trade->id);

        $this->dispatch('clear-form-storage');
        $this->redirectRoute('trade.show', ['trade' => $trade->id], navigate: true);
    }
};
?>

<div class="mx-auto max-w-5xl px-4 py-8 sm:px-6 sm:py-12"
    x-data="{
        storageKey: 'tc:analyze-form:v1',
        load() {
            try {
                const raw = localStorage.getItem(this.storageKey);
                if (!raw) return;
                const data = JSON.parse(raw);
                if (typeof data !== 'object' || data === null) return;
                for (const [k, v] of Object.entries(data)) {
                    if (this.$wire[k] !== undefined && v !== null && v !== '') {
                        this.$wire.set(k, v, false);
                    }
                }
            } catch (e) {}
        },
        save(field, value) {
            try {
                const raw = localStorage.getItem(this.storageKey);
                const data = raw ? JSON.parse(raw) : {};
                data[field] = value;
                localStorage.setItem(this.storageKey, JSON.stringify(data));
            } catch (e) {}
        },
        clear() {
            try { localStorage.removeItem(this.storageKey); } catch (e) {}
        }
    }"
    x-init="load()"
    x-on:keyup.debounce.500ms="
        save('user_analysis', $wire.user_analysis);
        save('instrument', $wire.instrument);
    "
    x-on:clear-form-storage.window="clear()">

    {{-- Editorial header --}}
    <div class="mb-10 flex items-end justify-between gap-4 hairline-b pb-6 animate-fade-in">
        <div>
            <div class="text-eyebrow-accent mb-3">{{ now()->format('Y · m · d') }} — NEW ENTRY</div>
            <h1 class="font-display text-5xl sm:text-6xl font-light leading-[0.95] tracking-tight text-[var(--color-paper)]">
                Analyser<br/>
                <span class="italic text-[var(--color-paper-2)]">un setup.</span>
            </h1>
            <p class="mt-4 max-w-xl text-sm text-[var(--color-paper-3)] leading-relaxed">
                Trois screenshots, une analyse écrite. Trois agents IA examinent ton setup ICT/SMC selon ta méthode.
            </p>
        </div>
        <button type="button" x-on:click="clear(); $wire.set('user_analysis', ''); $wire.set('instrument', 'XAUUSD')"
            class="hidden sm:inline-flex text-[10px] uppercase tracking-[0.18em] text-[var(--color-paper-4)] hover:text-[var(--color-paper-2)] font-mono whitespace-nowrap">
            ↻ vider brouillon
        </button>
    </div>

    <form wire:submit="submit" class="space-y-10">

        {{-- SECTION 1: TIMEFRAMES & SCREENSHOTS --}}
        <section>
            <div class="mb-4 flex items-baseline justify-between">
                <h2 class="text-eyebrow">01 — Captures multi-timeframe</h2>
                <span class="text-[10px] font-mono text-[var(--color-paper-4)]">REQUIRED</span>
            </div>

            <div class="grid grid-cols-1 gap-4 sm:grid-cols-3">
                @foreach (['high' => ['label' => 'HAUT', 'sub' => 'HTF / bias macro'], 'mid' => ['label' => 'MOYEN', 'sub' => 'structure'], 'low' => ['label' => 'BAS', 'sub' => 'exécution']] as $role => $meta)
                    <div class="card p-4">
                        <div class="flex items-baseline justify-between mb-3">
                            <span class="text-eyebrow-accent">{{ $meta['label'] }}</span>
                            <span class="text-[10px] font-mono text-[var(--color-paper-4)]">{{ $meta['sub'] }}</span>
                        </div>

                        <select wire:model="tf_{{ $role }}" class="field field-mono mb-3 text-sm">
                            @foreach (['H4', 'H1', 'M30', 'M15', 'M5', 'M1'] as $tf)
                                <option value="{{ $tf }}">{{ $tf }}</option>
                            @endforeach
                        </select>

                        <label class="block cursor-pointer">
                            <input type="file" accept="image/*" wire:model="screenshot_{{ $role }}" class="hidden" />
                            @if ($this->{"screenshot_{$role}"})
                                <div class="relative aspect-[4/3] overflow-hidden hairline">
                                    <img src="{{ $this->{"screenshot_{$role}"}->temporaryUrl() }}" class="absolute inset-0 h-full w-full object-cover" />
                                    <div class="absolute inset-0 bg-gradient-to-t from-black/60 via-transparent to-transparent flex items-end p-2">
                                        <span class="text-[10px] font-mono uppercase tracking-wider text-[var(--color-paper)]">↻ Remplacer</span>
                                    </div>
                                </div>
                            @else
                                <div class="aspect-[4/3] hairline-strong border-dashed flex flex-col items-center justify-center gap-2 hover:border-[var(--color-accent)] transition-colors">
                                    <svg class="h-8 w-8 text-[var(--color-paper-4)]" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5">
                                        <path d="M19 21H5a2 2 0 01-2-2V5a2 2 0 012-2h14a2 2 0 012 2v14a2 2 0 01-2 2zM3 16l4-4 4 4 6-6 4 4M9 9a2 2 0 11-4 0 2 2 0 014 0z" stroke-linecap="round" stroke-linejoin="round"/>
                                    </svg>
                                    <span class="text-[10px] font-mono uppercase tracking-wider text-[var(--color-paper-3)]">+ Choisir une image</span>
                                </div>
                            @endif
                            @error("screenshot_{$role}")<p class="mt-1 text-xs text-[var(--color-bear)]">{{ $message }}</p>@enderror
                        </label>
                    </div>
                @endforeach
            </div>
        </section>

        {{-- SECTION 2: DIRECTION & INSTRUMENT --}}
        <section>
            <div class="mb-4 flex items-baseline justify-between">
                <h2 class="text-eyebrow">02 — Position</h2>
            </div>

            <div class="grid grid-cols-1 gap-4 sm:grid-cols-5">
                {{-- Direction (cols=2) --}}
                <div class="sm:col-span-2 card p-4">
                    <label class="text-eyebrow mb-3 block">Direction</label>
                    <div class="grid grid-cols-2 gap-2">
                        <label class="cursor-pointer hairline-strong p-3 text-center transition-all"
                            :class="$wire.direction === 'long' ? 'border-[var(--color-bull)] bg-[var(--color-bull-soft)]' : 'hover:border-[var(--color-paper-3)]'">
                            <input type="radio" wire:model.live="direction" value="long" class="sr-only" />
                            <div class="font-display text-2xl font-light"
                                :class="$wire.direction === 'long' ? 'text-[var(--color-bull)]' : 'text-[var(--color-paper-3)]'">↗</div>
                            <div class="text-[10px] font-semibold uppercase tracking-[0.18em] mt-1"
                                :class="$wire.direction === 'long' ? 'text-[var(--color-bull)]' : 'text-[var(--color-paper-4)]'">Long</div>
                        </label>
                        <label class="cursor-pointer hairline-strong p-3 text-center transition-all"
                            :class="$wire.direction === 'short' ? 'border-[var(--color-bear)] bg-[var(--color-bear-soft)]' : 'hover:border-[var(--color-paper-3)]'">
                            <input type="radio" wire:model.live="direction" value="short" class="sr-only" />
                            <div class="font-display text-2xl font-light"
                                :class="$wire.direction === 'short' ? 'text-[var(--color-bear)]' : 'text-[var(--color-paper-3)]'">↘</div>
                            <div class="text-[10px] font-semibold uppercase tracking-[0.18em] mt-1"
                                :class="$wire.direction === 'short' ? 'text-[var(--color-bear)]' : 'text-[var(--color-paper-4)]'">Short</div>
                        </label>
                    </div>
                </div>

                {{-- Instrument (cols=3) --}}
                <div class="sm:col-span-3 card p-4">
                    <label class="text-eyebrow mb-3 block">Instrument</label>
                    <input type="text" wire:model="instrument" class="field field-mono text-lg uppercase tracking-wider" />
                    <p class="mt-2 text-[11px] text-[var(--color-paper-4)] font-mono">XAUUSD · BTCUSD · NAS100 · EURUSD…</p>
                </div>
            </div>
        </section>

        {{-- SECTION 3: NIVEAUX --}}
        <section>
            <div class="mb-4 flex items-baseline justify-between">
                <h2 class="text-eyebrow">03 — Niveaux</h2>
            </div>

            <div class="card p-1 grid grid-cols-1 sm:grid-cols-3 divide-y sm:divide-y-0 sm:divide-x divide-[var(--color-line)]">
                <div class="p-4">
                    <label class="text-eyebrow mb-2 block">Entrée <span class="text-[var(--color-paper-4)] normal-case ml-1">(opt.)</span></label>
                    <input type="number" step="0.00001" wire:model="entry_price"
                        class="w-full bg-transparent border-0 outline-none font-mono text-2xl font-medium text-[var(--color-paper)] tabular-nums placeholder:text-[var(--color-paper-4)] p-0"
                        placeholder="—" />
                </div>
                <div class="p-4">
                    <label class="text-eyebrow mb-2 block text-[var(--color-bear)]">Stop Loss</label>
                    <input type="number" step="0.00001" wire:model="stop_loss"
                        class="w-full bg-transparent border-0 outline-none font-mono text-2xl font-medium text-[var(--color-bear)] tabular-nums placeholder:text-[var(--color-paper-4)] p-0"
                        placeholder="—" />
                    @error('stop_loss')<p class="mt-1 text-[11px] text-[var(--color-bear)]">{{ $message }}</p>@enderror
                </div>
                <div class="p-4">
                    <label class="text-eyebrow mb-2 block text-[var(--color-bull)]">Take Profit</label>
                    <input type="number" step="0.00001" wire:model="take_profit"
                        class="w-full bg-transparent border-0 outline-none font-mono text-2xl font-medium text-[var(--color-bull)] tabular-nums placeholder:text-[var(--color-paper-4)] p-0"
                        placeholder="—" />
                    @error('take_profit')<p class="mt-1 text-[11px] text-[var(--color-bear)]">{{ $message }}</p>@enderror
                </div>
            </div>
        </section>

        {{-- SECTION 4: ANALYSE ÉCRITE --}}
        <section>
            <div class="mb-4 flex items-baseline justify-between">
                <h2 class="text-eyebrow">04 — Ton analyse</h2>
                <span class="text-[10px] font-mono text-[var(--color-paper-4)]">PLUS C'EST PRÉCIS, MIEUX C'EST</span>
            </div>

            <textarea wire:model="user_analysis" rows="7"
                placeholder="Décris ce que tu vois. Bias H1, sweep de liquidité, BOS/MSS, OB validé, niveaux… Plus tu es précis, plus l'IA peut t'aider."
                class="field text-[15px] leading-relaxed"></textarea>
            @error('user_analysis')<p class="mt-1 text-xs text-[var(--color-bear)]">{{ $message }}</p>@enderror
        </section>

        {{-- SECTION 5: BOUGIES (optionnel) --}}
        <section>
            <div class="card p-4 sm:p-5">
                <label class="flex cursor-pointer items-start gap-3">
                    <input type="checkbox" wire:model.live="includeMarketData"
                        class="mt-0.5 h-4 w-4 accent-[var(--color-accent)]" />
                    <div class="flex-1">
                        <div class="flex items-center gap-2">
                            <span class="text-eyebrow-accent">05</span>
                            <span class="text-sm font-semibold text-[var(--color-paper)]">Inclure les bougies brutes (OHLCV)</span>
                            <span class="pill pill-info text-[9px]">OPT</span>
                        </div>
                        <p class="mt-1 text-[11px] text-[var(--color-paper-4)] leading-relaxed">
                            En plus des screenshots, l'IA reçoit les prix exacts au pip près.
                        </p>
                    </div>
                </label>

                @if ($includeMarketData)
                    <div class="mt-5 hairline-t pt-5 space-y-4 animate-fade-in">
                        <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                            <div>
                                <label class="text-eyebrow mb-2 block">De</label>
                                <input type="datetime-local" wire:model="marketFrom" class="field field-mono text-sm" />
                            </div>
                            <div>
                                <label class="text-eyebrow mb-2 block">À</label>
                                <input type="datetime-local" wire:model="marketTo" class="field field-mono text-sm" />
                            </div>
                        </div>
                        <div>
                            <label class="text-eyebrow mb-2 block">Timeframes (multi)</label>
                            <div class="flex flex-wrap gap-1.5">
                                @foreach (['D1', 'H4', 'H1', 'M30', 'M15', 'M5', 'M1'] as $tf)
                                    <label class="cursor-pointer">
                                        <input type="checkbox" value="{{ $tf }}" wire:model.live="marketIntervals" class="peer sr-only" />
                                        <span class="block px-3 py-1.5 text-[11px] font-mono font-semibold uppercase tracking-wider hairline transition-all
                                            peer-checked:border-[var(--color-accent)] peer-checked:bg-[var(--color-accent-soft)] peer-checked:text-[var(--color-accent)]
                                            text-[var(--color-paper-3)] hover:text-[var(--color-paper)]">
                                            {{ $tf }}
                                        </span>
                                    </label>
                                @endforeach
                            </div>
                            <p class="mt-2 text-[10px] font-mono uppercase tracking-wider text-[var(--color-paper-4)]">
                                Recommandé : H1 + M15 + M1
                            </p>
                        </div>
                    </div>
                @endif
            </div>
        </section>

        {{-- SUBMIT --}}
        <div class="flex flex-col-reverse sm:flex-row sm:justify-between gap-4 hairline-t pt-6">
            <button type="button" x-on:click="clear(); $wire.set('user_analysis', ''); $wire.set('instrument', 'XAUUSD')"
                class="text-[11px] uppercase tracking-[0.18em] text-[var(--color-paper-4)] hover:text-[var(--color-paper-2)] font-mono sm:hidden">
                ↻ Vider le brouillon
            </button>
            <button type="submit" wire:loading.attr="disabled" wire:loading.class="opacity-60"
                class="btn btn-primary px-8 py-4 text-sm">
                <span wire:loading.remove class="flex items-center gap-2">
                    Analyser le setup
                    <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M5 12h14M13 5l7 7-7 7" stroke-linecap="round" stroke-linejoin="round"/></svg>
                </span>
                <span wire:loading class="flex items-center gap-2">
                    <svg class="h-4 w-4 animate-spin" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><circle cx="12" cy="12" r="9" stroke-dasharray="50" stroke-dashoffset="20"/></svg>
                    Upload en cours
                </span>
            </button>
        </div>
    </form>
</div>
