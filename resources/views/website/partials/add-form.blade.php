{{-- One-tap "Add": works without JavaScript (posts, then comes back); website.js sends it in the background. --}}
<form method="post" action="{{ route('tenant.site.cart.add') }}" data-add class="{{ $formClass ?? '' }}">
    <input type="hidden" name="item" value="{{ $item->id }}">
    <button type="submit" class="{{ $class ?? 'ws-btn ws-btn-solid' }}" aria-label="{{ __('Add :name to cart', ['name' => $item->name]) }}">{!! $label ?? '<span aria-hidden="true">+</span> '.e(__('Add')) !!}</button>
</form>
