@if ($rows === [])
    <p class="text-ink-soft">{{ __('No details were recorded.') }}</p>
@else
    <div class="scroll" tabindex="0" role="region" aria-label="{{ __('Changes') }}">
        <table class="grid-table">
            <thead><tr><th scope="col">{{ __('Field') }}</th><th scope="col">{{ __('Before') }}</th><th scope="col">{{ __('After') }}</th></tr></thead>
            <tbody>
                @foreach ($rows as $row)
                    <tr>
                        <th scope="row">{{ $row['field'] }}</th>
                        <td><del class="text-ink-soft">{{ $row['before'] }}</del></td>
                        <td><ins class="no-underline font-medium">{{ $row['after'] }}</ins></td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
@endif
