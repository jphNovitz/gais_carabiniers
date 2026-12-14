<?php

namespace App\Tests\Controller;

use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

final class DatabaseAdminLoginTest extends WebTestCase
{
    public function testDatabaseAdminCanLogInAndOpenAdmin(): void
    {
        $client = self::createClient();
        $entityManager = self::getContainer()->get(EntityManagerInterface::class);
        $hasher = self::getContainer()->get(UserPasswordHasherInterface::class);

        $email = sprintf('db-admin-%s@example.test', bin2hex(random_bytes(8)));
        $password = 'db-admin-test';
        $user = (new User())->setEmail($email)->setRoles(['ROLE_ADMIN'])->setIsVerified(true);
        $user->setPassword($hasher->hashPassword($user, $password));
        $entityManager->persist($user);
        $entityManager->flush();
        $userId = $user->getId();

        try {
            $client->request('GET', '/admin/club');
            self::assertResponseRedirects('/login');

            $form = $client->followRedirect()->filter('form[action="/login"]')->form([
                '_username' => $email,
                '_password' => $password,
            ]);
            $client->submit($form);

            self::assertResponseRedirects('/admin/club');
            $client->followRedirect();
            self::assertResponseIsSuccessful();
            self::assertSelectorExists('table.datagrid');
        } finally {
            $entityManager = self::getContainer()->get(EntityManagerInterface::class);
            $user = $entityManager->find(User::class, $userId);
            if ($user !== null) {
                $entityManager->remove($user);
                $entityManager->flush();
            }
        }
    }

    public function testLoginWithoutCsrfTokenIsRejected(): void
    {
        $client = self::createClient();
        $client->request('POST', '/login', [
            '_username' => 'admin@example.test',
            '_password' => 'front-audit-test',
        ]);

        self::assertResponseRedirects('/login');
        $client->request('GET', '/admin/club');
        self::assertResponseRedirects('/login');
    }
}
