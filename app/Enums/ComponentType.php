<?php

namespace App\Enums;

enum ComponentType: string
{
    case Paper = 'paper';
    case Practical = 'practical';
    case Project = 'project';
    case Course = 'course';
    case Summary = 'summary';
}
