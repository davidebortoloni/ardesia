@props(string $name, string $label, string $type = 'text')
<label>
    {{ $label }}
    <input {{ $attributes->merge(['type' => $type, 'name' => $name, 'value' => $type === 'password' ? null : $view->old($name), 'aria-invalid' => $view->error($name) === null ? null : 'true']) }} required>
    @error($name)
    <span class="error">{{ $message }}</span>
    @enderror
</label>
