// Where the profile forms save. Members edit their own profile. In the admin area a page
// provides another target, and adds the reason that staff must give with every change.
import { inject, provide } from 'vue';

const own = { base: '/app/profile', staff: false, extra: () => ({}) };

export const provideProfileTarget = (target) => provide('profileTarget', target);

export function useProfileTarget() {
    const target = inject('profileTarget', own);
    return { ...target, withReason: (form, change = (d) => d) => form.transform((d) => ({ ...change(d), ...target.extra() })) };
}
