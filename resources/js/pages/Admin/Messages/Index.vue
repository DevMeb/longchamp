<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import AdminLayout from '@/layouts/AdminLayout.vue';
import type { MessageContact, Pagination } from '@/types/global';

defineProps<{
    // ContactMessageController::index() : id, name, email, created_at
    messages: Pagination<Pick<MessageContact, 'id' | 'name' | 'email' | 'created_at'>>;
}>();

const date = (iso: string): string => new Date(iso).toLocaleString('fr-FR', { dateStyle: 'short', timeStyle: 'short' });
</script>

<template>
    <AdminLayout title="Messages de contact">
        <p v-if="messages.data.length === 0" class="rounded-md border border-dashed border-neutre-300 bg-white px-6 py-12 text-center text-neutre-700">
            Aucun message pour l'instant.
        </p>

        <div v-else class="overflow-x-auto rounded-md border border-neutre-200 bg-white">
            <table class="w-full text-left text-sm">
                <thead class="border-b border-neutre-200 bg-neutre-50 text-neutre-700">
                    <tr>
                        <th scope="col" class="px-4 py-3 font-semibold">Reçu le</th>
                        <th scope="col" class="px-4 py-3 font-semibold">Nom</th>
                        <th scope="col" class="px-4 py-3 font-semibold">E-mail</th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="m in messages.data" :key="m.id" class="border-b border-neutre-100 last:border-0 hover:bg-neutre-50">
                        <td class="whitespace-nowrap px-4 py-3 text-neutre-700">{{ date(m.created_at) }}</td>
                        <td class="px-4 py-3">
                            <Link :href="`/admin/messages/${m.id}`" class="rounded-sm font-medium text-primary-700 hover:underline focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary-600">{{ m.name }}</Link>
                        </td>
                        <td class="px-4 py-3 text-neutre-700">{{ m.email }}</td>
                    </tr>
                </tbody>
            </table>
        </div>

        <nav v-if="messages.last_page > 1" aria-label="Pagination" class="mt-6 flex justify-between text-sm">
            <Link v-if="messages.prev_page_url" :href="messages.prev_page_url" class="rounded-sm font-medium text-primary-700 hover:underline">← Plus récents</Link>
            <span v-else></span>
            <Link v-if="messages.next_page_url" :href="messages.next_page_url" class="rounded-sm font-medium text-primary-700 hover:underline">Plus anciens →</Link>
        </nav>
    </AdminLayout>
</template>
