<?php

namespace Modules\Profiles\Support;

/**
 * The setup steps for new members. Every step is optional and shows the same
 * forms as Edit profile. "sections" are lists of ProfileSections, "needs" are
 * keys of the completeness checklist that tick the step.
 */
final class ProfileSetup
{
    public const STEPS = [
        'about' => ['label' => 'About you', 'hint' => 'Your photo, headline and a few lines about you. This is what people see first.', 'sections' => [], 'needs' => ['headline', 'bio', 'photo', 'country']],
        'field' => ['label' => 'Your field', 'hint' => 'Subjects and interests help the right people find you.', 'sections' => [], 'needs' => ['interests']],
        'work' => ['label' => 'Work', 'hint' => 'Where you work or study now, and where you worked before. No institution? Skip this step.', 'sections' => ['affiliations', 'experience'], 'needs' => ['affiliation']],
        'education' => ['label' => 'Education', 'hint' => 'Your degrees, newest first. Ongoing studies count too.', 'sections' => ['qualifications'], 'needs' => ['qualification']],
        'links' => ['label' => 'Accounts and contact', 'hint' => 'Link your pages elsewhere. Contact details stay private unless you decide otherwise.', 'sections' => ['links', 'contact'], 'needs' => ['links']],
        'finish' => ['label' => 'Finish', 'hint' => 'You can change everything later under Edit profile.', 'sections' => [], 'needs' => []],
    ];
}
