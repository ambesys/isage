<?php

namespace Modules\Identity\Database\Seeders;

use Illuminate\Database\Seeder;
use Modules\Identity\Models\AcademicRole;

/**
 * Reference data: the professional roles listed in PRD 2.1. Idempotent;
 * names/order can later be edited by administrators.
 */
class AcademicRolesSeeder extends Seeder
{
    public const ROLES = [
        // code => [name, group]
        'research_scholar' => ['Research Scholar', 'researcher'],
        'phd_scholar' => ['PhD Scholar / Doctoral Researcher', 'researcher'],
        'postdoctoral_researcher' => ['Postdoctoral Researcher', 'researcher'],
        'independent_researcher' => ['Independent Researcher', 'researcher'],
        'research_scientist' => ['Research Scientist', 'researcher'],
        'research_consultant' => ['Research Consultant', 'researcher'],
        'research_professional' => ['Research Professional', 'researcher'],
        'professor' => ['Professor', 'educator'],
        'associate_professor' => ['Associate Professor', 'educator'],
        'assistant_professor' => ['Assistant Professor', 'educator'],
        'lecturer' => ['Lecturer', 'educator'],
        'senior_lecturer' => ['Senior Lecturer', 'educator'],
        'teacher' => ['Teacher', 'educator'],
        'school_educator' => ['School Educator', 'educator'],
        'college_educator' => ['College Educator', 'educator'],
        'university_faculty' => ['University Faculty', 'educator'],
        'academic_administrator' => ['Academic Administrator', 'educator'],
        'research_supervisor' => ['Research Supervisor', 'educator'],
        'academic_mentor' => ['Academic Mentor', 'educator'],
        'librarian' => ['Librarian / Information Specialist', 'educator'],
        'journal_editor' => ['Journal Editor', 'editorial'],
        'editorial_board_member' => ['Editorial Board Member', 'editorial'],
        'peer_reviewer' => ['Peer Reviewer', 'editorial'],
        'academic_writer' => ['Academic Writer', 'editorial'],
        'research_student' => ['Research Student', 'student'],
        'graduate_student' => ['Graduate Student', 'student'],
        'undergraduate_student' => ['Undergraduate Student', 'student'],
        'other_academic_professional' => ['Other Academic Professional', 'other'],
    ];

    public function run(): void
    {
        $order = 0;
        foreach (self::ROLES as $code => [$name, $group]) {
            AcademicRole::query()->updateOrCreate(
                ['code' => $code],
                ['name' => $name, 'role_group' => $group, 'sort_order' => $order += 10],
            );
        }
    }
}
