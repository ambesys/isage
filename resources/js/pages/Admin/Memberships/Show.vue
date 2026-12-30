<script setup>
import { Link } from '@inertiajs/vue3';
import AdminLayout from '../../../layouts/AdminLayout.vue';
import MembershipPanel from '../../../components/MembershipPanel.vue';

defineProps({ details: Object });
</script>

<template>
    <AdminLayout :title="details.membership.holder">
        <p class="-mt-4 mb-6 text-sm"><Link href="/admin/memberships" class="text-brand underline">All organization memberships</Link></p>
        <MembershipPanel :key="details.membership.status" v-bind="details" />
    </AdminLayout>
</template>
