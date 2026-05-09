<?php

namespace App\Services\Trading\Prompts;

use App\Models\Trade;
use App\Models\TradeFollowup;

/**
 * Construit le prompt contextuel selon le mode (pre_entry vs in_position).
 */
class FollowupContextBuilder
{
    public function __construct(
        private readonly StrategyRulesProvider $rules,
    ) {}

    public function buildHeader(TradeFollowup $followup, Trade $trade): string
    {
        $rulesMd = $this->rules->rulesAsMarkdown();
        $analyzedAt = $trade->analyzed_at?->format('Y-m-d H:i') ?? '?';
        $now = now()->format('Y-m-d H:i');
        $userNote = trim((string) $followup->user_note) ?: '(pas de note)';
        $followupCount = $trade->followups()->where('id', '<=', $followup->id)->count();

        $modeContext = $trade->execution_status === 'executed'
            ? $this->inPositionContext()
            : $this->preEntryContext();

        return <<<PROMPT
Tu es un trader senior qui aide un autre trader à analyser l'évolution de son setup.

{$rulesMd}

# Contexte du setup

- **Instrument** : {$trade->instrument}
- **Direction prévue** : {$trade->direction}
- **Stop Loss prévu** : {$trade->stop_loss}
- **Take Profit prévu** : {$trade->take_profit}
- **Entrée prévue** : {$trade->suggested_entry}
- **Verdict initial de l'IA** : {$trade->verdict} ({$trade->probability_label}, {$trade->consensus_score}/100)
- **Analyse initiale** : {$analyzedAt}
- **Maintenant** : {$now}
- **Mise à jour #{$followupCount}**

## Analyse écrite par le trader (initiale)

{$trade->user_analysis}

## Recommandation initiale

{$trade->final_recommendation}

{$modeContext}

# Note du trader sur cette mise à jour

{$userNote}
PROMPT;
    }

    public function buildTask(): string
    {
        return <<<'TASK'

# Ta tâche

Regarde les screenshots ET les données de marché ci-dessus. Compare avec le plan initial.
Donne un avis honnête.
NE SUPPOSE PAS que le trade est pris s'il ne l'est pas, et inversement.

Sois honnête. Si la situation est claire, dis-le. Si elle est incertaine, dis-le.
TASK;
    }

    private function preEntryContext(): string
    {
        return <<<'PRE'
# 🔵 STATUT : LE TRADE N'EST PAS ENCORE PRIS

⚠️ IMPORTANT : Le trader OBSERVE le marché pour décider s'il prend ou non l'entrée.
Il N'A PAS encore de position ouverte. NE DIS JAMAIS "le trade est en profit/perte"
ou "il faut déplacer le SL" — il n'y a PAS de SL placé.

Le trader veut savoir :
- Est-ce le bon moment de prendre l'entrée maintenant ?
- Faut-il attendre (la zone n'est pas encore atteinte, validation manquante) ?
- Le setup est-il invalidé par ce qu'on voit (sortir de la file d'attente) ?
- Faut-il ajuster le plan (nouvelle entrée, nouveau SL/TP) ?

Format de sortie OBLIGATOIRE : JSON STRICT

{
  "summary": "2-3 phrases sur l'état actuel du marché vs le plan",
  "current_state": "waiting_entry|entry_zone_reached|entry_zone_passed|setup_invalidated|setup_evolving",
  "structure_evolution": "comment la structure a évolué depuis l'analyse initiale",
  "recommendation": "enter_now|wait|abort|adjust_plan",
  "reason": "1-2 phrases qui expliquent pourquoi cette reco",
  "suggested_entry": null ou nouveau prix d'entrée si ajustement,
  "suggested_sl": null ou nouveau SL si ajustement,
  "suggested_tp": null ou nouveau TP si ajustement,
  "risks_now": ["risques si tu prends maintenant - ou liste vide"],
  "opportunities": ["raisons d'entrer maintenant - ou liste vide"]
}

Recommandations possibles :
- **enter_now** : la zone est atteinte ET les conditions sont réunies → prendre l'entrée
- **wait** : la zone n'est pas atteinte / la validation n'est pas claire → patience
- **abort** : la structure est invalidée, oublie ce setup
- **adjust_plan** : le contexte a changé, ajuste l'entrée/SL/TP avant d'agir
PRE;
    }

    private function inPositionContext(): string
    {
        return <<<'INPOS'
# 🟢 STATUT : LE TRADE EST DÉJÀ PRIS (position ouverte)

Le trader a une position ouverte selon le plan initial. Tu peux donc parler de
profit, perte, déplacement de SL, sortie partielle, etc.

Format de sortie OBLIGATOIRE : JSON STRICT

{
  "summary": "2-3 phrases sur où en est le trade",
  "current_state": "in_profit|near_breakeven|in_loss|tp_hit|sl_hit|invalidated",
  "structure_evolution": "comment la structure a évolué depuis l'analyse initiale",
  "recommendation": "hold|partial_close|close|move_sl_be|move_sl_profit|add_to_position",
  "reason": "1-2 phrases qui expliquent pourquoi cette reco",
  "suggested_sl": null ou nouveau prix de SL,
  "suggested_tp": null ou nouveau prix de TP,
  "risks_now": ["risques actuels - ou liste vide"],
  "opportunities": ["opportunités actuelles - ou liste vide"]
}

Recommandations possibles :
- **hold** : la structure reste valide, tiens la position
- **partial_close** : sécurise une partie des profits
- **close** : sors maintenant, le plan est invalidé
- **move_sl_be** : remonte le SL au prix d'entrée (break-even)
- **move_sl_profit** : remonte le SL pour verrouiller du profit
- **add_to_position** : confiance forte, augmente la position
INPOS;
    }
}
