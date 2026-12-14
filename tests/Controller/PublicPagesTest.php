<?php

namespace App\Tests\Controller;

use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

final class PublicPagesTest extends WebTestCase
{
    /**
     * @dataProvider publicPages
     */
    public function testPageIsAvailableWithoutLogin(string $path, string $heading): void
    {
        $client = self::createClient();
        $client->request('GET', $path);

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('main h1', $heading);
    }

    public static function publicPages(): array
    {
        return [
            'agenda' => ['/competitions-tir-sportif/agenda', 'Agenda'],
            'results' => ['/resultats-tir-aux-plaquettes', 'Résultats des tirs aux plaquettes'],
        ];
    }
}
