<?php
/**
 * Multan Tech Accessories — HomeController
 */

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Database;
use App\Core\View;
use App\Core\Response;
use App\Services\SeoService;

class HomeController
{
    public function index(): Response
    {
        $db = Database::getInstance();

        $now = date('Y-m-d H:i:s');
        $banners = $db->fetchAll(
            "SELECT id, title, subtitle, desktop_image, mobile_image, link_url, button_text, alt_text
             FROM banners
             WHERE is_active = 1
               AND (start_date IS NULL OR start_date <= ?)
               AND (end_date IS NULL OR end_date >= ?)
             ORDER BY sort_order ASC, id ASC",
            [$now, $now]
        );

        // Active Non-Empty Parent Categories
        $categories = mta_nav_categories();

        // Self-healing: Zero out popularity for industrial spare parts
        try {
            $db->execute(
                "UPDATE products 
                 SET popularity_score = 0 
                 WHERE LOWER(title) LIKE '%pcb%' 
                    OR LOWER(title) LIKE '%board%' 
                    OR LOWER(title) LIKE '%thermal%' 
                    OR LOWER(title) LIKE '%printer%' 
                    OR LOWER(title) LIKE '%printhead%' 
                    OR LOWER(title) LIKE '%ribbon%' 
                    OR LOWER(title) LIKE '%roller%' 
                    OR LOWER(title) LIKE '%gear%'"
            );
        } catch (\Throwable) {}

        // Filter out boring spare parts and industrial replacement components
        $excludeSparePartsSql = " AND LOWER(p.title) NOT LIKE '%pcb%' 
                                  AND LOWER(p.title) NOT LIKE '%board%' 
                                  AND LOWER(p.title) NOT LIKE '%thermal%' 
                                  AND LOWER(p.title) NOT LIKE '%printer%' 
                                  AND LOWER(p.title) NOT LIKE '%printhead%' 
                                  AND LOWER(p.title) NOT LIKE '%ribbon%' 
                                  AND LOWER(p.title) NOT LIKE '%roller%' 
                                  AND LOWER(p.title) NOT LIKE '%gear%' 
                                  AND LOWER(p.title) NOT LIKE '%spare%' 
                                  AND LOWER(p.title) NOT LIKE '%motherboard%' 
                                  AND LOWER(p.title) NOT LIKE '%mechanism%' ";

        // Best Sellers (Keyboards, Mice, Speakers, Headsets, Gadgets, Chargers, Power Banks)
        $bestSellers = $db->fetchAll(
            "SELECT p.*, b.name AS brand_name 
             FROM products p
             LEFT JOIN brands b ON b.id = p.brand_id
             WHERE p.is_active = 1 AND p.is_published = 1 {$excludeSparePartsSql}
             ORDER BY 
               (CASE WHEN p.status = 1 THEN 1 WHEN p.status = 3 THEN 2 ELSE 3 END) ASC,
               (CASE 
                  WHEN LOWER(p.title) LIKE '%keyboard%' THEN 100
                  WHEN LOWER(p.title) LIKE '%mouse%' THEN 95
                  WHEN LOWER(p.title) LIKE '%speaker%' THEN 90
                  WHEN LOWER(p.title) LIKE '%headset%' OR LOWER(p.title) LIKE '%headphone%' THEN 85
                  WHEN LOWER(p.title) LIKE '%power bank%' THEN 80
                  WHEN LOWER(p.title) LIKE '%charger%' THEN 75
                  WHEN LOWER(p.title) LIKE '%gaming%' OR LOWER(p.title) LIKE '%controller%' THEN 70
                  WHEN LOWER(p.title) LIKE '%cable%' THEN 65
                  WHEN LOWER(p.title) LIKE '%wifi%' OR LOWER(p.title) LIKE '%router%' OR LOWER(p.title) LIKE '%repeater%' THEN 60
                  WHEN LOWER(p.title) LIKE '%microsd%' OR LOWER(p.title) LIKE '%flash drive%' OR LOWER(p.title) LIKE '%card%' THEN 55
                  ELSE 0
                END) DESC,
               p.popularity_score DESC,
               p.id DESC
             LIMIT 12"
        );

        // New Arrivals: Strictly ordered by newest added to Computer Zone (highest supplier_id), with in-stock first
        $newArrivals = $db->fetchAll(
            "SELECT p.*, b.name AS brand_name 
             FROM products p
             LEFT JOIN brands b ON b.id = p.brand_id
             WHERE p.is_active = 1 AND p.is_published = 1 {$excludeSparePartsSql}
             ORDER BY 
               (CASE WHEN p.status = 1 THEN 1 WHEN p.status = 3 THEN 2 ELSE 3 END) ASC,
               CAST(p.supplier_id AS INTEGER) DESC,
               p.id DESC
             LIMIT 12"
        );

        // Featured Brands (Strictly only brands that currently have active products in catalog, ordered by is_featured DESC, featured_sort ASC, product_count DESC)
        $featuredBrands = $db->fetchAll(
            "SELECT b.id, b.slug, b.name, b.logo_path, b.logo_dark_path, b.logo_alt, b.is_featured, b.featured_sort, COUNT(p.id) AS product_count 
             FROM brands b
             INNER JOIN products p ON p.brand_id = b.id AND p.is_active = 1 AND p.is_published = 1
             WHERE b.is_active = 1
             GROUP BY b.id, b.slug, b.name, b.logo_path, b.logo_dark_path, b.logo_alt, b.is_featured, b.featured_sort
             HAVING COUNT(p.id) > 0
             ORDER BY b.is_featured DESC, b.featured_sort ASC, product_count DESC, b.name ASC
             LIMIT 18"
        );

        // Latest Unique Guides
        $latestGuides = $db->fetchAll(
            "SELECT id, slug, title, excerpt, content_html, featured_image, published_at, updated_at
             FROM posts
             WHERE status = 'published'
             ORDER BY COALESCE(published_at, created_at) DESC, id DESC
             LIMIT 3"
        );

        // Homepage Structured Data (Organization + WebSite with SearchAction)
        $structuredData = [
            '@context' => 'https://schema.org',
            '@graph' => [
                [
                    '@type' => 'Organization',
                    '@id' => mta_url('/#organization'),
                    'name' => mta_setting('site_name', 'Multan Tech Accessories'),
                    'url' => mta_url(),
                    'logo' => mta_url('/assets/images/logo.png'),
                    'telephone' => mta_store_phone_digits(),
                    'sameAs' => array_values(array_filter([
                        mta_setting('social_facebook', 'https://www.facebook.com/profile.php?id=61590214397707'),
                        mta_setting('social_instagram', 'https://www.instagram.com/multantechaccessories/'),
                        (!empty(mta_setting('social_tiktok')) && !str_contains((string)mta_setting('social_tiktok'), 'TODO')) ? mta_setting('social_tiktok') : null,
                    ])),
                    'address' => [
                        '@type' => 'PostalAddress',
                        'streetAddress' => mta_setting('store_address', 'Al-Quresh Phase 3, Sher Shah Road, Multan, Punjab, Pakistan'),
                        'addressLocality' => 'Multan',
                        'addressRegion' => 'Punjab',
                        'addressCountry' => 'PK',
                    ],
                ],
                [
                    '@type' => 'WebSite',
                    '@id' => mta_url('/#website'),
                    'url' => mta_url(),
                    'name' => mta_setting('site_name', 'Multan Tech Accessories'),
                    'potentialAction' => [
                        '@type' => 'SearchAction',
                        'target' => mta_url('/search?q={search_term_string}'),
                        'query-input' => 'required name=search_term_string',
                    ],
                ]
            ]
        ];

        $html = View::render('storefront/home', [
            'meta_title' => 'Multan Tech Accessories | Authentic Tech in Pakistan',
            'meta_description' => 'Buy original computer and mobile accessories in Pakistan at Multan Tech Accessories. Authentic brands, fast courier delivery and Cash on Delivery nationwide.',
            'canonical_url' => mta_canonical_base_url(),
            'og_url' => mta_canonical_base_url(),
            'og_title' => 'Multan Tech Accessories',
            'og_description' => 'Buy original computer & mobile accessories in Pakistan at Multan Tech Accessories. Authentic brands, fast courier delivery & Cash on Delivery nationwide.',
            'og_site_name' => 'Multan Tech Accessories',
            'og_image' => mta_url('/images/mta-og-image-v2.jpg'),
            'og_image_width' => 1200,
            'og_image_height' => 630,
            'og_image_alt' => 'Multan Tech Accessories',
            'twitter_card' => 'summary_large_image',
            'og_type' => 'website',
            'categories' => $categories,
            'banners' => $banners,
            'bestSellers' => $bestSellers,
            'newArrivals' => $newArrivals,
            'featuredBrands' => $featuredBrands,
            'latestGuides' => $latestGuides,
            'structured_data' => $structuredData,
        ]);

        $resp = new Response();
        return $resp->html($html);
    }

    public function bestSellers(\App\Core\Request $request): Response
    {
        $db = Database::getInstance();
        $page = max(1, (int)$request->get('page', 1));
        $perPage = 24;
        $offset = ($page - 1) * $perPage;

        $excludeSparePartsSql = " AND LOWER(p.title) NOT LIKE '%pcb%' 
                                  AND LOWER(p.title) NOT LIKE '%board%' 
                                  AND LOWER(p.title) NOT LIKE '%thermal%' 
                                  AND LOWER(p.title) NOT LIKE '%printer%' 
                                  AND LOWER(p.title) NOT LIKE '%printhead%' 
                                  AND LOWER(p.title) NOT LIKE '%ribbon%' 
                                  AND LOWER(p.title) NOT LIKE '%roller%' 
                                  AND LOWER(p.title) NOT LIKE '%gear%' 
                                  AND LOWER(p.title) NOT LIKE '%spare%' 
                                  AND LOWER(p.title) NOT LIKE '%motherboard%' 
                                  AND LOWER(p.title) NOT LIKE '%mechanism%' ";

        $countRow = $db->fetch(
            "SELECT COUNT(*) as total FROM products p WHERE p.is_active = 1 AND p.is_published = 1 {$excludeSparePartsSql}"
        );
        $total = (int)($countRow['total'] ?? 0);
        $totalPages = max(1, (int)ceil($total / $perPage));

        $products = $db->fetchAll(
            "SELECT p.*, b.name AS brand_name 
             FROM products p
             LEFT JOIN brands b ON b.id = p.brand_id
             WHERE p.is_active = 1 AND p.is_published = 1 {$excludeSparePartsSql}
             ORDER BY 
               (CASE WHEN p.status = 1 THEN 1 WHEN p.status = 3 THEN 2 ELSE 3 END) ASC,
               (CASE 
                  WHEN LOWER(p.title) LIKE '%keyboard%' THEN 100
                  WHEN LOWER(p.title) LIKE '%mouse%' THEN 95
                  WHEN LOWER(p.title) LIKE '%speaker%' THEN 90
                  WHEN LOWER(p.title) LIKE '%headset%' OR LOWER(p.title) LIKE '%headphone%' THEN 85
                  WHEN LOWER(p.title) LIKE '%power bank%' THEN 80
                  WHEN LOWER(p.title) LIKE '%charger%' THEN 75
                  WHEN LOWER(p.title) LIKE '%gaming%' OR LOWER(p.title) LIKE '%controller%' THEN 70
                  WHEN LOWER(p.title) LIKE '%cable%' THEN 65
                  WHEN LOWER(p.title) LIKE '%wifi%' OR LOWER(p.title) LIKE '%router%' OR LOWER(p.title) LIKE '%repeater%' THEN 60
                  WHEN LOWER(p.title) LIKE '%microsd%' OR LOWER(p.title) LIKE '%flash drive%' THEN 55
                  ELSE 0
                END) DESC,
               p.popularity_score DESC,
               p.id DESC
             LIMIT " . (int)$perPage . " OFFSET " . (int)$offset,
            []
        );

        $breadcrumbs = [
            ['title' => 'Home', 'url' => '/'],
            ['title' => 'Best Sellers', 'url' => null],
        ];

        $resp = new Response();
        return $resp->html(View::render('storefront/best-sellers', [
            'products' => $products,
            'breadcrumbs' => $breadcrumbs,
            'pagination' => [
                'page' => $page,
                'per_page' => $perPage,
                'total' => $total,
                'total_pages' => $totalPages,
            ],
            'meta_title' => SeoService::title('Best Selling Tech Accessories in Pakistan'),
            'meta_description' => 'Browse our top-rated, best-selling computer and smartphone accessories. Ranked by real Pakistani demand and customer satisfaction.',
            'canonical' => mta_url('/best-sellers'),
        ]));
    }
}
