<script setup>
// The verification requests of one member (Admin\Services\MemberVerifications::row).
import { Link } from '@inertiajs/vue3';

defineProps({ requests: { type: Array, required: true }, current: { type: String, default: null } });
const tone = (r) => (r.good ? 'border-ok bg-sage-tint text-ok' : r.open ? 'border-warn text-warn' : 'border-line text-ink-muted');
</script>

<template>
    <ul class="divide-y divide-line text-sm">
        <li v-for="r in requests" :key="r.ulid" :class="r.ulid === current && 'bg-paper-alt'">
            <component :is="r.ulid === current ? 'div' : Link" :href="r.ulid === current ? undefined : `/admin/verification/${r.ulid}`" :aria-current="r.ulid === current ? 'page' : undefined"
                class="flex flex-col gap-x-4 gap-y-1.5 px-3 py-3 sm:flex-row sm:items-start" :class="r.ulid !== current && 'hover:bg-paper-alt'">
                <span class="min-w-0 flex-1 break-words">
                    <span class="block text-xs text-ink-subtle">{{ r.kind }}</span>
                    <span class="font-semibold" :class="r.ulid !== current && 'text-brand underline'">{{ r.summary }}</span>
                    <span v-if="r.types.join() !== r.kind" class="block text-xs text-ink-muted">{{ r.types.join(' + ') }}</span>
                </span>
                <span class="flex shrink-0 flex-wrap items-center gap-2 text-xs sm:w-60 sm:justify-end">
                    <strong v-if="r.disputed" class="text-warn">Disputed</strong>
                    <span class="rounded-full border px-2 py-0.5" :class="tone(r)">{{ r.status }}</span>
                    <span :class="r.overdue ? 'font-semibold text-bad' : 'text-ink-subtle'">{{ r.submitted }}{{ r.overdue ? ' · late' : '' }}</span>
                    <span v-if="r.reviewer" class="w-full text-ink-subtle sm:text-right">Reviewer: {{ r.reviewer }}</span>
                    <strong v-if="r.ulid === current" class="w-full text-ink-muted sm:text-right">Open on this page</strong>
                </span>
            </component>
        </li>
    </ul>
</template>
