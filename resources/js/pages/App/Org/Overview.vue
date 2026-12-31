<script setup>
import { computed } from 'vue';
import { Link, usePage } from '@inertiajs/vue3';
import NavIcon from '../../../components/NavIcon.vue';
import OrgWorkspace from '../../../components/OrgWorkspace.vue';
import CertificateCard from '../../../components/CertificateCard.vue';

const props = defineProps({ workspace: Object, summary: Object, rorFields: Array, representatives: Object, others: Array, parts: Object });
const base = `/app/org/${props.workspace.ulid}`;
const idLabel = computed(() => `${usePage().props.platform.settings.brand.short_name} ID`);
const m = computed(() => props.parts.membership?.membership);
const waiting = computed(() => props.parts.affiliations?.waiting ?? 0);
const todo = computed(() => [
    waiting.value && { title: waiting.value === 1 ? 'A member asks you to confirm an affiliation' : `${waiting.value} members ask you to confirm their affiliation`, text: `Oldest: ${props.parts.affiliations.oldest}`, href: `${base}/affiliations`, action: 'Open', icon: 'clipboard-check' },
    props.rorFields.length && { title: 'ROR has new details', text: props.rorFields.join(', '), href: `${base}/ror`, action: 'Compare', icon: 'replace' },
    m.value?.needs_printable_name && props.parts.membership.manage && { title: 'The certificate needs the name in Latin letters', text: 'Our PDF generator cannot print the current writing system.', href: `${base}/settings`, action: 'Add it', icon: 'file-text' },
].filter(Boolean));
const plural = (n, word) => `${n} ${word}${n === 1 ? '' : 's'}`;
const people = computed(() => Object.entries(props.representatives).map(([role, n]) => plural(n, role)).join(' · '));
const missing = computed(() => [!props.summary.logo_url && 'logo', !props.summary.has_description && 'description', !props.summary.website_url && 'website'].filter(Boolean));
</script>

<template>
    <OrgWorkspace :workspace="workspace" tab="Overview">
        <div class="grid grid-cols-1 gap-6">
            <section class="card" aria-labelledby="todo-h">
                <h2 id="todo-h" class="text-xl font-semibold">To do</h2>
                <ul v-if="todo.length" class="mt-2 divide-y divide-line">
                    <li v-for="t in todo" :key="t.href" class="flex items-center gap-4 py-3">
                        <NavIcon :name="t.icon" class="hidden size-6 shrink-0 text-secondary sm:block" />
                        <div class="min-w-0 flex-1"><p class="font-semibold">{{ t.title }}</p><p class="text-sm text-ink-muted">{{ t.text }}</p></div>
                        <Link :href="t.href" class="btn-secondary shrink-0">{{ t.action }}<span class="sr-only">: {{ t.title }}</span></Link>
                    </li>
                </ul>
                <p v-else class="mt-2 text-sm text-ink-muted">Nothing is waiting for you.</p>
            </section>

            <section v-if="m" class="card" aria-labelledby="mem-h">
                <h2 id="mem-h" class="text-xl font-semibold">Membership</h2>
                <p class="mt-2 text-sm text-ink-muted">{{ idLabel }}</p>
                <p class="font-mono text-2xl font-semibold">{{ m.public_id ?? 'Pending' }}</p>
                <p class="mt-1 text-sm text-ink-muted">{{ m.category }} · {{ m.status }}<template v-if="m.activated_at"> · member since {{ m.activated_at }}</template></p>
                <p v-if="m.verify_url" class="mt-3 text-sm">Public verification page: <a :href="m.verify_url" class="break-all text-brand underline">{{ m.verify_url }}</a></p>
            </section>
            <p v-else class="card text-sm text-ink-muted">The organization receives its {{ idLabel }} once its claim has been approved.</p>

            <CertificateCard v-if="m" :membership="m" :manage="parts.membership.manage" :share-url="parts.membership.share_url">
                <template #name>Add the name in Latin letters under <Link :href="`${base}/settings`" class="underline">Settings</Link> and we will create the certificate.</template>
            </CertificateCard>

            <section class="card flex items-start gap-4" aria-labelledby="page-h">
                <img v-if="summary.logo_url" :src="summary.logo_url" alt="Current logo" class="h-16 w-16 shrink-0 rounded border border-line object-contain" />
                <div class="min-w-0">
                    <h2 id="page-h" class="text-xl font-semibold">Page details</h2>
                    <p class="mt-1 text-sm text-ink-muted">{{ plural(summary.departments, 'unit') }} · {{ plural(summary.identifiers, 'identifier') }}<template v-if="missing.length"> · still empty: {{ missing.join(', ') }}</template></p>
                    <p class="mt-2 text-sm"><Link :href="`${base}/edit`" class="text-brand underline">{{ workspace.can_update ? 'Edit page' : 'See details' }}</Link></p>
                </div>
            </section>
        </div>
        <template #aside>
            <section class="card" aria-labelledby="orgs-h">
                <h2 id="orgs-h" class="eyebrow">Organizations I manage</h2>
                <ul class="mt-2 space-y-1 text-sm">
                    <li class="font-semibold">{{ workspace.name }}</li>
                    <li v-for="o in others" :key="o.ulid"><Link :href="`/app/org/${o.ulid}`" class="text-brand underline">{{ o.name }}</Link></li>
                    <li><Link href="/app/organizations" class="text-brand underline">See all, claim or register another</Link></li>
                </ul>
            </section>
            <section class="card" aria-labelledby="people-h">
                <h2 id="people-h" class="eyebrow">Representatives</h2>
                <p class="mt-2 text-sm">{{ people }}</p>
                <p class="mt-1 text-sm"><Link :href="`${base}/representatives`" class="text-brand underline">See who they are</Link></p>
            </section>
            <section v-if="m?.history.length" class="card" aria-labelledby="hist-h">
                <h2 id="hist-h" class="eyebrow">Membership history</h2>
                <ul class="mt-3 space-y-1 text-sm">
                    <li v-for="(h, i) in m.history" :key="i"><span class="text-ink-subtle">{{ h.at }}</span> · {{ h.to }} <span class="text-ink-muted">({{ h.reason }})</span></li>
                </ul>
            </section>
        </template>
    </OrgWorkspace>
</template>
