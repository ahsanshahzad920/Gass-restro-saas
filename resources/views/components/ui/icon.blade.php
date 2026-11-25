@props(['name', 'label' => null])
{{ \App\Support\Design\Icon::svg($name, $attributes->get('class', 'size-5'), $label) }}
