<?php
defined( 'ABSPATH' ) || die( 'Cheatin\' uh?' );

/**
 * Google Indexing API: automatic and manual submissions, and the settings actions.
 * The screen is the "Google" tab of LLM Indexing (view/Indexnow/Google.php).
 */
class SQ_Controllers_GoogleIndexing extends SQ_Classes_FrontController {

	/** @var array posts already queued in this request */
	public $processed = array();

	/** @var array URLs waiting for the end of the request: action => urls */
	public $deferred = array();

	/** @var bool the post being saved was not published before (Quick Edit can publish a draft) */
	public $inlinePublish = false;

	public function __construct() {
		parent::__construct();

		/** @var SQ_Models_GoogleIndexing $model */
		$model = SQ_Classes_ObjController::getClass( 'SQ_Models_GoogleIndexing' );

		if ( ! $model->hasKey() ) {
			return;
		}

		//The standalone Rank Math plugin sends the same pages: do not spend the daily limit twice
		$auto = ! $model->getConflict();

		$post_types = (array) SQ_Classes_Helpers_Tools::getOption( 'google_indexing_post_type' );

		if ( $auto && ! empty( $post_types ) ) {
			add_action( 'post_updated', array( $this, 'postUpdated' ), 10, 3 );
			add_action( 'transition_post_status', array( $this, 'postScheduled' ), 10, 3 );
			add_action( 'wp_trash_post', array( $this, 'postDeleted' ), 10, 1 );
			add_action( 'before_delete_post', array( $this, 'postDeleted' ), 10, 1 );

			foreach ( $post_types as $post_type ) {
				add_filter( "save_post_{$post_type}", array( $this, 'savePost' ), 10, 3 );
			}
		}

		if ( is_admin() ) {
			foreach ( $post_types as $post_type ) {
				add_filter( "bulk_actions-edit-{$post_type}", array( $this, 'bulkOption' ), 12, 1 );
				add_filter( "handle_bulk_actions-edit-{$post_type}", array( $this, 'bulkActions' ), 10, 3 );
			}

			add_filter( 'post_row_actions', array( $this, 'postRowOption' ), 11, 2 );
			add_filter( 'page_row_actions', array( $this, 'postRowOption' ), 11, 2 );
			add_action( 'admin_init', array( $this, 'postRowAction' ) );
		}
	}

	/**
	 * Settings screen actions
	 */
	public function action() {
		parent::action();

		if ( ! SQ_Classes_Helpers_Tools::userCan( 'sq_manage_settings' ) ) {
			return;
		}

		/** @var SQ_Models_GoogleIndexing $model */
		$model = SQ_Classes_ObjController::getClass( 'SQ_Models_GoogleIndexing' );

		switch ( SQ_Classes_Helpers_Tools::getValue( 'action' ) ) {

			case 'sq_googleindexing_key':
				$json = '';
				if ( ! empty( $_FILES['sq_gi_file']['tmp_name'] ) && is_uploaded_file( $_FILES['sq_gi_file']['tmp_name'] ) && (int) $_FILES['sq_gi_file']['size'] < 20000 ) {
					$json = (string) file_get_contents( $_FILES['sq_gi_file']['tmp_name'] ); // phpcs:ignore
				}
				if ( $json === '' && isset( $_POST['sq_gi_json'] ) && is_string( $_POST['sq_gi_json'] ) ) {
					$json = wp_unslash( $_POST['sq_gi_json'] ); // phpcs:ignore
				}

				$saved = $model->saveKey( $json );
				if ( is_wp_error( $saved ) ) {
					SQ_Classes_Error::setError( esc_html( $saved->get_error_message() ) );
				} else {
					SQ_Classes_Error::setMessage( esc_html( sprintf( __( 'Key saved. Now add %s as an Owner of your site in Google Search Console, then press Check connection.', 'squirrly-seo' ), $model->getClientEmail() ) ) );
				}
				break;

			case 'sq_googleindexing_settings':
				$types = isset( $_POST['google_indexing_post_type'] ) ? (array) $_POST['google_indexing_post_type'] : array(); // phpcs:ignore
				$types = array_values( array_intersect( array_map( 'sanitize_key', $types ), array_keys( get_post_types( array( 'public' => true ) ) ) ) );

				SQ_Classes_Helpers_Tools::saveOptions( 'google_indexing_post_type', $types );
				SQ_Classes_Helpers_Tools::saveOptions( 'google_indexing_any', isset( $_POST['google_indexing_any'] ) ? 1 : 0 );
				SQ_Classes_Error::setMessage( esc_html__( 'Saved', 'squirrly-seo' ) );
				break;

			case 'sq_googleindexing_check':
				if ( ! $model->hasKey() ) {
					SQ_Classes_Error::setError( esc_html__( 'Save your Google key first.', 'squirrly-seo' ) );
					break;
				}
				//Google answers 200 or 404 for the home page when the key is accepted and the account may use the site; 403 when it is not an Owner
				$res = $model->call( 'status', home_url( '/' ) );
				if ( $res['ok'] ) {
					SQ_Classes_Error::setMessage( esc_html__( 'Connected. Google accepts the key and the service account can send URLs for this site.', 'squirrly-seo' ) );
				} else {
					SQ_Classes_Error::setError( esc_html( $res['message'] ) );
				}
				break;

			case 'sq_googleindexing_submit':
				$urls   = ( isset( $_POST['urls'] ) && is_string( $_POST['urls'] ) ) ? preg_split( '/\s+/', trim( wp_unslash( $_POST['urls'] ) ) ) : array(); // phpcs:ignore
				$action = SQ_Classes_Helpers_Tools::getValue( 'api_action', 'update' );

				$this->submitManual( $urls, $action );
				break;

			case 'sq_googleindexing_clear':
				$model->deleteLog();
				SQ_Classes_Error::setMessage( esc_html__( 'Log cleared', 'squirrly-seo' ) );
				break;

			case 'sq_googleindexing_remove':
				$model->removeKey();
				SQ_Classes_Error::setMessage( esc_html__( 'The key was removed from this site. Nothing is sent to Google any more.', 'squirrly-seo' ) );
				break;
		}
	}

	/**
	 * Manual submit with a message for the screen
	 */
	private function submitManual( $urls, $action, $persist = false ) {
		/** @var SQ_Models_GoogleIndexing $model */
		$model   = SQ_Classes_ObjController::getClass( 'SQ_Models_GoogleIndexing' );
		$results = $model->submit( $urls, $action, true );

		if ( is_wp_error( $results ) ) {
			$persist ? SQ_Classes_Error::saveMessage( esc_html( $results->get_error_message() ), 'notice notice-error' ) : SQ_Classes_Error::setError( esc_html( $results->get_error_message() ) );

			return;
		}

		$ok = 0;
		foreach ( $results as $row ) {
			if ( $row['ok'] ) {
				$ok ++;
			}
		}

		if ( $ok === count( $results ) ) {
			$text = $action === 'status'
				? sprintf( _n( 'Status checked for %s URL.', 'Status checked for %s URLs.', $ok, 'squirrly-seo' ), $ok )
				: sprintf( _n( '%s URL sent to Google.', '%s URLs sent to Google.', $ok, 'squirrly-seo' ), $ok );

			//a long list: the first ones go now, the rest in the next minutes
			$queued = count( $model->cleanUrls( $urls ) ) - count( $results );
			if ( $action !== 'status' && $queued > 0 ) {
				$text .= ' ' . sprintf( _n( '%s more is queued and goes out in the next minutes.', '%s more are queued and go out in the next minutes.', $queued, 'squirrly-seo' ), $queued );
			}
			$persist ? SQ_Classes_Error::saveMessage( $text, 'notice notice-success' ) : SQ_Classes_Error::setMessage( $text );
		} else {
			//show the first problem; the log has each URL
			foreach ( $results as $row ) {
				if ( ! $row['ok'] ) {
					$persist ? SQ_Classes_Error::saveMessage( esc_html( $row['message'] ), 'notice notice-error' ) : SQ_Classes_Error::setError( esc_html( $row['message'] ) );
					break;
				}
			}
		}
	}

	/* ----------------------------------------------------- automatic hooks */

	/**
	 * An existing post was saved: send it only when the content really changed.
	 */
	public function postUpdated( $post_id, $post_after, $post_before ) {
		if ( ! $this->isWatched( $post_after->post_type ) || $post_after->post_status !== 'publish' ) {
			return;
		}

		//restoring from the trash and Quick/Bulk Edit are not content changes
		//(a draft published with Quick Edit is a new page for Google, so it is sent)
		$this->inlinePublish = ( $post_before->post_status !== 'publish' );
		if ( $post_before->post_status === 'trash' || ( $this->isInlineEdit() && ! $this->inlinePublish ) ) {
			return;
		}

		if ( $post_before->post_status === 'publish' ) {
			$changed = false;
			foreach ( array( 'post_title', 'post_content', 'post_excerpt' ) as $field ) {
				if ( $post_after->$field !== $post_before->$field ) {
					$changed = true;
				}
			}
			if ( ! $changed && ! apply_filters( 'sq_google_indexing_content_changed', false, $post_after, $post_before ) ) {
				return;
			}
		}

		$this->savePost( $post_id, $post_after, true );
	}

	/**
	 * A scheduled post going live (WordPress fires no post_updated for it)
	 */
	public function postScheduled( $new_status, $old_status, $post ) {
		if ( $old_status !== 'future' || $new_status !== 'publish' || ! isset( $post->ID ) || ! $this->isWatched( $post->post_type ) ) {
			return;
		}

		$this->savePost( $post->ID, $post, false );
	}

	public function savePost( $post_id, $post, $update = false ) {
		//updates come through postUpdated(), which compares the content
		if ( $update && ! doing_action( 'post_updated' ) ) {
			return;
		}

		if ( in_array( $post_id, $this->processed, true ) || $post->post_status !== 'publish' ) {
			return;
		}

		if ( wp_is_post_revision( $post_id ) || wp_is_post_autosave( $post_id ) || ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) || ( $this->isInlineEdit() && empty( $this->inlinePublish ) ) ) {
			return;
		}

		//a page behind a password is not for the public
		if ( ! empty( $post->post_password ) ) {
			return;
		}

		if ( ! SQ_Classes_ObjController::getClass( 'SQ_Models_Post' )->isIndexable( $post_id ) ) {
			return;
		}

		/** @var SQ_Models_GoogleIndexing $model */
		$model = SQ_Classes_ObjController::getClass( 'SQ_Models_GoogleIndexing' );
		if ( ! $model->isEligible( $post_id ) ) {
			return;
		}

		if ( ! $url = apply_filters( 'sq_google_indexing_url', get_permalink( $post ), $post, 'update' ) ) {
			return;
		}

		//the same URL is not sent twice within a minute (editors save many times)
		$throttle = 'sq_gi_t_' . md5( $url );
		if ( get_transient( $throttle ) ) {
			return;
		}
		set_transient( $throttle, 1, MINUTE_IN_SECONDS );

		$this->queue( $url, 'update' );
		$this->processed[] = $post_id;
	}

	/**
	 * A published post goes to the trash or is deleted for good: tell Google the page is gone.
	 */
	public function postDeleted( $post_id ) {
		$post = get_post( $post_id );
		if ( ! $post || $post->post_status !== 'publish' || ! $this->isWatched( $post->post_type ) ) {
			return;
		}

		//a page that was never sent (password-protected or noindex) needs no removal notice
		if ( ! empty( $post->post_password ) || ! SQ_Classes_ObjController::getClass( 'SQ_Models_Post' )->isIndexable( $post_id ) ) {
			return;
		}

		/** @var SQ_Models_GoogleIndexing $model */
		$model = SQ_Classes_ObjController::getClass( 'SQ_Models_GoogleIndexing' );
		if ( ! $model->isEligible( $post_id ) ) {
			return;
		}

		if ( ! $url = apply_filters( 'sq_google_indexing_url', get_permalink( $post ), $post, 'delete' ) ) {
			return;
		}

		$this->queue( $url, 'delete' );
	}

	private function isWatched( $post_type ) {
		return in_array( $post_type, (array) SQ_Classes_Helpers_Tools::getOption( 'google_indexing_post_type' ), true );
	}

	private function isInlineEdit() {
		return in_array( SQ_Classes_Helpers_Tools::getValue( 'action' ), array( 'inline-save', 'inline-save-tax', 'bulk-edit', 'edit' ), true );
	}

	private function queue( $url, $action ) {
		if ( empty( $this->deferred ) ) {
			add_action( 'shutdown', array( $this, 'submitDeferred' ), 25 );
		}

		$this->deferred[ $action ][] = $url;
	}

	/**
	 * After the page response is sent, so saving a post never waits for Google
	 */
	public function submitDeferred() {
		if ( empty( $this->deferred ) ) {
			return;
		}

		$queue          = $this->deferred;
		$this->deferred = array();

		$later = false;
		if ( function_exists( 'fastcgi_finish_request' ) ) {
			fastcgi_finish_request();
		} elseif ( function_exists( 'litespeed_finish_request' ) ) {
			litespeed_finish_request();
		} elseif ( ! ( function_exists( 'wp_doing_cron' ) && wp_doing_cron() ) && ! ( defined( 'DOING_CRON' ) && DOING_CRON ) ) {
			$later = true;
		}

		/** @var SQ_Models_GoogleIndexing $model */
		$model = SQ_Classes_ObjController::getClass( 'SQ_Models_GoogleIndexing' );

		foreach ( $queue as $action => $urls ) {
			$urls = array_values( array_unique( $urls ) );
			if ( $later ) {
				//same args = one event
				wp_schedule_single_event( time(), 'sq_google_indexing_retry', array( $urls, $action, 0 ) );
			} else {
				$model->submit( $urls, $action, false );
			}
		}
	}

	/* ------------------------------------------------- posts list (manual) */

	public function bulkOption( $actions ) {
		$actions['sq_google_indexing'] = esc_html__( 'Submit to Google Indexing', 'squirrly-seo' );

		return $actions;
	}

	public function bulkActions( $redirect, $doaction, $object_ids ) {
		if ( $doaction !== 'sq_google_indexing' || empty( $object_ids ) || ! SQ_Classes_Helpers_Tools::userCan( 'sq_manage_settings' ) ) {
			return $redirect;
		}

		$urls = array();
		foreach ( $object_ids as $object_id ) {
			if ( get_post_status( $object_id ) === 'publish' && empty( get_post( $object_id )->post_password ) ) {
				$urls[] = get_permalink( $object_id );
			}
		}

		$this->submitManual( $urls, 'update', true );

		return $redirect;
	}

	public function postRowOption( $actions, $post ) {
		if ( ! SQ_Classes_Helpers_Tools::userCan( 'sq_manage_settings' ) || $post->post_status !== 'publish' || ! $this->isWatched( $post->post_type ) ) {
			return $actions;
		}

		$link = wp_nonce_url( add_query_arg( array( 'action' => 'sq_google_indexing_post', 'google_indexing_post_id' => $post->ID ) ), 'sq_google_indexing_post' );

		$actions['google_indexing_submit'] = '<a href="' . esc_url( $link ) . '">' . esc_html__( 'Submit to Google', 'squirrly-seo' ) . '</a>';

		return $actions;
	}

	public function postRowAction() {
		if ( SQ_Classes_Helpers_Tools::getValue( 'action' ) !== 'sq_google_indexing_post' ) {
			return;
		}

		if ( ! $post_id = absint( SQ_Classes_Helpers_Tools::getValue( 'google_indexing_post_id' ) ) ) {
			return;
		}

		if ( ! SQ_Classes_Helpers_Tools::userCan( 'sq_manage_settings' ) || ! wp_verify_nonce( SQ_Classes_Helpers_Tools::getValue( '_wpnonce' ), 'sq_google_indexing_post' ) ) {
			return;
		}

		$this->submitManual( array( get_permalink( $post_id ) ), 'update', true );

		wp_safe_redirect( remove_query_arg( array( 'action', 'google_indexing_post_id', '_wpnonce' ) ) );
		exit;
	}
}
