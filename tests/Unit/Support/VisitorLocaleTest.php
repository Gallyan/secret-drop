<?php

namespace Tests\Unit\Support;

use App\Support\VisitorLocale;
use Carbon\CarbonImmutable;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class VisitorLocaleTest extends TestCase
{
    /** @return array<string, array{string, string}> */
    public static function acceptLanguages(): array
    {
        return [
            'région en majuscules' => ['fr-FR', 'FR'],
            'région en minuscules' => ['fr-fr', 'FR'],
            'langue seule' => ['ja', 'JP'],
            'langue seule en majuscules' => ['JA', 'JP'],
            'région numérique ONU repliée sur la langue' => ['es-419', 'ES'],
            'script puis région' => ['zh-Hant-TW', 'TW'],
            'script latin puis région' => ['sr-Latn-RS', 'RS'],
            'script sans région, langue connue' => ['zh-Hans', 'CN'],
            'script sans région, langue inconnue' => ['sr-Latn', 'XX'],
            'langue de trois lettres inconnue' => ['fil', 'XX'],
            'liste avec qualité' => ['de-DE,de;q=0.9', 'DE'],
            'qualité sur la première langue' => ['pt-BR;q=0.8, en;q=0.5', 'BR'],
            'espaces autour des valeurs' => ['  it-IT , en', 'IT'],
            'joker' => ['*', 'XX'],
            'en-tête vide' => ['', 'XX'],
        ];
    }

    /** Vérifie que le pays est toujours un code de deux lettres déduit d'Accept-Language. */
    #[DataProvider('acceptLanguages')]
    public function testCountryIsATwoLetterCodeFromAcceptLanguage(string $acceptLanguage, string $expectedCountry): void
    {
        $this->assertSame($expectedCountry, VisitorLocale::country($acceptLanguage));
    }

    /** @return array<string, array{string, int, int}> */
    public static function timezoneOffsets(): array
    {
        return [
            'UTC' => ['2026-09-15 10:45:00', 0, 10],
            'UTC+2 (Paris, heure d\'été)' => ['2026-09-15 10:45:00', -120, 12],
            'UTC-5 avec passage au jour précédent' => ['2026-09-15 03:00:00', 300, 22],
            'UTC+5:30 (Inde)' => ['2026-09-15 10:45:00', -330, 16],
            'UTC-9:30 (Marquises)' => ['2026-09-15 10:15:00', 570, 0],
            'UTC+14, borne haute réaliste' => ['2026-09-15 10:45:00', -840, 0],
            'UTC-12, borne basse réaliste' => ['2026-09-15 10:45:00', 720, 22],
            'dernière minute de la journée' => ['2026-09-15 23:59:00', 0, 23],
            'décalage qui fait passer minuit' => ['2026-09-15 23:30:00', -60, 0],
            'minuit pile chez le visiteur' => ['2026-09-15 22:00:00', -120, 0],
            '1 h chez le visiteur, le lendemain' => ['2026-09-15 23:00:00', -120, 1],
            'décalage positif hors bornes ignoré' => ['2026-09-15 10:59:00', 100000, 10],
            'décalage négatif hors bornes ignoré' => ['2026-09-15 10:45:00', -100000, 10],
        ];
    }

    /** Vérifie que l'heure locale tient compte des minutes du décalage et ignore les décalages irréalistes. */
    #[DataProvider('timezoneOffsets')]
    public function testLocalHourFollowsTheBrowserOffset(string $utcNow, int $tzOffset, int $expectedLocalHour): void
    {
        $now = CarbonImmutable::parse($utcNow, 'UTC');

        $this->assertSame($expectedLocalHour, VisitorLocale::localHour($now, $tzOffset));
    }
}
