<script setup lang="ts">
import { computed, ref } from 'vue';
import { useForm, usePage } from '@inertiajs/vue3';
import PublicLayout from '@/layouts/PublicLayout.vue';
import Button from '@/components/ui/Button.vue';
import Input from '@/components/ui/Input.vue';
import Textarea from '@/components/ui/Textarea.vue';
import Toast from '@/components/ui/Toast.vue';

withDefaults(
    defineProps<{
        // Jeton CSRF de l'envoi classique (avant le JavaScript)
        csrf?: string;
    }>(),
    { csrf: '' },
);

const page = usePage();
const form = useForm({ name: '', email: '', phone: '', message: '', site_web: '' });
const toast = ref<string | null>(null);

// Erreur hors validation (page expirée, trop d'envois), renvoyée par le serveur en message flash
const error = computed(() => page.props.flash?.error);

function submit(): void {
    form.post('/contact', {
        preserveScroll: true,
        // Confirmation à chaque envoi réussi (le texte du flash est identique d'un envoi à l'autre)
        onSuccess: (response) => {
            form.reset();
            toast.value = response.props.flash?.success ?? null;
        },
    });
}
</script>

<template>
    <PublicLayout>
        <Toast v-if="toast" :message="toast" @dismiss="toast = null" />

        <section class="mx-auto max-w-2xl px-4 py-16">
            <h1 class="text-3xl font-bold tracking-tight">Contact</h1>
            <p class="mt-3 text-neutre-700">Les champs marqués d'un astérisque sont obligatoires.</p>

            <p v-if="error" role="alert" class="mt-6 rounded-sm border-l-4 border-red-600 bg-red-50 px-4 py-3 text-red-800">{{ error }}</p>

            <!-- method/action/_token : envoi classique (POST, jamais les données dans l'adresse) si le
                 formulaire pré-rendu (SSR) est validé avant le chargement du JavaScript -->
            <form method="post" action="/contact" class="mt-8 space-y-5" novalidate @submit.prevent="submit">
                <input type="hidden" name="_token" :value="csrf">
                <Input v-model="form.name" label="Nom" name="name" autocomplete="name" required :error="form.errors.name" />
                <Input v-model="form.email" label="Adresse e-mail" type="email" name="email" autocomplete="email" required :error="form.errors.email" />
                <Input v-model="form.phone" label="Téléphone" type="tel" name="phone" autocomplete="tel" :error="form.errors.phone" />
                <Textarea v-model="form.message" label="Message" name="message" :rows="6" required :error="form.errors.message" />

                <!-- Champ piège pour les robots : invisible et hors navigation clavier -->
                <div class="absolute -left-[9999px]" aria-hidden="true">
                    <label>Site web <input v-model="form.site_web" type="text" name="site_web" tabindex="-1" autocomplete="off"></label>
                </div>

                <Button type="submit" :loading="form.processing">
                    {{ form.processing ? 'Envoi en cours…' : 'Envoyer le message' }}
                </Button>
            </form>
        </section>
    </PublicLayout>
</template>
