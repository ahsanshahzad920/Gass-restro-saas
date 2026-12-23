<?php

declare(strict_types=1);

namespace App\Filament\Platform\Resources\TenantResource;

use App\Actions\Domains\AddCustomDomain;
use App\Billing\SubscriptionService;
use App\Enums\UsageMetric;
use App\Filament\Platform\Resources\TenantResource;
use App\Jobs\CheckCustomDomain;
use App\Rules\CustomHostname;
use App\Models\Activity;
use App\Models\Branch;
use App\Models\Domain;
use App\Models\Membership;
use App\Models\Subscription;
use App\Models\SubscriptionPayment;
use App\Models\Tenant;
use App\Models\TenantNote;
use App\Models\TenantSite;
use App\Support\Tenancy\TenantPlan;
use App\Support\Website\ThemeRegistry;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ViewRecord;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/** One restaurant: header with status and plan, and tabs for overview, subscription, payments, domains, staff, activity and notes. */
class ViewTenant extends ViewRecord
{
    protected static string $resource = TenantResource::class;

    protected string $view = 'filament.platform.tenant-view';

    public string $note = '';

    public string $newDomain = '';

    public function tenant(): Tenant
    {
        /** @var Tenant */
        return $this->getRecord();
    }

    public function getTitle(): string
    {
        return $this->tenant()->name;
    }

    protected function getHeaderActions(): array
    {
        $all = TenantActions::all();

        return [...array_slice($all, 0, 2), ActionGroup::make(array_slice($all, 2))->label(__('Actions'))->button()->icon('lucide-ellipsis')];
    }

    /** @return array{site: ?TenantSite, logo: ?string, theme: ?string, branch: ?object, mrr: string} */
    public function overview(): array
    {
        return $this->tenant()->run(function (): array {
            $site = TenantSite::query()->first();

            return [
                'site' => $site,
                'logo' => $site?->getFirstMediaUrl('logo') ?: null,
                'theme' => app(ThemeRegistry::class)->find($site?->theme_key)?->name,
                'branch' => Branch::query()->where('is_default', true)->first(),
                'mrr' => TenantActions::mrr($this->tenant()),
            ];
        });
    }

    /** @return list<array{label: string, used: int, limit: int|null}> */
    public function usage(): array
    {
        $plan = app(TenantPlan::class);

        return array_map(fn (UsageMetric $m): array => ['label' => ucfirst($m->label()), 'used' => $plan->usage($this->tenant(), $m), 'limit' => $plan->limit($this->tenant(), $m)], UsageMetric::cases());
    }

    /** @return Collection<int, Subscription> */
    public function subscriptions(): Collection
    {
        return Subscription::withoutTenancy()->with(['plan', 'coupon'])->where('tenant_id', $this->tenant()->id)->latest('id')->get();
    }

    public function currentSubscription(): ?Subscription
    {
        return app(SubscriptionService::class)->current($this->tenant());
    }

    /** @return Collection<int, SubscriptionPayment> */
    public function payments(): Collection
    {
        return SubscriptionPayment::withoutTenancy()->with(['invoice' => fn ($q) => $q->withoutGlobalScopes()])->where('tenant_id', $this->tenant()->id)->latest('id')->limit(50)->get();
    }

    /** @return Collection<int, Domain> */
    public function domains(): Collection
    {
        return Domain::withoutTenancy()->where('tenant_id', $this->tenant()->id)->orderByDesc('is_primary')->get();
    }

    /** @return Collection<int, Membership> */
    public function staff(): Collection
    {
        return Membership::withoutTenancy()->with('user')->where('tenant_id', $this->tenant()->id)->get();
    }

    /** @return Collection<int, Activity> */
    public function activity(): Collection
    {
        $t = $this->tenant();

        return Activity::query()->with('causer')
            ->where(fn ($q) => $q->where('tenant_id', $t->id)->orWhere(fn ($s) => $s->where('subject_type', $t->getMorphClass())->where('subject_id', $t->id)))
            ->latest('id')->limit(100)->get();
    }

    /**
     * Specific billing actions for the Subscription tab (trial extended, plan changed, cancelled, refunds …).
     *
     * @return Collection<int, Activity>
     */
    public function billingEvents(): Collection
    {
        return Activity::query()->with('causer')->where('tenant_id', $this->tenant()->id)
            ->where(fn ($q) => $q->where('event', 'like', 'subscription.%')->orWhere('event', 'like', 'payment.%')->orWhere('event', 'like', 'invoice.%')->orWhereIn('event', ['tenant.plan_started', 'tenant.comp_given']))
            ->whereNotIn('event', ['subscription.created', 'subscription.updated', 'subscription.deleted', 'subscription_payment.created', 'subscription_payment.updated'])
            ->latest('id')->limit(50)->get();
    }

    /** @return Collection<int, TenantNote> */
    public function notes(): Collection
    {
        return TenantNote::query()->with('user')->where('tenant_id', $this->tenant()->id)->latest('id')->get();
    }

    public function addNote(): void
    {
        abort_unless(auth()->user()?->canPlatform('tenants.update') ?? false, 403);
        $this->validate(['note' => ['required', 'string', 'max:5000']]);
        TenantNote::query()->create(['tenant_id' => $this->tenant()->id, 'user_id' => auth()->id(), 'body' => $this->note]);
        activity('platform')->causedBy(auth()->user())->performedOn($this->tenant())->event('tenant.note_added')->log('Added a note — '.$this->tenant()->name);
        $this->note = '';
        Notification::make()->title(__('Note added.'))->success()->send();
    }

    /** The author may change their note for 15 minutes; anyone with tenants.update at any time. */
    public function canChangeNote(TenantNote $note): bool
    {
        $me = auth()->user();

        return ($me?->canPlatform('tenants.update') ?? false)
            || ($note->user_id === $me?->id && $note->created_at !== null && $note->created_at->gt(now()->subMinutes(15)));
    }

    private function ownNote(int $id): TenantNote
    {
        $note = TenantNote::query()->where('tenant_id', $this->tenant()->id)->findOrFail($id);
        abort_unless($this->canChangeNote($note), 403, __('You can no longer change this note.'));

        return $note;
    }

    public function updateNote(int $id, string $body): void
    {
        $note = $this->ownNote($id);
        validator(['body' => $body], ['body' => ['required', 'string', 'max:5000']])->validate();
        $before = $note->body;
        $note->forceFill(['body' => $body])->save();
        activity('platform')->causedBy(auth()->user())->performedOn($this->tenant())->event('tenant.note_edited')
            ->withProperties(['note_id' => $note->id, 'changes' => ['body' => ['before' => $before, 'after' => $body]]])->log('Edited a note — '.$this->tenant()->name);
        Notification::make()->title(__('Note updated.'))->success()->send();
    }

    /** Delete a note behind the standard Filament confirmation modal (not a native confirm()). */
    public function deleteNoteAction(): Action
    {
        return Action::make('deleteNote')
            ->label(__('Delete'))->link()->color('danger')
            ->requiresConfirmation()
            ->modalHeading(__('Delete note'))
            ->modalDescription(__('This cannot be undone.'))
            ->action(fn (array $arguments): mixed => $this->deleteNote((int) ($arguments['note'] ?? 0)));
    }

    public function deleteNote(int $id): void
    {
        $note = $this->ownNote($id);
        activity('platform')->causedBy(auth()->user())->performedOn($this->tenant())->event('tenant.note_deleted')
            ->withProperties(['note_id' => $note->id, 'body' => $note->body])->log('Deleted a note — '.$this->tenant()->name);
        $note->delete();
        Notification::make()->title(__('Note deleted.'))->success()->send();
    }

    public function verifyDomain(int $id): void
    {
        abort_unless(auth()->user()?->canPlatform('tenants.update') ?? false, 403);
        $domain = Domain::withoutTenancy()->where('tenant_id', $this->tenant()->id)->findOrFail($id);
        CheckCustomDomain::dispatch($domain->id);
        activity('platform')->causedBy(auth()->user())->performedOn($this->tenant())->event('tenant.domain_check')->log('Started a DNS check for '.$domain->domain);
        Notification::make()->title(__('Checking :domain. Refresh in a minute.', ['domain' => $domain->domain]))->success()->send();
    }

    /** Add a custom domain to this restaurant; the DNS records to set then show on the tab. */
    public function addDomain(AddCustomDomain $add): void
    {
        abort_unless(auth()->user()?->canPlatform('tenants.update') ?? false, 403);
        $this->validate(['newDomain' => ['required', 'string', 'max:255', new CustomHostname]]);
        $domain = $add->handle($this->tenant(), $this->newDomain);
        activity('platform')->causedBy(auth()->user())->performedOn($this->tenant())->event('tenant.domain_added')->withProperties(['domain' => $domain->domain])->log('Added custom domain '.$domain->domain.' — '.$this->tenant()->name);
        $this->newDomain = '';
        Notification::make()->title(__('Domain added. Set the DNS records shown, then verify.'))->success()->send();
    }

    public function makeDomainPrimary(int $id): void
    {
        abort_unless(auth()->user()?->canPlatform('tenants.update') ?? false, 403);
        $domain = Domain::withoutTenancy()->where('tenant_id', $this->tenant()->id)->findOrFail($id);
        if (! $domain->isVerified()) {
            Notification::make()->danger()->title(__('Verify the domain before making it primary.'))->send();

            return;
        }
        DB::transaction(function () use ($domain): void {
            Domain::withoutTenancy()->where('tenant_id', $this->tenant()->id)->where('is_primary', true)->update(['is_primary' => false]);
            $domain->forceFill(['is_primary' => true])->save();
        });
        activity('platform')->causedBy(auth()->user())->performedOn($this->tenant())->event('tenant.domain_primary')->withProperties(['domain' => $domain->domain])->log('Set primary domain '.$domain->domain.' — '.$this->tenant()->name);
        Notification::make()->title(__(':domain is now the main address.', ['domain' => $domain->domain]))->success()->send();
    }

    public function removeDomain(int $id): void
    {
        abort_unless(auth()->user()?->canPlatform('tenants.update') ?? false, 403);
        $domain = Domain::withoutTenancy()->where('tenant_id', $this->tenant()->id)->findOrFail($id);
        activity('platform')->causedBy(auth()->user())->performedOn($this->tenant())->event('tenant.domain_removed')->withProperties(['domain' => $domain->domain])->log('Removed custom domain '.$domain->domain.' — '.$this->tenant()->name);
        $domain->delete();
        Notification::make()->title(__('Domain removed.'))->success()->send();
    }
}
