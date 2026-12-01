<?php
/**
 * Turn the Home page "10 godina" promo banner block into a promo popup block.
 * Keeps the same attachment and link. Idempotent: if the Home page already
 * has a promo popup and no promo banner, nothing is changed.
 *
 * Usage (inside the WordPress container, as www-data):
 *   php swap-promo-to-popup.php
 */

require '/var/www/html/wp-load.php';

const RIVER_PROMO_BANNER_BLOCK = 'acf/river-promo-banner';
const RIVER_PROMO_POPUP_BLOCK = 'acf/river-promo-popup';

function river_promo_popup_fail($message)
{
    fwrite(STDERR, "Error: {$message}\n");
    exit(1);
}

$page = get_page_by_path('home', OBJECT, 'page');
if (!$page) {
    river_promo_popup_fail('Home page not found.');
}

$blocks = parse_blocks($page->post_content);
$banner_index = null;
$has_popup = false;
foreach ($blocks as $index => $block) {
    $name = (string) ($block['blockName'] ?? '');
    if ($name === RIVER_PROMO_POPUP_BLOCK) {
        $has_popup = true;
    }
    if ($banner_index === null && $name === RIVER_PROMO_BANNER_BLOCK) {
        $banner_index = $index;
    }
}

if ($banner_index === null) {
    if ($has_popup) {
        echo "Home page already has a promo popup block and no promo banner; nothing to do.\n";
        exit(0);
    }
    river_promo_popup_fail('Promo banner block not found on the Home page.');
}

if ($has_popup) {
    river_promo_popup_fail('Home page has both a promo popup and a promo banner block; resolve manually.');
}

$banner_data = $blocks[$banner_index]['attrs']['data'] ?? [];
$attachment_id = (int) ($banner_data['image'] ?? 0);
$href = (string) ($banner_data['href'] ?? '');

if ($attachment_id <= 0) {
    river_promo_popup_fail('Promo banner block has no image attachment.');
}

$blocks[$banner_index] = [
    'blockName' => RIVER_PROMO_POPUP_BLOCK,
    'attrs' => [
        'name' => RIVER_PROMO_POPUP_BLOCK,
        'data' => [
            'image' => $attachment_id,
            '_image' => 'field_river_promo_popup_image',
            'href' => $href,
            '_href' => 'field_river_promo_popup_href',
        ],
        'mode' => 'preview',
    ],
    'innerBlocks' => [],
    'innerHTML' => '',
    'innerContent' => [],
];

$result = wp_update_post([
    'ID' => (int) $page->ID,
    'post_content' => wp_slash(serialize_blocks($blocks)),
], true);

if (is_wp_error($result)) {
    river_promo_popup_fail($result->get_error_message());
}

echo "Replaced promo banner with promo popup (attachment {$attachment_id}) on page {$page->ID}.\n";
