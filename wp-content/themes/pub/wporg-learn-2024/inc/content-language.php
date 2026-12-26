<?php
/**
 * Mark up content written in a different language from the page around it.
 */

namespace WordPressdotorg\Theme\Learn_2024\Content_Language;

add_filter( 'render_block_core/post-title', __NAMESPACE__ . '\add_lang_to_post_title', 10, 3 );
add_filter( 'render_block_core/post-excerpt', __NAMESPACE__ . '\add_lang_to_post_excerpt', 10, 3 );

/**
 * Add a lang attribute to a post title in another language.
 *
 * @param string   $block_content The block content.
 * @param array    $block         The full block, including name and attributes.
 * @param WP_Block $instance      The block instance.
 *
 * @return string
 */
function add_lang_to_post_title( $block_content, $block, $instance ) {
	return add_lang_attribute( $block_content, 'wp-block-post-title', $instance );
}

/**
 * Add a lang attribute to a post excerpt in another language.
 *
 * Only the excerpt text is marked, so that a "read more" link keeps the page language.
 *
 * @param string   $block_content The block content.
 * @param array    $block         The full block, including name and attributes.
 * @param WP_Block $instance      The block instance.
 *
 * @return string
 */
function add_lang_to_post_excerpt( $block_content, $block, $instance ) {
	return add_lang_attribute( $block_content, 'wp-block-post-excerpt__excerpt', $instance );
}

/**
 * Add a lang attribute to the first element with a given class, if the post's language differs from the page's.
 *
 * See https://www.w3.org/WAI/WCAG21/Understanding/language-of-parts.html.
 *
 * @param string   $block_content The block content.
 * @param string   $class_name    The class of the element to mark.
 * @param WP_Block $instance      The block instance.
 *
 * @return string
 */
function add_lang_attribute( $block_content, $class_name, $instance ) {
	if ( empty( $instance->context['postId'] ) ) {
		return $block_content;
	}

	$lang = get_language_tag( get_post_meta( $instance->context['postId'], 'language', true ) );

	if ( ! $lang || 0 === strcasecmp( $lang, get_bloginfo( 'language' ) ) ) {
		return $block_content;
	}

	$html = new \WP_HTML_Tag_Processor( $block_content );

	if ( $html->next_tag( array( 'class_name' => $class_name ) ) ) {
		$html->set_attribute( 'lang', $lang );
	}

	return $html->get_updated_html();
}

/**
 * Convert a WordPress locale, like `bn_BD` or `de_DE_formal`, to a language tag, like `bn-BD` or `de-DE`.
 *
 * @param string $locale The WordPress locale.
 *
 * @return string The language tag, or an empty string if there is no locale.
 */
function get_language_tag( $locale ) {
	$parts = explode( '_', (string) $locale );
	$tag   = $parts[0];

	// Keep a two-letter region, and drop variants such as `formal`.
	if ( isset( $parts[1] ) && 2 === strlen( $parts[1] ) ) {
		$tag .= '-' . $parts[1];
	}

	return $tag;
}
