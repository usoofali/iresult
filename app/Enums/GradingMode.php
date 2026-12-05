<?php

namespace App\Enums;

enum GradingMode: string
{
    case WeightedComponents = 'weighted_components';
    case ScoredGradedCourses = 'scored_graded_courses';
    case StatusOnlyCourses = 'status_only_courses';

    public function label(): string
    {
        return match ($this) {
            self::WeightedComponents => 'Weighted Components',
            self::ScoredGradedCourses => 'Scored & Graded Courses',
            self::StatusOnlyCourses => 'Status-Only Courses',
        };
    }
}
