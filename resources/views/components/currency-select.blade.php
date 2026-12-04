@props([
    'model' => 'currencySymbol',
    'label' => 'Currency',
    'id' => null,
])

@php
    $id = $id ?? 'currency-' . md5($model);
    // Symbols only: every calculator prints the value straight before the
    // number, so storing "₹" is enough and keeps the Alpine state trivial.
    $currencies = [
        '$' => 'USD / CAD / AUD ($)',
        '€' => 'EUR (€)',
        '£' => 'GBP (£)',
        '₹' => 'INR (₹)',
        '¥' => 'JPY / CNY (¥)',
    ];
@endphp

<div class="form-control w-full">
    <label for="{{ $id }}" class="label py-1">
        <span class="label-text font-bold text-xs uppercase tracking-wider text-base-content/60 font-mono">{{ $label }}</span>
    </label>
    <select
        id="{{ $id }}"
        aria-label="{{ $label }}"
        x-model="{{ $model }}"
        {{ $attributes->merge(['class' => 'select select-bordered rounded-xl w-full text-sm']) }}
    >
        @foreach($currencies as $symbol => $name)
            <option value="{{ $symbol }}">{{ $name }}</option>
        @endforeach
    </select>
</div>
