<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schema;

/**
 * @property int $id
 * @property string $institution_name
 * @property string $institution_short_name
 * @property string $address
 * @property string|null $logo_path
 * @property string $primary_color
 * @property string|null $email
 * @property string|null $phone
 * @property string|null $website
 * @property string|null $footer_text
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable([
    'institution_name',
    'institution_short_name',
    'address',
    'logo_path',
    'primary_color',
    'email',
    'phone',
    'website',
    'footer_text',
])]
class InstitutionSetting extends Model
{
    private const CACHE_KEY = 'institution_setting.current.v2';

    /**
     * @return array{
     *     institution_name: string,
     *     institution_short_name: string,
     *     address: string,
     *     logo_path: string,
     *     primary_color: string,
     *     email: string|null,
     *     phone: string|null,
     *     website: string|null,
     *     footer_text: string
     * }
     */
    public static function defaults(): array
    {
        return [
            'institution_name' => 'Community School of Health Technology, Gusau',
            'institution_short_name' => 'CSHT Gusau',
            'address' => 'No. 004, Janyau Along Gidan Dawa Road, Gusau, Zamfara State',
            'logo_path' => '/images/school-logo.png',
            'primary_color' => '#0b5030',
            'email' => null,
            'phone' => null,
            'website' => null,
            'footer_text' => 'Community School of Health Technology, Gusau — Examination Result Management System',
        ];
    }

    public static function current(): self
    {
        $attributes = self::currentData();

        return new self($attributes);
    }

    /**
     * @return array{
     *     institution_name: string,
     *     institution_short_name: string,
     *     address: string,
     *     logo_path: string,
     *     primary_color: string,
     *     email: string|null,
     *     phone: string|null,
     *     website: string|null,
     *     footer_text: string
     * }
     */
    public static function currentData(): array
    {
        /** @var array{
         *     institution_name: string,
         *     institution_short_name: string,
         *     address: string,
         *     logo_path: string,
         *     primary_color: string,
         *     email: string|null,
         *     phone: string|null,
         *     website: string|null,
         *     footer_text: string
         * } $cached */
        $cached = Cache::rememberForever(self::CACHE_KEY, function (): array {
            if (! Schema::hasTable('institution_settings')) {
                return self::defaults();
            }

            $existing = self::query()->first();

            return ($existing ?? new self(self::defaults()))->toSharedArray();
        });

        return $cached;
    }

    public static function clearCache(): void
    {
        Cache::forget('institution_setting.current');
        Cache::forget(self::CACHE_KEY);
    }

    /**
     * @return array{
     *     institution_name: string,
     *     institution_short_name: string,
     *     address: string,
     *     logo_path: string,
     *     primary_color: string,
     *     email: string|null,
     *     phone: string|null,
     *     website: string|null,
     *     footer_text: string
     * }
     */
    public function toSharedArray(): array
    {
        $defaults = self::defaults();

        return [
            'institution_name' => $this->institution_name ?: $defaults['institution_name'],
            'institution_short_name' => $this->institution_short_name ?: $defaults['institution_short_name'],
            'address' => $this->address ?: $defaults['address'],
            'logo_path' => $this->logo_path ?: $defaults['logo_path'],
            'primary_color' => $this->primary_color ?: $defaults['primary_color'],
            'email' => $this->email,
            'phone' => $this->phone,
            'website' => $this->website,
            'footer_text' => $this->footer_text ?: $defaults['footer_text'],
        ];
    }
}
