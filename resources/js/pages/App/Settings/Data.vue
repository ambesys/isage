<script setup>
import { useForm, router } from '@inertiajs/vue3';
import SettingsPage from '../../../components/SettingsPage.vue';
import InfoCard from '../../../components/InfoCard.vue';
import Field from '../../../components/Field.vue';
import ConfirmIdentity from '../../../components/ConfirmIdentity.vue';

defineProps({ exports: Array, deletion: Object, coolingOffDays: Number, isStaff: Boolean, identity: Object });
const exportForm = useForm({});
const del = useForm({ password: '', reason: '', confirm: false });
</script>

<template>
    <SettingsPage tab="Your data">
        <div class="grid grid-cols-1 gap-6">
            <section class="form-card space-y-3">
                <h2 class="text-xl font-semibold">Download your data</h2>
                <p class="text-sm text-ink-muted">Get a ZIP file with everything we hold about you: account, profile, membership and certificates, verification requests and notifications. We will e-mail you a download link that works for 7 days.</p>
                <button type="button" class="btn-primary" :disabled="exportForm.processing" @click="exportForm.post('/app/settings/data/export', { preserveScroll: true })">Request export</button>
                <p v-if="exportForm.errors.export" class="text-sm text-bad">{{ exportForm.errors.export }}</p>
                <ul v-if="exports.length" class="divide-y divide-line text-sm">
                    <li v-for="e in exports" :key="e.ulid" class="py-2">{{ e.requested_at }} · {{ e.status }}<span v-if="e.size_kb"> · {{ e.size_kb }} kB</span><span v-if="e.downloadable"> · link in your e-mail and notifications (expires {{ e.expires_at }})</span></li>
                </ul>
            </section>

            <section class="form-card space-y-3" aria-labelledby="del-h">
                <h2 id="del-h" class="text-xl font-semibold text-bad">Delete your account</h2>
                <template v-if="deletion">
                    <p role="status" class="text-sm">Your account will be deleted on <strong>{{ deletion.scheduled_for }}</strong> (UTC).</p>
                    <button type="button" class="btn-primary" @click="router.post('/app/settings/data/delete/cancel', {}, { preserveScroll: true })">Cancel deletion</button>
                </template>
                <template v-else>
                    <p class="text-sm text-ink-muted">After {{ coolingOffDays }} days your profile, documents and personal details are removed. You can cancel during that time. Your {{ $page.props.platform.settings.brand.short_name }} ID is never reused: it will show as "closed" on the verification page, without your name. Consider downloading your data first.</p>
                    <p v-if="isStaff" class="text-sm text-warn">Staff accounts must have their staff roles removed before they can be deleted.</p>
                    <form v-else class="space-y-3" @submit.prevent="del.post('/app/settings/data/delete', { preserveScroll: true, onSuccess: () => del.reset() })">
                        <Field v-model="del.reason" type="textarea" label="Why are you leaving? (optional)" :maxlength="1000" />
                        <ConfirmIdentity v-model="del.password" :identity="identity" page="data" :error="del.errors.password" />
                        <Field v-model="del.confirm" type="checkbox" label="I understand my account will be deleted after the cooling-off period" :error="del.errors.confirm" />
                        <button class="btn-secondary text-bad" :disabled="del.processing || !(identity.has_password || identity.confirmed)">Delete my account</button>
                    </form>
                </template>
            </section>
        </div>
        <template #aside>
            <InfoCard title="What we keep and for how long"><p>The <a href="/privacy" class="text-brand underline">privacy policy</a> lists what we collect, who sees it and when it is deleted.</p></InfoCard>
        </template>
    </SettingsPage>
</template>
