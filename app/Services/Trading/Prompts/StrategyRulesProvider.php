<?php

namespace App\Services\Trading\Prompts;

class StrategyRulesProvider
{
    /**
     * Les 8 règles ICT/SMC du user.
     *
     * @return array<int, array{id:int, name:string, priority:string, description:string}>
     */
    public function rules(): array
    {
        return [
            [
                'id' => 1,
                'name' => 'Liquidité obligatoire',
                'priority' => 'critical',
                'description' => 'Identifier un pool de liquidité (equal lows/highs, swing points). Le prix DOIT l\'avoir prise AVANT toute entrée. Sans sweep confirmé = REJECT automatique.',
            ],
            [
                'id' => 2,
                'name' => 'OB vs Breaker Block',
                'priority' => 'high',
                'description' => 'Order Block normal = zone avant un mouvement impulsif. Si l\'OB est cassé par le prix → devient Breaker Block. Les deux sont tradables MAIS le BB a plus de probabilité.',
            ],
            [
                'id' => 3,
                'name' => 'Validation par cassure de structure',
                'priority' => 'critical',
                'description' => 'BOS (Break of Structure) ou MSS (Market Structure Shift) après la prise de liquidité. Cassure DOIT être dans le sens du trade. Sans confirmation = REJECT.',
            ],
            [
                'id' => 4,
                'name' => 'Entrée aux 50% / 2ème retour',
                'priority' => 'high',
                'description' => 'NE JAMAIS entrer au premier touch. Attendre le retour aux 50% de l\'OB/BB. 2ème retour sur la zone = entrée optimale. Le corp de bougie au-dessus/en-dessous de l\'OB est le signal de validation.',
            ],
            [
                'id' => 5,
                'name' => 'Target',
                'priority' => 'high',
                'description' => 'Toujours vers la liquidité opposée visible. RR minimum = 2 (souvent 4-5 RR sur les setups mèche).',
            ],
            [
                'id' => 6,
                'name' => 'Mèche = Order Block',
                'priority' => 'high',
                'description' => 'Grande mèche vers le haut = OB BAISSIER (vente). Grande mèche vers le bas = OB HAUSSIER (achat). La mèche EST la prise de liquidité elle-même. Retour dans la zone de la mèche → entrée potentielle.',
            ],
            [
                'id' => 7,
                'name' => 'Conditions de rejet automatique',
                'priority' => 'critical',
                'description' => 'Liquidité pas prise / Pas de BOS-MSS / 1er touch seulement / Pas de target clair / RR < 2.',
            ],
            [
                'id' => 8,
                'name' => 'Analyse top-down pondérée par la force du contexte HTF',
                'priority' => 'critical',
                'description' => "Analyser TOUJOURS H1 → M15 → M1 (jamais l'inverse). Le verdict dépend de la force du H1 :\n".
                    "- H1 contradictoire avec direction du trade → REJECT absolu (peu importe la qualité M1).\n".
                    "- H1 fortement aligné (OB H1 + Breaker Block H1 dans le même sens) :\n".
                    "    • Setup M1 propre → entrée optimale.\n".
                    "    • Pas de retour M1 propre → entrée acceptable dès la sortie de zone H1 (le H1 fort compense).\n".
                    "- H1 modérément aligné (juste OB H1, pas de BB) → exiger setup M1 propre.\n".
                    "- H1 incertain → exiger setup M1 textbook strict.",
            ],
        ];
    }

    public function rulesAsMarkdown(): string
    {
        return <<<MD
# Comment ce trader pense (contexte ICT/SMC)

Voici les principes de la méthode du trader. Ce ne sont PAS des règles strictes
à cocher en checklist — ce sont des éléments de SA grille de lecture pour t'aider
à comprendre ce qu'il regarde et pourquoi.

Un trade peut être valide même si tous ces éléments ne sont pas parfaitement réunis,
et il peut être mauvais même s'ils le sont. Utilise ces principes comme **culture**
pour interpréter le trade, pas comme un formulaire à remplir.

## Concepts utilisés par le trader

**Liquidité** : il identifie les pools de liquidité (equal highs/lows, swing points).
Un sweep de cette liquidité est généralement le déclencheur d'un setup.
Pas de sweep visible = setup affaibli mais pas forcément invalide selon le contexte.

**Order Block (OB)** : zone avant un mouvement impulsif. Quand le prix y revient,
c'est une opportunité d'entrée potentielle.

**Breaker Block (BB)** : un OB qui a été cassé devient BB. Statistiquement plus
probabilisant qu'un simple OB.

**BOS / MSS** : cassures de structure qui confirment un retournement ou une
continuation. Le trader cherche ces confirmations après un sweep.

**Mèche = OB potentiel** : une grande mèche peut elle-même être l'OB.
Mèche vers le haut = OB baissier potentiel (rejet du prix).
Mèche vers le bas = OB haussier potentiel.

**Entrée au 50% / 2ème retour** : sa préférence est d'attendre le retour aux 50%
de la zone, voire un 2ème retour pour plus de confirmation. Mais une entrée au 1er
retour reste valable si la validation par corp de bougie est claire.

**Top-down (lecture multi-timeframe)** : il lit toujours le HTF d'abord (H1) pour
déterminer le bias macro, puis descend (M15, M1) pour l'exécution. Si le HTF est
contradictoire avec la direction du trade, c'est un signal d'alerte fort. Mais
plus le HTF confirme (OB H1 + BB H1 alignés), plus il peut être souple sur la
qualité du setup M1.

**Target** : généralement vers la liquidité opposée visible. RR ≥ 2 idéalement,
parfois 4-5 sur les setups de retournement par mèche.

## Le piège classique (à connaître)

Setup visuellement parfait avec OB et corp de bougie qui semble valider, MAIS
**aucune liquidité n'a été prise avant**. Ce piège attrape souvent les débutants
qui regardent le visuel sans vérifier l'ordre des événements (sweep AVANT le mouvement).

## Comment juger un trade

Tu n'es pas un formulaire qui coche des cases. Tu es un trader expérimenté qui :
1. Comprend ce que le trader essaie de faire
2. Regarde si l'ensemble de l'image fait sens
3. Pèse les forces et les faiblesses du setup
4. Donne un avis nuancé et honnête

Un setup peut avoir 2-3 "principes parfaitement respectés" et être un bon trade.
Un setup peut avoir tous les principes alignés mais être mal placé dans le contexte.
Utilise ton jugement.
MD;
    }
}
