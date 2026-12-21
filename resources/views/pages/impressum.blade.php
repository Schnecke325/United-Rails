@extends('layouts.public')

@section('title', 'Impressum')

@section('content')
    <x-layout.page-header eyebrow="Rechtliches" title="Impressum" />

    <x-ui.section tone="base">
        <div class="space-y-6">
            <x-ui.placeholder title="Name und Anschrift">
                Name und Anschrift des Betreibers liegen noch nicht vor. Hier steht bewusst
                kein erfundener Text.
            </x-ui.placeholder>

            <x-ui.prose>
                <h2>Verantwortlich für die Webseite</h2>
                <p>
                    E-Mail:
                    <a href="mailto:{{ config('site.operator_email') }}">{{ config('site.operator_email') }}</a>
                </p>
                <h2>Allgemeiner Kontakt</h2>
                <p>
                    E-Mail:
                    <a href="mailto:{{ config('site.contact_email') }}">{{ config('site.contact_email') }}</a>
                </p>
            </x-ui.prose>
        </div>
    </x-ui.section>
@endsection
