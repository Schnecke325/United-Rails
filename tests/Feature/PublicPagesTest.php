<?php

declare(strict_types=1);

namespace Tests\Feature;

use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Jede öffentliche Adresse muss erreichbar sein und ihren Rahmen mitbringen.
 * Die Adressen sind dieselben wie vor der Umstellung; dieser Test hält das fest.
 */
final class PublicPagesTest extends TestCase
{
    /** @return list<array{string, string}> */
    public static function seiten(): array
    {
        return [
            ['/', 'United Rails'],
            ['/projekt', 'Das Eisenbahnprojekt'],
            ['/projekt/historie', 'Historie'],
            ['/ueber-uns', 'Projekt und Community'],
            ['/ueber-uns/team', 'Das Team'],
            ['/server', 'Das Netz'],
            ['/server/karte', 'Netzkarte'],
            ['/server/navigator', 'Verbindungssuche'],
            ['/galerie', 'Bilder aus dem Netz'],
            ['/galerie/upload', 'Bild einreichen'],
            ['/downloads', 'Modpack'],
            ['/mitmachen/builder', 'Builder werden'],
            ['/community', 'Discord und YouTube'],
            ['/impressum', 'Impressum'],
            ['/datenschutz', 'Datenschutz'],
        ];
    }

    #[DataProvider('seiten')]
    public function test_seite_ist_erreichbar(string $uri, string $ueberschrift): void
    {
        $response = $this->get($uri);

        $response->assertOk();
        $response->assertSee($ueberschrift, escape: false);
        $response->assertSee('Zum Inhalt springen');
        $response->assertSee('Hauptnavigation', escape: false);
    }

    public function test_keine_seite_nennt_den_verein(): void
    {
        foreach (self::seiten() as [$uri]) {
            $html = (string) $this->get($uri)->getContent();

            $this->assertDoesNotMatchRegularExpression(
                '/verein|e\.\s?V\.|mitgliedschaft|mitglied werden/i',
                $html,
                "Vereinsbezug auf {$uri}",
            );
        }
    }

    public function test_mitgliedschaft_leitet_voruebergehend_zum_mitmachen(): void
    {
        $this->get('/mitmachen/mitgliedschaft')->assertStatus(302)->assertRedirect('/mitmachen/builder');
    }

    public function test_impressum_nennt_die_kontaktadressen(): void
    {
        $response = $this->get('/impressum');

        $response->assertSee('mailto:kontakt@united-rails.de', escape: false);
        $response->assertSee('mailto:Schnecke325@united-rails.de', escape: false);
    }

    public function test_unbekannte_adresse_zeigt_die_eigene_fehlerseite(): void
    {
        $response = $this->get('/gibt-es-nicht');

        $response->assertNotFound();
        $response->assertSee('Diese Strecke wurde nicht gefunden.');
    }

    public function test_upload_seite_wird_nicht_indexiert(): void
    {
        $this->get('/galerie/upload')->assertSee('noindex, follow', escape: false);
    }

    public function test_startseite_erfindet_keine_spielerzahlen(): void
    {
        $response = $this->get('/');

        $response->assertSee('Keine Daten');
        $response->assertSee('SERVER_STATUS_API_URL');
        $response->assertSee('Noch nicht hinterlegt (SERVER_URL)');
    }
}
