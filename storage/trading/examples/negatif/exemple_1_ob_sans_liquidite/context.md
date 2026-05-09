---
type: NEGATIF
verdict: TRADE INVALIDE — REJECT
direction: LONG (raté)
---

# Exemple 1 — OB Valide Visuellement MAIS Liquidité Non Prise

## Ce que tu vois sur les images
- OB visuellement correct (zone rose)
- Corps de bougie semble valider l'OB
- Prix revient sur l'OB
- MAIS : la liquidité côté bas n'a jamais été prise
- Résultat : SL touché

## Pourquoi ce trade est INVALIDE
❌ Liquidité jamais prise avant l'entrée
❌ Pas de sweep confirmé
❌ OB non validé malgré l'apparence correcte

## Règle violée
RÈGLE 1 (FONDAMENTALE) : Sans sweep de liquidité = REJECT automatique
                          Peu importe si l'OB semble parfait visuellement
                          Peu importe si le corps de bougie valide
                          SANS SWEEP = PAS DE TRADE, TOUJOURS

## Piège classique
Le setup semble identique à un trade valide
La seule différence = pas de sweep
→ C'est suffisant pour tout rejeter
→ Ne jamais forcer un trade sans liquidité prise

## Règles violées
R1 — Liquidité non prise → REJECT immédiat
