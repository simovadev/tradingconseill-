<?php

namespace App\Services\Trading;

/**
 * Parser JSON robuste pour les réponses LLM :
 * - JSON pur
 * - JSON enrobé de markdown (```json ... ```)
 * - JSON entouré de texte
 * - JSON tronqué (auto-repair des accolades/strings)
 */
class JsonExtractor
{
    public function extract(string $text): ?array
    {
        $text = trim($text);

        if ($text === '') {
            return null;
        }

        $decoded = json_decode($text, true);
        if (json_last_error() === JSON_ERROR_NONE && \is_array($decoded)) {
            return $decoded;
        }

        $clean = preg_replace('/^```(?:json)?\s*/i', '', $text);
        $clean = preg_replace('/\s*```$/', '', (string) $clean);
        $decoded = json_decode((string) $clean, true);
        if (json_last_error() === JSON_ERROR_NONE && \is_array($decoded)) {
            return $decoded;
        }

        if (preg_match('/\{[\s\S]*\}/', $text, $m)) {
            $decoded = json_decode($m[0], true);
            if (json_last_error() === JSON_ERROR_NONE && \is_array($decoded)) {
                return $decoded;
            }
        }

        if (str_starts_with($text, '{')) {
            $repaired = $this->repairTruncated($text);
            if ($repaired !== null) {
                $decoded = json_decode($repaired, true);
                if (json_last_error() === JSON_ERROR_NONE && \is_array($decoded)) {
                    return $decoded;
                }
            }
        }

        return null;
    }

    private function repairTruncated(string $text): ?string
    {
        $text = rtrim(trim($text), ",\n\r\t ");

        if (str_ends_with($text, '\\')) {
            $text = substr($text, 0, -1);
        }

        $inString = false;
        $escape = false;
        for ($i = 0, $len = \strlen($text); $i < $len; $i++) {
            $ch = $text[$i];
            if ($escape) { $escape = false; continue; }
            if ($ch === '\\') { $escape = true; continue; }
            if ($ch === '"') { $inString = ! $inString; }
        }
        if ($inString) {
            $text .= '"';
        }

        $stack = [];
        $inString = false;
        $escape = false;
        for ($i = 0, $len = \strlen($text); $i < $len; $i++) {
            $ch = $text[$i];
            if ($escape) { $escape = false; continue; }
            if ($ch === '\\') { $escape = true; continue; }
            if ($ch === '"') { $inString = ! $inString; continue; }
            if ($inString) { continue; }
            if ($ch === '{' || $ch === '[') {
                $stack[] = $ch === '{' ? '}' : ']';
            } elseif ($ch === '}' || $ch === ']') {
                array_pop($stack);
            }
        }

        while (! empty($stack)) {
            $text .= array_pop($stack);
        }

        return $text;
    }
}
