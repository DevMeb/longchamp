<script setup lang="ts">
// Un seul document, une seule signature : contrat, règlement intérieur et état des lieux (décision du 30/12/2026).
import { computed, ref, useTemplateRef } from 'vue';
import { Link, router, useForm } from '@inertiajs/vue3';
import Button from '@/components/ui/Button.vue';
import Choix from '@/components/ui/Choix.vue';
import DocumentActions from '@/components/ui/DocumentActions.vue';
import Icone from '@/components/ui/Icone.vue';
import Input from '@/components/ui/Input.vue';
import LienBouton from '@/components/ui/LienBouton.vue';
import LienRetour from '@/components/ui/LienRetour.vue';
import ZoneSignature from '@/components/ui/ZoneSignature.vue';
import HotelLayout from '@/layouts/HotelLayout.vue';
import type { LigneContrat } from '@/types/hotel';
import { reduirePhoto } from '@/utils/photo';

interface Contenu {
    chambre: string;
    articles: { titre: string; textes: string[] }[];
    reglement: { titre: string; regles: string[] }[];
    etat_des_lieux: { cles: number | null; badges: number | null; elements: { titre: string; etat: string; remarque: string | null }[]; photos: number } | null;
}

const props = defineProps<{
    contrat: {
        sejour: number; nom: string; prenom: string; valide: boolean; contenu: Contenu | null; empreinte: string | null;
        etat_des_lieux: { id: number | null; obligatoire: boolean; termine: boolean };
        tuteur: string | null; signe: (LigneContrat & { pages: number[] }) | null;
    };
}>();

const adresse = computed(() => `/hotel/locataires/${props.contrat.sejour}`);
const zone = useTemplateRef<InstanceType<typeof ZoneSignature>>('zone');
const vide = ref(true);
const manque = ref<string | null>(null);
const preparation = ref(false);
const form = useForm<{ mode: 'screen' | 'paper'; empreinte: string; signature: File | null; tuteur: string }>({ mode: 'screen', empreinte: '', signature: null, tuteur: '' });
const qui = ref<'locataire' | 'tuteur' | null>('locataire');
const edl = computed(() => props.contrat.contenu?.etat_des_lieux ?? null);
const compter = (nombre: number | null, mot: string): string => `${nombre ?? 0} ${mot}${(nombre ?? 0) > 1 ? 's' : ''}`;
// Numérotation continue, comme sur le PDF
const debuts = computed(() => (props.contrat.contenu?.reglement ?? []).map((_, rang, parties) => parties.slice(0, rang).reduce((total, p) => total + p.regles.length, 1)));

function choisirQui(choix: 'locataire' | 'tuteur' | null): void {
    qui.value = choix;
    form.tuteur = choix === 'tuteur' ? (props.contrat.tuteur ?? '') : '';
}

async function signer(mode: 'screen' | 'paper'): Promise<void> {
    if (preparation.value || form.processing) return;
    if (qui.value === 'tuteur' && form.tuteur.trim() === '') {
        manque.value = 'Écrivez le nom du tuteur qui signe.';

        return;
    }
    preparation.value = true;
    const image = mode === 'screen' ? await zone.value?.image() : null;
    preparation.value = false;
    if (mode === 'screen' && !image) {
        manque.value = 'La signature est vide. Faites signer dans le cadre.';

        return;
    }
    manque.value = null;
    form.mode = mode;
    form.empreinte = props.contrat.empreinte ?? '';
    form.signature = image ? new File([image], 'signature.png', { type: 'image/png' }) : null;
    form.post(`${adresse.value}/contrat`, { onNetworkError: () => { manque.value = 'Pas de réseau. La signature est toujours là : réessayez.'; } });
}

const page = useForm<{ photo: File | null }>({ photo: null });
async function photographier(evenement: Event): Promise<void> {
    const champ = evenement.target as HTMLInputElement;
    const fichier = champ.files?.[0];
    champ.value = '';
    if (!fichier || props.contrat.signe === null) return;
    page.photo = await reduirePhoto(fichier, 'page.jpg');
    page.post(`/hotel/contrats/${props.contrat.signe.id}/papier`, { preserveScroll: true });
}

const refaire = ref(false);
const enCours = ref(false);
function envoyer(vers: string): void {
    router.post(vers, {}, { onStart: () => { enCours.value = true; }, onFinish: () => { enCours.value = false; refaire.value = false; } });
}
</script>

<template>
    <HotelLayout titre="Contrat" formulaire>
        <LienRetour :href="adresse">Sa fiche</LienRetour>
        <h1 class="font-titre text-titre font-bold">Contrat</h1>
        <p class="text-xl text-texte-secondaire">{{ contrat.nom }}<template v-if="contrat.contenu"> · {{ contrat.contenu.chambre }}</template></p>

        <!-- Signé, ou à signer sur papier -->
        <div v-if="contrat.signe" class="mt-5 flex flex-col gap-4">
            <p v-if="contrat.signe.a_photographier" class="rounded-2xl bg-attention-fond p-4"><strong>Il reste à le faire signer.</strong> Imprimez-le, signez tous les deux, puis prenez chaque page signée en photo.</p>
            <p v-else class="flex items-center gap-3 rounded-2xl bg-ajour-fond p-4 text-xl font-bold text-ajour"><Icone nom="coche" />Contrat {{ contrat.signe.numero }} signé le {{ contrat.signe.date }}</p>
            <DocumentActions :adresse="`/hotel/contrats/${contrat.signe.id}/pdf`" :fichier="`contrat-${contrat.signe.numero}.pdf`" :titre="`Contrat ${contrat.signe.numero}`">{{ contrat.signe.a_photographier ? 'Ouvrir pour imprimer' : 'Voir le PDF' }}</DocumentActions>
            <Link v-for="(photo, rang) in contrat.signe.pages" :key="photo" :href="`/hotel/contrats/${contrat.signe.id}/photos/${photo}/voir`" class="flex min-h-15 items-center rounded-xl border-2 border-bordure bg-white px-4 font-bold">Papier signé, page {{ rang + 1 }}</Link>
            <label v-if="contrat.signe.a_photographier || contrat.signe.pages.length > 0" class="flex min-h-18 cursor-pointer items-center justify-center gap-3 rounded-2xl bg-anthracite px-4 text-center text-xl font-bold text-white hover:bg-anthracite-fonce has-focus-visible:outline-3 has-focus-visible:outline-offset-3 has-focus-visible:outline-caf">
                <Icone nom="photo" /><span>{{ page.processing ? 'Envoi de la photo…' : contrat.signe.pages.length === 0 ? 'Prendre en photo le papier signé' : 'Ajouter une page' }}</span>
                <input type="file" accept="image/jpeg,image/png" capture="environment" name="papier" :disabled="page.processing" class="sr-only" @change="photographier">
            </label>
            <p v-if="page.errors.photo" role="alert" class="font-bold text-retard">{{ page.errors.photo }}</p>
            <button v-if="!refaire" type="button" class="min-h-12 self-start rounded-xl font-bold text-retard underline underline-offset-4" @click="refaire = true">Une erreur ? Refaire le contrat</button>
            <div v-else class="flex flex-col gap-2.5 rounded-2xl border-3 border-anthracite bg-white p-4">
                <p>Celui-ci reste lisible, marqué « remplacé ». Il faudra faire signer le nouveau.</p>
                <Button variant="danger" :loading="enCours" @click="envoyer(`/hotel/contrats/${contrat.signe.id}/refaire`)">Oui, le refaire</Button>
                <Button variant="secondary" @click="refaire = false">Ne rien changer</Button>
            </div>
        </div>

        <!-- À lire, puis à signer -->
        <div v-else-if="contrat.contenu" class="mt-5 flex flex-col gap-5">
            <p v-if="!contrat.valide" class="rounded-2xl bg-attention-fond p-4"><strong>Projet : pas encore à signer.</strong> Le texte doit d'abord être validé.</p>
            <div v-if="contrat.valide && contrat.etat_des_lieux.id === null" class="flex flex-col gap-3 rounded-2xl bg-attention-fond p-4">
                <p>{{ contrat.etat_des_lieux.obligatoire ? 'Faites d\'abord l\'état des lieux : il se signe avec le contrat.' : 'Pas d\'état des lieux pour cette chambre. Vous pouvez en faire un avant de signer.' }}</p>
                <Button :variant="contrat.etat_des_lieux.obligatoire ? 'primary' : 'secondary'" :loading="enCours" @click="envoyer(`${adresse}/etat-des-lieux`)">Faire l'état des lieux</Button>
            </div>

            <article class="flex flex-col gap-4 rounded-2xl border-2 border-bordure bg-white p-4">
                <h2 class="text-2xl font-bold">1. Le contrat</h2>
                <section v-for="(article, rang) in contrat.contenu.articles" :key="article.titre" class="flex flex-col gap-1">
                    <h3 class="font-bold">{{ rang + 1 }}. {{ article.titre }}</h3>
                    <p v-for="texte in article.textes" :key="texte">{{ texte }}</p>
                </section>
            </article>
            <article class="flex flex-col gap-4 rounded-2xl border-2 border-bordure bg-white p-4">
                <h2 class="text-2xl font-bold">2. Le règlement intérieur</h2>
                <section v-for="(partie, rang) in contrat.contenu.reglement" :key="partie.titre">
                    <h3 class="font-bold">{{ partie.titre }}</h3>
                    <ol :start="debuts[rang]" class="list-decimal space-y-1 pl-7"><li v-for="regle in partie.regles" :key="regle">{{ regle }}</li></ol>
                </section>
            </article>
            <article v-if="edl" class="flex flex-col gap-2.5 rounded-2xl border-2 border-bordure bg-white p-4">
                <h2 class="text-2xl font-bold">3. L'état des lieux</h2>
                <p class="text-xl">Remis : <strong>{{ compter(edl.cles, 'clé') }}, {{ compter(edl.badges, 'badge') }}</strong></p>
                <ul class="flex flex-col divide-y divide-bordure">
                    <li v-for="element in edl.elements" :key="element.titre" class="flex flex-col py-1.5"><span class="flex justify-between gap-3"><span>{{ element.titre }}</span><strong>{{ element.etat }}</strong></span><span v-if="element.remarque" class="text-petit text-texte-secondaire wrap-anywhere">{{ element.remarque }}</span></li>
                </ul>
                <p v-if="edl.photos > 0" class="text-petit text-texte-secondaire">{{ compter(edl.photos, 'photo') }}, sur le PDF.</p>
                <Link v-if="contrat.valide && !contrat.etat_des_lieux.termine && contrat.etat_des_lieux.id" :href="`/hotel/etats-des-lieux/${contrat.etat_des_lieux.id}`" class="flex min-h-12 items-center self-start rounded-xl font-bold underline underline-offset-4">Modifier l'état des lieux</Link>
            </article>

            <LienBouton v-if="!contrat.valide" :href="`${adresse}/contrat/projet/voir`" icone="facture">Voir le projet en PDF</LienBouton>
            <section v-else-if="!contrat.etat_des_lieux.obligatoire" aria-labelledby="signer" class="flex flex-col gap-4 rounded-2xl border-3 border-anthracite bg-white p-4">
                <h2 id="signer" class="text-2xl font-bold">Une seule signature</h2>
                <p>Signer veut dire&nbsp;: «&nbsp;j'ai lu et j'accepte le contrat{{ edl ? ', le règlement intérieur et l\'état des lieux' : ' et le règlement intérieur' }}&nbsp;».</p>
                <template v-if="contrat.tuteur">
                    <Choix :model-value="qui" legende="Qui signe ?" :colonnes="2" :options="[{ valeur: 'locataire', titre: contrat.prenom }, { valeur: 'tuteur', titre: 'Son tuteur' }]" @update:model-value="choisirQui" />
                    <Input v-if="qui === 'tuteur'" v-model="form.tuteur" label="Nom de la personne qui signe" name="tuteur" autocomplete="off" maxlength="120" :error="form.errors.tuteur" />
                </template>
                <ZoneSignature ref="zone" :nom="qui === 'tuteur' ? form.tuteur : contrat.prenom" @change="vide = $event" />
                <p v-if="manque ?? form.errors.signature" role="alert" class="font-bold text-retard">{{ manque ?? form.errors.signature }}</p>
                <div class="grid grid-cols-2 gap-2.5">
                    <Button variant="secondary" size="lg" :disabled="vide || form.processing" @click="zone?.effacer()">Effacer</Button>
                    <Button size="lg" :loading="form.processing || preparation" @click="signer('screen')">Signer</Button>
                </div>
                <button type="button" :disabled="form.processing" class="min-h-12 self-start rounded-xl text-left font-bold underline underline-offset-4" @click="signer('paper')">Signer plutôt sur papier</button>
            </section>
        </div>
    </HotelLayout>
</template>
