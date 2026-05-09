<?php

namespace App\Services\Trading;

use App\Models\TradeExample;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class ExamplesLoader
{
    public const SEED_ROOT = 'examples/exemple';

    public const DISK = 'trading';

    public function loadAllActive(): Collection
    {
        return TradeExample::query()->active()->orderBy('id')->get();
    }

    public function loadByCategory(string $category): Collection
    {
        return TradeExample::query()
            ->active()
            ->where('category', $category)
            ->orderBy('id')
            ->get();
    }

    public function seedFromDisk(): array
    {
        $disk = Storage::disk(self::DISK);
        $rootRel = self::SEED_ROOT;

        if (! $disk->exists($rootRel)) {
            return ['created' => 0, 'skipped' => 0, 'message' => "Dossier {$rootRel} introuvable sur disk ".self::DISK];
        }

        $created = 0;
        $skipped = 0;

        foreach ($disk->directories($rootRel) as $dirRel) {
            $folderName = basename($dirRel);
            $slug = Str::slug($folderName);
            [$category, $title] = $this->categorizeFolder($folderName);

            $note = $this->loadNote($disk, $dirRel);
            $images = $this->collectImages($disk, $dirRel);

            if (empty($images)) {
                $skipped++;

                continue;
            }

            TradeExample::query()->updateOrCreate(
                ['slug' => $slug],
                [
                    'category' => $category,
                    'title' => $title,
                    'annotation' => $note['annotation'] ?? '(pas de note)',
                    'lesson' => $note['lesson'] ?? null,
                    'rules_respected' => $note['rules_respected'] ?? null,
                    'rules_violated' => $note['rules_violated'] ?? null,
                    'image_paths' => $images,
                    'is_seed' => true,
                    'active' => true,
                ]
            );

            $created++;
        }

        return [
            'created' => $created,
            'skipped' => $skipped,
            'total' => $created + $skipped,
        ];
    }

    /**
     * @return array{0:string,1:string} [category, title]
     */
    private function categorizeFolder(string $folderName): array
    {
        $upper = strtoupper($folderName);

        if (str_contains($upper, 'INV')) {
            return ['invalid', $folderName];
        }

        if (str_ends_with($upper, 'V') || str_contains($upper, '_V')) {
            return ['valid', $folderName];
        }

        return ['pedagogical', $folderName];
    }

    private function loadNote($disk, string $dirRel): array
    {
        $notePath = $dirRel.'/note.txt';

        if (! $disk->exists($notePath)) {
            return [];
        }

        $content = (string) $disk->get($notePath);

        return [
            'annotation' => trim($content),
        ];
    }

    private function collectImages($disk, string $dirRel): array
    {
        return collect($disk->files($dirRel))
            ->filter(function (string $file) {
                $ext = strtolower(pathinfo($file, PATHINFO_EXTENSION));

                return \in_array($ext, ['png', 'jpg', 'jpeg', 'webp'], true);
            })
            ->values()
            ->all();
    }
}
