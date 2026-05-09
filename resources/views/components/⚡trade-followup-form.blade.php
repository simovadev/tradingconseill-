<?php

use App\Jobs\AnalyzeFollowupJob;
use App\Models\Trade;
use App\Models\TradeFollowup;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Intervention\Image\Encoders\PngEncoder;
use Intervention\Image\ImageManager;
use Intervention\Image\Drivers\Gd\Driver as GdDriver;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Validate;
use Livewire\Component;
use Livewire\WithFileUploads;

new class extends Component
{
    use WithFileUploads;

    public int $tradeId;
    public string $userNote = '';
    public bool $isExecuted = false;
    public bool $includeMarketData = false;
    public ?string $marketFrom = null;
    public ?string $marketTo = null;
    /** @var array<int, string> */
    public array $marketIntervals = ['H1', 'M15', 'M1'];

    #[Validate(['screenshots.*' => 'image|max:8192'])]
    public array $screenshots = [];

    public function mount(int $tradeId): void
    {
        $this->tradeId = $tradeId;
        $trade = $this->trade;
        $this->isExecuted = $trade->execution_status === 'executed';

        // Plage par défaut : depuis l'analyse initiale jusqu'à maintenant
        $from = $trade->analyzed_at ?? $trade->created_at ?? now()->subHours(2);
        $this->marketFrom = $from->format('Y-m-d\TH:i');
        $this->marketTo = now()->format('Y-m-d\TH:i');
    }

    #[Computed]
    public function trade(): Trade
    {
        return Trade::query()->with('followups')->findOrFail($this->tradeId);
    }

    public function toggleExecution(): void
    {
        $trade = $this->trade;
        $newStatus = $trade->execution_status === 'executed' ? 'not_executed' : 'executed';
        $trade->update(['execution_status' => $newStatus]);
        $this->isExecuted = $newStatus === 'executed';
        unset($this->trade);
        $this->dispatch('trade-status-changed');
    }

    public function submit(): void
    {
        $this->validate([
            'screenshots' => 'required|array|min:1|max:5',
            'screenshots.*' => 'image|max:8192',
        ]);

        $disk = Storage::disk('trading');
        $manager = new ImageManager(new GdDriver);

        $marketFrom = ($this->includeMarketData && $this->marketFrom) ? \Carbon\Carbon::parse($this->marketFrom) : null;
        $marketTo = ($this->includeMarketData && $this->marketTo) ? \Carbon\Carbon::parse($this->marketTo) : null;
        $marketIntervals = $this->includeMarketData ? array_values(array_filter($this->marketIntervals)) : null;

        $followup = DB::transaction(function () use ($disk, $manager, $marketFrom, $marketTo, $marketIntervals) {
            $followup = TradeFollowup::query()->create([
                'trade_id' => $this->tradeId,
                'user_note' => $this->userNote,
                'screenshot_paths' => [],
                'status' => 'pending',
                'market_data_from' => $marketFrom,
                'market_data_to' => $marketTo,
                'market_data_intervals' => $marketIntervals,
            ]);

            $dir = "trades/{$this->tradeId}/followups/{$followup->id}";
            $disk->makeDirectory($dir);

            $paths = [];
            foreach ($this->screenshots as $upload) {
                $hash = Str::random(8);
                $original = "{$dir}/orig_{$hash}.png";
                $processed = "{$dir}/{$hash}.png";

                $disk->putFileAs($dir, $upload, "orig_{$hash}.png");

                $image = $manager->decodePath($disk->path($original));
                if ($image->width() > 1920 || $image->height() > 1920) {
                    $image->scaleDown(width: 1920, height: 1920);
                }
                $disk->put($processed, (string) $image->encode(new PngEncoder));

                $paths[] = $processed;
            }

            $followup->update(['screenshot_paths' => $paths]);

            return $followup;
        });

        AnalyzeFollowupJob::dispatch($followup->id);

        $this->reset(['userNote', 'screenshots']);
        // Met à jour la borne haute pour le prochain suivi
        $this->marketTo = now()->format('Y-m-d\TH:i');

        $this->dispatch('followup-created');
    }
};
?>

<div class="rounded-lg border border-zinc-800 bg-zinc-900/40 p-5">
    <div class="mb-3 flex items-center justify-between gap-2">
        <div class="flex items-center gap-2">
            <span class="text-xl">📸</span>
            <h3 class="text-sm font-semibold uppercase tracking-wider text-zinc-300">Suivi du trade</h3>
        </div>

        {{-- Toggle "trade pris / pas pris" --}}
        <button type="button" wire:click="toggleExecution"
            class="rounded-full px-3 py-1 text-xs font-semibold transition-colors
            @class([
                'bg-emerald-500/20 text-emerald-300 hover:bg-emerald-500/30' => $isExecuted,
                'bg-sky-500/20 text-sky-300 hover:bg-sky-500/30' => ! $isExecuted,
            ])">
            @if ($isExecuted)
                🟢 Trade pris (cliquer pour passer en pré-entrée)
            @else
                🔵 Pas encore pris (cliquer si tu as pris)
            @endif
        </button>
    </div>
    <p class="mb-4 text-xs text-zinc-500">
        @if ($isExecuted)
            L'IA va analyser ta position ouverte (tenir, sortir, déplacer SL...).
        @else
            L'IA va analyser si c'est le bon moment d'entrer (entrer maintenant, attendre, abandonner...).
        @endif
    </p>

    <form wire:submit="submit" class="space-y-3">
        <div>
            <label class="mb-1 block text-xs font-medium text-zinc-400">Screenshots (1 à 5 images)</label>
            <input type="file" multiple accept="image/*" wire:model="screenshots"
                class="block w-full text-sm text-zinc-300 file:mr-3 file:rounded-md file:border-0 file:bg-zinc-800 file:px-3 file:py-2 file:text-zinc-200 hover:file:bg-zinc-700" />
            @error('screenshots.*')<p class="mt-1 text-xs text-red-400">{{ $message }}</p>@enderror
            @error('screenshots')<p class="mt-1 text-xs text-red-400">{{ $message }}</p>@enderror

            @if (count($screenshots) > 0)
                <div class="mt-2 grid grid-cols-2 gap-2 md:grid-cols-5">
                    @foreach ($screenshots as $sc)
                        <img src="{{ $sc->temporaryUrl() }}" class="h-20 w-full rounded border border-zinc-800 object-cover" />
                    @endforeach
                </div>
            @endif
        </div>

        <div>
            <label class="mb-1 block text-xs font-medium text-zinc-400">Note (optionnelle)</label>
            <textarea wire:model="userNote" rows="2"
                placeholder="Ex: le prix a touché ma zone, je vois un MSS, je me demande si je tiens..."
                class="w-full rounded-md border border-zinc-700 bg-zinc-900 px-3 py-2 text-sm text-zinc-100"></textarea>
        </div>

        {{-- Section : injecter les bougies brutes (OHLCV) dans l'analyse --}}
        <div class="rounded-md border border-zinc-800 bg-zinc-950/40 p-3">
            <label class="flex cursor-pointer items-start gap-2 text-sm text-zinc-200">
                <input type="checkbox" wire:model.live="includeMarketData"
                    class="mt-0.5 h-4 w-4 rounded border-zinc-700 bg-zinc-900" />
                <span>
                    <span class="font-semibold">📊 Inclure les bougies réelles dans l'analyse</span>
                    <span class="ml-1 text-xs text-zinc-500">(en plus des screenshots)</span>
                </span>
            </label>

            @if ($includeMarketData)
                <div class="mt-3 grid grid-cols-1 gap-2 md:grid-cols-2">
                    <div>
                        <label class="mb-1 block text-[10px] uppercase tracking-wider text-zinc-500">De</label>
                        <input type="datetime-local" wire:model="marketFrom"
                            class="w-full rounded-md border border-zinc-700 bg-zinc-900 px-2 py-1.5 text-sm text-zinc-100" />
                    </div>
                    <div>
                        <label class="mb-1 block text-[10px] uppercase tracking-wider text-zinc-500">À</label>
                        <input type="datetime-local" wire:model="marketTo"
                            class="w-full rounded-md border border-zinc-700 bg-zinc-900 px-2 py-1.5 text-sm text-zinc-100" />
                    </div>
                </div>
                <div class="mt-3">
                    <label class="mb-1 block text-[10px] uppercase tracking-wider text-zinc-500">
                        Timeframes (multi-sélection — l'IA fait l'analyse top-down)
                    </label>
                    <div class="flex flex-wrap gap-2">
                        @foreach (['D1', 'H4', 'H1', 'M30', 'M15', 'M5', 'M1'] as $tf)
                            <label class="cursor-pointer">
                                <input type="checkbox" value="{{ $tf }}" wire:model.live="marketIntervals"
                                    class="peer sr-only" />
                                <span class="rounded-full border border-zinc-700 bg-zinc-900 px-3 py-1 text-xs text-zinc-300 transition-colors hover:border-zinc-500 peer-checked:border-violet-500 peer-checked:bg-violet-500/20 peer-checked:text-violet-200">
                                    {{ $tf }}
                                </span>
                            </label>
                        @endforeach
                    </div>
                    <p class="mt-2 text-[11px] text-zinc-500">
                        Recommandé : <span class="font-semibold text-zinc-300">H1 + M15 + M1</span>.
                        L'IA reçoit les bougies brutes (OHLC + volume) sur chaque TF entre ces 2 dates.
                        Provider auto : Binance (crypto) ou Twelve Data (XAUUSD/indices/forex).
                    </p>
                </div>
            @endif
        </div>

        <div class="flex justify-end">
            <button type="submit" wire:loading.attr="disabled" wire:loading.class="opacity-60"
                class="rounded-md bg-sky-600 px-4 py-2 text-sm font-semibold text-white hover:bg-sky-500 disabled:cursor-not-allowed">
                <span wire:loading.remove>📡 Analyser l'évolution</span>
                <span wire:loading>Upload...</span>
            </button>
        </div>
    </form>
</div>
