<?php
/**
 * Yahoo updates for the syndication feed.
 */

/**
 * Class for formatting the RSS feed for Yahoo.
 */
class WDS_Acme_RSS_Feed_Yahoo_Updates {
	/**
	 * Holds a single instance of this class
	 *
	 * @var null
	 */
	protected static $instance = null;

	/**
	 * Returns a single instance of this class.
	 *
	 * @return WDS_Acme_RSS_Feed_Yahoo_Updates Instance of this class.
	 */
	public static function get_instance() {
		if ( null === self::$instance ) {
			self::$instance = new self;
		}

		return self::$instance;
	}

	/**
	 * Class constructor
	 */
	protected function __construct() {
		// Initialize hooks.
		$this->hooks();
	}

	/**
	 * Initialize any hooks.
	 *
	 * @return void
	 */
	protected function hooks() {
		// Remove comments from the feed.
		add_filter( 'comments_open', array( $this, 'disable_feed_comments' ), 10 );
		add_filter( 'get_comments_number', array( $this, 'remove_feed_comments_count' ), 10 );

		// Add a plain text description to the feed.
		add_filter( 'the_excerpt_rss', array( $this, 'plain_text_description' ), 999 );

		// Add figures for the images in the feed.
		add_filter( 'the_content_feed', array( $this, 'format_feed_images' ), 999 );
	}

	/**
	 * Close comments in the feed, so the comment tags are not added.
	 *
	 * @param  bool $open Whether comments are open.
	 * @return bool
	 */
	public function disable_feed_comments( $open ) {
		return is_feed() ? false : $open;
	}

	/**
	 * Set the comments count to zero in the feed.
	 *
	 * @param  int $count The number of comments.
	 * @return int
	 */
	public function remove_feed_comments_count( $count ) {
		return is_feed() ? 0 : $count;
	}

	/**
	 * Strip HTML from the feed description.
	 *
	 * @param  string $excerpt The feed excerpt.
	 * @return string
	 */
	public function plain_text_description( $excerpt ) {
		// Decode first, so encoded tags like &lt;b&gt; are stripped too.
		$excerpt = html_entity_decode( strip_shortcodes( $excerpt ), ENT_QUOTES | ENT_HTML5, 'UTF-8' );
		$excerpt = wp_strip_all_tags( $excerpt, true );

		return trim( str_replace( ']]>', ']]&gt;', $excerpt ) );
	}

	/**
	 * Wrap the feed images in figure tags with a caption and credit.
	 *
	 * @param  string $content The feed content.
	 * @return string
	 */
	public function format_feed_images( $content ) {
		// Bail early if no images.
		if ( false === stripos( $content, '<img' ) ) {
			return $content;
		}

		// Create the domDocument and search for any images.
		$doc = new DOMDocument;

		// Disable errors for html5 tags.
		libxml_use_internal_errors( true );

		// Load the content and find all the images.
		$doc->loadHTML( '<?xml encoding="UTF-8"?><div id="wds-feed-content">' . $content . '</div>', LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD );
		libxml_clear_errors();

		$wrapper = $doc->getElementById( 'wds-feed-content' );

		// Bail early if no content.
		if ( ! $wrapper ) {
			return $content;
		}

		// Replace the images in html.
		foreach ( iterator_to_array( $doc->getElementsByTagName( 'img' ) ) as $img ) {
			$this->replace_image( $doc, $img );
		}

		$content = '';
		foreach ( $wrapper->childNodes as $child ) {
			$content .= $doc->saveHTML( $child );
		}

		return $content;
	}

	/**
	 * Replace an image (and its link or figure) with a new figure.
	 *
	 * @param  DOMDocument $doc The document.
	 * @param  DOMElement  $img The image.
	 * @return void
	 */
	protected function replace_image( $doc, $img ) {
		// Try to find the post_id for the image.
		$image_id = $this->get_attachment_id( $img );
		$node     = $img;
		$caption  = '';

		$link = $node->parentNode;
		if ( 'a' === $link->nodeName && '' === trim( $link->textContent ) && 1 === $link->getElementsByTagName( 'img' )->length ) {
			$node = $link;
		}

		$wrapper = $node->parentNode;
		if ( 'figure' === $wrapper->nodeName && 1 === $wrapper->getElementsByTagName( 'img' )->length ) {
			$node       = $wrapper;
			$figcaption = $node->getElementsByTagName( 'figcaption' )->item( 0 );
			$caption    = $figcaption ? trim( $figcaption->textContent ) : '';
		}

		if ( empty( $caption ) && $image_id ) {
			$caption = html_entity_decode( (string) wp_get_attachment_caption( $image_id ), ENT_QUOTES | ENT_HTML5, 'UTF-8' );
		}

		if ( empty( $caption ) ) {
			$caption = $img->getAttribute( 'alt' );
		}

		$figure = $this->build_figure( $doc, $img, $image_id, $caption );

		// A figure can't be inside a paragraph, so it goes before the paragraph.
		$paragraph = $node->parentNode;
		while ( $paragraph instanceof DOMElement && 'p' !== $paragraph->nodeName ) {
			$paragraph = $paragraph->parentNode;
		}

		if ( $paragraph instanceof DOMElement ) {
			$paragraph->parentNode->insertBefore( $figure, $paragraph );
			$node->parentNode->removeChild( $node );

			if ( '' === trim( str_replace( "\xC2\xA0", ' ', $paragraph->textContent ) ) && ! $paragraph->getElementsByTagName( '*' )->length ) {
				$paragraph->parentNode->removeChild( $paragraph );
			}

			return;
		}

		$node->parentNode->replaceChild( $figure, $node );
	}

	/**
	 * Build the figure for an image.
	 *
	 * @param  DOMDocument $doc      The document.
	 * @param  DOMElement  $img      The original image.
	 * @param  int         $image_id The attachment ID.
	 * @param  string      $caption  The image caption.
	 * @return DOMElement
	 */
	protected function build_figure( $doc, $img, $image_id, $caption ) {
		$figure = $doc->createElement( 'figure' );
		$image  = $doc->createElement( 'img' );

		$image->setAttribute( 'src', $img->getAttribute( 'src' ) );
		$image->setAttribute( 'alt', $img->getAttribute( 'alt' ) );

		/**
		 * Getting the full sized image
		 */
		$full = $image_id ? wp_get_attachment_image_src( $image_id, 'full' ) : false;
		if ( ! empty( $full[0] ) ) {
			$image->setAttribute( 'src', $full[0] );
			$image->setAttribute( 'width', $full[1] );
			$image->setAttribute( 'height', $full[2] );
		}

		$figure->appendChild( $image );

		// Licensor information is used as the image credit.
		$credit = $image_id ? html_entity_decode( (string) get_post_meta( $image_id, 'licensor_name', true ), ENT_QUOTES | ENT_HTML5, 'UTF-8' ) : '';

		// Skip the credit if the caption already has it, e.g. "(AP Photo)", but not as part of a word like "captain".
		if ( ! empty( $credit ) && preg_match( '/(?<!\w)' . preg_quote( $credit, '/' ) . '(?!\w)/iu', $caption ) ) {
			$credit = '';
		}

		$figcaption = $doc->createElement( 'figcaption' );
		$figcaption->appendChild( $doc->createTextNode( $caption ) );

		if ( ! empty( $credit ) ) {
			$span = $doc->createElement( 'span' );
			$span->setAttribute( 'class', 'credit' );
			$span->appendChild( $doc->createTextNode( $credit ) );

			if ( ! empty( $caption ) ) {
				$figcaption->appendChild( $doc->createTextNode( ' ' ) );
			}

			$figcaption->appendChild( $span );
		}

		$figure->appendChild( $figcaption );

		return $figure;
	}

	/**
	 * Get the attachment ID for an image.
	 *
	 * @param  DOMElement $img The image.
	 * @return int
	 */
	protected function get_attachment_id( $img ) {
		// Images added in the editor have a wp-image-{ID} class.
		if ( preg_match( '/wp-image-(\d+)/', $img->getAttribute( 'class' ), $matches ) ) {
			return (int) $matches[1];
		}

		$url           = preg_replace( '/-\d+x\d+(?=\.\w+$)/', '', $img->getAttribute( 'src' ) );
		$attachment_id = attachment_url_to_postid( $url );

		// Large uploads are saved as "-scaled".
		if ( ! $attachment_id ) {
			$attachment_id = attachment_url_to_postid( preg_replace( '/(\.\w+)$/', '-scaled$1', $url ) );
		}

		return (int) $attachment_id;
	}
}

// Initialize this class.
add_action( 'init', array( 'WDS_Acme_RSS_Feed_Yahoo_Updates', 'get_instance' ) );
