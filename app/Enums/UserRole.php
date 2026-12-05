<?php

namespace App\Enums;

enum UserRole: string
{
    case Admin = 'admin';
    case ExamOfficer = 'exam_officer';

    public function label(): string
    {
        return match ($this) {
            self::Admin => 'Administrator',
            self::ExamOfficer => 'Examination Officer',
        };
    }
}
