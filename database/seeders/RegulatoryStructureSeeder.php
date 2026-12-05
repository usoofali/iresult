<?php

namespace Database\Seeders;

use App\Enums\ComponentType;
use App\Enums\ExamType;
use App\Enums\GradingMode;
use App\Models\AssessmentComponent;
use App\Models\ExamDiet;
use App\Models\Program;
use App\Models\RegulatoryBody;
use Illuminate\Database\Seeder;

class RegulatoryStructureSeeder extends Seeder
{
    public function run(): void
    {
        $this->seedChprbn();
        $this->seedHrorbn();
        $this->seedPcn();
    }

    private function seedChprbn(): void
    {
        $body = RegulatoryBody::query()->updateOrCreate(
            ['code' => 'CHPRBN'],
            [
                'name' => 'Community Health Practitioners Registration Board of Nigeria',
                'short_name' => 'CHPRBN',
                'seal_image_path' => '/images/seals/chprbn.png',
                'default_exam_title' => 'National Community Health Practice Examination',
                'primary_color' => '#0b5030',
                'is_active' => true,
            ],
        );

        $program = Program::query()->updateOrCreate(
            [
                'regulatory_body_id' => $body->id,
                'cadre_code' => 'CHEW',
            ],
            [
                'name' => 'Community Health Extension Worker',
                'department_name' => 'Department of Community Health',
                'grading_mode' => GradingMode::WeightedComponents,
                'pass_statuses_json' => ['PASS', 'CREDIT', 'DISTINCTION'],
                'statement_columns_config_json' => [
                    'columns' => ['SUBJECT', 'MARKS', 'REMARKS'],
                    'labels' => [
                        'P1' => 'PAPER I',
                        'P2' => 'PAPER II',
                        'P3' => 'PAPER III',
                        'PE' => 'PRACTICAL EXAM',
                        'PA' => 'PROJECT ASSESSMENT',
                    ],
                    'show_total_percentage' => true,
                    'show_attempt_badge' => true,
                ],
                'is_active' => true,
            ],
        );

        $components = [
            ['code' => 'P1', 'title' => 'Paper I (Theory)', 'type' => ComponentType::Paper, 'max' => 100.00, 'weight' => 15.00, 'pass' => 50.00, 'order' => 1],
            ['code' => 'P2', 'title' => 'Paper II (Theory)', 'type' => ComponentType::Paper, 'max' => 100.00, 'weight' => 15.00, 'pass' => 50.00, 'order' => 2],
            ['code' => 'P3', 'title' => 'Paper III (Theory)', 'type' => ComponentType::Paper, 'max' => 100.00, 'weight' => 15.00, 'pass' => 50.00, 'order' => 3],
            ['code' => 'PE', 'title' => 'Practical Exam', 'type' => ComponentType::Practical, 'max' => 100.00, 'weight' => 45.00, 'pass' => 50.00, 'order' => 4],
            ['code' => 'PA', 'title' => 'Project Assessment', 'type' => ComponentType::Project, 'max' => 10.00, 'weight' => 5.00, 'pass' => 4.00, 'order' => 5],
        ];

        foreach ($components as $item) {
            AssessmentComponent::query()->updateOrCreate(
                [
                    'program_id' => $program->id,
                    'code' => $item['code'],
                ],
                [
                    'title' => $item['title'],
                    'component_type' => $item['type'],
                    'max_score' => $item['max'],
                    'weight_pct' => $item['weight'],
                    'pass_mark' => $item['pass'],
                    'credit_unit' => null,
                    'sort_order' => $item['order'],
                ],
            );
        }

        ExamDiet::query()->updateOrCreate(
            [
                'regulatory_body_id' => $body->id,
                'program_id' => $program->id,
                'exam_year' => 2026,
                'exam_type' => ExamType::Regular,
            ],
            [
                'title' => '2026 National Community Health Practice Examination',
                'exam_period' => '2026',
                'is_published' => true,
                'published_at' => now(),
            ],
        );
    }

    private function seedHrorbn(): void
    {
        $body = RegulatoryBody::query()->updateOrCreate(
            ['code' => 'HRORBN'],
            [
                'name' => 'Health Records Officers Registration Board of Nigeria',
                'short_name' => 'HRORBN',
                'seal_image_path' => '/images/seals/hrorbn.jpeg',
                'default_exam_title' => 'Health Information Management Technician Examination',
                'primary_color' => '#0b5030',
                'is_active' => true,
            ],
        );

        $program = Program::query()->updateOrCreate(
            [
                'regulatory_body_id' => $body->id,
                'cadre_code' => 'HIM',
            ],
            [
                'name' => 'Health Information Management Technician',
                'department_name' => 'Department of Health Information Management',
                'grading_mode' => GradingMode::ScoredGradedCourses,
                'pass_statuses_json' => ['PASS'],
                'statement_columns_config_json' => [
                    'columns' => ['SUBJECT CODE', 'SUBJECT', 'UNIT', 'SCORE', 'GRADE', 'REMARKS'],
                    'show_total_percentage' => false,
                    'show_attempt_badge' => false,
                ],
                'is_active' => true,
            ],
        );

        $courses = [
            ['code' => 'HRM 111', 'title' => 'Health Records Management', 'unit' => 3, 'order' => 1],
            ['code' => 'HPM 111', 'title' => 'Health Practice & Management', 'unit' => 3, 'order' => 2],
            ['code' => 'CCD 111', 'title' => 'Clinical Classification of Diseases', 'unit' => 3, 'order' => 3],
            ['code' => 'ANP 111', 'title' => 'Anatomy & Physiology', 'unit' => 2, 'order' => 4],
            ['code' => 'CPS 111', 'title' => 'Computer Processing & Software', 'unit' => 3, 'order' => 5],
            ['code' => 'BSH 111', 'title' => 'Basic Science in Health', 'unit' => 3, 'order' => 6],
        ];

        foreach ($courses as $course) {
            AssessmentComponent::query()->updateOrCreate(
                [
                    'program_id' => $program->id,
                    'code' => $course['code'],
                ],
                [
                    'title' => $course['title'],
                    'component_type' => ComponentType::Course,
                    'max_score' => 100.00,
                    'weight_pct' => null,
                    'pass_mark' => 40.00,
                    'credit_unit' => $course['unit'],
                    'sort_order' => $course['order'],
                ],
            );
        }

        ExamDiet::query()->updateOrCreate(
            [
                'regulatory_body_id' => $body->id,
                'program_id' => $program->id,
                'exam_year' => 2026,
                'exam_type' => ExamType::Regular,
            ],
            [
                'title' => 'July 2026 Health Information Management Board Examination',
                'exam_period' => 'July 2026',
                'is_published' => true,
                'published_at' => now(),
            ],
        );
    }

    private function seedPcn(): void
    {
        $body = RegulatoryBody::query()->updateOrCreate(
            ['code' => 'PCN'],
            [
                'name' => 'Pharmacy Council of Nigeria',
                'short_name' => 'PCN',
                'seal_image_path' => '/images/seals/pcn.jpeg',
                'default_exam_title' => 'National Pre-Certification Examination for Pharmacy Technician',
                'primary_color' => '#0d3b66',
                'is_active' => true,
            ],
        );

        $program = Program::query()->updateOrCreate(
            [
                'regulatory_body_id' => $body->id,
                'cadre_code' => 'PT',
            ],
            [
                'name' => 'Pharmacy Technician',
                'department_name' => 'Department of Pharmacy Technician',
                'grading_mode' => GradingMode::StatusOnlyCourses,
                'pass_statuses_json' => ['PASS'],
                'statement_columns_config_json' => [
                    'columns' => ['SUBJECT CODE', 'SUBJECT', 'STATUS', 'REMARKS'],
                    'show_total_percentage' => false,
                    'show_attempt_badge' => false,
                ],
                'is_active' => true,
            ],
        );

        $subjects = [
            ['code' => 'ENG', 'title' => 'Use of English', 'order' => 1],
            ['code' => 'AUM', 'title' => 'Action and Use of Medicines', 'order' => 2],
            ['code' => 'PTP', 'title' => 'Principles of Pharmacy Technician Practice', 'order' => 3],
            ['code' => 'ANA', 'title' => 'Anatomy and Physiology', 'order' => 4],
            ['code' => 'BDT', 'title' => 'Basic Dispensing Theory', 'order' => 5],
            ['code' => 'PHC', 'title' => 'Primary Health Care', 'order' => 6],
        ];

        foreach ($subjects as $subject) {
            AssessmentComponent::query()->updateOrCreate(
                [
                    'program_id' => $program->id,
                    'code' => $subject['code'],
                ],
                [
                    'title' => $subject['title'],
                    'component_type' => ComponentType::Course,
                    'max_score' => null,
                    'weight_pct' => null,
                    'pass_mark' => null,
                    'credit_unit' => null,
                    'sort_order' => $subject['order'],
                ],
            );
        }

        ExamDiet::query()->updateOrCreate(
            [
                'regulatory_body_id' => $body->id,
                'program_id' => $program->id,
                'exam_year' => 2026,
                'exam_type' => ExamType::Regular,
            ],
            [
                'title' => '2026 National Pre-Certification Examination (NPCE)',
                'exam_period' => '2026',
                'is_published' => true,
                'published_at' => now(),
            ],
        );
    }
}
