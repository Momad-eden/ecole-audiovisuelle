<?php

namespace App\Notifications;

use App\Enums\ApplicationStatus;
use App\Models\Application;
use App\Models\Setting;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * E-mail au candidat à chaque décision : entretien, acceptation, liste d'attente, refus.
 * Les textes français se modifient dans Paramètres du site › E-mails aux candidats ; les candidats anglophones
 * reçoivent le texte anglais par défaut.
 */
class ApplicationDecision extends Notification implements ShouldQueue
{
    use Queueable;

    public const STATUSES = [
        ApplicationStatus::INTERVIEW_SCHEDULED, ApplicationStatus::ACCEPTED, ApplicationStatus::WAITLISTED, ApplicationStatus::REJECTED,
    ];

    public const PLACEHOLDERS = '{prenom}, {formation}, {reference}, {date} et {lieu}';

    /** @var array<string, array{fr: string, en: string}> */
    public const DEFAULTS = [
        'interview_scheduled' => [
            'fr' => "Votre candidature à la formation {formation} a retenu notre attention. Nous vous invitons à un entretien le {date}, {lieu}.\n\nMerci de confirmer votre présence en répondant à cet e-mail ou par téléphone.",
            'en' => "Your application for {formation} caught our attention. We invite you to an interview on {date}, {lieu}.\n\nPlease confirm your attendance by replying to this email or by phone.",
        ],
        'accepted' => [
            'fr' => "Bonne nouvelle : votre candidature à la formation {formation} est acceptée.\n\nNotre secrétariat vous contacte pour finaliser votre inscription : pièces à fournir, frais de scolarité et date de rentrée.",
            'en' => "Good news: your application for {formation} has been accepted.\n\nOur office will contact you to complete your enrolment: documents, tuition fees and start date.",
        ],
        'waitlisted' => [
            'fr' => 'Votre candidature à la formation {formation} est placée sur liste d\'attente. Nous vous recontactons dès qu\'une place se libère.',
            'en' => 'Your application for {formation} has been placed on the waiting list. We will contact you as soon as a place becomes available.',
        ],
        'rejected' => [
            'fr' => "Nous avons étudié avec attention votre candidature à la formation {formation}. Nous ne pouvons malheureusement pas y donner une suite favorable pour cette session.\n\nNous vous encourageons à candidater de nouveau lors d'une prochaine session.",
            'en' => "We have carefully reviewed your application for {formation}. Unfortunately, we are unable to offer you a place for this session.\n\nWe encourage you to apply again for a future session.",
        ],
    ];

    public const SUBJECTS = [
        'interview_scheduled' => ['fr' => 'invitation à un entretien', 'en' => 'interview invitation'],
        'accepted' => ['fr' => 'candidature acceptée', 'en' => 'application accepted'],
        'waitlisted' => ['fr' => 'liste d\'attente', 'en' => 'waiting list'],
        'rejected' => ['fr' => 'réponse à votre candidature', 'en' => 'decision on your application'],
    ];

    public function __construct(public Application $application, public ApplicationStatus $status) {}

    public static function concerns(ApplicationStatus $status): bool
    {
        return in_array($status, self::STATUSES, true);
    }

    /** E-mail si le candidat en a donné un ; WhatsApp si la passerelle de l'école est branchée et qu'un numéro est connu. */
    public function via(object $notifiable): array
    {
        return array_values(array_filter([
            filled($notifiable->routeNotificationFor('mail', $this)) ? 'mail' : null,
            filled($notifiable->routeNotificationFor('whatsapp', $this)) ? 'whatsapp' : null,
        ]));
    }

    public function toMail(object $notifiable): MailMessage
    {
        $message = $this->message();

        return (new MailMessage)
            ->subject($message['subject'])
            ->greeting($message['greeting'])
            ->lines($message['lines'])
            ->when($message['contact'], fn (MailMessage $m) => $m->line($message['contact']))
            ->salutation($message['signature']);
    }

    /** Même message qu'à l'e-mail, en texte simple (WhatsApp met en gras ce qui est entre astérisques). */
    public function toWhatsApp(object $notifiable): string
    {
        $message = $this->message();

        return implode("\n\n", array_filter([
            $message['greeting'],
            ...$message['lines'],
            "*{$message['subject']}*",
            $message['contact'],
            $message['signature'],
        ]));
    }

    /** @return array{subject: string, greeting: string, lines: array<int, string>, contact: ?string, signature: string} */
    private function message(): array
    {
        $application = $this->application->loadMissing(['offering.cohort.program', 'offering.track']);
        $settings = Setting::current();
        $english = $application->locale === 'en';
        $key = $this->status->value;

        $text = $english ? self::DEFAULTS[$key]['en'] : (filled($settings->candidate_mails[$key] ?? null) ? $settings->candidate_mails[$key] : self::DEFAULTS[$key]['fr']);
        $text = strtr($text, [
            '{prenom}' => $application->first_name,
            '{formation}' => $application->offering?->cohort?->program?->title ?? '',
            '{reference}' => $application->reference,
            '{date}' => $application->interview_at?->format($english ? 'd/m/Y \\a\\t H:i' : 'd/m/Y à H:i') ?? '',
            '{lieu}' => $application->interview_location ?: ($english ? 'at the school' : 'à l\'école'),
        ]);

        $label = $english ? 'Application' : 'Candidature';

        return [
            'subject' => "{$label} {$application->reference} : ".self::SUBJECTS[$key][$english ? 'en' : 'fr'],
            'greeting' => ($english ? 'Hello ' : 'Bonjour ').$application->first_name.',',
            'lines' => array_values(array_filter(array_map('trim', explode("\n", $text)))),
            'contact' => $settings->phone ? ($english ? 'Any question? Call us on ' : 'Une question ? Appelez-nous au ').$settings->phone.'.' : null,
            'signature' => ($english ? 'The ' : 'L\'équipe de ').$settings->school_name.($english ? ' team' : ''),
        ];
    }
}
