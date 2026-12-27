<script setup>
import { Link, useForm } from '@inertiajs/vue3';
import AdminLayout from '../../../layouts/AdminLayout.vue';

const props = defineProps({ message: Object, member: Object });
const form = useForm({ open: !props.message.open });
</script>

<template>
    <AdminLayout title="Contact message">
        <p class="mb-4 text-sm"><Link href="/admin/messages" class="text-brand underline">All messages</Link></p>
        <article class="card break-words">
            <h2 class="text-xl font-semibold">{{ message.subject }}</h2>
            <p class="mt-1 text-sm text-ink-muted">{{ message.category }} · {{ message.sent }}</p>
            <p class="mt-4 text-sm"><strong>{{ message.name }}</strong>, {{ message.email }}</p>
            <p v-if="member" class="mt-1 text-sm text-ink-muted">
                Sent while signed in as <Link v-if="member.url" :href="member.url" class="text-brand underline">{{ member.name }}</Link><template v-else>{{ member.name }}</template>.
                <span v-if="!member.same_email" class="text-warn">The address differs from the one on the account.</span>
            </p>
            <p v-else class="mt-1 text-sm text-ink-muted">Sent without signing in, so the name and address are not checked. Do not share account details in your answer.</p>
            <p class="mt-6 max-w-reading whitespace-pre-line leading-relaxed">{{ message.body }}</p>
            <div class="mt-8 flex flex-wrap items-center gap-3">
                <a :href="message.reply" class="btn-primary">Answer by e-mail</a>
                <button type="button" class="btn-secondary" :disabled="form.processing" @click="form.put(`/admin/messages/${message.id}`)">{{ message.open ? 'Close message' : 'Open again' }}</button>
            </div>
            <p class="mt-3 text-sm text-ink-subtle">{{ message.closed ? `Closed ${message.closed}.` : 'Your own mail app opens. Close the message after you have answered.' }}</p>
        </article>
    </AdminLayout>
</template>
