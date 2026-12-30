<script setup lang="ts">
// Maquettes : V1Entrer à V1Entrer7, V1Entrer4b. Une question par écran ; rien n'est enregistré avant le
// dernier bouton. Les textes évitent « il / elle » : le prénom suffit. « Réserver » pose les mêmes questions, sans paiement.
import { computed, nextTick, ref, watch } from 'vue';
import { router, useForm } from '@inertiajs/vue3';
import { optionsCaf } from '@/components/hotel/optionsCaf';
import ChampJour from '@/components/hotel/ChampJour.vue';
import Button from '@/components/ui/Button.vue';
import ChampMontant from '@/components/ui/ChampMontant.vue';
import Choix from '@/components/ui/Choix.vue';
import Icone from '@/components/ui/Icone.vue';
import Input from '@/components/ui/Input.vue';
import LienRetour from '@/components/ui/LienRetour.vue';
import LigneValeur from '@/components/ui/LigneValeur.vue';
import HotelLayout from '@/layouts/HotelLayout.vue';
import type { Chambre, SituationCaf } from '@/types/hotel';
import { euros, saisie } from '@/utils/argent';
import { reduirePhoto } from '@/utils/photo';
import { lireMontant } from '@/utils/saisieMontant';

interface Ancien { id: number; prenom: string; nom: string; parti: string | null; doit_cents: number }

const props = defineProps<{
    reservation: boolean;
    chambres: Chambre[];
    anciens: Ancien[];
    choisie: string | null;
    cle: string;
    aujourdhui: string;
    apercu: { jour: number; premiere_le: string; periodes: string[] } | null;
}>();

const DERNIERE = 6;
const form = useForm({
    cle: props.cle,
    chambre: (props.chambres.some((c) => c.numero === props.choisie) ? props.choisie : null) as string | null,
    personne_id: null as number | null,
    prenom: '',
    nom: '',
    telephone: '',
    identite: null as File | null,
    personnes: 1 as number | null,
    loyer: '',
    date: props.aujourdhui,
    deja_la: false,
    jour: '',
    solde: null as 'a_jour' | 'doit' | 'avance' | null,
    solde_montant: '',
    solde_caf: '',
    caf_habituel: '',
    caf: 'none' as SituationCaf | null,
    caution: '',
    comment: 'cash' as 'cash' | 'transfer' | null,
});

// Depuis une chambre libre de l'accueil, la première question a déjà sa réponse
const etape = ref(form.chambre === null ? 1 : 2);
const quand = ref<'aujourdhui' | 'autre' | 'deja' | null>(props.reservation ? 'autre' : 'aujourdhui');
if (props.reservation) form.date = '';
const action = props.reservation ? 'Réserver' : 'Faire entrer';
const manque = ref<string | null>(null);
const titre = ref<HTMLElement | null>(null);

const chambre = computed(() => props.chambres.find((c) => c.numero === form.chambre) ?? null);
const prenom = computed(() => form.prenom.trim() || 'Cette personne');
const dette = computed(() => props.anciens.find((a) => a.id === form.personne_id)?.doit_cents ?? 0);
const loyerCents = computed(() => lireMontant(form.loyer));
const cautionCents = computed(() => lireMontant(form.caution));
const total = computed(() => (loyerCents.value ?? 0) + (cautionCents.value ?? 0));

const simple = (texte: string) => texte.normalize('NFD').replace(/\p{M}/gu, '').trim().toLowerCase();
const dejaVenus = computed(() => {
    if (form.personne_id !== null || simple(form.nom).length < 2) {
        return [];
    }

    return props.anciens.filter((a) => simple(a.nom).startsWith(simple(form.nom)) && simple(a.prenom).startsWith(simple(form.prenom)));
});

function reprendre(ancien: Ancien): void {
    form.personne_id = ancien.id;
    form.prenom = ancien.prenom;
    form.nom = ancien.nom;
}

watch([chambre, () => form.personnes], ([c, personnes]) => {
    form.loyer = c ? saisie(personnes === 2 ? (c.prix_deux_cents ?? c.prix_seul_cents) : c.prix_seul_cents) : '';
}, { immediate: true });
watch(quand, (valeur) => {
    form.deja_la = valeur === 'deja';
    if (valeur === 'aujourdhui') {
        form.date = props.aujourdhui;
    }
});
// Le serveur calcule les périodes : une seule règle de date à date, jours 29 à 31 compris
function actualiserApercu(): void {
    router.reload({ only: ['apercu'], preserveUrl: true, data: { date: form.date, jour: form.deja_la && form.jour ? form.jour : undefined } });
}
watch([() => form.date, () => form.jour, () => form.deja_la], actualiserApercu);

const erreurEtape = (): string | null => {
    switch (etape.value) {
        case 1: return form.chambre === null ? 'Choisissez une chambre.' : null;
        case 2: return form.prenom.trim() === '' || form.nom.trim() === '' ? 'Écrivez le prénom et le nom.' : null;
        case 3: return !loyerCents.value ? 'Écrivez le loyer, par exemple 450.' : null;
        case 4:
            if (form.date === '') return 'Choisissez une date.';
            if (form.deja_la && !(Number(form.jour) >= 1 && Number(form.jour) <= 31)) return 'Choisissez le jour où le loyer est payé.';

            return null;
        case 5: return form.deja_la && form.caf === 'paid_to_hotel' && form.caf_habituel !== '' && !lireMontant(form.caf_habituel) ? 'Écrivez le montant de la CAF, par exemple 280.' : null;
        default: return null;
    }
};

async function aller(vers: number): Promise<void> {
    manque.value = vers > etape.value ? erreurEtape() : null;
    if (manque.value !== null) {
        return;
    }
    if (vers === DERNIERE && form.caution === '') {
        form.caution = form.deja_la ? '0' : form.loyer;
    }
    etape.value = vers;
    await nextTick();
    titre.value?.focus();
    window.scrollTo(0, 0);
}

const etapeDuChamp: Record<string, number> = { chambre: 1, personne_id: 2, prenom: 2, nom: 2, telephone: 2, identite: 2, personnes: 3, loyer: 3, date: 4, jour: 4, caf: 5, caf_habituel: 5, solde: 6, solde_montant: 6, solde_caf: 6, caution: 6, comment: 6 };

function enregistrer(): void {
    if (etape.value < DERNIERE) {
        void aller(etape.value + 1);

        return;
    }
    form.post(props.reservation ? '/hotel/reserver' : '/hotel/entrer', {
        // Erreur vue par le serveur : retour à la question concernée
        onError: (erreurs) => {
            etape.value = Math.min(...Object.keys(erreurs).map((champ) => etapeDuChamp[champ] ?? DERNIERE));
            actualiserApercu();
        },
        // Règle de l'hôtel refusée : on est toujours ici, et le serveur a renvoyé les périodes d'aujourd'hui
        onSuccess: (page) => { if (page.component === 'Hotel/Entrer') actualiserApercu(); },
    });
}

async function choisirPhoto(evenement: Event): Promise<void> {
    const fichier = (evenement.target as HTMLInputElement).files?.[0] ?? null;
    form.identite = fichier ? await reduirePhoto(fichier) : null;
}
</script>

<template>
    <HotelLayout :titre="action" formulaire>
        <LienRetour href="/hotel">Annuler</LienRetour>

        <p v-if="chambres.length === 0" class="rounded-2xl border-2 border-bordure bg-white p-5">Aucune chambre n'est libre.</p>
        <form v-else novalidate @submit.prevent="enregistrer">
            <p class="text-petit font-bold">{{ action }} · étape {{ etape }} sur {{ DERNIERE }}</p>
            <div class="mb-5 mt-1.5 h-2.5 overflow-hidden rounded-full bg-bordure" aria-hidden="true"><div class="h-full bg-anthracite transition-[width] duration-200" :style="{ width: `${(etape / DERNIERE) * 100}%` }"></div></div>

            <div class="flex flex-col gap-6">
                <template v-if="etape === 1">
                    <h1 ref="titre" tabindex="-1" class="font-titre text-titre font-bold outline-none">Quelle chambre ?</h1>
                    <Choix v-model="form.chambre" legende="Quelle chambre ?" cacher-legende :options="chambres.map((c) => ({ valeur: c.numero, titre: `Chambre ${c.numero}`, pastille: c.numero, detail: `${c.zone} · ${c.equipement}` }))" :error="form.errors.chambre" />
                </template>

                <template v-else-if="etape === 2">
                    <h1 ref="titre" tabindex="-1" class="font-titre text-titre font-bold outline-none">Qui arrive ?</h1>
                    <div v-if="form.personne_id !== null" class="flex flex-col gap-2 rounded-2xl bg-ajour-fond p-4 text-ajour">
                        <p class="text-xl"><strong>{{ form.prenom }} {{ form.nom }}</strong> : on reprend sa fiche.</p>
                        <p v-if="dette > 0" class="rounded-xl bg-retard px-3 py-2 font-bold text-white">Doit encore {{ euros(dette) }} de son ancien séjour.</p>
                        <button type="button" class="min-h-12 self-start rounded-xl font-bold underline underline-offset-4" @click="form.personne_id = null">Non, c'est quelqu'un d'autre</button>
                    </div>
                    <template v-else>
                        <Input v-model="form.prenom" label="Prénom" name="prenom" autocomplete="off" :error="form.errors.prenom" />
                        <Input v-model="form.nom" label="Nom" name="nom" autocomplete="off" :error="form.errors.nom" />
                        <div v-if="dejaVenus.length > 0" class="flex flex-col gap-2.5 rounded-2xl bg-attention-fond p-4">
                            <p class="text-xl font-bold">Déjà venu ?</p>
                            <button v-for="ancien in dejaVenus" :key="ancien.id" type="button" class="min-h-15 rounded-xl border-2 border-texte bg-white px-4 py-2 text-left font-bold" @click="reprendre(ancien)">{{ ancien.prenom }} {{ ancien.nom }}<template v-if="ancien.parti"> · parti en {{ ancien.parti }}</template><span v-if="ancien.doit_cents > 0" class="block text-retard">Doit encore {{ euros(ancien.doit_cents) }}</span></button>
                            <p class="text-petit">Touchez son nom pour reprendre sa fiche au lieu d'en créer une nouvelle.</p>
                        </div>
                    </template>
                    <Input v-model="form.telephone" label="Téléphone (facultatif)" name="telephone" type="tel" autocomplete="off" :error="form.errors.telephone" />
                    <label class="flex flex-col gap-2">
                        <span class="text-xl font-bold">Photo de sa pièce d'identité (facultatif)</span>
                        <input type="file" name="identite" accept="image/jpeg,image/png" class="w-full rounded-xl border-2 border-champ bg-white p-3 text-petit file:mr-3 file:min-h-11 file:rounded-lg file:border-0 file:bg-anthracite file:px-4 file:font-bold file:text-white" @change="choisirPhoto">
                        <span v-if="form.errors.identite" role="alert" class="font-bold text-retard">{{ form.errors.identite }}</span>
                    </label>
                </template>

                <template v-else-if="etape === 3">
                    <h1 ref="titre" tabindex="-1" class="font-titre text-titre font-bold outline-none">Combien de personnes ?</h1>
                    <Choix v-model="form.personnes" legende="Combien de personnes ?" cacher-legende :colonnes="2" :options="[{ valeur: 1, titre: 'personne', pastille: '1' }, { valeur: 2, titre: 'personnes', pastille: '2' }]" :error="form.errors.personnes" />
                    <div class="flex flex-col gap-2">
                        <ChampMontant v-model="form.loyer" label="Loyer par mois" name="loyer" :error="form.errors.loyer" />
                        <p class="text-petit text-texte-secondaire">Prix de la chambre {{ form.chambre }}. Vous pouvez le changer.</p>
                    </div>
                </template>

                <template v-else-if="etape === 4">
                    <h1 ref="titre" tabindex="-1" class="font-titre text-titre font-bold outline-none">{{ prenom }} arrive quand ?</h1>
                    <Choix v-model="quand" legende="Date d'arrivée" cacher-legende :options="[{ valeur: 'aujourdhui', titre: 'Aujourd\'hui' }, { valeur: 'autre', titre: 'Une autre date' }, ...(reservation ? [] : [{ valeur: 'deja' as const, titre: 'Déjà là (avant l\'appli)' }])]" />
                    <label v-if="quand !== 'aujourdhui'" class="flex flex-col gap-2">
                        <span class="text-xl font-bold">{{ form.deja_la ? 'Dans l\'hôtel depuis le' : 'Date d\'arrivée' }}</span>
                        <input v-model="form.date" type="date" name="date" :min="reservation ? aujourdhui : undefined" :max="form.deja_la ? aujourdhui : undefined" class="min-h-15 w-full rounded-xl border-2 border-champ bg-white px-4 text-xl">
                        <span v-if="form.errors.date" role="alert" class="font-bold text-retard">{{ form.errors.date }}</span>
                    </label>

                    <div v-if="form.deja_la" class="flex flex-col gap-5 rounded-2xl border-2 border-bordure bg-white p-4">
                        <p class="text-xl font-bold">Pour démarrer l'appli avec {{ prenom }} :</p>
                        <ChampJour v-model="form.jour" :label="`${prenom} paie son loyer`" :error="form.errors.jour" />
                        <p v-if="form.jour && apercu">Prochaine facture : <strong>le {{ apercu.premiere_le }}</strong> ({{ apercu.periodes[0] }}). L'appli la fera toute seule.</p>
                    </div>
                    <div v-else-if="apercu && form.date !== ''" class="flex flex-col gap-3 rounded-2xl border-2 border-bordure bg-white p-4">
                        <p class="font-bold">Cette date compte deux fois :</p>
                        <p>1. {{ prenom }} paiera <strong>le {{ apercu.jour }} de chaque mois</strong>.</p>
                        <p>2. Ses factures suivront ces dates :</p>
                        <ul class="flex flex-col gap-1.5">
                            <li v-for="periode in apercu.periodes" :key="periode" class="rounded-lg bg-fond px-3 py-2 font-bold">{{ periode }}</li>
                        </ul>
                    </div>
                </template>

                <template v-else-if="etape === 5">
                    <h1 ref="titre" tabindex="-1" class="font-titre text-titre font-bold outline-none">Et la CAF ?</h1>
                    <Choix v-model="form.caf" legende="Et la CAF ?" cacher-legende :options="optionsCaf(prenom)" :error="form.errors.caf" />
                    <template v-if="form.deja_la && form.caf === 'paid_to_hotel'">
                        <ChampMontant v-model="form.caf_habituel" label="La CAF verse d'habitude" name="caf_habituel" :error="form.errors.caf_habituel" />
                        <p class="text-petit text-texte-secondaire">Son dernier versement, pour démarrer. Ensuite, l'appli prendra ce que la CAF verse vraiment.</p>
                    </template>
                    <p v-else class="text-petit text-texte-secondaire">Pas de montant à donner : l'appli prendra ce que la CAF verse vraiment.</p>
                </template>

                <template v-else>
                    <h1 ref="titre" tabindex="-1" class="font-titre text-titre font-bold outline-none">Tout est bon ?</h1>
                    <div class="flex flex-col gap-2.5 rounded-2xl border-2 border-bordure bg-white p-4">
                        <LigneValeur nom="Qui">{{ form.prenom }} {{ form.nom }}</LigneValeur>
                        <LigneValeur nom="Chambre">{{ form.chambre }}</LigneValeur>
                        <LigneValeur nom="Personnes">{{ form.personnes }}</LigneValeur>
                        <LigneValeur nom="Loyer">{{ euros(loyerCents ?? 0) }} par mois</LigneValeur>
                        <LigneValeur v-if="apercu" :nom="form.deja_la ? 'Première facture' : 'Arrivée'">{{ apercu.premiere_le }}</LigneValeur>
                        <LigneValeur nom="CAF">{{ optionsCaf(prenom).find((o) => o.valeur === form.caf)?.titre }}</LigneValeur>
                    </div>
                    <div class="flex flex-col gap-4 rounded-2xl border-3 border-anthracite bg-white p-4">
                        <template v-if="form.deja_la">
                            <Choix v-model="form.solde" :legende="`Aujourd'hui, ${prenom}…`" :options="[{ valeur: 'a_jour', titre: 'est à jour' }, { valeur: 'doit', titre: 'doit de l\'argent' }, { valeur: 'avance', titre: 'a payé d\'avance' }]" :error="form.errors.solde" />
                            <ChampMontant v-if="form.solde === 'doit' || form.solde === 'avance'" v-model="form.solde_montant" :label="form.solde === 'doit' ? 'Doit combien ?' : 'A payé combien d\'avance ?'" name="solde_montant" :error="form.errors.solde_montant" />
                            <p v-if="form.solde === 'doit' && apercu" class="rounded-xl bg-attention-fond p-3">Ne comptez pas le loyer du <strong>{{ apercu.premiere_le }}</strong> : l'appli fera cette facture.<template v-if="form.caf === 'paid_to_hotel'"> Comptez aussi ce que la CAF n'a pas encore versé.</template></p>
                            <ChampMontant v-if="form.solde === 'doit' && form.caf === 'paid_to_hotel'" v-model="form.solde_caf" label="Là-dedans, combien doit venir de la CAF ?" name="solde_caf" :error="form.errors.solde_caf" />
                            <p v-if="form.solde === 'doit' && form.caf === 'paid_to_hotel'" class="text-petit text-texte-secondaire">0 si la CAF a tout versé. L'appli attendra cette part de la CAF, pas de {{ prenom }}.</p>
                            <p v-if="form.solde === 'avance' && apercu" class="rounded-xl bg-attention-fond p-3">Cet argent paiera la facture du <strong>{{ apercu.premiere_le }}</strong>.</p>
                            <ChampMontant v-model="form.caution" label="Caution déjà reçue" name="caution" :error="form.errors.caution" />
                            <p class="text-petit text-texte-secondaire">0 si vous n'en avez pas.</p>
                        </template>
                        <template v-else>
                            <p class="text-xl font-bold">{{ prenom }} {{ reservation ? 'paiera' : 'paie' }} avant d'entrer :</p>
                            <LigneValeur :nom="`1er loyer (${apercu?.periodes[0] ?? ''})`">{{ euros(loyerCents ?? 0) }}</LigneValeur>
                            <ChampMontant v-model="form.caution" label="Caution, en espèces" name="caution" :error="form.errors.caution" />
                            <div class="border-t-2 border-bordure pt-3 text-2xl"><LigneValeur :nom="reservation ? 'À payer' : 'À encaisser'">{{ euros(total) }}</LigneValeur></div>
                            <p v-if="reservation" class="flex gap-2.5 rounded-xl bg-info-fond p-3 text-info"><Icone nom="info" :taille="24" /><span>L'appli tient la chambre et prépare deux documents à envoyer : la facture du loyer et la demande de caution.</span></p>
                            <Choix v-else v-model="form.comment" :legende="`${prenom} paie le loyer comment ?`" :colonnes="2" :options="[{ valeur: 'cash', titre: 'Espèces' }, { valeur: 'transfer', titre: 'Virement' }]" :error="form.errors.comment" />
                        </template>
                    </div>
                </template>

                <p v-if="manque" role="alert" class="font-bold text-retard">{{ manque }}</p>
                <div class="flex flex-wrap gap-3">
                    <Button v-if="etape > 1" variant="secondary" size="lg" @click="aller(etape - 1)"><template #icone><Icone nom="retour" /></template>Retour</Button>
                    <Button type="submit" size="lg" class="flex-1" :loading="form.processing">{{ etape < DERNIERE ? 'Suivant' : reservation ? 'Réserver la chambre' : form.deja_la ? 'Enregistrer' : `${prenom} a payé : faire entrer` }}</Button>
                </div>
            </div>
        </form>
    </HotelLayout>
</template>
