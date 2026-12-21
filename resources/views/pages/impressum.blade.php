@extends('layouts.public')

@section('title', 'Impressum')

@section('content')
    <x-layout.page-header eyebrow="Rechtliches" title="Impressum" />

    <x-ui.section tone="base">
        <x-ui.placeholder title="Impressumsangaben">
            Name, Anschrift und Kontakt des Betreibers liegen noch nicht vor. Hier steht
            bewusst kein erfundener Text. Die Seite bleibt bis zur Zulieferung leer.
        </x-ui.placeholder>
    </x-ui.section>
@endsection
