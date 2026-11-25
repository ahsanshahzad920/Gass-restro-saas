<x-layouts.app :title="__('People')" wide :nav="\App\Support\Navigation::admin()">
    <h1 class="text-3xl font-extrabold">{{ __('People') }}</h1>
    <form method="GET" class="mt-6 flex max-w-xl flex-wrap items-end gap-3">
        <div class="grow"><x-field :label="__('Name or email')" name="search" type="search" :value="$search" /></div>
        <button type="submit" class="button button-quiet min-h-12">{{ __('Search') }}</button>
    </form>
    <div class="card mt-6 overflow-x-auto p-0">
        <table class="w-full min-w-[36rem] text-start">
            <thead class="border-b border-line text-sm text-ink-soft"><tr>@foreach ([__('Name'), __('Email'), __('Two-factor')] as $heading)<th scope="col" class="px-5 py-3 text-start font-semibold">{{ $heading }}</th>@endforeach</tr></thead>
            <tbody>
                @forelse ($users as $account)
                    <tr class="border-b border-line last:border-0">
                        <td class="px-5 py-4"><a class="link" href="{{ route('admin.users.show', $account->ulid) }}">{{ $account->name }}</a></td>
                        <td class="px-5 py-4">{{ $account->email }}</td>
                        <td class="px-5 py-4">{{ $account->hasEnabledTwoFactorAuthentication() ? __('On') : __('Off') }}</td>
                    </tr>
                @empty
                    <tr><td colspan="3" class="px-5 py-10 text-center text-ink-soft">{{ __('Nobody matches that search.') }}</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    <div class="mt-4">{{ $users->links() }}</div>
</x-layouts.app>
