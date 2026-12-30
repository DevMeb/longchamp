<?php

namespace App\Hotel\Services;

use App\Hotel\Enums\InspectionElement;
use App\Hotel\Enums\InvoiceKind;
use App\Hotel\Models\Inspection;
use App\Hotel\Models\InspectionItem;
use App\Hotel\Models\Invoice;

/**
 * Ce qui a changé entre l'entrée et la sortie d'une chambre : clés et badges pas rendus, éléments en moins bon état.
 * Sans état des lieux d'entrée, rien ne se compare : tout ce qui est abîmé à la sortie est montré, avec un avertissement.
 */
class ExitDifferences
{
    /**
     * « facturer » : proposé à la facture divers. L'usure se montre, sans être proposée ; ce qui est déjà sur une
     * facture divers de ce séjour non plus (« facture » : son numéro).
     *
     * @return list<array{code: string, titre: string, quantite: int, texte: string, facturer: bool, facture: string|null}>
     */
    public function of(Inspection $exit): array
    {
        $entry = $exit->entry();
        $ecarts = [];
        foreach ([[ExtraCharges::CLE, 'Clé', $entry?->keys_count, $exit->keys_count], [ExtraCharges::BADGE, 'Badge', $entry?->badges_count, $exit->badges_count]] as [$code, $titre, $remis, $rendus]) {
            $manque = (int) $remis - (int) $rendus;
            if ($remis !== null && $manque > 0) {
                $ecarts[] = ['code' => $code, 'titre' => $titre, 'quantite' => $manque, 'texte' => $manque > 1 ? "{$manque} pas rendus sur {$remis}" : "un manque sur {$remis}", 'facturer' => true];
            }
        }

        $avant = $entry === null ? [] : $entry->items->keyBy(fn (InspectionItem $item): string => $item->element->value)->all();
        foreach ($exit->items as $item) {
            $etatEntree = ($avant[$item->element->value] ?? null)?->state;
            if ($item->state->severity() <= ($etatEntree?->severity() ?? 0)) {
                continue;
            }
            $ecarts[] = [
                'code' => $item->element->value,
                'titre' => $item->element === InspectionElement::Other && filled($item->note) ? (string) $item->note : $item->label,
                'quantite' => 1,
                'texte' => ($etatEntree === null ? '' : $etatEntree->label().' → ').$item->state->label().($item->element !== InspectionElement::Other && filled($item->note) ? " · {$item->note}" : ''),
                'facturer' => $item->state->isDamage(),
            ];
        }

        $factures = $this->billed($exit);

        return array_map(function (array $ecart) use ($factures): array {
            $deja = $factures[$ecart['code']] ?? null;
            $reste = $ecart['quantite'] - ($deja['quantite'] ?? 0);

            return [...$ecart, 'quantite' => max(1, $reste), 'facturer' => $ecart['facturer'] && $reste > 0, 'facture' => $deja['numero'] ?? null];
        }, $ecarts);
    }

    /** @return array<string, array{quantite: int, numero: string}> Éléments déjà sur une facture divers valable du séjour */
    private function billed(Inspection $exit): array
    {
        $deja = [];
        $factures = Invoice::query()->with('lines')->where('stay_id', $exit->occupation->stay_id)->where('kind', InvoiceKind::Extra)->whereNull('cancelled_at')->orderBy('id')->get();
        foreach ($factures as $facture) {
            foreach ($facture->lines->whereNotNull('element') as $ligne) {
                $deja[$ligne->element] = ['quantite' => ($deja[$ligne->element]['quantite'] ?? 0) + (int) $ligne->quantity, 'numero' => $facture->number];
            }
        }

        return $deja;
    }
}
