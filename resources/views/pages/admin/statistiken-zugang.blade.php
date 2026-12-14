@extends('layouts.public')

@section('title', 'Statistik')
@section('robots', 'noindex, nofollow')

@section('content')
    <x-layout.page-header eyebrow="Intern" title="Spielerstatistik" description="Dieser Bereich ist nur für das Team. Bitte den Zugangscode eingeben." />

    <x-ui.section tone="base">
        <form method="post" action="{{ route('admin.statistiken.zugang.pruefen') }}" class="max-w-sm space-y-4">
            @csrf
            <label for="code" class="block font-semibold text-fg">Zugangscode</label>
            <input id="code" name="code" type="password" required autocomplete="current-password" autofocus
                class="block h-11 w-full rounded-[var(--radius-md)] border border-[var(--border-strong)] bg-[var(--surface-inset)] px-3 text-base text-fg focus:outline-2 focus:outline-[var(--accent)]"
                @error('code') aria-invalid="true" aria-describedby="code-fehler" @enderror>
            @error('code')
                <p id="code-fehler" class="text-sm text-signal-stop">{{ $message }}</p>
            @enderror
            <x-ui.button type="submit">Weiter</x-ui.button>
        </form>
    </x-ui.section>
@endsection
