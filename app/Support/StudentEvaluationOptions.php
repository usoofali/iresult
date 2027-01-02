<?php

namespace App\Support;

final class StudentEvaluationOptions
{
    /** @var list<string> */
    public const array GENDERS = [
        'Male',
        'Female',
    ];

    /** @var list<string> */
    public const array ACADEMIC_RECORDS = [
        'Excellent',
        'Very Good',
        'Good',
        'Satisfactory',
        'Fair',
    ];

    public const string DEFAULT_ACADEMIC_RECORD = 'Good';

    /** @var list<string> */
    public const array CONDUCTS = [
        'Exemplary',
        'Very Good',
        'Good',
        'Satisfactory',
        'Fair',
    ];

    public const string DEFAULT_CONDUCT = 'Good';

    /** @var list<string> */
    public const array COMMENTS = [
        'Outstanding performance; highly recommended.',
        'Very good performance; recommended for employment.',
        'Satisfactory performance; recommended.',
        'Fair performance; capable with guidance.',
        'Needs improvement; requires supervision.',
    ];

    public const string DEFAULT_COMMENT = 'Satisfactory performance; recommended.';

    /** @var list<string> */
    public const array LEGACY_COMMENTS = [
        'Satisfactory',
    ];

    /**
     * @return list<string>
     */
    public static function allowedAcademicRecords(?string $currentValue = null): array
    {
        return self::withOptionalCurrent(self::ACADEMIC_RECORDS, $currentValue);
    }

    /**
     * @return list<string>
     */
    public static function allowedConducts(?string $currentValue = null): array
    {
        return self::withOptionalCurrent(self::CONDUCTS, $currentValue);
    }

    /**
     * @return list<string>
     */
    public static function allowedComments(?string $currentValue = null): array
    {
        $base = array_values(array_unique([
            ...self::COMMENTS,
            ...self::LEGACY_COMMENTS,
        ]));

        return self::withOptionalCurrent($base, $currentValue);
    }

    /**
     * @return array{
     *     genders: list<string>,
     *     academic_records: list<string>,
     *     conducts: list<string>,
     *     comments: list<string>,
     *     defaults: array{
     *         academic_record: string,
     *         conduct: string,
     *         testimonial_comment: string
     *     }
     * }
     */
    public static function toFrontendArray(): array
    {
        return [
            'genders' => self::GENDERS,
            'academic_records' => self::ACADEMIC_RECORDS,
            'conducts' => self::CONDUCTS,
            'comments' => self::COMMENTS,
            'defaults' => [
                'academic_record' => self::DEFAULT_ACADEMIC_RECORD,
                'conduct' => self::DEFAULT_CONDUCT,
                'testimonial_comment' => self::DEFAULT_COMMENT,
            ],
        ];
    }

    /**
     * @param  list<string>  $options
     * @return list<string>
     */
    private static function withOptionalCurrent(array $options, ?string $currentValue): array
    {
        if ($currentValue !== null && trim($currentValue) !== '' && ! in_array($currentValue, $options, true)) {
            $options[] = $currentValue;
        }

        return $options;
    }
}
