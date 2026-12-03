<?php
// Website markup built from backend data.
declare(strict_types=1);

/** Accordion rows used on the home page and the blog listing */
function post_rows_html(array $posts): string
{
    $out = '';
    foreach ($posts as $i => $p) {
        $href = url('blog/' . $p['slug']);
        $out .= '<article class="blog-row reveal' . ($i === 0 ? ' open' : '') . '">'
            . '<div class="blog-text"><div class="blog-meta">'
            . ($p['category'] ? '<span class="cat">' . e($p['category']) . '</span>' : '')
            . '<time datetime="' . e(substr((string) $p['published_at'], 0, 10)) . '">' . e(date('M d, Y', strtotime((string) $p['published_at']))) . '</time>'
            . '<span>By <b>Swasti Home Decor</b></span></div>'
            . '<h3><a href="' . e($href) . '">' . e($p['title']) . '</a></h3>'
            . '<div class="blog-more"><div><p>' . e($p['excerpt']) . '</p><a href="' . e($href) . '" class="cta cta-sm"><span class="cta-t">Read More</span>' . cta_arrow() . '</a></div></div></div>'
            . '<a class="blog-img" href="' . e($href) . '" tabindex="-1" aria-hidden="true"><img src="' . e(media_url($p['image'])) . '" alt="' . e($p['image_alt']) . '" loading="lazy"></a>'
            . '</article>';
    }
    return $out;
}
function cta_arrow(): string
{
    static $svg = null;
    if ($svg === null) {
        ob_start();
        include __DIR__ . '/cta-arrow.php';
        $svg = (string) ob_get_clean();
    }
    return $svg;
}

/** Category, date and reading time line of a blog card */
function post_meta_html(array $p): string
{
    $minutes = max(1, (int) ceil(str_word_count(strip_tags((string) $p['content'])) / 200));
    $date = strtotime((string) $p['published_at']);
    return '<div class="blog-meta">'
        . ($p['category'] ? '<span class="cat">' . e($p['category']) . '</span>' : '')
        . '<time datetime="' . e(date('Y-m-d', $date)) . '">' . e(date('M d, Y', $date)) . '</time>'
        . '<span>' . $minutes . ' min read</span></div>';
}
/** First few sub-headings of an article, used as a "what is inside" list */
function post_headings(string $html, int $max): array
{
    preg_match_all('#<h2[^>]*>(.*?)</h2>#is', $html, $m);
    return array_slice(array_map(fn($h) => html_entity_decode(trim(strip_tags($h)), ENT_QUOTES, 'UTF-8'), $m[1]), 0, $max);
}
