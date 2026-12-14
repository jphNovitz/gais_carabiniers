<?php

namespace App\EventSubscriber;

use App\Repository\CategoryRepository;
use App\Repository\FacebookEventRepository;
use App\Repository\MeetingRepository;
use App\Repository\PostRepository;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Presta\SitemapBundle\Event\SitemapPopulateEvent;
use Presta\SitemapBundle\Service\UrlContainerInterface;
use Presta\SitemapBundle\Sitemap\Url\UrlConcrete;

class SitemapSubscriber implements EventSubscriberInterface
{

    public function __construct(
        private readonly PostRepository $postRepository,
        private readonly CategoryRepository $categoryRepository,
        private readonly MeetingRepository $meetingRepository,
        private readonly FacebookEventRepository $facebookEventRepository,
        #[Autowire('%app.calendar_year%')]
        private readonly int $calendarYear,
    ) {}

    /**
     * @inheritdoc
     */
    public static function getSubscribedEvents(): array
    {
        return [
            SitemapPopulateEvent::class => 'populate',
        ];
    }

    /**
     * @param SitemapPopulateEvent $event
     */
    public function populate(SitemapPopulateEvent $event): void
    {
        $this->registerPostsUrls($event->getUrlContainer(), $event->getUrlGenerator());
        $this->registerCategoriesUrls($event->getUrlContainer(), $event->getUrlGenerator());
        $this->registerMeetingsUrls($event->getUrlContainer(), $event->getUrlGenerator());
        $this->registerStandingUrls($event->getUrlContainer(), $event->getUrlGenerator());
        $this->registerFacebookEventsUrls($event->getUrlContainer(), $event->getUrlGenerator());

        $homeUrl = $event->getUrlGenerator()->generate('app_home', [], UrlGeneratorInterface::ABSOLUTE_URL);
        $event->getUrlContainer()->addUrl(
            new UrlConcrete(rtrim($homeUrl, '/').'/calendrier-gc-bernissart_'.$this->calendarYear.'.pdf'),
            'default'
        );
    }

    /**
     * @param UrlContainerInterface $urls
     * @param UrlGeneratorInterface $router
     */
    public function registerPostsUrls(UrlContainerInterface $urls, UrlGeneratorInterface $router): void
    {
        $posts = $this->postRepository->findPublishedForSitemap();

        foreach ($posts as $post) {
            $category = $post->getCategory();

            if ($category === null) {
                continue;
            }

            $urlCategory = $category->getParentCategory() ?? $category;

            $urls->addUrl(
                new UrlConcrete(
                    $router->generate(
                        'app_post_show',
                        ['categorySlug' => $urlCategory->getSlug(),
                            'slug' => $post->getSlug()],
                        UrlGeneratorInterface::ABSOLUTE_URL
                    ),
                    $post->getUpdatedAt() ?? $post->getCreatedAt()
                ),
                'post'
            );
        }
    }
    public function registerCategoriesUrls(UrlContainerInterface $urls, UrlGeneratorInterface $router): void
    {
        $categories = $this->categoryRepository->findPublishedForSitemap();

        foreach ($categories as $category) {

            $urls->addUrl(
                new UrlConcrete(
                    $router->generate(
                        'app_category_show',
                        ['slug' => $category->getSlug()],
                        UrlGeneratorInterface::ABSOLUTE_URL
                    ),
                    $category->getUpdatedAt() ?? $category->getCreatedAt()
                ),
                'category'

            );
        }
    }

    public function registerMeetingsUrls(UrlContainerInterface $urls, UrlGeneratorInterface $router): void
    {
        foreach ($this->meetingRepository->findForSitemap() as $meeting) {
            foreach (['standard', 'appuye'] as $category) {
                $urls->addUrl(
                    new UrlConcrete(
                        $router->generate(
                            'app_meeting_show_category',
                            [
                                'slug' => $meeting->getSlug(),
                                'category' => $category,
                            ],
                            UrlGeneratorInterface::ABSOLUTE_URL
                        ),
                        $meeting->getUpdatedAt() ?? $meeting->getCreatedAt()
                    ),
                    'meeting'
                );
            }
        }
    }

    public function registerStandingUrls(UrlContainerInterface $urls, UrlGeneratorInterface $router): void
    {
        foreach (['standard', 'appuye'] as $category) {
            $urls->addUrl(
                new UrlConcrete(
                    $router->generate(
                        'meeting_standing_category',
                        ['category' => $category],
                        UrlGeneratorInterface::ABSOLUTE_URL
                    )
                ),
                'meeting'
            );
        }
    }

    public function registerFacebookEventsUrls(UrlContainerInterface $urls, UrlGeneratorInterface $router): void
    {
        foreach ($this->facebookEventRepository->findForSitemap() as $facebookEvent) {
            $urls->addUrl(
                new UrlConcrete(
                    $router->generate(
                        'app_agenda_show',
                        ['slug' => $facebookEvent->getSlug()],
                        UrlGeneratorInterface::ABSOLUTE_URL
                    ),
                    $facebookEvent->getUpdatedAt() ?? $facebookEvent->getCreatedAt()
                ),
                'facebook_event'
            );
        }
    }
}
