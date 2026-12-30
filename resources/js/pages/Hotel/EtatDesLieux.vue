<script setup lang="ts">
// Maquette : DocEtatDesLieux. Trois temps : la saisie (enregistrée à chaque appui), le résumé relu avec le
// locataire, la signature. Terminé, l'écran ne fait plus que montrer le PDF.
import { computed, nextTick, onBeforeUnmount, onMounted, reactive, ref, useTemplateRef, watch } from 'vue';
import { Link, router, useForm } from '@inertiajs/vue3';
import ElementEtat from '@/components/hotel/ElementEtat.vue';
import { etatsElement } from '@/components/hotel/etatsElement';
import Button from '@/components/ui/Button.vue';
import DocumentActions from '@/components/ui/DocumentActions.vue';
import Icone from '@/components/ui/Icone.vue';
import LienBouton from '@/components/ui/LienBouton.vue';
import LienRetour from '@/components/ui/LienRetour.vue';
import Quantite from '@/components/ui/Quantite.vue';
import ZoneSignature from '@/components/ui/ZoneSignature.vue';
import { useEnregistrement } from '@/composables/useEnregistrement';
import HotelLayout from '@/layouts/HotelLayout.vue';
import type { ElementChambre, EtatElement, PageEtatDesLieux } from '@/types/hotel';
import { reduirePhoto } from '@/utils/photo';

// avec_contrat : une seule signature, sur le contrat, qui comprend cet état des lieux
const props = defineProps<{ etat_des_lieux: PageEtatDesLieux; avec_contrat: boolean }>();

const adresse = computed(() => `/hotel/etats-des-lieux/${props.etat_des_lieux.id}`);
const nomEcran = computed(() => (props.etat_des_lieux.sortie ? 'État des lieux de sortie' : 'État des lieux'));
// À la sortie, on ne rend pas plus que ce qui a été remis
const maximum = (quoi: 'cles' | 'badges'): number => props.etat_des_lieux.entree?.[quoi] ?? 10;
const vue = ref<'saisie' | 'resume' | 'signature' | 'refus'>('saisie');
const titre = useTemplateRef<HTMLElement>('titre');
const zone = useTemplateRef<InstanceType<typeof ZoneSignature>>('zone');

// Copie modifiable : l'écran réagit tout de suite, le serveur suit
const copier = () => ({ cles: props.etat_des_lieux.cles ?? 0, badges: props.etat_des_lieux.badges ?? 0, elements: props.etat_des_lieux.elements.map((e) => ({ ...e, photos: [...e.photos] })) });
const saisie = reactive<{ cles: number; badges: number; elements: ElementChambre[] }>(copier());
const aSignaler = computed(() => saisie.elements.filter((e) => (e.avant !== null ? !e.avant.startsWith(etatsElement[e.etat]) : e.etat !== 'good') || e.remarque !== '' || e.photos.length > 0));

const { etat: envoi, refus, refusVu, heure, envoyer, attendre, enRetard, reessayer } = useEnregistrement();

// Remarque : envoyée après une courte pause, pas à chaque lettre
const PAUSE = 600;
const minuteries = new Map<number, ReturnType<typeof setTimeout>>();
function enregistrer(element: ElementChambre): void {
    clearTimeout(minuteries.get(element.id));
    minuteries.delete(element.id);
    void envoyer(`element-${element.id}`, { methode: 'PUT', adresse: `${adresse.value}/elements/${element.id}`, corps: { etat: element.etat, remarque: element.remarque } });
}
function changerEtat(element: ElementChambre, etat: EtatElement): void {
    element.etat = etat;
    enregistrer(element);
}
function changerRemarque(element: ElementChambre, texte: string): void {
    element.remarque = texte;
    clearTimeout(minuteries.get(element.id));
    minuteries.set(element.id, setTimeout(() => enregistrer(element), PAUSE));
}
/** Envoie tout de suite les remarques encore en pause. */
function envoyerRemarques(): void {
    saisie.elements.filter((e) => minuteries.has(e.id)).forEach(enregistrer);
}
onBeforeUnmount(envoyerRemarques);
function changerRemis(quoi: 'cles' | 'badges', nombre: number): void {
    saisie[quoi] = nombre;
    void envoyer(quoi, { methode: 'PUT', adresse: adresse.value, corps: { [quoi]: nombre } });
}
const aFacturer = computed(() => props.etat_des_lieux.ecarts.some((e) => e.facturer));
const compter = (nombre: number, mot: string): string => `${nombre} ${mot}${nombre > 1 ? 's' : ''}`;

// Photos en cours de réduction ou d'envoi : « Relire » les attend
// Ce que dit le serveur remplace la copie, sauf si un changement plus récent n'est pas encore parti
watch(() => props.etat_des_lieux, () => { if (!enRetard() && minuteries.size === 0) Object.assign(saisie, copier()); });
// Bouton « retour » : Inertia réaffiche la page telle qu'à son ouverture. On relit avant de laisser modifier.
const pret = ref(props.etat_des_lieux.etape !== 'en_cours');
onMounted(() => {
    if (!pret.value) router.reload({ only: ['etat_des_lieux'], onFinish: () => { pret.value = true; } });
});

const photosEnCours = reactive(new Map<number, Promise<void>>());
const retraits = reactive(new Set<number>());
function ajouterPhoto(element: ElementChambre, fichier: File): void {
    const envoi = envoyerPhoto(element, fichier).finally(() => { photosEnCours.delete(element.id); });
    photosEnCours.set(element.id, envoi);
}
async function envoyerPhoto(element: ElementChambre, fichier: File): Promise<void> {
    // Une clé par photo : si la réponse se perd, le nouvel essai ne crée pas un double
    const cle = crypto.randomUUID().replaceAll('-', '').slice(0, 30);
    const corps = new FormData();
    corps.append('cle', cle);
    corps.append('photo', await reduirePhoto(fichier, 'photo.jpg'));
    const { ok, donnees } = await envoyer(`photo-${cle}`, { methode: 'POST', adresse: `${adresse.value}/elements/${element.id}/photos`, corps });
    if (ok && typeof donnees === 'object' && donnees !== null && 'id' in donnees && typeof donnees.id === 'number') {
        element.photos.push(donnees.id);
    }
}
async function retirerPhoto(element: ElementChambre, photo: number): Promise<void> {
    retraits.add(photo);
    const { ok } = await envoyer(`retirer-${photo}`, { methode: 'DELETE', adresse: `${adresse.value}/photos/${photo}` });
    if (ok) element.photos = element.photos.filter((id) => id !== photo);
    retraits.delete(photo);
}

const manque = ref<string | null>(null);
const preparation = ref(false);
async function aller(vers: typeof vue.value): Promise<void> {
    vue.value = vers;
    manque.value = null;
    await nextTick();
    titre.value?.focus();
    window.scrollTo(0, 0);
}
/** Tout est parti, puis relu depuis le serveur : c'est ce contenu-là qui est signé. */
async function resumer(): Promise<void> {
    preparation.value = true;
    envoyerRemarques();
    await Promise.all(photosEnCours.values());
    await attendre();
    // Un refus a été lu : le résumé montre ce que le serveur a vraiment gardé
    router.reload({ only: ['etat_des_lieux'], onSuccess: () => {
        // Données identiques : Inertia garde le même objet, et l'observateur plus haut ne voit rien. Sans cette
        // copie, un changement refusé resterait affiché et serait signé à tort.
        Object.assign(saisie, copier());
        refusVu();
        void aller('resume');
    }, onFinish: () => { preparation.value = false; } });
}

const form = useForm<{ mode: 'screen' | 'paper' | 'refused'; empreinte: string; signature: File | null; motif: string }>({ mode: 'screen', empreinte: '', signature: null, motif: '' });
const signatureVide = ref(true);
const sansReseau = ref(false);
const signatureEnCours = ref(false);
async function terminer(mode: 'screen' | 'paper' | 'refused'): Promise<void> {
    // Double appui : le bouton n'est bloqué qu'une fois l'envoi parti, après la fabrication de l'image
    if (signatureEnCours.value || form.processing) return;
    signatureEnCours.value = true;
    const image = mode === 'screen' ? await zone.value?.image() : null;
    signatureEnCours.value = false;
    if (mode === 'screen' && !image) {
        manque.value = 'La signature est vide. Faites signer dans le cadre.';

        return;
    }
    manque.value = null;
    sansReseau.value = false;
    form.mode = mode;
    form.empreinte = props.etat_des_lieux.empreinte;
    form.signature = image ? new File([image], 'signature.png', { type: 'image/png' }) : null;
    const relu = form.empreinte;
    form.post(`${adresse.value}/terminer`, {
        onSuccess: () => {
            // Modifié ailleurs entre-temps : le serveur a refusé, on relit avant de signer à nouveau
            if (props.etat_des_lieux.etape === 'en_cours' && props.etat_des_lieux.empreinte !== relu) void aller('resume');
            else window.scrollTo(0, 0);
        },
        onNetworkError: () => { sansReseau.value = true; },
    });
}

const page = useForm<{ photo: File | null }>({ photo: null });
async function photographierPapier(evenement: Event): Promise<void> {
    const champ = evenement.target as HTMLInputElement;
    const fichier = champ.files?.[0];
    champ.value = '';
    if (!fichier) return;
    page.photo = await reduirePhoto(fichier, 'page.jpg');
    page.post(`${adresse.value}/papier`, { preserveScroll: true });
}

const refaire = ref(false);
const enCours = ref(false);
function recommencer(): void {
    router.post(`${adresse.value}/refaire`, {}, {
        onStart: () => { enCours.value = true; },
        onSuccess: () => { refaire.value = false; void aller('saisie'); },
        onFinish: () => { enCours.value = false; },
    });
}
</script>

<template>
    <HotelLayout :titre="nomEcran" formulaire>
        <LienRetour :href="`/hotel/locataires/${etat_des_lieux.sejour}`">Sa fiche</LienRetour>
        <h1 ref="titre" tabindex="-1" class="font-titre text-titre font-bold outline-none">{{ etat_des_lieux.etape === 'en_cours' && vue !== 'saisie' ? { resume: 'À relire ensemble', signature: `${etat_des_lieux.prenom} signe ici`, refus: 'Pas de signature' }[vue] : nomEcran }}</h1>
        <p class="text-xl text-texte-secondaire">Chambre {{ etat_des_lieux.chambre }} · {{ etat_des_lieux.nom }}</p>

        <!-- Terminé, ou à signer sur papier -->
        <div v-if="etat_des_lieux.etape !== 'en_cours'" class="mt-5 flex flex-col gap-4">
            <p v-if="etat_des_lieux.remplace" class="rounded-2xl bg-attention-fond p-4">Cet état des lieux a été remplacé ou annulé. Il reste lisible.</p>
            <p v-else-if="etat_des_lieux.etape === 'papier'" class="rounded-2xl bg-attention-fond p-4"><strong>Il reste à le faire signer.</strong> Imprimez-le, signez tous les deux, puis prenez chaque page en photo.</p>
            <p v-else class="rounded-2xl bg-ajour-fond p-4 text-xl font-bold text-ajour">C'est terminé.</p>
            <p v-if="etat_des_lieux.mode === 'refused'">{{ etat_des_lieux.prenom }} n'a pas signé : {{ etat_des_lieux.motif }}</p>

            <DocumentActions :adresse="`${adresse}/pdf`" :fichier="`etat-des-lieux-${etat_des_lieux.id}.pdf`" titre="État des lieux">{{ etat_des_lieux.etape === 'papier' ? 'Ouvrir pour imprimer' : 'Voir le PDF' }}</DocumentActions>

            <LienBouton v-if="etat_des_lieux.contrat" :href="`/hotel/contrats/${etat_des_lieux.contrat}/pdf/voir`" icone="facture">Signé avec le contrat</LienBouton>
            <template v-else-if="etat_des_lieux.mode === 'paper'">
                <Link v-for="(photo, rang) in etat_des_lieux.pages" :key="photo" :href="`${adresse}/photos/${photo}/voir`" class="flex min-h-15 items-center rounded-xl border-2 border-bordure bg-white px-4 font-bold">Papier signé, page {{ rang + 1 }}</Link>
                <label v-if="!etat_des_lieux.remplace && etat_des_lieux.pages.length < 5" class="flex min-h-18 cursor-pointer items-center justify-center gap-3 rounded-2xl bg-anthracite px-4 text-center text-xl font-bold text-white hover:bg-anthracite-fonce has-focus-visible:outline-3 has-focus-visible:outline-offset-3 has-focus-visible:outline-caf">
                    <Icone nom="photo" />
                    <span>{{ page.processing ? 'Envoi de la photo…' : etat_des_lieux.pages.length === 0 ? 'Prendre en photo le papier signé' : 'Ajouter une page' }}</span>
                    <input type="file" accept="image/jpeg,image/png" capture="environment" name="papier" :disabled="page.processing" class="sr-only" @change="photographierPapier">
                </label>
                <p v-if="page.errors.photo" role="alert" class="font-bold text-retard">{{ page.errors.photo }}</p>
            </template>

            <template v-if="etat_des_lieux.sortie && !etat_des_lieux.remplace">
                <section v-if="etat_des_lieux.ecarts.length > 0" aria-labelledby="ecarts" class="flex flex-col gap-3 rounded-2xl border-3 border-anthracite bg-white p-4">
                    <h2 id="ecarts" class="text-xl font-bold">Ce qui a changé</h2>
                    <ul class="flex flex-col divide-y divide-bordure">
                        <li v-for="ecart in etat_des_lieux.ecarts" :key="ecart.code" class="py-2 wrap-anywhere"><strong>{{ ecart.titre }}</strong> : {{ ecart.texte }}<span v-if="ecart.facture" class="block text-petit text-texte-secondaire">Déjà facturé : {{ ecart.facture }}</span><span v-else-if="!ecart.facturer" class="block text-petit text-texte-secondaire">Usure normale : ne se facture pas</span></li>
                    </ul>
                    <LienBouton v-if="aFacturer" :href="`/hotel/locataires/${etat_des_lieux.sejour}/facture-divers`" variante="principal" icone="facture">Facturer ce qui manque ou est abîmé</LienBouton>
                </section>
                <p v-else class="rounded-2xl bg-ajour-fond p-4 text-xl font-bold text-ajour">Rien n'a changé depuis l'entrée.</p>
                <LienBouton v-if="etat_des_lieux.present" :href="`/hotel/locataires/${etat_des_lieux.sejour}/sortir`" :variante="aFacturer ? 'secondaire' : 'principal'" icone="sortir">Continuer la sortie</LienBouton>
            </template>
            <LienBouton :href="`/hotel/locataires/${etat_des_lieux.sejour}`" icone="locataire">Voir sa fiche</LienBouton>
            <template v-if="!etat_des_lieux.remplace">
                <button v-if="!refaire" type="button" class="min-h-12 self-start rounded-xl font-bold text-retard underline underline-offset-4" @click="refaire = true">Une erreur ? Refaire l'état des lieux</button>
                <div v-else class="flex flex-col gap-2.5 rounded-2xl border-3 border-anthracite bg-white p-4">
                    <p>Vous repartez de ce qui est déjà noté. Il faudra faire signer à nouveau.</p>
                    <Button variant="danger" :loading="enCours" @click="recommencer">Oui, le refaire</Button>
                    <Button variant="secondary" @click="refaire = false">Ne rien changer</Button>
                </div>
            </template>
        </div>

        <!-- 1. Saisie -->
        <div v-else-if="vue === 'saisie'" class="mt-4 flex flex-col gap-3">
            <div class="flex flex-col gap-3" :inert="!pret || preparation">
                <template v-if="etat_des_lieux.sortie">
                    <p v-if="etat_des_lieux.entree">Tout est comme à l'entrée&nbsp;: touchez seulement ce qui a changé. <Link :href="`/hotel/etats-des-lieux/${etat_des_lieux.entree.id}/pdf/voir`" class="font-bold underline underline-offset-4">Revoir l'entrée</Link></p>
                    <p v-else class="rounded-2xl bg-attention-fond p-4"><strong>Pas d'état des lieux d'entrée.</strong> Notez l'état de la chambre, mais un dégât sera difficile à faire payer.</p>
                </template>
                <p v-else>Tout est sur «&nbsp;Bon&nbsp;»&nbsp;: touchez ce qui ne va pas.</p>
                <ElementEtat
                    v-for="element in saisie.elements"
                    :key="element.id"
                    :element="element"
                    :adresse-photos="`${adresse}/photos`"
                    :envoi-photo="photosEnCours.has(element.id)"
                    :retraits="retraits"
                    @etat="changerEtat(element, $event)"
                    @remarque="changerRemarque(element, $event)"
                    @photo="ajouterPhoto(element, $event)"
                    @retirer="retirerPhoto(element, $event)"
                />
                <section class="mt-3 flex flex-col gap-3 rounded-2xl border-2 border-bordure bg-white p-4" aria-labelledby="remis">
                    <h2 id="remis" class="text-xl font-bold">{{ etat_des_lieux.sortie ? 'Ce qui vous est rendu' : 'Ce que vous lui remettez' }}</h2>
                    <Quantite :model-value="saisie.cles" label="Clé" :max="maximum('cles')" @update:model-value="changerRemis('cles', $event)" />
                    <Quantite :model-value="saisie.badges" label="Badge" :max="maximum('badges')" @update:model-value="changerRemis('badges', $event)" />
                </section>
            </div>

            <div class="sticky bottom-0 -mx-4 mt-2 flex flex-col gap-2.5 border-t-2 border-bordure bg-fond px-4 pb-[max(env(safe-area-inset-bottom),0.75rem)] pt-3">
                <div role="status">
                    <p v-if="envoi === 'hors_ligne'" class="font-bold text-retard">Pas encore enregistré : connexion impossible. Gardez cette page ouverte.</p>
                    <p v-else-if="envoi === 'en_cours'" class="text-petit text-texte-secondaire">Enregistrement…</p>
                    <p v-else-if="envoi === 'a_jour' && heure" class="text-petit text-texte-secondaire">Enregistré à {{ heure }}</p>
                </div>
                <div v-if="refus" role="alert" class="flex items-center justify-between gap-3 font-bold text-retard">
                    <p>{{ refus }}</p>
                    <button type="button" class="min-h-12 rounded-xl px-2 underline underline-offset-4" @click="refusVu">Fermer</button>
                </div>
                <div v-if="envoi === 'deconnecte'" role="alert" class="flex flex-col gap-2 rounded-2xl bg-attention-fond p-3">
                    <p><strong>Vous êtes déconnecté.</strong> Le dernier changement n'est pas enregistré.</p>
                    <div class="grid grid-cols-2 gap-2.5">
                        <Button variant="secondary" @click="reessayer">Réessayer</Button>
                        <LienBouton href="/login">Se reconnecter</LienBouton>
                    </div>
                </div>
                <Button size="lg" :loading="preparation || !pret" @click="resumer">Relire et faire signer</Button>
            </div>
        </div>

        <!-- 2. Résumé -->
        <div v-else-if="vue === 'resume'" class="mt-4 flex flex-col gap-4">
            <p v-if="aSignaler.length === 0" class="rounded-2xl bg-ajour-fond p-4 text-xl font-bold text-ajour">{{ etat_des_lieux.entree ? 'La chambre est comme à l\'entrée.' : 'Tout est en bon état.' }}</p>
            <template v-else>
                <ul class="flex flex-col gap-2.5">
                    <li v-for="element in aSignaler" :key="element.id" class="rounded-2xl border-2 border-bordure bg-white p-4">
                        <p class="text-xl"><strong>{{ element.titre }}</strong> : {{ etatsElement[element.etat] }}</p>
                        <p v-if="element.avant" class="text-petit text-texte-secondaire wrap-anywhere">Entrée : {{ element.avant }}</p>
                        <p v-if="element.remarque" class="wrap-anywhere">{{ element.remarque }}</p>
                        <p v-if="element.photos.length > 0" class="text-petit text-texte-secondaire">{{ element.photos.length }} {{ element.photos.length > 1 ? 'photos' : 'photo' }}</p>
                    </li>
                </ul>
                <p>Tout le reste est {{ etat_des_lieux.entree ? 'comme à l\'entrée' : 'en bon état' }}.</p>
            </template>
            <p class="text-xl">{{ etat_des_lieux.sortie ? 'Rendu' : 'Remis au locataire' }} : <strong>{{ compter(saisie.cles, 'clé') }}{{ etat_des_lieux.entree ? ` sur ${etat_des_lieux.entree.cles}` : '' }}, {{ compter(saisie.badges, 'badge') }}{{ etat_des_lieux.entree && etat_des_lieux.entree.badges !== null ? ` sur ${etat_des_lieux.entree.badges}` : '' }}</strong></p>
            <div class="grid gap-2.5 sm:grid-cols-2">
                <Button variant="secondary" size="lg" @click="aller('saisie')">Modifier</Button>
                <LienBouton v-if="avec_contrat" :href="`/hotel/locataires/${etat_des_lieux.sejour}/contrat`" variante="principal" class="min-h-18">Lire le contrat et signer</LienBouton>
                <Button v-else size="lg" @click="aller('signature')">Faire signer</Button>
            </div>
            <button v-if="avec_contrat" type="button" class="min-h-12 self-start rounded-xl text-left font-bold underline underline-offset-4" @click="aller('signature')">Signer seulement l'état des lieux</button>
        </div>

        <!-- 3. Signature, ou son absence -->
        <div v-else-if="vue === 'signature'" class="mt-4 flex flex-col gap-4">
            <p>Donnez le téléphone à {{ etat_des_lieux.prenom }}. Signer veut dire&nbsp;: «&nbsp;je suis d'accord avec cet état des lieux&nbsp;».</p>
            <ZoneSignature ref="zone" :nom="etat_des_lieux.prenom" @change="signatureVide = $event" />
            <p v-if="manque ?? form.errors.signature" role="alert" class="font-bold text-retard">{{ manque ?? form.errors.signature }}</p>
            <p v-if="sansReseau" role="alert" class="font-bold text-retard">Pas de réseau. La signature est toujours là : réessayez.</p>
            <div class="grid grid-cols-2 gap-2.5">
                <Button variant="secondary" size="lg" :disabled="signatureVide || form.processing" @click="zone?.effacer()">Effacer</Button>
                <Button size="lg" :loading="form.processing" @click="terminer('screen')">Terminer</Button>
            </div>
            <button type="button" :disabled="form.processing" class="min-h-12 self-start rounded-xl text-left font-bold underline underline-offset-4" @click="terminer('paper')">Signer plutôt sur papier</button>
            <button type="button" :disabled="form.processing" class="min-h-12 self-start rounded-xl text-left font-bold underline underline-offset-4" @click="aller('refus')">{{ etat_des_lieux.prenom }} ne peut pas ou ne veut pas signer</button>
            <button type="button" class="min-h-12 self-start rounded-xl font-bold underline underline-offset-4" @click="aller('resume')">Retour</button>
        </div>

        <form v-else class="mt-4 flex flex-col gap-4" novalidate @submit.prevent="terminer('refused')">
            <label class="flex flex-col gap-2">
                <span class="text-xl font-bold">Pourquoi ?</span>
                <textarea v-model="form.motif" name="motif" rows="3" maxlength="300" class="w-full rounded-xl border-2 border-champ bg-white px-4 py-3 text-xl"></textarea>
            </label>
            <p>Ce motif sera écrit sur l'état des lieux.</p>
            <p v-if="form.errors.motif" role="alert" class="font-bold text-retard">{{ form.errors.motif }}</p>
            <p v-if="sansReseau" role="alert" class="font-bold text-retard">Pas de réseau. Réessayez.</p>
            <div class="grid gap-2.5 sm:grid-cols-2">
                <Button variant="secondary" size="lg" @click="aller('signature')">Retour</Button>
                <Button type="submit" size="lg" :loading="form.processing">Terminer sans signature</Button>
            </div>
        </form>
    </HotelLayout>
</template>
