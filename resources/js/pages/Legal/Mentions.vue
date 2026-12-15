<script setup lang="ts">
import PublicLayout from '@/layouts/PublicLayout.vue';
import { useCompany } from '@/composables/useCompany';

// Modèle de mentions légales (LCEN, art. 6) : à faire relire par le client avant la mise en ligne.
const { company, value } = useCompany();
</script>

<template>
    <PublicLayout>
        <article class="mx-auto max-w-3xl px-4 py-16 text-neutre-700">
            <h1 class="text-3xl font-bold tracking-tight text-neutre-900">Mentions légales</h1>

            <h2 class="mt-10 text-xl font-semibold text-neutre-900">Éditeur du site</h2>
            <p v-if="company.individual_publisher" class="mt-3">
                {{ value('name') }}<br>
                Éditeur en nom propre<br>
                Domicile : {{ value('address') }}<br>
                E-mail : <a v-if="company.email" :href="`mailto:${company.email}`" class="text-primary-700 underline">{{ company.email }}</a><span v-else>{{ value('email') }}</span><br>
                Téléphone : {{ value('phone') }}
            </p>
            <p v-else class="mt-3">
                {{ value('name') }}, {{ value('legal_form') }}<span v-if="company.capital"> au capital de {{ company.capital }}</span>.<br>
                Siège social : {{ value('address') }}<br>
                SIRET : {{ value('siret') }}<span v-if="company.rcs"> — {{ company.rcs }}</span><br>
                <span v-if="company.vat">N° de TVA intracommunautaire : {{ company.vat }}<br></span>
                E-mail : <a v-if="company.email" :href="`mailto:${company.email}`" class="text-primary-700 underline">{{ company.email }}</a><span v-else>{{ value('email') }}</span><br>
                Téléphone : {{ value('phone') }}
            </p>
            <p class="mt-3">Directeur de la publication : {{ value('publication_director') }}</p>

            <h2 class="mt-10 text-xl font-semibold text-neutre-900">Hébergeur</h2>
            <p class="mt-3">
                {{ value('host.name') }}<br>
                {{ value('host.address') }}<br>
                Téléphone : {{ value('host.phone') }}
            </p>

            <h2 class="mt-10 text-xl font-semibold text-neutre-900">Propriété intellectuelle</h2>
            <p class="mt-3">
                L'ensemble des contenus de ce site (textes, images, logos) est la propriété de {{ value('name') }}
                ou de ses partenaires. Toute reproduction sans autorisation préalable est interdite.
            </p>

            <h2 class="mt-10 text-xl font-semibold text-neutre-900">Données personnelles</h2>
            <p class="mt-3">
                Le traitement des données collectées sur ce site est décrit dans la
                <a href="/confidentialite" class="text-primary-700 underline">politique de confidentialité</a>.
            </p>
        </article>
    </PublicLayout>
</template>
