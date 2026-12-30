<script setup>
import { Link, router, useForm } from '@inertiajs/vue3';
import AdminLayout from '../../../layouts/AdminLayout.vue';
import Avatar from '../../../components/Avatar.vue';
import Field from '../../../components/Field.vue';
import MembershipPanel from '../../../components/MembershipPanel.vue';
import VerificationList from '../../../components/VerificationList.vue';

const props = defineProps({ member: Object, membership: Object, verifications: Array, staffRoleOptions: Array, actions: Array, can: Object, audit: Array });
const status = useForm({ status: props.member.status === 'suspended' ? 'active' : 'suspended', reason: '' });
const staff = useForm({ roles: [...props.member.staff_roles] });
const help = (action) => router.post('/admin/members/bulk', { action, members: [props.member.ulid] }, { preserveScroll: true });
const opt = { preserveScroll: true };
</script>

<template>
    <AdminLayout :title="member.name">
        <div class="grid grid-cols-1 gap-6 lg:grid-cols-2">
            <section class="card text-sm">
                <Avatar :name="member.name" :src="member.photo" large class="mb-4" />
                <dl class="space-y-2">
                    <div><dt class="eyebrow">E-mail</dt><dd>{{ member.email ?? 'Hidden (requires permission)' }}</dd></div>
                    <div><dt class="eyebrow">Status</dt><dd>{{ member.status }}</dd></div>
                    <div><dt class="eyebrow">E-mail verified</dt><dd>{{ member.verified_at ?? 'No' }}</dd></div>
                    <div><dt class="eyebrow">Joined / last sign-in</dt><dd>{{ member.joined }} / {{ member.last_login ?? '—' }}</dd></div>
                    <div><dt class="eyebrow">Two-factor</dt><dd>{{ member.two_factor ? 'On' : 'Off' }}</dd></div>
                    <div><dt class="eyebrow">Academic roles</dt><dd>{{ member.academic_roles.join(', ') || '—' }}</dd></div>
                    <div><dt class="eyebrow">Profile</dt><dd><a v-if="member.profile_url" :href="member.profile_url" class="text-brand underline">@{{ member.username }}</a><template v-else>—</template></dd></div>
                    <div><dt class="eyebrow">Membership</dt><dd><a v-if="member.membership" href="#membership" class="text-brand underline">{{ member.membership.public_id ?? '(pending)' }}</a><template v-if="member.membership"> · {{ member.membership.status }}</template><template v-else>—</template></dd></div>
                </dl>
            </section>
            <div class="space-y-6">
                <section v-if="can.edit || can.passwordLink || actions.length" class="card">
                    <h2 class="text-lg font-semibold">Edit and help</h2>
                    <div class="mt-3 flex flex-wrap gap-3">
                        <Link v-if="can.edit" :href="`/admin/members/${member.ulid}/profile`" class="btn-primary">Edit profile</Link>
                        <button v-if="actions.includes('remind')" type="button" class="btn-secondary" @click="help('remind')">Send the verification e-mail again</button>
                        <button v-if="actions.includes('keep')" type="button" class="btn-secondary" @click="help('keep')">Cancel the deletion</button>
                        <button v-if="can.passwordLink" type="button" class="btn-secondary" @click="router.post(`/admin/members/${member.ulid}/password-link`, {}, opt)">Send a password link</button>
                    </div>
                    <p v-if="can.edit" class="mt-3 text-sm text-ink-muted">Name, headline, roles, affiliations, qualifications, links and all other parts. Only when the member asked for it or agreed.</p>
                </section>
                <form v-if="can.suspend" class="card space-y-3" @submit.prevent="status.put(`/admin/members/${member.ulid}/status`, opt)">
                    <h2 class="text-lg font-semibold">{{ member.status === 'suspended' ? 'Restore account' : 'Suspend account' }}</h2>
                    <Field v-model="status.reason" type="textarea" label="Reason (sent to the member and kept in the audit log)" required :maxlength="1000" :error="status.errors.reason || status.errors.status || status.errors.case" />
                    <button class="btn-primary" :class="member.status !== 'suspended' && 'bg-bad'" :disabled="status.processing">{{ member.status === 'suspended' ? 'Restore' : 'Suspend' }}</button>
                </form>
                <form v-if="can.manageStaff" class="card" @submit.prevent="staff.put(`/admin/members/${member.ulid}/staff-roles`, opt)">
                    <h2 class="text-lg font-semibold">Staff roles</h2>
                    <ul class="mt-3 grid gap-1 text-sm sm:grid-cols-2">
                        <li v-for="r in staffRoleOptions" :key="r.value"><label class="flex items-center gap-2"><input v-model="staff.roles" type="checkbox" :value="r.value" /> {{ r.label }}</label></li>
                    </ul>
                    <button class="btn-secondary mt-4" :disabled="staff.processing">Save staff roles</button>
                </form>
            </div>
        </div>
        <section v-if="membership" id="membership" class="mt-10 scroll-mt-24" aria-labelledby="h-membership">
            <h2 id="h-membership" class="mb-4 text-2xl font-semibold">Membership and certificates</h2>
            <MembershipPanel :key="membership.membership.status" v-bind="membership" />
        </section>
        <section v-if="verifications" id="verifications" class="card mt-6 scroll-mt-24 p-0" aria-labelledby="h-verifications">
            <h2 id="h-verifications" class="border-b border-line px-3 py-3 text-lg font-semibold">Verifications <span class="font-sans text-sm font-normal text-ink-muted">{{ verifications.length }}</span></h2>
            <VerificationList v-if="verifications.length" :requests="verifications" />
            <p v-else class="px-3 py-3 text-sm text-ink-muted">This member has not asked for any.</p>
        </section>
        <section class="card mt-6">
            <h2 class="text-lg font-semibold">Audit trail</h2>
            <ul class="mt-3 divide-y divide-line text-sm">
                <li v-for="(a, i) in audit" :key="i" class="py-2"><span class="font-mono">{{ a.action }}</span> <span class="text-ink-subtle">{{ a.at }}</span>
                    <pre v-if="a.changes" class="mt-1 overflow-x-auto text-xs text-ink-muted">{{ JSON.stringify(a.changes) }}</pre></li>
            </ul>
        </section>
    </AdminLayout>
</template>
