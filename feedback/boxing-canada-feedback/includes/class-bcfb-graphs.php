<?php
/**
 * Graphs to show anywhere: on this website ([boxing_canada_feedback_graph id="…"]), in another plugin (bcfb_graph()), on
 * another website (a small script or a frame), or as plain numbers (JSON or CSV at /wp-json/bcfb/v1/graph/…).
 * A graph only has counts and averages: never names, written answers or files.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class BCFB_Graphs {

	const DEFAULTS = array(
		'title'    => '',
		'title_fr' => '',
		'note'     => '',
		'note_fr'  => '',
		'type'     => 'bars',     // bars | stack | score | line | count | compare
		'item'     => '',         // the question
		'more'     => array(),    // other questions in the same graph
		'by'       => '',         // '' | about | year | month | another question; compare: '' | year
		'swap'     => false,      // colours stand for the questions instead of the groups
		'about'    => '',         // only answers about this
		'from'     => '',
		'to'       => '',
		'measure'  => 'overall',  // compare: what is measured
		'program'  => '',         // compare: only forms of this program
		'public'   => false,
	);
	const CACHE = 300;

	/** The names of BCFB_Form::MEASURES, as titles. */
	const THEMES = array(
		'overall'       => array( 'Overall satisfaction', 'Satisfaction générale' ),
		'value'         => array( 'Value', 'Utilité' ),
		'content'       => array( 'Content', 'Contenu' ),
		'communication' => array( 'Communication', 'Communication' ),
		'people'        => array( 'Staff, coaches and instructors', 'Personnel, entraîneurs et formateurs' ),
		'organization'  => array( 'Organization', 'Organisation' ),
		'venue'         => array( 'Place and facilities', 'Lieu et installations' ),
		'safety'        => array( 'Safety and respect', 'Sécurité et respect' ),
		'ease'          => array( 'Ease of use', 'Facilité d’utilisation' ),
		'support'       => array( 'Support from Boxing Canada', 'Soutien de Boxe Canada' ),
		'recommend'     => array( 'Would recommend it', 'Recommandation' ),
	);

	public static function init() {
		add_shortcode( 'boxing_canada_feedback_graph', array( __CLASS__, 'shortcode' ) );
	}

	private static function row( $r ) {
		if ( $r ) {
			$r->id       = (int) $r->id;
			$r->form_id  = (int) $r->form_id;
			$r->settings = array_merge( self::DEFAULTS, BCFB_DB::json( $r->settings ) );
		}
		return $r;
	}

	public static function get( $token ) {
		global $wpdb;
		return self::row( $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . BCFB_DB::t( 'graphs' ) . ' WHERE token = %s', (string) $token ) ) ); // phpcs:ignore
	}

	public static function all() {
		global $wpdb;
		return array_map( function ( $r ) { return self::row( $r ); }, $wpdb->get_results( 'SELECT * FROM ' . BCFB_DB::t( 'graphs' ) . ' ORDER BY id DESC' ) ); // phpcs:ignore
	}

	/** Saves a graph; '' makes a new one. */
	public static function put( $token, $form_id, $in ) {
		global $wpdb;
		$row = array( 'form_id' => $form_id, 'settings' => wp_json_encode( self::clean( $in ) ), 'updated_at' => BCFB_DB::now() );
		if ( '' === $token ) {
			$token = BCFB_DB::token( 6 );
			$wpdb->insert( BCFB_DB::t( 'graphs' ), $row + array( 'token' => $token, 'created_by' => get_current_user_id() ) );
		} else {
			$wpdb->update( BCFB_DB::t( 'graphs' ), $row, array( 'token' => $token ) );
			delete_transient( 'bcfb_g_' . $token );
		}
		return self::get( $token );
	}

	public static function clean( $in ) {
		$out = self::DEFAULTS;
		foreach ( array( 'title', 'title_fr' ) as $k ) {
			$out[ $k ] = BCFB_Form::text( $in[ $k ] ?? '' );
		}
		foreach ( array( 'note', 'note_fr' ) as $k ) {
			$out[ $k ] = BCFB_Form::text( $in[ $k ] ?? '', true, 2000 );
		}
		$out['type']    = in_array( $in['type'] ?? '', array( 'bars', 'stack', 'score', 'line', 'count', 'compare' ), true ) ? $in['type'] : 'bars';
		$out['item']    = BCFB_Form::id( $in['item'] ?? '' );
		$out['more']    = array_slice( array_values( array_unique( array_diff( array_filter( array_map( array( 'BCFB_Form', 'id' ), array_values( (array) ( $in['more'] ?? array() ) ) ) ), array( $out['item'] ) ) ) ), 0, BCFB_Stats::COLOURS - 1 );
		$out['by']      = BCFB_Form::id( $in['by'] ?? '' );
		$out['swap']    = ! empty( $in['swap'] );
		$out['about']   = substr( sanitize_title( $in['about'] ?? '' ), 0, 60 );
		$out['measure'] = in_array( $in['measure'] ?? '', BCFB_Form::MEASURES, true ) ? $in['measure'] : 'overall';
		$out['program'] = in_array( $in['program'] ?? '', BCFB_DB::PROGRAMS, true ) ? $in['program'] : '';
		$out['public']  = ! empty( $in['public'] );
		foreach ( array( 'from', 'to' ) as $k ) {
			$out[ $k ] = is_string( $in[ $k ] ?? null ) && preg_match( '/^\d{4}-\d\d-\d\d$/', $in[ $k ] ) ? $in[ $k ] : '';
		}
		return $out;
	}

	/** The numbers of a graph. $open: for the public, so small numbers are left out. */
	public static function numbers( $form_id, $g, $open ) {
		if ( 'compare' === $g['type'] ) {
			$sets = array();
			$min  = 1;
			foreach ( array_reverse( BCFB_DB::forms() ) as $f ) {
				if ( ( $f->version || BCFB_DB::count( $f->id ) ) && ( '' === $g['program'] || $g['program'] === $f->settings['program'] ) ) {
					$sets[] = array( array( 'en' => $f->settings['title'], 'fr' => $f->settings['title_fr'] ? $f->settings['title_fr'] : $f->settings['title'] ), BCFB_DB::items( $f ), BCFB_DB::responses( $f->id, $g ) );
					$min    = max( $min, (int) $f->settings['min_public'] );
				}
			}
			$d     = BCFB_Stats::compare( $g['measure'], $sets, $open ? $min : 1, 'year' === $g['by'] );
			$title = array_combine( array( 'en', 'fr' ), self::THEMES[ $g['measure'] ] );
		} else {
			$f = BCFB_DB::form( $form_id );
			if ( ! $f ) {
				return null;
			}
			$items = BCFB_DB::items( $f );
			$item  = 'count' === $g['type'] ? null : ( $items[ $g['item'] ] ?? null );
			$list  = $item ? array( $item ) : array();
			foreach ( $item ? $g['more'] : array() as $id ) {
				if ( isset( $items[ $id ] ) && BCFB_Stats::together( $item, $items[ $id ], $g['type'] ) ) {
					$list[] = $items[ $id ];
				}
			}
			$given = BCFB_DB::responses( $f->id, $g );
			$subs  = BCFB_DB::subjects( $f->id );
			$min   = $open ? (int) $f->settings['min_public'] : 1;
			$d     = null;
			if ( count( $list ) > 1 || ( $item && 'bars' === $g['type'] && '' !== $g['by'] && ! isset( $item['rows'] ) ) ) {
				$d = BCFB_Stats::multi( 'bars' === $g['type'] && count( $list ) > 1 && '' !== $g['by'] ? 'stack' : $g['type'], $list, $given, $g['by'], $items, $subs, $min, $g['swap'] );
			}
			if ( ! $d || count( $d['series'] ?? array() ) > BCFB_Stats::COLOURS ) {   // more groups than colours: below each other
				$d = BCFB_Stats::graph( $d && 1 === count( $list ) ? 'stack' : $g['type'], $item, $given, $g['by'], $items, $subs, $min );
			}
			$title = 1 === count( $list ) ? array( 'en' => $item['text'], 'fr' => $item['text_fr'] ? $item['text_fr'] : $item['text'] ) : array( 'en' => $f->settings['title'], 'fr' => $f->settings['title_fr'] ? $f->settings['title_fr'] : $f->settings['title'] );
		}
		$own          = function ( $k ) use ( $g ) {
			return array( 'en' => $g[ $k ], 'fr' => '' !== $g[ $k . '_fr' ] ? $g[ $k . '_fr' ] : $g[ $k ] );
		};
		$d['title']   = '' !== $g['title'] ? $own( 'title' ) : $title;
		$d['note']    = $own( 'note' );
		$d['updated'] = gmdate( 'c' );
		return $d;
	}

	/** What anyone may see of a graph, kept for a few minutes; null when it isn't public. */
	public static function open( $token ) {
		$token = is_string( $token ) && preg_match( '/^[a-f0-9]{12}$/', $token ) ? $token : '';
		$d     = $token ? get_transient( 'bcfb_g_' . $token ) : null;
		if ( ! is_array( $d ) ) {
			$g = $token ? self::get( $token ) : null;
			$d = $g && $g->settings['public'] ? self::numbers( $g->form_id, $g->settings, true ) : null;
			if ( $d ) {
				$d = array( 'id' => $token ) + $d;
				set_transient( 'bcfb_g_' . $token, $d, self::CACHE );
			}
		}
		return $d;
	}

	/** The numbers as rows of text, for spreadsheets. */
	public static function table( $d, $lang ) {
		$fr   = 'fr' === $lang;
		$head = array( $fr ? 'Groupe' : 'Group', $fr ? 'Réponses' : 'Answers' );
		foreach ( $d['cols'] as $c ) {
			$head[] = $c[ $lang ];
		}
		if ( ! $d['cols'] ) {
			$head[] = 'percent' === $d['unit'] ? '%' : ( 'score' === $d['unit'] ? ( $fr ? 'Moyenne' : 'Average' ) : ( $fr ? 'Nombre' : 'Number' ) );
		}
		if ( 'multi' === $d['type'] ) {
			$head = array( $head[0] );
			foreach ( $d['series'] as $s ) {
				array_push( $head, $s[ $lang ], $s[ $lang ] . ' (' . ( $fr ? 'réponses' : 'answers' ) . ')' );
			}
			$rows = array( $head );
			foreach ( $d['rows'] as $r ) {
				$line = array( $r['label'][ $lang ] );
				foreach ( $r['cells'] as $c ) {
					array_push( $line, $c['value'] ?? '', $c['n'] ?? '' );
				}
				$rows[] = $line;
			}
			return $rows;
		}
		$rows = array( $head );
		foreach ( $d['rows'] as $r ) {
			$rows[] = array_merge( array( ( isset( $r['group'] ) ? $r['group'][ $lang ] . ' · ' : '' ) . ( $r['label'] ? $r['label'][ $lang ] : ( $fr ? 'Toutes les réponses' : 'All answers' ) ), $r['n'] ), $r['parts'] ?? array( $r['value'] ) );
		}
		return $rows;
	}

	/** The place where the script draws the graph. The numbers are already in the page, so it also works without another request. */
	public static function html( $token, $lang = '' ) {
		$d = self::open( $token );
		if ( ! $d ) {
			return current_user_can( 'edit_posts' ) || BCFB_Access::staff() ? '<p>Boxing Canada Feedback: this graph doesn’t exist or isn’t public.</p>' : '';
		}
		wp_enqueue_script( 'bcfb-graph', BCFB_URL . 'assets/graph.js', array(), BCFB_VERSION, true );
		return '<div data-bc-feedback-graph="' . esc_url( self::url( $token ) ) . '" data-lang="' . esc_attr( $lang ? $lang : BCFB_Page::lang() ) . '" data-numbers="' . esc_attr( wp_json_encode( $d ) ) . '"></div>';
	}

	public static function url( $token ) {
		return rest_url( BCFB_REST::NS . '/graph/' . $token );
	}

	public static function shortcode( $a ) {
		$a = shortcode_atts( array( 'id' => '', 'lang' => '' ), $a );
		return self::html( $a['id'], in_array( $a['lang'], array( 'en', 'fr' ), true ) ? $a['lang'] : '' );
	}
}
