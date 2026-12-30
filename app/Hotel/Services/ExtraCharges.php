<?php

namespace App\Hotel\Services;

use App\Hotel\Enums\InspectionDirection;
use App\Hotel\Enums\InspectionElement;
use App\Hotel\Enums\InvoiceKind;
use App\Hotel\Models\Inspection;
use App\Hotel\Models\InspectionItem;
use App\Hotel\Models\InvoiceLine;
use App\Hotel\Models\Stay;
use App\Hotel\Models\StayRoom;

/** Ce qu'une facture divers peut facturer : clé, badge, puis les éléments de l'état des lieux de sa chambre. */
class ExtraCharges
{
    public function __construct(private readonly ExitDifferences $differences) {}

    public const string CLE = 'cle';

    public const string BADGE = 'badge';

    /** Sans état des lieux, on ne sait pas combien ont été remis. */
    private const int MAXIMUM = 10;

    /**
     * « entree » : son état à l'entrée, pour ne pas facturer ce qui était déjà abîmé. « maximum » : 1, sauf clés et
     * badges, limités à ce qui a été remis.
     *
     * @return list<array{code: string, titre: string, maximum: int, entree: string|null, prix_cents: int|null, sortie: array{texte: string, quantite: int, facturer: bool, facture: string|null, titre: string}|null}>
     */
    public function options(Stay $stay): array
    {
        $ecarts = array_column($this->exitDifferences($stay), null, 'code');
        $occupation = $stay->occupations()->with('room')->orderByDesc('from_date')->orderByDesc('id')->first();
        $inspection = $this->inspection($stay);
        $entree = $inspection === null ? [] : $inspection->items->mapWithKeys(fn (InspectionItem $item): array => [
            $item->element->value => $item->state->label().(filled($item->note) ? ' · '.$item->note : ''),
        ])->all();
        $remis = fn (?int $nombre): int => $nombre ?? self::MAXIMUM;

        $options = [
            ['code' => self::CLE, 'titre' => 'Clé', 'maximum' => $remis($inspection?->keys_count), 'entree' => null],
            ['code' => self::BADGE, 'titre' => 'Badge', 'maximum' => $remis($inspection?->badges_count), 'entree' => null],
        ];
        foreach ($occupation === null ? [] : InspectionElement::for($occupation->room) as $element) {
            $options[] = ['code' => $element->value, 'titre' => $element->label(), 'maximum' => 1, 'entree' => $entree[$element->value] ?? null];
        }
        $prix = $this->lastPrices();

        return array_values(array_map(
            fn (array $option): array => [
                ...$option,
                'prix_cents' => $prix[$option['code']] ?? null,
                'sortie' => isset($ecarts[$option['code']]) ? array_intersect_key($ecarts[$option['code']], ['texte' => 1, 'quantite' => 1, 'facturer' => 1, 'facture' => 1, 'titre' => 1]) : null,
            ],
            array_filter($options, fn (array $option): bool => $option['maximum'] > 0),
        ));
    }

    /** Texte de la ligne sur la facture. $libre : ce que le patron a écrit pour « Autre ». */
    public static function label(string $code, ?string $libre): string
    {
        return match (true) {
            $code === self::CLE => 'Clé perdue',
            $code === self::BADGE => 'Badge perdu',
            $code === InspectionElement::Other->value => trim((string) $libre),
            default => 'Remise en état : '.InspectionElement::from($code)->label(),
        };
    }

    /** Dernier état des lieux de sortie terminé : ses constats préremplissent la facture. */
    public function exit(Stay $stay): ?Inspection
    {
        return $this->inspection($stay, InspectionDirection::Exit);
    }

    /** @return list<array{code: string, titre: string, quantite: int, texte: string, facturer: bool, facture: string|null}> */
    private function exitDifferences(Stay $stay): array
    {
        $sortie = $this->exit($stay);

        return $sortie === null ? [] : $this->differences->of($sortie);
    }

    /** Dernier état des lieux terminé de ce séjour, même après un changement de chambre. */
    private function inspection(Stay $stay, InspectionDirection $direction = InspectionDirection::Entry): ?Inspection
    {
        return $stay->occupations()->with(['inspections' => fn ($query) => $query->where('direction', $direction)->whereNull('cancelled_at')->whereNotNull('closed_at')->with('items.photos')])
            ->orderByDesc('from_date')->orderByDesc('id')->get()
            ->flatMap(fn (StayRoom $ligne) => $ligne->inspections)->first();
    }

    /** @return array<string, int> Dernier prix facturé pour chaque élément, tous locataires confondus */
    private function lastPrices(): array
    {
        return InvoiceLine::query()->join('hotel_invoices', 'hotel_invoices.id', '=', 'hotel_invoice_lines.invoice_id')
            ->where('hotel_invoices.kind', InvoiceKind::Extra)->whereNull('hotel_invoices.cancelled_at')
            ->whereNotNull('hotel_invoice_lines.element')->where('hotel_invoice_lines.element', '!=', InspectionElement::Other->value)
            ->orderBy('hotel_invoice_lines.id')->pluck('hotel_invoice_lines.unit_price_cents', 'hotel_invoice_lines.element')
            ->map(fn (mixed $prix): int => (int) $prix)->all();
    }
}
