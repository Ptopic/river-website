<?php
/**
 * Add the "10 godina" promo banner block to the Home page, right after the
 * home hero carousel. Idempotent: re-running reuses the imported attachment
 * and never inserts a second promo banner block.
 *
 * Usage (inside the WordPress container, as www-data):
 *   RIVER_PROMO_IMAGE=/tmp/promo-10-godina.jpg php add-promo-banner.php
 */

require '/var/www/html/wp-load.php';

const RIVER_PROMO_BLOCK = 'acf/river-promo-banner';
const RIVER_PROMO_AFTER_BLOCK = 'acf/river-home-hero';
const RIVER_PROMO_ALT = '10 godina, 10 jela, 1 River – 10 jela po 10 €: musaka od kiselog kupusa, pastirska pita, fažol gratinirani, svinjski medaljoni, brudet od liganja, sarme, pečenica s kiselim kupusom, polpete, gratinirani njoki s tartufima, juneće tripice. Uz sva jela dnevna juha i desert. Od ponedjeljka do petka od 11 do 18 h.';

function river_promo_fail($message)
{
    fwrite(STDERR, "Error: {$message}\n");
    exit(1);
}

function river_promo_attachment_id($source)
{
    $filename = basename($source);

    $existing = get_posts([
        'post_type' => 'attachment',
        'post_status' => 'inherit',
        'posts_per_page' => 1,
        'fields' => 'ids',
        'meta_key' => '_river_source_filename',
        'meta_value' => $filename,
    ]);

    if ($existing) {
        $id = (int) $existing[0];
        update_post_meta($id, '_wp_attachment_image_alt', RIVER_PROMO_ALT);
        echo "Reusing attachment {$id} for {$filename}.\n";
        return $id;
    }

    require_once ABSPATH . 'wp-admin/includes/file.php';
    require_once ABSPATH . 'wp-admin/includes/media.php';
    require_once ABSPATH . 'wp-admin/includes/image.php';

    $tmp = wp_tempnam($filename);
    if (!$tmp || !copy($source, $tmp)) {
        river_promo_fail("Could not stage {$source}.");
    }

    $id = media_handle_sideload([
        'name' => $filename,
        'tmp_name' => $tmp,
    ], 0);

    if (is_wp_error($id)) {
        @unlink($tmp);
        river_promo_fail("Could not import {$filename}: " . $id->get_error_message());
    }

    $id = (int) $id;
    update_post_meta($id, '_river_source_filename', $filename);
    update_post_meta($id, '_wp_attachment_image_alt', RIVER_PROMO_ALT);
    echo "Imported {$filename} as attachment {$id}.\n";

    return $id;
}

$source = (string) getenv('RIVER_PROMO_IMAGE');
if ($source === '' || !is_readable($source)) {
    river_promo_fail('Set RIVER_PROMO_IMAGE to a readable promo image path.');
}

$page = get_page_by_path('home', OBJECT, 'page');
if (!$page) {
    river_promo_fail('Home page not found.');
}

$attachment_id = river_promo_attachment_id($source);

$blocks = parse_blocks($page->post_content);
$hero_index = null;
foreach ($blocks as $index => $block) {
    $name = (string) ($block['blockName'] ?? '');
    if ($name === RIVER_PROMO_BLOCK) {
        echo "Home page already has a promo banner block; nothing to do.\n";
        exit(0);
    }
    if ($hero_index === null && $name === RIVER_PROMO_AFTER_BLOCK) {
        $hero_index = $index;
    }
}

if ($hero_index === null) {
    river_promo_fail('Home hero block not found on the Home page.');
}

$promo_block = [
    'blockName' => RIVER_PROMO_BLOCK,
    'attrs' => [
        'name' => RIVER_PROMO_BLOCK,
        'data' => [
            'image' => $attachment_id,
            '_image' => 'field_river_promo_banner_image',
            'href' => '',
            '_href' => 'field_river_promo_banner_href',
        ],
        'mode' => 'preview',
    ],
    'innerBlocks' => [],
    'innerHTML' => '',
    'innerContent' => [],
];

$separator = [
    'blockName' => null,
    'attrs' => [],
    'innerBlocks' => [],
    'innerHTML' => "\n\n",
    'innerContent' => ["\n\n"],
];

array_splice($blocks, $hero_index + 1, 0, [$separator, $promo_block]);

$result = wp_update_post([
    'ID' => (int) $page->ID,
    'post_content' => wp_slash(serialize_blocks($blocks)),
], true);

if (is_wp_error($result)) {
    river_promo_fail($result->get_error_message());
}

echo "Inserted promo banner block after the home hero on page {$page->ID}.\n";
