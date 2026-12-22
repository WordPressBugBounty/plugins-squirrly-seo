<?php
defined( 'ABSPATH' ) || die( 'Cheatin\' uh?' );

/**
 * Google Indexing API with the site owner's own Google service account.
 *
 * The requests go from this site straight to Google: nothing passes through Squirrly Cloud and the key never leaves the site.
 * Google allows this API only for pages with JobPosting or BroadcastEvent (inside a VideoObject) markup, so by default only
 * those pages are sent; the owner can lift that limit in the settings, at their own risk.
 * Quotas (Google, default): 200 publish requests a day per project, 180 status requests a minute, 380 requests a minute.
 */
class SQ_Models_GoogleIndexing {

	const OPTION_KEY   = 'sq_google_indexing_key';
	const OPTION_LOG   = 'sq_google_indexing_log';
	const OPTION_USAGE = 'sq_google_indexing_usage';
	const TOKEN_URL    = 'https://oauth2.googleapis.com/token';
	const API_URL      = 'https://indexing.googleapis.com/v3/urlNotifications';
	const SCOPE        = 'https://www.googleapis.com/auth/indexing';

	//transient failures are retried from cron with this backoff, in minutes
	const RETRY_MINUTES = array( 5, 15, 45 );

	//most URLs sent in one call (a bulk selection sends the rest from cron, so a page request never waits long)
	const BATCH_NOW = 10;

	/** @var array|false|null credentials of the service account */
	private $_credentials = null;

	/* ---------------------------------------------------------------- key */

	/**
	 * Where the key comes from: a constant in wp-config.php wins over the database.
	 * SQ_GOOGLE_INDEXING_KEY can hold the JSON text or the path of the JSON file (kept outside the web root).
	 *
	 * @return string constant|database|none
	 */
	public function getKeySource() {
		if ( defined( 'SQ_GOOGLE_INDEXING_KEY' ) && SQ_GOOGLE_INDEXING_KEY ) {
			return 'constant';
		}

		return get_option( self::OPTION_KEY ) ? 'database' : 'none';
	}

	/**
	 * @return array|false {client_email, private_key}
	 */
	public function getCredentials() {
		if ( $this->_credentials !== null ) {
			return $this->_credentials;
		}

		$this->_credentials = false;

		$raw = '';
		if ( defined( 'SQ_GOOGLE_INDEXING_KEY' ) && SQ_GOOGLE_INDEXING_KEY ) {
			$raw = (string) SQ_GOOGLE_INDEXING_KEY;
			if ( strpos( ltrim( $raw ), '{' ) !== 0 && is_readable( $raw ) ) {
				$raw = (string) file_get_contents( $raw ); // phpcs:ignore
			}
		} else {
			$raw = (string) get_option( self::OPTION_KEY );
		}

		if ( $raw !== '' ) {
			$parsed = $this->parseKey( $raw );
			if ( ! is_wp_error( $parsed ) ) {
				$this->_credentials = $parsed;
			}
		}

		return $this->_credentials;
	}

	public function hasKey() {
		return (bool) $this->getCredentials();
	}

	public function getClientEmail() {
		$credentials = $this->getCredentials();

		return $credentials ? $credentials['client_email'] : '';
	}

	/**
	 * Check the text of a Google service account JSON key.
	 *
	 * @param string $json
	 *
	 * @return array|WP_Error
	 */
	public function parseKey( $json ) {
		$data = json_decode( trim( (string) $json ), true );

		if ( ! is_array( $data ) ) {
			return new WP_Error( 'sq_gi_json', __( 'This is not a JSON file. Paste the whole content of the key file you downloaded from Google Cloud.', 'squirrly-seo' ) );
		}

		if ( isset( $data['installed'] ) || isset( $data['web'] ) ) {
			return new WP_Error( 'sq_gi_oauth', __( 'This is an OAuth client file. Create a service account key instead (Google Cloud > IAM & Admin > Service Accounts > Keys > Add key > JSON).', 'squirrly-seo' ) );
		}

		if ( empty( $data['type'] ) || $data['type'] !== 'service_account' || empty( $data['client_email'] ) || empty( $data['private_key'] ) ) {
			return new WP_Error( 'sq_gi_type', __( 'This is not a service account key. It must contain "type": "service_account", a client_email and a private_key.', 'squirrly-seo' ) );
		}

		if ( ! is_email( $data['client_email'] ) ) {
			return new WP_Error( 'sq_gi_email', __( 'The client_email in the key is not valid.', 'squirrly-seo' ) );
		}

		if ( ! function_exists( 'openssl_pkey_get_private' ) || ! function_exists( 'openssl_sign' ) ) {
			return new WP_Error( 'sq_gi_openssl', __( 'The PHP OpenSSL extension is missing on this server. Google needs it to sign the requests. Ask your host to enable it.', 'squirrly-seo' ) );
		}

		if ( ! @openssl_pkey_get_private( $data['private_key'] ) ) { // phpcs:ignore
			return new WP_Error( 'sq_gi_pkey', __( 'The private_key in the file could not be read. Download a new JSON key from Google Cloud and paste it again.', 'squirrly-seo' ) );
		}

		return array(
			'client_email' => $data['client_email'],
			'private_key'  => $data['private_key'],
			'project_id'   => isset( $data['project_id'] ) ? (string) $data['project_id'] : '',
		);
	}

	/**
	 * Save the key in its own option: not autoloaded, not part of sq_options, so it is never in Export Everything,
	 * the AI tools' settings or a settings backup.
	 *
	 * @return true|WP_Error
	 */
	public function saveKey( $json ) {
		$parsed = $this->parseKey( $json );
		if ( is_wp_error( $parsed ) ) {
			return $parsed;
		}

		//store only what is needed
		update_option( self::OPTION_KEY, wp_json_encode( array_merge( array( 'type' => 'service_account' ), $parsed ) ), false );

		$this->_credentials = null;
		$this->clearToken();
		delete_transient( 'sq_gi_pause' );

		return true;
	}

	public function removeKey() {
		//the token name needs the key's email: clear it before the key goes
		$this->clearToken();
		delete_option( self::OPTION_KEY );
		$this->_credentials = null;
		delete_transient( 'sq_gi_pause' );
		delete_transient( 'sq_gi_noquota' );
	}

	/* -------------------------------------------------------------- token */

	private function tokenName() {
		return 'sq_gi_token_' . md5( $this->getClientEmail() );
	}

	private function clearToken() {
		if ( $email = $this->getClientEmail() ) {
			delete_transient( $this->tokenName() );
		}
	}

	private function base64url( $data ) {
		return rtrim( strtr( base64_encode( $data ), '+/', '-_' ), '=' );
	}

	/**
	 * Get an access token (cached for 50 minutes).
	 *
	 * @return string|WP_Error
	 */
	public function getToken( $force = false ) {
		$credentials = $this->getCredentials();
		if ( ! $credentials ) {
			return new WP_Error( 'sq_gi_nokey', __( 'No Google key is saved.', 'squirrly-seo' ) );
		}

		if ( ! $force && ( $token = get_transient( $this->tokenName() ) ) ) {
			return $token;
		}

		$now    = time();
		$header = $this->base64url( wp_json_encode( array( 'alg' => 'RS256', 'typ' => 'JWT' ) ) );
		$claim  = $this->base64url( wp_json_encode( array(
			'iss'   => $credentials['client_email'],
			'scope' => self::SCOPE,
			'aud'   => self::TOKEN_URL,
			'iat'   => $now,
			'exp'   => $now + 3000,
		) ) );

		$signature = '';
		$key       = @openssl_pkey_get_private( $credentials['private_key'] ); // phpcs:ignore
		if ( ! $key || ! @openssl_sign( $header . '.' . $claim, $signature, $key, OPENSSL_ALGO_SHA256 ) ) { // phpcs:ignore
			return new WP_Error( 'sq_gi_sign', __( 'The key could not sign the request. Download a new JSON key from Google Cloud.', 'squirrly-seo' ) );
		}

		$response = wp_remote_post( self::TOKEN_URL, array(
			'timeout' => 15,
			'body'    => array(
				'grant_type' => 'urn:ietf:params:oauth:grant-type:jwt-bearer',
				'assertion'  => $header . '.' . $claim . '.' . $this->base64url( $signature ),
			),
		) );

		if ( is_wp_error( $response ) ) {
			return new WP_Error( 'sq_gi_net', sprintf( __( 'Could not reach Google: %s', 'squirrly-seo' ), $response->get_error_message() ), array( 'retry' => true ) );
		}

		$code = (int) wp_remote_retrieve_response_code( $response );
		$body = json_decode( wp_remote_retrieve_body( $response ), true );

		if ( $code === 200 && ! empty( $body['access_token'] ) ) {
			set_transient( $this->tokenName(), $body['access_token'], 50 * MINUTE_IN_SECONDS );

			return $body['access_token'];
		}

		$text = isset( $body['error_description'] ) ? (string) $body['error_description'] : ( isset( $body['error'] ) ? (string) $body['error'] : '' );

		if ( $code >= 500 || $code === 429 ) {
			return new WP_Error( 'sq_gi_google', __( 'Google is busy. It will be tried again.', 'squirrly-seo' ), array( 'retry' => true ) );
		}

		if ( stripos( $text, 'short-lived' ) !== false || stripos( $text, 'reasonable timeframe' ) !== false || stripos( $text, 'iat' ) !== false ) {
			return new WP_Error( 'sq_gi_clock', __( "Google refused the request because this server's clock is wrong. Ask your host to correct the server time.", 'squirrly-seo' ) );
		}

		if ( stripos( $text, 'signature' ) !== false || stripos( $text, 'invalid_grant' ) !== false || stripos( $text, 'not found' ) !== false || stripos( $text, 'disabled' ) !== false ) {
			return new WP_Error( 'sq_gi_revoked', __( 'Google does not accept this key. It may have been deleted or the service account disabled. Create a new JSON key in Google Cloud and paste it again.', 'squirrly-seo' ) );
		}

		return new WP_Error( 'sq_gi_token', sprintf( __( 'Google refused the key (%s).', 'squirrly-seo' ), $text ? $text : $code ) );
	}

	/* ----------------------------------------------------------- requests */

	/**
	 * One call to the Indexing API.
	 *
	 * @param string $action update|delete|status
	 * @param string $url
	 *
	 * @return array {ok, code, message, retry, data}
	 */
	public function call( $action, $url, $second_try = false ) {
		$result = array( 'ok' => false, 'code' => 0, 'message' => '', 'retry' => false, 'data' => array() );

		$token = $this->getToken( $second_try );
		if ( is_wp_error( $token ) ) {
			$result['message'] = $token->get_error_message();
			$data              = $token->get_error_data();
			$result['retry']   = is_array( $data ) && ! empty( $data['retry'] );

			return $result;
		}

		if ( $action === 'status' ) {
			$response = wp_remote_get( self::API_URL . '/metadata?url=' . rawurlencode( $url ), array(
				'timeout' => 15,
				'headers' => array( 'Authorization' => 'Bearer ' . $token ),
			) );
		} else {
			$response = wp_remote_post( self::API_URL . ':publish', array(
				'timeout' => 15,
				'headers' => array( 'Authorization' => 'Bearer ' . $token, 'Content-Type' => 'application/json' ),
				'body'    => wp_json_encode( array( 'url' => $url, 'type' => ( $action === 'delete' ? 'URL_DELETED' : 'URL_UPDATED' ) ) ),
			) );
		}

		if ( is_wp_error( $response ) ) {
			$result['message'] = sprintf( __( 'Could not reach Google: %s', 'squirrly-seo' ), $response->get_error_message() );
			$result['retry']   = true;

			return $result;
		}

		$code = (int) wp_remote_retrieve_response_code( $response );
		$body = json_decode( wp_remote_retrieve_body( $response ), true );

		//an expired or revoked token: get a new one once
		if ( $code === 401 && ! $second_try ) {
			return $this->call( $action, $url, true );
		}

		$result['code'] = $code;
		$result['data'] = is_array( $body ) ? $body : array();

		if ( $code === 200 ) {
			$result['ok']      = true;
			$result['message'] = $action === 'status' ? __( 'Google has a submission record for this URL.', 'squirrly-seo' ) : __( 'Accepted by Google.', 'squirrly-seo' );

			return $result;
		}

		//Get status on a URL that was never sent: Google answers 404. That is an answer, not an error.
		if ( $action === 'status' && $code === 404 ) {
			$result['ok']      = true;
			$result['message'] = __( 'Google has no submission record for this URL yet. It can take a while to appear after a send.', 'squirrly-seo' );

			return $result;
		}

		$api_message = isset( $body['error']['message'] ) ? (string) $body['error']['message'] : '';
		$result['message'] = $this->getErrorMessage( $code, $api_message );
		$result['retry']   = ( $code === 429 || $code >= 500 );

		//Google gives some projects no Indexing API requests at all (quota_limit_value "0"): waiting or retrying changes nothing
		if ( $code === 429 && $this->hasZeroQuota( $body ) ) {
			$result['noquota'] = true;
			$result['retry']   = false;
			$result['message'] = $this->getNoQuotaMessage();
		}

		return $result;
	}

	/**
	 * Google answered 429 because the project's "Publish requests per day" limit is 0.
	 */
	private function hasZeroQuota( $body ) {
		if ( empty( $body['error']['details'] ) || ! is_array( $body['error']['details'] ) ) {
			return false;
		}

		foreach ( $body['error']['details'] as $detail ) {
			if ( isset( $detail['metadata']['quota_limit_value'] ) && (string) $detail['metadata']['quota_limit_value'] === '0' ) {
				return true;
			}
		}

		return false;
	}

	public function getNoQuotaMessage() {
		return __( 'Google gives your Google Cloud project no Indexing API requests: its "Publish requests per day" limit is 0. In Google Cloud open IAM & Admin > Quotas, filter for "Indexing API", and ask Google for more quota on "Publish requests per day". Until Google grants it, nothing can be sent. Get status and Check connection still work.', 'squirrly-seo' );
	}

	/**
	 * Explain an error in words the site owner can act on.
	 */
	public function getErrorMessage( $code, $api_message = '' ) {
		$email = $this->getClientEmail();

		if ( $api_message && ( stripos( $api_message, 'has not been used' ) !== false || stripos( $api_message, 'is disabled' ) !== false || stripos( $api_message, 'SERVICE_DISABLED' ) !== false ) ) {
			return __( 'The Web Search Indexing API is not enabled in your Google Cloud project. Open the project in Google Cloud > APIs & Services > Library, enable "Web Search Indexing API" and try again in a few minutes.', 'squirrly-seo' );
		}

		switch ( (int) $code ) {
			case 400:
				return sprintf( __( 'Google rejected the request: %s', 'squirrly-seo' ), $api_message ? $api_message : __( 'invalid URL or request.', 'squirrly-seo' ) );
			case 401:
				return __( 'Google did not accept the key. Paste a new JSON key.', 'squirrly-seo' );
			case 403:
				return sprintf( __( 'Permission denied. Add %s as an Owner of this site in Google Search Console (Settings > Users and permissions). For a multisite or a subdomain, use the Domain property.', 'squirrly-seo' ), $email ? $email : __( 'the service account', 'squirrly-seo' ) );
			case 404:
				return __( 'Google could not find the URL or the API.', 'squirrly-seo' );
			case 429:
				return __( "Google's request limit was reached. It will be tried again later.", 'squirrly-seo' );
		}

		if ( $code >= 500 ) {
			return __( 'Google had a temporary error. It will be tried again.', 'squirrly-seo' );
		}

		return $api_message ? $api_message : sprintf( __( 'Google answered with the error %s.', 'squirrly-seo' ), (int) $code );
	}

	/**
	 * Send URLs. Auto submissions call it with $manual = false.
	 * URLs from another host, over the daily limit, or sent while Google asks us to wait are not sent.
	 *
	 * @param array|string $urls
	 * @param string $action update|delete|status
	 * @param bool $manual
	 * @param int $attempt
	 *
	 * @return array|WP_Error list of per-URL results (url, ok, code, message)
	 */
	public function submit( $urls, $action = 'update', $manual = false, $attempt = 0 ) {
		if ( ! $this->hasKey() ) {
			return new WP_Error( 'sq_gi_nokey', __( 'Save your Google key first.', 'squirrly-seo' ) );
		}

		$action = in_array( $action, array( 'update', 'delete', 'status' ), true ) ? $action : 'update';
		$urls   = $this->cleanUrls( $urls );

		if ( empty( $urls ) ) {
			return new WP_Error( 'sq_gi_nourl', __( 'No valid URLs of this site were found.', 'squirrly-seo' ) );
		}

		if ( ! $manual && ! $this->isEnvironmentAllowed() ) {
			return new WP_Error( 'sq_gi_env', __( 'This site is set to discourage search engines, or it is a local or staging site, so nothing was sent to Google.', 'squirrly-seo' ) );
		}

		if ( $action !== 'status' && ( $pause = get_transient( 'sq_gi_pause' ) ) ) {
			//an automatic send or a retry that falls inside the pause is kept and tried again after it (not when the project has no quota at all)
			if ( ( ! $manual || $attempt > 0 ) && ! get_transient( 'sq_gi_noquota' ) && $attempt <= count( self::RETRY_MINUTES ) ) {
				wp_schedule_single_event( time() + 11 * MINUTE_IN_SECONDS, 'sq_google_indexing_retry', array( $urls, $action, $attempt + 1, (bool) $manual ) );
			}

			return new WP_Error( 'sq_gi_paused', sprintf( __( 'Google asked to wait: %s', 'squirrly-seo' ), $pause ) );
		}

		//the rest of a long list goes out from cron, so one page request never waits for many calls
		$later = array();
		if ( count( $urls ) > self::BATCH_NOW ) {
			$later = array_slice( $urls, self::BATCH_NOW );
			$urls  = array_slice( $urls, 0, self::BATCH_NOW );
		}

		$results = array();
		$retry   = array();

		foreach ( array_values( $urls ) as $i => $url ) {
			if ( $action !== 'status' && $this->getQuotaLeft() < 1 ) {
				$results[] = array( 'url' => $url, 'ok' => false, 'code' => 0, 'message' => __( "The daily limit of Google's Indexing API was reached. It resets at midnight Pacific Time.", 'squirrly-seo' ) );
				$this->addLog( $url, $action, 0, end( $results )['message'], $manual );
				continue;
			}

			$res = $this->call( $action, $url );
			if ( $action !== 'status' && ( $res['ok'] || ( $res['code'] === 429 && empty( $res['noquota'] ) ) ) ) {
				$this->countUsage();
			}

			if ( $res['ok'] && $action !== 'status' ) {
				delete_transient( 'sq_gi_noquota' );
			}

			$results[] = array( 'url' => $url, 'ok' => $res['ok'], 'code' => $res['code'], 'message' => $res['message'] );
			$this->addLog( $url, $action, $res['code'], $res['message'], $manual );

			if ( ! empty( $res['noquota'] ) ) {
				//remembered for the screen, and no more calls for an hour: every call would get the same answer
				set_transient( 'sq_gi_noquota', $res['message'], 12 * HOUR_IN_SECONDS );
				set_transient( 'sq_gi_pause', $res['message'], HOUR_IN_SECONDS );
				break;
			}

			if ( $res['code'] === 429 ) {
				//stop calling Google for a while
				set_transient( 'sq_gi_pause', $res['message'], 10 * MINUTE_IN_SECONDS );
				//this URL and the ones not tried yet go out together after the pause
				$retry    = array_merge( $retry, array_slice( array_values( $urls ), $i ) );
				$retry_in = 11;
				break;
			}

			//a wrong key, no permission or a disabled API will not fix itself with a retry
			if ( ! $res['ok'] && $res['retry'] ) {
				$retry[] = $url;
			}
		}

		if ( ! empty( $retry ) && $action !== 'status' && isset( self::RETRY_MINUTES[ $attempt ] ) ) {
			//after "too many requests" the retry waits until the 10-minute pause is over
			$minutes = isset( $retry_in ) ? max( $retry_in, self::RETRY_MINUTES[ $attempt ] ) : self::RETRY_MINUTES[ $attempt ];
			wp_schedule_single_event( time() + $minutes * MINUTE_IN_SECONDS, 'sq_google_indexing_retry', array( array_values( array_unique( $retry ) ), $action, $attempt + 1, (bool) $manual ) );
		}

		if ( ! empty( $later ) && $action !== 'status' ) {
			//the rest of a list sent by hand stays a manual send (same rules, same label in the history)
			wp_schedule_single_event( time() + 30, 'sq_google_indexing_retry', array( $later, $action, 0, (bool) $manual ) );
		}

		return $results;
	}

	/**
	 * Cron handler: the rest of a list, or a retry after a temporary error.
	 */
	public function retry( $urls, $action = 'update', $attempt = 0, $manual = false ) {
		$this->submit( (array) $urls, $action, (bool) $manual, (int) $attempt );
	}

	/**
	 * Only valid URLs of this site, once each, at most 100 at a time.
	 */
	public function cleanUrls( $urls ) {
		$home = wp_parse_url( home_url(), PHP_URL_HOST );
		$out  = array();

		foreach ( (array) $urls as $url ) {
			$url  = trim( (string) $url );
			$url  = esc_url_raw( $url );
			$host = wp_parse_url( $url, PHP_URL_HOST );

			if ( ! $url || ! in_array( wp_parse_url( $url, PHP_URL_SCHEME ), array( 'http', 'https' ), true ) || ! $host ) {
				continue;
			}

			//a URL of another site would only be refused by Google (403) and counts against the quota
			if ( strtolower( preg_replace( '/^www\./i', '', $host ) ) !== strtolower( preg_replace( '/^www\./i', '', (string) $home ) ) ) {
				continue;
			}

			$out[ $url ] = $url;
		}

		return array_slice( array_values( $out ), 0, 100 );
	}

	/* -------------------------------------------------------------- rules */

	/**
	 * Nothing is sent from a local or staging copy, or while the site discourages search engines.
	 */
	public function isEnvironmentAllowed() {
		if ( ! get_option( 'blog_public' ) ) {
			return apply_filters( 'sq_google_indexing_allowed', false );
		}

		$env = function_exists( 'wp_get_environment_type' ) ? wp_get_environment_type() : 'production';

		//local, development and staging copies must never send their URLs
		return apply_filters( 'sq_google_indexing_allowed', $env === 'production' );
	}

	/**
	 * Another plugin that already sends to the Google Indexing API (Rank Math's Instant Indexing for Google).
	 * Sending from both would use the daily quota twice.
	 */
	public function getConflict() {
		if ( class_exists( 'RM_GIAPI' ) ) {
			return 'Instant Indexing for Google (Rank Math)';
		}

		return apply_filters( 'sq_google_indexing_conflict', '' );
	}

	/**
	 * Google allows the Indexing API only for JobPosting and BroadcastEvent pages.
	 * Pages with job posting schema are eligible; so are the post types of known job plugins.
	 * "Send every selected post type" in the settings lifts the limit.
	 *
	 * @param int $post_id
	 *
	 * @return bool
	 */
	public function isEligible( $post_id ) {
		$post = get_post( $post_id );
		if ( ! $post ) {
			return false;
		}

		$eligible = false;

		if ( SQ_Classes_Helpers_Tools::getOption( 'google_indexing_any' ) ) {
			$eligible = true;
		} elseif ( in_array( $post->post_type, (array) apply_filters( 'sq_google_indexing_job_post_types', array( 'job_listing' ) ), true ) ) {
			//WP Job Manager prints JobPosting markup for its listings
			$eligible = true;
		} elseif ( $snippet = SQ_Classes_ObjController::getClass( 'SQ_Models_Snippet' )->setPostByID( $post_id ) ) {
			$types = isset( $snippet->sq->jsonld_types ) ? array_map( 'strtolower', (array) $snippet->sq->jsonld_types ) : array();
			if ( in_array( 'job posting', $types, true ) ) {
				$eligible = true;
			}
		}

		return (bool) apply_filters( 'sq_google_indexing_eligible', $eligible, $post_id );
	}

	/* -------------------------------------------------------------- quota */

	public function getQuotaLimit() {
		return (int) apply_filters( 'sq_google_indexing_daily_limit', 200 );
	}

	/**
	 * Publish requests since midnight Pacific Time (when Google resets the quota).
	 */
	public function getQuotaUsed() {
		$usage = (array) get_option( self::OPTION_USAGE, array() );

		try {
			$midnight = new DateTime( 'today', new DateTimeZone( 'America/Los_Angeles' ) );
			$since    = $midnight->getTimestamp();
		} catch ( Exception $e ) {
			$since = time() - DAY_IN_SECONDS;
		}

		$used = 0;
		foreach ( $usage as $time ) {
			if ( (int) $time >= $since ) {
				$used ++;
			}
		}

		return $used;
	}

	public function getQuotaLeft() {
		return max( 0, $this->getQuotaLimit() - $this->getQuotaUsed() );
	}

	private function countUsage() {
		$usage   = (array) get_option( self::OPTION_USAGE, array() );
		$usage[] = time();
		//keep two days, so the count stays right across the reset
		$limit = time() - 2 * DAY_IN_SECONDS;
		$usage = array_values( array_filter( $usage, function ( $time ) use ( $limit ) {
			return (int) $time >= $limit;
		} ) );

		update_option( self::OPTION_USAGE, $usage, false );
	}

	/* ---------------------------------------------------------------- log */

	public function addLog( $url, $action, $code, $message, $manual ) {
		$log   = $this->getLog();
		$log[] = array(
			'url'     => (string) $url,
			'action'  => (string) $action,
			'status'  => (int) $code,
			'message' => (string) $message,
			'manual'  => (int) $manual,
			'time'    => time(),
		);

		update_option( self::OPTION_LOG, array_slice( $log, - 100 ), false );
	}

	public function getLog() {
		return (array) get_option( self::OPTION_LOG, array() );
	}

	public function deleteLog() {
		delete_option( self::OPTION_LOG );
	}

	/**
	 * Remove everything this feature stored (used by the plugin's uninstall too).
	 */
	public function deleteAll() {
		$this->removeKey();
		delete_option( self::OPTION_LOG );
		delete_option( self::OPTION_USAGE );
	}
}
