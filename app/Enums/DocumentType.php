<?php

namespace App\Enums;

enum DocumentType: string
{
    case Statement = 'statement';
    case Testimonial = 'testimonial';
    case SchoolQualifying = 'school_qualifying';
    case Attestation = 'attestation';
}
