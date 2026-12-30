<?php

namespace App\Hotel\Services;

use App\Documents\Actions\ArchivePdf;
use App\Documents\Models\Document;
use App\Hotel\Enums\InspectionDirection;
use App\Hotel\Enums\InspectionElement;
use App\Hotel\Enums\InvoiceKind;
use App\Hotel\Enums\PayerKind;
use App\Hotel\Enums\PaymentMethod;
use App\Hotel\Models\Contract;
use App\Hotel\Models\Deposit;
use App\Hotel\Models\Inspection;
use App\Hotel\Models\InspectionItem;
use App\Hotel\Models\Invoice;
use App\Hotel\Models\InvoiceLine;
use App\Hotel\Models\Payment;
use App\Hotel\Models\PaymentAllocation;
use App\Hotel\Models\Stay;
use App\Hotel\Models\StayRoom;
use App\Money\Money;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use LogicException;
use NumberFormatter;

/**
 * PDF de l'hôtel. Le contenu imprimé est figé à l'émission (print_data, dans la transaction) : un worker en
 * retard, un paiement ou une annulation arrivés entre-temps n'y changent rien. Le premier appel fabrique et
 * archive le PDF ; les suivants rendent le document archivé.
 */
class HotelDocuments
{
    public function __construct(
        private readonly ArchivePdf $archivePdf,
        private readonly ContractDirectory $contracts,
    ) {}

    public function invoice(Invoice $invoice): Document
    {
        return Cache::lock("pdf.facture-{$invoice->id}", 60)->block(20, function () use ($invoice): Document {
            $donnees = $invoice->refresh()->print_data ?? throw new LogicException("Facture {$invoice->id} sans contenu à imprimer.");

            return $invoice->documents()->where('version', $donnees['version'])->first()
                ?? $this->archivePdf->handle($invoice, 'facture', $invoice->number, (int) $donnees['version'], 'pdf.facture', [...$donnees, 'images' => $this->invoicePhotos($donnees['photos'] ?? [])]);
        });
    }

    /**
     * @param  list<int>  $ids
     * @return list<string>
     */
    private function invoicePhotos(array $ids): array
    {
        return array_map(fn (int $id): string => $this->thumbnail(Document::findOrFail($id)->contents()), $ids);
    }

    public function receipt(Payment $payment): Document
    {
        return Cache::lock("pdf.recu-{$payment->id}", 60)->block(20, function () use ($payment): Document {
            $payment->refresh();
            $numero = $payment->receipt_number ?? throw new LogicException('Seul un paiement en espèces a un reçu.');

            $donnees = $payment->print_data ?? [];
            $version = (int) ($donnees['version'] ?? 1);

            return $payment->documents()->where('version', $version)->first()
                ?? $this->archivePdf->handle($payment, 'recu', $numero, $version, 'pdf.recu', $donnees);
        });
    }

    public function deposit(Deposit $deposit): Document
    {
        return Cache::lock("pdf.depot-{$deposit->id}", 60)->block(20, function () use ($deposit): Document {
            $donnees = $deposit->refresh()->print_data ?? throw new LogicException("Caution {$deposit->id} sans demande de dépôt de garantie.");

            return $deposit->documents()->where('version', $donnees['version'])->first()
                ?? $this->archivePdf->handle($deposit, 'depot_garantie', (string) $deposit->number, (int) $donnees['version'], 'pdf.depot-garantie', $donnees);
        });
    }

    public function inspection(Inspection $inspection): Document
    {
        return Cache::lock("pdf.etat-des-lieux-{$inspection->id}", 60)->block(20, function () use ($inspection): Document {
            $inspection->refresh();

            return $inspection->documents()->first()
                ?? $this->archivePdf->handle($inspection, Inspection::PDF, "EDL-{$inspection->id}", 1, 'pdf.etat-des-lieux', $this->inspectionView($inspection));
        });
    }

    public function contract(Contract $contract): Document
    {
        return Cache::lock("pdf.contrat-{$contract->id}", 60)->block(20, function () use ($contract): Document {
            $signature = $contract->signature();

            return $contract->documents()->first() ?? $this->archivePdf->handle($contract, Contract::PDF, $contract->number, 1, 'pdf.contrat', [
                ...$contract->print_data,
                'statut' => null,
                'mode' => $contract->mode->value,
                'signature_locataire' => $signature === null ? null : 'data:image/png;base64,'.base64_encode($signature),
                'images' => $contract->inspection === null ? [] : $this->inspectionView($contract->inspection)['images'],
            ]);
        });
    }

    /** Contrat à lire avant de signer, jamais archivé et sans la signature de l'hôtel. */
    public function contractDraft(Stay $stay): string
    {
        return $this->archivePdf->render('pdf.contrat', [
            ...$this->contracts->content($stay),
            'statut' => ContractText::isValidated() ? 'À lire : pas encore signé' : 'PROJET : ne pas signer',
            'numero' => null,
            'date' => $this->longDate(HotelCalendar::today()),
            'signataire' => null,
            'mode' => null,
            'signature_locataire' => null,
            'images' => [],
        ], signe: false);
    }

    /** Règlement intérieur à afficher dans l'hôtel. */
    public function rulesPoster(ContractText $text): string
    {
        return $this->archivePdf->render('pdf.reglement', ['reglement' => $text->rules()], signe: false);
    }

    /** @return array<string, mixed> Contenu de l'état des lieux au moment où il est terminé */
    public function inspectionData(Inspection $inspection): array
    {
        $inspection = Inspection::with(['items.photos', 'occupation.room.zone', 'occupation.stay.person'])->findOrFail($inspection->id);
        $fin = $inspection->closed_at ?? throw new LogicException("État des lieux {$inspection->id} pas terminé.");
        $room = $inspection->occupation->room;
        $entree = $inspection->entry();
        $avant = $entree === null ? [] : $entree->items->mapWithKeys(fn (InspectionItem $item): array => [$item->element->value => $item->state->label()])->all();

        return [
            'sortie' => $inspection->direction === InspectionDirection::Exit,
            'entree' => $entree === null ? null : ['cles' => $entree->keys_count, 'badges' => $entree->badges_count, 'date' => $entree->closed_at === null ? null : $this->longDate($entree->closed_at->setTimezone(config('site.timezone')))],
            'date' => $this->longDate($fin->setTimezone(config('site.timezone'))),
            'chambre' => "Chambre {$room->number} · {$room->zone->name}",
            'locataire' => $inspection->occupation->stay->person->fullName(),
            'cles' => $inspection->keys_count,
            'badges' => $inspection->badges_count,
            'mode' => $inspection->mode?->value,
            'motif' => $inspection->refusal_reason,
            // « Autre » n'a de sens qu'avec sa remarque
            'elements' => $inspection->items->reject(fn (InspectionItem $item): bool => $item->element === InspectionElement::Other && blank($item->note) && $item->photos->isEmpty())
                ->map(fn (InspectionItem $item): array => ['titre' => $item->label, 'avant' => $avant[$item->element->value] ?? null, 'etat' => $item->state->label(), 'remarque' => $item->note])->values()->all(),
            'photos' => $inspection->items->flatMap(fn (InspectionItem $item): array => $item->photos->map(fn (Document $photo): array => ['titre' => $item->label, 'id' => $photo->id])->all())->values()->all(),
        ];
    }

    /** @return array<string, mixed> Contenu figé, avec ses images : elles ne sont pas recopiées en base */
    public function inspectionView(Inspection $inspection): array
    {
        $donnees = $inspection->print_data ?? throw new LogicException("État des lieux {$inspection->id} sans contenu à imprimer.");
        $photos = Document::findMany(array_column($donnees['photos'], 'id'))->keyBy('id');

        return [
            ...$donnees,
            'images' => array_map(fn (array $photo): array => [
                'titre' => $photo['titre'],
                'image' => $this->thumbnail(($photos->get($photo['id']) ?? throw new LogicException("Photo {$photo['id']} absente."))->contents()),
            ], $donnees['photos']),
            'signature_locataire' => $inspection->signature_path === null ? null : 'data:image/png;base64,'.base64_encode($inspection->signature()),
        ];
    }

    /** Photo réduite à 800 px : 20 photos entières feraient un PDF trop lourd à envoyer. */
    private function thumbnail(string $jpeg): string
    {
        $image = imagecreatefromstring($jpeg);
        if ($image === false) {
            throw new LogicException('Photo archivée illisible.');
        }
        $echelle = min(1, 800 / max(imagesx($image), imagesy($image)));
        $reduite = imagescale($image, max(1, (int) round(imagesx($image) * $echelle)), max(1, (int) round(imagesy($image) * $echelle)));
        ob_start();
        imagejpeg($reduite ?: $image, null, 80);

        return 'data:image/jpeg;base64,'.base64_encode((string) ob_get_clean());
    }

    /** @return array<string, mixed> Contenu de la facture au moment où elle est émise ou corrigée */
    public function invoiceData(Invoice $invoice, int $version): array
    {
        $invoice = Invoice::with([...Invoice::POUR_CALCULS, 'stay.person'])->findOrFail($invoice->id);
        $invoice->stay->load(Standing::RELATIONS);
        $parCaf = $invoice->paid(PayerKind::Caf);

        return [
            'version' => $version,
            'numero' => $invoice->number,
            'date' => $this->longDate($invoice->issue_date),
            'echeance' => $this->longDate($invoice->due_date),
            'locataire' => $invoice->stay->person->fullName(),
            'reference' => $invoice->transferReference(),
            'chambre' => $this->roomOn($invoice),
            'lignes' => $invoice->lines->map(fn (InvoiceLine $ligne): array => ['libelle' => $ligne->label.($ligne->quantity > 1 ? " ({$ligne->quantity} × ".Money::formatFull($ligne->unit_price_cents).')' : ''), 'montant' => Money::formatFull($ligne->amount_cents)])->all(),
            'divers' => $invoice->kind === InvoiceKind::Extra,
            'remarque' => $invoice->note,
            'photos' => $invoice->photos()->pluck('id')->all(),
            'payee_le' => $this->paidOn($invoice),
            'paiements' => $this->paymentsOn($invoice),
            'reste_cents' => $invoice->remaining(),
            'derniere_apl' => $this->lastPayment($invoice, fn (Payment $p): bool => $p->payer_kind === PayerKind::Caf),
            'dernieres_especes' => $this->lastPayment($invoice, fn (Payment $p): bool => $p->method === PaymentMethod::Cash && $p->payer_kind === PayerKind::Tenant),
            'total' => Money::formatFull($invoice->total()),
            'par_caf' => Money::formatFull($parCaf),
            'par_locataire' => Money::formatFull($invoice->paid() - $parCaf),
            'reste' => Money::formatFull($invoice->remaining()),
            ...$this->amountDue($invoice),
        ];
    }

    /**
     * Ce qui reste à payer, dette des mois précédents comprise. Ce rappel n'est pas une ligne de la facture :
     * la dette a déjà la sienne et serait facturée deux fois. La part attendue de la CAF n'est jamais réclamée
     * au locataire.
     *
     * @return array{situation_le: string, anterieur: string|null, anterieur_numeros: string, attendu_caf: string|null, a_payer: string}
     */
    private function amountDue(Invoice $invoice): array
    {
        $etat = Standing::of($invoice->stay);
        // Payée, ou facture divers : elle ne réclame que son montant, une autre dette a sa propre facture
        $anterieures = $invoice->stay->invoices->filter(fn (Invoice $autre): bool => $invoice->remaining() > 0 && $invoice->kind !== InvoiceKind::Extra && $autre->remaining() > 0
            && [$autre->period_start->toDateString(), $autre->id] < [$invoice->period_start->toDateString(), $invoice->id]);
        $anterieur = (int) $anterieures->sum(fn (Invoice $autre): int => $autre->remaining());
        $duLocataire = $etat->tenantPartOf($invoice) + (int) $anterieures->sum($etat->tenantPartOf(...));
        $attenduCaf = $invoice->remaining() + $anterieur - $duLocataire;

        return [
            'situation_le' => $this->longDate(HotelCalendar::today()),
            'anterieur' => $anterieur > 0 ? Money::formatFull($anterieur) : null,
            'anterieur_numeros' => $anterieures->implode('number', ', '),
            'attendu_caf' => $attenduCaf > 0 ? Money::formatFull($attenduCaf) : null,
            'a_payer' => Money::formatFull($duLocataire),
        ];
    }

    /** « 6 janvier 2027 » : jour du dernier paiement d'une facture soldée. Vide s'il reste quelque chose à payer. */
    public function paidOn(Invoice $invoice): ?string
    {
        $dernier = $invoice->remaining() > 0 ? null : $this->validParts($invoice)->map(fn (PaymentAllocation $part): CarbonImmutable => $part->payment->received_on)->max();

        return $dernier === null ? null : $this->longDate($dernier);
    }

    /** @return list<array{libelle: string, montant: string}> Paiements répartis sur cette facture, dans l'ordre */
    private function paymentsOn(Invoice $invoice): array
    {
        return array_values($this->validParts($invoice)->map(fn (PaymentAllocation $part): array => [
            'libelle' => match ($part->payment->payer_kind) {
                PayerKind::Caf => 'CAF, virement reçu',
                PayerKind::Deposit => 'Caution gardée',
                PayerKind::OpeningAdvance => 'Avance d’avant l’application, notée',
                default => $part->payment->method === PaymentMethod::Cash ? 'Espèces reçues' : 'Virement reçu',
            }.' le '.$this->longDate($part->payment->received_on),
            'montant' => Money::formatFull($part->amount_cents),
        ])->all());
    }

    /** @return Collection<int, PaymentAllocation> */
    private function validParts(Invoice $invoice): Collection
    {
        return $invoice->allocations->filter(fn (PaymentAllocation $part): bool => $part->payment->cancelled_at === null)
            ->sortBy(fn (PaymentAllocation $part): string => $part->payment->received_on->toDateString())->values();
    }

    /**
     * Dernier versement reçu sur le séjour, montant et date, comme sur les factures du patron.
     *
     * @param  callable(Payment): bool  $lequel
     * @return array{montant: string, date: string}|null
     */
    private function lastPayment(Invoice $invoice, callable $lequel): ?array
    {
        $versement = $invoice->stay->payments->whereNull('cancelled_at')->last($lequel);

        return $versement === null ? null : ['montant' => Money::formatFull($versement->amount_cents), 'date' => $this->longDate($versement->received_on)];
    }

    /** @return array<string, mixed> Contenu du reçu au moment du paiement */
    public function receiptData(Payment $payment): array
    {
        $payment = Payment::with('refunds', 'stay.person', 'stay.payments', 'allocations.invoice.lines', 'allocations.invoice.allocations.payment')->findOrFail($payment->id);

        return [
            'numero' => $payment->receipt_number,
            'date' => $this->longDate($payment->received_on),
            'locataire' => $payment->stay->person->fullName(),
            'montant' => Money::formatFull($payment->amount_cents),
            'en_lettres' => $this->inWords($payment->amount_cents),
            'factures' => $payment->allocations->map(fn (PaymentAllocation $part): array => [
                'numero' => $part->invoice->number,
                'libelle' => $part->invoice->lines->first()?->label,
                'montant' => Money::formatFull($part->amount_cents),
                'reste' => Money::formatFull($part->invoice->remaining()),
            ])->all(),
            'avance' => $payment->surplus() > 0 ? Money::formatFull($payment->surplus()) : null,
            'caution' => $this->depositOnArrival($payment),
        ];
    }

    /** @return array<string, mixed> Contenu de la demande de dépôt de garantie. « date » : celle du premier envoi */
    public function depositData(Deposit $deposit, int $version): array
    {
        $deposit = Deposit::with('stay.person')->findOrFail($deposit->id);

        return [
            'version' => $version,
            'numero' => $deposit->number,
            'date' => $deposit->print_data['date'] ?? $this->longDate(HotelCalendar::today()),
            'locataire' => $deposit->stay->person->fullName(),
            'chambre' => $deposit->print_data['chambre'] ?? $this->roomAt($deposit->stay, $deposit->stay->start_date),
            'arrivee' => $this->longDate($deposit->stay->start_date),
            'montant' => Money::formatFull($deposit->amount_cents),
            'en_lettres' => $this->inWords($deposit->amount_cents),
            // Vide : demandée à la réservation, pas encore reçue
            'recu_le' => $deposit->received_on === null ? null : $this->longDate($deposit->received_on),
        ];
    }

    /** « deux cent cinquante euros et cinquante centimes » */
    public function inWords(int $cents): string
    {
        $lettres = new NumberFormatter('fr_FR', NumberFormatter::SPELLOUT);
        $euros = intdiv($cents, 100);
        $reste = $cents % 100;
        $texte = $lettres->format($euros).($euros > 1 ? ' euros' : ' euro');

        return $reste === 0 ? $texte : $texte.' et '.$lettres->format($reste).($reste > 1 ? ' centimes' : ' centime');
    }

    private function longDate(CarbonImmutable $date): string
    {
        return $date->locale('fr')->isoFormat('Do MMMM YYYY');
    }

    /** Le reçu d'arrivée mentionne aussi la caution remise en espèces le même jour. */
    private function depositOnArrival(Payment $payment): ?string
    {
        if ($payment->stay->payments->first()?->id !== $payment->id) {
            return null;
        }
        $caution = Deposit::whereNull('cancelled_at')->where('stay_id', $payment->stay_id)
            ->where('method', PaymentMethod::Cash)->whereDate('received_on', $payment->received_on)->first();

        return $caution === null ? null : Money::formatFull($caution->amount_cents);
    }

    /** « Chambre 4 · 1er étage » : la chambre occupée au début de la période. */
    public function roomOn(Invoice $invoice): string
    {
        return $this->roomAt($invoice->stay, $invoice->period_start);
    }

    private function roomAt(Stay $stay, CarbonImmutable $jour): string
    {
        $occupations = $stay->occupations()->with('room.zone')->orderBy('from_date')->orderBy('id')->get();
        $occupation = $occupations->last(fn (StayRoom $ligne): bool => $ligne->from_date->lte($jour)) ?? $occupations->first();

        return $occupation === null ? '' : "Chambre {$occupation->room->number} · {$occupation->room->zone->name}";
    }
}
