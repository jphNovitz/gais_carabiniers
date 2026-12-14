<?php

namespace App\Tests\Controller;

use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

final class RoundControllerTest extends WebTestCase
{
    public function testRoundPreparationRequiresLogin(): void
    {
        $client = static::createClient();
        $client->request('GET', '/admin/meetings/1/round');

        self::assertResponseRedirects('/login');
    }
}
