<?php

namespace App\Models;

use App\Casts\PhoneNumber;
use App\Enums\PlaceKind;
use App\Models\Concerns\HasPublication;
use App\Models\Concerns\HasTranslations;
use App\Models\Concerns\HasUniqueSlug;
use App\Models\Concerns\RevalidatesFrontend;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/** Lieu : campus de l'EMSI, studio ou centre culturel (coordonnées de chaque activité). */
class Place extends Model
{
    use HasPublication, HasTranslations, HasUniqueSlug, RevalidatesFrontend;

    protected array $translatable = ['tagline', 'description', 'highlights', 'opening_hours', 'image_alt'];

    protected $fillable = ['name', 'slug', 'code', 'kind', 'city', 'address', 'phone', 'whatsapp', 'email', 'map_url', 'opening_hours', 'tagline', 'description', 'highlights', 'image', 'image_alt', 'position', 'status', 'published_at'];

    protected $casts = ['kind' => PlaceKind::class, 'highlights' => 'array', 'phone' => PhoneNumber::class, 'whatsapp' => PhoneNumber::class];

    protected static function slugSource(): string
    {
        return 'name';
    }

    public function scopeCampuses(Builder $query): Builder
    {
        return $query->where('kind', PlaceKind::CAMPUS);
    }
}
