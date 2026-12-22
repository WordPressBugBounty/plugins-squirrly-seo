<?php
defined( 'ABSPATH' ) || die( 'Cheatin\' uh?' );

class SQ_Classes_Helpers_Sanitize {

	/**
	 * Escape the parameter for html
	 *
	 * @param  $key
	 *
	 * @return string|void
	 */
	public static function escapeGetValue( $key ) {
		return esc_attr( SQ_Classes_Helpers_Tools::getValue( $key ) );
	}

	/**
	 * Clear the title string
	 *
	 * @param  $title
	 *
	 * @return mixed|null|string|string[]
	 */
	public static function clearTitle( $title ) {

		if( ! is_string( $title ) ) {
			return '';
		}

		if ( $title <> '' ) {

			$seps  = json_decode( SQ_ALL_SEP, true );
			$title = str_replace( array_values( $seps ), array_map( function ( $value ) {
					return html_entity_decode( $value );
				}, $seps ), $title );

			$search = array(
				"/[\n\r]/i",
				"/\n/",
				"/&nbsp;/i",
				"/\s{2,}/",
			);
			$title  = preg_replace( $search, " ", $title );

			$title = SQ_Classes_Helpers_Sanitize::i18n( trim( esc_html( ent2ncr( wp_strip_all_tags( $title ) ) ) ) );

		}

		return $title;
	}

	/**
	 * Clear description
	 *
	 * @param  $description
	 *
	 * @return null|string|string[]
	 */
	public static function clearDescription( $description ) {

		if( ! is_string( $description ) ) {
			return '';
		}

		if ( $description <> '' ) {

			$seps        = json_decode( SQ_ALL_SEP, true );
			$description = str_replace( array_values( $seps ), array_map( function ( $value ) {
					return html_entity_decode( $value );
				}, $seps ), $description );

			$search      = array(
				"'<!--(.*?)-->'is",
				"'<script[^>]*?>.*?<\/script>'si", // strip out javascript
				"'<style[^>]*?>.*?<\/style>'si", // strip out styles
				"'<form.*?<\/form>'si",
				"'<iframe.*?<\/iframe>'si",
				"'&lt;!--(.*?)--&gt;'is",
				"'&lt;script&gt;.*?&lt;\/script&gt;'si", // strip out javascript
				"'&lt;style&gt;.*?&lt;\/style&gt;'si", // strip out styles
			);
			$description = preg_replace( $search, "", $description );
			//A space before each block tag, so "<p>One.</p><h2>Two</h2>" reads "One. Two" and not "One.Two" once the tags are stripped
			$description = preg_replace( '/<(\/?)(p|div|h[1-6]|li|ul|ol|br|hr|tr|td|th|table|blockquote|section|article|figure|figcaption|header|footer|dt|dd|pre)\b/i', ' <$1$2', $description );
			$search      = array(
				"/[\n\r]/i",
				"/\n/",
				"/&nbsp;/i",
				"/\s{2,}/",
			);
			$description = preg_replace( $search, " ", $description );

			$description = SQ_Classes_Helpers_Sanitize::i18n( trim( esc_html( ent2ncr( preg_replace( '/\s{2,}/', ' ', wp_strip_all_tags( $description ) ) ) ) ) );
		}

		return $description;
	}

	/**
	 * Clean a URL typed in a field (canonical, redirect) like sanitize_text_field(), but keep its %XX octets:
	 * sanitize_text_field() strips them, so a non-ASCII address pasted from the browser became "http://host//"
	 *
	 * @param string $url
	 *
	 * @return string
	 */
	public static function sanitizeUrlField( $url ) {
		if ( ! is_string( $url ) || $url === '' ) {
			return '';
		}

		$url = preg_replace( '/%([0-9A-Fa-f]{2})/', 'sqpct7c3e$1', trim( $url ) );

		return str_replace( 'sqpct7c3e', '%', sanitize_text_field( $url ) );
	}

	/**
	 * Clear the field string
	 *
	 * @param  $value
	 *
	 * @return mixed|null|string|string[]
	 */
	public static function sanitizeField( $value ) {

		if ( is_array( $value ) ) {
			return array_map( array( 'SQ_Classes_Helpers_Sanitize', 'sanitizeField' ), $value );
		}

		if ( is_string( $value ) && $value <> '' ) {

			$search = array(
				"'<!--(.*?)-->'is",
				"'<script[^>]*?>.*?<\/script>'si", // strip out javascript
				"'<style[^>]*?>.*?<\/style>'si", // strip out styles
				"'<form.*?<\/form>'si",
				"'<iframe.*?<\/iframe>'si",
				"'&lt;!--(.*?)--&gt;'is",
				"'&lt;script&gt;.*?&lt;\/script&gt;'si", // strip out javascript
				"'&lt;style&gt;.*?&lt;\/style&gt;'si", // strip out styles
			);
			$value  = preg_replace( $search, "", $value );

			$search = array(
				"/&nbsp;/i",
				"/\s{2,}/",
			);
			$value  = preg_replace( $search, " ", $value );

			//more sanitization
			$value = wp_strip_all_tags( $value );
			$value = ent2ncr( $value );
			$value = trim( $value );

			$value = SQ_Classes_Helpers_Sanitize::i18n( $value );

		}

		return $value;
	}

	/**
	 * Remove the Shortcode from a string
	 *
	 * @param string $string
	 *
	 * @return mixed|null|string|string[]
	 */
	public static function removeShortcode( $string ) {

		if( ! is_string( $string ) ) {
			return $string;
		}

		if ( $string <> '' && strpos( $string, '[' ) !== false && strpos( $string, ']' ) !== false ) {
			//compatibility with SEO Generator plugin
			if ( strpos( $string, '[search_term]' ) == false && strpos( $string, '[location]' ) == false ) {
				$string = preg_replace( "/\[[^\]]+\]/si", " ", $string );
			}
		}

		return $string;
	}

	/**
	 * Clear the keywords
	 *
	 * @param  $keywords
	 *
	 * @return mixed|null|string|string[]
	 */
	public static function clearKeywords( $keywords ) {
		return self::clearTitle( $keywords );
	}

	/**
	 * Decode an HTML entity and return its length or an empty string
	 *
	 * @param string $str The string to decode and calculate length from
	 *
	 * @return string Returns the length of the decoded string if input is valid, otherwise returns an empty string
	 */
	public static function decodeEntity( $str ) {

		if( ! is_string( $str ) ) {
			return '';
		}

		return mb_strlen( html_entity_decode( $str, ENT_QUOTES ) );

	}

	/**
	 * Escape the keyword for tags and urls
	 *
	 * @param string $keyword
	 * @param string $for
	 *
	 * @return string|void
	 */
	public static function escapeKeyword( $keyword, $for = 'all' ) {

		if( ! is_string( $keyword ) ) {
			return '';
		}

		switch ( $for ) {
			case 'url':
				$keyword = urlencode( esc_attr( $keyword ) );
				break;
			case 'attr':
				$keyword = htmlspecialchars( str_replace( '"', '\"', $keyword ) );
				break;
			default:
				$keyword = esc_attr( $keyword );
		}

		return $keyword;
	}

	/**
	 * Sanitize the search
	 * @param string $string
	 *
	 * @return array|string|string[]|null
	 */
	public static function sanitizeSearch( $string ) {

		if( ! is_string( $string ) ) {
			return '';
		}

		$string = preg_replace("/[\,\!\@\#\$\^\&\*\~\;\<\>\`\'\"\[\]\{\}\(\)\=\%]/","",$string);
		$string = preg_replace("/\+/"," ",$string);

		return $string;
	}

	/**
	 * Truncate the text
	 *
	 * @param string $text
	 * @param int $min
	 * @param int $max
	 *
	 * @return bool|mixed|null|string|string[]
	 */
	public static function truncate( $text, $min = 100, $max = 110 ) {

		if( ! is_string( $text ) ) {
			return '';
		}

		//make sure they are values
		$max = (int) $max;
		$min = (int) $min;

		if ( $max > 0 && $text <> '' && strlen( $text ) > $max ) {
			if ( function_exists( 'strip_tags' ) ) {
				$text = wp_strip_all_tags( $text );
			}

			$text = str_replace( ']]>', ']]&gt;', $text );
			$text = preg_replace( '/\[(.+?)\]/is', '', $text );

			return trim( stripcslashes( self::truncateChars( $text, $min, $max ) ) );
		}

		return $text;
	}

	/**
	 * Cut the text to $max characters (not bytes), at the last space after $min when there is one
	 * Counting bytes cut Chinese/Japanese to $min characters and Cyrillic mid-word
	 *
	 * @param string $text
	 * @param int $min
	 * @param int $max
	 *
	 * @return string
	 */
	public static function truncateChars( $text, $min, $max ) {
		$mb = function_exists( 'mb_strlen' ) && function_exists( 'mb_substr' ) && function_exists( 'mb_strrpos' );

		if ( ( $mb ? mb_strlen( $text, 'UTF-8' ) : strlen( $text ) ) <= $max ) {
			return $text;
		}

		//keep one more character, so a space right after the limit still counts as a word end
		$cut   = $mb ? mb_substr( $text, 0, $max + 1, 'UTF-8' ) : substr( $text, 0, $max + 1 );
		$space = $mb ? mb_strrpos( $cut, ' ', 0, 'UTF-8' ) : strrpos( $cut, ' ' );

		if ( $space !== false && $space >= $min ) {
			$max = $space;
		}

		return $mb ? mb_substr( $text, 0, $max, 'UTF-8' ) : substr( $text, 0, $max );
	}

	/**
	 * Replace language-specific characters by ASCII-equivalents.
	 *
	 * @param string $s
	 *
	 * @return string
	 */
	public static function normalizeChars( $s ) {
		$replace = array(
			'ъ' => '-',
			'Ь' => '-',
			'Ъ' => '-',
			'ь' => '-',
			'Ă' => 'A',
			'Ą' => 'A',
			'À' => 'A',
			'Ã' => 'A',
			'Á' => 'A',
			'Æ' => 'A',
			'Â' => 'A',
			'Å' => 'A',
			'Ä' => 'Ae',
			'Þ' => 'B',
			'Ć' => 'C',
			'ץ' => 'C',
			'Ç' => 'C',
			'È' => 'E',
			'Ę' => 'E',
			'É' => 'E',
			'Ë' => 'E',
			'Ê' => 'E',
			'Ğ' => 'G',
			'İ' => 'I',
			'Ï' => 'I',
			'Î' => 'I',
			'Í' => 'I',
			'Ì' => 'I',
			'Ł' => 'L',
			'Ñ' => 'N',
			'Ń' => 'N',
			'Ø' => 'O',
			'Ó' => 'O',
			'Ò' => 'O',
			'Ô' => 'O',
			'Õ' => 'O',
			'Ö' => 'Oe',
			'Ş' => 'S',
			'Ś' => 'S',
			'Ș' => 'S',
			'Š' => 'S',
			'Ț' => 'T',
			'Ù' => 'U',
			'Û' => 'U',
			'Ú' => 'U',
			'Ü' => 'Ue',
			'Ý' => 'Y',
			'Ź' => 'Z',
			'Ž' => 'Z',
			'Ż' => 'Z',
			'â' => 'a',
			'ǎ' => 'a',
			'ą' => 'a',
			'á' => 'a',
			'ă' => 'a',
			'ã' => 'a',
			'Ǎ' => 'a',
			'а' => 'a',
			'А' => 'a',
			'å' => 'a',
			'à' => 'a',
			'א' => 'a',
			'Ǻ' => 'a',
			'Ā' => 'a',
			'ǻ' => 'a',
			'ā' => 'a',
			'ä' => 'ae',
			'æ' => 'ae',
			'Ǽ' => 'ae',
			'ǽ' => 'ae',
			'б' => 'b',
			'ב' => 'b',
			'Б' => 'b',
			'þ' => 'b',
			'ĉ' => 'c',
			'Ĉ' => 'c',
			'Ċ' => 'c',
			'ć' => 'c',
			'ç' => 'c',
			'ц' => 'c',
			'צ' => 'c',
			'ċ' => 'c',
			'Ц' => 'c',
			'Č' => 'c',
			'č' => 'c',
			'Ч' => 'ch',
			'ч' => 'ch',
			'ד' => 'd',
			'ď' => 'd',
			'Đ' => 'd',
			'Ď' => 'd',
			'đ' => 'd',
			'д' => 'd',
			'Д' => 'D',
			'ð' => 'd',
			'є' => 'e',
			'ע' => 'e',
			'е' => 'e',
			'Е' => 'e',
			'Ə' => 'e',
			'ę' => 'e',
			'ĕ' => 'e',
			'ē' => 'e',
			'Ē' => 'e',
			'Ė' => 'e',
			'ė' => 'e',
			'ě' => 'e',
			'Ě' => 'e',
			'Є' => 'e',
			'Ĕ' => 'e',
			'ê' => 'e',
			'ə' => 'e',
			'è' => 'e',
			'ë' => 'e',
			'é' => 'e',
			'ф' => 'f',
			'ƒ' => 'f',
			'Ф' => 'f',
			'ġ' => 'g',
			'Ģ' => 'g',
			'Ġ' => 'g',
			'Ĝ' => 'g',
			'Г' => 'g',
			'г' => 'g',
			'ĝ' => 'g',
			'ğ' => 'g',
			'ג' => 'g',
			'Ґ' => 'g',
			'ґ' => 'g',
			'ģ' => 'g',
			'ח' => 'h',
			'ħ' => 'h',
			'Х' => 'h',
			'Ħ' => 'h',
			'Ĥ' => 'h',
			'ĥ' => 'h',
			'х' => 'h',
			'ה' => 'h',
			'î' => 'i',
			'ï' => 'i',
			'í' => 'i',
			'ì' => 'i',
			'į' => 'i',
			'ĭ' => 'i',
			'ı' => 'i',
			'Ĭ' => 'i',
			'И' => 'i',
			'ĩ' => 'i',
			'ǐ' => 'i',
			'Ĩ' => 'i',
			'Ǐ' => 'i',
			'и' => 'i',
			'Į' => 'i',
			'י' => 'i',
			'Ї' => 'i',
			'Ī' => 'i',
			'І' => 'i',
			'ї' => 'i',
			'і' => 'i',
			'ī' => 'i',
			'ĳ' => 'ij',
			'Ĳ' => 'ij',
			'й' => 'j',
			'Й' => 'j',
			'Ĵ' => 'j',
			'ĵ' => 'j',
			'я' => 'ja',
			'Я' => 'ja',
			'Э' => 'je',
			'э' => 'je',
			'ё' => 'jo',
			'Ё' => 'jo',
			'ю' => 'ju',
			'Ю' => 'ju',
			'ĸ' => 'k',
			'כ' => 'k',
			'Ķ' => 'k',
			'К' => 'k',
			'к' => 'k',
			'ķ' => 'k',
			'ך' => 'k',
			'Ŀ' => 'l',
			'ŀ' => 'l',
			'Л' => 'l',
			'ł' => 'l',
			'ļ' => 'l',
			'ĺ' => 'l',
			'Ĺ' => 'l',
			'Ļ' => 'l',
			'л' => 'l',
			'Ľ' => 'l',
			'ľ' => 'l',
			'ל' => 'l',
			'מ' => 'm',
			'М' => 'm',
			'ם' => 'm',
			'м' => 'm',
			'ñ' => 'n',
			'н' => 'n',
			'Ņ' => 'n',
			'ן' => 'n',
			'ŋ' => 'n',
			'נ' => 'n',
			'Н' => 'n',
			'ń' => 'n',
			'Ŋ' => 'n',
			'ņ' => 'n',
			'ŉ' => 'n',
			'Ň' => 'n',
			'ň' => 'n',
			'о' => 'o',
			'О' => 'o',
			'ő' => 'o',
			'õ' => 'o',
			'ô' => 'o',
			'Ő' => 'o',
			'ŏ' => 'o',
			'Ŏ' => 'o',
			'Ō' => 'o',
			'ō' => 'o',
			'ø' => 'o',
			'ǿ' => 'o',
			'ǒ' => 'o',
			'ò' => 'o',
			'Ǿ' => 'o',
			'Ǒ' => 'o',
			'ơ' => 'o',
			'ó' => 'o',
			'Ơ' => 'o',
			'œ' => 'oe',
			'Œ' => 'oe',
			'ö' => 'oe',
			'פ' => 'p',
			'ף' => 'p',
			'п' => 'p',
			'П' => 'p',
			'ק' => 'q',
			'ŕ' => 'r',
			'ř' => 'r',
			'Ř' => 'r',
			'ŗ' => 'r',
			'Ŗ' => 'r',
			'ר' => 'r',
			'Ŕ' => 'r',
			'Р' => 'r',
			'р' => 'r',
			'ș' => 's',
			'с' => 's',
			'Ŝ' => 's',
			'š' => 's',
			'ś' => 's',
			'ס' => 's',
			'ş' => 's',
			'С' => 's',
			'ŝ' => 's',
			'Щ' => 'sch',
			'щ' => 'sch',
			'ш' => 'sh',
			'Ш' => 'sh',
			'ß' => 'ss',
			'т' => 't',
			'ט' => 't',
			'ŧ' => 't',
			'ת' => 't',
			'ť' => 't',
			'ţ' => 't',
			'Ţ' => 't',
			'Т' => 't',
			'ț' => 't',
			'Ŧ' => 't',
			'Ť' => 't',
			'™' => 'tm',
			'ū' => 'u',
			'у' => 'u',
			'Ũ' => 'u',
			'ũ' => 'u',
			'Ư' => 'u',
			'ư' => 'u',
			'Ū' => 'u',
			'Ǔ' => 'u',
			'ų' => 'u',
			'Ų' => 'u',
			'ŭ' => 'u',
			'Ŭ' => 'u',
			'Ů' => 'u',
			'ů' => 'u',
			'ű' => 'u',
			'Ű' => 'u',
			'Ǖ' => 'u',
			'ǔ' => 'u',
			'Ǜ' => 'u',
			'ù' => 'u',
			'ú' => 'u',
			'û' => 'u',
			'У' => 'u',
			'ǚ' => 'u',
			'ǜ' => 'u',
			'Ǚ' => 'u',
			'Ǘ' => 'u',
			'ǖ' => 'u',
			'ǘ' => 'u',
			'ü' => 'ue',
			'в' => 'v',
			'ו' => 'v',
			'В' => 'v',
			'ש' => 'w',
			'ŵ' => 'w',
			'Ŵ' => 'w',
			'ы' => 'y',
			'ŷ' => 'y',
			'ý' => 'y',
			'ÿ' => 'y',
			'Ÿ' => 'y',
			'Ŷ' => 'y',
			'Ы' => 'y',
			'ž' => 'z',
			'З' => 'z',
			'з' => 'z',
			'ź' => 'z',
			'ז' => 'z',
			'ż' => 'z',
			'ſ' => 'z',
			'Ж' => 'zh',
			'ж' => 'zh'
		);

		return strtr( $s, $replace );
	}

	public static function checkTelephone( $phone ) {
		if ( $phone <> '' ) {
			$phone = self::sanitizeField( $phone );
			$phone = '+' . ltrim( $phone, '+' );
		}

		return $phone;
	}

	/**
	 * Check the google code saved at settings
	 *
	 * @param string $code
	 *
	 * @return string
	 */
	public static function checkGoogleWTCode( $code ) {

		if( ! is_string( $code ) ) {
			return '';
		}

		if ( $code <> '' ) {
			$code = stripslashes( $code );
			if ( strpos( $code, 'content' ) !== false ) {
				preg_match( '/content\\s*=\\s*[\"]([^\"]+)[\"]/i', $code, $result );
				if ( isset( $result[1] ) && ! empty( $result[1] ) ) {
					$code = $result[1];
				}
			}
			if ( strpos( $code, '"' ) !== false ) {
				preg_match( '/[\"]([^\"]+)[\"]/i', $code, $result );
				if ( isset( $result[1] ) && ! empty( $result[1] ) ) {
					$code = $result[1];
				}
			}

			if ( $code == '' ) {
				SQ_Classes_Error::setError( esc_html__( "The code for Google Webmaster Tool is incorrect.", 'squirrly-seo' ) );
			}
		}

		return self::sanitizeField( $code );
	}

	/**
	 * Check the google code saved at settings
	 *
	 * @param string $code
	 *
	 * @return string
	 */
	public static function checkGoogleAnalyticsCode( $code ) {

		if( ! is_string( $code ) ) {
			return '';
		}

		if ( $code <> '' ) {
			$code = stripslashes( $code );

			if ( strpos( $code, 'GoogleAnalyticsObject' ) !== false ) {
				preg_match( '/ga\(\'create\',[^\'"]*[\'"]([^\'"]+)[\'"],/i', $code, $result );
				if ( isset( $result[1] ) && ! empty( $result[1] ) ) {
					$code = $result[1];
				}
			}

			if ( strpos( $code, '"' ) !== false ) {
				preg_match( '/[\"]([^\"]+)[\"]/i', $code, $result );
				if ( isset( $result[1] ) && ! empty( $result[1] ) ) {
					$code = $result[1];
				}
			}

			//the ID is printed inside a <script> block, so a value carrying
			//anything but the characters of a tracking ID could close the
			//JavaScript string it sits in and run code on every page
			if ( ( strpos( $code, 'UA-' ) === false && strpos( $code, 'G-' ) === false )
			     || ! preg_match( '/^[A-Za-z0-9-]+$/', $code ) ) {
				$code = '';
				SQ_Classes_Error::setError( esc_html__( "The code for Google Analytics is incorrect.", 'squirrly-seo' ) );
			}
		}

		return self::sanitizeField( $code );
	}

	/**
	 * Check the Facebook code saved at settings
	 *
	 * @param string $code
	 *
	 * @return string
	 */
	public static function checkFacebookAdminCode( $code ) {

		if( ! is_string( $code ) ) {
			return '';
		}

		if ( $code <> '' ) {
			$code = trim( $code );

			if ( strpos( $code, 'facebook.com/' ) !== false ) {
				preg_match( '/facebook.com\/([^\/]+)/i', $code, $result );
				if ( isset( $result[1] ) && ! empty( $result[1] ) ) {
					if ( is_string( $result[1] ) ) {
						$response = SQ_Classes_RemoteController::getFacebookApi( array( 'profile' => $result[1] ) );
						if ( ! is_wp_error( $response ) && isset( $response->code ) ) {
							return $response->code;
						}
					} elseif ( is_numeric( $result[1] ) ) {
						return $result[1];
					}
				}
			} elseif ( $code <> (int) $code ) {
				$response = SQ_Classes_RemoteController::getFacebookApi( array( 'profile' => $code ) );
				if ( ! is_wp_error( $response ) && isset( $response->code ) ) {
					return $response->code;
				}
			} else {
				return self::sanitizeField( $code );
			}

			SQ_Classes_Error::setError( esc_html__( "The code for Facebook is incorrect.", 'squirrly-seo' ) );

		}

		return false;
	}

	/**
	 * Check the Pinterest code saved at settings
	 *
	 * @param string $code
	 *
	 * @return string
	 */
	public static function checkPinterestCode( $code ) {

		if( ! is_string( $code ) ) {
			return '';
		}

		if ( $code <> '' ) {
			$code = stripslashes( $code );

			if ( strpos( $code, 'content' ) !== false ) {
				preg_match( '/content\\s*=\\s*[\"]([^\"]+)[\"]/i', $code, $result );
				if ( isset( $result[1] ) && ! empty( $result[1] ) ) {
					$code = $result[1];
				}
			}

			if ( strpos( $code, '"' ) !== false ) {
				preg_match( '/[\"]([^\"]+)[\"]/i', $code, $result );
				if ( isset( $result[1] ) && ! empty( $result[1] ) ) {
					$code = $result[1];
				}
			}

			if ( $code == '' ) {
				SQ_Classes_Error::setError( esc_html__( "The code for Pinterest is incorrect.", 'squirrly-seo' ) );
			}
		}

		return self::sanitizeField( $code );
	}

	/**
	 * Check the Bing code saved at settings
	 *
	 * @return string
	 */
	public static function checkBingWTCode( $code ) {

		if( ! is_string( $code ) ) {
			return '';
		}

		if ( $code <> '' ) {
			$code = stripslashes( $code );


			if ( strpos( $code, 'content' ) !== false ) {
				preg_match( '/content\\s*=\\s*[\"]([^\"]+)[\"]/i', $code, $result );
				if ( isset( $result[1] ) && ! empty( $result[1] ) ) {
					$code = $result[1];
				}
			}

			if ( strpos( $code, '"' ) !== false ) {
				preg_match( '/[\"]([^\"]+)[\"]/i', $code, $result );
				if ( isset( $result[1] ) && ! empty( $result[1] ) ) {
					$code = $result[1];
				}
			}

			if ( $code == '' ) {
				SQ_Classes_Error::setError( esc_html__( "The code for Bing is incorrect.", 'squirrly-seo' ) );
			}
		}

		return self::sanitizeField( $code );
	}

	/**
	 * Check the Baidu code saved at settings
	 *
	 * @return string
	 */
	public static function checkBaiduWTCode( $code ) {

		if( ! is_string( $code ) ) {
			return '';
		}

		if ( $code <> '' ) {
			$code = stripslashes( $code );


			if ( strpos( $code, 'content' ) !== false ) {
				preg_match( '/content\\s*=\\s*[\"]([^\"]+)[\"]/i', $code, $result );
				if ( isset( $result[1] ) && ! empty( $result[1] ) ) {
					$code = $result[1];
				}
			}

			if ( strpos( $code, '"' ) !== false ) {
				preg_match( '/[\"]([^\"]+)[\"]/i', $code, $result );
				if ( isset( $result[1] ) && ! empty( $result[1] ) ) {
					$code = $result[1];
				}
			}

			if ( $code == '' ) {
				SQ_Classes_Error::setError( esc_html__( "The code for Baidu is incorrect.", 'squirrly-seo' ) );
			}
		}

		return self::sanitizeField( $code );
	}

	/**
	 * Check the Yandex code saved at settings
	 *
	 * @return string
	 */
	public static function checkYandexWTCode( $code ) {

		if( ! is_string( $code ) ) {
			return '';
		}

		if ( $code <> '' ) {
			$code = stripslashes( $code );


			if ( strpos( $code, 'content' ) !== false ) {
				preg_match( '/content\\s*=\\s*[\"]([^\"]+)[\"]/i', $code, $result );
				if ( isset( $result[1] ) && ! empty( $result[1] ) ) {
					$code = $result[1];
				}
			}

			if ( strpos( $code, '"' ) !== false ) {
				preg_match( '/[\"]([^\"]+)[\"]/i', $code, $result );
				if ( isset( $result[1] ) && ! empty( $result[1] ) ) {
					$code = $result[1];
				}
			}

			if ( $code == '' ) {
				SQ_Classes_Error::setError( esc_html__( "The code for Yandex is incorrect.", 'squirrly-seo' ) );
			}
		}

		return self::sanitizeField( $code );
	}

	/**
	 * Check the twitter account
	 *
	 * @param string $account
	 *
	 * @return string
	 */
	public static function checkTwitterAccount( $account ) {

		if( ! is_string( $account ) ) {
			return '';
		}

		if ( $account <> '' && strpos( $account, '//' ) === false ) {
			$account = 'https://twitter.com/' . $account;
		}

		return esc_url( $account );
	}

	/**
	 * Check the twitter account
	 *
	 * @param string $account
	 *
	 * @return string
	 */
	public static function checkTwitterAccountName( $account ) {

		if( ! is_string( $account ) ) {
			return '';
		}

		if ( $account <> '' && strpos( $account, '//' ) !== false ) {
			$account = (string) parse_url( $account, PHP_URL_PATH );
			if ( $account <> '' ) {
				$account = str_replace( '/', '', $account );
			}
			if ( strpos( $account, '@' ) == false ) {
				$account = '@' . $account;
			}
		}

		return self::sanitizeField( $account );
	}

	/**
	 * Check the google + account
	 *
	 * @param string $account
	 *
	 * @return string
	 */
	public static function checkGoogleAccount( $account ) {

		if( ! is_string( $account ) ) {
			return '';
		}

		if ( $account <> '' && strpos( $account, '//' ) === false ) {
			$account = 'https://plus.google.com/' . $account;
		}

		return esc_url( str_replace( " ", "+", $account ) );
	}

	/**
	 * Check the google + account
	 *
	 * @param string $account
	 *
	 * @return string
	 */
	public static function checkLinkeinAccount( $account ) {

		if( ! is_string( $account ) ) {
			return '';
		}

		if ( $account <> '' && strpos( $account, '//' ) === false ) {
			$account = 'https://www.linkedin.com/in/' . $account;
		}

		return esc_url( $account );
	}

	/**
	 * Check the facebook account
	 *
	 * @param string $account
	 *
	 * @return string
	 */
	public static function checkFacebookAccount( $account ) {

		if( ! is_string( $account ) ) {
			return '';
		}

		if ( $account <> '' && strpos( $account, '//' ) === false ) {
			$account = 'https://www.facebook.com/' . $account;
		}

		return esc_url( $account );
	}

	/**
	 * Check the Pinterest account
	 *
	 * @param  $account
	 *
	 * @return string
	 */
	public static function checkPinterestAccount( $account ) {

		if( ! is_string( $account ) ) {
			return '';
		}

		if ( $account <> '' && strpos( $account, '//' ) === false ) {
			$account = 'https://www.pinterest.com/' . $account;
		}

		return esc_url( $account );
	}

	/**
	 * Check the Instagram
	 *
	 * @param  $account
	 *
	 * @return string
	 */
	public static function checkInstagramAccount( $account ) {

		if( ! is_string( $account ) ) {
			return '';
		}

		if ( $account <> '' && strpos( $account, '//' ) === false ) {
			$account = 'https://www.instagram.com/' . $account;
		}

		return esc_url( $account );
	}

	/**
	 * Check the Youtube account
	 *
	 * @param  $account
	 *
	 * @return string
	 */
	public static function checkYoutubeAccount( $account ) {

		if( ! is_string( $account ) ) {
			return '';
		}

		if ( $account <> '' && strpos( $account, '//' ) === false ) {
			if ( strpos( $account, 'user/' ) === false && strpos( $account, 'channel/' ) === false ) {
				$account = 'https://www.youtube.com/channel/' . $account;
			}
		}

		return esc_url( $account );
	}

	/**
	 * Check the Facebook Pixel code
	 *
	 * @return string
	 */
	public static function checkFacebookPixel( $code ) {

		if( ! is_string( $code ) ) {
			return '';
		}

		if ( $code <> '' ) {
			//printed inside fbq('init', '...') so it must be digits only
			if ( ! preg_match( '/^[0-9]+$/', $code ) ) {
				SQ_Classes_Error::setError( esc_html__( "The code for Facebook Pixel must only contain numbers.", 'squirrly-seo' ) );
				$code = '';
			}
		}

		return self::sanitizeField( $code );
	}

	/**
	 * Check the Facebook App code
	 *
	 * @return string
	 */
	public static function checkFacebookApp( $code ) {

		if ( $code <> '' ) {
			if ( (int) $code == 0 ) {
				SQ_Classes_Error::setError( esc_html__( "The code for Facebook App must only contain numbers.", 'squirrly-seo' ) );
				$code = '';
			}
		}

		return self::sanitizeField( $code );
	}

	/**
	 * Support for i18n with wpml, polyglot or qtrans
	 *
	 * @param string $in
	 *
	 * @return string $in localized
	 */
	public static function i18n( $in ) {
		if ( function_exists( 'langswitch_filter_langs_with_message' ) ) {
			$in = langswitch_filter_langs_with_message( $in );
		}
		if ( function_exists( 'polyglot_filter' ) ) {
			$in = polyglot_filter( $in );
		}
		if ( function_exists( 'qtrans_useCurrentLanguageIfNotFoundUseDefaultLanguage' ) ) {
			$in = qtrans_useCurrentLanguageIfNotFoundUseDefaultLanguage( $in );
		}

		return apply_filters( 'localization', $in );
	}

	/**
	 * Convert a country name (or a nested Country/PostalAddress value) into its
	 * ISO 3166-1 alpha-2 code (e.g. "Romania" => "RO"). Returns an already-valid
	 * 2-letter code untouched, and the original value when it can't be mapped.
	 * Self-contained on purpose so it works without the other plugin present.
	 *
	 * @param mixed $value
	 *
	 * @return string
	 */
	public static function getCountryCode( $value ) {

		if ( is_array( $value ) ) {
			if ( isset( $value['addressCountry'] ) ) {
				$value = $value['addressCountry'];
			} elseif ( isset( $value['name'] ) ) {
				$value = $value['name'];
			} else {
				$value = '';
			}
		}

		$value = trim( (string) $value );

		if ( $value === '' ) {
			return '';
		}

		$map = array(
			'afghanistan' => 'AF', 'aland islands' => 'AX', 'albania' => 'AL', 'algeria' => 'DZ',
			'america' => 'US', 'american samoa' => 'AS', 'andorra' => 'AD', 'angola' => 'AO',
			'anguilla' => 'AI', 'antarctica' => 'AQ', 'antigua' => 'AG', 'antigua and barbuda' => 'AG',
			'argentina' => 'AR', 'armenia' => 'AM', 'aruba' => 'AW', 'australia' => 'AU',
			'austria' => 'AT', 'azerbaijan' => 'AZ', 'bahamas' => 'BS', 'bahrain' => 'BH',
			'bangladesh' => 'BD', 'barbados' => 'BB', 'belarus' => 'BY', 'belgium' => 'BE',
			'belize' => 'BZ', 'benin' => 'BJ', 'bermuda' => 'BM', 'bhutan' => 'BT',
			'bolivia' => 'BO', 'bonaire' => 'BQ', 'bosnia' => 'BA', 'bosnia and herzegovina' => 'BA',
			'botswana' => 'BW', 'bouvet island' => 'BV', 'brazil' => 'BR', 'british indian ocean territory' => 'IO',
			'british virgin islands' => 'VG', 'brunei' => 'BN', 'brunei darussalam' => 'BN', 'bulgaria' => 'BG',
			'burkina faso' => 'BF', 'burma' => 'MM', 'burundi' => 'BI', 'cabo verde' => 'CV',
			'cambodia' => 'KH', 'cameroon' => 'CM', 'canada' => 'CA', 'cape verde' => 'CV',
			'cayman islands' => 'KY', 'central african republic' => 'CF', 'chad' => 'TD', 'chile' => 'CL',
			'china' => 'CN', 'christmas island' => 'CX', 'cocos islands' => 'CC', 'colombia' => 'CO',
			'comoros' => 'KM', 'congo' => 'CG', 'congo democratic republic' => 'CD', 'cook islands' => 'CK',
			'costa rica' => 'CR', 'cote d\'ivoire' => 'CI', 'croatia' => 'HR', 'cuba' => 'CU',
			'curacao' => 'CW', 'curaçao' => 'CW', 'cyprus' => 'CY', 'czech republic' => 'CZ',
			'czechia' => 'CZ', 'côte d\'ivoire' => 'CI', 'democratic republic of the congo' => 'CD', 'denmark' => 'DK',
			'djibouti' => 'DJ', 'dominica' => 'DM', 'dominican republic' => 'DO', 'dr congo' => 'CD',
			'east timor' => 'TL', 'ecuador' => 'EC', 'egypt' => 'EG', 'el salvador' => 'SV',
			'england' => 'GB', 'equatorial guinea' => 'GQ', 'eritrea' => 'ER', 'estonia' => 'EE',
			'eswatini' => 'SZ', 'ethiopia' => 'ET', 'falkland islands' => 'FK', 'faroe islands' => 'FO',
			'fiji' => 'FJ', 'finland' => 'FI', 'france' => 'FR', 'french guiana' => 'GF',
			'french polynesia' => 'PF', 'gabon' => 'GA', 'gambia' => 'GM', 'georgia' => 'GE',
			'germany' => 'DE', 'ghana' => 'GH', 'gibraltar' => 'GI', 'great britain' => 'GB',
			'greece' => 'GR', 'greenland' => 'GL', 'grenada' => 'GD', 'guadeloupe' => 'GP',
			'guam' => 'GU', 'guatemala' => 'GT', 'guernsey' => 'GG', 'guinea' => 'GN',
			'guinea-bissau' => 'GW', 'guyana' => 'GY', 'haiti' => 'HT', 'holy see' => 'VA',
			'honduras' => 'HN', 'hong kong' => 'HK', 'hungary' => 'HU', 'iceland' => 'IS',
			'india' => 'IN', 'indonesia' => 'ID', 'iran' => 'IR', 'iraq' => 'IQ',
			'ireland' => 'IE', 'isle of man' => 'IM', 'israel' => 'IL', 'italy' => 'IT',
			'ivory coast' => 'CI', 'jamaica' => 'JM', 'japan' => 'JP', 'jersey' => 'JE',
			'jordan' => 'JO', 'kazakhstan' => 'KZ', 'keeling islands' => 'CC', 'kenya' => 'KE',
			'kiribati' => 'KI', 'korea democratic people\'s republic' => 'KP', 'korea republic' => 'KR', 'kuwait' => 'KW',
			'kyrgyzstan' => 'KG', 'lao' => 'LA', 'laos' => 'LA', 'latvia' => 'LV',
			'lebanon' => 'LB', 'lesotho' => 'LS', 'liberia' => 'LR', 'libya' => 'LY',
			'liechtenstein' => 'LI', 'lithuania' => 'LT', 'luxembourg' => 'LU', 'macao' => 'MO',
			'macau' => 'MO', 'macedonia' => 'MK', 'madagascar' => 'MG', 'malawi' => 'MW',
			'malaysia' => 'MY', 'maldives' => 'MV', 'mali' => 'ML', 'malta' => 'MT',
			'marshall islands' => 'MH', 'martinique' => 'MQ', 'mauritania' => 'MR', 'mauritius' => 'MU',
			'mayotte' => 'YT', 'mexico' => 'MX', 'micronesia' => 'FM', 'moldova' => 'MD',
			'monaco' => 'MC', 'mongolia' => 'MN', 'montenegro' => 'ME', 'montserrat' => 'MS',
			'morocco' => 'MA', 'mozambique' => 'MZ', 'myanmar' => 'MM', 'namibia' => 'NA',
			'nauru' => 'NR', 'nepal' => 'NP', 'netherlands' => 'NL', 'new caledonia' => 'NC',
			'new zealand' => 'NZ', 'nicaragua' => 'NI', 'niger' => 'NE', 'nigeria' => 'NG',
			'niue' => 'NU', 'norfolk island' => 'NF', 'north korea' => 'KP', 'north macedonia' => 'MK',
			'northern ireland' => 'GB', 'northern mariana islands' => 'MP', 'norway' => 'NO', 'oman' => 'OM',
			'pakistan' => 'PK', 'palau' => 'PW', 'palestine' => 'PS', 'palestinian territory' => 'PS',
			'panama' => 'PA', 'papua new guinea' => 'PG', 'paraguay' => 'PY', 'peru' => 'PE',
			'philippines' => 'PH', 'pitcairn' => 'PN', 'poland' => 'PL', 'portugal' => 'PT',
			'puerto rico' => 'PR', 'qatar' => 'QA', 'republic of korea' => 'KR', 'republic of the congo' => 'CG',
			'reunion' => 'RE', 'romania' => 'RO', 'russia' => 'RU', 'russian federation' => 'RU',
			'rwanda' => 'RW', 'réunion' => 'RE', 'saint barthelemy' => 'BL', 'saint barthélemy' => 'BL',
			'saint helena' => 'SH', 'saint kitts and nevis' => 'KN', 'saint lucia' => 'LC', 'saint martin' => 'MF',
			'saint pierre and miquelon' => 'PM', 'saint vincent and the grenadines' => 'VC', 'samoa' => 'WS', 'san marino' => 'SM',
			'sao tome and principe' => 'ST', 'saudi arabia' => 'SA', 'scotland' => 'GB', 'senegal' => 'SN',
			'serbia' => 'RS', 'seychelles' => 'SC', 'sierra leone' => 'SL', 'singapore' => 'SG',
			'sint maarten' => 'SX', 'slovakia' => 'SK', 'slovenia' => 'SI', 'solomon islands' => 'SB',
			'somalia' => 'SO', 'south africa' => 'ZA', 'south georgia' => 'GS', 'south korea' => 'KR',
			'south sudan' => 'SS', 'spain' => 'ES', 'sri lanka' => 'LK', 'sudan' => 'SD',
			'suriname' => 'SR', 'svalbard and jan mayen' => 'SJ', 'swaziland' => 'SZ', 'sweden' => 'SE',
			'switzerland' => 'CH', 'syria' => 'SY', 'syrian arab republic' => 'SY', 'são tomé and príncipe' => 'ST',
			'taiwan' => 'TW', 'tajikistan' => 'TJ', 'tanzania' => 'TZ', 'thailand' => 'TH',
			'the netherlands' => 'NL', 'timor-leste' => 'TL', 'togo' => 'TG', 'tokelau' => 'TK',
			'tonga' => 'TO', 'trinidad and tobago' => 'TT', 'tunisia' => 'TN', 'turkey' => 'TR',
			'turkiye' => 'TR', 'turkmenistan' => 'TM', 'turks and caicos islands' => 'TC', 'tuvalu' => 'TV',
			'türkiye' => 'TR', 'u.s.' => 'US', 'u.s. virgin islands' => 'VI', 'u.s.a.' => 'US',
			'uae' => 'AE', 'uganda' => 'UG', 'uk' => 'GB', 'ukraine' => 'UA',
			'united arab emirates' => 'AE', 'united kingdom' => 'GB', 'united states' => 'US', 'united states minor outlying islands' => 'UM',
			'united states of america' => 'US', 'uruguay' => 'UY', 'usa' => 'US', 'uzbekistan' => 'UZ',
			'vanuatu' => 'VU', 'vatican' => 'VA', 'vatican city' => 'VA', 'venezuela' => 'VE',
			'viet nam' => 'VN', 'vietnam' => 'VN', 'virgin islands british' => 'VG', 'virgin islands u.s.' => 'VI',
			'wales' => 'GB', 'wallis and futuna' => 'WF', 'western sahara' => 'EH', 'yemen' => 'YE',
			'zambia' => 'ZM', 'zimbabwe' => 'ZW', 'åland islands' => 'AX',
		);

		$key = strtolower( $value );

		if ( isset( $map[ $key ] ) ) {
			return $map[ $key ];
		}

		//otherwise, accept an already-valid 2-letter ISO code as-is
		if ( preg_match( '/^[A-Za-z]{2}$/', $value ) ) {
			return strtoupper( $value );
		}

		return $value;
	}

	/**
	 * Filter HTML that arrives from the Squirrly Cloud before it is printed in wp-admin.
	 *
	 * The cloud is trusted, but it is still a remote source: a compromised response or a
	 * MITM would otherwise be able to run script in an administrator's browser. This keeps
	 * the display markup those notices use (layout, links, images, inline styles, SVG icons)
	 * and drops everything that carries behaviour: script/style/iframe/form/input elements,
	 * on* event handlers, and every data-* attribute (the admin JS eval()s data-javascript
	 * and fires privileged ajax actions from data-action/data-name/data-value).
	 *
	 * @param string $html
	 *
	 * @return string
	 */
	public static function cloudHtml( $html ) {

		if ( ! is_string( $html ) || $html === '' ) {
			return '';
		}

		//drop script/style blocks together with their contents - wp_kses() only removes the
		//tags, which would leave the raw JS or CSS behind as visible text in the notice
		$html = preg_replace( '#<\s*(script|style)\b[^>]*>.*?<\s*/\s*\1\s*>#is', '', $html );
		$html = preg_replace( '#<\s*(script|style)\b[^>]*/?>#i', '', $html );

		//defence in depth: strip the attributes that drive behaviour before wp_kses runs, so
		//even if the allowlist below is ever loosened they can't come back. The plugin's admin
		//JS eval()s data-javascript and fires privileged ajax actions from
		//data-action/data-name/data-value (see sq_ajaxCallListen), so remote HTML must never
		//carry them, and on* event handlers are always unsafe.
		$html = preg_replace( '#\s(?:data-javascript|data-action|data-name|data-value|data-input|data-confirm|data-redirect|on[a-z]+)\s*=\s*("[^"]*"|\'[^\']*\'|[^\s>]+)#i', '', $html );

		$allowed = wp_kses_allowed_html( 'post' );

		//display-only attributes. Deliberately NO data-* wildcard and no behaviour hooks - a
		//tampered cloud response must not be able to run script or trigger actions in wp-admin.
		$extra = array(
			'class'          => true,
			'id'             => true,
			'style'          => true,
			'title'          => true,
			'aria-hidden'    => true,
			'aria-label'     => true,
			'role'           => true,
		);

		//nav is included because Squirrly's own admin notices are built as <nav> wrappers
		foreach ( array( 'nav', 'div', 'span', 'p', 'a', 'ul', 'ol', 'li', 'img', 'strong', 'em', 'b', 'i', 'small', 'br', 'h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'table', 'thead', 'tbody', 'tr', 'td', 'th', 'button' ) as $tag ) {
			if ( ! isset( $allowed[ $tag ] ) ) {
				$allowed[ $tag ] = array();
			}

			$allowed[ $tag ] = array_merge( (array) $allowed[ $tag ], $extra );
		}

		//buttons are not in the default post allowlist
		$allowed['button']['type']     = true;
		$allowed['button']['disabled'] = true;

		$allowed['a']['href']   = true;
		$allowed['a']['target'] = true;
		$allowed['a']['rel']    = true;

		//inline SVG icons - safe once wp_kses has removed the on* handlers, and notices
		//lose their icon without them. Geometry/presentation attributes only.
		$svg_attr = array(
			'xmlns'        => true,
			'viewbox'      => true,
			'width'        => true,
			'height'       => true,
			'fill'         => true,
			'fill-rule'    => true,
			'clip-rule'    => true,
			'stroke'       => true,
			'stroke-width' => true,
			'stroke-linecap'  => true,
			'stroke-linejoin' => true,
			'opacity'      => true,
			'transform'    => true,
			'class'        => true,
			'style'        => true,
			'aria-hidden'  => true,
			'focusable'    => true,
			'd'            => true,
			'cx'           => true,
			'cy'           => true,
			'r'            => true,
			'x'            => true,
			'y'            => true,
			'x1'           => true,
			'y1'           => true,
			'x2'           => true,
			'y2'           => true,
			'rx'           => true,
			'ry'           => true,
			'points'       => true,
		);

		foreach ( array( 'svg', 'g', 'path', 'circle', 'ellipse', 'rect', 'line', 'polyline', 'polygon', 'title' ) as $tag ) {
			$allowed[ $tag ] = $svg_attr;
		}

		//NOTE: form/input and all data-*/on* attributes are deliberately NOT allowed - a
		//tampered cloud response must not be able to render a credential form, embed
		//eval-able attributes, or trigger privileged ajax actions inside wp-admin.

		//Keep WordPress's CSS value filtering - it blocks the executable pieces (url(),
		//expression(), behavior, @import) - but let the notice keep its designed styling.
		//Vanilla safecss otherwise drops legitimate declarations such as a gradient that
		//carries !important, leaving an offer banner unstyled.
		$css_guard = function ( $allow, $css ) {
			if ( preg_match( '/url\s*\(|expression\s*\(|javascript\s*:|vbscript\s*:|@import|behaviou?r\s*:|-moz-binding/i', (string) $css ) ) {
				return false;
			}

			return true;
		};

		add_filter( 'safecss_filter_attr_allow_css', $css_guard, 10, 2 );
		$safe = wp_kses( $html, $allowed );
		remove_filter( 'safecss_filter_attr_allow_css', $css_guard, 10 );

		return $safe;
	}

}
