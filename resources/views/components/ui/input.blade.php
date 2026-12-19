@props(['name', 'label', 'type' => 'text', 'value' => null])
<div class="min-w-0">
    <label for="{{ $name }}" class="mb-1.5 block text-sm font-medium text-slate-800">{{ $label }}</label>
    <input id="{{ $name }}" name="{{ $name }}" type="{{ $type }}" @if($type !== 'password') value="{{ old($name, $value) }}" @endif
        @error($name) aria-invalid="true" aria-describedby="{{ $name }}-error" @enderror
        {{ $attributes->class(['kas-field', 'border-kas-error' => $errors->has($name)]) }}>
    @error($name)<p id="{{ $name }}-error" role="alert" class="mt-1 text-xs text-kas-error">{{ $message }}</p>@enderror
</div>
