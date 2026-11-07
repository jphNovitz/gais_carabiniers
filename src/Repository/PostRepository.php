<?php

namespace App\Repository;

use App\Entity\Category;
use App\Entity\Post;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\ORM\NonUniqueResultException;
use Doctrine\ORM\QueryBuilder;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Post>
 */
class PostRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Post::class);
    }

        /**
         * @return Post Returns Post objects
         */
        public function findHomeEdito($categoryTitle): ?Post
        {

                return $this->createQueryBuilder('p')
                    ->leftJoin('p.category', 'c')
                    ->select('p')
                    ->andwhere('c.title = :categoryTitle')
                    ->setParameter('categoryTitle', $categoryTitle)
                    ->orderBy('p.id', 'DESC')
                    ->setMaxResults(1)
                    ->getQuery()
                    ->getOneOrNullResult();
        }

        public function findPublishedForSitemap(): array
        {
            return $this->createPublicQueryBuilder()
                ->orderBy('p.createdAt', 'DESC')
                ->getQuery()
                ->getResult();
        }

        public function findOnePublishedBySlug(string $slug): ?Post
        {
            return $this->createPublicQueryBuilder()
                ->andWhere('p.slug = :slug')
                ->setParameter('slug', $slug)
                ->getQuery()
                ->getOneOrNullResult();
        }

        /**
         * @return Post[]
         */
        public function findRelated(Category $category, ?Post $excludePost = null, int $limit = 5): array
        {
            $qb = $this->createQueryBuilder('p')
                ->andWhere('p.category = :category')
                ->andWhere('p.published = true')
                ->setParameter('category', $category)
                ->orderBy('p.createdAt', 'DESC')
                ->setMaxResults($limit);

            if ($excludePost !== null && $excludePost->getId() !== null) {
                $qb
                    ->andWhere('p != :excludePost')
                    ->setParameter('excludePost', $excludePost);
            }

            return $qb->getQuery()->getResult();
        }

        private function createPublicQueryBuilder(): QueryBuilder
        {
            return $this->createQueryBuilder('p')
                ->innerJoin('p.category', 'c')
                ->addSelect('c')
                ->leftJoin('c.parentCategory', 'pc')
                ->addSelect('pc')
                ->andWhere('p.published = true')
                ->andWhere('c.isPublished = true')
                ->andWhere('(pc.id IS NULL OR pc.isPublished = true)');
        }

    //    /**
    //     * @return Post[] Returns an array of Post objects
    //     */
    //    public function findByExampleField($value): array
    //    {
    //        return $this->createQueryBuilder('p')
    //            ->andWhere('p.exampleField = :val')
    //            ->setParameter('val', $value)
    //            ->orderBy('p.id', 'ASC')
    //            ->setMaxResults(10)
    //            ->getQuery()
    //            ->getResult()
    //        ;
    //    }

    //    public function findOneBySomeField($value): ?Post
    //    {
    //        return $this->createQueryBuilder('p')
    //            ->andWhere('p.exampleField = :val')
    //            ->setParameter('val', $value)
    //            ->getQuery()
    //            ->getOneOrNullResult()
    //        ;
    //    }
}
