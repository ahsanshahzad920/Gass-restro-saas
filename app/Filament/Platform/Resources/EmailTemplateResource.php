<?php

declare(strict_types=1);

namespace App\Filament\Platform\Resources;

use App\Filament\Platform\PlatformResource;
use App\Models\EmailTemplate;
use App\Support\Mail\EmailTemplates;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Forms\Components\MarkdownEditor;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Text;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\HtmlString;
use Illuminate\Support\Str;
use UnitEnum;

/** The system emails: subject + Markdown body with {{ variables }}, preview, test send, reset to default. */
class EmailTemplateResource extends PlatformResource
{
    protected static ?string $model = EmailTemplate::class;

    protected static string $permissionModule = 'email_templates';

    protected static array $permissionAbilities = ['view_any', 'update'];

    protected static string|BackedEnum|null $navigationIcon = 'lucide-mail';

    protected static string|UnitEnum|null $navigationGroup = 'Communication';

    protected static ?int $navigationSort = 20;

    protected static ?string $slug = 'email-templates';

    public static function getModelLabel(): string
    {
        return __('email template');
    }

    public static function getPluralModelLabel(): string
    {
        return __('Email templates');
    }

    public static function canCreate(): bool
    {
        return false;
    }

    private static function preview(string $subject, string $body): HtmlString
    {
        $r = EmailTemplates::render($subject, $body, collect(EmailTemplates::sample())->mapWithKeys(fn (array $p): array => [$p[0] => $p[1]])->all());

        return new HtmlString('<p class="mb-2 text-sm"><strong>'.e(__('Subject')).':</strong> '.e($r['subject']).'</p><div class="prose max-w-none rounded-lg border bg-white p-4 text-sm dark:bg-gray-900">'.Str::markdown($r['body'], ['html_input' => 'strip']).'</div>');
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            TextInput::make('subject')->label(__('Subject'))->required()->maxLength(200)->live(debounce: 600),
            MarkdownEditor::make('body')->label(__('Body (Markdown)'))->required()->live(debounce: 800),
            Text::make(fn (?EmailTemplate $record): string => __('Variables: :list', ['list' => collect((array) $record?->variables)->map(fn ($v) => '{{ '.$v.' }}')->implode(', ')])),
            Toggle::make('is_active')->label(__('Use this text (off = built-in text)')),
            Text::make(fn ($get): HtmlString => self::preview((string) $get('subject'), (string) $get('body'))),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(function ($query) {
                EmailTemplates::ensure();

                return $query->whereIn('key', array_keys(EmailTemplates::DEFAULTS));
            })
            ->columns([
                TextColumn::make('key')->label(__('Email'))->formatStateUsing(fn (string $state): string => __(EmailTemplates::DEFAULTS[$state][0] ?? $state))->description(fn (EmailTemplate $record): string => $record->key),
                TextColumn::make('subject')->label(__('Subject'))->limit(50)->wrap(),
                IconColumn::make('is_active')->label(__('Custom text on'))->boolean(),
                TextColumn::make('updated_at')->label(__('Updated'))->since()->toggleable(isToggledHiddenByDefault: true),
            ])
            ->recordActions([
                EditAction::make()->modalWidth('4xl'),
                Action::make('preview')->label(__('Preview'))->icon('lucide-eye')->modalSubmitAction(false)->modalCancelActionLabel(__('Close'))
                    ->modalContent(fn (EmailTemplate $record): HtmlString => self::preview((string) $record->subject, (string) $record->body)),
                Action::make('test')->label(__('Send test to me'))->icon('lucide-send')
                    ->authorize(fn (): bool => self::allowed('emails.send_test'))
                    ->action(function (EmailTemplate $record): void {
                        $r = EmailTemplates::render((string) $record->subject, (string) $record->body, collect(EmailTemplates::sample())->mapWithKeys(fn (array $p): array => [$p[0] => $p[1]])->all());
                        Mail::html(Str::markdown($r['body']), fn ($m) => $m->to((string) auth()->user()?->email)->subject('[Test] '.$r['subject']));
                        Notification::make()->title(__('Test sent to :email.', ['email' => auth()->user()?->email]))->success()->send();
                    }),
                Action::make('reset')->label(__('Reset to default'))->icon('lucide-rotate-ccw')->color('danger')
                    ->authorize(fn (): bool => self::allowed('email_templates.update'))
                    ->requiresConfirmation()->modalDescription(__('Puts back the built-in subject and text and switches the custom text off.'))
                    ->action(function (EmailTemplate $record): void {
                        [, $subject, $body] = EmailTemplates::DEFAULTS[$record->key];
                        $record->setTranslation('subject', 'en', $subject)->setTranslation('body', 'en', $body);
                        $record->is_active = false;
                        $record->save();
                        Notification::make()->title(__('Reset.'))->success()->send();
                    }),
            ]);
    }

    public static function getPages(): array
    {
        return ['index' => EmailTemplateResource\ManageEmailTemplates::route('/')];
    }
}
