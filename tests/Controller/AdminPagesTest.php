<?php

namespace App\Tests\Controller;

use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

final class AdminPagesTest extends WebTestCase
{
    /**
     * @dataProvider adminLists
     */
    public function testAdminListCanBeOpenedAfterLogin(string $path): void
    {
        $client = self::createClient();
        $client->request('GET', $path);
        self::assertResponseRedirects('/login');

        $login = $client->followRedirect();
        $form = $login->filter('form[action="/login"]')->form([
            '_username' => 'admin@example.test',
            '_password' => 'front-audit-test',
        ]);
        $client->submit($form);

        self::assertResponseRedirects($path);
        $client->followRedirect();
        self::assertResponseIsSuccessful();
        self::assertSelectorExists('table.datagrid');
    }

    public static function adminLists(): array
    {
        return [
            'clubs' => ['/admin/club'],
            'Facebook events' => ['/admin/facebook-event'],
        ];
    }
}
