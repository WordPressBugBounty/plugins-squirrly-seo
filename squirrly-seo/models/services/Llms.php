<?php
defined( 'ABSPATH' ) || die( 'Cheatin\' uh?' );

class SQ_Models_Services_Llms extends SQ_Models_Abstract_Seo {


	public function __construct() {
		parent::__construct();
		add_filter( 'sq_llms', array( $this, 'generateLlms' ) );
		add_filter( 'sq_llms', array( $this, 'showLlms' ), 11 );
		add_filter( 'sq_llms_full', array( $this, 'showLlmsFull' ), 11 );
	}

	/**
	 * Display the llms-full.txt file (the full content uploaded/edited by the user).
	 */
	public function showLlmsFull( $content = '' ) {
		$content = (string) get_option( 'sq_llms_full', '' );

		header( 'Status: 200 OK', true, 200 );
		header( 'Content-type: text/plain; charset=' . get_bloginfo( 'charset' ) );
		header( 'X-Content-Type-Options: nosniff' );

		//Served as plain text (nosniff), so the uploaded file is sent as it is: code examples like <meta ...> stay in it
		echo wp_check_invalid_utf8( (string) $content ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		exit();
	}

	public function generateLlms( $llms = '' ) {
		$llms .= "\n";

		$llms_permission = get_option( 'sq_llms', false );
		if ( $llms_permission === false ) {
			//legacy fallback: data not yet migrated out of the sq_options blob (old key: sq_llms_permission)
			$llms_permission = SQ_Classes_Helpers_Tools::getOption( 'sq_llms_permission' );
		}
		$llms_permission = (array) $llms_permission;
		$llms_permission = array_filter( $llms_permission );

		if ( empty( $llms_permission ) ) {
			//Default llms.txt in the llmstxt.org format: the site name, its description and the main links.
			//(The old default copied robots.txt rules and usage lines that no AI system reads.)
			$llms_permission = array(
				'# ' . wp_strip_all_tags( get_bloginfo( 'name' ) ),
			);
			if ( $tagline = wp_strip_all_tags( get_bloginfo( 'description' ) ) ) {
				$llms_permission[] = '> ' . $tagline;
			}
			$llms_permission[] = '## Main pages';
			$llms_permission[] = '- [Home](' . home_url( '/' ) . ')';
			if ( SQ_Classes_Helpers_Tools::getOption( 'sq_auto_sitemap' ) ) {
				$llms_permission[] = '- [Sitemap](' . home_url( '/sitemap.xml' ) . ')';
			}
		} else {
			//Drop the made-up usage lines of the old default if they were saved: no AI system reads them
			$llms_permission = array_values( array_diff( $llms_permission, array( '# Usage policy', 'Training: disallowed', 'Summarization: allowed', 'Embedding: allowed', '# Attribution', 'Require-Attribution: true' ) ) );
		}

		foreach ( $llms_permission as $row ) {
			if ( is_string( $row ) ) {
				if ( strpos( $row, '#' ) !== false ) {
					$llms .= PHP_EOL ;
				}
				$llms .= $row . PHP_EOL;
			}
		}

		$llms .= PHP_EOL . PHP_EOL;

		return apply_filters( 'sq_custom_llms', $llms );
	}

	public function showLlms( $robots = '' ) {
		/**
		 *
		 * display llms.txt
		 */
		header( 'Status: 200 OK', true, 200 );
		header( 'Content-type: text/plain; charset=' . get_bloginfo( 'charset' ) );

		//Served as text/plain: strip tags only. esc_textarea/sanitize_textarea_field turned & into &amp; and cut %C3%A9 out of URLs
		echo wp_strip_all_tags( wp_check_invalid_utf8( (string) $robots ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		exit();
	}
}
