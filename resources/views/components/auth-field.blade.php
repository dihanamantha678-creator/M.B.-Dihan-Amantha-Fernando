@props(['name', 'label', 'icon', 'type' => 'text', 'value' => null, 'hint' => null, 'toggle' => false])
{{--
| One field on the log-in pages (Part 11): its label above, an icon inside on the left and, for a
| password, a button on the right that shows or hides what was typed (resources/js/app.js). The
| button stays hidden without JavaScript, because it would do nothing.
| Use: <x-auth-field name="email" type="email" label="Email" icon="envelope" :value="old('email')" autocomplete="username" />
--}}
@php($describedBy = trim(($hint ? $name.'-hint ' : '').($errors->has($name) ? $name.'-error' : '')))
<div class="auth-field">
    <label for="{{ $name }}" class="form-label">{{ $label }}</label>
    <div class="field-wrap">
        <i class="bi bi-{{ $icon }} field-icon" aria-hidden="true"></i>
        <input type="{{ $type }}" id="{{ $name }}" name="{{ $name }}" @if ($value !== null) value="{{ $value }}" @endif
               {{ $attributes->class(['form-control', 'has-toggle' => $toggle, 'is-invalid' => $errors->has($name)]) }}
               @if ($describedBy !== '') aria-describedby="{{ $describedBy }}" @endif
               @error($name) aria-invalid="true" @enderror>
        @if ($toggle)
            <button type="button" class="field-toggle" data-password-toggle="{{ $name }}"
                    aria-label="Show password" aria-pressed="false" hidden>
                <i class="bi bi-eye" aria-hidden="true"></i>
            </button>
        @endif
    </div>
    @if ($hint)
        <div class="form-text" id="{{ $name }}-hint">{{ $hint }}</div>
    @endif
    @error($name)
        <div class="invalid-feedback d-block" id="{{ $name }}-error">{{ $message }}</div>
    @enderror
</div>
