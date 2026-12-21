@extends('layouts.public')

@section('title', 'Über uns')
@section('description', 'United Rails: Minecraft-Eisenbahnprojekt, Community und Team.')

@section('content')
    @php
        $pillars = [
            ['title' => 'Das Minecraft-Projekt', 'body' => 'Auf dem Server entsteht ein zusammenhängendes Eisenbahnnetz mit Strecken, Bahnhöfen, Fahrzeugen und Fahrplänen.'],
            ['title' => 'Die Community', 'body' => 'Gebaut, geplant und gefahren wird gemeinsam. Der Austausch läuft über Discord.'],
        ];
    @endphp

    <x-layout.page-header
        eyebrow="Über uns"
        title="Projekt und Community"
        description="United Rails ist ein Minecraft-Eisenbahnprojekt mit eigener Community."
    />

    <x-ui.section tone="base">
        <ul class="grid gap-4 md:grid-cols-2">
            @foreach ($pillars as $pillar)
                <li>
                    <x-ui.card class="h-full">
                        <x-ui.card-body class="space-y-3">
                            <x-ui.card-title>{{ $pillar['title'] }}</x-ui.card-title>
                            <p class="text-sm text-fg-secondary">{{ $pillar['body'] }}</p>
                        </x-ui.card-body>
                    </x-ui.card>
                </li>
            @endforeach
        </ul>

        <div class="mt-10">
            <x-ui.prose>
                <h2>Ziele</h2>
                <p>
                    Das Projekt ist auf Dauer angelegt. Strecken und Bahnhöfe werden nicht nur
                    gebaut, sondern auch betrieben, gepflegt und erweitert.
                </p>
            </x-ui.prose>
        </div>
    </x-ui.section>

    <x-ui.section tone="grid">
        <x-ui.section-heading
            eyebrow="Team"
            title="Team"
            description="Die Profile pflegt das Team selbst im internen Bereich."
        />
        <div class="mt-8">
            <x-ui.button :href="route('ueber-uns.team')" variant="secondary">
                Zum Team
            </x-ui.button>
        </div>
    </x-ui.section>
@endsection
