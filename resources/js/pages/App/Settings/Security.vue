<script setup>
// Two-factor setup uses Fortify's endpoints via native form posts (they
// require password confirmation, which is a full-page Fortify flow).
import { ref, onMounted } from 'vue';
import { router, useForm } from '@inertiajs/vue3';
import AppLayout from '../../../layouts/AppLayout.vue';
import SettingsMenu from '../../../components/SettingsMenu.vue';
import InfoCard from '../../../components/InfoCard.vue';
import Field from '../../../components/Field.vue';
import { csrfToken } from '../../../csrf';

const props = defineProps({ twoFactor: Object, google: Object, status: String });
const qr = ref(null);
const recovery = ref([]);
const password = useForm({ current_password: '', password: '', password_confirmation: '' });

async function getJson(url) {
    const res = await fetch(url, { headers: { Accept: 'application/json' } });
    return res.ok ? res.json() : null;
}
onMounted(async () => {
    if (props.twoFactor.enabled && !props.twoFactor.confirmed) qr.value = (await getJson('/user/two-factor-qr-code'))?.svg ?? null;
    if (props.twoFactor.confirmed && props.status === 'two-factor-authentication-confirmed') recovery.value = (await getJson('/user/two-factor-recovery-codes')) ?? [];
});
async function showRecovery() { recovery.value = (await getJson('/user/two-factor-recovery-codes')) ?? []; }
const busy = ref(false);
const connectGoogle = () => router.post('/app/settings/google', {}, { onStart: () => { busy.value = true; }, onFinish: () => { busy.value = false; } });
const disconnectGoogle = () => { if (confirm('Disconnect Google? You then sign in with your e-mail address and password only.')) router.delete('/app/settings/google', { preserveScroll: true }); };
const savePassword = () => password.put('/app/settings/password', { preserveScroll: true, onSuccess: () => password.reset() });
</script>

<template>
    <AppLayout title="Security">
        <section class="form-card">
            <h2 class="text-xl font-semibold">Two-factor authentication</h2>
            <p class="mt-1 text-sm text-ink-muted">
                Adds a one-time code from an authenticator app when you sign in.
                <strong v-if="twoFactor.required">Required for staff accounts.</strong>
            </p>

            <div v-if="!twoFactor.enabled" class="mt-4">
                <form method="post" action="/user/two-factor-authentication">
                    <input type="hidden" name="_token" :value="csrfToken()" />
                    <button class="btn-primary">Enable two-factor authentication</button>
                </form>
            </div>

            <div v-else-if="!twoFactor.confirmed" class="mt-4 space-y-4">
                <p class="text-sm">Scan this QR code with your authenticator app, then enter the 6-digit code to confirm.</p>
                <div v-if="qr" class="inline-block rounded-md border border-line bg-paper p-3" v-html="qr" />
                <form method="post" action="/user/confirmed-two-factor-authentication" class="flex max-w-sm items-end gap-2">
                    <input type="hidden" name="_token" :value="csrfToken()" />
                    <label class="block flex-1 text-sm">Code<input name="code" inputmode="numeric" autocomplete="one-time-code" required class="mt-1 block w-full rounded-md border border-line px-3 py-2" /></label>
                    <button class="btn-primary">Confirm</button>
                </form>
            </div>

            <div v-else class="mt-4 space-y-4">
                <p class="text-sm text-ok">Two-factor authentication is on.</p>
                <div v-if="recovery.length" class="rounded-md border border-line bg-paper-alt p-4">
                    <p class="text-sm font-semibold">Recovery codes. Store them somewhere safe. Each code works once.</p>
                    <ul class="mt-2 grid grid-cols-2 gap-1 font-mono text-sm"><li v-for="c in recovery" :key="c">{{ c }}</li></ul>
                </div>
                <div class="flex flex-wrap gap-2">
                    <button v-if="!recovery.length" type="button" class="btn-secondary" @click="showRecovery">Show recovery codes</button>
                    <form v-if="!twoFactor.required" method="post" action="/user/two-factor-authentication">
                        <input type="hidden" name="_token" :value="csrfToken()" /><input type="hidden" name="_method" value="DELETE" />
                        <button class="btn-secondary text-bad">Turn off</button>
                    </form>
                </div>
            </div>
        </section>

        <section v-if="google.enabled || google.connected_at" class="form-card mt-6">
            <h2 class="text-xl font-semibold">Sign in with Google</h2>
            <template v-if="google.connected_at">
                <p class="mt-1 text-sm text-ok">Connected on {{ google.connected_at }}.</p>
                <p v-if="!google.enabled" class="mt-1 text-sm text-ink-muted">Google sign-in is switched off on this site at the moment.</p>
                <button type="button" class="btn-secondary mt-4" @click="disconnectGoogle">Disconnect Google</button>
            </template>
            <template v-else>
                <p class="mt-1 text-sm text-ink-muted">Open your account without typing your password. Your password keeps working, and two-factor codes are still asked for.</p>
                <button type="button" class="btn-secondary mt-4" :disabled="busy" @click="connectGoogle">Connect Google</button>
            </template>
        </section>

        <form class="form-card mt-6 space-y-4" @submit.prevent="savePassword">
            <h2 class="text-xl font-semibold">Change password</h2>
            <Field v-model="password.current_password" type="password" label="Current password" :error="password.errors.current_password" />
            <Field v-model="password.password" type="password" label="New password" help="At least 10 characters, with letters and numbers." :error="password.errors.password" />
            <Field v-model="password.password_confirmation" type="password" label="Confirm new password" />
            <button class="btn-primary" :disabled="password.processing">Update password</button>
        </form>
        <template #aside>
            <SettingsMenu />
            <InfoCard title="Keep your account safe"><p>Use a password you use nowhere else. We never ask for your password or a code by e-mail.</p></InfoCard>
        </template>
    </AppLayout>
</template>
