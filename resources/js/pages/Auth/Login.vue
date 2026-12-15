<script setup lang="ts">
// Maquette : V1Connexion
import { Head, useForm } from '@inertiajs/vue3';
import Button from '@/components/ui/Button.vue';
import Icone from '@/components/ui/Icone.vue';
import Input from '@/components/ui/Input.vue';
import Messages from '@/components/ui/Messages.vue';

const form = useForm({ email: '', password: '', remember: true });

function entrer(): void {
    form.post('/login', { onFinish: () => form.reset('password') });
}
</script>

<template>
    <Head title="Connexion" />
    <Messages />

    <main class="mx-auto flex min-h-dvh max-w-md flex-col gap-7 px-6 pb-8 pt-16">
        <div class="flex flex-col items-center gap-3.5 text-center">
            <img src="/icones/icone-192.png?v=1" alt="" width="96" height="96" class="size-24">
            <h1 class="font-titre text-titre font-bold uppercase tracking-wider">Le Longchamp</h1>
            <p class="font-titre text-petit font-medium uppercase tracking-[0.2em]">Hôtel</p>
            <p class="text-xl text-texte-secondaire">Entrez vos codes pour commencer</p>
        </div>

        <form class="flex flex-col gap-5.5" novalidate @submit.prevent="entrer">
            <Input v-model="form.email" label="Votre e-mail" type="email" name="email" autocomplete="username" autocapitalize="none" required :error="form.errors.email" />
            <Input v-model="form.password" label="Votre mot de passe" type="password" name="password" autocomplete="current-password" required :error="form.errors.password" />
            <label class="flex min-h-12 items-center gap-3.5 text-xl">
                <input v-model="form.remember" type="checkbox" name="remember" class="size-7 accent-anthracite">
                Rester connecté sur ce téléphone
            </label>
            <Button type="submit" size="lg" :loading="form.processing">
                <template #icone><Icone nom="cadenas" /></template>
                Entrer
            </Button>
        </form>

        <p class="mt-auto text-center text-petit text-texte-secondaire">Mot de passe oublié ? Demandez à Mehdi.</p>
    </main>
</template>
