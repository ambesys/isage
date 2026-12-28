<script setup>
import { ask } from '../../../ask.js';
import { Link, useForm } from '@inertiajs/vue3';
import OrgWorkspace from '../../../components/OrgWorkspace.vue';
import InfoCard from '../../../components/InfoCard.vue';
import Field from '../../../components/Field.vue';

const props = defineProps({ workspace: Object, representatives: Array, invitations: Array, canManage: Boolean, roles: Array });
const base = `/app/org/${props.workspace.ulid}`;
const opt = { preserveScroll: true };
const rep = useForm({ email: '', role: 'editor' });
const removeRep = async (r) => (await ask(`Remove ${r.name}?`, 'Remove', { danger: true })) && rep.delete(`${base}/representatives/${r.id}`, opt);
</script>

<template>
    <OrgWorkspace :workspace="workspace" tab="Representatives">
        <section class="card">
            <h2 class="text-xl font-semibold">Representatives</h2>
            <ul class="mt-3 divide-y divide-line text-sm">
                <li v-for="r in representatives" :key="r.id" class="flex justify-between py-2">
                    <span>{{ r.name }} <span class="text-ink-subtle">· {{ r.role }}</span><span v-if="r.is_me" class="text-ink-subtle"> (you)</span></span>
                    <button v-if="canManage && !r.is_me" type="button" class="text-bad underline" @click="removeRep(r)">Remove<span class="sr-only"> {{ r.name }}</span></button>
                </li>
            </ul>
            <p v-if="rep.errors.member" class="mt-2 text-sm text-bad">{{ rep.errors.member }}</p>
            <div v-if="invitations.length" class="mt-4">
                <h3 class="text-sm font-semibold">Pending invitations</h3>
                <ul class="mt-1 divide-y divide-line text-sm">
                    <li v-for="i in invitations" :key="i.ulid" class="flex justify-between py-2">
                        <span>{{ i.email }} <span class="text-ink-subtle">· {{ i.role }} · expires {{ i.expires_at }}</span></span>
                        <button type="button" class="text-bad underline" @click="rep.delete(`${base}/invitations/${i.ulid}`, opt)">Withdraw</button>
                    </li>
                </ul>
            </div>
            <form v-if="canManage" class="mt-4 grid gap-3 sm:grid-cols-[1fr_10rem_auto] sm:items-end" @submit.prevent="rep.post(`${base}/representatives`, { ...opt, onSuccess: () => rep.reset('email') })">
                <Field v-model="rep.email" type="email" label="E-mail address to invite" :error="rep.errors.email || rep.errors.role" />
                <Field v-model="rep.role" type="select" label="Role" :options="roles" />
                <button class="btn-secondary" :disabled="rep.processing">Send invitation</button>
            </form>
        </section>
        <template #aside>
            <InfoCard title="Roles">
                <p><strong class="text-ink">Owner:</strong> everything, and can invite any role.</p>
                <p><strong class="text-ink">Admin:</strong> edits the page, confirms affiliations, invites editors and viewers.</p>
                <p><strong class="text-ink">Editor:</strong> edits the page.</p>
                <p><strong class="text-ink">Viewer:</strong> reads only.</p>
            </InfoCard>
            <InfoCard v-if="canManage" title="Invitations"><p>The person must accept while signed in with that e-mail address.</p></InfoCard>
            <InfoCard title="Do you want to leave?"><p>You can do that under <Link :href="`${base}/settings`" class="text-brand underline">Settings</Link>.</p></InfoCard>
        </template>
    </OrgWorkspace>
</template>
