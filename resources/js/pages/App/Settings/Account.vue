<script setup>
// Two-factor setup uses Fortify's endpoints via native form posts (they
// require password confirmation, which is a full-page Fortify flow).
import { ask } from '../../../ask.js';
import { computed, ref, onMounted } from 'vue';
import { Link, router, useForm } from '@inertiajs/vue3';
import SettingsPage from '../../../components/SettingsPage.vue';
import InfoCard from '../../../components/InfoCard.vue';
import Field from '../../../components/Field.vue';
import ConfirmIdentity from '../../../components/ConfirmIdentity.vue';
import { csrfToken } from '../../../csrf';

const props = defineProps({ email: String, emailChange: Object, twoFactor: Object, methods: Object, identity: Object, status: String });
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
const ready = computed(() => props.identity.has_password || props.identity.confirmed);
const busy = ref(false);
const shown = computed(() => Object.fromEntries(Object.entries(props.methods).map(([key, m]) => [key, m.enabled || m.connected_at])));
const connect = (url) => router.post(url, {}, { onStart: () => { busy.value = true; }, onFinish: () => { busy.value = false; } });
const disconnectGoogle = async () => { if (await ask('Disconnect Google?\nYou can then no longer sign in with it.', 'Disconnect')) router.delete('/app/settings/google', { preserveScroll: true }); };
const disconnectOrcid = async (keep) => { if (await ask('Disconnect ORCID?\nYou can then no longer sign in with it, and your profile no longer shows the iD as proven.', 'Disconnect')) router.delete('/app/orcid', { data: { keep }, preserveScroll: true }); };
const changing = ref(false);
const address = useForm({ email: '', password: '', code: '' });
const saveAddress = () => address.post('/app/settings/account/email', { preserveScroll: true, onSuccess: () => { address.reset(); changing.value = false; }, onError: () => address.reset('password', 'code') });
const keepAddress = () => router.delete('/app/settings/account/email', { preserveScroll: true });
const savePassword = () => password.put('/app/settings/password', { preserveScroll: true, onSuccess: () => password.reset() });
</script>

<template>
    <SettingsPage tab="Account">
        <section class="form-card">
            <h2 class="text-xl font-semibold">E-mail address</h2>
            <p class="mt-1 break-words">{{ email }} <span class="text-sm text-ok">Confirmed</span></p>
            <p class="mt-1 text-sm text-ink-muted">You sign in with this address and we write to you here. Only you and our staff see it.</p>
            <div v-if="emailChange" class="mt-4 rounded-md border border-line bg-paper-alt p-4 text-sm">
                <p>Waiting for you to open the link we sent to <strong class="break-words">{{ emailChange.new_email }}</strong>. It works for 24 hours. Until then, nothing changes.</p>
                <button type="button" class="mt-2 text-brand underline" @click="keepAddress">Keep my current address</button>
            </div>
            <button v-if="!changing" type="button" class="btn-secondary mt-4" @click="changing = true">{{ emailChange ? 'Use another address or send again' : 'Change address' }}</button>
            <form v-else class="mt-5 space-y-4 border-t border-line pt-5" @submit.prevent="saveAddress">
                <template v-if="ready">
                <Field v-model="address.email" type="email" label="New e-mail address" required :error="address.errors.email" help="We send a link there. Your address changes only after you open it." />
                </template>
                <ConfirmIdentity v-model="address.password" :identity="identity" page="account" :error="address.errors.password" />
                <Field v-if="ready && twoFactor.confirmed" v-model="address.code" label="Two-factor code" required :error="address.errors.code" help="From your authenticator app, or a recovery code." />
                <p class="text-sm text-ink-muted">We also tell your current address. Badges for an e-mail address at your old domain end if the domain changes.</p>
                <div class="flex flex-wrap gap-2"><button v-if="ready" class="btn-primary" :disabled="address.processing">Send the link</button><button type="button" class="btn-secondary" @click="changing = false">Cancel</button></div>
            </form>
        </section>

        <section class="form-card mt-6">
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

        <section v-if="shown.google || shown.orcid" class="form-card mt-6" aria-labelledby="sign-in-h">
            <h2 id="sign-in-h" class="scroll-mt-24 text-xl font-semibold">Connected accounts</h2>
            <p class="mt-1 text-sm text-ink-muted">{{ identity.has_password ? 'Sign in with Google or ORCID, and open your account without typing your password. Your password keeps working, and two-factor codes are still asked for.' : 'You have no password here and sign in this way. Two-factor codes are still asked for. To disconnect your last account, set a password first.' }}</p>
            <ul class="mt-4 divide-y divide-line border-t border-line">
                <li v-if="shown.google" class="flex flex-wrap items-center gap-x-4 gap-y-3 py-4">
                    <img src="/images/google/g.png" alt="" width="24" height="24" class="size-6" />
                    <div class="min-w-0 flex-1 basis-48 text-sm">
                        <h3 class="font-semibold">Google</h3>
                        <p v-if="methods.google.connected_at" class="text-ok">Connected on {{ methods.google.connected_at }}</p>
                        <p v-else class="text-ink-muted">Not connected</p>
                        <p v-if="!methods.google.enabled" class="text-ink-muted">Google sign-in is switched off on this site at the moment.</p>
                    </div>
                    <button v-if="methods.google.connected_at" type="button" class="btn-secondary" @click="disconnectGoogle">Disconnect Google</button>
                    <button v-else type="button" class="btn-secondary" :disabled="busy" @click="connect('/app/settings/google')">Connect Google</button>
                </li>
                <li v-if="shown.orcid" class="flex flex-wrap items-center gap-x-4 gap-y-3 py-4">
                    <img src="/images/orcid/ORCID-iD_icon-vector.svg" alt="" width="24" height="24" class="size-6" />
                    <div class="min-w-0 flex-1 basis-48 text-sm">
                        <h3 class="font-semibold">ORCID</h3>
                        <template v-if="methods.orcid.connected_at">
                            <p class="text-ok">Connected on {{ methods.orcid.connected_at }}</p>
                            <p class="break-all font-mono text-ink-muted">{{ methods.orcid.id }}</p>
                        </template>
                        <p v-else class="text-ink-muted">Not connected. Connecting also proves on your profile that the iD is yours. We keep only the iD, and cannot change your ORCID record.</p>
                        <p v-if="!methods.orcid.enabled" class="text-ink-muted">ORCID is switched off on this site at the moment.</p>
                    </div>
                    <div v-if="methods.orcid.connected_at" class="flex flex-wrap gap-2">
                        <button type="button" class="btn-secondary" @click="disconnectOrcid(true)">Disconnect, keep the iD on my profile</button>
                        <button type="button" class="btn-secondary text-bad" @click="disconnectOrcid(false)">Disconnect and remove the iD</button>
                    </div>
                    <button v-else type="button" class="btn-secondary" :disabled="busy" @click="connect('/app/orcid/connect')">Connect ORCID</button>
                </li>
            </ul>
        </section>

        <form class="form-card mt-6 space-y-4" @submit.prevent="savePassword">
            <h2 class="text-xl font-semibold">{{ identity.has_password ? 'Change password' : 'Set a password' }}</h2>
            <p v-if="!identity.has_password" class="text-sm text-ink-muted">Optional. It gives you a second way to sign in, with your e-mail address.</p>
            <ConfirmIdentity v-model="password.current_password" :identity="identity" page="account" label="Current password" :error="password.errors.current_password" />
            <template v-if="ready">
            <Field v-model="password.password" type="password" label="New password" help="At least 10 characters, with letters and numbers." :error="password.errors.password" />
            <Field v-model="password.password_confirmation" type="password" label="Confirm new password" />
            <button class="btn-primary" :disabled="password.processing">{{ identity.has_password ? 'Update password' : 'Set password' }}</button>
            </template>
        </form>
        <template #aside>
            <InfoCard title="Decisions about your account"><p>What our staff decided, why, and how to appeal.</p><p><Link href="/app/settings/account/decisions" class="text-brand underline">See decisions</Link></p></InfoCard>
            <InfoCard title="Keep your account safe"><p>Use a password you use nowhere else. We never ask for your password or a code by e-mail.</p></InfoCard>
        </template>
    </SettingsPage>
</template>
