<?php

namespace App\Support;

use App\Models\Setting;

/** Données structurées schema.org (JSON-LD) des pages de services : aide Google à comprendre et présenter l'offre. */
final class Seo
{
    /** CotaTrans comme entreprise locale (Abidjan, Côte d'Ivoire). */
    public static function entreprise(): array
    {
        return array_filter([
            '@type' => 'LocalBusiness',
            '@id' => url('/').'#entreprise',
            'name' => 'CotaTrans',
            'url' => url('/'),
            'logo' => asset('images/logo-icone.svg'),
            'image' => asset('images/og-cotatrans.jpg'),
            'telephone' => Setting::get('contact_tel') ?: null,
            'priceRange' => 'Sur devis',
            'address' => ['@type' => 'PostalAddress', 'addressLocality' => 'Abidjan', 'addressCountry' => 'CI'],
            'areaServed' => [['@type' => 'City', 'name' => 'Abidjan'], ['@type' => 'Country', 'name' => 'Côte d’Ivoire']],
        ]);
    }

    /** @param list<string> $zones */
    public static function service(string $nom, string $type, string $description, string $url, array $zones): array
    {
        return [
            '@context' => 'https://schema.org',
            '@type' => 'Service',
            'name' => $nom,
            'serviceType' => $type,
            'description' => $description,
            'url' => $url,
            'inLanguage' => 'fr',
            'provider' => self::entreprise(),
            'areaServed' => array_map(fn ($z) => $z === 'Côte d’Ivoire' ? ['@type' => 'Country', 'name' => $z] : ['@type' => 'City', 'name' => $z], $zones),
            'availableChannel' => ['@type' => 'ServiceChannel', 'serviceUrl' => $url, 'availableLanguage' => 'fr'],
        ];
    }

    /** @param array<string, string> $questions question => réponse (texte affiché aussi sur la page) */
    public static function faq(array $questions): array
    {
        return [
            '@context' => 'https://schema.org',
            '@type' => 'FAQPage',
            'mainEntity' => collect($questions)->map(fn ($r, $q) => [
                '@type' => 'Question',
                'name' => $q,
                'acceptedAnswer' => ['@type' => 'Answer', 'text' => $r],
            ])->values()->all(),
        ];
    }

    /** @param array<string, string> $etapes libellé => URL */
    public static function filAriane(array $etapes): array
    {
        $i = 0;

        return [
            '@context' => 'https://schema.org',
            '@type' => 'BreadcrumbList',
            'itemListElement' => collect($etapes)->map(fn ($url, $nom) => ['@type' => 'ListItem', 'position' => ++$i, 'name' => $nom, 'item' => $url])->values()->all(),
        ];
    }
}
