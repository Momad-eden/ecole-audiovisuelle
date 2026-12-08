<?php

namespace App\Http\Requests\Api;

use App\Enums\DocumentType;
use App\Enums\Gender;
use App\Models\Offering;
use App\Models\Place;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\Rule;

class StoreApplicationRequest extends FormRequest
{
    public const MAX_TOTAL_BYTES = 50 * 1024 * 1024;

    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            // Dès que l'école a plusieurs campus publiés, le candidat choisit le sien.
            'placeId' => [Rule::requiredIf(fn () => Place::published()->campuses()->count() > 1), 'nullable', 'integer',
                Rule::exists('places', 'id')->where('kind', 'campus')->where('status', 'published')],
            'offeringId' => ['required', 'integer', function (string $attribute, mixed $value, Closure $fail) {
                if (! Offering::openForApplications()->whereKey($value)->exists()) {
                    $fail(__('Cette formation n\'accepte pas de candidature pour le moment.'));

                    return;
                }
                // Vérifié seulement quand un campus est donné ou requis (sinon l'erreur porte sur placeId).
                $placeId = $this->input('placeId');
                if ($placeId !== null && $placeId !== '') {
                    $place = Place::published()->campuses()->find($placeId);
                    if (! $place) {
                        return;
                    }
                } elseif (Place::published()->campuses()->count() > 1) {
                    return;
                } else {
                    $place = null;
                }
                if (! Offering::find($value)?->isAvailableAt($place)) {
                    $fail(__('Cette formation n\'est pas proposée dans ce campus.'));
                }
            }],
            'firstName' => ['required', 'string', 'max:100'],
            'lastName' => ['required', 'string', 'max:100'],
            'birthDate' => ['nullable', 'date', 'before:today', 'after:1940-01-01'],
            'birthPlace' => ['nullable', 'string', 'max:150'],
            'gender' => ['nullable', Rule::enum(Gender::class)],
            'nationality' => ['nullable', 'string', 'max:100'],
            'phone' => ['required', 'string', 'regex:/^\+?[0-9][0-9 ().-]{7,19}$/'],
            'whatsapp' => ['nullable', 'string', 'regex:/^\+?[0-9][0-9 ().-]{7,19}$/'],
            'email' => ['nullable', 'email', 'max:255'],
            'address' => ['nullable', 'string', 'max:255'],
            'guardian' => ['nullable', 'array'],
            'guardian.name' => ['nullable', 'string', 'max:150'],
            'guardian.phone' => ['nullable', 'string', 'max:30'],
            'education' => ['nullable', 'array'],
            'education.lastDiploma' => ['nullable', 'string', 'max:100'],
            'education.year' => ['nullable', 'integer', 'min:1960', 'max:'.now()->year],
            'education.school' => ['nullable', 'string', 'max:255'],
            'education.field' => ['nullable', 'string', 'max:150'],
            'experience' => ['nullable', 'array', 'max:15'],
            'experience.*.period' => ['nullable', 'string', 'max:60'],
            'experience.*.organization' => ['nullable', 'string', 'max:150'],
            'experience.*.role' => ['nullable', 'string', 'max:150'],
            'experience.*.description' => ['nullable', 'string', 'max:500'],
            'motivation' => ['nullable', 'string', 'max:3000'],
            'portfolioUrl' => ['nullable', 'url', 'max:255'],
            // 50 Mo au total : au-delà, Nginx (60 Mo) couperait l'envoi sans message clair.
            'documents' => ['nullable', 'array', 'max:12', function (string $attribute, mixed $value, Closure $fail) {
                $bytes = collect($value)->sum(fn (mixed $document) => is_array($document) && ($document['file'] ?? null) instanceof UploadedFile ? $document['file']->getSize() : 0);
                if ($bytes > self::MAX_TOTAL_BYTES) {
                    $fail(__('Vos pièces dépassent 50 Mo au total. Allégez-les puis réessayez.'));
                }
            }],
            'documents.*.type' => ['required', Rule::enum(DocumentType::class)],
            'documents.*.file' => ['required', 'file', 'mimes:pdf,jpg,jpeg,png', 'max:10240'],
            'consent' => ['accepted'],
        ];
    }

    /** Noms des champs dans les messages, dans la langue de la requête (?locale=en : anglais). */
    public function attributes(): array
    {
        if (app()->getLocale() === 'en') {
            return [
                'placeId' => 'campus', 'offeringId' => 'programme', 'firstName' => 'first name', 'lastName' => 'last name',
                'birthDate' => 'date of birth', 'birthPlace' => 'place of birth', 'gender' => 'gender', 'nationality' => 'nationality',
                'phone' => 'phone', 'whatsapp' => 'WhatsApp', 'email' => 'email address', 'address' => 'address', 'motivation' => 'motivation',
                'portfolioUrl' => 'portfolio link', 'education.year' => 'year of graduation', 'documents.*.file' => 'attachment',
                'documents.*.type' => 'document type', 'consent' => 'consent',
            ];
        }

        return [
            'offeringId' => 'formation', 'firstName' => 'prénom', 'lastName' => 'nom', 'birthDate' => 'date de naissance',
            'birthPlace' => 'lieu de naissance', 'gender' => 'genre', 'nationality' => 'nationalité', 'phone' => 'téléphone',
            'whatsapp' => 'WhatsApp', 'email' => 'adresse e-mail', 'address' => 'adresse', 'motivation' => 'motivation',
            'portfolioUrl' => 'lien du portfolio', 'education.year' => 'année d\'obtention', 'documents.*.file' => 'pièce jointe',
            'documents.*.type' => 'type de pièce', 'consent' => 'consentement',
        ];
    }

    public function messages(): array
    {
        return [
            'consent.accepted' => __('Vous devez accepter le traitement de vos données pour envoyer votre candidature.'),
            'phone.regex' => __('Le numéro de téléphone n\'est pas valide (ex. +221 77 123 45 67).'),
        ];
    }
}
