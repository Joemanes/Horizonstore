<?php
// =============================================
// HorizonStore — SEO Helper
// Inklide sa nan tout paj pou meta tags konplè
// =============================================

function seoTags(array $opts = []): void {
    $siteName  = SITE_NAME ?? 'HorizonStore';
    $siteUrl   = SITE_URL  ?? '';
    $title     = htmlspecialchars($opts['title']    ?? $siteName);
    $desc      = htmlspecialchars($opts['desc']     ?? 'Platfòm e-commerce #1 Ayiti — Achte ak vann fasil, an sekirite.');
    $img       = htmlspecialchars($opts['image']    ?? $siteUrl . '/assets/img/og-default.jpg');
    $url       = htmlspecialchars($opts['url']      ?? ($siteUrl . $_SERVER['REQUEST_URI']));
    $type      = $opts['type']    ?? 'website';
    $price     = $opts['price']   ?? null;
    $currency  = $opts['currency']?? 'HTG';
    $inStock   = $opts['inStock'] ?? true;
    $rating    = $opts['rating']  ?? null;
    $ratingCnt = $opts['ratingCount'] ?? null;
    $canonical = $opts['canonical'] ?? $url;

    echo "<title>{$title}</title>\n";
    echo "<meta name=\"description\" content=\"{$desc}\">\n";
    echo "<link rel=\"canonical\" href=\"{$canonical}\">\n";
    echo "<meta name=\"robots\" content=\"index, follow\">\n";
    echo "<meta name=\"author\" content=\"HorizonStore\">\n";

    // Open Graph
    echo "<meta property=\"og:type\" content=\"{$type}\">\n";
    echo "<meta property=\"og:title\" content=\"{$title}\">\n";
    echo "<meta property=\"og:description\" content=\"{$desc}\">\n";
    echo "<meta property=\"og:image\" content=\"{$img}\">\n";
    echo "<meta property=\"og:url\" content=\"{$url}\">\n";
    echo "<meta property=\"og:site_name\" content=\"{$siteName}\">\n";
    echo "<meta property=\"og:locale\" content=\"ht_HT\">\n";

    // Twitter Card
    echo "<meta name=\"twitter:card\" content=\"summary_large_image\">\n";
    echo "<meta name=\"twitter:title\" content=\"{$title}\">\n";
    echo "<meta name=\"twitter:description\" content=\"{$desc}\">\n";
    echo "<meta name=\"twitter:image\" content=\"{$img}\">\n";

    // Schema.org JSON-LD
    if ($type === 'product' && $price !== null) {
        $schema = [
            '@context'    => 'https://schema.org',
            '@type'       => 'Product',
            'name'        => strip_tags($opts['title'] ?? ''),
            'description' => strip_tags($opts['desc'] ?? ''),
            'image'       => $img,
            'url'         => $url,
            'offers'      => [
                '@type'         => 'Offer',
                'price'         => $price,
                'priceCurrency' => $currency,
                'availability'  => $inStock ? 'https://schema.org/InStock' : 'https://schema.org/OutOfStock',
                'url'           => $url,
            ],
        ];
        if ($rating && $ratingCnt) {
            $schema['aggregateRating'] = [
                '@type'       => 'AggregateRating',
                'ratingValue' => round($rating, 1),
                'reviewCount' => $ratingCnt,
                'bestRating'  => 5,
                'worstRating' => 1,
            ];
        }
        if (!empty($opts['brand'])) {
            $schema['brand'] = ['@type' => 'Brand', 'name' => $opts['brand']];
        }
        echo '<script type="application/ld+json">' . json_encode($schema, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . "</script>\n";
    } elseif ($type === 'website') {
        $schema = [
            '@context' => 'https://schema.org',
            '@type'    => 'WebSite',
            'name'     => $siteName,
            'url'      => $siteUrl,
            'potentialAction' => [
                '@type'       => 'SearchAction',
                'target'      => $siteUrl . '/frontend/pages/products.php?q={search_term_string}',
                'query-input' => 'required name=search_term_string',
            ],
        ];
        echo '<script type="application/ld+json">' . json_encode($schema, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . "</script>\n";
    }
}

// Jenere slug pwòp pou URL bèl
function makeSlug(string $text): string {
    $text = mb_strtolower($text, 'UTF-8');
    $map  = ['à'=>'a','â'=>'a','á'=>'a','ã'=>'a','ä'=>'a',
             'è'=>'e','é'=>'e','ê'=>'e','ë'=>'e',
             'î'=>'i','ï'=>'i','í'=>'i','ì'=>'i',
             'ô'=>'o','ö'=>'o','ó'=>'o','ò'=>'o','õ'=>'o',
             'ù'=>'u','û'=>'u','ü'=>'u','ú'=>'u',
             'ç'=>'c','ñ'=>'n','œ'=>'oe','æ'=>'ae'];
    $text = strtr($text, $map);
    $text = preg_replace('/[^a-z0-9\s-]/', '', $text);
    $text = preg_replace('/[\s-]+/', '-', trim($text));
    return substr($text, 0, 80);
}
