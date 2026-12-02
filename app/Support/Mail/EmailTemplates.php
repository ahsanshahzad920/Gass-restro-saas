<?php

declare(strict_types=1);

namespace App\Support\Mail;

use App\Models\EmailTemplate;
use Illuminate\Mail\Markdown;
use Illuminate\Notifications\Messages\MailMessage;

/**
 * The system emails and their default text. A template edited on Platform › Email templates (and active)
 * replaces the default subject and Markdown body; {{ variable }} placeholders are filled when sending.
 */
final class EmailTemplates
{
    /** key => [name, subject, markdown body, variables] */
    public const array DEFAULTS = [
        'welcome' => ['Welcome', 'Welcome to {{ app }}, {{ restaurant }} is ready', "Hi {{ name }},\n\nYour restaurant account is set up. Follow the checklist in your dashboard to add your menu, choose a website theme and take your first order.\n\nYour free trial ends on {{ trial }}.\n\n[Open dashboard]({{ url }})", ['app', 'restaurant', 'name', 'trial', 'url']],
        'trial_ending_3d' => ['Trial ends in 3 days', 'Your trial of {{ plan }} ends on {{ date }}', "Hi {{ name }},\n\nChoose how to pay before {{ date }} to keep {{ restaurant }} online without a break.\n\n[Choose a payment method]({{ url }})", ['plan', 'date', 'restaurant', 'name', 'url']],
        'trial_ending_1d' => ['Trial ends tomorrow', 'Your {{ plan }} trial ends tomorrow', "Hi {{ name }},\n\nYour trial ends on {{ date }}. Add a payment method today to keep {{ restaurant }} open.\n\n[Choose a payment method]({{ url }})", ['plan', 'date', 'restaurant', 'name', 'url']],
        'receipt' => ['Payment receipt', 'Receipt {{ number }} from {{ app }}', "Thank you. We received {{ amount }} for {{ plan }}.\n\nYour next payment is due on {{ next }}.\n\n[Download invoice]({{ url }})", ['number', 'amount', 'plan', 'next', 'app', 'url']],
        'payment_failed' => ['Payment failed', 'Payment failed for {{ restaurant }}', "We could not take {{ amount }} for {{ plan }}.\n\nReason: {{ reason }}\n\nUpdate your payment details by {{ grace }} to keep your plan.\n\n[Update payment details]({{ url }})", ['restaurant', 'amount', 'plan', 'reason', 'grace', 'url']],
        'canceled' => ['Subscription cancelled', 'Your {{ plan }} plan is cancelled', "You keep every feature until {{ ends }}. You can resume any time before then.\n\n[Open billing]({{ url }})", ['plan', 'ends', 'url']],
        'plan_changed' => ['Plan changed', 'You are now on {{ plan }}', "Your plan changed to {{ plan }} ({{ amount }}).\n\n[Open billing]({{ url }})", ['plan', 'amount', 'url']],
        'suspended' => ['Restaurant suspended', '{{ restaurant }} is suspended', "Your website and dashboard are paused.\n\nReason: {{ reason }}\n\nContact us if you think this is a mistake.", ['restaurant', 'reason']],
        'owner_invite' => ['Owner invite (restaurant created by us)', 'Your restaurant {{ restaurant }} is ready on {{ app }}', "Hi {{ name }},\n\nWe created {{ restaurant }} for you. Set your password to sign in.\n\n[Set password]({{ url }})", ['name', 'restaurant', 'app', 'url']],
        'platform_invite' => ['Platform team invite', 'You are invited to the {{ app }} platform', "{{ by }} invited you to the {{ app }} platform team as {{ roles }}.\n\nSet your password, then set up two-factor authentication. The link works for {{ hours }} hours.\n\n[Accept invitation]({{ url }})", ['by', 'app', 'roles', 'hours', 'url']],
    ];

    /** @return list<array{string, string}> Sample values for previews and test emails. */
    public static function sample(): array
    {
        return [
            ['app', (string) config('app.name')], ['restaurant', 'Harbour Noodle Bar'], ['name', 'Alex'], ['plan', 'Growth'], ['trial', now()->addDays(14)->toFormattedDateString()],
            ['date', now()->addDays(3)->toFormattedDateString()], ['amount', 'A$89'], ['number', 'INV-2026-000123'], ['next', now()->addMonth()->toFormattedDateString()],
            ['reason', 'Card declined'], ['grace', now()->addDays(7)->toFormattedDateString()], ['ends', now()->addDays(20)->toFormattedDateString()],
            ['by', 'Platform Admin'], ['roles', 'Finance'], ['hours', '72'], ['url', url('/')],
        ];
    }

    /** Creates a row per system email (with the default text) so they can be listed and edited. */
    public static function ensure(): void
    {
        foreach (self::DEFAULTS as $key => [$name, $subject, $body, $vars]) {
            EmailTemplate::query()->firstOrCreate(['key' => $key], ['subject' => ['en' => $subject], 'body' => ['en' => $body], 'variables' => $vars, 'is_active' => false]);
        }
    }

    /**
     * The edited version of a template, if it is switched on; null means "use the built-in text".
     *
     * @param  array<string, string|int|null>  $vars
     * @return array{subject: string, body: string}|null
     */
    public static function override(string $key, array $vars): ?array
    {
        $t = EmailTemplate::query()->where('key', $key)->where('is_active', true)->first();

        return $t === null ? null : self::render((string) $t->subject, (string) $t->body, $vars);
    }

    /**
     * @param  array<string, string|int|null>  $vars
     * @return array{subject: string, body: string}
     */
    public static function render(string $subject, string $body, array $vars): array
    {
        $vars += ['app' => (string) config('app.name')];
        $fill = fn (string $text): string => (string) preg_replace_callback('/\{\{\s*([a-z_]+)\s*\}\}/', fn (array $m): string => (string) ($vars[$m[1]] ?? ''), $text);

        return ['subject' => $fill($subject), 'body' => $fill($body)];
    }

    /**
     * The email exactly as it is sent (same mail layout, logo, colours and buttons): subject, HTML and plain text.
     *
     * @param  array<string, string|int|null>  $vars
     * @return array{subject: string, html: string, text: string}
     */
    public static function preview(string $subject, string $body, array $vars): array
    {
        $r = self::render($subject, $body, $vars);
        $message = (new MailMessage)->subject($r['subject'])->markdown('mail.template', ['body' => $r['body']]);
        $data = $message->data();

        return [
            'subject' => $r['subject'],
            'html' => (string) $message->render(),
            'text' => (string) app(Markdown::class)->renderText('mail.template', $data),
        ];
    }

    /** @param array<string, string|int|null> $vars */
    public static function mail(string $key, array $vars): ?MailMessage
    {
        $t = self::override($key, $vars);

        return $t === null ? null : (new MailMessage)->subject($t['subject'])->markdown('mail.template', ['body' => $t['body']])
            ->withSymfonyMessage(fn ($m) => $m->getHeaders()->addTextHeader('X-Template', $key));
    }
}
