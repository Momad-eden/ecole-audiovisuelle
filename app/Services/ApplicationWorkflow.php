<?php

namespace App\Services;

use App\Enums\ApplicationStatus;
use App\Enums\EnrollmentStatus;
use App\Enums\UserRole;
use App\Exceptions\BusinessRuleException;
use App\Models\Application;
use App\Models\Enrollment;
use App\Models\Setting;
use App\Models\Student;
use App\Models\User;
use App\Notifications\ApplicationDecision;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Throwable;

/**
 * Traitement d'une candidature : étapes successives (historisées) puis inscription.
 */
class ApplicationWorkflow
{
    public function transition(Application $application, ApplicationStatus $to, User $by, ?string $comment = null): Application
    {
        $from = $application->status;

        if (! $from->canTransitionTo($to)) {
            throw new BusinessRuleException("Impossible de passer de « {$from->getLabel()} » à « {$to->getLabel()} ».");
        }

        if ($to->isDecision() && ! $by->hasRole(UserRole::DIRECTEUR, UserRole::GESTIONNAIRE)) {
            throw new BusinessRuleException('Seuls le directeur et le gestionnaire peuvent décider d\'une candidature.');
        }

        $updated = DB::transaction(function () use ($application, $from, $to, $by, $comment) {
            $attributes = ['status' => $to];
            if ($to->isDecision()) {
                $attributes += ['decided_at' => now(), 'decided_by' => $by->id];
            }
            $application->update($attributes);

            $application->events()->create([
                'type' => 'status_changed',
                'from_status' => $from->value,
                'to_status' => $to->value,
                'comment' => $comment,
                'user_id' => $by->id,
            ]);

            return $application;
        });

        $this->informCandidate($updated, $to);

        return $updated;
    }

    /** Le candidat reçoit un e-mail à chaque décision (textes modifiables dans Réglages du site). */
    private function informCandidate(Application $application, ApplicationStatus $status): void
    {
        if (! ApplicationDecision::concerns($status)) {
            return;
        }

        // WhatsApp : le numéro WhatsApp du candidat, sinon son téléphone, si l'école l'a activé et que la passerelle est branchée.
        $whatsapp = Setting::current()->whatsapp_notifications && app(Waha::class)->isConfigured()
            ? collect([$application->whatsapp, $application->phone])->first(fn (?string $number) => Waha::chatId($number) !== null)
            : null;
        if (! $application->email && ! $whatsapp) {
            return;
        }

        try {
            Notification::route('mail', $application->email)
                ->route('whatsapp', $whatsapp)
                ->notify(new ApplicationDecision($application, $status));
        } catch (Throwable $e) {
            report($e); // un message en échec ne doit pas annuler la décision
        }
    }

    public function addNote(Application $application, User $by, string $comment): void
    {
        $application->events()->create(['type' => 'note', 'comment' => $comment, 'user_id' => $by->id]);
    }

    /**
     * Inscrit un candidat accepté : crée (ou retrouve) l'étudiant et l'inscription,
     * avec les frais de l'offre figés à cette date.
     */
    public function enroll(Application $application, User $by): Enrollment
    {
        if ($application->status !== ApplicationStatus::ACCEPTED) {
            throw new BusinessRuleException('Seule une candidature acceptée peut donner lieu à une inscription.');
        }

        if (! $by->hasRole(UserRole::DIRECTEUR, UserRole::GESTIONNAIRE)) {
            throw new BusinessRuleException('Seuls le directeur et le gestionnaire peuvent inscrire un candidat.');
        }

        return DB::transaction(function () use ($application, $by) {
            $offering = $application->offering()->lockForUpdate()->firstOrFail();

            $enrolled = $offering->enrollments()->where('status', EnrollmentStatus::ENROLLED)->count();
            if ($offering->capacity !== null && $enrolled >= $offering->capacity) {
                throw new BusinessRuleException("Plus de place disponible pour cette offre ({$offering->capacity} places).");
            }

            $student = $this->findOrCreateStudent($application);

            if ($student->enrollments()->where('offering_id', $offering->id)->exists()) {
                throw new BusinessRuleException('Cet étudiant est déjà inscrit à cette offre.');
            }

            $enrollment = $student->enrollments()->create([
                'offering_id' => $offering->id,
                'application_id' => $application->id,
                'enrolled_on' => now()->toDateString(),
                'status' => EnrollmentStatus::ENROLLED,
                'fee_amount_due' => $offering->fee_amount,
                'funding_mode' => $offering->funding_mode,
            ]);

            $from = $application->status;
            $application->update(['status' => ApplicationStatus::ENROLLED, 'student_id' => $student->id]);
            $application->events()->create([
                'type' => 'status_changed',
                'from_status' => $from->value,
                'to_status' => ApplicationStatus::ENROLLED->value,
                'comment' => "Inscription {$student->student_number}",
                'user_id' => $by->id,
            ]);

            return $enrollment;
        });
    }

    /**
     * Dédoublonnage : même e-mail ; sinon même téléphone (normalisé) et même date de naissance,
     * ou même nom de famille quand la date manque. Un étudiant déjà connu qui s'inscrit
     * sur un autre campus y est rattaché.
     */
    private function findOrCreateStudent(Application $application): Student
    {
        $existing = Student::query()
            ->when($application->email, fn ($q) => $q->whereRaw('LOWER(email) = ?', [mb_strtolower($application->email)]))
            ->when(! $application->email, fn ($q) => $q->where('phone', $application->phone)
                ->when(
                    $application->birth_date,
                    fn ($q) => $q->whereDate('birth_date', $application->birth_date),
                    fn ($q) => $q->whereRaw('LOWER(last_name) = ?', [mb_strtolower((string) $application->last_name)]),
                ))
            ->first();

        if ($existing) {
            if ($application->place_id && $existing->place_id !== $application->place_id) {
                $existing->update(['place_id' => $application->place_id]);
            }

            return $existing;
        }

        return Student::create([
            'place_id' => $application->place_id,
            'first_name' => $application->first_name,
            'last_name' => $application->last_name,
            'gender' => $application->gender,
            'birth_date' => $application->birth_date,
            'birth_place' => $application->birth_place,
            'nationality' => $application->nationality,
            'phone' => $application->phone,
            'email' => $application->email,
            'address' => $application->address,
        ]);
    }
}
