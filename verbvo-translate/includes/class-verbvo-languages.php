<?php
defined( 'ABSPATH' ) || exit;

/** The languages Verbvo can translate into, written the way their speakers write them. Keep in step with api/src/config/languages.js. */
class Verbvo_Languages {

	const ALL = array(
		'en' => array( 'English', 'English' ),
		'fr' => array( 'French', 'Français' ),
		'es' => array( 'Spanish', 'Español' ),
		'de' => array( 'German', 'Deutsch' ),
		'it' => array( 'Italian', 'Italiano' ),
		'pt' => array( 'Portuguese', 'Português' ),
		'nl' => array( 'Dutch', 'Nederlands' ),
		'pl' => array( 'Polish', 'Polski' ),
		'tr' => array( 'Turkish', 'Türkçe' ),
		'ar' => array( 'Arabic', 'العربية' ),
		'hi' => array( 'Hindi', 'हिन्दी' ),
		'ja' => array( 'Japanese', '日本語' ),
		'ko' => array( 'Korean', '한국어' ),
		'zh' => array( 'Chinese (Simplified)', '简体中文' ),
		'sw' => array( 'Swahili', 'Kiswahili' ),
		'yo' => array( 'Yoruba', 'Yorùbá' ),
		'tw' => array( 'Twi', 'Twi' ),
	);

	/** The country whose flag stands for each language (assets/flags/XX.svg). */
	const COUNTRY = array(
		'en' => 'GB', 'fr' => 'FR', 'es' => 'ES', 'de' => 'DE', 'it' => 'IT', 'pt' => 'PT', 'nl' => 'NL', 'pl' => 'PL', 'tr' => 'TR',
		'ar' => 'SA', 'hi' => 'IN', 'ja' => 'JP', 'ko' => 'KR', 'zh' => 'CN', 'sw' => 'KE', 'yo' => 'NG', 'tw' => 'GH',
	);

	const RTL = array( 'ar' );

	public static function country( $code ) {
		return self::is_valid( $code ) ? self::COUNTRY[ $code ] : '';
	}


	public static function is_valid( $code ) {
		return is_string( $code ) && isset( self::ALL[ $code ] );
	}

	public static function english_name( $code ) {
		return self::is_valid( $code ) ? self::ALL[ $code ][0] : (string) $code;
	}

	public static function native_name( $code ) {
		return self::is_valid( $code ) ? self::ALL[ $code ][1] : (string) $code;
	}

	public static function is_rtl( $code ) {
		return in_array( $code, self::RTL, true );
	}
}
