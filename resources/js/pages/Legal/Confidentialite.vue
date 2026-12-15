<script setup lang="ts">
import { computed } from 'vue';
import { usePage } from '@inertiajs/vue3';
import PublicLayout from '@/layouts/PublicLayout.vue';
import { useCompany } from '@/composables/useCompany';

// Modèle de politique de confidentialité (RGPD) : à faire relire par le client avant la mise en ligne.
// Ne décrire que ce que le site collecte réellement.
const { company, value } = useCompany();
const analyticsEnabled = computed(() => usePage().props.analytics?.enabled === true);
</script>

<template>
    <PublicLayout>
        <article class="mx-auto max-w-3xl px-4 py-16 text-neutre-700">
            <h1 class="text-3xl font-bold tracking-tight text-neutre-900">Politique de confidentialité</h1>

            <h2 class="mt-10 text-xl font-semibold text-neutre-900">Responsable du traitement</h2>
            <p class="mt-3">
                {{ value('name') }}, {{ value('address') }}.
                Contact : <a :href="`mailto:${company.email}`" class="text-primary-700 underline">{{ value('email') }}</a>.
            </p>

            <h2 class="mt-10 text-xl font-semibold text-neutre-900">Formulaire de contact</h2>
            <p class="mt-3">
                Les informations saisies dans le formulaire de contact (nom, adresse e-mail, téléphone facultatif, message)
                servent uniquement à répondre à votre demande. Elles sont destinées à {{ value('name') }},
                ne sont ni vendues ni transmises à des tiers, et sont conservées 12 mois au plus.
            </p>

            <h2 class="mt-10 text-xl font-semibold text-neutre-900">Cookies</h2>
            <p class="mt-3">
                Le site n'utilise que des cookies techniques, indispensables à son fonctionnement
                (session et protection des formulaires contre les envois frauduleux). Ils ne nécessitent pas de consentement.
            </p>

            <template v-if="analyticsEnabled">
                <h2 class="mt-10 text-xl font-semibold text-neutre-900">Mesure d'audience</h2>
                <p class="mt-3">
                    Le site mesure sa fréquentation avec un outil installé sur le même serveur que le site, sans cookie
                    et sans collecte de données permettant de vous identifier. Les statistiques produites sont anonymes,
                    réservées à {{ value('name') }}, et ne servent qu'à améliorer le site.
                </p>
            </template>

            <h2 class="mt-10 text-xl font-semibold text-neutre-900">Vos droits</h2>
            <p class="mt-3">
                Vous disposez d'un droit d'accès, de rectification, d'effacement, d'opposition et de limitation du traitement
                de vos données. Pour les exercer, écrivez à
                <a :href="`mailto:${company.email}`" class="text-primary-700 underline">{{ value('email') }}</a>.
                Vous pouvez aussi adresser une réclamation à la CNIL (www.cnil.fr).
            </p>
        </article>
    </PublicLayout>
</template>
