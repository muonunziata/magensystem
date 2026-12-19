<?php
/**
 * «MAGEN FIT» call to action on the Magen Fold home. Shortcode [magen_fit_cta] for the page builder, and an
 * automatic version that the plugin adds under the first section of the home when the page does not have one
 * (the home of magenfold.com is edited on the site, so a package import would not replace it).
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Magen_Fit_CTA {

	public static function init() {
		add_shortcode( 'magen_fit_cta', array( __CLASS__, 'shortcode' ) );
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'assets' ) );
	}

	public static function assets() {
		$auto = is_front_page() && Magen_Fit::setting( 'cta_on' );
		$post = get_post();
		$sc   = $post && has_shortcode( (string) $post->post_content, 'magen_fit_cta' );
		if ( ! $auto && ! $sc && ! ( $post && false !== strpos( (string) get_post_meta( $post->ID, '_elementor_data', true ), 'magen_fit_cta' ) ) ) {
			return;
		}
		wp_enqueue_style( 'magen-fit-cta', MAGEN_FIT_URL . 'assets/cta.css', array(), MAGEN_FIT_VERSION );
		if ( $auto ) {
			wp_enqueue_script( 'magen-fit-cta', MAGEN_FIT_URL . 'assets/cta.js', array(), MAGEN_FIT_VERSION, true );
			wp_localize_script( 'magen-fit-cta', 'MAGEN_FIT_CTA', array( 'html' => self::html() ) );
		}
	}

	public static function shortcode() {
		wp_enqueue_style( 'magen-fit-cta', MAGEN_FIT_URL . 'assets/cta.css', array(), MAGEN_FIT_VERSION );
		return self::html();
	}

	public static function html() {
		$s     = Magen_Fit::settings();
		$items = array(
			array( 'dna', 'Genética', 'Panel de obesidad monogénica' ),
			array( 'flask', 'Laboratorio', 'Metabolismo y hormonas' ),
			array( 'run', 'Cuerpo', 'Rutina con entrenador' ),
			array( 'brain', 'Mente', 'PNL y hábitos' ),
		);
		$pills = '';
		foreach ( $items as $i ) {
			$pills .= '<li>' . Magen_Fit_UI::icon( $i[0], 'mfc-i' ) . '<span><b>' . esc_html( $i[1] ) . '</b>' . esc_html( $i[2] ) . '</span></li>';
		}
		$title = (string) $s['cta_title'];
		$title = preg_replace( '/FIT$/u', '<em>FIT</em>', esc_html( $title ) );
		return '<section class="mfit-cta" aria-label="MAGEN Fit"><div class="mfc-in"><div class="mfc-copy"><span class="mfc-kicker">Nuevo · Control de la obesidad</span><h2>' . $title . '</h2><p>' . esc_html( $s['cta_text'] ) . '</p><ul class="mfc-pills">' . $pills . '</ul><a class="mfc-btn" href="' . esc_url( Magen_Fit::url() ) . '">' . esc_html( $s['cta_button'] ) . ' <span aria-hidden="true">→</span></a>' . ( Magen_Fit::setting( 'demo_public' ) ? '<a class="mfc-demo" href="' . esc_url( Magen_Fit::url( array( 'demo' => 1 ) ) ) . '">Ver un perfil demo</a>' : '' ) . '<small>Plan mensual validado por endocrinólogo, nutricionista, psicólogo y entrenador.</small></div><div class="mfc-art" aria-hidden="true"><span class="mfc-r1"></span><span class="mfc-r2"></span><span class="mfc-r3"></span><div class="mfc-card"><b>Mes 1</b><i><s style="width:78%"></s></i><em>Racha de 12 días</em></div></div></div></section>';
	}
}
