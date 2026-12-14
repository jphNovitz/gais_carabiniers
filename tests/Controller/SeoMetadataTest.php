<?php

namespace App\Tests\Controller;

use App\Entity\Category;
use App\Entity\Club;
use App\Entity\FacebookEvent;
use App\Entity\Post;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

final class SeoMetadataTest extends WebTestCase
{
    public function testCanonicalUrlsIgnoreTrackingParameters(): void
    {
        $client = self::createClient();
        $page = $client->request('GET', '/politique-de-confidentialite?utm_source=newsletter');

        self::assertResponseIsSuccessful();
        $expectedUrl = 'http://localhost/politique-de-confidentialite';
        self::assertSame($expectedUrl, $page->filter('link[rel="canonical"]')->attr('href'));
        self::assertSame($expectedUrl, $page->filter('meta[property="og:url"]')->attr('content'));
        self::assertStringContainsString('données personnelles', $page->filter('meta[name="description"]')->attr('content'));
    }

    public function testResultsUseACompleteDescriptionAcrossMetadata(): void
    {
        $page = self::createClient()->request('GET', '/resultats-tir-aux-plaquettes');

        self::assertResponseIsSuccessful();
        $description = trim($page->filter('meta[name="description"]')->attr('content'));
        self::assertSame(
            'Résultats des tirs aux plaquettes des Gais Carabiniers de Bernissart : classements par rencontre et par catégorie.',
            $description,
        );
        self::assertSame($description, trim($page->filter('meta[property="og:description"]')->attr('content')));
        self::assertSame($description, trim($page->filter('meta[name="twitter:description"]')->attr('content')));
    }

    public function testLoginRequestsNoIndex(): void
    {
        $page = self::createClient()->request('GET', '/login');

        self::assertResponseIsSuccessful();
        self::assertPageTitleContains('Connexion');
        self::assertSame('noindex', $page->filter('meta[name="robots"]')->attr('content'));
    }

    public function testContactPageUsesTheConfiguredClubDetails(): void
    {
        $client = self::createClient();
        $manager = self::getContainer()->get(EntityManagerInterface::class);
        $club = (new Club())->setName('Club de test')->setIsOwner(true)
            ->setEmail('contact@example.test')->setPhoneNumber('069 12 34 56');
        $manager->persist($club);
        $manager->flush();

        try {
            $page = $client->request('GET', '/contact?utm_source=agenda');
            self::assertResponseIsSuccessful();
            self::assertSelectorTextContains('main h1', 'Nous trouver et nous contacter');
            self::assertSelectorExists('[data-controller~="symfony--ux-leaflet-map--map"]');
            $data = json_decode($page->filter('script[type="application/ld+json"]')->text(), true, 512, JSON_THROW_ON_ERROR);
            self::assertSame('http://localhost/contact', $data['url']);
            self::assertSame('069123456', $data['telephone']);
            self::assertSame('contact@example.test', $data['email']);
        } finally {
            $this->removeFixture($club);
        }
    }

    public function testEventMetadataUsesVerifiedDetailsAndDecodedText(): void
    {
        $client = self::createClient();
        $manager = self::getContainer()->get(EntityManagerInterface::class);
        $event = (new FacebookEvent())
            ->setTitle('Événement SEO '.bin2hex(random_bytes(5)))
            ->setDate(new \DateTime('2027-04-04T12:00:00+02:00'))
            ->setFacebookLink(null)
            ->setDescription('<p>Tir de P&acirc;ques.</p><p>Entr&eacute;e sur inscription.</p>');
        $manager->persist($event);
        $manager->flush();

        try {
            $path = '/competitions-tir-sportif/agenda/'.$event->getSlug();
            $page = $client->request('GET', $path.'?utm_source=facebook');
            self::assertResponseIsSuccessful();
            $description = 'Tir de Pâques. Entrée sur inscription.';
            self::assertSame($description, trim($page->filter('meta[name="description"]')->attr('content')));

            $eventData = json_decode($page->filter('script[type="application/ld+json"]')->text(), true, 512, JSON_THROW_ON_ERROR);
            self::assertSame($description, $eventData['description']);
            self::assertSame('http://localhost'.$path, $eventData['url']);
            self::assertArrayHasKey('startDate', $eventData);
            self::assertArrayNotHasKey('endDate', $eventData);
            self::assertArrayNotHasKey('offers', $eventData);
        } finally {
            $this->removeFixture($event);
        }
    }

    public function testEditorialPagesUseConfiguredSeoFields(): void
    {
        $client = self::createClient();
        $manager = self::getContainer()->get(EntityManagerInterface::class);
        $suffix = bin2hex(random_bytes(5));
        $category = (new Category())->setTitle('Rubrique '.$suffix)->setSeoSummary('Guide d&#39;acc&egrave;s.');
        $category->setSeoTitle('Guide &amp; informations');
        $post = (new Post())->setTitle('Article '.$suffix)->setCategory($category)->setPublished(true)
            ->setContent('<p>Corps de l’article.</p>')->setSeoTitle('Un titre éditorial')->setSeoSummary('Un r&eacute;sum&eacute; éditorial.');
        $manager->persist($category);
        $manager->persist($post);
        $manager->flush();

        try {
            $categoryPath = '/'.$category->getSlug();
            $page = $client->request('GET', $categoryPath);
            self::assertResponseIsSuccessful();
            self::assertPageTitleContains('Guide & informations');
            $json = json_decode($page->filter('script[type="application/ld+json"]')->text(), true, 512, JSON_THROW_ON_ERROR);
            self::assertSame("Guide d'accès.", $json['description']);
            self::assertSame('http://localhost'.$categoryPath, $json['url']);

            $page = $client->request('GET', $categoryPath.'/'.$post->getSlug());
            self::assertResponseIsSuccessful();
            self::assertPageTitleContains('Un titre éditorial');
            self::assertSame('Un résumé éditorial.', trim($page->filter('meta[name="description"]')->attr('content')));
            self::assertSame('article', $page->filter('meta[property="og:type"]')->attr('content'));
        } finally {
            $this->removeFixture($post);
            $this->removeFixture($category);
        }
    }

    public function testSitemapUsesCanonicalStandingsRoutes(): void
    {
        $client = self::createClient();
        $client->request('GET', '/sitemap.xml');
        self::assertResponseIsSuccessful();
        self::assertStringContainsString('http://localhost/sitemap.meeting.xml', $client->getResponse()->getContent());

        $client->request('GET', '/sitemap.default.xml');
        self::assertResponseIsSuccessful();
        $defaultXml = $client->getResponse()->getContent();
        self::assertStringContainsString('<loc>http://localhost/faq</loc>', $defaultXml);
        self::assertStringNotContainsString('<loc>http://localhost/login</loc>', $defaultXml);

        $client->request('GET', '/sitemap.meeting.xml');
        self::assertResponseIsSuccessful();
        $xml = $client->getResponse()->getContent();
        self::assertStringContainsString('<loc>http://localhost/classement/standard</loc>', $xml);
        self::assertStringContainsString('<loc>http://localhost/classement/appuye</loc>', $xml);
        self::assertStringNotContainsString('<loc>http://localhost/classement</loc>', $xml);

        $client->request('GET', '/classement');
        self::assertResponseRedirects('/classement/standard', 301);
    }

    public function testTheCalendarLinkedInTheAgendaIsInTheSitemap(): void
    {
        $client = self::createClient();
        $agenda = $client->request('GET', '/competitions-tir-sportif/agenda');
        self::assertResponseIsSuccessful();
        $calendar = $agenda->filter('main a[href^="/calendrier-gc-bernissart_"][href$=".pdf"]')->attr('href');
        self::assertFileExists(self::getContainer()->getParameter('kernel.project_dir').'/public'.$calendar);

        $client->request('GET', '/sitemap.default.xml');
        self::assertResponseIsSuccessful();
        self::assertStringContainsString('<loc>http://localhost'.$calendar.'</loc>', $client->getResponse()->getContent());
    }

    private function removeFixture(Category|Club|FacebookEvent|Post $entity): void
    {
        $manager = self::getContainer()->get(EntityManagerInterface::class);
        $stored = $manager->find($entity::class, $entity->getId());
        if ($stored !== null) {
            $manager->remove($stored);
            $manager->flush();
        }
    }
}
