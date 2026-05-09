<?php

use App\Jobs\ReplyChatMessageJob;
use App\Models\Trade;
use App\Models\TradeChatMessage;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Intervention\Image\Drivers\Gd\Driver as GdDriver;
use Intervention\Image\Encoders\PngEncoder;
use Intervention\Image\ImageManager;
use Livewire\Attributes\Computed;
use Livewire\Attributes\On;
use Livewire\Attributes\Validate;
use Livewire\Component;
use Livewire\WithFileUploads;

new class extends Component
{
    use WithFileUploads;

    public int $tradeId;

    public string $message = '';

    /** @var array */
    public array $screenshots = [];

    public bool $includeMarketData = false;
    public ?string $marketFrom = null;
    public ?string $marketTo = null;
    /** @var array<int, string> */
    public array $marketIntervals = ['H1', 'M15', 'M1'];

    public bool $isExecuted = false;

    public function mount(int $tradeId): void
    {
        $this->tradeId = $tradeId;
        $trade = $this->trade;
        $this->isExecuted = $trade->execution_status === 'executed';
        $from = $trade->analyzed_at ?? $trade->created_at ?? now()->subHours(2);
        $this->marketFrom = $from->format('Y-m-d\TH:i');
        $this->marketTo = now()->format('Y-m-d\TH:i');
    }

    #[Computed]
    public function trade(): Trade
    {
        return Trade::query()->findOrFail($this->tradeId);
    }

    #[Computed]
    public function messages()
    {
        return TradeChatMessage::query()
            ->forTrade($this->tradeId)
            ->orderBy('created_at')
            ->get();
    }

    public function getHasPendingProperty(): bool
    {
        return $this->messages->whereIn('status', ['pending', 'analyzing'])->isNotEmpty();
    }

    #[On('refresh-chat')]
    public function refreshChat(): void
    {
        unset($this->messages);
    }

    public function toggleExecution(): void
    {
        $trade = $this->trade;
        $newStatus = $trade->execution_status === 'executed' ? 'not_executed' : 'executed';
        $trade->update(['execution_status' => $newStatus]);
        $this->isExecuted = $newStatus === 'executed';
        unset($this->trade);
    }

    public function send(): void
    {
        // Validation 100% manuelle (Livewire WithFileUploads + screenshots.* = bug array_merge)
        $screenshotsArray = is_iterable($this->screenshots) ? collect($this->screenshots)->all() : [];
        $hasMessage = trim($this->message) !== '';
        $hasScreenshots = count($screenshotsArray) > 0;

        if (! $hasMessage && ! $hasScreenshots) {
            $this->addError('message', 'Écris un message ou joins une image.');

            return;
        }

        if (count($screenshotsArray) > 5) {
            $this->addError('screenshots', 'Maximum 5 images par message.');

            return;
        }

        foreach ($screenshotsArray as $sc) {
            if (! $sc instanceof \Livewire\Features\SupportFileUploads\TemporaryUploadedFile) {
                continue;
            }
            if ($sc->getSize() > 8192 * 1024) {
                $this->addError('screenshots', 'Une image dépasse 8 Mo.');

                return;
            }
            $mime = $sc->getMimeType();
            if (! str_starts_with((string) $mime, 'image/')) {
                $this->addError('screenshots', 'Seules les images sont acceptées.');

                return;
            }
        }

        $disk = Storage::disk('trading');
        $manager = new ImageManager(new GdDriver);

        DB::transaction(function () use ($disk, $manager, $screenshotsArray) {
            // Process screenshots si présents
            $paths = [];
            if (! empty($screenshotsArray)) {
                $dir = "trades/{$this->tradeId}/chat/".now()->format('Ymd-His');
                $disk->makeDirectory($dir);

                foreach ($screenshotsArray as $upload) {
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
            }

            $marketFrom = ($this->includeMarketData && $this->marketFrom) ? \Carbon\Carbon::parse($this->marketFrom) : null;
            $marketTo = ($this->includeMarketData && $this->marketTo) ? \Carbon\Carbon::parse($this->marketTo) : null;
            $marketIntervals = $this->includeMarketData ? array_values(array_filter($this->marketIntervals)) : null;

            // 1. Message du user
            TradeChatMessage::query()->create([
                'trade_id' => $this->tradeId,
                'role' => 'user',
                'content' => $this->message,
                'attachment_paths' => $paths,
                'market_data_from' => $marketFrom,
                'market_data_to' => $marketTo,
                'market_data_intervals' => $marketIntervals,
                'status' => 'completed',
            ]);

            // 2. Placeholder réponse IA en attente
            $aiMessage = TradeChatMessage::query()->create([
                'trade_id' => $this->tradeId,
                'role' => 'assistant',
                'content' => '',
                'status' => 'pending',
            ]);

            ReplyChatMessageJob::dispatch($aiMessage->id);
        });

        $this->reset(['message', 'screenshots']);
        $this->marketTo = now()->format('Y-m-d\TH:i');
        unset($this->messages);

        // Scroll en bas après ajout
        $this->dispatch('chat-scroll-down');
    }

    public function recommendationMeta(string $reco): array
    {
        $map = [
            // in_position
            'hold' => ['label' => 'Tenir', 'icon' => '⏸', 'color' => 'sky'],
            'partial_close' => ['label' => 'Sortie partielle', 'icon' => '✂️', 'color' => 'amber'],
            'close' => ['label' => 'Sortir', 'icon' => '🚪', 'color' => 'red'],
            'move_sl_be' => ['label' => 'SL au BE', 'icon' => '🛡️', 'color' => 'sky'],
            'move_sl_profit' => ['label' => 'SL en profit', 'icon' => '🛡️', 'color' => 'emerald'],
            'add_to_position' => ['label' => 'Augmenter', 'icon' => '➕', 'color' => 'emerald'],
            // pre_entry
            'enter_now' => ['label' => 'Entrer maintenant', 'icon' => '🎯', 'color' => 'emerald'],
            'wait' => ['label' => 'Attendre', 'icon' => '⏳', 'color' => 'amber'],
            'abort' => ['label' => 'Abandonner', 'icon' => '❌', 'color' => 'red'],
            'adjust_plan' => ['label' => 'Ajuster', 'icon' => '🔧', 'color' => 'sky'],
        ];

        return $map[$reco] ?? ['label' => $reco, 'icon' => '·', 'color' => 'zinc'];
    }
};
?>

<div class="card overflow-hidden"
    @if ($this->hasPending) wire:poll.2s @endif
    x-data
    x-on:chat-scroll-down.window="$nextTick(() => { const el = $refs.scroll; if (el) el.scrollTop = el.scrollHeight; })">

    {{-- Header --}}
    <div class="hairline-b flex items-center justify-between bg-[var(--color-ink-2)] px-4 py-3">
        <div class="flex items-center gap-3">
            <span class="text-eyebrow-accent">COPILOTE</span>
            <span class="text-[10px] font-mono uppercase tracking-wider text-[var(--color-paper-4)]">{{ $this->messages->count() }} MSG · CTX 20</span>
        </div>
        <button type="button" wire:click="toggleExecution"
            class="pill {{ $isExecuted ? 'pill-bull' : 'pill-info' }} cursor-pointer hover:opacity-80">
            {{ $isExecuted ? '● POSITION' : '○ OBSERVING' }}
        </button>
    </div>

    {{-- Messages --}}
    <div x-ref="scroll" class="max-h-[640px] overflow-y-auto space-y-5 p-5 bg-[var(--color-ink-0)]">
        @forelse ($this->messages as $msg)
            @if ($msg->isFromUser())
                {{-- USER (right) --}}
                <div class="flex justify-end animate-fade-in">
                    <div class="max-w-[82%] bubble-user">
                        @if ($msg->content)
                            <p class="whitespace-pre-line text-sm leading-relaxed text-[var(--color-paper)]">{{ $msg->content }}</p>
                        @endif

                        @if ($msg->attachment_paths)
                            @php($cols = min(count($msg->attachment_paths), 3))
                            <div @class([
                                'grid gap-1',
                                'grid-cols-1' => $cols === 1,
                                'grid-cols-2' => $cols === 2,
                                'grid-cols-3' => $cols >= 3,
                                'mt-3' => $msg->content,
                            ])>
                                @foreach ($msg->attachment_paths as $path)
                                    <img src="{{ route('trade.followup.screenshot', ['path' => base64_encode($path)]) }}"
                                        class="hairline cursor-pointer hover:opacity-90 transition"
                                        x-on:click="window.open('{{ route('trade.followup.screenshot', ['path' => base64_encode($path)]) }}', '_blank')" />
                                @endforeach
                            </div>
                        @endif

                        @if ($msg->market_data_counts && array_sum($msg->market_data_counts ?? []) > 0)
                            <div class="mt-2 text-[10px] font-mono uppercase tracking-wider text-[var(--color-accent)]">
                                ◇ @foreach ($msg->market_data_counts as $tf => $count){{ $tf }}·{{ $count }}{{ ! $loop->last ? '  ' : '' }}@endforeach
                            </div>
                        @endif

                        <div class="mt-2 text-[10px] font-mono text-[var(--color-paper-4)] text-right">{{ $msg->created_at->format('H:i') }}</div>
                    </div>
                </div>
            @else
                {{-- ASSISTANT (left) --}}
                <div class="flex justify-start animate-fade-in">
                    <div class="max-w-[88%] flex-1">
                        <div class="flex items-center gap-2 mb-1.5 text-[10px] font-mono uppercase tracking-[0.14em] text-[var(--color-paper-4)]">
                            <span class="text-[var(--color-accent)]">▲</span>
                            <span>COPILOTE</span>
                            @if ($msg->mode === 'pre_entry')
                                <span class="text-[var(--color-info)]">· OBSERVING</span>
                            @elseif ($msg->mode === 'in_position')
                                <span class="text-[var(--color-bull)]">· POSITION</span>
                            @endif
                            <span class="ml-auto">{{ $msg->created_at->format('H:i') }}</span>
                            @if ($msg->latency_ms)<span>·</span><span>{{ number_format($msg->latency_ms / 1000, 1) }}s</span>@endif
                        </div>

                        @if ($msg->isPending())
                            <div class="bubble-ai inline-flex items-center gap-3">
                                <div class="flex gap-1">
                                    <span class="h-1.5 w-1.5 bg-[var(--color-accent)] animate-pulse-soft" style="animation-delay:0ms"></span>
                                    <span class="h-1.5 w-1.5 bg-[var(--color-accent)] animate-pulse-soft" style="animation-delay:200ms"></span>
                                    <span class="h-1.5 w-1.5 bg-[var(--color-accent)] animate-pulse-soft" style="animation-delay:400ms"></span>
                                </div>
                                <span class="text-xs text-[var(--color-paper-3)] font-mono uppercase tracking-wider">analyse en cours</span>
                            </div>
                        @elseif ($msg->status === 'failed')
                            <div class="bubble-ai" style="border-left-color: var(--color-bear);">
                                <p class="text-xs text-[var(--color-bear)]">⚠ {{ $msg->error_message ?? 'Erreur inconnue' }}</p>
                            </div>
                        @else
                            @php($reco = $msg->recommendation ? $this->recommendationMeta($msg->recommendation) : null)
                            <div class="bubble-ai">
                                <p class="whitespace-pre-line text-[15px] leading-relaxed text-[var(--color-paper)]">{{ $msg->content }}</p>

                                @if ($reco)
                                    <div class="mt-4 flex flex-wrap items-center gap-2">
                                        <span class="pill
                                            @class([
                                                'pill-bull' => $reco['color'] === 'emerald',
                                                'pill-warn' => $reco['color'] === 'amber',
                                                'pill-bear' => $reco['color'] === 'red',
                                                'pill-info' => $reco['color'] === 'sky',
                                            ])">
                                            {{ $reco['icon'] }} {{ $reco['label'] }}
                                        </span>

                                        @php($conf = $msg->structured_data['confidence'] ?? null)
                                        @if ($conf)
                                            <span class="pill
                                                @class([
                                                    'pill-bull' => $conf === 'high',
                                                    'pill-info' => $conf === 'medium',
                                                    'pill-warn' => $conf === 'low',
                                                    'pill-bear' => $conf === 'insufficient_info',
                                                ])">
                                                @switch($conf)
                                                    @case('high') Confiance haute @break
                                                    @case('medium') Confiance moy. @break
                                                    @case('low') Confiance faible @break
                                                    @case('insufficient_info') Info insuffisante @break
                                                @endswitch
                                            </span>
                                        @endif
                                    </div>
                                @endif

                                @if (! empty($msg->structured_data['missing_info']))
                                    <div class="mt-3 hairline-strong p-3" style="border-color: var(--color-warn-soft);">
                                        <div class="text-eyebrow text-[var(--color-warn)] mb-1.5">📋 Montre-moi :</div>
                                        <ul class="space-y-1 text-xs text-[var(--color-paper-2)]">
                                            @foreach ($msg->structured_data['missing_info'] as $info)
                                                <li class="flex gap-2"><span class="text-[var(--color-warn)]">→</span><span>{{ $info }}</span></li>
                                            @endforeach
                                        </ul>
                                    </div>
                                @endif

                                @if ($msg->structured_data)
                                    @php($sd = $msg->structured_data)
                                    @if (! empty($sd['suggested_entry']) || ! empty($sd['suggested_sl']) || ! empty($sd['suggested_tp']))
                                        <div class="mt-3 hairline-t pt-3 grid grid-cols-3 gap-3 text-[11px] font-mono">
                                            <div>
                                                <div class="text-[var(--color-paper-4)] uppercase tracking-wider">Entrée</div>
                                                <div class="text-[var(--color-paper)] text-base mt-0.5">{{ $sd['suggested_entry'] ?? '—' }}</div>
                                            </div>
                                            <div>
                                                <div class="text-[var(--color-bear)] uppercase tracking-wider">SL</div>
                                                <div class="text-[var(--color-bear)] text-base mt-0.5">{{ $sd['suggested_sl'] ?? '—' }}</div>
                                            </div>
                                            <div>
                                                <div class="text-[var(--color-bull)] uppercase tracking-wider">TP</div>
                                                <div class="text-[var(--color-bull)] text-base mt-0.5">{{ $sd['suggested_tp'] ?? '—' }}</div>
                                            </div>
                                        </div>
                                    @endif

                                    @if (! empty($sd['risks']) || ! empty($sd['opportunities']))
                                        <details class="mt-3 text-xs group">
                                            <summary class="cursor-pointer text-eyebrow text-[var(--color-paper-3)] hover:text-[var(--color-paper)] flex items-center gap-2">
                                                <span class="group-open:rotate-90 transition-transform">▸</span>
                                                <span>Risques · Opportunités</span>
                                            </summary>
                                            <div class="mt-2 grid grid-cols-1 gap-3 sm:grid-cols-2">
                                                @if (! empty($sd['risks']))
                                                    <div>
                                                        <div class="text-eyebrow text-[var(--color-bear)] mb-1.5">▼ Risques</div>
                                                        <ul class="space-y-1 text-xs text-[var(--color-paper-2)]">
                                                            @foreach ($sd['risks'] as $r)<li>· {{ $r }}</li>@endforeach
                                                        </ul>
                                                    </div>
                                                @endif
                                                @if (! empty($sd['opportunities']))
                                                    <div>
                                                        <div class="text-eyebrow text-[var(--color-bull)] mb-1.5">▲ Opportunités</div>
                                                        <ul class="space-y-1 text-xs text-[var(--color-paper-2)]">
                                                            @foreach ($sd['opportunities'] as $o)<li>· {{ $o }}</li>@endforeach
                                                        </ul>
                                                    </div>
                                                @endif
                                            </div>
                                        </details>
                                    @endif
                                @endif
                            </div>
                        @endif
                    </div>
                </div>
            @endif
        @empty
            <div class="text-center py-12">
                <div class="text-eyebrow mb-2">VOID</div>
                <p class="font-display text-lg italic text-[var(--color-paper-3)]">Le silence avant le marché.</p>
                <p class="mt-2 text-xs text-[var(--color-paper-4)]">Envoie une mise à jour pour démarrer la conversation.</p>
            </div>
        @endforelse
    </div>

    {{-- Composer --}}
    <div class="hairline-t bg-[var(--color-ink-1)] p-3 sm:p-4">
        <form wire:submit="send" class="space-y-3">
            <textarea wire:model="message" rows="2"
                placeholder="Écris ton message au copilote…"
                class="field text-[15px] leading-relaxed resize-none"
                x-on:keydown.enter.cmd="$wire.send()" x-on:keydown.enter.ctrl="$wire.send()"></textarea>

            <div class="flex flex-wrap items-center gap-2">
                <label class="cursor-pointer">
                    <input type="file" multiple accept="image/*" wire:model="screenshots" class="hidden" />
                    <span class="pill cursor-pointer hover:border-[var(--color-paper-3)] text-[var(--color-paper-3)]">
                        ◇ Images @if (count($screenshots) > 0)<span class="text-[var(--color-bull)]">·{{ count($screenshots) }}</span>@endif
                    </span>
                </label>

                <label class="cursor-pointer">
                    <input type="checkbox" wire:model.live="includeMarketData" class="peer sr-only" />
                    <span class="pill cursor-pointer text-[var(--color-paper-3)] hover:border-[var(--color-paper-2)]
                        peer-checked:border-[var(--color-accent)] peer-checked:text-[var(--color-accent)] peer-checked:bg-[var(--color-accent-soft)]">
                        ◆ Bougies
                    </span>
                </label>

                <div class="flex-1"></div>

                <button type="submit" wire:loading.attr="disabled" wire:loading.class="opacity-50" class="btn btn-primary text-xs">
                    <span wire:loading.remove>Envoyer →</span>
                    <span wire:loading>...</span>
                </button>
            </div>

            @if ($includeMarketData)
                <div class="hairline-t pt-3 space-y-3 animate-fade-in">
                    <div class="grid grid-cols-2 gap-2">
                        <div>
                            <label class="text-eyebrow mb-1 block">De</label>
                            <input type="datetime-local" wire:model="marketFrom" class="field field-mono text-xs py-1.5" />
                        </div>
                        <div>
                            <label class="text-eyebrow mb-1 block">À</label>
                            <input type="datetime-local" wire:model="marketTo" class="field field-mono text-xs py-1.5" />
                        </div>
                    </div>
                    <div class="flex flex-wrap gap-1">
                        @foreach (['D1', 'H4', 'H1', 'M30', 'M15', 'M5', 'M1'] as $tf)
                            <label class="cursor-pointer">
                                <input type="checkbox" value="{{ $tf }}" wire:model.live="marketIntervals" class="peer sr-only" />
                                <span class="block px-2.5 py-1 text-[10px] font-mono font-semibold uppercase tracking-wider hairline transition-all
                                    text-[var(--color-paper-3)] hover:text-[var(--color-paper)]
                                    peer-checked:border-[var(--color-accent)] peer-checked:bg-[var(--color-accent-soft)] peer-checked:text-[var(--color-accent)]">
                                    {{ $tf }}
                                </span>
                            </label>
                        @endforeach
                    </div>
                </div>
            @endif

            @if (count($screenshots) > 0)
                <div class="grid grid-cols-3 sm:grid-cols-5 gap-1.5">
                    @foreach ($screenshots as $sc)
                        <img src="{{ $sc->temporaryUrl() }}" class="hairline aspect-square object-cover" />
                    @endforeach
                </div>
            @endif
        </form>
    </div>
</div>
