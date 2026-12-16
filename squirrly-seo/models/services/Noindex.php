<?php
defined( 'ABSPATH' ) || die( 'Cheatin\' uh?' );

class SQ_Models_Services_Noindex extends SQ_Models_Abstract_Seo {

	public function __construct() {
		parent::__construct();

		if ( isset( $this->_post->sq->doseo ) && $this->_post->sq->doseo ) {
			add_filter( 'sq_noindex', array( $this, 'generateNoindex' ) );
			add_filter( 'sq_noindex', array( $this, 'noindexPaths' ), 11 );
			add_filter( 'sq_noindex', array( $this, 'packNoindex' ), 99 );
		} else {
			add_filter( 'sq_noindex', array( $this, 'returnFalse' ) );
		}
	}

	/**
	 * Generate the Noindex based on the post data
	 *
	 * @param array $robots
	 *
	 * @return array
	 */
	public function generateNoindex( $robots ) {
		if ( ! $robots ) {
			$robots = array();
		}

		if ( get_option( 'blog_public' ) == 0 ) {
			return $robots;
		}

		//WooCommerce's Cart, Checkout and My Account stay noindex, as WooCommerce sets them (Squirrly replaces WooCommerce's robots tag)
		if ( (int) $this->_post->sq->noindex == 1 || ( isset( $this->_post->ID ) && SQ_Classes_Helpers_Tools::isWooPrivatePage( $this->_post->ID ) )  || $this->isEmptyTerm() ) {
			$robots[] = 'noindex';
		} else {
			$robots[] = 'index';
		}

		if ( (int) $this->_post->sq->nofollow == 1 ) {
			$robots[] = 'nofollow';
		} elseif ( ! empty( $robots ) ) {
			$robots[] = 'follow';
		}

		return $robots;
	}

	/**
	 * A category, tag or custom taxonomy page with no published items (itself or in its subcategories): the same test the
	 * term sitemaps use (hide_empty), so the robots tag and the sitemap agree. Off unless "Noindex Empty Categories and Tags" is on.
	 *
	 * @return bool
	 */
	public function isEmptyTerm() {
		if ( ! SQ_Classes_Helpers_Tools::getOption( 'sq_noindex_empty_terms' ) ) {
			return false;
		}

		if ( empty( $this->_post->term_id ) || empty( $this->_post->taxonomy ) || ! ( is_category() || is_tag() || is_tax() ) ) {
			return false;
		}

		$found = get_terms( array(
			'taxonomy'   => $this->_post->taxonomy,
			'include'    => array( (int) $this->_post->term_id ),
			'hide_empty' => true,
			'fields'     => 'ids',
		) );

		return ( ! is_wp_error( $found ) && is_array( $found ) && empty( $found ) );
	}

	/**
	 * Pack the Noindex
	 *
	 * @param array $robots
	 *
	 * @return string
	 */
	public function packNoindex( $robots = array() ) {
		$return = '';
		if ( ! empty( $robots ) ) {
			$return .= sprintf( "<meta name=\"robots\" content=\"%s\">", join( ',', $robots ) ) . "\n";

			$robots[] = 'max-snippet:-1';
			$robots[] = 'max-image-preview:large';
			$robots[] = 'max-video-preview:-1';
			$return   .= sprintf( "<meta name=\"googlebot\" content=\"%s\">", join( ',', $robots ) ) . "\n";
			$return   .= sprintf( "<meta name=\"bingbot\" content=\"%s\">", join( ',', $robots ) ) . "\n";
		}

		return $return;
	}

	/**
	 * Set noindex unwanted paths
	 *
	 * @param array $robots
	 *
	 * @return array
	 */
	public function noindexPaths( $robots = array() ) {

		if ( is_embed() ) { //do noindex for the embed URLs
			$robots[0] = 'noindex';
			$robots[1] = 'nofollow';
		}

		return $robots;
	}

}
