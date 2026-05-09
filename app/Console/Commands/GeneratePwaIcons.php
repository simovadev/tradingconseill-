<?php

namespace App\Console\Commands;

use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('trading:generate-pwa-icons')]
#[Description('Génère les icônes PNG PWA à toutes les tailles requises (depuis dessin GD natif).')]
class GeneratePwaIcons extends Command
{
    public function handle(): int
    {
        $sizes = [72, 96, 128, 144, 152, 167, 180, 192, 256, 384, 512];
        $outDir = public_path('icons');

        if (! is_dir($outDir)) {
            mkdir($outDir, 0755, true);
        }

        foreach ($sizes as $size) {
            $img = $this->renderIcon($size);
            $path = "{$outDir}/icon-{$size}.png";
            imagepng($img, $path, 9);
            imagedestroy($img);
            $this->line("  ✓ icon-{$size}.png");
        }

        // Maskable (avec safe area)
        foreach ([192, 512] as $size) {
            $img = $this->renderIcon($size, maskable: true);
            $path = "{$outDir}/icon-maskable-{$size}.png";
            imagepng($img, $path, 9);
            imagedestroy($img);
            $this->line("  ✓ icon-maskable-{$size}.png");
        }

        $this->info('✅ '.(count($sizes) + 2).' icônes générées dans public/icons/');

        return self::SUCCESS;
    }

    private function renderIcon(int $size, bool $maskable = false): \GdImage
    {
        $img = imagecreatetruecolor($size, $size);
        imagesavealpha($img, true);

        $ink = imagecolorallocate($img, 10, 10, 10);
        $accent = imagecolorallocate($img, 245, 179, 1);

        // Background ink
        imagefilledrectangle($img, 0, 0, $size, $size, $ink);

        // Accent square (avec safe area si maskable)
        $padding = $maskable ? (int) ($size * 0.18) : (int) ($size * 0.12);
        imagefilledrectangle($img, $padding, $padding, $size - $padding, $size - $padding, $accent);

        // Texte "TC" centré
        $fontSize = (int) ($size * 0.42);
        $text = 'TC';

        // GD built-in fonts (5) — pas de TTF pour rester portable
        // On utilise une approche par tracé manuel pour avoir un T+C lisible
        $this->drawTC($img, $size, $padding, $ink);

        // Underline
        $lineY = (int) ($size * 0.74);
        $lineX1 = (int) ($size * 0.235);
        $lineX2 = (int) ($size * 0.765);
        imagesetthickness($img, max(1, (int) ($size / 80)));
        imageline($img, $lineX1, $lineY, $lineX2, $lineY, $ink);

        // 2 dots
        $dotR = max(1, (int) ($size / 40));
        imagefilledellipse($img, (int) ($size * 0.39), $lineY, $dotR * 2, $dotR * 2, $ink);
        imagefilledellipse($img, (int) ($size * 0.61), $lineY, $dotR * 2, $dotR * 2, $ink);

        return $img;
    }

    private function drawTC(\GdImage $img, int $size, int $padding, int $color): void
    {
        // T (gauche) — barre horizontale + verticale
        $tLeft = (int) ($size * 0.20);
        $tRight = (int) ($size * 0.45);
        $tTop = (int) ($size * 0.30);
        $tBarThickness = (int) ($size * 0.05);
        $tStemWidth = (int) ($size * 0.05);

        // Barre haute du T
        imagefilledrectangle($img, $tLeft, $tTop, $tRight, $tTop + $tBarThickness, $color);
        // Tige du T
        $tStemLeft = (int) (($tLeft + $tRight) / 2 - $tStemWidth / 2);
        imagefilledrectangle($img, $tStemLeft, $tTop, $tStemLeft + $tStemWidth, (int) ($size * 0.62), $color);

        // C (droite) — arc
        $cCx = (int) ($size * 0.66);
        $cCy = (int) ($size * 0.46);
        $cR = (int) ($size * 0.11);
        $cThickness = max(2, (int) ($size * 0.05));

        imagesetthickness($img, $cThickness);
        // Arc ouvert à droite (de 50° à 310° en sens horaire)
        imagearc($img, $cCx, $cCy, $cR * 2, $cR * 2, 50, 310, $color);

        // Épaissir l'arc en dessinant plusieurs cercles concentriques
        for ($t = 1; $t <= $cThickness; $t++) {
            imagearc($img, $cCx, $cCy, $cR * 2 - $t, $cR * 2 - $t, 50, 310, $color);
            imagearc($img, $cCx, $cCy, $cR * 2 + $t, $cR * 2 + $t, 50, 310, $color);
        }
    }
}
